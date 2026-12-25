<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec\Steps;

use Grazulex\LaravelTddraft\Spec\GenerationContext;
use Grazulex\LaravelTddraft\Spec\PhpValue;
use Grazulex\LaravelTddraft\Spec\SpecException;
use Grazulex\LaravelTddraft\Spec\SpecStepGenerator;
use Illuminate\Support\Str;
use Override;

/**
 * given: "a user exists", optionally with the factory attributes
 */
final class ModelExistsStep implements SpecStepGenerator
{
    private const string PATTERN = '/^an? ([A-Za-z][A-Za-z0-9_ -]*?) exists$/i';

    #[Override]
    public function supports(array $step): bool
    {
        return $step['keyword'] === 'given' && preg_match(self::PATTERN, $step['text']) === 1;
    }

    #[Override]
    public function generate(array $step, GenerationContext $context): string
    {
        preg_match(self::PATTERN, $step['text'], $matches);
        $class = Str::studly($matches[1] ?? '');

        // A PHP keyword cannot be used as a class name
        $token = token_get_all('<?php ' . $class)[1] ?? null;
        if (! is_array($token) || $token[0] !== T_STRING || in_array(strtolower($class), ['self', 'parent'], true)) {
            throw new SpecException("\"{$class}\" cannot be used as a model name");
        }

        $attributes = $step['value'];
        if ($attributes !== null && ! is_array($attributes)) {
            throw new SpecException("The step \"{$step['text']}\" expects \"field: value\" lines");
        }

        $variable = $context->addModel($class);
        $factory = "\${$variable} = \\App\\Models\\{$class}::factory()->create(";

        if ($attributes === null) {
            return $factory . ');';
        }

        $lines = [$factory . '['];
        foreach ($attributes as $field => $value) {
            $code = PhpValue::export($value);

            if ($field === 'password' && $value !== null) {
                $code = 'bcrypt(' . PhpValue::export((string) $value) . ')';
            }

            $lines[] = '    ' . PhpValue::export((string) $field) . " => {$code},";
        }
        $lines[] = ']);';

        return implode("\n", $lines);
    }
}
