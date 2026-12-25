<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec\Steps;

use Grazulex\LaravelTddraft\Spec\GenerationContext;
use Grazulex\LaravelTddraft\Spec\SpecException;
use Grazulex\LaravelTddraft\Spec\SpecStepGenerator;
use Override;

/**
 * given: "I am logged in" or "I am authenticated"
 */
final class AuthenticatedStep implements SpecStepGenerator
{
    #[Override]
    public function supports(array $step): bool
    {
        return $step['keyword'] === 'given' && preg_match('/^I am (logged in|authenticated)$/i', $step['text']) === 1;
    }

    #[Override]
    public function generate(array $step, GenerationContext $context): string
    {
        if ($step['value'] !== null) {
            throw new SpecException("The step \"{$step['text']}\" does not take a value");
        }

        // Reuse the user created by a previous step
        $variable = $context->modelVariable('User');
        if ($variable !== null) {
            return "\$this->actingAs(\${$variable});";
        }

        $context->requireDatabase();

        return '$this->actingAs(\App\Models\User::factory()->create());';
    }
}
