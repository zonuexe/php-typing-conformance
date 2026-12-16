<?php

declare(strict_types=1);

namespace Conformance\Metadata\Analyzer;

use Conformance\Metadata\AnalysisKind;
use Conformance\Metadata\AnalyzerMetadata;
use Conformance\Metadata\InterfaceKind;
use Conformance\Metadata\LeadMaintainer;
use Conformance\Metadata\Organization;
use Conformance\Metadata\Person;
use Conformance\Metadata\ReleaseFeed;

use function sprintf;

final class TypePhp extends AnalyzerMetadata
{
    public function name(): string
    {
        return 'TypePHP';
    }

    public function homepage(): string
    {
        return 'https://typephp.dev/';
    }

    public function analysis(): AnalysisKind
    {
        return AnalysisKind::RuntimeEnforcer;
    }

    public function interfaces(): array
    {
        return [InterfaceKind::Cli];
    }

    public function bundled(): array
    {
        return [];
    }

    public function languages(): array
    {
        return ['PHP'];
    }

    public function founders(): array
    {
        return [new Person('Reymart Calicdan', 'https://github.com/rcalicdan')];
    }

    public function organization(): Organization
    {
        return Organization::personal();
    }

    public function lead(): ?LeadMaintainer
    {
        return new LeadMaintainer('Reymart Calicdan');
    }

    public function license(): string
    {
        return 'MIT';
    }

    public function initialReleaseYear(): int
    {
        return 2026;
    }

    public function parser(): string
    {
        return 'nikic/php-parser + phpstan/phpdoc-parser';
    }

    protected function versionPattern(): ?string
    {
        return '/typephp\s+(\d+\.\d+\.\d+)/i';
    }

    public function releaseUrl(string $version): ?string
    {
        return sprintf('https://github.com/typephp-php/typephp/releases/tag/v%s', $version);
    }

    public function releaseFeed(): ?ReleaseFeed
    {
        return ReleaseFeed::packagist('typephp/typephp');
    }
}
