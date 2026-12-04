<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedPhpstanDependentArray;

/**
 * Templates declared by array keys: `array<K of …, Config[K]>`.
 *
 * PHPStan 2.4.0 lets a template be introduced in the key of an array type, so
 * the value type can be that key's offset in a shape. `class-string-map` is
 * the named alias of the same idea; this file probes the offset form on a
 * configuration shape, which is the spelling the release added for maps whose
 * value type depends on the key.
 *
 * A tool that reads the type as `array<'host'|'port', string|int>` accepts a
 * host mapped to an int. The control below is that looser array, so a hit on
 * the `// E` lines is enforcement only when the control stays silent.
 *
 * References:
 * - PHPStan 2.4.0 templates declared by array keys
 * - phpstan-src tests/PHPStan/Analyser/nsrt/dependent-array.php
 */

/**
 * @param array<K of 'host'|'port', array{host: string, port: int}[K]> $config
 */
function acceptsConfig(array $config): void // T: array<K of 'host'|'port', array{host: string, port: int}[K]>
{
}

/**
 * @param array<'host'|'port', string|int> $config
 */
function acceptsUnionValues(array $config): void
{
}

// Each key carries its own value type.
acceptsConfig(['host' => 'localhost']); // V
acceptsConfig(['port' => 8080]); // V
acceptsConfig(['host' => 'localhost', 'port' => 8080]); // V

// Without the offset, the value is the union of the shape's values.
acceptsUnionValues(['host' => 8080]); // V
acceptsUnionValues(['port' => '8080']); // V

// `host` maps to string, `port` maps to int.
acceptsConfig(['host' => 8080]); // E?: host is string, not int
acceptsConfig(['port' => '8080']); // E?: port is int, not string
