<?php

declare(strict_types=1);

namespace Conformance\Tests\DebugMagoTrace;

/**
 * Cross-tool handling of `@mago-trace`.
 *
 * Mago's vendor-prefixed `@trace` tag (applies to the next statement).
 *
 * Critical layout: keep the `@mago-trace` docblock line free of trailing
 * `//` comments. Attribution: Mago may blame the enclosing `if` or the next
 * statement — one optional probe group covers both.
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-trace`)
 * - Psalm supported_annotations.md: `@psalm-trace`
 *
 * @conformance-kind debug
 */

function example(int|string $value): void // T: @mago-trace
{
    if (\is_int($value)) { // E?[trace]: Mago may attribute the enclosing statement
        /** @mago-trace $value */
        echo $value; // E?[trace]: next-statement attribution
    }
}
