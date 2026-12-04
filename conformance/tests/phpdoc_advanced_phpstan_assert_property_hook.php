<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocAdvancedPhpstanAssertPropertyHook;

/**
 * `@phpstan-assert-if-true` above a property get hook.
 *
 * PHPStan 2.4.0 reads assertion tags on a get hook, so `$obj->sponsored`
 * being true guarantees `$obj->sponsorName` is non-null. Honour is silence
 * on the guarded call: ignoring the tag leaves `string|null`, which the
 * unguarded call already shows the tool rejects. The always-false `is_null`
 * is the same shape as phpdoc_advanced_vendor_prefixed_assert_if_true_phpstan.
 *
 * References:
 * - PHPStan 2.4.0 (#7291, #10463, #13259)
 * - phpstan-src tests/PHPStan/Analyser/nsrt/property-hook-asserts.php
 */

final class Sponsor
{
    public string|null $sponsorName = null;

    public bool $sponsored {
        /**
         * @phpstan-assert-if-true !null $this->sponsorName
         */
        get => $this->sponsorName !== null; // T: @phpstan-assert-if-true
    }
}

function takesString(string $value): void
{
}

function example(Sponsor $sponsor): void
{
    if ($sponsor->sponsored) {
        takesString($sponsor->sponsorName); // Q: the get-hook assertion makes sponsorName string

        echo \is_null($sponsor->sponsorName) ? 'null' : 'string'; // E?: after the assertion, is_null() is always false
    }

    takesString($sponsor->sponsorName); // E: string|null is not string without the hook
}
