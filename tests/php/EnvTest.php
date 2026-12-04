<?php
// .env loading (December 2026): a later line with a value replaces an earlier EMPTY line for the same name
// (copying .env.example leaves "APP_KEY=" near the top), but a value is never replaced and server values always win.
$run = function (string $envText, array $serverEnv, string $names): string {
    $f = tempnam(sys_get_temp_dir(), 'env'); file_put_contents($f, $envText);
    $pre = ''; foreach ($serverEnv as $k => $v) $pre .= $k . '=' . escapeshellarg($v) . ' ';
    $code = 'require "config/env.php"; foreach (explode(",", ' . var_export($names, true) . ') as $n) echo $n, "=", var_export(getenv($n), true), ";";';
    $out = shell_exec('cd ' . escapeshellarg(dirname(__DIR__, 2)) . ' && env -i PATH=/usr/bin:/bin ' . $pre . 'IQP_ENV_FILE=' . escapeshellarg($f) . ' php -r ' . escapeshellarg($code));
    unlink($f); return (string)$out;
};
return [
    'a later value fills an earlier empty line' => function () use ($run) {
        $out = $run("T_KEY=\nOTHER=1\nT_KEY=abc123\n", [], 'T_KEY');
        t_equal($out, "T_KEY='abc123';", 'later value used');
    },
    'a value is never replaced by a later line' => function () use ($run) {
        t_equal($run("T_KEY=first\nT_KEY=second\n", [], 'T_KEY'), "T_KEY='first';", 'first value kept');
        t_equal($run("T_KEY=first\nT_KEY=\n", [], 'T_KEY'), "T_KEY='first';", 'not emptied');
    },
    'a value set by the server is never overridden by .env' => function () use ($run) {
        t_equal($run("T_KEY=fromfile\n", ['T_KEY' => 'fromserver'], 'T_KEY'), "T_KEY='fromserver';", 'server wins');
        t_equal($run("T_KEY=fromfile\n", ['T_KEY' => ''], 'T_KEY'), "T_KEY='';", 'even an empty server value');
    },
    'a comment after an unquoted value is not part of the value' => function () use ($run) {
        $out = $run("T_ENV=production                 # production | local\nT_HASH=                   # the secret hash\nT_PW=ab#cd\nT_P2=#abc\nT_Q=\"x # y\"  # note\nT_S='p #q'\n", [], 'T_ENV,T_HASH,T_PW,T_P2,T_Q,T_S');
        t_equal($out, "T_ENV='production';T_HASH='';T_PW='ab#cd';T_P2='#abc';T_Q='x # y';T_S='p #q';", 'comments stripped, # inside a value or quotes kept');
    },
];
