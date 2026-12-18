<?php
// v14.9: a photo in a Farm World private message. Only real pictures are kept, re-saved (no hidden location data),
// stored outside the web folder, shown only to the two people, and deleted with the conversation.
use IqpBox\Services\ChatService;

$users = function () {
    $b = \DB::fetch("SELECT id,name,role FROM users WHERE email='t-buyer@test.local'");
    $s = \DB::fetch("SELECT id,name,role FROM users WHERE email='t-sellera@test.local'");
    $o = \DB::fetch("SELECT id,name,role FROM users WHERE email='t-super@test.local'");
    \DB::run('DELETE FROM world_dm WHERE (a_user IN (?,?) AND b_user IN (?,?))', [$b['id'], $s['id'], $b['id'], $s['id']]);
    \DB::run('DELETE FROM world_blocks WHERE (user_id=? AND blocked_id=?) OR (user_id=? AND blocked_id=?)', [$b['id'], $s['id'], $s['id'], $b['id']]);
    return [$b, $s, $o];
};
$jpeg = function (int $w = 1600, int $h = 1000): string {
    $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 200, 40, 30));
    $f = tempnam(sys_get_temp_dir(), 'dmp') . '.jpg'; imagejpeg($im, $f, 90); imagedestroy($im);
    // a fake "GPS" comment block, as a camera would add: the re-saved picture must not keep it
    $data = file_get_contents($f); $data = substr($data, 0, 2) . "\xFF\xFE\x00\x16GPS 7.3775N 3.9470E" . substr($data, 2); file_put_contents($f, $data);
    return $f;
};
return [
    'a real photo is accepted, made smaller, and loses its hidden data' => function () use ($users, $jpeg) {
        [$b, $s] = $users();
        $r = ChatService::sendDmPhoto($b, (int)$s['id'], $jpeg(), null);
        t_assert($r['id'] > 0 && $r['photo'] !== '', 'sent');
        $path = ChatService::dmPhotoPath((int)$s['id'], $r['id']);
        t_assert($path !== null && is_file($path), 'the seller can open it');
        t_assert(str_starts_with(realpath($path), realpath(dirname(__DIR__, 2) . '/storage')), 'stored in the private storage folder');
        [$w, $h] = getimagesize($path);
        t_assert(max($w, $h) <= 1280, "at most 1280 px ($w x $h)");
        t_assert(!str_contains(file_get_contents($path), 'GPS 7.3775N'), 'hidden data removed');
        $m = array_values(array_filter(ChatService::dmsFor((int)$s['id'], 0), fn($x) => $x['id'] === $r['id']))[0] ?? null;
        t_assert($m && str_contains($m['photo'], 'action=dm_photo') && $m['body'] === '📷 Photo', 'the message carries the photo link');
    },
    'only the two people in the conversation can open it' => function () use ($users, $jpeg) {
        [$b, $s, $o] = $users();
        $r = ChatService::sendDmPhoto($b, (int)$s['id'], $jpeg(400, 300), null);
        t_assert(ChatService::dmPhotoPath((int)$b['id'], $r['id']) !== null, 'sender');
        t_equal(ChatService::dmPhotoPath((int)$o['id'], $r['id']), null, 'anyone else: no');
    },
    'a file that is not a picture is refused' => function () use ($users) {
        [$b, $s] = $users();
        $f = tempnam(sys_get_temp_dir(), 'dmx') . '.jpg'; file_put_contents($f, "<?php echo 'hi'; ?>");
        try { ChatService::sendDmPhoto($b, (int)$s['id'], $f, null); $err = null; } catch (\InvalidArgumentException $e) { $err = $e->getMessage(); }
        t_assert($err !== null && str_contains($err, 'photo'), 'refused: ' . $err);
    },
    'a blocked person cannot be sent a photo' => function () use ($users, $jpeg) {
        [$b, $s] = $users();
        \DB::run('INSERT INTO world_blocks (user_id, blocked_id) VALUES (?,?)', [$s['id'], $b['id']]);
        try { ChatService::sendDmPhoto($b, (int)$s['id'], $jpeg(300, 200), null); $err = null; } catch (\InvalidArgumentException $e) { $err = $e->getMessage(); }
        \DB::run('DELETE FROM world_blocks WHERE user_id=? AND blocked_id=?', [$s['id'], $b['id']]);
        t_assert($err !== null, 'refused');
    },
    'the photo is deleted with the conversation' => function () use ($users, $jpeg) {
        [$b, $s] = $users();
        $r = ChatService::sendDmPhoto($b, (int)$s['id'], $jpeg(300, 200), null);
        $path = ChatService::dmPhotoPath((int)$b['id'], $r['id']);
        \DB::run('UPDATE world_dm SET created_at = NOW() - INTERVAL 2 DAY WHERE id=?', [$r['id']]);
        ChatService::purge();
        t_assert(!is_file($path), 'file removed');
        t_equal(\DB::fetch('SELECT id FROM world_dm WHERE id=?', [$r['id']]), null, 'message removed');
    },
];
