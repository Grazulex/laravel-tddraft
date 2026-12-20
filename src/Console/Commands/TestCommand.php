<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Console\Commands;

use Exception;
use Grazulex\LaravelTddraft\Console\Concerns\WritesJson;
use Grazulex\LaravelTddraft\Services\StatusTracker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

final class TestCommand extends Command
{
    use WritesJson;

    protected $signature = 'tdd:test 
                           {--filter= : Filter tests by name}
                           {--coverage : Generate coverage report}
                           {--parallel : Run tests in parallel}
                           {--stop-on-failure : Stop on first failure}
                           {--json : Output the results as JSON instead of the Pest output}';

    protected $description = 'Run TDDraft tests only (alias for pest --testsuite=tddraft)';

    public function handle(): int
    {
        $json = (bool) $this->option('json');

        if (! $json) {
            $this->info('🧪 Running TDDraft tests...');

            // Show available tests first
            $this->showAvailableTests();

            $this->newLine();
        }

        // Parse filter option to determine references
        $filterOption = $this->option('filter');
        $references = $this->parseFilterToReferences($filterOption);

        // Build the pest command
        $command = $this->buildPestCommand($references);

        // Add JSON output for status tracking
        $statusTracker = new StatusTracker;
        $tempJsonFile = tempnam(sys_get_temp_dir(), 'tddraft_results');

        // The JSON output is built from the JUnit report, even without status tracking
        if ((config('tddraft.status_tracking.enabled', true) || $json) && $tempJsonFile !== false) {
            $command[] = '--log-junit=' . $tempJsonFile;
        }

        // Add other optional arguments
        if ($this->option('coverage')) {
            $command[] = '--coverage';
        }

        if ($this->option('parallel')) {
            $command[] = '--parallel';
        }

        if ($this->option('stop-on-failure')) {
            $command[] = '--stop-on-failure';
        }

        // Check if pest is available
        if (! file_exists(base_path('vendor/bin/pest'))) {
            if ($json) {
                $this->writeJsonError('Pest is not installed. Please run: composer require pestphp/pest --dev');
            } else {
                $this->error('❌ Pest is not installed. Please run: composer require pestphp/pest --dev');
            }

            if ($tempJsonFile !== false && file_exists($tempJsonFile)) {
                unlink($tempJsonFile);
            }

            return self::FAILURE;
        }

        // Show what command will be executed for debugging
        if ($this->option('verbose') && ! $json) {
            $this->comment('Executing: ' . implode(' ', $command));
        }

        // Run the process and capture output
        $process = new Process($command, base_path());
        $process->setTty(false);
        $output = '';

        $exitCode = $process->run(function (string $type, string $buffer) use (&$output, $json): void {
            if (! $json) {
                echo $buffer;
            }
            $output .= $buffer;
        });

        // The JUnit report is the source of truth, null when Pest wrote no readable report
        $tests = $tempJsonFile !== false ? $this->readJUnitTestCases($tempJsonFile) : null;

        // Update test statuses based on results
        $this->updateTestStatuses($output, $tests, $statusTracker);

        if ($json) {
            $this->writeJsonResults($exitCode, $tests ?? []);
        } elseif ($exitCode === 0) {
            $this->newLine();
            $this->info('✅ TDDraft tests completed successfully!');
        } else {
            $this->newLine();
            $this->warn('⚠️  Some TDDraft tests failed (this is normal during TDD red phase)');
        }

        // Clean up temp file
        if ($tempJsonFile && file_exists($tempJsonFile)) {
            unlink($tempJsonFile);
        }

        return $exitCode;
    }

    /**
     * Show available TDDraft tests with their references.
     */
    private function showAvailableTests(): void
    {
        $tddraftPath = base_path('tests/TDDraft');

        if (! File::exists($tddraftPath)) {
            $this->warn('📝 No TDDraft directory found. Run `php artisan tdd:init` first.');

            return;
        }

        $files = File::allFiles($tddraftPath);
        if (empty($files)) {
            $this->warn('📝 No TDDraft tests found. Create one with: php artisan tdd:make "Test name"');

            return;
        }

        $this->comment('📋 Found TDDraft tests:');

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $content = File::get($file->getPathname());
            $reference = '';
            $name = '';

            // Extract reference and name
            if (preg_match('/Reference:\s*(tdd-\d{14}-[a-zA-Z0-9]{6})/', $content, $matches)) {
                $reference = $matches[1];
            }
            if (preg_match('/TDDraft Test:\s*(.+)/', $content, $matches)) {
                $name = trim($matches[1]);
            }

            if ($reference !== '') {
                $fileName = $file->getFilename();
                $this->line("  🔖 <fg=cyan>{$reference}</> - <fg=white>{$name}</> (<fg=gray>{$fileName}</>)");
            }
        }
    }

    /**
     * Update test statuses based on test results.
     *
     * The JUnit report is used when Pest wrote one, the console output is only a fallback.
     *
     * @param  list<array{reference: ?string, name: string, file: ?string, status: 'passed'|'failed'|'error'|'skipped', time: float}>|null  $tests
     */
    private function updateTestStatuses(string $output, ?array $tests, StatusTracker $statusTracker): void
    {
        if (! config('tddraft.status_tracking.enabled', true)) {
            return;
        }

        $results = [];

        if ($tests !== null) {
            foreach ($tests as $test) {
                if ($test['reference'] !== null) {
                    $results[] = ['reference' => $test['reference'], 'status' => $test['status']];
                }
            }
        } else {
            $results = $this->parseTestResultsFromOutput($output);
        }

        foreach ($this->statusesByReference($results) as $reference => $status) {
            $statusTracker->updateTestStatus($reference, $status);

            if (! $this->option('json')) {
                $this->line("  🔄 Updated status: {$reference} -> {$status}");
            }
        }
    }

    /**
     * Status of each draft: the worst status of its tests (error, then failed, then skipped, then passed).
     *
     * @param  list<array{reference: string, status: string}>  $results
     *
     * @return array<string, string>
     */
    private function statusesByReference(array $results): array
    {
        $severity = ['passed' => 0, 'skipped' => 1, 'failed' => 2, 'error' => 3];
        $statuses = [];

        foreach ($results as $result) {
            $current = $statuses[$result['reference']] ?? null;

            if ($current === null || ($severity[$result['status']] ?? 0) > ($severity[$current] ?? 0)) {
                $statuses[$result['reference']] = $result['status'];
            }
        }

        return $statuses;
    }

    /**
     * Build mapping between test names and their references by reading TDDraft files.
     *
     * Names are normalized (see normalizeTestName()). A name found in several drafts
     * is left out, since it cannot tell which draft a result belongs to.
     *
     * @return array<string, string>
     */
    private function buildTestToReferenceMapping(): array
    {
        $mapping = [];
        $ambiguous = [];
        $tddraftPath = base_path('tests/TDDraft');

        if (! File::exists($tddraftPath)) {
            return $mapping;
        }

        $files = File::allFiles($tddraftPath);

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $content = File::get($file->getPathname());

            // Extract reference from comments
            if (! preg_match('/Reference:\s*(tdd-\d{14}-[a-zA-Z0-9]{6})/', $content, $refMatches)) {
                continue;
            }

            $reference = $refMatches[1];

            // Extract test names (it() and test() calls)
            if (! preg_match_all('/\b(?:it|test)\s*\(\s*([\'"])(.+?)\1/', $content, $testMatches)) {
                continue;
            }

            foreach ($testMatches[2] as $description) {
                $name = $this->normalizeTestName($description);

                if (isset($ambiguous[$name])) {
                    continue;
                }

                if (isset($mapping[$name]) && $mapping[$name] !== $reference) {
                    unset($mapping[$name]);
                    $ambiguous[$name] = true;

                    continue;
                }

                $mapping[$name] = $reference;
            }
        }

        return $mapping;
    }

    /**
     * Test name without the "it " prefix Pest adds to it() descriptions.
     */
    private function normalizeTestName(string $name): string
    {
        return (string) preg_replace('/^it\s+/', '', trim($name));
    }

    /**
     * Parse filter option to extract TDDraft references.
     *
     * @return array<string>
     */
    private function parseFilterToReferences(?string $filter): array
    {
        if (! $filter) {
            return [];
        }

        // Check if filter looks like a TDDraft reference (tdd-YYYYMMDDHHIISS-XXXXXX)
        if (preg_match('/^tdd-\d{14}-[a-zA-Z0-9]{6}$/', $filter)) {
            // Find all groups that start with this reference
            return $this->findGroupsForReference($filter);
        }

        // For other filters, return empty to use general filtering
        return [];
    }

    /**
     * Find all Pest groups that start with the given reference.
     *
     * @return array<string>
     */
    private function findGroupsForReference(string $reference): array
    {
        $groups = [];
        $tddraftPath = base_path('tests/TDDraft');

        if (! File::exists($tddraftPath)) {
            return $groups;
        }

        $files = File::allFiles($tddraftPath);

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $content = File::get($file->getPathname());

            // Find all group definitions that start with our reference
            if (preg_match_all("/->group\([^)]*'({$reference}[^']*)'[^)]*\)/", $content, $matches)) {
                foreach ($matches[1] as $group) {
                    if (! in_array($group, $groups)) {
                        $groups[] = $group;
                    }
                }
            }
        }

        return $groups;
    }

    /**
     * Build Pest command with appropriate filtering.
     *
     * @param  array<string>  $references
     *
     * @return array<string>
     */
    private function buildPestCommand(array $references): array
    {
        $command = [
            './vendor/bin/pest',
            '--testsuite=tddraft',
        ];

        // Use groups for TDDraft references
        if ($references !== []) {
            foreach ($references as $reference) {
                $command[] = '--group=' . $reference;
            }
        } elseif ($this->option('filter')) {
            // For general filtering, use --filter
            $command[] = '--filter=' . $this->option('filter');
        }

        return $command;
    }

    /**
     * Parse test results from console output, when Pest wrote no JUnit report.
     *
     * Only passed (✓) and failed (⨯) lines are recognised.
     *
     * @return list<array{reference: string, status: string}>
     */
    private function parseTestResultsFromOutput(string $output): array
    {
        $testToRefMapping = $this->buildTestToReferenceMapping();
        $results = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            // Pest format: "  ✓ it test name   0.01s  " or "  ⨯ it test name"
            if (! preg_match('/^\s*(✓|⨯)\s+(.+?)(?:\s+\d+(?:\.\d+)?m?s)?\s*$/u', $line, $matches)) {
                continue;
            }

            $reference = $testToRefMapping[$this->normalizeTestName($matches[2])] ?? null;

            if ($reference !== null) {
                $results[] = ['reference' => $reference, 'status' => $matches[1] === '✓' ? 'passed' : 'failed'];
            }
        }

        return $results;
    }

    /**
     * Write the results of the run as a JSON document.
     *
     * @param  list<array{reference: ?string, name: string, file: ?string, status: 'passed'|'failed'|'error'|'skipped', time: float}>  $tests
     */
    private function writeJsonResults(int $exitCode, array $tests): void
    {
        $summary = ['total' => count($tests), 'passed' => 0, 'failed' => 0, 'error' => 0, 'skipped' => 0];
        foreach ($tests as $test) {
            $summary[$test['status']]++;
        }

        $filter = $this->option('filter');

        $this->writeJson([
            'success' => $exitCode === 0,
            'exit_code' => $exitCode,
            'filter' => is_string($filter) && $filter !== '' ? $filter : null,
            'summary' => $summary,
            'tests' => $tests,
        ]);
    }

    /**
     * Read every test case of a JUnit report, with the reference of its draft.
     *
     * A test case belongs to the draft of its file, then of its Pest class, then of its name.
     *
     * @return list<array{reference: ?string, name: string, file: ?string, status: 'passed'|'failed'|'error'|'skipped', time: float}>|null Null when the report is missing or unreadable
     */
    private function readJUnitTestCases(string $xmlFile): ?array
    {
        if (! is_file($xmlFile) || filesize($xmlFile) === 0) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_file($xmlFile);
            $testcases = $xml !== false ? $xml->xpath('//testcase') : false;
        } catch (Exception) {
            $testcases = false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! is_array($testcases)) {
            return null;
        }

        $drafts = $this->buildDraftReferenceIndex();
        $nameMapping = $this->buildTestToReferenceMapping();
        $tests = [];

        foreach ($testcases as $testcase) {
            $name = (string) $testcase['name'];
            $location = (string) $testcase['file'];
            $file = explode('::', $location, 2)[0];
            $file = $file !== '' && str_ends_with($file, '.php') ? $this->relativeToBasePath($file) : null;
            $class = (string) $testcase['class'];

            $reference = ($file !== null ? $drafts['files'][$file] ?? null : null)
                ?? $drafts['classes'][$class]
                ?? $nameMapping[$this->normalizeTestName($name)]
                ?? null;

            $status = 'passed';
            if ($testcase->error->count() > 0) {
                $status = 'error';
            } elseif ($testcase->failure->count() > 0) {
                $status = 'failed';
            } elseif ($testcase->skipped->count() > 0) {
                $status = 'skipped';
            }

            $tests[] = [
                'reference' => $reference,
                'name' => $name,
                'file' => $file,
                'status' => $status,
                'time' => (float) $testcase['time'],
            ];
        }

        return $tests;
    }

    /**
     * References of the draft files, by path relative to the base path and by Pest test class name.
     *
     * @return array{files: array<string, string>, classes: array<string, string>}
     */
    private function buildDraftReferenceIndex(): array
    {
        $index = ['files' => [], 'classes' => []];
        $tddraftPath = base_path('tests/TDDraft');

        if (! File::exists($tddraftPath)) {
            return $index;
        }

        foreach (File::allFiles($tddraftPath) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            if (! preg_match('/Reference:\s*(tdd-\d{14}-[a-zA-Z0-9]{6})/', File::get($file->getPathname()), $matches)) {
                continue;
            }

            $relativePath = $this->relativeToBasePath($file->getPathname());
            $index['files'][$relativePath] = $matches[1];
            $index['classes'][$this->pestClassName($relativePath)] = $matches[1];
        }

        return $index;
    }

    /**
     * Path relative to the base path, with forward slashes.
     */
    private function relativeToBasePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $basePath = rtrim(str_replace('\\', '/', base_path()), '/') . '/';

        return str_starts_with($path, $basePath) ? substr($path, strlen($basePath)) : $path;
    }

    /**
     * Class name Pest gives to a test file (e.g. tests/TDDraft/Auth/LoginTest.php => Tests\TDDraft\Auth\LoginTest).
     */
    private function pestClassName(string $relativePath): string
    {
        $className = str_replace('/', '\\', dirname(ucfirst($relativePath)) . '/' . basename($relativePath, '.php'));

        return (string) preg_replace('/[^\p{L}\p{N}\\\\]/u', '', $className);
    }
}
