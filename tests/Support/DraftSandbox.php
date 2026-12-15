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

    /**
     * Install a fake vendor/bin/pest that prints some text, copies the given JUnit report
     * to the --log-junit path, records its arguments in pest-arguments.json and exits with the given code
     */
    public static function fakePest(string $junitReport, int $exitCode = 0, string $consoleOutput = "FAKE PEST OUTPUT\n"): void
    {
        File::put(base_path('fake-junit.xml'), $junitReport);
        File::put(base_path('fake-console-output.txt'), $consoleOutput);
        File::ensureDirectoryExists(base_path('vendor/bin'));

        $script = <<<'PHP'
            #!/usr/bin/env php
            <?php
            $root = dirname(__DIR__, 2);
            file_put_contents($root . '/pest-arguments.json', json_encode(array_slice($argv, 1)));
            echo file_get_contents($root . '/fake-console-output.txt');
            foreach ($argv as $argument) {
                if (str_starts_with($argument, '--log-junit=')) {
                    copy($root . '/fake-junit.xml', substr($argument, strlen('--log-junit=')));
                }
            }
            exit(EXIT_CODE);

            PHP;

        File::put(base_path('vendor/bin/pest'), str_replace('EXIT_CODE', (string) $exitCode, $script));
        chmod(base_path('vendor/bin/pest'), 0755);
    }

    /**
     * Arguments received by the fake Pest binary
     *
     * @return list<string>
     */
    public static function fakePestArguments(): array
    {
        /** @var list<string> $arguments */
        $arguments = json_decode(File::get(base_path('pest-arguments.json')), true);

        return $arguments;
    }
}
