<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\File;

/**
 * Points the application base path to an empty temporary directory, so a test owns its tests/TDDraft tree
 */
final class DraftSandbox
{
    private static ?string $originalBasePath = null;

    private static ?string $temporaryBasePath = null;

    public static function create(): string
    {
        self::$originalBasePath = app()->basePath();
        self::$temporaryBasePath = sys_get_temp_dir() . '/tddraft_test_' . uniqid('', true);

        File::makeDirectory(self::$temporaryBasePath . '/tests/TDDraft', 0755, true);
        app()->setBasePath(self::$temporaryBasePath);

        return self::$temporaryBasePath;
    }

    public static function destroy(): void
    {
        if (self::$originalBasePath !== null) {
            app()->setBasePath(self::$originalBasePath);
        }

        if (self::$temporaryBasePath !== null) {
            File::deleteDirectory(self::$temporaryBasePath);
        }

        self::$originalBasePath = null;
        self::$temporaryBasePath = null;
    }

    /**
     * Write a draft test file under tests/TDDraft of the current base path
     */
    public static function writeDraft(string $relativePath, string $reference, string $name, string $type = 'feature'): string
    {
        $path = base_path('tests/TDDraft/' . $relativePath);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, <<<PHP
            <?php

            /**
             * TDDraft Test: {$name}
             *
             * Reference: {$reference}
             * Type: {$type}
             * Created: 2024-01-01 12:00:00
             */

            it('{$name}', function (): void {
                expect(true)->toBeTrue();
            })->group('tddraft', '{$type}', '{$reference}');

            PHP);

        return $path;
    }
}
