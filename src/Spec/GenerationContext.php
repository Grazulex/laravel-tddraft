<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec;

/**
 * State shared by the step generators while one scenario is converted
 */
final class GenerationContext
{
    /**
     * Variables of the generated closure that a model must not overwrite
     */
    private const array RESERVED_VARIABLES = ['this', 'response'];

    private bool $needsDatabase = false;

    private bool $hasResponse = false;

    /**
     * @var array<string, string> Latest variable (without "$") of each model class
     */
    private array $models = [];

    /**
     * @var array<string, true>
     */
    private array $variables = [];

    /**
     * Reserve a new variable name (without "$") holding an instance of the model
     */
    public function addModel(string $class): string
    {
        $base = lcfirst($class);
        $variable = $base;
        $suffix = 1;

        while (isset($this->variables[$variable]) || in_array($variable, self::RESERVED_VARIABLES, true)) {
            $variable = $base . ++$suffix;
        }

        $this->variables[$variable] = true;
        $this->models[$class] = $variable;
        $this->needsDatabase = true;

        return $variable;
    }

    public function modelVariable(string $class): ?string
    {
        return $this->models[$class] ?? null;
    }

    public function requireDatabase(): void
    {
        $this->needsDatabase = true;
    }

    public function needsDatabase(): bool
    {
        return $this->needsDatabase;
    }

    public function recordResponse(): void
    {
        $this->hasResponse = true;
    }

    public function hasResponse(): bool
    {
        return $this->hasResponse;
    }
}
