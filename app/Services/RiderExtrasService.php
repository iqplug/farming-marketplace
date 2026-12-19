<?php

namespace IqpBox\Services;

use IqpBox\Services\RiderService as R;

/**
 * v15.7 IQP Rider features riders know from delivery apps (Glovo and others), built on real data only:
 *  - tips: the buyer adds a tip from their IQP wallet after delivery; all of it goes to the rider;
 *  - bonuses paid by IQP: rush-hour % on the fee and a daily-target bonus (both 0 = off until staff set them);
 *  - shifts: 2-hour slots riders book for the next 7 days (optional cap per slot); riders on shift hear first;
 *  - busy areas: where deliveries were posted in the last 14 days (and open ones now), for the rider's map;
 *  - help chat between a rider and IQP staff;
 *  - licence expiry: reminders 30 and 7 days before, and no going online once it has expired;
 *  - automatic accept: the nearest free rider who switched it on gets a new delivery straight away;
 *  - levels from delivered jobs and buyer ratings: Gold riders see new deliveries at once, Silver after 30 s,
 *    Bronze after 60 s (riders on a booked shift count one level higher).
 */
final class RiderExtrasService
{
    public const TIP_MIN = 100; public const TIP_MAX = 20000;
    public const LEVELS = ['bronze' => 'Bronze', 'silver' => 'Silver', 'gold' => 'Gold'];
    private const EARLY = ['gold' => 0, 'silver' => 30, 'bronze' => 60];   // seconds a new delivery waits before this level sees it
    private const AUTO_KM = 5.0;
    private const TZ = 'Africa/Lagos';

    // ── settings ──────────────────────────────────────────────────────

    public static function bonusSettings(): array
    {
        $s = array_column(\DB::fetchAll("SELECT setting_key k, setting_value v FROM app_settings WHERE setting_key IN ('rider_rush_pct','rider_rush_hours','rider_daily_target','rider_daily_bonus','rider_slot_cap','rider_boost')"), 'v', 'k');
        return ['rush_pct' => max(0.0, min(200.0, (float)($s['rider_rush_pct'] ?? 0))), 'rush_hours' => self::hours((string)($s['rider_rush_hours'] ?? '07-10,16-19')),
            'rush_hours_text' => (string)($s['rider_rush_hours'] ?? '07-10,16-19'), 'daily_target' => max(0, (int)($s['rider_daily_target'] ?? 0)),
            'daily_bonus' => max(0.0, (float)($s['rider_daily_bonus'] ?? 0)), 'slot_cap' => max(0, (int)($s['rider_slot_cap'] ?? 0)), 'boost' => max(0.0, (float)($s['rider_boost'] ?? 200))];
    }

    /** "07-10,16-19" → [[7,10],[16,19]] (start hour inclusive, end exclusive, Lagos time). */
    public static function hours(string $txt): array
    {
        $out = [];
        foreach (explode(',', $txt) as $p) if (preg_match('/^\s*(\d{1,2})\s*-\s*(\d{1,2})\s*$/', $p, $m) && (int)$m[1] < (int)$m[2] && (int)$m[2] <= 24) $out[] = [(int)$m[1], (int)$m[2]];
        return $out;
    }

    public static function saveBonusSettings(array $in, int $adminId): array
    {
        $set = function (string $k, string $v) use ($adminId) {
            \DB::run('INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)', ['rider_' . $k, $v, $adminId]);
        };
        foreach (['rush_pct' => [0, 200], 'daily_target' => [0, 100], 'daily_bonus' => [0, 100000], 'slot_cap' => [0, 1000], 'boost' => [0, 10000]] as $k => [$lo, $hi]) {
            if (!isset($in[$k]) || $in[$k] === '') continue;
            if (!is_numeric($in[$k]) || (float)$in[$k] < $lo || (float)$in[$k] > $hi) throw new \DomainException("$k must be a number from $lo to $hi.");
            $set($k, (string)(0 + $in[$k]));
        }
        if (isset($in['rush_hours']) && $in['rush_hours'] !== '') {
            $t = preg_replace('/\s+/', '', (string)$in['rush_hours']);
            if (!self::hours($t) || count(self::hours($t)) !== count(explode(',', $t))) throw new \DomainException('Rush hours look like "07-10,16-19" (24-hour clock, Lagos time).');
            $set('rush_hours', $t);
        }
        return self::bonusSettings();
    }

    private static function now(): \DateTimeImmutable { return new \DateTimeImmutable('now', new \DateTimeZone(self::TZ)); }
    public static function isRush(?\DateTimeImmutable $t = null): bool
    {
        $b = self::bonusSettings(); if ($b['rush_pct'] <= 0) return false;
        $h = (int)($t ?? self::now())->format('G');
        foreach ($b['rush_hours'] as [$a, $z]) if ($h >= $a && $h < $z) return true;
        return false;
    }

    // ── bonuses (called by RiderService::earn) ────────────────────────

    /** Works out and stores the IQP bonus for a job that has just been earned. Returns [amount, note]. */
    public static function applyBonus(int $jobId): array
    {
        $b = self::bonusSettings();
        $j = \DB::fetch('SELECT * FROM rider_jobs WHERE id=?', [$jobId]);
        if (!$j || !$j['rider_id']) return [0.0, ''];
        $amt = 0.0; $notes = [];
        if ((float)($j['boost'] ?? 0) > 0) { $amt += (float)$j['boost']; $notes[] = 'IQP boost'; }   // v15.8: boost added while the delivery waited
        $at = $j['delivered_at'] ? new \DateTimeImmutable((string)$j['delivered_at'], new \DateTimeZone(self::TZ)) : self::now();
        if (self::isRush($at)) { $r = round((float)$j['fee'] * $b['rush_pct'] / 100, 2); if ($r > 0) { $amt += $r; $notes[] = 'rush hour +' . rtrim(rtrim(number_format($b['rush_pct'], 1), '0'), '.') . '%'; } }
        if ($b['daily_target'] > 0 && $b['daily_bonus'] > 0) {
            // "today" is the Lagos day, whatever time zone the database server keeps
            $since = self::now()->getTimestamp() - self::now()->setTime(0, 0)->getTimestamp();
            $n = (int)\DB::fetch('SELECT COUNT(*) n FROM rider_jobs WHERE rider_id=? AND earned_at IS NOT NULL AND earned_at >= NOW() - INTERVAL ? SECOND', [(int)$j['rider_id'], $since])['n'];
            if ($n === $b['daily_target']) { $amt += $b['daily_bonus']; $notes[] = $b['daily_target'] . ' deliveries today'; }
        }
        if ($amt > 0) \DB::run('UPDATE rider_jobs SET bonus=?, bonus_note=? WHERE id=?', [round($amt, 2), mb_substr(implode(', ', $notes), 0, 120), $jobId]);
        return [round($amt, 2), implode(', ', $notes)];
    }

    // ── tips ──────────────────────────────────────────────────────────

    public static function tip(int $buyerId, int $jobId, float $amount): array
    {
        $amount = round($amount, 2);
        if ($amount < self::TIP_MIN || $amount > self::TIP_MAX) throw new \DomainException('A tip can be from ₦' . number_format(self::TIP_MIN) . ' to ₦' . number_format(self::TIP_MAX) . '.');
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            $j = \DB::fetch('SELECT j.id, j.rider_id, j.status, j.tip, j.delivered_at, o.buyer_id, o.order_ref FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=? FOR UPDATE', [$jobId]);
            if (!$j || (int)$j['buyer_id'] !== $buyerId || !$j['rider_id']) throw new \DomainException('Delivery not found.');
            if (!in_array($j['status'], ['delivered', 'dropped'], true)) throw new \DomainException('You can tip once the goods are delivered.');
            if ((float)$j['tip'] > 0) throw new \DomainException('You already tipped for this delivery. Thank you!');
            if ($j['delivered_at'] && strtotime((string)$j['delivered_at']) < time() - 7 * 86400) throw new \DomainException('Tips close 7 days after delivery.');
            if (!WalletService::debit($buyerId, $amount, 'rider_tip', 'TIP-' . $jobId, 'Tip for the IQP Rider on ' . $j['order_ref'])) throw new \DomainException('Your IQP wallet does not have ₦' . number_format($amount) . '. Top it up first.');
            \DB::run('UPDATE rider_jobs SET tip=?, tipped_at=NOW() WHERE id=?', [$amount, $jobId]);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if (function_exists('createNotification')) createNotification((int)$j['rider_id'], 'payment', 'You got a ₦' . number_format($amount) . ' tip 🎉', 'The buyer of ' . $j['order_ref'] . ' tipped you. It is added to what you can withdraw.', riderUrl('?tab=earn'));
        return ['tip' => $amount];
    }

    // ── shifts ────────────────────────────────────────────────────────

    /** 2-hour slots from 06:00 to 22:00 for today and the next 6 days, with bookings and whether the rider has each. */
    public static function slots(int $riderId): array
    {
        $cap = self::bonusSettings()['slot_cap']; $now = self::now();
        $from = $now->setTime(0, 0); $to = $from->modify('+7 days');
        $count = array_column(\DB::fetchAll('SELECT starts_at, COUNT(*) n FROM rider_shifts WHERE starts_at >= ? AND starts_at < ? GROUP BY starts_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')]), 'n', 'starts_at');
        $mine = array_flip(array_column(\DB::fetchAll('SELECT starts_at FROM rider_shifts WHERE rider_id=? AND starts_at >= ?', [$riderId, $from->format('Y-m-d H:i:s')]), 'starts_at'));
        $days = [];
        for ($d = 0; $d < 7; $d++) {
            $day = $from->modify("+$d days"); $slots = [];
            for ($hh = 6; $hh < 22; $hh += 2) {
                $st = $day->setTime($hh, 0); $k = $st->format('Y-m-d H:i:s');
                if ($st->modify('+2 hours') <= $now) continue;   // already over
                $n = (int)($count[$k] ?? 0);
                $slots[] = ['start' => $k, 'label' => sprintf('%02d:00–%02d:00', $hh, $hh + 2), 'booked' => $n, 'full' => $cap > 0 && $n >= $cap && !isset($mine[$k]), 'mine' => isset($mine[$k]), 'now' => $st <= $now];
            }
            if ($slots) $days[] = ['date' => $day->format('Y-m-d'), 'label' => $d === 0 ? 'Today' : ($d === 1 ? 'Tomorrow' : $day->format('D j M')), 'slots' => $slots];
        }
        return ['days' => $days, 'cap' => $cap, 'on_shift' => self::onShift($riderId)];
    }

    public static function book(int $riderId, string $start): void
    {
        $t = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $start, new \DateTimeZone(self::TZ));
        if (!$t || (int)$t->format('i') !== 0 || (int)$t->format('G') < 6 || (int)$t->format('G') > 20 || (int)$t->format('G') % 2) throw new \DomainException('Choose one of the 2-hour slots shown.');
        $now = self::now();
        if ($t->modify('+2 hours') <= $now || $t > $now->setTime(0, 0)->modify('+7 days')) throw new \DomainException('That slot is not open for booking.');
        $cap = self::bonusSettings()['slot_cap'];
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            \DB::fetch('SELECT user_id FROM riders WHERE user_id=? FOR UPDATE', [$riderId]);
            if ($cap > 0 && (int)\DB::fetch('SELECT COUNT(*) n FROM rider_shifts WHERE starts_at=?', [$start])['n'] >= $cap) throw new \DomainException('This slot is full. Choose another one.');
            \DB::run('INSERT IGNORE INTO rider_shifts (rider_id, starts_at, ends_at) VALUES (?,?,?)', [$riderId, $start, $t->modify('+2 hours')->format('Y-m-d H:i:s')]);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function unbook(int $riderId, string $start): void
    {
        $t = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $start, new \DateTimeZone(self::TZ));
        if ($t && $t <= self::now()->modify('+1 hour')) throw new \DomainException('Cancel a shift at least 1 hour before it starts.');
        \DB::run('DELETE FROM rider_shifts WHERE rider_id=? AND starts_at=?', [$riderId, $start]);
    }

    public static function onShift(int $riderId): bool
    {
        if (!dbColumnExists('rider_shifts', 'starts_at')) return false;
        $n = self::now()->format('Y-m-d H:i:s');
        return (bool)\DB::fetch('SELECT id FROM rider_shifts WHERE rider_id=? AND starts_at <= ? AND ends_at > ?', [$riderId, $n, $n]);
    }

    // ── busy areas ────────────────────────────────────────────────────

    /** Cells of about 1.1 km where deliveries were posted in the last 14 days; open deliveries now count three times. */
    public static function heat(): array
    {
        $rows = \DB::fetchAll("SELECT ROUND(pickup_lat, 2) la, ROUND(pickup_lng, 2) lo, SUM(CASE WHEN status='open' THEN 3 ELSE 1 END) w, SUM(status='open') open_now
                               FROM rider_jobs WHERE created_at > NOW() - INTERVAL 14 DAY GROUP BY la, lo ORDER BY w DESC LIMIT 80");
        $max = max(1, (int)($rows[0]['w'] ?? 1));
        return array_map(fn($r) => ['lat' => (float)$r['la'], 'lng' => (float)$r['lo'], 'w' => round((int)$r['w'] / $max, 2), 'open' => (int)$r['open_now'], 'n' => (int)$r['w']], $rows);
    }

    // ── levels ────────────────────────────────────────────────────────

    public static function level(int $riderId): array
    {
        $done = (int)(\DB::fetch("SELECT COUNT(*) n FROM rider_jobs WHERE rider_id=? AND status IN ('delivered','dropped')", [$riderId])['n'] ?? 0);
        $rt = R::ratingOf($riderId, 0); $avg = $rt['average'];
        $lv = ($done >= 50 && ($avg === null || $avg >= 4.6)) ? 'gold' : (($done >= 10 && ($avg === null || $avg >= 4.2)) ? 'silver' : 'bronze');
        $next = $lv === 'bronze' ? ['level' => 'Silver', 'deliveries' => max(0, 10 - $done), 'rating' => 4.2] : ($lv === 'silver' ? ['level' => 'Gold', 'deliveries' => max(0, 50 - $done), 'rating' => 4.6] : null);
        return ['level' => $lv, 'label' => self::LEVELS[$lv], 'deliveries' => $done, 'rating' => $avg, 'next' => $next, 'early_seconds' => self::EARLY[$lv],
            'on_shift' => self::onShift($riderId)];
    }

    /** Seconds a brand-new delivery stays hidden from this rider (0 for Gold; a booked shift counts one level up). */
    public static function waitSeconds(int $riderId): int
    {
        $mine = self::rank($riderId);
        if ($mine >= 2) return 0;
        // only wait when a rider of a higher level is actually online, so nobody waits for riders who are not there
        $higher = 0;
        foreach (\DB::fetchAll("SELECT user_id FROM riders WHERE status='approved' AND online=1 AND user_id<>? AND loc_at > NOW() - INTERVAL 30 MINUTE LIMIT 200", [$riderId]) as $r)
            $higher = max($higher, self::rank((int)$r['user_id']));
        return $higher > $mine ? self::EARLY[['bronze', 'silver', 'gold'][$mine]] : 0;
    }

    /** 0 bronze, 1 silver, 2 gold; a booked shift on now counts one level up. */
    private static function rank(int $riderId): int
    {
        $l = self::level($riderId); $r = ['bronze' => 0, 'silver' => 1, 'gold' => 2][$l['level']];
        return min(2, $r + ($l['on_shift'] ? 1 : 0));
    }

    // ── automatic accept ──────────────────────────────────────────────

    /** For a new open job: the nearest online rider with automatic accept, free room and a big enough vehicle, within 5 km. */
    public static function autoAssign(int $jobId): ?int
    {
        $j = \DB::fetch("SELECT id, pickup_lat, pickup_lng FROM rider_jobs WHERE id=? AND status='open' AND rider_id IS NULL", [$jobId]);
        if (!$j) return null;
        $cands = [];
        foreach (\DB::fetchAll("SELECT user_id, lat, lng, licence_expires FROM riders WHERE status='approved' AND online=1 AND auto_accept=1 AND lat IS NOT NULL AND loc_at > NOW() - INTERVAL 30 MINUTE") as $r) {
            if ($r['licence_expires'] && $r['licence_expires'] < self::now()->format('Y-m-d')) continue;
            $d = R::straightKm((float)$r['lat'], (float)$r['lng'], (float)$j['pickup_lat'], (float)$j['pickup_lng']);
            if ($d <= self::AUTO_KM) $cands[] = [$d, (int)$r['user_id']];
        }
        sort($cands);
        foreach ($cands as [, $uid]) {
            try { R::accept($uid, $jobId); }
            catch (\DomainException $e) { continue; }   // full, too heavy, phone not confirmed, or someone else was first
            \DB::run('UPDATE rider_jobs SET auto_assigned=1 WHERE id=?', [$jobId]);
            if (function_exists('createNotification')) createNotification($uid, 'rider', 'New delivery accepted for you', 'Automatic accept took a delivery near you. Open IQP Rider to see the pickup.', riderUrl('?tab=active'));
            return $uid;
        }
        return null;
    }

    public static function setAuto(int $riderId, bool $on): void { \DB::run('UPDATE riders SET auto_accept=? WHERE user_id=?', [$on ? 1 : 0, $riderId]); }

    // ── licence ───────────────────────────────────────────────────────

    public static function setLicence(int $riderId, string $date): void
    {
        if ($date === '') { \DB::run('UPDATE riders SET licence_expires=NULL, licence_alerted=NULL WHERE user_id=?', [$riderId]); return; }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new \DomainException('Choose the expiry date on your licence.');
        if ($d < self::now()->setTime(0, 0)->modify('-1 year') || $d > self::now()->modify('+15 years')) throw new \DomainException('That expiry date does not look right.');
        \DB::run('UPDATE riders SET licence_expires=?, licence_alerted=NULL WHERE user_id=?', [$date, $riderId]);
    }

    public static function licenceExpired(int $riderId): bool
    {
        $r = \DB::fetch('SELECT licence_expires FROM riders WHERE user_id=?', [$riderId]);
        return $r && $r['licence_expires'] && $r['licence_expires'] < self::now()->format('Y-m-d');
    }

    /** Daily cron: reminders 30 and 7 days before expiry, and on the day it expires. */
    public static function licenceReminders(): int
    {
        if (!dbTableExists('riders')) return 0;
        $today = self::now()->setTime(0, 0); $n = 0;
        foreach (\DB::fetchAll("SELECT user_id, licence_expires, licence_alerted FROM riders WHERE status='approved' AND licence_expires IS NOT NULL") as $r) {
            $days = (int)$today->diff(new \DateTimeImmutable((string)$r['licence_expires'], new \DateTimeZone(self::TZ)))->format('%r%a');
            $step = $days <= 0 ? '0' : ($days <= 7 ? '7' : ($days <= 30 ? '30' : null));
            if ($step === null || $r['licence_alerted'] === $step) continue;
            $msg = $step === '0' ? 'Your driving licence has expired. Upload the new expiry date in IQP Rider → Profile to go online again.'
                : 'Your driving licence expires in ' . $days . ' day' . ($days === 1 ? '' : 's') . ' (' . $r['licence_expires'] . '). Renew it and update the date in IQP Rider → Profile.';
            if (function_exists('createNotification')) createNotification((int)$r['user_id'], 'alert', $step === '0' ? 'Licence expired' : 'Licence expires soon', $msg, riderUrl('?tab=me'));
            \DB::run('UPDATE riders SET licence_alerted=? WHERE user_id=?', [$step, (int)$r['user_id']]); $n++;
        }
        return $n;
    }

    // ── help chat ─────────────────────────────────────────────────────

    public static function supportThread(int $riderId, bool $markReadForRider = true): array
    {
        if ($markReadForRider) \DB::run('UPDATE rider_support SET read_at=NOW() WHERE rider_id=? AND from_staff=1 AND read_at IS NULL', [$riderId]);
        return array_map(fn($m) => ['id' => (int)$m['id'], 'mine' => !(int)$m['from_staff'], 'body' => $m['body'], 'job_id' => $m['job_id'] ? (int)$m['job_id'] : null, 'at' => $m['created_at']],
            \DB::fetchAll('SELECT id, job_id, from_staff, body, created_at FROM rider_support WHERE rider_id=? ORDER BY id DESC LIMIT 100', [$riderId]));
    }

    public static function supportSend(int $riderId, string $body, ?int $jobId = null, ?int $staffId = null): void
    {
        $body = trim(preg_replace('/[ \t]+/', ' ', strip_tags($body)));
        if (mb_strlen($body) < 2) throw new \DomainException('Write your message first.');
        if ($jobId && !\DB::fetch('SELECT id FROM rider_jobs WHERE id=? AND rider_id=?', [$jobId, $riderId])) $jobId = null;
        \DB::insert('INSERT INTO rider_support (rider_id, job_id, from_staff, staff_id, body) VALUES (?,?,?,?,?)', [$riderId, $jobId, $staffId ? 1 : 0, $staffId, mb_substr($body, 0, 1000)]);
        if ($staffId) { if (function_exists('createNotification')) createNotification($riderId, 'message', 'IQP replied to you', mb_substr($body, 0, 140), riderUrl('?tab=me&help=1')); }
        elseif (function_exists('notifyAdmin')) notifyAdmin('Rider needs help', self::name($riderId) . ($jobId ? ' (delivery #' . $jobId . ')' : '') . ': ' . mb_substr($body, 0, 200));
    }

    private static function name(int $uid): string { return (string)(\DB::fetch('SELECT name FROM users WHERE id=?', [$uid])['name'] ?? 'A rider'); }

    /** Staff inbox: one row per rider, newest first, with unread counts. */
    public static function supportInbox(): array
    {
        return \DB::fetchAll('SELECT s.rider_id, u.name, MAX(s.id) last_id, MAX(s.created_at) last_at, SUM(s.from_staff=0 AND s.read_at IS NULL) unread,
                                     SUBSTRING_INDEX(GROUP_CONCAT(s.body ORDER BY s.id DESC SEPARATOR "\x1e"), "\x1e", 1) last_body
                              FROM rider_support s JOIN users u ON u.id=s.rider_id GROUP BY s.rider_id, u.name ORDER BY last_id DESC LIMIT 100');
    }

    public static function staffRead(int $riderId): array
    {
        \DB::run('UPDATE rider_support SET read_at=NOW() WHERE rider_id=? AND from_staff=0 AND read_at IS NULL', [$riderId]);
        return self::supportThread($riderId, false);
    }
}
