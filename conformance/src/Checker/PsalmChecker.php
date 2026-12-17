<?php

declare(strict_types=1);

namespace Conformance\Checker;

use Conformance\Discovery\TestCase;
use DOMDocument;
use RuntimeException;

/**
 * Adapter for Psalm (https://psalm.dev/).
 *
 * The corpus is analysed in a single whole-project run rather than one
 * invocation per test file. That is not an optimisation bolted on afterwards:
 * `psalm.xml` declares `<projectFiles><directory name="tests"/></projectFiles>`,
 * so a per-file invocation already scanned all 218 files and then threw away
 * every verdict but one. Asking once and slicing the answer costs a second
 * instead of two and a half minutes.
 *
 * The one thing that changes is which issues can fire at all. A whole-project
 * run knows facts no single file can — that a class is never extended, that a
 * property is never written — so Psalm reports architecture and annotation nags
 * that per-file mode structurally could not. Those are suppressed in the config
 * rather than absorbed here; see the `<issueHandlers>` comments in
 * `psalm.xml` for which ones and why. With them suppressed
 * the batch verdict is byte-identical to the per-file verdict it replaces.
 *
 * Support files need no special handling: they live in `tests/` alongside the
 * cases that use them, so the project run has already read them.
 */
final class PsalmChecker implements Checker
{
    /**
     * Diagnostics for the whole corpus, keyed by absolute file path, or null
     * until the first {@see analyse()} asks for them.
     *
     * @var array<string, array<int, list<string>>>|null
     */
    private ?array $report = null;

    public function __construct(
        private readonly string $projectRoot,
        private readonly string $binaryPath,
        private readonly string $configPath,
        private readonly string $toolName = 'psalm',
    ) {
    }

    public function name(): string
    {
        return $this->toolName;
    }

    public function version(): string
    {
        $command = escapeshellarg($this->binaryPath) . ' --version';
        exec($command . ' 2>&1', $output, $exitCode);

        if ($exitCode !== 0) {
            throw new RuntimeException('Failed to determine Psalm version.');
        }

        return trim(implode("\n", $output));
    }

    /**
     * @return array<int, list<string>>
     */
    public function analyse(TestCase $testCase): array
    {
        return $this->report()[$testCase->path] ?? [];
    }

    /**
     * @return array<string, array<int, list<string>>>
     */
    private function report(): array
    {
        if ($this->report !== null) {
            return $this->report;
        }

        // No paths: the config's projectFiles is the corpus. stderr is kept off
        // stdout because it would otherwise land in the middle of the JSON.
        $command = sprintf(
            '%s --config=%s --no-progress --output-format=json 2>/dev/null',
            escapeshellarg($this->binaryPath),
            escapeshellarg($this->configPath),
        );

        exec($command, $output, $exitCode);

        // 0 = clean, 2 = issues found. Anything else is a failed invocation,
        // e.g. Psalm 6 crashing on PHP 8.6 partial function application.
        // Fall back to isolating the crashing file(s) so one file's crash
        // records as a failure on that file instead of aborting the column.
        if ($exitCode !== 0 && $exitCode !== 2) {
            return $this->reportWithCrashFallback();
        }

        return $this->report = $this->parseOutput(implode("\n", $output));
    }

    /**
     * Isolate any file(s) that crash Psalm, run the remaining corpus in one
     * batch, and attach the crash diagnostic on line 1 of each crashing file.
     *
     * @return array<string, array<int, list<string>>>
     */
    private function reportWithCrashFallback(): array
    {
        $testsDir = $this->resolveTestsDir();
        $files = $this->listPhpFiles($testsDir);
        if ($files === []) {
            throw new RuntimeException(sprintf('%s invocation failed with no test files found', $this->toolName));
        }

        /** @var array<string, string> $crashingFiles file path => crash summary */
        $crashingFiles = [];
        $this->findCrashingFiles($files, $crashingFiles);

        if ($crashingFiles === []) {
            throw new RuntimeException(sprintf('%s invocation failed even after isolating files', $this->toolName));
        }

        $remaining = array_values(array_diff($files, array_keys($crashingFiles)));
        $byFile = [];
        if ($remaining !== []) {
            [$exitCode, $stdout, $stderr] = $this->runWithFiles($remaining);
            if ($exitCode !== 0 && $exitCode !== 2) {
                throw new RuntimeException(sprintf('%s batch fallback failed (exit %d): %s', $this->toolName, $exitCode, $stderr));
            }
            $byFile = $this->parseOutput($stdout);
        }

        foreach ($crashingFiles as $filePath => $summary) {
            $byFile[$filePath] = [1 => [$summary]];
        }

        return $this->report = $byFile;
    }

    /**
     * Binary-search a file list to find every file that makes Psalm crash.
     *
     * @param list<string> $files
     * @param array<string, string> $crashingFiles
     */
    private function findCrashingFiles(array $files, array &$crashingFiles): void
    {
        [$exitCode, , $stderr] = $this->runWithFiles($files);
        if ($exitCode === 0 || $exitCode === 2) {
            return;
        }

        if (count($files) === 1) {
            $crashingFiles[$files[0]] = $this->summarizeCrash($stderr, $exitCode);
            return;
        }

        $mid = intdiv(count($files), 2);
        $this->findCrashingFiles(array_slice($files, 0, $mid), $crashingFiles);
        $this->findCrashingFiles(array_slice($files, $mid), $crashingFiles);
    }

    /**
     * @param list<string> $files
     * @return array{0: int, 1: string, 2: string}
     */
    private function runWithFiles(array $files): array
    {
        $tempConfig = $this->writeTempConfig($files);
        $stderrFile = tempnam(sys_get_temp_dir(), 'psalm-err-');
        if ($stderrFile === false) {
            @unlink($tempConfig);
            throw new RuntimeException('Failed to create temp file for Psalm stderr.');
        }

        try {
            $command = sprintf(
                '%s --config=%s --no-progress --output-format=json 2>%s',
                escapeshellarg($this->binaryPath),
                escapeshellarg($tempConfig),
                escapeshellarg($stderrFile),
            );
            exec($command, $output, $exitCode);
            $stderr = file_get_contents($stderrFile);

            return [$exitCode, implode("\n", $output), is_string($stderr) ? $stderr : ''];
        } finally {
            @unlink($tempConfig);
            @unlink($stderrFile);
        }
    }

    /**
     * @param list<string> $files
     */
    private function writeTempConfig(array $files): string
    {
        $xml = file_get_contents($this->configPath);
        if ($xml === false) {
            throw new RuntimeException(sprintf('Failed to read Psalm config: %s', $this->configPath));
        }

        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = true;
        if (!$doc->loadXML($xml)) {
            throw new RuntimeException(sprintf('Failed to parse Psalm config XML: %s', $this->configPath));
        }

        $root = $doc->documentElement;
        if ($root === null) {
            throw new RuntimeException(sprintf('Invalid Psalm config XML: %s', $this->configPath));
        }

        foreach ($root->getElementsByTagName('projectFiles') as $existing) {
            $root->removeChild($existing);
        }

        $projectFiles = $doc->createElement('projectFiles');
        foreach ($files as $file) {
            $el = $doc->createElement('file');
            $el->setAttribute('name', $file);
            $projectFiles->appendChild($el);
        }
        $root->appendChild($projectFiles);

        $tempPath = tempnam(sys_get_temp_dir(), 'psalm-cfg-');
        if ($tempPath === false) {
            throw new RuntimeException('Failed to create temporary Psalm config.');
        }
        $xmlPath = $tempPath . '.xml';
        @unlink($tempPath);

        if ($doc->save($xmlPath) === false) {
            throw new RuntimeException('Failed to write temporary Psalm config.');
        }

        return $xmlPath;
    }

    private function resolveTestsDir(): string
    {
        $dir = dirname($this->configPath) . '/tests';
        $real = realpath($dir);
        if ($real === false || !is_dir($real)) {
            throw new RuntimeException(sprintf('Tests directory not found near %s', $this->configPath));
        }

        return $real;
    }

    /**
     * @return list<string>
     */
    private function listPhpFiles(string $testsDir): array
    {
        $entries = scandir($testsDir);
        if ($entries === false) {
            return [];
        }

        $files = [];
        foreach ($entries as $entry) {
            if (!str_ends_with($entry, '.php')) {
                continue;
            }
            $path = $testsDir . '/' . $entry;
            if (is_file($path)) {
                $files[] = $path;
            }
        }
        sort($files);

        return $files;
    }

    private function summarizeCrash(string $stderr, int $exitCode): string
    {
        foreach (preg_split('/\r?\n/', trim($stderr)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if (preg_match('/^(?:Uncaught\s+\S+|Fatal error:|Internal Psalm error)/i', $line) === 1) {
                return sprintf('%s [Crash]', $line);
            }
        }

        return sprintf('Psalm crashed with exit code %d [Crash]', $exitCode);
    }

    /**
     * @return array<string, array<int, list<string>>>
     */
    private function parseOutput(string $output): array
    {
        $trimmed = $output;
        if (preg_match('/^[\[{]/m', $output, $match, PREG_OFFSET_CAPTURE) === 1) {
            $trimmed = substr($output, $match[0][1]);
        }
        /** @var mixed $data */
        $data = json_decode($trimmed, true);
        if (!is_array($data)) {
            throw new RuntimeException(sprintf('Failed to parse %s output', $this->toolName));
        }

        $issues = array_is_list($data) ? $data : ($data['issues'] ?? []);
        if (!is_array($issues)) {
            return [];
        }

        $byFile = [];

        foreach ($issues as $issue) {
            if (!is_array($issue)) {
                continue;
            }

            $filePath = (string) ($issue['file_path'] ?? '');
            $lineNumber = (int) ($issue['line_from'] ?? 0);
            $message = trim((string) ($issue['message'] ?? ''));
            $type = trim((string) ($issue['type'] ?? ''));

            if ($filePath === '' || $lineNumber <= 0 || $message === '') {
                continue;
            }

            $formatted = $type !== '' ? sprintf('%s [%s]', $message, $type) : $message;
            $byFile[$filePath][$lineNumber] ??= [];
            $byFile[$filePath][$lineNumber][] = $formatted;
        }

        foreach ($byFile as &$diagnostics) {
            ksort($diagnostics);
        }

        return $byFile;
    }
}
