<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedPsalmClassStringMap;

/**
 * `class-string-map<T of X, T>` is a dependent generic.
 *
 * It types a map whose keys are class-strings and whose value is an instance of
 * that exact class. Psalm models this; PHPStan 2.4.0 does too, as an alias of
 * `array<T of class-string<X>, new<T>>`. Analyzers that do not recognize the
 * keyword record as unrecognized. The offset form `Config[K]` is a separate
 * file, phpdoc_advanced_phpstan_dependent_array.
 *
 * References:
 * - Psalm TClassStringMap (class-string-map<T as Foo, T>)
 * - PHPStan 2.4.0 templates declared by array keys
 */

/**
 * @param class-string-map<T of \Throwable, T> $map
 */
function acceptsThrowableMap(array $map): void // T: class-string-map<T of \Throwable, T>
{
}

// A class-string key mapped to an instance of that class is valid.
acceptsThrowableMap([\RuntimeException::class => new \RuntimeException()]); // V

// A value that is not an instance of the key class is rejected by Psalm.
acceptsThrowableMap([\RuntimeException::class => new \LogicException()]); // E?: value must be an instance of the class-string key
