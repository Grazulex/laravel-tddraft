<?php

declare(strict_types=1);

use Grazulex\LaravelTddraft\Services\StatusTracker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Support\DraftSandbox;

beforeEach(function (): void {
    DraftSandbox::create();

    DraftSandbox::writeDraft('LoginTest.php', 'tdd-20240101120000-Abc123', 'user can login', 'feature');
    DraftSandbox::writeDraft('Auth/LogoutTest.php', 'tdd-20240102120000-Def456', 'user can logout', 'feature');
    DraftSandbox::writeDraft('PriceTest.php', 'tdd-20240103120000-Ghi789', 'price is computed', 'unit');
    DraftSandbox::writeDraft('Auth/TokenTest.php', 'tdd-20240104120000-Jkl012', 'token expires', 'unit');

    $tracker = new StatusTracker;
    $tracker->updateTestStatus('tdd-20240101120000-Abc123', 'passed');
    $tracker->updateTestStatus('tdd-20240102120000-Def456', 'failed');
    $tracker->updateTestStatus('tdd-20240103120000-Ghi789', 'red');
    // tdd-20240104120000-Jkl012 has no recorded status
});

afterEach(function (): void {
    DraftSandbox::destroy();
});

it('defines the status and reference options', function (): void {
    $definition = Artisan::all()['tdd:list']->getDefinition();

    expect($definition->hasOption('status'))->toBeTrue();
    expect($definition->hasOption('reference'))->toBeTrue();
});

it('filters by status', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--status' => 'failed']);
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    expect($output)->toContain('tdd-20240102120000-Def456');
    expect($output)->not->toContain('tdd-20240101120000-Abc123');
    expect($output)->not->toContain('tdd-20240103120000-Ghi789');
    expect($output)->not->toContain('tdd-20240104120000-Jkl012');
    expect($output)->toContain('Total: 1 draft test(s)');
});

it('filters by several comma separated statuses, case insensitive', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--status' => 'Passed, RED']);
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    expect($output)->toContain('tdd-20240101120000-Abc123');
    expect($output)->toContain('tdd-20240103120000-Ghi789');
    expect($output)->not->toContain('tdd-20240102120000-Def456');
    expect($output)->toContain('Total: 2 draft test(s)');
});

it('matches tests without recorded status with the unknown status', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--status' => 'unknown']);
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    expect($output)->toContain('tdd-20240104120000-Jkl012');
    expect($output)->toContain('Total: 1 draft test(s)');
});

it('fails on an invalid status and lists the valid values', function (string $status): void {
    $exitCode = Artisan::call('tdd:list', ['--status' => $status]);
    $output = Artisan::output();

    expect($exitCode)->toBe(1);
    expect($output)->toContain('Invalid --status value');
    expect($output)->toContain('red, passed, failed, error, skipped, incomplete, promoted, unknown');
    expect($output)->not->toContain('tdd-2024');
})->with([
    'unknown value' => ['green'],
    'one invalid among valid ones' => ['passed,green'],
    'only separators' => [' , '],
]);

it('validates the status before looking for the TDDraft directory', function (): void {
    File::deleteDirectory(base_path('tests/TDDraft'));

    $exitCode = Artisan::call('tdd:list', ['--status' => 'green']);

    expect($exitCode)->toBe(1);
    expect(Artisan::output())->toContain('Invalid --status value');
});

it('filters by full reference', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--reference' => 'tdd-20240103120000-Ghi789']);
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    expect($output)->toContain('tdd-20240103120000-Ghi789');
    expect($output)->toContain('Total: 1 draft test(s)');
});

it('filters by partial reference, case insensitive', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--reference' => 'tdd-2024010']);
    expect($exitCode)->toBe(0);
    expect(Artisan::output())->toContain('Total: 4 draft test(s)');

    Artisan::call('tdd:list', ['--reference' => 'abc123']);
    $output = Artisan::output();

    expect($output)->toContain('tdd-20240101120000-Abc123');
    expect($output)->toContain('Total: 1 draft test(s)');
});

it('reports when no test matches the reference', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--reference' => 'tdd-19990101000000']);

    expect($exitCode)->toBe(0);
    expect(Artisan::output())->toContain('No TDDraft tests match your filters.');
});

it('combines status, reference, type and path filters', function (): void {
    Artisan::call('tdd:list', ['--status' => 'passed,failed', '--path' => 'Auth']);
    $output = Artisan::output();
    expect($output)->toContain('tdd-20240102120000-Def456');
    expect($output)->toContain('Total: 1 draft test(s)');

    Artisan::call('tdd:list', ['--status' => 'passed,failed,red', '--type' => 'feature', '--reference' => 'abc']);
    $output = Artisan::output();
    expect($output)->toContain('tdd-20240101120000-Abc123');
    expect($output)->toContain('Total: 1 draft test(s)');

    Artisan::call('tdd:list', ['--status' => 'red', '--type' => 'feature']);
    expect(Artisan::output())->toContain('No TDDraft tests match your filters.');
});

it('keeps the status filter in the detailed view', function (): void {
    $exitCode = Artisan::call('tdd:list', ['--status' => 'red', '--details' => true]);
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    expect($output)->toContain('tdd-20240103120000-Ghi789');
    expect($output)->toContain('🔴 Red');
    expect($output)->not->toContain('tdd-20240101120000-Abc123');
});
