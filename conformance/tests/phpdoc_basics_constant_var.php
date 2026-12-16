<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocBasicsConstantVar;

/**
 * `@var` type contracts on class constants and namespaced constants.
 *
 * When a constant declaration carries a `@var` PHPDoc annotation, analyzers
 * (and runtime enforcers that instrument constant declarations) can check
 * that the constant's value satisfies the documented type.
 *
 * References:
 * - phpDocumentor `@var` tag specification
 * - PHPStan PHPDoc basics (`@var` on constants)
 * - TypePHP Constant Contracts
 */

final class AppConfig
{
    /**
     * @var positive-int
     */
    public const MAX_RETRIES = 5; // V

    /**
     * @var positive-int
     */
    public const INVALID_RETRIES = 0; // E?: @var positive-int does not match constant value 0
}

/**
 * @var non-empty-string
 */
const APP_NAME = 'conformance'; // V

/**
 * @var non-empty-string
 */
const EMPTY_NAME = ''; // E?: @var non-empty-string does not match constant value ''
