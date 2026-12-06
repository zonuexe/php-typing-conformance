<?php

declare(strict_types=1);

namespace Conformance\Tests\DirectivesMagoExpect;

/**
 * Cross-tool handling of `@mago-expect`.
 *
 * Mago's expected-issue pragma suppresses a specific diagnostic on the
 * following statement and reports an unfulfilled expectation if the
 * underlying issue does not occur.
 *
 * References:
 * - references/mago/docs/content/en/fundamentals/suppressing-issues.md
 */

function takesInt(int $value): void
{
}

// @mago-expect analysis:invalid-argument
takesInt('suppressed'); // Q?<mago> // E?[noise]

// @mago-expect analysis:invalid-argument // E?<mago>: unfulfilled expectation when no error occurs
takesInt(1); // V
