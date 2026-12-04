<?php

declare(strict_types=1);

namespace Conformance\Tests\AliasesFunctionLocal;

/**
 * `@phpstan-type` and `@phpstan-import-type` above functions.
 *
 * Until 2.4.0 these tags were class-scoped. PHPStan now accepts them on a
 * function, so the alias is usable in that function's `@param` / `@return`.
 * A sibling function does not see the name; that is a different probe than
 * class-level aliases_local_type / aliases_import_type.
 *
 * References:
 * - PHPStan 2.4.0 (#7295, #13315, #12208, #9424)
 * - phpstan-src tests/PHPStan/Analyser/nsrt/function-type-aliases.php
 */

/**
 * @phpstan-type BlockAttributes array{language: string, wrapLines: bool}
 * @param BlockAttributes $attributes
 */
function render(array $attributes): void { // T: @phpstan-type
}

render(['language' => 'php', 'wrapLines' => true]); // V
render(['language' => 'php']); // E?: BlockAttributes requires wrapLines

/**
 * @phpstan-type Coordinates array{lat: float, lng: float}
 */
final class Geo // T: @phpstan-type
{
}

/**
 * @phpstan-import-type Coordinates from Geo
 * @param Coordinates $point
 */
function pin(array $point): void { // T: @phpstan-import-type
}

pin(['lat' => 35.0, 'lng' => 139.0]); // V
pin(['lat' => 35.0]); // E?: imported Coordinates requires lng
