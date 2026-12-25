<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec;

/**
 * Reads the subset of YAML used by spec files
 *
 * Supported: the "feature", "scenario", "given", "when" and "then" keys, block lists
 * of steps, one level of "field: value" lines under a step, plain and quoted scalars
 * and comments. Any other YAML syntax is refused.
 *
 * @phpstan-import-type SpecStep from SpecStepGenerator
 *
 * @phpstan-type SpecLine array{number: int, indent: int, content: string}
 */
final class SpecParser
{
    private const array SECTIONS = ['given', 'when', 'then'];

    /**
     * @return array{feature: ?string, scenario: string, steps: list<SpecStep>}
     *
     * @throws SpecException
     */
    public function parse(string $yaml): array
    {
        $lines = $this->lines($yaml);
        $count = count($lines);
        $texts = [];
        $sections = [];
        $seen = [];
        $index = 0;

        while ($index < $count) {
            $line = $lines[$index++];
            [$key, $rest] = $this->entry($line['content'], $line['number']);

            if ($line['indent'] !== 0 || $key === null) {
                throw $this->error('expected a "key: value" line', $line['number']);
            }

            if (isset($seen[$key])) {
                throw $this->error("duplicate key \"{$key}\"", $line['number']);
            }
            $seen[$key] = true;

            if ($key === 'feature' || $key === 'scenario') {
                $value = $this->scalar($rest, $line['number']);
                $texts[$key] = trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
            } elseif (in_array($key, self::SECTIONS, true)) {
                if ($this->scalar($rest, $line['number']) !== null) {
                    throw $this->error("\"{$key}\" must be a list of steps", $line['number']);
                }

                $sections[$key] = $this->steps($lines, $index, $key);
            } else {
                throw $this->error("unknown key \"{$key}\"", $line['number']);
            }
        }

        if (($texts['scenario'] ?? '') === '') {
            throw new SpecException('The spec needs a "scenario"');
        }

        if (($sections['then'] ?? []) === []) {
            throw new SpecException('The spec needs at least one "then" step');
        }

        return [
            'feature' => ($texts['feature'] ?? '') === '' ? null : $texts['feature'],
            'scenario' => $texts['scenario'],
            'steps' => array_merge($sections['given'] ?? [], $sections['when'] ?? [], $sections['then']),
        ];
    }

    /**
     * Significant lines of the document
     *
     * @return list<SpecLine>
     */
    private function lines(string $yaml): array
    {
        $yaml = str_starts_with($yaml, "\xEF\xBB\xBF") ? substr($yaml, 3) : $yaml;
        $lines = [];

        foreach (preg_split('/\r\n|\r|\n/', $yaml) ?: [] as $index => $raw) {
            $content = ltrim($raw, ' ');

            if (trim($content) === '' || str_starts_with(ltrim($content), '#') || ($lines === [] && rtrim($raw) === '---')) {
                continue;
            }

            if (str_starts_with($content, "\t")) {
                throw $this->error('tabs cannot be used for indentation', $index + 1);
            }

            $lines[] = ['number' => $index + 1, 'indent' => strlen($raw) - strlen($content), 'content' => rtrim($content)];
        }

        return $lines;
    }

    /**
     * Consume the list of steps of a section
     *
     * @param  list<SpecLine>  $lines
     *
     * @return list<SpecStep>
     */
    private function steps(array $lines, int &$index, string $keyword): array
    {
        $steps = [];
        $listIndent = null;

        while (isset($lines[$index])) {
            $line = $lines[$index];
            $isItem = $line['content'] === '-' || str_starts_with($line['content'], '- ');

            if (! $isItem) {
                if ($line['indent'] > 0) {
                    throw $this->error('unexpected indentation or missing "- "', $line['number']);
                }

                break;
            }

            $listIndent ??= $line['indent'];
            if ($line['indent'] !== $listIndent) {
                throw $this->error('the steps of a list must be aligned', $line['number']);
            }
            $index++;

            $item = ltrim(substr($line['content'], 1));
            $column = $line['indent'] + strlen($line['content']) - strlen($item);
            [$key, $rest] = $this->entry($item, $line['number']);

            if ($key === null) {
                $text = (string) $this->scalar($rest, $line['number']);
                $value = null;
            } else {
                $text = $key;
                $value = $this->scalar($rest, $line['number']);

                if ($value === null && isset($lines[$index]) && $lines[$index]['indent'] > $column) {
                    $value = $this->fields($lines, $index, $column);
                }
            }

            if ($text === '') {
                throw $this->error('empty step', $line['number']);
            }

            $steps[] = ['keyword' => $keyword, 'text' => $text, 'value' => $value];
        }

        return $steps;
    }

    /**
     * Consume the "field: value" lines indented under a step
     *
     * @param  list<SpecLine>  $lines
     *
     * @return array<array-key, bool|float|int|string|null>
     */
    private function fields(array $lines, int &$index, int $column): array
    {
        $fields = [];
        $indent = $lines[$index]['indent'];

        while (isset($lines[$index]) && $lines[$index]['indent'] > $column) {
            $line = $lines[$index++];
            [$key, $rest] = $this->entry($line['content'], $line['number']);

            if ($line['indent'] !== $indent || $key === null || str_starts_with($line['content'], '- ')) {
                throw $this->error('expected aligned "field: value" lines (nested values are not supported)', $line['number']);
            }

            if (array_key_exists($key, $fields)) {
                throw $this->error("duplicate field \"{$key}\"", $line['number']);
            }

            $fields[$key] = $this->scalar($rest, $line['number']);
        }

        return $fields;
    }

    /**
     * Split a line into its key (null when it is not a "key: value" line) and the rest
     *
     * @return array{?string, string}
     */
    private function entry(string $text, int $number): array
    {
        if (str_starts_with($text, '"') || str_starts_with($text, "'")) {
            [$value, $remainder] = $this->quoted($text, $number);

            if (preg_match('/^\s*:(\s|$)/', $remainder) === 1) {
                return [$value, trim(substr(ltrim($remainder), 1))];
            }

            return [null, $text];
        }

        if (preg_match('/:(?=\s|$)/', $text, $colon, PREG_OFFSET_CAPTURE) === 1
            && (preg_match('/\s#/', $text, $comment, PREG_OFFSET_CAPTURE) !== 1 || $colon[0][1] < $comment[0][1])) {
            $key = rtrim(substr($text, 0, $colon[0][1]));

            if ($key === '') {
                throw $this->error('empty key', $number);
            }

            return [$key, trim(substr($text, $colon[0][1] + 1))];
        }

        return [null, $text];
    }

    private function scalar(string $raw, int $number): bool|float|int|string|null
    {
        if ($raw === '' || str_starts_with($raw, '#')) {
            return null;
        }

        if (str_starts_with($raw, '"') || str_starts_with($raw, "'")) {
            [$value, $remainder] = $this->quoted($raw, $number);

            if ($remainder !== '' && preg_match('/^\s+(#|$)/', $remainder) !== 1) {
                throw $this->error('unexpected text after a quoted value', $number);
            }

            return $value;
        }

        $value = rtrim(preg_replace('/\s#.*$/', '', $raw) ?? '');

        if (preg_match('/^[\[\]{}&*!|>%@`]/', $value) === 1) {
            throw $this->error('unsupported YAML syntax, quote the value if it is a text', $number);
        }

        if (preg_match('/:(\s|$)/', $value) === 1) {
            throw $this->error('a value containing ": " must be quoted', $number);
        }

        if (in_array($value, ['~', 'null', 'Null', 'NULL'], true)) {
            return null;
        }

        if (in_array($value, ['true', 'True', 'TRUE'], true)) {
            return true;
        }

        if (in_array($value, ['false', 'False', 'FALSE'], true)) {
            return false;
        }

        // Numbers that would not be written back identically (leading zeros, overflow) stay texts
        if ((string) (int) $value === $value) {
            return (int) $value;
        }

        return preg_match('/^-?(0|[1-9]\d*)\.\d+$/', $value) === 1 ? (float) $value : $value;
    }

    /**
     * Read the quoted text starting a string
     *
     * @return array{string, string} The text and what follows the closing quote
     */
    private function quoted(string $raw, int $number): array
    {
        $double = str_starts_with($raw, '"');
        $pattern = $double ? '/^"((?:[^"\\\\]|\\\\.)*+)"/' : "/^'((?:[^']|'')*+)'/";

        if (preg_match($pattern, $raw, $matches) !== 1) {
            throw $this->error('missing closing quote', $number);
        }

        $remainder = substr($raw, strlen($matches[0]));

        if (! $double) {
            return [str_replace("''", "'", $matches[1]), $remainder];
        }

        $escapes = ['n' => "\n", 't' => "\t", 'r' => "\r", '"' => '"', '\\' => '\\', '/' => '/'];
        $text = preg_replace_callback(
            '/\\\\(.)/',
            fn (array $escape): string => $escapes[$escape[1]] ?? throw $this->error("unsupported escape \"\\{$escape[1]}\"", $number),
            $matches[1],
        );

        return [$text ?? '', $remainder];
    }

    private function error(string $message, int $number): SpecException
    {
        return new SpecException("Line {$number}: {$message}");
    }
}
