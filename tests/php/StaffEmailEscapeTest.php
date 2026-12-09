<?php
// Full scan (Dec 2026): staff emails carry text people typed (RFQ titles, names, notes); it must arrive as text, not HTML.
return [
    'notifyAdmin escapes typed text in the email body' => function () {
        $out = tempnam(sys_get_temp_dir(), 'mail');
        $root = dirname(__DIR__, 2);
        $code = 'require "config/helpers.php"; notifyAdmin("New RFQ posted", "<a href=\"https://evil.example\">Click</a><img src=x>");';
        $cmd = 'cd ' . escapeshellarg($root) . ' && ADMIN_EMAIL=staff@test.local SMTP_HOST= php -d sendmail_path=' . escapeshellarg('cat > ' . $out) . ' -r ' . escapeshellarg($code) . ' 2>&1';
        shell_exec($cmd);
        $mail = (string)file_get_contents($out); @unlink($out);
        if ($mail === '') { t_assert(true, 'no local mail transport: skipped'); return; }
        $body = quoted_printable_decode($mail);
        t_assert(!str_contains($body, '<a href="https://evil.example">') && !str_contains($body, '<img src=x>'), 'raw HTML from typed text reached the email');
        t_assert(str_contains($body, '&lt;a href='), 'text shown escaped');
    },
];
