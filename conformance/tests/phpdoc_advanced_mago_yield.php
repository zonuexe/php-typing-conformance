<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedMagoYield;

/**
 * Cross-tool handling of `@mago-yield`.
 *
 * Mago's vendor-prefixed counterpart to `@psalm-yield` (added in Mago 1.64.0).
 * On a generic type, the tag says that `yield $instance` produces `TValue`
 * (the value sent back into the generator), not the instance itself.
 * `example()` is an untyped `Generator`, so a pinned `TSend=void` cannot
 * masquerade as enforcement.
 *
 * References:
 * - Mago 1.64.0: `@mago-yield T`
 * - Psalm supported_annotations.md: `@psalm-yield`
 */

/**
 * @template TValue
 * @mago-yield TValue
 */
interface Promise // T: @mago-yield
{
}

/**
 * @template TValue
 * @implements Promise<TValue>
 */
final class Success implements Promise
{
    /**
     * @param TValue $value // E?[noise]
     */
    public function __construct($value) // E?[noise]
    {
    }
}

/**
 * @return Promise<string>
 */
function fetch(): Promise
{
    return new Success('{"data":[]}');
}

function takesString(string $value): void
{
}

function takesInt(int $value): void
{
}

function example(): \Generator // E?[noise]
{
    $data = yield fetch(); // E?[noise]

    // Honouring @mago-yield TValue on Promise<string> types $data as string.
    // Tools that take Generator's default TSend (void/mixed) reject this.
    takesString($data); // V

    // After @mago-yield TValue, $data is not int. Ignoring the tag leaves
    // mixed / Promise, where is_int() is a live check.
    echo \is_int($data) ? 'int' : 'string'; // E?: @mago-yield TValue makes is_int() always false
    takesInt($data); // E?: @mago-yield TValue is not int
}
