<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Console\Commands;

use Grazulex\LaravelTddraft\Console\Concerns\WritesJson;
use Grazulex\LaravelTddraft\Services\StatusTracker;
use Grazulex\LaravelTddraft\Support\StatusFormatter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class ListCommand extends Command
{
    use WritesJson;

    protected $signature = 'tdd:list 
                           {--type= : Filter by test type (feature|unit)}
                           {--path= : Filter by directory path}
                           {--status= : Filter by status, comma separated (red|passed|failed|error|skipped|incomplete|promoted|unknown)}
                           {--reference= : Filter by reference (partial match)}
                           {--details : Show detailed information}
                           {--json : Output the list as JSON}';

    /**
     * Statuses accepted by --status ("unknown" matches tests without recorded status)
     *
     * @var list<string>
     */
    private const array STATUSES = ['red', 'passed', 'failed', 'error', 'skipped', 'incomplete', 'promoted', 'unknown'];

    protected $description = 'List all TDDraft tests with their references and metadata';

    public function handle(): int
    {
        $statusFilter = $this->parseStatusFilter();

        if ($statusFilter === false) {
            if ($this->option('json')) {
                $this->writeJsonError($this->invalidStatusMessage());
            } else {
                $this->error('❌ ' . $this->invalidStatusMessage());
            }

            return self::FAILURE;
        }

        $tddraftPath = base_path('tests/TDDraft');

        if (! File::exists($tddraftPath)) {
            if ($this->option('json')) {
                $this->writeJsonError('No TDDraft directory found. Run `php artisan tdd:init` first.');
            } else {
                $this->warn('🔍 No TDDraft directory found. Run `php artisan tdd:init` first.');
            }

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->writeJsonList($this->collectDrafts($tddraftPath), $statusFilter);

            return self::SUCCESS;
        }

        $this->info('📋 TDDraft Tests List');
        $this->line(str_repeat('━', 80));

        $drafts = $this->collectDrafts($tddraftPath);

        if ($drafts === []) {
            $this->warn('📝 No TDDraft tests found in tests/TDDraft/');
            $this->newLine();
            $this->info('💡 Create your first draft test with: php artisan tdd:make "Your test name"');

            return self::SUCCESS;
        }

        // Load test statuses
        $statusTracker = new StatusTracker;
        $statuses = $statusTracker->getAllTestStatuses();

        // Apply filters
        $filteredDrafts = $this->applyFilters($drafts, $statuses, $statusFilter);

        if ($filteredDrafts === []) {
            $this->warn('🔍 No TDDraft tests match your filters.');

            return self::SUCCESS;
        }

        // Display drafts
        $this->displayDrafts($filteredDrafts, $statuses);

        $this->newLine();
        $this->info('📊 Total: ' . count($filteredDrafts) . ' draft test(s)');
        $this->newLine();
        $this->comment('💡 Tips:');
        $this->comment('  • Run specific test: php artisan tdd:test --filter="<reference>"');
        $this->comment('  • Run by type: php artisan tdd:test --filter="feature"');
        $this->comment('  • Promote draft: php artisan tdd:promote <reference>');

        return self::SUCCESS;
    }

    /**
     * Collect all draft tests with their metadata.
     *
     * @return array<string, array{reference: string, name: string, type: string, file: string, path: string, created: ?string}>
     */
    private function collectDrafts(string $tddraftPath): array
    {
        $drafts = [];
        $files = File::allFiles($tddraftPath);

        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                $draftInfo = $this->parseDraftFile($file->getPathname());
                if ($draftInfo) {
                    $drafts[$draftInfo['reference']] = $draftInfo;
                }
            }
        }

        // Sort by creation date (newest first)
        uasort($drafts, fn ($a, $b): int => strcmp($b['reference'], $a['reference']));

        return $drafts;
    }

    /**
     * Parse a draft file to extract metadata.
     *
     * @return array{reference: string, name: string, type: string, file: string, path: string, created: ?string}|null
     */
    private function parseDraftFile(string $filePath): ?array
    {
        $content = File::get($filePath);
        $relativePath = str_replace(base_path('tests/TDDraft/'), '', $filePath);

        // Extract metadata
        $reference = '';
        $name = '';
        $type = 'feature'; // default
        $created = null;

        // Extract reference
        if (preg_match('/Reference:\s*(tdd-\d{14}-[a-zA-Z0-9]{6})/', $content, $matches)) {
            $reference = $matches[1];
        }

        // Extract test name
        if (preg_match('/TDDraft Test:\s*(.+)/', $content, $matches)) {
            $name = trim($matches[1]);
        }

        // Extract type
        if (preg_match('/Type:\s*(\w+)/', $content, $matches)) {
            $type = $matches[1];
        }

        // Extract creation date
        if (preg_match('/Created:\s*(.+)/', $content, $matches)) {
            $created = trim($matches[1]);
        }

        // If no reference found, try to extract from group
        if ($reference === '' && preg_match("/->group\([^)]*'(tdd-\d{14}-[a-zA-Z0-9]{6})'/", $content, $matches)) {
            $reference = $matches[1];
        }

        if ($reference === '') {
            return null; // Not a valid TDDraft file
        }

        return [
            'reference' => $reference,
            'name' => $name ?: basename($filePath, '.php'),
            'type' => $type,
            'file' => basename($filePath),
            'path' => $relativePath,
            'created' => $created,
        ];
    }

    /**
     * Apply command-line filters to the drafts.
     *
     * @param  array<string, array{reference: string, name: string, type: string, file: string, path: string, created: ?string}>  $drafts
     * @param  array<string, string>  $statuses
     * @param  list<string>|null  $statusFilter
     *
     * @return array<string, array{reference: string, name: string, type: string, file: string, path: string, created: ?string}>
     */
    private function applyFilters(array $drafts, array $statuses = [], ?array $statusFilter = null): array
    {
        $typeFilter = $this->option('type');
        $pathFilter = $this->option('path');
        $referenceFilter = $this->option('reference');

        if ($typeFilter) {
            $drafts = array_filter($drafts, fn (array $draft): bool => strtolower($draft['type']) === strtolower($typeFilter));
        }

        if ($pathFilter) {
            $drafts = array_filter($drafts, fn (array $draft): bool => str_contains(strtolower($draft['path']), strtolower($pathFilter)));
        }

        if ($referenceFilter) {
            $drafts = array_filter($drafts, fn (array $draft): bool => str_contains(strtolower($draft['reference']), strtolower($referenceFilter)));
        }

        if ($statusFilter !== null) {
            return array_filter($drafts, fn (array $draft): bool => in_array(strtolower($statuses[$draft['reference']] ?? 'unknown'), $statusFilter, true));
        }

        return $drafts;
    }

    /**
     * Write the filtered drafts as a JSON document.
     *
     * @param  array<string, array{reference: string, name: string, type: string, file: string, path: string, created: ?string}>  $drafts
     * @param  list<string>|null  $statusFilter
     */
    private function writeJsonList(array $drafts, ?array $statusFilter): void
    {
        $statusData = (new StatusTracker)->loadStatus();
        $statuses = array_map(fn (array $info): string => $info['status'], $statusData);

        $tests = [];
        foreach ($this->applyFilters($drafts, $statuses, $statusFilter) as $draft) {
            $tests[] = [
                'reference' => $draft['reference'],
                'name' => $draft['name'],
                'type' => $draft['type'],
                'status' => $statuses[$draft['reference']] ?? 'unknown',
                'status_updated_at' => $statusData[$draft['reference']]['updated_at'] ?? null,
                'file' => $draft['file'],
                'path' => $draft['path'],
                'created' => $draft['created'],
            ];
        }

        $this->writeJson([
            'total' => count($tests),
            'filters' => [
                'type' => $this->stringOption('type'),
                'path' => $this->stringOption('path'),
                'status' => $statusFilter,
                'reference' => $this->stringOption('reference'),
            ],
            'tests' => $tests,
        ]);
    }

    /**
     * Value of a string option, null when absent or empty.
     */
    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Read the --status option.
     *
     * @return list<string>|false|null Null without filter, false when a value is not a known status
     */
    private function parseStatusFilter(): array|false|null
    {
        $option = $this->option('status');

        if (! is_string($option) || $option === '') {
            return null;
        }

        $values = array_values(array_filter(
            array_map(fn (string $value): string => strtolower(trim($value)), explode(',', $option)),
            fn (string $value): bool => $value !== '',
        ));

        if ($values === [] || array_diff($values, self::STATUSES) !== []) {
            return false;
        }

        return array_values(array_unique($values));
    }

    private function invalidStatusMessage(): string
    {
        $option = $this->option('status');

        return sprintf(
            'Invalid --status value "%s". Valid values: %s (comma separated).',
            is_string($option) ? $option : '',
            implode(', ', self::STATUSES),
        );
    }

    /**
     * Display the draft tests in a formatted table.
     *
     * @param  array<string, array{reference: string, name: string, type: string, file: string, path: string, created: ?string}>  $drafts
     * @param  array<string, string>  $statuses
     */
    private function displayDrafts(array $drafts, array $statuses): void
    {
        if ($this->option('details')) {
            $this->displayDetailedList($drafts, $statuses);
        } else {
            $this->displayCompactList($drafts, $statuses);
        }
    }

    /**
     * Display drafts in detailed format.
     *
     * @param  array<string, array{reference: string, name: string, type: string, file: string, path: string, created: ?string}>  $drafts
     * @param  array<string, string>  $statuses
     */
    private function displayDetailedList(array $drafts, array $statuses): void
    {
        foreach ($drafts as $draft) {
            $this->newLine();
            $this->line("🔖 <fg=cyan>{$draft['reference']}</>");
            $this->line("📝 <fg=white>{$draft['name']}</>");
            $this->line("📁 <fg=gray>{$draft['path']}</>");
            $this->line("🏷️  <fg=yellow>{$draft['type']}</>");

            // Display status with emoji
            $status = $statuses[$draft['reference']] ?? 'unknown';
            $statusDisplay = $this->formatStatus($status);
            $this->line("📊 <fg=white>{$statusDisplay}</>");

            if ($draft['created']) {
                $this->line("📅 <fg=gray>{$draft['created']}</>");
            }
            $this->line(str_repeat('─', 60));
        }
    }

    /**
     * Display drafts in compact table format.
     *
     * @param  array<string, array{reference: string, name: string, type: string, file: string, path: string, created: ?string}>  $drafts
     * @param  array<string, string>  $statuses
     */
    private function displayCompactList(array $drafts, array $statuses): void
    {
        $headers = ['Reference', 'Name', 'Type', 'Status', 'File'];
        $rows = [];

        foreach ($drafts as $draft) {
            $status = $statuses[$draft['reference']] ?? 'unknown';
            $statusDisplay = $this->formatStatus($status);

            $rows[] = [
                $draft['reference'],
                $this->truncate($draft['name'], 35),
                $draft['type'],
                $statusDisplay,
                $draft['file'],
            ];
        }

        $this->table($headers, $rows);
    }

    /**
     * Truncate a string to a maximum length.
     */
    private function truncate(string $text, int $maxLength): string
    {
        if (strlen($text) <= $maxLength) {
            return $text;
        }

        return substr($text, 0, $maxLength - 3) . '...';
    }

    /**
     * Format test status with emoji and color.
     */
    private function formatStatus(string $status): string
    {
        return StatusFormatter::label($status);
    }
}
