<?php

declare(strict_types=1);

namespace Grazulex\LaravelTddraft\Spec;

use InvalidArgumentException;

/**
 * A spec file that cannot be parsed or turned into a test
 */
final class SpecException extends InvalidArgumentException {}
