<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedVendorPrefixedPureMago;

/**
 * Cross-tool handling of `@mago-pure`.
 *
 * The tag claims a function has no side effects, checked against the body:
 * honouring it means reporting the `echo` that contradicts the claim.
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-pure`)
 * - PHPStan / Psalm vendor-prefixed `@pure`
 */

/**
 * @mago-pure
 */
function claimsPure(int $value): int // T: @mago-pure
{
    // The claim and the body disagree: honouring the tag means saying so.
    echo 'side effect'; // E?: an echo contradicts @mago-pure

    return $value + 1; // V
}

echo claimsPure(1);
