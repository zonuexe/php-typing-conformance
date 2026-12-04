<?php

declare(strict_types=1);

namespace Conformance\Tests\ConstantsOverrideAttribute;

/**
 * PHP 8.6 lets `#[\Override]` mark class constants and enum cases.
 *
 * A matching parent or interface constant is accepted. A class constant or enum
 * case marked `#[\Override]` without a parent/interface counterpart is a
 * compile-time error.
 *
 * References:
 * - https://www.php.net/releases/8.6/en.php
 * - https://www.php.net/manual/en/migration86.new-features.php
 */

interface HasCode
{
    public const string CODE = 'base';
    public const FLAG = null; // E?<psalm>[noise]: enum cases cannot override typed constants in PHP 8.6
}

class ValidConstantOverride implements HasCode
{
    #[\Override]
    public const string CODE = 'child'; // V: interface declares CODE
}

class MissingParentConstant implements HasCode
{
    #[\Override] // E[missing]
    public const string OTHER = 'x'; // E[missing]: no parent or interface constant named OTHER
}

enum ValidEnumCaseOverride implements HasCode
{
    #[\Override]
    case FLAG; // V: interface declares FLAG
}

enum MissingEnumCaseOverride implements HasCode
{
    #[\Override] // E[enum_missing]
    case UNKNOWN; // E[enum_missing]: no parent or interface constant named UNKNOWN
}
