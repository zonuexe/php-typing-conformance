<?php

declare(strict_types=1);

namespace Conformance\Tests\PhpdocBasicsParameterDocComments;

/**
 * PHP 8.6 allows DocComments directly on function and method parameters.
 *
 * Analyzers must parse parameter-level DocComments without errors while still
 * checking the parameter's native type.
 *
 * References:
 * - https://www.php.net/releases/8.6/en.php#doccomments-for-function-parameters
 */

function search(
    /** Terms to search */
    string $query,
    /** Maximum number of results */
    int $limit = 10,
): string {
    return $query . ':' . $limit;
}

final class SearchClient
{
    public function query(
        /** Terms to search */
        string $query,
        /** Maximum number of results */
        int $limit = 10,
    ): string {
        return $query . ':' . $limit;
    }
}

echo search('php', 5); // V: parameter DocComments must not break valid calls
echo search(123); // E: $query still requires string

$client = new SearchClient();
echo $client->query('php'); // V: method parameter DocComments must not break valid calls
echo $client->query(123); // E: $query still requires string
