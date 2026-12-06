<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedVendorPrefixedParamMago;

/**
 * Cross-tool handling of `@mago-param`.
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-param`)
 * - PHPStan / Psalm vendor-prefixed `@param`
 */

/**
 * @mago-param int $value
 */
function takesMagoParam($value): void // T: @mago-param
{
}

takesMagoParam(1); // V
takesMagoParam('x'); // E: vendor-prefixed mago param tag should be enforced
