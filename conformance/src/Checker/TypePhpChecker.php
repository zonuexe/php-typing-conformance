<?php

declare(strict_types=1);

namespace Conformance\Checker;

use Conformance\Discovery\TestCase;
use RuntimeException;

use function escapeshellarg;
use function exec;
use function fclose;
use function implode;
use function in_array;
use function is_array;
use function is_resource;
use function json_decode;
use function microtime;
use function proc_close;
use function proc_get_status;
use function proc_open;
use function proc_terminate;
use function sprintf;
use function stream_get_contents;
use function stream_set_blocking;
use function trim;
use function usleep;

/**
 * Experimental adapter for TypePHP (https://typephp.dev/), a pure-PHP runtime
 * type checker using stream-wrapper load-time weaving.
 *
 * Because TypePHP enforces contracts only when code is executed, `typephp-worker.php`
 * rewrites top-level executable statements in each test file into individual
 * `try { ... } catch (\Throwable)` blocks and runs the file in Audit Report
 * Mode (`on_violation => 'report'`). Only violations emitted by TypePHP itself
 * (`TypePHP::getViolations()`) are mapped back to the originating statement line;
 * PHP native runtime errors and uncalled function bodies are not counted.
 *
 * Shown between `psalm` and `mago` in `Report::DISPLAY_TOOLS` (run via `--tool=typephp`).
 */
final class TypePhpChecker implements CoverageAware
{
    private readonly string $workerPath;

    /** @var array<string, array{covered: bool, reason: string}> */
    private array $coverageCache = [];

    public function __construct(
        private readonly string $phpBinary = PHP_BINARY,
        ?string $workerPath = null,
        private readonly float $timeoutSeconds = 5.0,
    ) {
        $this->workerPath = $workerPath ?? __DIR__ . '/typephp-worker.php';
    }

    public function name(): string
    {
        return 'typephp';
    }

    public function version(): string
    {
        $command = sprintf(
            '%s %s --version 2>&1',
            escapeshellarg($this->phpBinary),
            escapeshellarg($this->workerPath),
        );
        exec($command, $output, $exitCode);

        if ($exitCode !== 0) {
            throw new RuntimeException('Failed to determine TypePHP version.');
        }

        return trim(implode("\n", $output));
    }

    public function covers(TestCase $testCase): bool
    {
        return $this->checkCoverage($testCase)['covered'];
    }

    public function coverageGap(TestCase $testCase): string
    {
        return $this->checkCoverage($testCase)['reason'];
    }

    /**
     * @return array{covered: bool, reason: string}
     */
    private function checkCoverage(TestCase $testCase): array
    {
        if (isset($this->coverageCache[$testCase->path])) {
            return $this->coverageCache[$testCase->path];
        }

        if (in_array($testCase->groupKey, ['debug', 'directives', 'stubs'], true)) {
            return $this->coverageCache[$testCase->path] = [
                'covered' => false,
                'reason' => sprintf('Runtime enforcer skipped: %s tests are static-only', $testCase->groupKey),
            ];
        }

        $command = sprintf(
            '%s -d display_errors=0 -d log_errors=0 %s --check-coverage %s',
            escapeshellarg($this->phpBinary),
            escapeshellarg($this->workerPath),
            escapeshellarg($testCase->path),
        );
        exec($command, $output, $exitCode);

        if ($exitCode !== 0) {
            return $this->coverageCache[$testCase->path] = [
                'covered' => false,
                'reason' => 'Runtime enforcer coverage check failed',
            ];
        }

        /** @var mixed $data */
        $data = json_decode(trim(implode("\n", $output)), true);
        if (!is_array($data)) {
            return $this->coverageCache[$testCase->path] = [
                'covered' => false,
                'reason' => 'Runtime enforcer coverage check returned invalid output',
            ];
        }

        return $this->coverageCache[$testCase->path] = [
            'covered' => (bool) ($data['covered'] ?? false),
            'reason' => (string) ($data['reason'] ?? ''),
        ];
    }

    /**
     * @return array<int, list<string>>
     */
    public function analyse(TestCase $testCase): array
    {
        $cmdParts = [
            escapeshellarg($this->phpBinary),
            '-d',
            'display_errors=0',
            '-d',
            'log_errors=0',
            escapeshellarg($this->workerPath),
            '--worker-json',
            escapeshellarg($testCase->path),
        ];
        foreach ($testCase->supportPaths as $supportPath) {
            $cmdParts[] = escapeshellarg($supportPath);
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open(implode(' ', $cmdParts), $descriptors, $pipes);
        if (!is_resource($proc)) {
            throw new RuntimeException(sprintf('Failed to spawn TypePHP worker for %s', $testCase->fileName));
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $deadline = microtime(true) + $this->timeoutSeconds;
        $timedOut = false;

        while (true) {
            $status = proc_get_status($proc);
            $stdout .= stream_get_contents($pipes[1]) ?: '';
            stream_get_contents($pipes[2]);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) > $deadline) {
                proc_terminate($proc, 9);
                $timedOut = true;
                break;
            }
            usleep(10000);
        }

        $stdout .= stream_get_contents($pipes[1]) ?: '';
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        if ($timedOut) {
            return [];
        }

        /** @var mixed $data */
        $data = json_decode(trim($stdout), true);
        if (!is_array($data)) {
            // Compile-time fatal errors on intentionally invalid PHP tests abort the worker.
            return [];
        }

        $diagnostics = [];
        foreach ($data['diagnostics'] ?? [] as $line => $messages) {
            if (!is_array($messages)) {
                continue;
            }
            $lineNum = (int) $line;
            if ($lineNum <= 0) {
                continue;
            }
            foreach ($messages as $message) {
                $text = trim((string) $message);
                if ($text !== '') {
                    $diagnostics[$lineNum][] = $text;
                }
            }
        }

        return $diagnostics;
    }
}
