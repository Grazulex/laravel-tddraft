<?php

declare(strict_types=1);

use Grazulex\LaravelTddraft\Services\StatusTracker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Support\DraftSandbox;

/**
 * Write a draft file under tests/TDDraft of the sandbox
 */
function writeStatusTrackingDraft(string $relativePath, string $reference, string $tests): void
{
    $path = base_path('tests/TDDraft/' . $relativePath);
    File::ensureDirectoryExists(dirname($path));
    File::put($path, <<<PHP
        <?php

        /**
         * TDDraft Test: {$relativePath}
         *
         * Reference: {$reference}
         */

        {$tests}

        PHP);
}

/**
 * Run tdd:test without printing the Pest output and return the command output
 */
function runTddTestQuietly(): string
{
    ob_start();
    Artisan::call('tdd:test');
    ob_end_clean();

    return Artisan::output();
}

/**
 * Status of every tracked draft
 *
 * @return array<string, string>
 */
function trackedStatuses(): array
{
    $statuses = (new StatusTracker)->getAllTestStatuses();
    ksort($statuses);

    return $statuses;
}

beforeEach(function (): void {
    DraftSandbox::create();
});

afterEach(function (): void {
    DraftSandbox::destroy();
});

it('records the statuses of a real Pest JUnit report', function (): void {
    // Drafts the fixture report was generated from, with Pest 5
    writeStatusTrackingDraft('LoginTest.php', 'tdd-20240101120000-Abc123', <<<'PHP'
        it('user can login', function (): void {
            expect(true)->toBeTrue();
        });

        it('remembers the user', function (): void {
            expect(true)->toBeTrue();
        });
        PHP);
    writeStatusTrackingDraft('Auth/LogoutTest.php', 'tdd-20240102120000-Def456', <<<'PHP'
        it('user can logout', function (): void {
            expect(false)->toBeTrue();
        });
        PHP);
    writeStatusTrackingDraft('PriceTest.php', 'tdd-20240103120000-Ghi789', <<<'PHP'
        it('price is computed', function (): void {
            expect(true)->toBeTrue();
        })->skip('later');

        it('price has vat', function (): void {
            expect(true)->toBeTrue();
        })->todo();

        it('price is rounded', function (): void {
            $this->markTestIncomplete('wip');
        });
        PHP);
    writeStatusTrackingDraft('ErrorTest.php', 'tdd-20240104120000-Jkl012', <<<'PHP'
        test('order total', function (): void {
            throw new RuntimeException('Boom');
        });
        PHP);

    // The console output says otherwise: the JUnit report wins
    DraftSandbox::fakePest(
        File::get(__DIR__ . '/../Fixtures/pest-junit.xml'),
        1,
        "  ⨯ it user can login\n  ✓ it user can logout\n  ✓ order total\n",
    );

    $output = runTddTestQuietly();

    expect(trackedStatuses())->toBe([
        'tdd-20240101120000-Abc123' => 'passed',
        'tdd-20240102120000-Def456' => 'failed',
        'tdd-20240103120000-Ghi789' => 'skipped',
        'tdd-20240104120000-Jkl012' => 'error',
    ]);
    expect($output)->toContain('Updated status: tdd-20240101120000-Abc123 -> passed');
    expect($output)->toContain('Updated status: tdd-20240104120000-Jkl012 -> error');
    expect(substr_count($output, 'Updated status: tdd-20240101120000-Abc123'))->toBe(1);
});

it('gives a draft the worst status of its tests', function (): void {
    writeStatusTrackingDraft('CartTest.php', 'tdd-20240105120000-Mno345', <<<'PHP'
        it('adds an item', function (): void {});
        it('removes an item', function (): void {});
        it('empties the cart', function (): void {});
        PHP);

    DraftSandbox::fakePest(<<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <testsuites>
          <testsuite name="Tests\TDDraft\CartTest" file="tests/TDDraft/CartTest.php" tests="3" assertions="2" errors="0" failures="1" skipped="1" time="0.003000">
            <testcase name="it adds an item" file="tests/TDDraft/CartTest.php::it adds an item" class="Tests\TDDraft\CartTest" classname="Tests.TDDraft.CartTest" assertions="1" time="0.001000"/>
            <testcase name="it removes an item" file="tests/TDDraft/CartTest.php::it removes an item" class="Tests\TDDraft\CartTest" classname="Tests.TDDraft.CartTest" assertions="1" time="0.001000">
              <failure type="PHPUnit\Framework\ExpectationFailedException">Failed asserting that false is true.</failure>
            </testcase>
            <testcase name="it empties the cart" file="tests/TDDraft/CartTest.php::it empties the cart" class="Tests\TDDraft\CartTest" classname="Tests.TDDraft.CartTest" assertions="0" time="0.001000">
              <skipped/>
            </testcase>
          </testsuite>
        </testsuites>
        XML, 1);

    runTddTestQuietly();

    expect(trackedStatuses())->toBe(['tdd-20240105120000-Mno345' => 'failed']);
});

it('matches test cases by file when two drafts share a test name', function (): void {
    writeStatusTrackingDraft('FirstTest.php', 'tdd-20240106120000-Pqr678', "it('works', function (): void {});");
    writeStatusTrackingDraft('SecondTest.php', 'tdd-20240107120000-Stu901', "it('works', function (): void {});");

    DraftSandbox::fakePest(<<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <testsuites>
          <testsuite name="Tests\TDDraft\FirstTest" file="tests/TDDraft/FirstTest.php" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="0.001000">
            <testcase name="it works" file="tests/TDDraft/FirstTest.php::it works" class="Tests\TDDraft\FirstTest" classname="Tests.TDDraft.FirstTest" assertions="1" time="0.001000"/>
          </testsuite>
          <testsuite name="Tests\TDDraft\SecondTest" file="tests/TDDraft/SecondTest.php" tests="1" assertions="1" errors="0" failures="1" skipped="0" time="0.001000">
            <testcase name="it works" file="tests/TDDraft/SecondTest.php::it works" class="Tests\TDDraft\SecondTest" classname="Tests.TDDraft.SecondTest" assertions="1" time="0.001000">
              <failure type="PHPUnit\Framework\ExpectationFailedException">Failed asserting that false is true.</failure>
            </testcase>
          </testsuite>
        </testsuites>
        XML, 1);

    runTddTestQuietly();

    expect(trackedStatuses())->toBe([
        'tdd-20240106120000-Pqr678' => 'passed',
        'tdd-20240107120000-Stu901' => 'failed',
    ]);
});

it('falls back to the test name, unless several drafts share it', function (): void {
    writeStatusTrackingDraft('LoginTest.php', 'tdd-20240101120000-Abc123', "it('user can login', function (): void {});");
    writeStatusTrackingDraft('FirstTest.php', 'tdd-20240106120000-Pqr678', "it('works', function (): void {});");
    writeStatusTrackingDraft('SecondTest.php', 'tdd-20240107120000-Stu901', "it('works', function (): void {});");

    // Neither the file nor the class point to a draft
    DraftSandbox::fakePest(<<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <testsuites>
          <testsuite name="Elsewhere" tests="2" assertions="2" errors="0" failures="1" skipped="0" time="0.002000">
            <testcase name="it user can login" file="Elsewhere::it user can login" class="Elsewhere" classname="Elsewhere" assertions="1" time="0.001000">
              <failure type="PHPUnit\Framework\ExpectationFailedException">Failed asserting that false is true.</failure>
            </testcase>
            <testcase name="it works" file="Elsewhere::it works" class="Elsewhere" classname="Elsewhere" assertions="1" time="0.001000"/>
          </testsuite>
        </testsuites>
        XML, 1);

    runTddTestQuietly();

    expect(trackedStatuses())->toBe(['tdd-20240101120000-Abc123' => 'failed']);
});

it('falls back to the console output when Pest writes no JUnit report', function (string $report): void {
    writeStatusTrackingDraft('LoginTest.php', 'tdd-20240101120000-Abc123', "it('user can login', function (): void {});");
    writeStatusTrackingDraft('Auth/LogoutTest.php', 'tdd-20240102120000-Def456', "it('user can logout', function (): void {});");
    writeStatusTrackingDraft('ErrorTest.php', 'tdd-20240104120000-Jkl012', "test('order total', function (): void {});");

    // Pest console format, with timings and trailing spaces
    DraftSandbox::fakePest($report, 1, implode("\n", [
        '   PASS  Tests\TDDraft\LoginTest',
        '  ✓ it user can login                                                   0.01s  ',
        '',
        '   FAIL  Tests\TDDraft\Auth\LogoutTest',
        '  ⨯ it user can logout                                                  0.02s  ',
        '   FAIL  Tests\TDDraft\ErrorTest',
        '  ⨯ order total',
        '',
    ]));

    runTddTestQuietly();

    expect(trackedStatuses())->toBe([
        'tdd-20240101120000-Abc123' => 'passed',
        'tdd-20240102120000-Def456' => 'failed',
        'tdd-20240104120000-Jkl012' => 'failed',
    ]);
})->with([
    'empty report' => [''],
    'invalid XML' => ['<testsuites><testcase'],
]);

it('does not parse the console output when the JUnit report has no test case', function (): void {
    writeStatusTrackingDraft('LoginTest.php', 'tdd-20240101120000-Abc123', "it('user can login', function (): void {});");

    DraftSandbox::fakePest(<<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <testsuites>
          <testsuite name="tddraft" tests="0" assertions="0" errors="0" failures="0" skipped="0" time="0.000000"/>
        </testsuites>
        XML, 0, "  ✓ it user can login\n");

    runTddTestQuietly();

    expect(trackedStatuses())->toBe([]);
});
