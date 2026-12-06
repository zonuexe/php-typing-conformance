<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedVendorPrefixedImportTypeMago;

/**
 * Cross-tool handling of `@mago-import-type`.
 *
 * An alias declared on one class and used on another via Mago's vendor prefix.
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-import-type`)
 * - PHPStan / Psalm vendor-prefixed `@import-type`
 */

/**
 * @mago-type Coordinates = array{lat: float, lng: float}
 */
final class Geo // T: @mago-type
{
}

/**
 * @mago-import-type Coordinates from Geo
 */
final class Map // T: @mago-import-type
{
    /**
     * @param Coordinates $point
     */
    public function pin($point): void // T: @mago-import-type
    {
    }
}

$map = new Map();

// A value matching the imported alias.
$map->pin(['lat' => 1.0, 'lng' => 2.0]); // V

// The imported alias requires both keys.
$map->pin(['lat' => 1.0]); // E?: the imported alias requires a `lng` key
