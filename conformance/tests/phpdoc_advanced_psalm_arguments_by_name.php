<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedPsalmArgumentsByName;

/**
 * Cross-tool handling of `@arguments-by-name`.
 *
 * Callers must pass all non-variadic arguments by name so library authors
 * can reorder parameters without breaking callers. Opinionated API surface rule.
 *
 * References:
 * - Psalm supported_annotations.md: `@arguments-by-name`
 * - Psalm PR #12389
 *
 * @conformance-kind style
 */

/**
 * @arguments-by-name
 */
function connect(string $host, int $port = 5432): void // T: @arguments-by-name
{
}

connect(host: 'localhost', port: 5432); // V

// Positional form is forbidden by the tag.
connect('localhost'); // E?: positional argument disallowed by @arguments-by-name
