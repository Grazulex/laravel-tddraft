<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec;

/**
 * Result of the conversion of a spec
 */
final readonly class ConvertedSpec
{
    /**
     * @param  string  $body  Code of the test closure, not indented
     */
    public function __construct(
        public ?string $feature,
        public string $scenario,
        public string $body,
        public bool $needsDatabase,
    ) {}
}
