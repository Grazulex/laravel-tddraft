<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec;

/**
 * Turns one kind of spec step into Pest code
 *
 * A step is made of its section ("given", "when" or "then"), its sentence and the
 * value written after the colon (a scalar, a map of fields or null).
 *
 * @phpstan-type SpecStep array{keyword: string, text: string, value: bool|float|int|string|array<array-key, bool|float|int|string|null>|null}
 */
interface SpecStepGenerator
{
    /**
     * @param  SpecStep  $step
     */
    public function supports(array $step): bool;

    /**
     * @param  SpecStep  $step
     *
     * @throws SpecException when the step is supported but its value is not usable
     */
    public function generate(array $step, GenerationContext $context): string;
}
