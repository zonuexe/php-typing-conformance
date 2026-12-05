<?php

declare(strict_types=1);

namespace Conformance\Tests\DirectivesPhpstanStrictBoolCondition;

/**
 * PHPStan strict-rules boolean condition checks
 *
 * References:
 * - PHPStan strict-rules boolean conditions
 *
 * @conformance-kind style
 */
function isPositive(int $value): bool
{
    if ($value) { // E<phpstan-strict>: strict PHPStan requires an explicit boolean condition
        return true;
    }

    return false;
}
