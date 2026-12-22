<?php

namespace App\Support\Import;

use Carbon\Carbon;

/**
 * One cell of a school's file, made into what the forms would save. Each
 * answers [value, what is wrong or null, a note or null]; an empty cell is
 * ['', null, null] and whether that will do is the caller's to say.
 */
class Clean
{
    /** An Excel day number: 1 = 1 Jan 1900. These are the years 1927 to 2064. */
    private const SERIAL_FROM = 10000;
    private const SERIAL_TO   = 60000;

    public static function text(string $raw, int $max, string $what): array
    {
        $value = trim($raw);

        // "-", "NA", "nil": the school's way of leaving it empty.
        if (self::blank($value)) {
            return ['', null, null];
        }

        return mb_strlen($value) > $max
            ? [$value, "{$what} may not be longer than {$max} characters.", null]
            : [$value, null, null];
    }

    /** A teacher's name: letters and spaces only, as the form takes it ("Mohd. Ali" → "Mohd Ali"). */
    public static function teacherName(string $raw): array
    {
        $value = trim($raw);
        if (self::blank($value)) {
            return ['', null, null];
        }

        $clean = trim((string) preg_replace('/\s+/', ' ', str_replace(['.', ',', '-', '_', '(', ')', '/', "'", '’', '`'], ' ', $value)));
        if (!preg_match('/^[A-Za-z ]+$/', $clean)) {
            return [$value, 'Name may contain only English letters and spaces.', null];
        }
        if (mb_strlen($clean) > 50) {
            return [$clean, 'Name may not be longer than 50 characters.', null];
        }

        return [$clean, null, $clean !== $value ? "Name saved as “{$clean}”" : null];
    }

    /** Ten digits, out of "+91 98765-43210", "09876543210" or "9876543210, 9123456780" (the first). */
    public static function mobile(string $raw): array
    {
        $value = trim($raw);
        if (self::blank($value)) {
            return ['', null, null];
        }
        if ($short = self::shortened($value)) {
            return [$value, $short, null];
        }

        $found = [];
        foreach (preg_split('/[,;\/&|]|\bor\b|\band\b/i', $value) as $part) {
            $digits = preg_replace('/\D/', '', $part);
            if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                $digits = substr($digits, 2);
            } elseif (strlen($digits) === 11 && $digits[0] === '0') {
                $digits = substr($digits, 1);
            }
            if (strlen($digits) === 10) {
                $found[] = $digits;
            }
        }
        $found = array_values(array_unique($found));

        if ($found === []) {
            return [$value, 'Mobile number must be exactly 10 digits.', null];
        }

        return [$found[0], null, count($found) > 1 ? "Two numbers given, {$found[0]} is used" : null];
    }

    /** Exactly so many digits: Aadhaar 12, Pincode 6. */
    public static function digits(string $raw, int $length, string $what): array
    {
        $value = trim($raw);
        if (self::blank($value)) {
            return ['', null, null];
        }
        if ($short = self::shortened($value)) {
            return [$value, $short, null];
        }

        $digits = preg_replace('/[\s\-.]/', '', $value);

        return preg_match('/^\d{' . $length . '}$/', $digits)
            ? [$digits, null, null]
            : [$value, "{$what} must be exactly {$length} digits.", null];
    }

    public static function email(string $raw): array
    {
        $value = \App\Models\User::cleanEmail($raw);
        if (self::blank($value)) {
            return ['', null, null];
        }
        if (mb_strlen($value) > 191 || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return [$value, 'Please enter a valid email address.', null];
        }

        return [$value, null, null];
    }

    public static function gender(string $raw): array
    {
        $value = ImportFields::plain($raw);
        if (self::blank($value)) {
            return ['', null, null];
        }

        $words = [
            'male'   => ['m', 'male', 'boy', 'b', 'man', 'mail', 'purush', 'ladka', 'balak', 'chhatra', 'पुरुष', 'लड़का', 'लडका', 'बालक', 'छात्र'],
            'female' => ['f', 'female', 'girl', 'g', 'woman', 'femail', 'mahila', 'ladki', 'balika', 'महिला', 'स्त्री', 'लड़की', 'लडकी', 'बालिका', 'छात्रा'],
            'other'  => ['o', 'other', 'others', 'transgender', 't', 'अन्य'],
        ];
        foreach ($words as $gender => $list) {
            if (in_array($value, $list, true)) {
                return [$gender, null, null];
            }
        }

        return [$raw, 'Gender must be Male, Female or Other.', null];
    }

    /**
     * A date as Y-m-d: Excel's own day number, 15/08/2014, 15-Aug-14,
     * 2014-08-15. Day first, as India writes it — unless $monthFirst, when the
     * file's column can only be read the American way (monthFirst()).
     */
    public static function date(string $raw, bool $monthFirst = false): array
    {
        $value = trim($raw);
        if (self::blank($value)) {
            return ['', null, null];
        }

        $wrong = [$value, "“{$value}” is not a date. Write it as 15/08/2014.", null];

        if (preg_match('/^\d{5}(\.\d+)?$/', $value)) {
            $serial = (int) $value;

            return $serial >= self::SERIAL_FROM && $serial <= self::SERIAL_TO
                ? [Carbon::create(1899, 12, 30)->addDays($serial)->toDateString(), null, null]
                : $wrong;
        }

        // A time after the date, as portals export it.
        $value = trim((string) preg_replace('/[T ]\d{1,2}:\d{2}(:\d{2})?(\.\d+)?\s*(am|pm|z)?$/i', '', $value));

        if (preg_match('/^(\d{4})[\/\-. ](\d{1,2})[\/\-. ](\d{1,2})$/', $value, $m)) {
            [$y, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/\-. ](\d{1,2})[\/\-. ](\d{4}|\d{2})$/', $value, $m)) {
            [$day, $month, $y] = [(int) $m[1], (int) $m[2], self::year($m[3])];
            if ($monthFirst) {
                [$day, $month] = [$month, $day];
            }
        } elseif (preg_match('/^(\d{1,2})(?:st|nd|rd|th)?[\/\-., ]*([a-z]{3,9})[\/\-., ]*(\d{4}|\d{2})$/i', $value, $m)) {
            [$day, $month, $y] = [(int) $m[1], self::month($m[2]), self::year($m[3])];
        } elseif (preg_match('/^([a-z]{3,9})[\/\-., ]*(\d{1,2})(?:st|nd|rd|th)?[\/\-., ]+(\d{4})$/i', $value, $m)) {
            [$day, $month, $y] = [(int) $m[2], self::month($m[1]), (int) $m[3]];
        } else {
            return $wrong;
        }

        return $month && checkdate($month, $day, $y) && $y >= 1900
            ? [sprintf('%04d-%02d-%02d', $y, $month, $day), null, null]
            : $wrong;
    }

    /**
     * Whether a column of dates is written month first (08/25/2014): some of
     * it can be read only so, and none of it only the other way.
     *
     * @param  iterable<string>  $values
     */
    public static function monthFirst(iterable $values): bool
    {
        $monthFirst = false;
        foreach ($values as $value) {
            if (preg_match('/^\s*(\d{1,2})[\/\-. ](\d{1,2})[\/\-. ]\d{2,4}/', (string) $value, $m)) {
                if ((int) $m[1] > 12) {
                    return false;
                }
                $monthFirst = $monthFirst || (int) $m[2] > 12;
            }
        }

        return $monthFirst;
    }

    /** "", "-", "N/A", "nil": nothing written. */
    public static function blank(string $value): bool
    {
        return in_array(mb_strtolower(trim($value, " \t.-_")), ['', 'na', 'n/a', 'n a', 'nil', 'null', 'none', 'not available'], true);
    }

    /** "1.23457E+11": the digits are gone from the file itself. */
    private static function shortened(string $value): ?string
    {
        return preg_match('/^\d(\.\d+)?E\+\d+$/i', $value)
            ? "Excel shortened this number to {$value}. Please type it in full."
            : null;
    }

    /** '14' → 2014, '88' → 1988: never a year still to come. */
    private static function year(string $year): int
    {
        if (strlen($year) === 4) {
            return (int) $year;
        }
        $full = 2000 + (int) $year;

        return $full > (int) now()->year ? $full - 100 : $full;
    }

    private static function month(string $name): int
    {
        $at = array_search(strtolower(substr($name, 0, 3)), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);

        return $at === false ? 0 : $at + 1;
    }
}
