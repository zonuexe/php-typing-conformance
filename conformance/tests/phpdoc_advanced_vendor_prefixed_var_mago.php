<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedVendorPrefixedVarMago;

/**
 * Cross-tool handling of `@mago-var`.
 *
 * The prefixed form of `@var`, here on a property with no native type. Reading
 * it is what gives the property a type at all, so a tool that ignores the
 * prefix sees an untyped property rather than a wrongly typed one.
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-var`)
 * - PHPStan / Psalm vendor-prefixed `@var`
 */

final class Holder
{
    /**
     * @mago-var int
     */
    public $value = 1; // T: @mago-var
}

function takesInt(int $value): void
{
}

function takesString(string $value): void
{
}

takesInt((new Holder())->value); // V

// The prefixed tag says the property is an int, which is not a string.
takesString((new Holder())->value); // E?: @mago-var int should be enforced where the property is read
