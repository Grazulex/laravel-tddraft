<?php

declare(strict_types=1);

use Grazulex\LaravelTddraft\Services\StatusTracker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Support\DraftSandbox;

/**
 * @return array<string, mixed>
 */
function decodeTestJson(string $output): array
{
    /** @var array<string, mixed> $data */
    $data = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

    return $data;
}

/**
 * JUnit report in the format written by Pest
 */
function pestJUnitReport(): string
{
    return <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <testsuites>
          <testsuite name="tddraft" tests="4" assertions="3" errors="1" failures="1" skipped="1" time="0.040000">
            <testsuite name="Tests\TDDraft\LoginTest" file="tests/TDDraft/LoginTest.php" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="0.012000">
              <testcase name="it user can login" file="tests/TDDraft/LoginTest.php::it user can login" class="Tests\TDDraft\LoginTest" classname="Tests.TDDraft.LoginTest" assertions="1" time="0.012000"/>
            </testsuite>
            <testsuite name="Tests\TDDraft\Auth\LogoutTest" file="tests/TDDraft/Auth/LogoutTest.php" tests="1" assertions="1" errors="0" failures="1" skipped="0" time="0.020000">
              <testcase name="it user can logout" file="tests/TDDraft/Auth/LogoutTest.php::it user can logout" class="Tests\TDDraft\Auth\LogoutTest" classname="Tests.TDDraft.Auth.LogoutTest" assertions="1" time="0.020000">
                <failure type="PHPUnit\Framework\ExpectationFailedException">Failed asserting that false is true.</failure>
              </testcase>
            </testsuite>
            <testsuite name="Tests\TDDraft\PriceTest" file="Price (Tests\TDDraft\Price)" tests="1" assertions="0" errors="0" failures="0" skipped="1" time="0.000000">
              <testcase name="it price is computed" file="Price (Tests\TDDraft\Price)::it price is computed" class="Tests\TDDraft\PriceTest" classname="Tests.TDDraft.PriceTest" assertions="0" time="0.000000">
                <skipped/>
              </testcase>
            </testsuite>
            <testsuite name="Tests\TDDraft\OrphanTest" file="tests/TDDraft/OrphanTest.php" tests="1" assertions="1" errors="1" failures="0" skipped="0" time="0.008000">
              <testcase name="it has no reference" file="tests/TDDraft/OrphanTest.php::it has no reference" class="Tests\TDDraft\OrphanTest" classname="Tests.TDDraft.OrphanTest" assertions="1" time="0.008000">
                <error type="RuntimeException">Boom</error>
              </testcase>
            </testsuite>
          </testsuite>
        </testsuites>
        XML;
}

beforeEach(function (): void {
    DraftSandbox::create();

    DraftSandbox::writeDraft('LoginTest.php', 'tdd-20240101120000-Abc123', 'user can login', 'feature');
    DraftSandbox::writeDraft('Auth/LogoutTest.php', 'tdd-20240102120000-Def456', 'user can logout', 'feature');
    DraftSandbox::writeDraft('PriceTest.php', 'tdd-20240103120000-Ghi789', 'price is computed', 'unit');
});

afterEach(function (): void {
    DraftSandbox::destroy();
});

it('defines the json option', function (): void {
    expect(Artisan::all()['tdd:test']->getDefinition()->hasOption('json'))->toBeTrue();
});

it('outputs the results as a stable JSON document and nothing else', function (): void {
    DraftSandbox::fakePest(pestJUnitReport(), 1, "FAKE PEST OUTPUT\n  ✓ it user can login\n");

    $exitCode = Artisan::call('tdd:test', ['--json' => true]);

    expect($exitCode)->toBe(1);
    expect(Artisan::output())->toBe(<<<'JSON'
        {
            "success": false,
            "exit_code": 1,
            "filter": null,
            "summary": {
                "total": 4,
                "passed": 1,
                "failed": 1,
                "error": 1,
                "skipped": 1
            },
            "tests": [
                {
                    "reference": "tdd-20240101120000-Abc123",
                    "name": "it user can login",
                    "file": "tests/TDDraft/LoginTest.php",
                    "status": "passed",
                    "time": 0.012
                },
                {
                    "reference": "tdd-20240102120000-Def456",
                    "name": "it user can logout",
                    "file": "tests/TDDraft/Auth/LogoutTest.php",
                    "status": "failed",
                    "time": 0.02
                },
                {
                    "reference": "tdd-20240103120000-Ghi789",
                    "name": "it price is computed",
                    "file": null,
                    "status": "skipped",
                    "time": 0.0
                },
                {
                    "reference": null,
                    "name": "it has no reference",
                    "file": "tests/TDDraft/OrphanTest.php",
                    "status": "error",
                    "time": 0.008
                }
            ]
        }

        JSON);
});

it('reports a successful run and passes the filter to Pest', function (): void {
    DraftSandbox::fakePest(<<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <testsuites>
          <testsuite name="Tests\TDDraft\LoginTest" file="tests/TDDraft/LoginTest.php" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="0.012000">
            <testcase name="it user can login" file="tests/TDDraft/LoginTest.php::it user can login" class="Tests\TDDraft\LoginTest" classname="Tests.TDDraft.LoginTest" assertions="1" time="0.012000"/>
          </testsuite>
        </testsuites>
        XML);

    $exitCode = Artisan::call('tdd:test', ['--json' => true, '--filter' => 'login']);
    $data = decodeTestJson(Artisan::output());

    expect($exitCode)->toBe(0);
    expect($data['success'])->toBeTrue();
    expect($data['exit_code'])->toBe(0);
    expect($data['filter'])->toBe('login');
    expect($data['summary'])->toBe(['total' => 1, 'passed' => 1, 'failed' => 0, 'error' => 0, 'skipped' => 0]);
    expect(DraftSandbox::fakePestArguments())->toContain('--filter=login');
});

it('does not print the Pest output, the test list nor the status updates', function (): void {
    DraftSandbox::fakePest(pestJUnitReport(), 1, "FAKE PEST OUTPUT\n  ✓ it user can login\n  ⨯ it user can logout\n");

    Artisan::call('tdd:test', ['--json' => true, '--verbose' => true]);
    $output = Artisan::output();

    expect($output)->toStartWith('{');
    expect(rtrim($output))->toEndWith('}');
    expect($output)->not->toContain('FAKE PEST OUTPUT');
    expect($output)->not->toContain('Running TDDraft tests');
    expect($output)->not->toContain('Found TDDraft tests');
    expect($output)->not->toContain('Updated status');
    expect($output)->not->toContain('Executing:');
    decodeTestJson($output);

    // Status tracking still happens
    expect((new StatusTracker)->getTestStatus('tdd-20240102120000-Def456'))->toBe('failed');
});

it('builds the JSON from the JUnit report even when status tracking is disabled', function (): void {
    config()->set('tddraft.status_tracking.enabled', false);
    DraftSandbox::fakePest(pestJUnitReport(), 1);

    Artisan::call('tdd:test', ['--json' => true]);
    $data = decodeTestJson(Artisan::output());

    expect(data_get($data, 'summary.total'))->toBe(4);
    expect(collect(DraftSandbox::fakePestArguments())->contains(fn (string $argument): bool => str_starts_with($argument, '--log-junit=')))->toBeTrue();
    expect(File::exists(base_path('tests/TDDraft/.status.json')))->toBeFalse();
});

it('outputs an empty result when Pest writes no report', function (string $report): void {
    DraftSandbox::fakePest($report, 2, "PHP Parse error\n");

    $exitCode = Artisan::call('tdd:test', ['--json' => true]);
    $data = decodeTestJson(Artisan::output());

    expect($exitCode)->toBe(2);
    expect($data['success'])->toBeFalse();
    expect($data['exit_code'])->toBe(2);
    expect($data['summary'])->toBe(['total' => 0, 'passed' => 0, 'failed' => 0, 'error' => 0, 'skipped' => 0]);
    expect($data['tests'])->toBe([]);
})->with([
    'empty report' => [''],
    'invalid XML' => ['<testsuites><testcase'],
]);

it('outputs a JSON error when Pest is not installed', function (): void {
    $exitCode = Artisan::call('tdd:test', ['--json' => true]);
    $data = decodeTestJson(Artisan::output());

    expect($exitCode)->toBe(1);
    expect($data)->toBe(['error' => 'Pest is not installed. Please run: composer require pestphp/pest --dev']);
});

it('keeps the text output without the json option', function (): void {
    DraftSandbox::fakePest(pestJUnitReport(), 0);

    ob_start();
    $exitCode = Artisan::call('tdd:test');
    $pestOutput = (string) ob_get_clean();
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    expect($pestOutput)->toContain('FAKE PEST OUTPUT');
    expect($output)->toContain('Running TDDraft tests');
    expect($output)->toContain('TDDraft tests completed successfully');
    expect($output)->not->toContain('"summary"');
});
