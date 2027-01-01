<?php
// v15.24 (owner's request, 31 Dec 2026): the most-guessed passwords are refused when an account is made or a password
// is reset, whatever digits or symbols are added to the ends; the sign-up and reset screens show the same verdict live.
use IqpBox\Security\PasswordPolicy as P;

return [
    'common passwords are refused, with digits and symbols on the ends too' => function () {
        foreach (['password1', 'Password123!', 'qwerty2024', 'Lagos2026', 'iloveyou9', '12345678a', '11111111', '87654321Ab', 'Naija123'] as $bad) {
            t_assert(P::validate($bad) !== null, "$bad is refused");
        }
        t_assert(str_contains((string)P::validate('Password123'), 'too common'), 'the reason says why');
    },
    'good passwords still pass, and the old rules still apply' => function () {
        foreach (['Mango-River-Harvest-42', 'Okra7Tomato', 'yam basket 2027 sunrise'] as $good) {
            t_equal(P::validate($good), null, "$good passes");
        }
        t_assert(P::validate('short1') !== null, 'too short');
        t_assert(P::validate('nonumbersatall') !== null, 'needs a number');
    },
    'the list in the app matches the server list' => function () {
        $js = file_get_contents(dirname(__DIR__, 2) . '/src/app/30-auth.js');
        preg_match('/const PW_COMMON = new Set\(\[(.*?)\]\)/s', $js, $m);
        preg_match_all('/"([^"]+)"/', $m[1] ?? '', $w);
        t_equal($w[1], P::COMMON, 'same words, same order');
    },
];
