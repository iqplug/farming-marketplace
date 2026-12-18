<?php

namespace IqpBox\Services;

/**
 * Farm World chat rules.
 *  - Ephemeral: a conversation (city channel, market channel or private chat) is deleted from the database once it has
 *    been quiet for `chat_keep_minutes` (default 15). Clients fade messages `chat_fade_seconds` (default 60) after the
 *    last message in that conversation. Only reported messages are copied aside, for 7 days, for moderation.
 *  - Spam control: 8 messages / 30 s, no repeats of your own message within 60 s, admin word list (masked), links only
 *    from sellers, chat bans.
 *  - Report and block: anyone signed in can report a message or block a person (both directions go silent for them).
 */
final class ChatService
{
    private const SELLER_ROLES = ['farmer', 'wholesaler', 'seller', 'admin', 'superadmin'];
    private const DEFAULT_BLOCK = ['fuck', 'shit', 'bitch', 'bastard', 'asshole', 'mumu', 'ashawo'];

    public static function setting(string $k, string $def): string
    {
        try { $r = \DB::fetch('SELECT setting_value FROM app_settings WHERE setting_key=?', [$k]); return (string)($r['setting_value'] ?? $def) ?: $def; } catch (\Throwable $e) { return $def; }
    }
    public static function keepMinutes(): int { return max(2, min(1440, (int)self::setting('chat_keep_minutes', '15'))); }
    public static function fadeSeconds(): int { return max(10, min(3600, (int)self::setting('chat_fade_seconds', '60'))); }

    /** Clean a message for posting. Throws with a friendly reason when it must not be posted. */
    public static function prepare(array $user, string $body, string $table = 'world_chat'): string
    {
        $uid = (int)$user['id'];
        $ban = \DB::fetch('SELECT until_at,reason FROM world_chat_bans WHERE user_id=? AND until_at > NOW()', [$uid]);
        if ($ban) throw new \InvalidArgumentException('You cannot chat until ' . substr($ban['until_at'], 0, 16) . ($ban['reason'] ? ' (' . $ban['reason'] . ')' : '') . '.');
        $body = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $body) ?? '') ?? '');
        if ($body === '') throw new \InvalidArgumentException('Message is empty.');
        $body = mb_substr($body, 0, 200);
        $col = $table === 'world_dm' ? 'sender' : 'user_id';
        $recent = (int)(\DB::fetch("SELECT COUNT(*) n FROM $table WHERE $col=? AND created_at > (NOW() - INTERVAL 30 SECOND)", [$uid])['n'] ?? 0);
        if ($recent >= 8) throw new \InvalidArgumentException('Slow down: too many messages.');
        if (\DB::fetch("SELECT 1 x FROM $table WHERE $col=? AND body=? AND created_at > (NOW() - INTERVAL 60 SECOND)", [$uid, $body])) throw new \InvalidArgumentException('You just sent that.');
        if (!in_array((string)($user['role'] ?? ''), self::SELLER_ROLES, true)) {
            $body = preg_replace('~\b(?:https?://|www\.)\S+|\b[a-z0-9-]+\.(?:com|net|org|ng|io|co|me|info|biz|xyz|link|ly)\b\S*~iu', '[link removed]', $body) ?? $body;
        }
        $words = array_filter(array_map('trim', explode(',', strtolower(self::setting('chat_blocklist', '')))));
        foreach (array_unique(array_merge(self::DEFAULT_BLOCK, $words)) as $w) {
            if ($w === '' || mb_strlen($w) < 2) continue;
            $body = preg_replace('/\b' . preg_quote($w, '/') . '\b/iu', str_repeat('*', mb_strlen($w)), $body) ?? $body;
        }
        return $body;
    }

    public static function blockedIds(int $uid): array
    {
        $rows = \DB::fetchAll('SELECT blocked_id AS id FROM world_blocks WHERE user_id=? UNION SELECT user_id FROM world_blocks WHERE blocked_id=?', [$uid, $uid]);
        return array_map('intval', array_column($rows, 'id'));
    }
    public static function block(int $uid, int $other, bool $on): void
    {
        if ($other <= 0 || $other === $uid) throw new \InvalidArgumentException('Pick someone else.');
        if ($on) \DB::run('INSERT IGNORE INTO world_blocks (user_id,blocked_id) VALUES (?,?)', [$uid, $other]);
        else \DB::run('DELETE FROM world_blocks WHERE user_id=? AND blocked_id=?', [$uid, $other]);
    }

    public static function report(int $reporter, string $kind, int $id, string $reason): void
    {
        if ($kind === 'dm') { $m = \DB::fetch('SELECT d.id,d.sender AS author_id,u.name AS author_name,d.body,d.created_at FROM world_dm d JOIN users u ON u.id=d.sender WHERE d.id=? AND (d.a_user=? OR d.b_user=?)', [$id, $reporter, $reporter]); }
        else { $kind = 'chat'; $m = \DB::fetch('SELECT id,user_id AS author_id,name AS author_name,body,created_at FROM world_chat WHERE id=?', [$id]); }
        if (!$m) throw new \InvalidArgumentException('That message has already disappeared.');
        if ((int)$m['author_id'] === $reporter) throw new \InvalidArgumentException('You cannot report your own message.');
        \DB::run('INSERT IGNORE INTO world_chat_reports (kind,message_id,author_id,author_name,body,sent_at,reporter_id,reason) VALUES (?,?,?,?,?,?,?,?)',
            [$kind, $id, (int)$m['author_id'], $m['author_name'], $m['body'], $m['created_at'], $reporter, mb_substr(trim($reason), 0, 120) ?: null]);
    }

    /* ───────────── private messages ───────────── */
    public static function sendDm(array $user, int $to, string $body, ?int $stallId): array
    {
        $uid = (int)$user['id'];
        if ($to === $uid) throw new \InvalidArgumentException('That is you.');
        if (!\DB::fetch("SELECT 1 x FROM users WHERE id=? AND status='active'", [$to])) throw new \InvalidArgumentException('That person is not available.');
        if (in_array($to, self::blockedIds($uid), true)) throw new \InvalidArgumentException('You cannot message this person.');
        $body = self::prepare($user, $body, 'world_dm');
        [$a, $b] = $uid < $to ? [$uid, $to] : [$to, $uid];
        $id = (int)\DB::insert('INSERT INTO world_dm (a_user,b_user,sender,body,stall_id) VALUES (?,?,?,?,?)', [$a, $b, $uid, $body, $stallId ?: null]);
        if ($stallId) \DB::run('INSERT INTO world_stall_daily (stall_id,day,chats) VALUES (?,CURDATE(),1) ON DUPLICATE KEY UPDATE chats=chats+1', [$stallId]);
        return ['id' => $id, 'body' => $body];
    }
    /* ───────────── v14.9: photos in private messages ───────────── */
    private const DM_PHOTO_MAX_BYTES = 8 * 1024 * 1024;
    private const DM_PHOTO_MAX_SIDE = 1280;

    public static function dmPhotoDir(): string
    {
        $d = dirname(__DIR__, 2) . '/storage/dm';
        if (!is_dir($d)) @mkdir($d, 0750, true);
        return $d;
    }

    /**
     * Send a photo. Only a real JPEG, PNG or WebP is accepted; it is redrawn at most 1280 px wide and saved as a
     * new JPEG, which drops any hidden data such as the camera's location. Stored outside the web folder.
     */
    public static function sendDmPhoto(array $user, int $to, string $tmpFile, ?int $stallId): array
    {
        $uid = (int)$user['id'];
        if ($to === $uid) throw new \InvalidArgumentException('That is you.');
        if (!\DB::fetch("SELECT 1 x FROM users WHERE id=? AND status='active'", [$to])) throw new \InvalidArgumentException('That person is not available.');
        if (in_array($to, self::blockedIds($uid), true)) throw new \InvalidArgumentException('You cannot message this person.');
        $ban = \DB::fetch('SELECT until_at FROM world_chat_bans WHERE user_id=? AND until_at > NOW()', [$uid]);
        if ($ban) throw new \InvalidArgumentException('You cannot chat until ' . substr($ban['until_at'], 0, 16) . '.');
        $n = (int)(\DB::fetch('SELECT COUNT(*) n FROM world_dm WHERE sender=? AND photo IS NOT NULL AND created_at > (NOW() - INTERVAL 10 MINUTE)', [$uid])['n'] ?? 0);
        if ($n >= 6) throw new \InvalidArgumentException('Slow down: you can send 6 photos every 10 minutes.');
        if (!is_file($tmpFile) || filesize($tmpFile) === 0) throw new \InvalidArgumentException('Choose a photo to send.');
        if (filesize($tmpFile) > self::DM_PHOTO_MAX_BYTES) throw new \InvalidArgumentException('That photo is too large (8 MB at most).');
        $info = @getimagesize($tmpFile);
        $type = $info[2] ?? 0;
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmpFile),
            IMAGETYPE_PNG => @imagecreatefrompng($tmpFile),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpFile) : false,
            default => false,
        };
        if (!$src) throw new \InvalidArgumentException('That file is not a photo. Send a JPEG, PNG or WebP picture.');
        // phone photos are often stored sideways with a rotation note: turn them upright before the note is dropped
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (int)((@exif_read_data($tmpFile) ?: [])['Orientation'] ?? 1);
            $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; } }
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $k = min(1, self::DM_PHOTO_MAX_SIDE / max($w, $h));
        $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        $name = bin2hex(random_bytes(16)) . '.jpg';
        $ok = @imagejpeg($out, self::dmPhotoDir() . '/' . $name, 82);
        imagedestroy($out);
        if (!$ok) { error_log('dm photo: storage/dm is not writable'); throw new \InvalidArgumentException('The photo could not be saved right now. Please try again later.'); }
        [$a, $b] = $uid < $to ? [$uid, $to] : [$to, $uid];
        $id = (int)\DB::insert('INSERT INTO world_dm (a_user,b_user,sender,body,stall_id,photo) VALUES (?,?,?,?,?,?)', [$a, $b, $uid, '📷 Photo', $stallId ?: null, $name]);
        if ($stallId) \DB::run('INSERT INTO world_stall_daily (stall_id,day,chats) VALUES (?,CURDATE(),1) ON DUPLICATE KEY UPDATE chats=chats+1', [$stallId]);
        return ['id' => $id, 'body' => '📷 Photo', 'photo' => self::dmPhotoUrl($id)];
    }

    public static function dmPhotoUrl(int $id): string { return 'api/world.php?action=dm_photo&id=' . $id; }

    /** The photo file of message $id, only for the two people in that conversation (null for anyone else). */
    public static function dmPhotoPath(int $uid, int $id): ?string
    {
        $r = \DB::fetch('SELECT photo FROM world_dm WHERE id=? AND (a_user=? OR b_user=?) AND photo IS NOT NULL', [$id, $uid, $uid]);
        if (!$r || !preg_match('/^[a-f0-9]{32}\.jpg$/', (string)$r['photo'])) return null;
        $p = self::dmPhotoDir() . '/' . $r['photo'];
        return is_file($p) ? $p : null;
    }

    /** New private messages for me since an id (both directions), with the other person's first name. */
    public static function dmsFor(int $uid, int $since): array
    {
        $rows = \DB::fetchAll('SELECT d.id,d.a_user,d.b_user,d.sender,d.body,d.stall_id,d.photo,UNIX_TIMESTAMP(d.created_at) AS ts,u.name AS sender_name,o.name AS other_name FROM world_dm d JOIN users u ON u.id=d.sender JOIN users o ON o.id=IF(d.a_user=?,d.b_user,d.a_user)
            WHERE (d.a_user=? OR d.b_user=?) AND d.id>? ORDER BY d.id LIMIT 60', [$uid, $uid, $uid, $since]);
        $bl = self::blockedIds($uid);
        return array_values(array_map(function ($r) use ($uid) { $other = (int)$r['a_user'] === $uid ? (int)$r['b_user'] : (int)$r['a_user'];
            return ['id' => (int)$r['id'], 'with' => $other, 'mine' => (int)$r['sender'] === $uid, 'name' => explode(' ', trim($r['sender_name']))[0], 'other' => explode(' ', trim((string)$r['other_name']))[0], 'body' => $r['body'], 'stall_id' => $r['stall_id'] ? (int)$r['stall_id'] : null, 'ts' => (int)$r['ts'],
                'photo' => !empty($r['photo']) ? self::dmPhotoUrl((int)$r['id']) : null]; },
            array_filter($rows, fn($r) => !in_array((int)$r['sender'], $bl, true))));
    }

    /* ───────────── ephemeral clean-up ───────────── */
    /** Deletes conversations that have been quiet for keepMinutes(). Cheap; safe to call often. */
    public static function purge(): array
    {
        $k = self::keepMinutes();
        $a = \DB::run("DELETE c FROM world_chat c JOIN (SELECT city_id, IFNULL(market_id,0) mk, MAX(created_at) last FROM world_chat GROUP BY city_id, IFNULL(market_id,0)) t
            ON t.city_id=c.city_id AND t.mk=IFNULL(c.market_id,0) WHERE t.last < NOW() - INTERVAL $k MINUTE");
        $old = "SELECT d.photo FROM world_dm d JOIN (SELECT a_user,b_user,MAX(created_at) last FROM world_dm GROUP BY a_user,b_user) t ON t.a_user=d.a_user AND t.b_user=d.b_user WHERE t.last < NOW() - INTERVAL $k MINUTE AND d.photo IS NOT NULL";
        foreach (\DB::fetchAll($old) as $ph) {
            if (preg_match('/^[a-f0-9]{32}\.jpg$/', (string)$ph['photo'])) @unlink(self::dmPhotoDir() . '/' . $ph['photo']);
        }
        $b = \DB::run("DELETE d FROM world_dm d JOIN (SELECT a_user,b_user,MAX(created_at) last FROM world_dm GROUP BY a_user,b_user) t ON t.a_user=d.a_user AND t.b_user=d.b_user WHERE t.last < NOW() - INTERVAL $k MINUTE");
        $c = \DB::run('DELETE FROM world_chat_reports WHERE created_at < NOW() - INTERVAL 7 DAY');
        return ['chat' => $a, 'dm' => $b, 'reports' => $c];
    }
}
