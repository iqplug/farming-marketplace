<?php
use IqpBox\Validators\Validator;
// Checkup F-06: the unique/exists rules put table and column names into SQL, so only plain names are accepted.
return [
    'unique and exists work with plain table and column names' => function () {
        t_db_reset_fixture();
        t_assert(Validator::make(['email' => 't-buyer@test.local'], ['email' => 'exists:users:email'])->passes(), 'exists finds a real user');
        t_assert(Validator::make(['email' => 'nobody-here@test.local'], ['email' => 'unique:users:email'])->passes(), 'unique passes for a new email');
    },
    'a rule with SQL in the table or column name is refused' => function () {
        foreach (['unique:users;DROP TABLE users:email', 'exists:users:email = email OR 1', 'unique:users:email`--'] as $rule) {
            $thrown = false;
            try { Validator::make(['email' => 'x@test.local'], ['email' => $rule])->passes(); } catch (\InvalidArgumentException $e) { $thrown = true; }
            t_assert($thrown, 'refused: ' . $rule);
        }
    },
];
