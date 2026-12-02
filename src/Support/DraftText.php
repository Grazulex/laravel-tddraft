<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Support;

use Illuminate\Support\Str;

/**
 * Turns user given names and paths into safe parts of generated test files
 */
final class DraftText
{
    /**
     * Pattern of a TDDraft reference (tdd-YYYYMMDDHHIISS-XXXXXX)
     */
    public const string REFERENCE_PATTERN = '/^tdd-\d{14}-[a-zA-Z0-9]{6}$/';

    /**
     * Whether a value is a complete TDDraft reference
     */
    public static function isReference(string $value): bool
    {
        return preg_match(self::REFERENCE_PATTERN, $value) === 1;
    }

    /**
     * Text that can be written inside a doc comment: single line, cannot close the comment
     */
    public static function commentText(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', $text) ?? '';

        return str_replace('*/', '*\\/', trim($text));
    }

    /**
     * Content of a single-quoted PHP string (quotes and backslashes escaped)
     */
    public static function singleQuoted(string $text): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $text);
    }

    /**
     * StudlyCase file or class name made of letters, digits and underscores only
     */
    public static function studlyName(string $name): string
    {
        return preg_replace('/[^A-Za-z0-9_]/', '', Str::studly($name)) ?? '';
    }

    /**
     * Whether a relative path stays inside the directory it is appended to
     *
     * Absolute paths, drive letters, stream wrappers, ".." segments and NUL bytes are refused.
     */
    public static function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '://')) {
            return false;
        }

        if (str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            return false;
        }

        foreach (preg_split('#[/\\\\]+#', $path) ?: [] as $segment) {
            if ($segment === '..') {
                return false;
            }
        }

        return true;
    }
}
