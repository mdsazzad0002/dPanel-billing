<?php

namespace App\Support;

/**
 * The country of an IP address, from the database files of the package geoip-database
 * (Debian and Ubuntu). So no address leaves this server.
 */
final class IpCountry
{
    /** In the order of the file. A1, A2, AP, EU and O1 are no countries. */
    private const CODES = '-- AP EU AD AE AF AG AI AL AM CW AO AQ AR AS AT AU AW AZ BA BB BD BE BF BG BH BI BJ BM BN BO BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR SX GA GB GD GE GF GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IN IO IQ IR IS IT JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR ST SV SY SZ TC TD TF TG TH TJ TK TM TN TO TL TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT RS ZA ZM ME ZW A1 A2 O1 AX GG IM JE BL MF BQ SS O1';

    /** Node numbers from here on are countries. */
    private const FIRST_COUNTRY = 16776960;

    /** Null when it is not known, such as for an address in a private network. */
    public static function of(?string $ip): ?string
    {
        $address = $ip === null ? false : @inet_pton($ip);
        if ($address === false) {
            return null;
        }
        $path = rtrim((string) config('billing.geoip_path'), '/').(strlen($address) === 4 ? '/GeoIP.dat' : '/GeoIPv6.dat');
        $file = is_readable($path) ? fopen($path, 'rb') : false;
        if ($file === false) {
            return null;
        }

        try {
            // Every node has two branches of three bytes: for a 0 and for a 1.
            $node = 0;
            for ($bit = 0; $bit < strlen($address) * 8; $bit++) {
                $isOne = (ord($address[$bit >> 3]) >> (7 - ($bit & 7))) & 1;
                fseek($file, $node * 6 + $isOne * 3);
                $branch = (string) fread($file, 3);
                if (strlen($branch) !== 3) {
                    return null;
                }
                $node = ord($branch[0]) | ord($branch[1]) << 8 | ord($branch[2]) << 16;
                if ($node >= self::FIRST_COUNTRY) {
                    $code = explode(' ', self::CODES)[$node - self::FIRST_COUNTRY] ?? '';

                    return in_array($code, Countries::codes(), true) ? $code : null;
                }
            }
        } finally {
            fclose($file);
        }

        return null;
    }
}
