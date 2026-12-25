<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Console\Commands;

use Grazulex\LaravelTddraft\Services\StatusTracker;
use Grazulex\LaravelTddraft\Spec\ConvertedSpec;
use Grazulex\LaravelTddraft\Spec\SpecException;
use Grazulex\LaravelTddraft\Spec\SpecToPestConverter;
use Grazulex\LaravelTddraft\Support\DraftText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Console\Exception\RuntimeException;

final class MakeCommand extends Command
{
    /**
     * Status recorded for a newly created draft test.
     */
    private const string INITIAL_STATUS = 'red';

    protected $signature = 'tdd:make 
                           {name? : The name of the test (optional with --from-spec)}
                           {--type=feature : Test type (feature|unit)}
                           {--path= : Custom path within tests/TDDraft (optional)}
                           {--class= : Custom class name (optional)}
                           {--from-spec= : Generate the test from a .spec.yaml file}';

    protected $description = 'Create a new TDDraft test with unique reference tracking';

    public function handle(): int
    {
        $name = $this->argument('name');
        $typeOption = $this->option('type');
        $type = strtolower($typeOption ?? 'feature');
        $customPath = $this->option('path');
        $customClass = $this->option('class');

        // Validate type
        if (! in_array($type, ['feature', 'unit'])) {
            $this->error('❌ Test type must be either "feature" or "unit"');

            return self::FAILURE;
        }

        // Convert the spec before anything is written
        $spec = null;
        $specPath = $this->option('from-spec');

        if ($specPath !== null) {
            try {
                $spec = $this->convertSpec((string) $specPath);
            } catch (SpecException $e) {
                $this->error("❌ Invalid spec: {$e->getMessage()}");

                return self::FAILURE;
            }

            $name ??= $spec->scenario;
        }

        if ($name === null) {
            throw new RuntimeException('Not enough arguments (missing: "name").');
        }

        // The name becomes the file name: it needs at least one letter or digit
        if (DraftText::studlyName($name) === '') {
            $this->error('❌ The test name must contain letters or digits');

            return self::FAILURE;
        }

        // The custom path must stay inside tests/TDDraft
        if (is_string($customPath) && trim($customPath, '/') !== '' && ! DraftText::isSafeRelativePath(trim($customPath, '/'))) {
            $this->error('❌ The --path option must be a relative path inside tests/TDDraft (no ".." or absolute path)');

            return self::FAILURE;
        }

        // Generate unique reference
        $uniqueRef = $this->generateUniqueReference();

        // Determine file path and class name
        $filePath = $this->determineFilePath($name, $customPath);
        $this->determineClassName($name, $customClass);

        // Check if file already exists
        if (File::exists($filePath)) {
            $this->error("❌ Test file already exists: {$filePath}");

            return self::FAILURE;
        }

        // Create directory if needed
        $directory = dirname($filePath);
        if (! File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
            $this->info("📂 Created directory: {$directory}");
        }

        // Generate test content
        $content = $spec instanceof ConvertedSpec
            ? $this->generateSpecContent($spec, $name, $type, $uniqueRef)
            : $this->generateTestContent($name, $type, $uniqueRef);

        // Write file
        File::put($filePath, $content);

        // A new draft starts in the TDD "red" phase
        (new StatusTracker)->updateTestStatus($uniqueRef, self::INITIAL_STATUS);

        $this->newLine();
        $this->info('✅ TDDraft test created successfully!');
        $this->line("📄 File: {$filePath}");
        $this->line("🔖 Reference: {$uniqueRef}");
        $this->line("🏷️  Type: {$type}");
        $this->newLine();
        $this->comment('Next steps:');
        $this->line("  • Run your draft test: php artisan tdd:test --filter=\"{$name}\"");
        $this->line('  • Edit the test to implement your scenario');
        $this->line("  • When ready, promote to main suite: mv {$filePath} tests/" . ucfirst($type) . '/');

        return self::SUCCESS;
    }

    /**
     * Read and convert a spec file, relative paths starting at the application base path
     */
    private function convertSpec(string $path): ConvertedSpec
    {
        $isAbsolute = preg_match('#^([/\\\\]|[A-Za-z]:)#', $path) === 1;
        $file = $isAbsolute ? $path : base_path($path);

        if ($path === '' || ! File::isFile($file)) {
            throw new SpecException("spec file not found: {$path}");
        }

        return app(SpecToPestConverter::class)->convert(File::get($file));
    }

    private function generateSpecContent(ConvertedSpec $spec, string $name, string $type, string $uniqueRef): string
    {
        $template = File::get(__DIR__ . '/stubs/spec-template.stub');
        $feature = $spec->feature === null ? '' : "\n * Feature: " . DraftText::commentText($spec->feature);

        $content = strtr($template, [
            '{{name}}' => DraftText::commentText($name),
            '{{uniqueRef}}' => $uniqueRef,
            '{{type}}' => $type,
            '{{typeUcfirst}}' => ucfirst($type),
            '{{created}}' => now()->format('Y-m-d H:i:s'),
            '{{feature}}' => $feature,
            '{{uses}}' => $this->usesStatement($spec),
            '{{testName}}' => DraftText::singleQuoted($spec->scenario),
            '{{body}}' => preg_replace('/^(?=.)/m', '    ', $spec->body) ?? $spec->body,
        ]);

        return "<?php\n\ndeclare(strict_types=1);\n\n" . $content;
    }

    /**
     * The uses() call a draft needs to run: drafts are usually outside the Pest.php configuration.
     * It is written before the test, so promotion leaves it out.
     */
    private function usesStatement(ConvertedSpec $spec): string
    {
        $classes = [];
        $pestConfig = base_path('tests/Pest.php');
        $boundByPest = File::exists($pestConfig)
            && preg_match('/^(?!\s*(?:\/\/|\*|#)).*->\s*in\s*\([^)]*TDDraft/m', File::get($pestConfig)) === 1;

        // Binding a second test case to a file is refused by Pest
        if (! $boundByPest && File::exists(base_path('tests/TestCase.php'))) {
            $classes[] = '\Tests\TestCase::class';
        }

        if ($spec->needsDatabase) {
            $classes[] = '\Illuminate\Foundation\Testing\RefreshDatabase::class';
        }

        return $classes === [] ? '' : "\nuses(" . implode(', ', $classes) . ");\n";
    }

    private function generateUniqueReference(): string
    {
        // Generate a unique reference with timestamp and random component
        $timestamp = now()->format('YmdHis');
        $random = Str::random(6);

        return "tdd-{$timestamp}-{$random}";
    }

    private function determineFilePath(string $name, ?string $customPath): string
    {
        $basePath = base_path('tests/TDDraft');

        // If custom path is provided, use it
        if ($customPath) {
            $customPath = trim($customPath, '/');
            $basePath .= '/' . $customPath;
        }

        // Generate filename from name
        $filename = $this->generateFilename($name);

        return $basePath . '/' . $filename;
    }

    private function generateFilename(string $name): string
    {
        // Convert name to StudlyCase (letters, digits and underscores only) and add Test suffix
        $filename = DraftText::studlyName($name);

        // Ensure it ends with Test
        if (! Str::endsWith($filename, 'Test')) {
            $filename .= 'Test';
        }

        return $filename . '.php';
    }

    private function determineClassName(string $name, ?string $customClass): string
    {
        if ($customClass) {
            return $customClass;
        }

        $className = Str::studly($name);

        // Ensure it ends with Test
        if (! Str::endsWith($className, 'Test')) {
            $className .= 'Test';
        }

        return $className;
    }

    private function generateTestContent(string $name, string $type, string $uniqueRef): string
    {
        $description = Str::lower($name);
        $testName = Str::slug($name, ' ');
        $typeUcfirst = ucfirst($type);
        $created = now()->format('Y-m-d H:i:s');

        // Load template from stub
        $stubPath = __DIR__ . '/stubs/test-template.stub';
        $template = File::get($stubPath);

        // Replace template variables in a single pass; the name goes in a doc comment
        // and the description in a single-quoted string, so both are escaped
        $content = strtr($template, [
            '{{name}}' => DraftText::commentText($name),
            '{{uniqueRef}}' => $uniqueRef,
            '{{type}}' => $type,
            '{{typeUcfirst}}' => $typeUcfirst,
            '{{created}}' => $created,
            '{{testName}}' => DraftText::singleQuoted($testName),
            '{{description}}' => DraftText::singleQuoted($description),
        ]);

        return "<?php\n\ndeclare(strict_types=1);\n\n" . $content;
    }
}
