<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Console\Concerns;

use Symfony\Component\Console\Output\OutputInterface;

/**
 * JSON output of the --json option: one document on stdout, nothing else
 *
 * @internal
 */
trait WritesJson
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function writeJson(array $data): void
    {
        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
        );

        // Raw: names and paths are never read as console formatting tags
        $this->output->writeln($json, OutputInterface::OUTPUT_RAW);
    }

    private function writeJsonError(string $message): void
    {
        $this->writeJson(['error' => $message]);
    }
}
