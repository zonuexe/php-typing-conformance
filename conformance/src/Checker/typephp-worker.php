<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use PhpParser\Node\Stmt;
use PhpParser\ParserFactory;
use TypePHP\Internal\Util\Config;
use TypePHP\TypePHP;

$vendorAutoload = __DIR__ . '/../../../vendor-bin/typephp/vendor/autoload.php';
if (!is_file($vendorAutoload)) {
    fwrite(STDERR, "TypePHP autoloader not found at {$vendorAutoload}\n");
    exit(2);
}

define('TYPEPHP_BOOTED', true);
require_once $vendorAutoload;

$args = array_slice($argv, 1);
if (($args[0] ?? '') === '--version') {
    $version = InstalledVersions::getPrettyVersion('typephp/typephp') ?? 'unknown';
    echo 'typephp ' . ltrim($version, 'v') . "\n";
    exit(0);
}

if (($args[0] ?? '') !== '--worker-json' || !isset($args[1])) {
    fwrite(STDERR, "Usage: php typephp-worker.php --version | --worker-json <file> [support...]\n");
    exit(2);
}

$file = $args[1];
$supportFiles = array_slice($args, 2);

$code = file_get_contents($file);
if ($code === false) {
    echo json_encode(['status' => 'read_error', 'diagnostics' => []]);
    exit(0);
}

$parser = (new ParserFactory())->createForHostVersion();
try {
    $ast = $parser->parse($code);
} catch (\Throwable $e) {
    echo json_encode(['status' => 'parse_error', 'error' => $e->getMessage(), 'diagnostics' => []]);
    exit(0);
}

if ($ast === null) {
    echo json_encode(['status' => 'parse_error', 'error' => 'null AST', 'diagnostics' => []]);
    exit(0);
}

$wrappedCode = spliceTryCatchInPlace($code, $ast);

$hash = md5($file);
$tmpFile = sys_get_temp_dir() . '/tp_conf_' . $hash . '.php';
$reportFile = sys_get_temp_dir() . '/tp_report_' . $hash . '.json';
$cacheDir = sys_get_temp_dir() . '/tp_cache_' . $hash;

file_put_contents($tmpFile, $wrappedCode);
$tmpFile = realpath($tmpFile) ?: $tmpFile;

$includes = [str_replace('\\', '/', $tmpFile)];
foreach ($supportFiles as $sf) {
    $rsf = realpath($sf);
    if ($rsf !== false) {
        $includes[] = str_replace('\\', '/', $rsf);
    }
}

Config::set([
    'enabled' => true,
    'on_violation' => 'report',
    'include' => $includes,
    'exclude' => [],
    'cache_dir' => $cacheDir,
    'report_path' => $reportFile,
    'silent_report' => true,
]);

TypePHP::clearViolations();
TypePHP::boot();

$GLOBALS['__tp_events'] = [];
$GLOBALS['__tp_current_line'] = 0;
$GLOBALS['__tp_drained'] = 0;
$GLOBALS['__tp_drain'] = static function (int $stmtLine): void {
    $all = TypePHP::getViolations();
    $total = count($all);
    for ($i = $GLOBALS['__tp_drained']; $i < $total; $i++) {
        $GLOBALS['__tp_events'][] = [
            'stmt_line' => $stmtLine,
            'source' => 'typephp_report',
            'message' => $all[$i]->message,
        ];
    }
    $GLOBALS['__tp_drained'] = $total;
};

set_error_handler(static function (int $errno, string $errstr): bool {
    $GLOBALS['__tp_events'][] = [
        'stmt_line' => $GLOBALS['__tp_current_line'] ?? 0,
        'source' => str_starts_with($errstr, '[TypePHP Violation]') ? 'typephp_warning' : 'php_warning',
        'message' => $errstr,
    ];

    return true;
});

ob_start();
$status = 'ok';
$fatalMsg = null;

try {
    foreach ($supportFiles as $sf) {
        if (is_file($sf)) {
            require_once $sf;
        }
    }
    require $tmpFile;
} catch (\Throwable $e) {
    $status = 'uncaught';
    $fatalMsg = get_class($e) . ': ' . $e->getMessage();
}
ob_end_clean();
restore_error_handler();

// Drain any violations emitted outside wrapped statements (e.g. class/global const declarations).
$allViolations = TypePHP::getViolations();
$totalViolations = count($allViolations);
for ($i = $GLOBALS['__tp_drained']; $i < $totalViolations; $i++) {
    $v = $allViolations[$i];
    $GLOBALS['__tp_events'][] = [
        'stmt_line' => $v->line,
        'source' => 'typephp_report',
        'message' => $v->message,
    ];
}

/** @var array<int, list<string>> $diagnostics */
$diagnostics = [];
foreach ($GLOBALS['__tp_events'] as $ev) {
    if ($ev['source'] === 'typephp_report') {
        $line = (int) $ev['stmt_line'];
        if ($line > 0) {
            $diagnostics[$line][] = (string) $ev['message'];
        }
    }
}

@unlink($tmpFile);
@unlink($reportFile);

echo json_encode([
    'status' => $status,
    'fatal' => $fatalMsg,
    'diagnostics' => $diagnostics,
]);

/**
 * Splice single-line try-catch wrappers around top-level executable statements
 * in-place so every line number in the temporary file matches the original.
 *
 * @param list<Stmt> $ast
 */
function spliceTryCatchInPlace(string $code, array $ast): string
{
    /** @var list<array{start: int, end: int, line: int}> $targets */
    $targets = [];
    collectTopLevelExecutableStatements($ast, $targets);

    // Apply from back to front so byte offsets remain valid.
    usort($targets, static fn (array $a, array $b): int => $b['start'] <=> $a['start']);

    foreach ($targets as $target) {
        $line = $target['line'];
        $prefix = sprintf(
            "\$GLOBALS['__tp_current_line'] = %d; (\$GLOBALS['__tp_drain'])(%d); try { ",
            $line,
            $line,
        );
        $suffix = sprintf(
            " } catch (\\Throwable \$__tp_e) {} (\$GLOBALS['__tp_drain'])(%d);",
            $line,
        );

        $before = substr($code, 0, $target['start']);
        $body = substr($code, $target['start'], $target['end'] - $target['start'] + 1);
        $after = substr($code, $target['end'] + 1);
        $code = $before . $prefix . $body . $suffix . $after;
    }

    return $code;
}

/**
 * @param list<Stmt> $stmts
 * @param list<array{start: int, end: int, line: int}> $targets
 */
function collectTopLevelExecutableStatements(array $stmts, array &$targets): void
{
    foreach ($stmts as $stmt) {
        if ($stmt instanceof Stmt\Namespace_) {
            collectTopLevelExecutableStatements($stmt->stmts, $targets);
            continue;
        }

        if (
            $stmt instanceof Stmt\Declare_
            || $stmt instanceof Stmt\Use_
            || $stmt instanceof Stmt\GroupUse
            || $stmt instanceof Stmt\Function_
            || $stmt instanceof Stmt\Class_
            || $stmt instanceof Stmt\Interface_
            || $stmt instanceof Stmt\Trait_
            || $stmt instanceof Stmt\Enum_
            || $stmt instanceof Stmt\Const_
            || $stmt instanceof Stmt\Nop
        ) {
            continue;
        }

        $start = $stmt->getStartFilePos();
        $end = $stmt->getEndFilePos();
        if ($start >= 0 && $end >= $start) {
            $targets[] = [
                'start' => $start,
                'end' => $end,
                'line' => $stmt->getStartLine(),
            ];
        }
    }
}
