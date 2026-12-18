<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedPsalmStableParameterNames;

/**
 * Cross-tool handling of `@stable-parameter-names`.
 *
 * Both parameter names and order are stable: callers may use positional or
 * named arguments, and overriding methods must preserve parameter names.
 * Opinionated API surface rule.
 *
 * References:
 * - Psalm supported_annotations.md: `@stable-parameter-names`
 * - Psalm PR #12389
 *
 * @conformance-kind style
 */

interface Runner
{
    /**
     * @stable-parameter-names
     */
    public function run(int $value): void; // T: @stable-parameter-names
}

final class ValidRunner implements Runner
{
    #[\Override]
    public function run(int $value): void
    {
    }
}

final class RenamedRunner implements Runner
{
    #[\Override]
    public function run(int $renamed): void // E?: parameter renamed on @stable-parameter-names override
    {
    }
}

function exercise(Runner $runner): void
{
    $runner->run(1); // V
    $runner->run(value: 2); // V
}
