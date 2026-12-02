<?php

declare(strict_types=1);

use Grazulex\LaravelTddraft\Services\StatusTracker;
use Grazulex\LaravelTddraft\Support\DraftText;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

function draftSafetyCleanup(): void
{
    File::deleteDirectory(base_path('tests/TDDraft'));
    File::deleteDirectory(base_path('escape-probe'));
    File::delete(File::glob(base_path('tests/Feature/*SafetyProbeTest.php')) ?: []);
}

/**
 * @return list<string>
 */
function draftSafetyFiles(): array
{
    if (! File::exists(base_path('tests/TDDraft'))) {
        return [];
    }

    $files = [];
    foreach (File::allFiles(base_path('tests/TDDraft')) as $file) {
        if ($file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }

    return $files;
}

function draftSafetyReference(string $file): string
{
    preg_match('/Reference: (tdd-\d{14}-[a-zA-Z0-9]{6})/', File::get($file), $matches);

    return $matches[1] ?? '';
}

/**
 * Functions called in a PHP file (outside comments and strings) whose name contains $needle
 *
 * @return list<string>
 */
function draftSafetyCalls(string $code, string $needle): array
{
    $calls = [];
    foreach (token_get_all($code, TOKEN_PARSE) as $token) {
        if (is_array($token) && in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) && str_contains($token[1], $needle)) {
            $calls[] = $token[1];
        }
    }

    return $calls;
}

beforeEach(fn () => draftSafetyCleanup());
afterEach(fn () => draftSafetyCleanup());

it('keeps quotes and comment markers of the draft name out of the generated code', function (string $name): void {
    expect(Artisan::call('tdd:make', ['name' => $name]))->toBe(0);

    $files = draftSafetyFiles();
    expect($files)->toHaveCount(1);

    expect(draftSafetyCalls(File::get($files[0]), 'phpinfo'))->toBe([])
        ->and(dirname($files[0]))->toBe(base_path('tests/TDDraft'));
})->with([
    'quote' => ["user's profile can be updated"],
    'comment end' => ['probe */ \phpinfo(); /* probe'],
    'backslash quote' => ["probe \\' . phpinfo() . '"],
]);

it('refuses a --path outside tests/TDDraft', function (string $path): void {
    expect(Artisan::call('tdd:make', ['name' => 'Escape', '--path' => $path]))->toBe(1)
        ->and(Artisan::output())->toContain('The --path option must be a relative path inside tests/TDDraft')
        ->and(File::exists(base_path('escape-probe/EscapeTest.php')))->toBeFalse();
})->with(['../../escape-probe', 'Auth/../../../escape-probe', '..\\..\\escape-probe']);

it('still accepts a sub-directory --path', function (): void {
    expect(Artisan::call('tdd:make', ['name' => 'Login works', '--path' => 'Auth/Login']))->toBe(0)
        ->and(File::exists(base_path('tests/TDDraft/Auth/Login/LoginWorksTest.php')))->toBeTrue();
});

it('refuses promotion targets outside the test suite', function (string $option): void {
    expect(Artisan::call('tdd:make', ['name' => 'Safety probe']))->toBe(0);
    $reference = draftSafetyReference(draftSafetyFiles()[0]);

    expect(Artisan::call('tdd:promote', ['reference' => $reference, $option => '../../escape-probe/Promoted', '--force' => true]))->toBe(1)
        ->and(Artisan::output())->toContain('must be a relative path inside tests/Feature')
        ->and(File::exists(base_path('escape-probe/Promoted.php')))->toBeFalse()
        ->and(draftSafetyFiles())->toHaveCount(1);
})->with(['--new-file', '--file']);

it('builds the promoted file name from the letters and digits of the draft name', function (): void {
    File::ensureDirectoryExists(base_path('tests/TDDraft'));
    $reference = 'tdd-20240101120000-Safe01';
    File::put(base_path('tests/TDDraft/OddNameTest.php'), "<?php

/**
 * TDDraft Test: ../../../escape-probe/Safety probe */
 *
 * Reference: {$reference}
 * Type: feature
 */

it('odd name', function (): void {
    expect(true)->toBeTrue();
})->group('tddraft', 'feature', '{$reference}');
");
    (new StatusTracker)->updateTestStatus($reference, 'passed');

    expect(Artisan::call('tdd:promote', ['reference' => $reference]))->toBe(0);

    $promoted = base_path('tests/Feature/escapeProbeSafetyProbeTest.php');

    expect(File::exists($promoted))->toBeTrue()
        ->and(File::exists(base_path('escape-probe')))->toBeFalse()
        ->and(draftSafetyCalls(File::get($promoted), 'escape'))->toBe([]);
});

it('only promotes the draft whose reference matches exactly', function (string $reference): void {
    expect(Artisan::call('tdd:make', ['name' => 'First safety probe']))->toBe(0)
        ->and(Artisan::call('tdd:promote', ['reference' => $reference, '--force' => true]))->toBe(1)
        ->and(draftSafetyFiles())->toHaveCount(1)
        ->and(File::glob(base_path('tests/Feature/*SafetyProbeTest.php')))->toBe([]);
})->with(['tdd-', 'tdd-20240101120000-abc', 'tdd-20240101120000-abcdef']);

it('does not pick a draft that only mentions the reference', function (): void {
    expect(Artisan::call('tdd:make', ['name' => 'Second safety probe']))->toBe(0);
    $second = draftSafetyReference(draftSafetyFiles()[0]);

    File::put(base_path('tests/TDDraft/AFirstMentionTest.php'), "<?php\n\n// See {$second}\nit('mentions', fn () => expect(true)->toBeTrue());\n");

    expect(Artisan::call('tdd:promote', ['reference' => $second, '--force' => true]))->toBe(0)
        ->and(File::exists(base_path('tests/TDDraft/AFirstMentionTest.php')))->toBeTrue()
        ->and(File::exists(base_path('tests/Feature/SecondSafetyProbeTest.php')))->toBeTrue();
});

it('escapes text for comments and single-quoted strings', function (): void {
    expect(DraftText::commentText("a */ b\nc"))->toBe('a *\/ b c')
        ->and(DraftText::singleQuoted("it's \\"))->toBe("it\\'s \\\\")
        ->and(DraftText::studlyName("user's profile/../x"))->toBe('UsersProfilex')
        ->and(DraftText::isSafeRelativePath('Auth/Login'))->toBeTrue()
        ->and(DraftText::isSafeRelativePath('../x'))->toBeFalse()
        ->and(DraftText::isSafeRelativePath('/etc'))->toBeFalse()
        ->and(DraftText::isSafeRelativePath('C:\\x'))->toBeFalse()
        ->and(DraftText::isSafeRelativePath('phar://x'))->toBeFalse()
        ->and(DraftText::isReference('tdd-20240101120000-abc123'))->toBeTrue()
        ->and(DraftText::isReference('tdd-'))->toBeFalse();
});
