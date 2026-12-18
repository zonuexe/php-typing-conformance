<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedPsalmOptionalArgumentsByName;

/**
 * Cross-tool handling of `@optional-arguments-by-name`.
 *
 * Required parameters may be passed positionally or by name, while optional
 * parameters (those with a default value) must be passed by name so their
 * order can change. Opinionated API surface rule.
 *
 * References:
 * - Psalm supported_annotations.md: `@optional-arguments-by-name`
 * - Psalm PR #12389
 *
 * @conformance-kind style
 */

/**
 * @optional-arguments-by-name
 */
function connect(string $host, int $port = 5432, bool $persistent = false): void // T: @optional-arguments-by-name
{
}

connect('localhost'); // V
connect('localhost', port: 5432); // V
connect(host: 'localhost', persistent: true); // V

// Optional parameter passed positionally is forbidden by the tag.
connect('localhost', 5432); // E?: positional argument for optional parameter disallowed by @optional-arguments-by-name
