<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedVendorPrefixedReturnMago;

/**
 * Cross-tool handling of `@mago-return`.
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-return`)
 * - PHPStan / Psalm vendor-prefixed `@return`
 */

/**
 * @mago-return int
 */
function returnsInt() // T: @mago-return
{
    return 1; // V
}

function takesInt(int $value): void
{
}

function takesString(string $value): void
{
}

takesInt(returnsInt()); // V

// The prefixed tag says the return is an int, which is not a string.
takesString(returnsInt()); // E?: @mago-return int should be enforced at the call site
