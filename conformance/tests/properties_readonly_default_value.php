<?php

declare(strict_types=1);

namespace Conformance\Tests\PropertiesReadonlyDefaultValue;

/**
 * PHP 8.6 default values on instance `readonly` properties.
 *
 * Readonly properties (including those inside `readonly class`) may declare a
 * default value. The default counts as the property's initialization, so the
 * property cannot be assigned again in `__construct()`.
 *
 * References:
 * - https://www.php.net/releases/8.6/en.php#readonly-property-defaults
 * - https://www.php.net/manual/en/migration86.new-features.php
 */

final class Config
{
    public readonly int $timeout = 30; // V: readonly property with matching default
}

final readonly class SlugRule
{
    public string $parser = 'slug'; // V: readonly class property with matching default
}

final class MismatchedDefault
{
    public readonly int $limit = 'ten'; // E: default value must match int type
}

final class ReinitializedInConstructor
{
    public readonly int $timeout = 30;

    public function __construct()
    {
        $this->timeout = 60; // E: default value already initialized the readonly property
    }
}

function takesInt(int $value): void
{
}

function takesString(string $value): void
{
}

takesInt((new Config())->timeout); // V
takesString((new SlugRule())->parser); // V
