<?php

declare(strict_types=1);

namespace Conformance\Metadata;

use Conformance\Metadata\LanguageServer\Crane;
use Conformance\Metadata\LanguageServer\DevsensePhpLs;
use Conformance\Metadata\LanguageServer\Intelephense;
use Conformance\Metadata\LanguageServer\LaravelLsp;
use Conformance\Metadata\LanguageServer\Phpactor;
use Conformance\Metadata\LanguageServer\Phpantom;
use Conformance\Metadata\LanguageServer\PhpLanguageServer;
use Conformance\Metadata\LanguageServer\PhpLsp;
use Conformance\Metadata\LanguageServer\PhpUnit;
use Conformance\Metadata\LanguageServer\Psalm;
use Conformance\Metadata\LanguageServer\Serenata;
use Conformance\Metadata\LanguageServer\SymfonyLanguageTools;
use RuntimeException;
use function sprintf;

/**
 * Every language server the report describes, in the order the table shows
 * them.
 *
 * The `intelephense` and `psalm` keys are the same entries the analyzer
 * catalog reads: one artifact, one release, two tables. See
 * [[LanguageServerMetadata]] for why both tables have a record for them.
 */
final class LanguageServerCatalog
{
    /**
     * Ordered by initial release, oldest first.
     *
     * @var array<string, class-string<LanguageServerMetadata>>
     */
    private const SERVERS = [
        'intelephense' => Intelephense::class,
        'phpactor' => Phpactor::class,
        'psalm' => Psalm::class,
        'devsense-php-ls' => DevsensePhpLs::class,
        'phpantom' => Phpantom::class,
        'php-lsp' => PhpLsp::class,
        'phpunit-language-server' => PhpUnit::class,
        'laravel-lsp' => LaravelLsp::class,
        'symfony-lsp' => SymfonyLanguageTools::class,
        'php-language-server' => PhpLanguageServer::class,
        'crane' => Crane::class,
        'serenata' => Serenata::class,
    ];

    /** @var array<string, LanguageServerMetadata> */
    private readonly array $byTool;

    /**
     * @param list<LanguageServerMetadata> $servers
     */
    public function __construct(private readonly array $servers)
    {
        $byTool = [];

        foreach ($servers as $server) {
            $byTool[$server->tool] = $server;
        }

        $this->byTool = $byTool;
    }

    /**
     * @param array<string, Release> $releases keyed by artifact; see [[ReleaseTable]]
     */
    public static function build(array $releases): self
    {
        $servers = [];

        foreach (self::SERVERS as $tool => $class) {
            $release = $releases[$tool] ?? throw new RuntimeException(
                sprintf('No release recorded for language server: %s', $tool),
            );

            $servers[] = new $class($tool, $release);
        }

        return new self($servers);
    }

    /**
     * @return list<LanguageServerMetadata> in table order
     */
    public function all(): array
    {
        return $this->servers;
    }

    public function find(string $tool): ?LanguageServerMetadata
    {
        return $this->byTool[$tool] ?? null;
    }
}
