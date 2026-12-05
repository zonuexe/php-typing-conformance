<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedPseudotypeClassPrecedence;

/**
 * Class name shadows `integer` pseudo-type
 *
 * When a class named `Integer` is in scope, `@param Integer` should resolve to
 * that class, not to the `int` keyword. Analyzers with this fallback reject a
 * plain `int` argument; analyzers that always read `integer` as `int` accept
 * it. The same rule applies to `boolean`, `double`, `number`, `resource`, etc.
 *
 * References:
 * - PHPStan TypeNodeResolver::tryResolvePseudoTypeClassType
 */

final class Integer
{
}

/**
 * @param Integer $value
 */
function acceptsIntegerClass($value): void // T: Integer (same-named class vs integer keyword)
{
}

// An `Integer` instance satisfies the class-resolved parameter.
acceptsIntegerClass(new Integer()); // V

// A plain int is not an `Integer` instance for analyzers that resolve the
// same-named class; keyword-only analyzers accept it as `int`.
acceptsIntegerClass(5); // E?: int should be rejected where @param Integer resolves to the class
