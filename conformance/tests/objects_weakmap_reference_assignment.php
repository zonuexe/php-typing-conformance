<?php

declare(strict_types=1);

namespace Conformance\Tests\ObjectsWeakmapReferenceAssignment;

/**
 * PHP 8.6 `WeakMap` reference assignment
 *
 * PHP 8.6 allows reference assignment on a `WeakMap` even when the key is not yet present.
 * References:
 * - https://www.php.net/manual/en/migration86.new-features.php
 */

/** @var \WeakMap<\stdClass, int> $map */
$map = new \WeakMap();
$key = new \stdClass();
$count = 0;

$map[$key] = &$count; // V: PHP 8.6 allows reference assignment on WeakMap
$count++;
$bad = 'nope';
$map[$key] = &$bad; // E: string reference is incompatible with WeakMap<stdClass, int>
