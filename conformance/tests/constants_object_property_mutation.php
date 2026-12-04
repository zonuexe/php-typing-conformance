<?php

declare(strict_types=1);

namespace Conformance\Tests\ConstantsObjectPropertyMutation;

/**
 * PHP 8.6 allows mutating properties of objects stored in constants.
 *
 * Direct writes such as `CONFIG->prop = $val` or `Holder::DEFAULTS->prop =
 * $val` are valid when the property is writable and the assigned value matches
 * its declared type. Type mismatches and readonly writes remain errors.
 *
 * References:
 * - https://www.php.net/releases/8.6/en.php
 * - https://www.php.net/manual/en/migration86.new-features.php
 */

final class Settings
{
    public int $timeout = 10;
    public readonly int $id;

    public function __construct()
    {
        $this->id = 1;
    }
}

const DEFAULT_SETTINGS = new Settings();

final class Holder
{
    public const Settings DEFAULTS = DEFAULT_SETTINGS;
}

DEFAULT_SETTINGS->timeout = 30; // V: writable property on constant object can be mutated
Holder::DEFAULTS->timeout = 60; // V: writable property on class-constant object can be mutated
Holder::DEFAULTS->timeout = 'bad'; // E: $timeout expects int, not string
DEFAULT_SETTINGS->id = 2; // E: readonly property cannot be reassigned
