<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec\Steps;

use Grazulex\LaravelTddraft\Spec\GenerationContext;
use Grazulex\LaravelTddraft\Spec\PhpValue;
use Grazulex\LaravelTddraft\Spec\SpecException;
use Grazulex\LaravelTddraft\Spec\SpecStepGenerator;
use Override;

/**
 * then: "I expect status", "I expect to see", "I expect not to see", "I expect redirect to"
 */
final class ResponseStep implements SpecStepGenerator
{
    /**
     * @var array<string, string> Response assertion of each supported sentence
     */
    private const array ASSERTIONS = [
        'i expect status' => 'assertStatus',
        'i expect to see' => 'assertSee',
        'i expect not to see' => 'assertDontSee',
        'i expect redirect to' => 'assertRedirect',
    ];

    #[Override]
    public function supports(array $step): bool
    {
        return $step['keyword'] === 'then' && isset(self::ASSERTIONS[strtolower($step['text'])]);
    }

    #[Override]
    public function generate(array $step, GenerationContext $context): string
    {
        if (! $context->hasResponse()) {
            throw new SpecException("The step \"{$step['text']}\" needs a request in the \"when\" section");
        }

        $assertion = self::ASSERTIONS[strtolower($step['text'])];
        $value = $step['value'];

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            throw new SpecException("The step \"{$step['text']}\" expects a value after the colon");
        }

        if ($assertion === 'assertStatus') {
            if (preg_match('/^[1-5]\d{2}$/', (string) $value) !== 1) {
                throw new SpecException("\"{$value}\" is not an HTTP status code");
            }

            $value = (int) $value;
        } else {
            $value = (string) $value;
        }

        return "\$response->{$assertion}(" . PhpValue::export($value) . ');';
    }
}
