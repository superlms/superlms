<?php

namespace App\Livewire\SuperAdmin\Concerns;

/**
 * Edit tabs whose Save only works once something on the page differs from
 * what is saved (user's ask, 2026-12-27): Terms & Conditions, Terms of Use,
 * Privacy Policy and About App. The browser compares while the person types
 * (partials/save-when-changed); hasChanges() is the same check here, so a
 * Save with nothing changed never touches the record or its date.
 */
trait SavesOnlyChanges
{
    /** What is saved now, by property name — as the edit tab opens with it. */
    abstract public function savedValues(): array;

    public function hasChanges(): bool
    {
        foreach ($this->savedValues() as $name => $value) {
            if (self::tidy($value) !== self::tidy($this->{$name})) {
                return true;
            }
        }

        return false;
    }

    /** Null, '' and a missing key are the same; so are the two kinds of line end and any order of keys. */
    private static function tidy(mixed $value): mixed
    {
        if (is_array($value)) {
            $value = array_map(self::tidy(...), $value);
            if (! array_is_list($value)) {
                $value = array_filter($value, fn ($v) => $v !== '');
                ksort($value);
            }

            return $value;
        }

        return str_replace(["\r\n", "\r"], "\n", (string) $value);
    }
}
