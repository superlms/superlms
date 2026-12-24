<?php

namespace App\Support;

/**
 * How wide a text sets in the panel's sans face, in em — for a name that must
 * stay on one line whatever its length: the cell divides its own width by this
 * to get the size the name fits at (see super-admin/ledger's .lg-line).
 */
class OneLine
{
    public static function em(?string $text): float
    {
        $em = 0.0;
        foreach (mb_str_split(trim((string) $text)) as $char) {
            $em += match (true) {
                str_contains(" .,'’|!:;ijlI", $char)         => 0.31,
                str_contains('MWmw@&', $char)                => 0.88,
                (bool) preg_match('/\p{Mn}/u', $char)        => 0.0,
                (bool) preg_match('/\p{Lu}|\p{Lo}/u', $char) => 0.63,
                default                                      => 0.57,
            };
        }

        return max(1.0, round($em, 2));
    }
}
