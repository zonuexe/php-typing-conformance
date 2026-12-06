<?php

declare(strict_types=1);

namespace Conformance\Tests\DirectivesMagoIgnore;

/**
 * Cross-tool handling of `@mago-ignore`.
 *
 * Mago's inline suppression pragma silences a specific diagnostic on the
 * following statement without requiring it to occur. Other analyzers ignore
 * the comment and continue reporting the argument mismatch.
 *
 * References:
 * - references/mago/docs/content/en/fundamentals/suppressing-issues.md
 */

function takesInt(int $value): void
{
}

takesInt('unsuppressed'); // E: invalid argument without suppression

// @mago-ignore analysis:invalid-argument
takesInt('suppressed'); // Q?<mago> // E?[noise]
