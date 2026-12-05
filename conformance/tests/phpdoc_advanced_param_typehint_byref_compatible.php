<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedParamTypehintByrefCompatible;

/**
 * By-reference `@param` omitting `&`
 *
 * References:
 * - NoVerify funcParamTypeMissMatch patch series (April 2025)
 */

/**
 * @param list<int> $nodes
 * @param list<int> $tokens
 */
function clearStandaloneLines(array &$nodes, array &$tokens): void
{
}
