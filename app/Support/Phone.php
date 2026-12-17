<?php

namespace IqpBox\Support;

/**
 * Phone numbers for a marketplace used across Africa and by export buyers.
 * A number is read together with a country and kept in international (E.164) form: +2348031234567.
 * Anything that cannot be read with confidence is refused (''), never guessed, so a text never goes to a stranger.
 *
 * Per country: name, dialling code, whether a leading 0 is a trunk prefix dropped in international form,
 * and the shortest and longest national number (without that 0), or the exact lengths allowed. Lengths follow the ITU numbering plans,
 * a little wide where a country mixes landline and mobile lengths.
 */
final class Phone
{
    /** iso => [name, dial, trunk 0, min, max] or [name, dial, trunk 0, [allowed lengths]] */
    private const C = [
        // Africa (every country with a Farm World town)
        'DZ' => ['Algeria', '213', true, 8, 9],          'AO' => ['Angola', '244', false, 9, 9],
        'BJ' => ['Benin', '229', false, 8, 10],          'BW' => ['Botswana', '267', false, 7, 8],
        'BF' => ['Burkina Faso', '226', false, 8, 8],    'BI' => ['Burundi', '257', false, 8, 8],
        'CM' => ['Cameroon', '237', false, 9, 9],        'CV' => ['Cape Verde', '238', false, 7, 7],
        'CF' => ['Central African Republic', '236', false, 8, 8], 'TD' => ['Chad', '235', false, 8, 8],
        'KM' => ['Comoros', '269', false, 7, 7],         'CI' => ["Côte d'Ivoire", '225', false, 10, 10],
        'DJ' => ['Djibouti', '253', false, 8, 8],        'CD' => ['DR Congo', '243', true, 9, 9],
        'EG' => ['Egypt', '20', true, 8, 10],            'GQ' => ['Equatorial Guinea', '240', false, 9, 9],
        'ER' => ['Eritrea', '291', true, 7, 7],          'SZ' => ['Eswatini', '268', false, 8, 8],
        'ET' => ['Ethiopia', '251', true, 9, 9],         'GA' => ['Gabon', '241', false, 7, 8],
        'GM' => ['Gambia', '220', false, 7, 7],          'GH' => ['Ghana', '233', true, 9, 9],
        'GN' => ['Guinea', '224', false, 8, 9],          'GW' => ['Guinea-Bissau', '245', false, 7, 9],
        'KE' => ['Kenya', '254', true, 9, 9],            'LS' => ['Lesotho', '266', false, 8, 8],
        'LR' => ['Liberia', '231', true, 7, 9],          'LY' => ['Libya', '218', true, 8, 9],
        'MG' => ['Madagascar', '261', true, 9, 9],       'MW' => ['Malawi', '265', true, 7, 9],
        'ML' => ['Mali', '223', false, 8, 8],            'MR' => ['Mauritania', '222', false, 8, 8],
        'MU' => ['Mauritius', '230', false, 7, 8],       'MA' => ['Morocco', '212', true, 9, 9],
        'MZ' => ['Mozambique', '258', false, 8, 9],      'NA' => ['Namibia', '264', true, 8, 9],
        'NE' => ['Niger', '227', false, 8, 8],           'NG' => ['Nigeria', '234', true, [8, 10]],
        'CG' => ['Republic of the Congo', '242', false, 9, 9], 'RW' => ['Rwanda', '250', true, 9, 9],
        'ST' => ['São Tomé and Príncipe', '239', false, 7, 7], 'SN' => ['Senegal', '221', false, 9, 9],
        'SC' => ['Seychelles', '248', false, 7, 7],      'SL' => ['Sierra Leone', '232', true, 8, 8],
        'SO' => ['Somalia', '252', true, 7, 9],          'ZA' => ['South Africa', '27', true, 9, 9],
        'SS' => ['South Sudan', '211', true, 9, 9],      'SD' => ['Sudan', '249', true, 9, 9],
        'TZ' => ['Tanzania', '255', true, 9, 9],         'TG' => ['Togo', '228', false, 8, 8],
        'TN' => ['Tunisia', '216', false, 8, 8],         'UG' => ['Uganda', '256', true, 9, 9],
        'ZM' => ['Zambia', '260', true, 9, 9],           'ZW' => ['Zimbabwe', '263', true, 8, 9],
        // Export markets and trading partners
        'US' => ['United States', '1', false, 10, 10],   'CA' => ['Canada', '1', false, 10, 10],
        'GB' => ['United Kingdom', '44', true, 9, 10],   'IE' => ['Ireland', '353', true, 7, 9],
        'DE' => ['Germany', '49', true, 6, 11],          'FR' => ['France', '33', true, 9, 9],
        'NL' => ['Netherlands', '31', true, 9, 9],       'BE' => ['Belgium', '32', true, 8, 9],
        'IT' => ['Italy', '39', false, 6, 11],           'ES' => ['Spain', '34', false, 9, 9],
        'PT' => ['Portugal', '351', false, 9, 9],        'CH' => ['Switzerland', '41', true, 9, 9],
        'TR' => ['Türkiye', '90', true, 10, 10],         'AE' => ['United Arab Emirates', '971', true, 8, 9],
        'SA' => ['Saudi Arabia', '966', true, 8, 9],     'QA' => ['Qatar', '974', false, 8, 8],
        'LB' => ['Lebanon', '961', true, 7, 8],          'IN' => ['India', '91', true, 10, 10],
        'CN' => ['China', '86', true, 10, 11],           'JP' => ['Japan', '81', true, 9, 10],
        'MY' => ['Malaysia', '60', true, 8, 10],         'SG' => ['Singapore', '65', false, 8, 8],
        'BR' => ['Brazil', '55', true, 10, 11],
        // v14.8: customers worldwide. Lengths are the national number without its trunk 0, a little wide where
        // mobile and landline lengths differ. Shared codes (+1, +7) resolve to the first country listed (US, Russia).
        'AL' => ['Albania', '355', true, 8, 9],
        'AD' => ['Andorra', '376', false, 6, 9],
        'AT' => ['Austria', '43', true, 4, 13],
        'BY' => ['Belarus', '375', false, 9, 9],
        'BA' => ['Bosnia and Herzegovina', '387', true, 8, 9],
        'BG' => ['Bulgaria', '359', true, 8, 9],
        'HR' => ['Croatia', '385', true, 8, 9],
        'CY' => ['Cyprus', '357', false, 8, 8],
        'CZ' => ['Czechia', '420', false, 9, 9],
        'DK' => ['Denmark', '45', false, 8, 8],
        'EE' => ['Estonia', '372', false, 7, 8],
        'FI' => ['Finland', '358', true, 5, 12],
        'GR' => ['Greece', '30', false, 10, 10],
        'HU' => ['Hungary', '36', false, 8, 9],
        'IS' => ['Iceland', '354', false, 7, 9],
        'LV' => ['Latvia', '371', false, 8, 8],
        'LI' => ['Liechtenstein', '423', false, 7, 9],
        'LT' => ['Lithuania', '370', false, 8, 8],
        'LU' => ['Luxembourg', '352', false, 4, 11],
        'MT' => ['Malta', '356', false, 8, 8],
        'MD' => ['Moldova', '373', true, 8, 8],
        'MC' => ['Monaco', '377', false, 8, 9],
        'ME' => ['Montenegro', '382', true, 8, 9],
        'MK' => ['North Macedonia', '389', true, 8, 8],
        'NO' => ['Norway', '47', false, 8, 8],
        'PL' => ['Poland', '48', false, 9, 9],
        'RO' => ['Romania', '40', true, 9, 9],
        'RU' => ['Russia', '7', false, 10, 10],
        'RS' => ['Serbia', '381', true, 8, 10],
        'SK' => ['Slovakia', '421', true, 9, 9],
        'SI' => ['Slovenia', '386', true, 8, 8],
        'SE' => ['Sweden', '46', true, 7, 10],
        'UA' => ['Ukraine', '380', true, 9, 9],
        'AM' => ['Armenia', '374', true, 8, 8],
        'AZ' => ['Azerbaijan', '994', true, 9, 9],
        'GE' => ['Georgia', '995', true, 9, 9],
        'BH' => ['Bahrain', '973', false, 8, 8],
        'IL' => ['Israel', '972', true, 8, 9],
        'JO' => ['Jordan', '962', true, 8, 9],
        'KW' => ['Kuwait', '965', false, 8, 8],
        'OM' => ['Oman', '968', false, 8, 8],
        'IQ' => ['Iraq', '964', true, 8, 10],
        'YE' => ['Yemen', '967', true, 7, 9],
        'PS' => ['Palestine', '970', true, 8, 9],
        'AF' => ['Afghanistan', '93', true, 9, 9],
        'BD' => ['Bangladesh', '880', true, 8, 10],
        'KH' => ['Cambodia', '855', true, 8, 9],
        'HK' => ['Hong Kong', '852', false, 8, 8],
        'ID' => ['Indonesia', '62', true, 8, 12],
        'KZ' => ['Kazakhstan', '7', false, 10, 10],
        'KG' => ['Kyrgyzstan', '996', true, 9, 9],
        'LA' => ['Laos', '856', true, 8, 10],
        'MO' => ['Macau', '853', false, 8, 8],
        'MV' => ['Maldives', '960', false, 7, 7],
        'MN' => ['Mongolia', '976', false, 8, 8],
        'MM' => ['Myanmar', '95', true, 7, 10],
        'NP' => ['Nepal', '977', true, 8, 10],
        'PK' => ['Pakistan', '92', true, 9, 10],
        'PH' => ['Philippines', '63', true, 8, 10],
        'KR' => ['South Korea', '82', true, 8, 10],
        'LK' => ['Sri Lanka', '94', true, 9, 9],
        'TW' => ['Taiwan', '886', true, 8, 9],
        'TJ' => ['Tajikistan', '992', false, 9, 9],
        'TH' => ['Thailand', '66', true, 8, 9],
        'TM' => ['Turkmenistan', '993', false, 8, 8],
        'UZ' => ['Uzbekistan', '998', false, 9, 9],
        'VN' => ['Vietnam', '84', true, 9, 10],
        'AU' => ['Australia', '61', true, 9, 9],
        'NZ' => ['New Zealand', '64', true, 8, 10],
        'FJ' => ['Fiji', '679', false, 7, 7],
        'PG' => ['Papua New Guinea', '675', false, 7, 8],
        'AR' => ['Argentina', '54', true, 10, 11],
        'BO' => ['Bolivia', '591', false, 8, 8],
        'CL' => ['Chile', '56', false, 9, 9],
        'CO' => ['Colombia', '57', false, 10, 10],
        'CR' => ['Costa Rica', '506', false, 8, 8],
        'EC' => ['Ecuador', '593', true, 8, 9],
        'SV' => ['El Salvador', '503', false, 8, 8],
        'GT' => ['Guatemala', '502', false, 8, 8],
        'GY' => ['Guyana', '592', false, 7, 7],
        'HT' => ['Haiti', '509', false, 8, 8],
        'HN' => ['Honduras', '504', false, 8, 8],
        'MX' => ['Mexico', '52', false, 10, 10],
        'NI' => ['Nicaragua', '505', false, 8, 8],
        'PA' => ['Panama', '507', false, 7, 8],
        'PY' => ['Paraguay', '595', true, 9, 9],
        'PE' => ['Peru', '51', false, 8, 9],
        'SR' => ['Suriname', '597', false, 6, 7],
        'UY' => ['Uruguay', '598', true, 8, 8],
        'VE' => ['Venezuela', '58', true, 10, 10],
        'JM' => ['Jamaica', '1', false, 10, 10],
        'TT' => ['Trinidad and Tobago', '1', false, 10, 10],
        'BB' => ['Barbados', '1', false, 10, 10],
        'BS' => ['Bahamas', '1', false, 10, 10],
        'DO' => ['Dominican Republic', '1', false, 10, 10],
    ];

    /** @return list<array{iso:string,name:string,dial:string,flag:string}> sorted by name */
    public static function countries(): array
    {
        $out = [];
        foreach (self::C as $iso => [$name, $dial]) {
            $out[] = ['iso' => $iso, 'name' => $name, 'dial' => $dial, 'flag' => self::flag($iso)];
        }
        usort($out, fn($a, $b) => strcmp(self::ascii($a['name']), self::ascii($b['name'])));
        return $out;
    }

    public static function known(string $iso): bool
    {
        return isset(self::C[strtoupper($iso)]);
    }

    /** International form (+…) of $raw read in country $iso, or '' when it cannot be read with confidence. */
    public static function e164(string $raw, string $iso = 'NG'): string
    {
        $iso = strtoupper(trim($iso));
        $t = trim($raw);
        if ($t === '' || preg_match('/[A-Za-z]/', $t)) return '';
        $d = preg_replace('/\D+/', '', $t) ?? '';
        if ($d === '') return '';
        if (str_starts_with($t, '+')) return self::international($d);
        if (str_starts_with($d, '00')) return self::international(substr($d, 2));
        $c = self::C[$iso] ?? null;
        if ($c === null) return '';
        [, $dial, $trunk] = $c;
        if ($d[0] === '0') {
            if ($trunk) {
                $n = substr($d, 1);
                return self::fits($n, $c) ? '+' . $dial . $n : '';
            }
            return self::fits($d, $c) ? '+' . $dial . $d : '';   // the 0 belongs to the number (Côte d'Ivoire)
        }
        if (self::fits($d, $c)) return '+' . $dial . $d;            // national number typed without its 0
        return self::international($d);                                     // a country code typed without the +
    }

    /** ISO code of an international number's country ('' if unknown). +1 is reported as US. */
    public static function countryOf(string $e164): string
    {
        $d = ltrim($e164, '+');
        foreach ([3, 2, 1] as $len) {
            foreach (self::C as $iso => $c) {
                if (strlen($c[1]) === $len && str_starts_with($d, $c[1])) return $iso;
            }
        }
        return '';
    }

    /** +234 ••• ••• ••67: enough to recognise your own number, not enough to read someone else's. */
    public static function mask(string $e164): string
    {
        $iso = self::countryOf($e164);
        $dial = $iso !== '' ? self::C[$iso][1] : substr(ltrim($e164, '+'), 0, 3);
        $n = substr(ltrim($e164, '+'), strlen($dial));
        if (strlen($n) < 4) return '+' . $dial . ' ••••';
        $s = str_repeat('•', strlen($n) - 2) . substr($n, -2);
        $groups = max(1, intdiv(mb_strlen($s), 3) - 1);
        $parts = [];
        for ($i = 0; $i < $groups; $i++) $parts[] = mb_substr($s, $i * 3, 3);
        $parts[] = mb_substr($s, $groups * 3);
        return '+' . $dial . ' ' . implode(' ', $parts);
    }

    private static function international(string $d): string
    {
        if (strlen($d) < 8 || strlen($d) > 15) return '';
        foreach ([3, 2, 1] as $len) {
            $code = substr($d, 0, $len);
            $match = array_filter(self::C, fn($c) => $c[1] === $code);
            if (!$match) continue;
            $n = substr($d, $len);
            foreach ($match as $c) {
                if (self::fits($n, $c)) return '+' . $d;
            }
            return '';   // a known country code with a number of the wrong length
        }
        return '+' . $d;  // a country outside the list: accepted as typed (8 to 15 digits)
    }

    private static function fits(string $n, array $c): bool
    {
        $len = strlen($n);
        return is_array($c[3]) ? in_array($len, $c[3], true) : ($len >= $c[3] && $len <= $c[4]);
    }

    private static function flag(string $iso): string
    {
        return mb_chr(0x1F1E6 + ord($iso[0]) - 65) . mb_chr(0x1F1E6 + ord($iso[1]) - 65);
    }

    private static function ascii(string $s): string
    {
        return strtr($s, ['ô' => 'o', 'ã' => 'a', 'í' => 'i', 'ü' => 'u', 'Ô' => 'O']);
    }
}
