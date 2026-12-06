<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedVendorPrefixedAssertIfTrueMago;

/**
 * Cross-tool handling of `@mago-assert-if-true`.
 *
 * A conditional assertion: the guarantee holds only in the branch where the
 * function returned `true`.
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-assert-if-true`)
 * - PHPStan / Psalm vendor-prefixed `@assert-if-true`
 */

/**
 * @mago-assert-if-true int $value
 */
function isIntValue(mixed $value): bool // T: @mago-assert-if-true
{
    return \is_int($value);
}

function takesInt(int $value): void
{
}

function example(mixed $value): void
{
    if (isIntValue($value)) {
        takesInt($value); // V

        // Inside this branch the conditional assertion makes $value an int.
        echo \is_string($value) ? 'string' : 'int'; // E?: in the true branch, is_string() is always false
    }
}
