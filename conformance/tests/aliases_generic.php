<?php

declare(strict_types=1);

namespace Conformance\Tests\AliasesGeneric;

/**
 * Generic local type aliases: `@phpstan-type Pair<A, B> array{first: A, second: B}`.
 *
 * PHPStan 2.4.0 lets a local alias take type parameters, so `Pair<string, int>`
 * is the shape with those arguments substituted. An analyzer that treats `Pair`
 * as a class name rejects the valid array too (incidental, not enforcement).
 *
 * References:
 * - PHPStan 2.4.0 generic type aliases (#7287, #6099)
 * - phpstan-src tests/PHPStan/Analyser/nsrt/generic-type-aliases.php
 */

/**
 * @phpstan-type Pair<A, B> array{first: A, second: B}
 */
final class Holder // T: @phpstan-type
{
    /**
     * @param Pair<string, int> $pair
     */
    public function take($pair): void // T: Pair<string, int>
    {
    }
}

$holder = new Holder();

// Arguments substituted: first is string, second is int.
$holder->take(['first' => 'a', 'second' => 1]); // V

// Swapping the argument types does not satisfy Pair<string, int>.
$holder->take(['first' => 1, 'second' => 'a']); // E?: Pair<string, int> rejects int first / string second
