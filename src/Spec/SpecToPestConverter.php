<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec;

use Grazulex\LaravelTddraft\Spec\Steps\AuthenticatedStep;
use Grazulex\LaravelTddraft\Spec\Steps\ModelExistsStep;
use Grazulex\LaravelTddraft\Spec\Steps\RequestStep;
use Grazulex\LaravelTddraft\Spec\Steps\ResponseStep;

/**
 * Turns the content of a .spec.yaml file into the code of a Pest test
 *
 * @phpstan-import-type SpecStep from SpecStepGenerator
 */
final readonly class SpecToPestConverter
{
    /**
     * @var list<SpecStepGenerator>
     */
    private array $generators;

    /**
     * @param  list<SpecStepGenerator>|null  $generators  Null for the built-in steps
     */
    public function __construct(?array $generators = null)
    {
        $this->generators = $generators ?? self::defaultGenerators();
    }

    /**
     * @return list<SpecStepGenerator>
     */
    public static function defaultGenerators(): array
    {
        return [new ModelExistsStep, new AuthenticatedStep, new RequestStep, new ResponseStep];
    }

    /**
     * @throws SpecException
     */
    public function convert(string $yaml): ConvertedSpec
    {
        $spec = (new SpecParser)->parse($yaml);
        $context = new GenerationContext;
        $body = '';
        $previous = null;

        foreach ($spec['steps'] as $step) {
            $code = $this->generatorFor($step)->generate($step, $context);

            // Assertions are grouped, other statements are separated by an empty line
            if ($previous !== null) {
                $body .= $previous === 'then' && $step['keyword'] === 'then' ? "\n" : "\n\n";
            }

            $body .= $code;
            $previous = $step['keyword'];
        }

        return new ConvertedSpec($spec['feature'], $spec['scenario'], $body, $context->needsDatabase());
    }

    /**
     * @param  SpecStep  $step
     */
    private function generatorFor(array $step): SpecStepGenerator
    {
        foreach ($this->generators as $generator) {
            if ($generator->supports($step)) {
                return $generator;
            }
        }

        throw new SpecException("Unsupported \"{$step['keyword']}\" step: {$step['text']}");
    }
}
