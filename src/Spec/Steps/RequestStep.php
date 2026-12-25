<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec\Steps;

use Grazulex\LaravelTddraft\Spec\GenerationContext;
use Grazulex\LaravelTddraft\Spec\PhpValue;
use Grazulex\LaravelTddraft\Spec\SpecException;
use Grazulex\LaravelTddraft\Spec\SpecStepGenerator;
use Override;

/**
 * when: 'I get "/url"', 'I post to "/url" with', 'I put to', 'I patch', 'I delete'
 */
final class RequestStep implements SpecStepGenerator
{
    private const string PATTERN = '/^I (get|visit|post|put|patch|delete)(?: to)? "([^"]*)"( with)?$/i';

    #[Override]
    public function supports(array $step): bool
    {
        return $step['keyword'] === 'when' && preg_match(self::PATTERN, $step['text']) === 1;
    }

    #[Override]
    public function generate(array $step, GenerationContext $context): string
    {
        preg_match(self::PATTERN, $step['text'], $matches);
        $method = strtolower($matches[1] ?? '');
        $method = $method === 'visit' ? 'get' : $method;
        $url = PhpValue::export($matches[2] ?? '');
        $expectsData = ($matches[3] ?? '') !== '';
        $data = $step['value'];

        if ($expectsData ? ! is_array($data) : $data !== null) {
            throw new SpecException("The step \"{$step['text']}\" must end with \"with\" when, and only when, it is followed by \"field: value\" lines");
        }

        if ($method === 'get' && is_array($data)) {
            throw new SpecException("A GET request takes no data, write the query string in the URL: \"{$step['text']}\"");
        }

        $context->recordResponse();
        $request = "\$response = \$this->{$method}({$url}";

        if (! is_array($data)) {
            return $request . ');';
        }

        $lines = [$request . ', ['];
        foreach ($data as $field => $value) {
            $lines[] = '    ' . PhpValue::export((string) $field) . ' => ' . PhpValue::export($value) . ',';
        }
        $lines[] = ']);';

        return implode("\n", $lines);
    }
}
