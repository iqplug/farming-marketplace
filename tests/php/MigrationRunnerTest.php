<?php
// The migration runner must run every statement in a file, including the first one after a file's comment header.
// (Before v15.20 a statement whose part began with "--" lines was skipped whole: 051 and 052 lost their first command.)
use IqpBox\Database\MigrationRunner;

if (!function_exists('mr_split')) {
    function mr_split(string $sql): array {
        $m = new \ReflectionMethod(MigrationRunner::class, 'splitStatements');
        $m->setAccessible(true);
        return $m->invoke(new MigrationRunner(), $sql);
    }
}

return [
    'a statement after comment lines is kept, without the comments' => function () {
        $out = mr_split("-- header line one\n-- header line two\nALTER TABLE a MODIFY b SMALLINT NOT NULL;\nALTER TABLE c MODIFY d INT;\n");
        t_equal(count($out), 2, 'two statements');
        t_equal($out[0], 'ALTER TABLE a MODIFY b SMALLINT NOT NULL', 'first statement, comments removed');
        t_equal($out[1], 'ALTER TABLE c MODIFY d INT', 'second statement');
    },
    'a file that is one commented statement runs it' => function () {
        $out = mr_split("-- v15.19 note\nCREATE TABLE IF NOT EXISTS x (\n  id INT -- the key\n) ENGINE=InnoDB;\n");
        t_equal(count($out), 1, 'one statement');
        t_assert(str_starts_with($out[0], 'CREATE TABLE IF NOT EXISTS x'), 'it is the CREATE TABLE');
        t_assert(str_contains($out[0], 'id INT -- the key'), 'comments inside a statement stay');
    },
    'comment-only parts and blank parts are dropped' => function () {
        t_equal(mr_split("-- only a comment;\n\n;\n"), [], 'nothing to run');
    },
    'the real 051 and 052 files each give their first command' => function () {
        $d = dirname(__DIR__, 2) . '/database/migrations/';
        t_assert(str_starts_with(mr_split(file_get_contents($d . '051_grand_market_stalls.sql'))[0], 'ALTER TABLE world_stalls MODIFY slot'), '051 first');
        t_assert(str_starts_with(mr_split(file_get_contents($d . '052_otp_sends.sql'))[0], 'CREATE TABLE IF NOT EXISTS otp_sends'), '052 first');
    },
];
