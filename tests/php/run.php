<?php
// Runs tests/php/*Test.php.  php tests/php/run.php [filter]
require __DIR__ . '/TestCase.php';
$filter = $argv[1] ?? '';
$pass = 0; $fail = 0;
foreach (glob(__DIR__ . '/*Test.php') as $file) {
    if ($filter !== '' && stripos(basename($file), $filter) === false) continue;
    $tests = require $file;
    foreach ($tests as $name => $fn) {
        try { $fn(); $pass++; echo "PASS " . basename($file, '.php') . " :: $name\n"; }
        catch (\Throwable $e) { $fail++; echo "FAIL " . basename($file, '.php') . " :: $name — " . $e->getMessage() . "\n"; }
    }
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
