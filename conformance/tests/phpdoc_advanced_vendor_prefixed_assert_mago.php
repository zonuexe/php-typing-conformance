<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedVendorPrefixedAssertMago;

/**
 * Cross-tool handling of `@mago-assert`.
 *
 * The tag says that a call to this function guarantees the type of an argument
 * from that point on.
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-assert`)
 * - PHPStan / Psalm vendor-prefixed `@assert`
 */

/**
 * @mago-assert int $value
 */
function assertIsInt(mixed $value): void // T: @mago-assert
{
    if (!\is_int($value)) {
        throw new \InvalidArgumentException('not an int');
    }
}

function takesInt(int $value): void
{
}

function example(mixed $value): void
{
    assertIsInt($value);

    takesInt($value); // V

    // Applying the assertion makes $value an int, so this test can never be
    // true. Ignoring the tag leaves `mixed`, where it is an ordinary check.
    echo \is_string($value) ? 'string' : 'int'; // E?: after @mago-assert int, is_string() is always false
}
