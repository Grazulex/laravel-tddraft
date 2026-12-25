<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec;

use Grazulex\LaravelTddraft\Support\DraftText;

/**
 * Writes spec values as PHP literals, so that they can never become code
 */
final class PhpValue
{
    public static function export(bool|float|int|string|null $value): string
    {
        if (is_string($value)) {
            // Control characters are escaped to keep every literal on one line
            if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                return '"' . addcslashes($value, "\0..\37\177\"\\\$") . '"';
            }

            return "'" . DraftText::singleQuoted($value) . "'";
        }

        return $value === null ? 'null' : var_export($value, true);
    }
}
