<?php

declare(strict_types=1);

use Grazulex\LaravelTddraft\Services\StatusTracker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Support\DraftSandbox;

/**
 * @return array<string, mixed>
 */
function decodeListJson(string $output): array
{
    /** @var array<string, mixed> $data */
    $data = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

    return $data;
}

beforeEach(function (): void {
    DraftSandbox::create();

    DraftSandbox::writeDraft('LoginTest.php', 'tdd-20240101120000-Abc123', 'user can login', 'feature');
    DraftSandbox::writeDraft('Auth/LogoutTest.php', 'tdd-20240102120000-Def456', 'user can logout', 'feature');
    DraftSandbox::writeDraft('PriceTest.php', 'tdd-20240103120000-Ghi789', 'price is computed', 'unit');

    (new StatusTracker)->saveStatus([
        'tdd-20240101120000-Abc123' => ['status' => 'passed', 'updated_at' => '2024-01-05T10:00:00+00:00', 'history' => []],
        'tdd-20240102120000-Def456' => ['status' => 'failed', 'updated_at' => '2024-01-06T10:00:00+00:00', 'history' => []],
    ]);
});

afterEach(function (): void {
    DraftSandbox::destroy();
});

it('defines the json option', function (): void {
    expect(Artisan::all()['tdd:list']->getDefinition()->hasOption('json'))->toBeTrue();
});

it('outputs the drafts as a stable JSON document and nothing else', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--json' => true]);

    expect($exitCode)->toBe(0);
    expect(Artisan::output())->toBe(<<<'JSON'
        {
            "total": 3,
            "filters": {
                "type": null,
                "path": null,
                "status": null,
                "reference": null
            },
            "tests": [
                {
                    "reference": "tdd-20240103120000-Ghi789",
                    "name": "price is computed",
                    "type": "unit",
                    "status": "unknown",
                    "status_updated_at": null,
                    "file": "PriceTest.php",
                    "path": "PriceTest.php",
                    "created": "2024-01-01 12:00:00"
                },
                {
                    "reference": "tdd-20240102120000-Def456",
                    "name": "user can logout",
                    "type": "feature",
                    "status": "failed",
                    "status_updated_at": "2024-01-06T10:00:00+00:00",
                    "file": "LogoutTest.php",
                    "path": "Auth/LogoutTest.php",
                    "created": "2024-01-01 12:00:00"
                },
                {
                    "reference": "tdd-20240101120000-Abc123",
                    "name": "user can login",
                    "type": "feature",
                    "status": "passed",
                    "status_updated_at": "2024-01-05T10:00:00+00:00",
                    "file": "LoginTest.php",
                    "path": "LoginTest.php",
                    "created": "2024-01-01 12:00:00"
                }
            ]
        }

        JSON);
});

it('gives the same output on every run', function (): void {
    Artisan::call('tdd:list', ['--json' => true]);
    $first = Artisan::output();

    Artisan::call('tdd:list', ['--json' => true]);

    expect(Artisan::output())->toBe($first);
});

it('applies and reports every filter in JSON', function (): void {
    $exitCode = Artisan::call('tdd:list', [
        '--json' => true,
        '--type' => 'feature',
        '--path' => 'Auth',
        '--status' => 'Failed,passed',
        '--reference' => 'def',
    ]);
    $data = decodeListJson(Artisan::output());

    expect($exitCode)->toBe(0);
    expect($data['filters'])->toBe([
        'type' => 'feature',
        'path' => 'Auth',
        'status' => ['failed', 'passed'],
        'reference' => 'def',
    ]);
    expect($data['total'])->toBe(1);
    expect($data['tests'])->toHaveCount(1);
    expect(data_get($data, 'tests.0.reference'))->toBe('tdd-20240102120000-Def456');
});

it('outputs an empty list when nothing matches', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--json' => true, '--status' => 'promoted']);
    $data = decodeListJson(Artisan::output());

    expect($exitCode)->toBe(0);
    expect($data['total'])->toBe(0);
    expect($data['tests'])->toBe([]);
});

it('outputs an empty list when there is no draft', function (): void {
    File::cleanDirectory(base_path('tests/TDDraft'));

    $exitCode = Artisan::call('tdd:list', ['--json' => true]);
    $data = decodeListJson(Artisan::output());

    expect($exitCode)->toBe(0);
    expect($data['total'])->toBe(0);
    expect($data['tests'])->toBe([]);
});

it('ignores the details option in JSON', function (): void {
    Artisan::call('tdd:list', ['--json' => true]);
    $compact = Artisan::output();

    Artisan::call('tdd:list', ['--json' => true, '--details' => true]);

    expect(Artisan::output())->toBe($compact);
});

it('outputs a JSON error on an invalid status', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--json' => true, '--status' => 'green']);
    $data = decodeListJson(Artisan::output());

    expect($exitCode)->toBe(1);
    expect(array_keys($data))->toBe(['error']);
    expect($data['error'])->toBe('Invalid --status value "green". Valid values: red, passed, failed, error, skipped, incomplete, promoted, unknown (comma separated).');
});

it('outputs a JSON error without TDDraft directory', function (): void {
    File::deleteDirectory(base_path('tests/TDDraft'));

    $exitCode = Artisan::call('tdd:list', ['--json' => true]);
    $data = decodeListJson(Artisan::output());

    expect($exitCode)->toBe(1);
    expect($data)->toBe(['error' => 'No TDDraft directory found. Run `php artisan tdd:init` first.']);
});

it('writes names as they are, without console formatting', function (): void {
    DraftSandbox::writeDraft('TagTest.php', 'tdd-20240109120000-Tag000', 'renders <info>tags</info> and "quotes" é', 'feature');

    Artisan::call('tdd:list', ['--json' => true, '--reference' => 'Tag000']);
    $data = decodeListJson(Artisan::output());

    expect(data_get($data, 'tests.0.name'))->toBe('renders <info>tags</info> and "quotes" é');
});

it('keeps the text output without the json option', function (): void {
    $exitCode = Artisan::call('tdd:list');
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    expect($output)->toContain('TDDraft Tests List');
    expect($output)->toContain('Total: 3 draft test(s)');
    expect($output)->not->toContain('"tests"');
});
