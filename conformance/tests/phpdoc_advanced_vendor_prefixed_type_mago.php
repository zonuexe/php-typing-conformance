<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedVendorPrefixedTypeMago;

/**
 * Cross-tool handling of `@mago-type`.
 *
 * A local type alias declared with only Mago's vendor-prefixed tag.
 *
 * References:
 * - Mago phpdoc-syntax: TagVendor::Mago (`@mago-type`)
 * - PHPStan / Psalm vendor-prefixed `@type`
 */

/**
 * @mago-type UserRow = array{id: int, name: string}
 */
final class Repository // T: @mago-type
{
    /**
     * @param UserRow $row
     */
    public function save($row): void // T: @mago-type
    {
    }
}

$repository = new Repository();

// A value matching the alias.
$repository->save(['id' => 1, 'name' => 'Ada']); // V

// The alias requires both keys, so this is short one.
$repository->save(['id' => 1]); // E?: the alias requires a `name` key
