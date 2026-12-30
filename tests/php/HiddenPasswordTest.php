<?php
// v15.17: accounts made without a password (social sign-up, agent-registered farmers) get a random hidden one. It must
// be text: PHP refuses a bcrypt password containing a zero byte, and raw random bytes hold one about 12% of the time,
// which crashed roughly one social sign-up in eight.

return [
    'no account is given raw random bytes as its password' => function () {
        $bad = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/app', FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() !== 'php') continue;
            foreach (file($f->getPathname()) as $n => $line) {
                if (preg_match('/password_hash\(\s*random_bytes\(/', $line)) $bad[] = basename($f->getPathname()) . ':' . ($n + 1);
            }
        }
        t_equal($bad, [], 'hidden passwords are made from text');
    },
    'a hidden password made the safe way is always accepted' => function () {
        for ($i = 0; $i < 300; $i++) {
            $h = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            t_assert(is_string($h) && str_starts_with($h, '$2y$'), 'hashed');
        }
    },
];
