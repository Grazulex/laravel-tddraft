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

        // Update test statuses based on results
        $this->updateTestStatuses($output, $tempJsonFile !== false ? $tempJsonFile : null, $statusTracker);

        if ($json) {
            $this->writeJsonResults($exitCode, $tempJsonFile !== false ? $tempJsonFile : null);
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
     */
    private function updateTestStatuses(string $output, ?string $jsonFile, StatusTracker $statusTracker): void
    {
        if (! config('tddraft.status_tracking.enabled', true)) {
            return;
        }

        // Get mapping of test names to references from TDDraft files
        $testToRefMapping = $this->buildTestToReferenceMapping();

        // Parse test results from output
        $this->parseTestResultsFromOutput($output, $statusTracker, $testToRefMapping);

        // If we have a JUnit XML file, parse that too
        if ($jsonFile && file_exists($jsonFile)) {
            $this->parseJUnitResults($jsonFile, $statusTracker, $testToRefMapping);
        }
    }

    /**
     * Build mapping between test names and their references by reading TDDraft files.
     *
     * @return array<string, string>
     */
    private function buildTestToReferenceMapping(): array
    {
        $mapping = [];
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
            if (preg_match('/Reference:\s*(tdd-\d{14}-[a-zA-Z0-9]{6})/', $content, $refMatches)) {
                $reference = $refMatches[1];

                // Extract test names (it() calls)
                if (preg_match_all('/it\s*\(\s*[\'"]([^\'"]+)[\'"]/', $content, $testMatches)) {
                    foreach ($testMatches[1] as $testName) {
                        $mapping[trim($testName)] = $reference;
                    }
                }
            }
        }

        return $mapping;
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
     * Parse test results from console output.
     *
     * @param  array<string, string>  $testToRefMapping
     */
    private function parseTestResultsFromOutput(string $output, StatusTracker $statusTracker, array $testToRefMapping): void
    {
        $lines = explode("\n", $output);

        foreach ($lines as $line) {
            // Look for test result lines - Pest format: "  ✓ test name" or "  ⨯ test name"
            if (preg_match('/^\s*✓\s+it\s+(.+?)(?:\s+\d+\.\d+s)?$/', $line, $matches)) {
                $testName = trim($matches[1]);

                if (isset($testToRefMapping[$testName])) {
                    $reference = $testToRefMapping[$testName];
                    $status = 'passed';
                    $statusTracker->updateTestStatus($reference, $status);

                    if (! $this->option('json')) {
                        $this->line("  🔄 Updated status: {$reference} -> {$status}");
                    }
                }
            } elseif (preg_match('/^\s*⨯\s+it\s+(.+?)(?:\s+\d+\.\d+s)?$/', $line, $matches)) {
                $testName = trim($matches[1]);

                if (isset($testToRefMapping[$testName])) {
                    $reference = $testToRefMapping[$testName];
                    $status = 'failed';
                    $statusTracker->updateTestStatus($reference, $status);

                    if (! $this->option('json')) {
                        $this->line("  🔄 Updated status: {$reference} -> {$status}");
                    }
                }
            }
        }
    }

    /**
     * Parse JUnit XML results.
     *
     * @param  array<string, string>  $testToRefMapping
     */
    private function parseJUnitResults(string $xmlFile, StatusTracker $statusTracker, array $testToRefMapping): void
    {
        try {
            $xml = simplexml_load_file($xmlFile);
            if ($xml === false) {
                return;
            }

            $testcases = $xml->xpath('//testcase');
            if (! $testcases) {
                return;
            }

            foreach ($testcases as $testcase) {
                $name = (string) $testcase['name'];

                // Look for reference in mapping first
                if (isset($testToRefMapping[$name])) {
                    $reference = $testToRefMapping[$name];

                    // Determine status
                    $status = 'passed';
                    if ($testcase->failure || $testcase->error) {
                        $status = $testcase->error ? 'error' : 'failed';
                    } elseif ($testcase->skipped) {
                        $status = 'skipped';
                    }

                    $statusTracker->updateTestStatus($reference, $status);
                }
            }
        } catch (Exception) {
            // Silent fail - we'll have console output parsing as fallback
        }
    }

    /**
     * Write the results of the run as a JSON document.
     */
    private function writeJsonResults(int $exitCode, ?string $junitFile): void
    {
        $tests = $junitFile !== null ? $this->readJUnitTestCases($junitFile) : [];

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
     * @return list<array{reference: ?string, name: string, file: ?string, status: 'passed'|'failed'|'error'|'skipped', time: float}>
     */
    private function readJUnitTestCases(string $xmlFile): array
    {
        if (! is_file($xmlFile) || filesize($xmlFile) === 0) {
            return [];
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
            return [];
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
                ?? $nameMapping[$name]
                ?? $nameMapping[(string) preg_replace('/^it\s+/', '', $name)]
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
