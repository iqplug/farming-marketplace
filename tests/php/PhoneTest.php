<?php
// Phone numbers in many countries (December 2026): the site is used across Africa and by export buyers, so a number
// is read with the user's country and saved in international form (+…). Unclear numbers are refused, never guessed.
use IqpBox\Support\Phone;
return [
    'local numbers become international with the chosen country' => function () {
        $cases = [
            ['0803 123 4567', 'NG', '+2348031234567'],
            ['0712 345 678', 'KE', '+254712345678'],
            ['024 412 3456', 'GH', '+233244123456'],
            ['082 123 4567', 'ZA', '+27821234567'],
            ['0772 123 456', 'UG', '+256772123456'],
            ['07700 900123', 'GB', '+447700900123'],
            ['(202) 555-0143', 'US', '+12025550143'],
            ['07 07 12 34 56', 'CI', '+2250707123456'],   // Côte d'Ivoire: the 0 is part of the number
            ['6 71 23 45 67', 'CM', '+237671234567'],
        ];
        foreach ($cases as [$raw, $iso, $want]) t_equal(Phone::e164($raw, $iso), $want, "$raw in $iso");
    },
    'v14.8: customers worldwide, for example Poland, Sweden, Australia, Mexico and the Philippines' => function () {
        $cases = [
            ['512 345 678', 'PL', '+48512345678'],
            ['070-123 45 67', 'SE', '+46701234567'],
            ['0412 345 678', 'AU', '+61412345678'],
            ['55 1234 5678', 'MX', '+525512345678'],
            ['0917 123 4567', 'PH', '+639171234567'],
            ['+48 512 345 678', 'NG', '+48512345678'],
        ];
        foreach ($cases as [$raw, $iso, $want]) t_equal(Phone::e164($raw, $iso), $want, "$raw in $iso");
        $isos = array_column(Phone::countries(), 'iso');
        t_assert(count($isos) >= 170, 'about 170 countries listed, got ' . count($isos));
        t_equal(count($isos), count(array_unique($isos)), 'no country twice');
        t_equal(Phone::countryOf('+48512345678'), 'PL', 'a Polish number is Polish');
        t_equal(Phone::countryOf('+2348031234567'), 'NG', 'Nigeria still Nigeria');
        t_equal(Phone::e164('0803 123 4567', 'NG'), '+2348031234567', 'Nigerian local form unchanged');
        t_equal(Phone::e164('703 123 4567', 'NG'), '+2347031234567', 'Nigerian number without its 0 is not read as Russian (+7)');
    },
    'numbers typed with their country code keep it, whatever country is chosen' => function () {
        t_equal(Phone::e164('+254 712 345 678', 'NG'), '+254712345678', 'plus form');
        t_equal(Phone::e164('00254712345678', 'NG'), '+254712345678', '00 form');
        t_equal(Phone::e164('254712345678', 'NG'), '+254712345678', 'code without plus');
        t_equal(Phone::e164('2348031234567', 'NG'), '+2348031234567', 'Nigeria code without plus');
        t_equal(Phone::e164('+447700900123', 'KE'), '+447700900123', 'UK number chosen as Kenya');
    },
    'unclear or impossible numbers are refused' => function () {
        t_equal(Phone::e164('0712 345 678', 'NG'), '', 'a Kenyan local number read as Nigerian is too short');
        t_equal(Phone::e164('12345', 'NG'), '', 'too short');
        t_equal(Phone::e164('', 'NG'), '', 'empty');
        t_equal(Phone::e164('0803 123 4567', 'XX'), '', 'unknown country');
        t_equal(Phone::e164('+1234567890123456', 'NG'), '', 'longer than 15 digits');
        t_equal(Phone::e164('abc', 'NG'), '', 'letters');
    },
    'the country is found from an international number' => function () {
        t_equal(Phone::countryOf('+2348031234567'), 'NG', 'Nigeria');
        t_equal(Phone::countryOf('+254712345678'), 'KE', 'Kenya');
        t_equal(Phone::countryOf('+447700900123'), 'GB', 'UK');
        t_equal(Phone::countryOf('+12025550143'), 'US', '+1 is shown as US');
    },
    'a masked number shows only the code and the last two digits' => function () {
        t_equal(Phone::mask('+2348031234567'), '+234 ••• ••• ••67', 'masked');
    },
    'the country list has every African country used by Farm World towns and the main export markets' => function () {
        $iso = array_column(Phone::countries(), 'iso');
        foreach (['NG', 'GH', 'KE', 'ZA', 'UG', 'TZ', 'RW', 'ET', 'EG', 'MA', 'SN', 'CI', 'CM', 'ZM', 'ZW', 'GB', 'US', 'AE', 'CN', 'IN', 'DE', 'NL'] as $c) {
            t_assert(in_array($c, $iso, true), "$c in the list");
        }
        foreach (Phone::countries() as $c) t_assert($c['dial'] !== '' && $c['name'] !== '' && $c['flag'] !== '', 'complete: ' . $c['iso']);
    },
    'smsNumber uses the country and still assumes Nigeria when none is given' => function () {
        t_equal(smsNumber('0803 123 4567'), '+2348031234567', 'default Nigeria');
        t_equal(smsNumber('0712 345 678', 'KE'), '+254712345678', 'Kenya');
    },
];
