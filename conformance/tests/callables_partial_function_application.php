<?php

declare(strict_types=1);

namespace Conformance\Tests\CallablesPartialFunctionApplication;

/**
 * PHP 8.6 partial function application with `?` and `...` placeholders.
 *
 * A partial call with `?` or `...` (positional or named) evaluates to a
 * `Closure` accepting the remaining arguments and returning the target's return
 * type.
 *
 * References:
 * - https://www.php.net/releases/8.6/en.php#partial-function-application
 * - https://wiki.php.net/rfc/partial_function_application_v2
 */

function formatPair(string $prefix, int $value, string $suffix = '!'): string
{
    return $prefix . $value . $suffix;
}

function takesString(string $value): void
{
}

function takesInt(int $value): void
{
}

$withPrefix = formatPair('id:', ?);
takesString($withPrefix(42)); // V: ? binds the remaining int parameter and returns string
$withPrefix('bad'); // E: remaining placeholder expects int, not string
takesInt($withPrefix(42)); // E: partial closure returns string, not int

$withSuffix = formatPair('id:', ...);
takesString($withSuffix(42, '.')); // V: ... accepts the remaining parameters
$withSuffix('bad', '.'); // E: first remaining placeholder expects int, not string

$withNamed = formatPair(value: 7, prefix: ?);
takesString($withNamed('tag:')); // V: named placeholder binds $prefix as string
$withNamed(123); // E: named placeholder expects string, not int
