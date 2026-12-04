<?php

declare(strict_types=1);

namespace Conformance\Tests\AssertionsPropertySurvivesThisCall;

/**
 * Narrowed property types survive `$this` calls that cannot write them.
 *
 * After `is_string($this->name)`, `$this->name` is `string`. PHPStan 2.4.0
 * keeps that across a private call whose body does not assign the property.
 * A tool that forgets the narrowing on every `$this` call still sees
 * `string|null` and rejects `takesString`. Honour is silence after `log()`.
 * The unguarded call shows the tool reports `string|null` at all.
 *
 * References:
 * - PHPStan 2.4.0 (#7119, #6603)
 * - phpstan-src tests/PHPStan/Analyser/nsrt/method-call-preserved-properties.php
 * - assertions_property_type_narrowing (narrowing without a call in between)
 */

final class Named
{
    public function __construct(
        private string|null $name,
    ) {
    }

    public function label(): string
    {
        if (!\is_string($this->name)) {
            return '';
        }

        $this->log();
        takesString($this->name); // Q: log() cannot write $name, so it stays string

        return '';
    }

    public function unguarded(): void
    {
        takesString($this->name); // E: string|null is not string without the guard
    }

    private function log(): void
    {
        echo 'logged';
    }
}

function takesString(string $value): void
{
}
