<?php

declare(strict_types=1);

namespace Conformance\Tests\EnumsDebugInfo;

/**
 * PHP 8.6 allows enums to define the `__debugInfo()` magic method.
 *
 * Previously declaring `__debugInfo()` on an enum was a fatal error. In PHP
 * 8.6 it is permitted and must still satisfy the `array` return type.
 *
 * References:
 * - https://www.php.net/releases/8.6/en.php
 * - https://www.php.net/manual/en/migration86.new-features.php
 */

enum Suit: string
{
    case Hearts = 'H';
    case Spades = 'S';

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array // V: enums may define __debugInfo() in PHP 8.6
    {
        return ['suit' => $this->name, 'symbol' => $this->value];
    }
}

enum BrokenDebugInfo
{
    case Alpha;

    public function __debugInfo(): array // E[return+]
    {
        return 'invalid'; // E[return+]: __debugInfo() must return array, not string
    }
}
