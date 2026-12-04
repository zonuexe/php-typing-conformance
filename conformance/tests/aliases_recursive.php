<?php

declare(strict_types=1);

namespace Conformance\Tests\AliasesRecursive;

/**
 * Recursive type aliases that refer to themselves.
 *
 * PHPStan 2.4.0 expands an alias that mentions its own name, so `Json` is a
 * scalar or an array of `Json`. Circular aliases that never bottom out
 * (`Ping = Pong`, `Pong = Ping`) are invalid; this file is the productive
 * case, a tree of values.
 *
 * References:
 * - PHPStan 2.4.0 recursive types (#7257, #3006, #4637)
 * - phpstan-src tests/PHPStan/Rules/Classes/data/recursive-type-aliases.php
 */

/**
 * @phpstan-type Json null|bool|int|float|string|array<Json>
 * @psalm-type Json = null|bool|int|float|string|array<Json>
 */
final class Codec // T: @phpstan-type / @psalm-type
{
    /**
     * @param Json $value
     */
    public function encode($value): void // T: Json
    {
    }
}

$codec = new Codec();

$codec->encode(null); // V
$codec->encode('ok'); // V
$codec->encode([1, ['a', true]]); // V

// An object is not a JSON value in this alias.
$codec->encode(new \stdClass()); // E?: object is not Json
