<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedVendorPrefixedAssertIfFalseMago;

/**
 * Conditional assertion `@mago-assert-if-false`.
 *
 * The Mago vendor-prefixed spelling of "holds when the call returns false".
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-assert-if-false`)
 * - PHPStan / Psalm vendor-prefixed `@assert-if-false`
 */

/**
 * @mago-assert-if-false int $value
 */
function isNotIntValue(mixed $value): bool // T: @mago-assert-if-false
{
    return !\is_int($value);
}

function takesInt(int $value): void
{
}

function example(mixed $value): void
{
    if (isNotIntValue($value)) {
        // True branch: no assertion applied; `$value` stays mixed.
    } else {
        // False branch: the assertion makes `$value` an int.
        takesInt($value); // V
        echo \is_string($value) ? 'string' : 'int'; // E?: in the false branch, is_string() is always false
    }
}
