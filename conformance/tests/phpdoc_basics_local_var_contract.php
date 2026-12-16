<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocBasicsLocalVarContract;

/**
 * Local `@var` annotations as assignment contracts (non-recommended pattern).
 *
 * Inline `@var T $x` annotations are widely discouraged as type
 * contracts: in static analysis they often act as unchecked overrides rather
 * than verified bindings, which can mask real type mismatches.
 *
 * This test does not recommend relying on local `@var` for type safety; it
 * only observes whether a tool rejects a mismatched assignment against an
 * inline `@var` annotation instead of silently trusting or ignoring it.
 *
 * References:
 * - phpDocumentor `@var` tag specification
 * - PHPStan PHPDoc basics (`@var` inline type overrides)
 */

function takesInt(int $value): void
{
}

/** @var int $valid */
$valid = 1; // V
takesInt($valid); // V

/** @var int $mismatched */
$mismatched = 'not-an-int'; // E?: inline @var conflicts with assigned value (observed behavior only; not recommended as a contract)
