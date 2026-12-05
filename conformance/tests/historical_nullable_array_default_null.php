<?php

declare(strict_types=1);

namespace Conformance\Tests\HistoricalNullableArrayDefaultNull;

/**
 * Legacy implicit nullable parameter (`= null`)
 *
 * References:
 * - python-typing historical/deprecated groups inspiration
 * - legacy PHP ecosystem usage before explicit nullable types were common
 */

/**
 * @param array<int>|null $values
 */
function legacyNullableArray(?array $values = null): void
{
}

legacyNullableArray();
legacyNullableArray([1, 2, 3]);
