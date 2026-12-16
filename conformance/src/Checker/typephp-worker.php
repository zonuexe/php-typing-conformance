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

if (($args[0] ?? '') === '--check-coverage' && isset($args[1])) {
    $file = $args[1];
    $code = file_get_contents($file);
    if ($code === false) {
        echo json_encode(['covered' => false, 'reason' => 'unreadable file']);
        exit(0);
    }
    $parser = (new ParserFactory())->createForHostVersion();
    try {
        $ast = $parser->parse($code);
    } catch (\Throwable) {
        echo json_encode(['covered' => false, 'reason' => 'parse error']);
        exit(0);
    }
    if ($ast === null) {
        echo json_encode(['covered' => false, 'reason' => 'null AST']);
        exit(0);
    }
    $targets = [];
    collectTopLevelExecutableStatements($ast, $targets);
    $hasContracts = $targets !== [] || hasConstantVarContract($ast);
    echo json_encode([
        'covered' => $hasContracts,
        'reason' => $hasContracts ? '' : 'Runtime enforcer skipped: no top-level executable statements or constant contracts',
    ]);
    exit(0);
}

if (($args[0] ?? '') !== '--worker-json' || !isset($args[1])) {
    fwrite(STDERR, "Usage: php typephp-worker.php --version | --check-coverage <file> | --worker-json <file> [support...]\n");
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

$tmpFile = sys_get_temp_dir() . '/tp_conf_' . getmypid() . '_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($tmpFile, $wrappedCode);
$tmpFile = realpath($tmpFile) ?: $tmpFile;
register_shutdown_function(static function () use ($tmpFile): void {
    @unlink($tmpFile);
});

$normalizedTmpFile = str_replace('\\', '/', $tmpFile);
$includes = [$normalizedTmpFile];
foreach ($supportFiles as $sf) {
    $rsf = realpath($sf);
    if ($rsf !== false) {
        $includes[] = str_replace('\\', '/', $rsf);
    }
}

Config::set([
    'enabled' => true,
    'on_violation' => 'report',
    'cache' => false,
    'include' => $includes,
    'exclude' => [],
]);

TypePHP::clearViolations();
TypePHP::boot();

/** @var array<int, list<string>> $diagnostics */
$diagnostics = [];

$GLOBALS['__tp_drain_raw'] = static function () use (&$diagnostics, $normalizedTmpFile): void {
    foreach (TypePHP::getViolations() as $v) {
        if (str_replace('\\', '/', $v->file) !== $normalizedTmpFile) {
            continue;
        }
        if ($v->line > 0) {
            $diagnostics[$v->line][] = $v->message;
        }
    }
    TypePHP::clearViolations();
};

$GLOBALS['__tp_drain'] = static function (int $startLine, int $endLine) use (&$diagnostics, $normalizedTmpFile): void {
    foreach (TypePHP::getViolations() as $v) {
        $vFile = str_replace('\\', '/', $v->file);
        if ($vFile === $normalizedTmpFile) {
            $line = ($v->line >= $startLine && $v->line <= $endLine) ? $v->line : $startLine;
        } elseif ($v->caller !== null && str_contains(str_replace('\\', '/', $v->caller), $normalizedTmpFile)) {
            $line = $startLine;
        } else {
            continue;
        }
        if ($line > 0) {
            $diagnostics[$line][] = $v->message;
        }
    }
    TypePHP::clearViolations();
};

set_error_handler(static fn (): bool => true);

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
($GLOBALS['__tp_drain_raw'])();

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
    /** @var list<array{start: int, end: int, startLine: int, endLine: int}> $targets */
    $targets = [];
    collectTopLevelExecutableStatements($ast, $targets);

    // Apply from back to front so byte offsets remain valid.
    usort($targets, static fn (array $a, array $b): int => $b['start'] <=> $a['start']);

    foreach ($targets as $target) {
        $prefix = '($GLOBALS[\'__tp_drain_raw\'])(); try { ';
        $suffix = sprintf(
            ' } catch (\\Throwable $__tp_e) {} ($GLOBALS[\'__tp_drain\'])(%d, %d);',
            $target['startLine'],
            $target['endLine'],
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
 * @param list<array{start: int, end: int, startLine: int, endLine: int}> $targets
 */
function collectTopLevelExecutableStatements(array $stmts, array &$targets): void
{
    foreach ($stmts as $stmt) {
        if ($stmt instanceof Stmt\Namespace_) {
            collectTopLevelExecutableStatements($stmt->stmts, $targets);
            continue;
        }

        if ($stmt instanceof Stmt\Declare_) {
            if ($stmt->stmts !== null) {
                collectTopLevelExecutableStatements($stmt->stmts, $targets);
            }
            continue;
        }

        if (
            $stmt instanceof Stmt\Use_
            || $stmt instanceof Stmt\GroupUse
            || $stmt instanceof Stmt\Function_
            || $stmt instanceof Stmt\Class_
            || $stmt instanceof Stmt\Interface_
            || $stmt instanceof Stmt\Trait_
            || $stmt instanceof Stmt\Enum_
            || $stmt instanceof Stmt\Const_
            || $stmt instanceof Stmt\Nop
            || $stmt instanceof Stmt\HaltCompiler
            || $stmt instanceof Stmt\InlineHTML
            || $stmt instanceof Stmt\Label
        ) {
            continue;
        }

        // Include leading docblocks/comments inside the try block so inline @var
        // and closure contracts remain attached to the statement node.
        $comments = $stmt->getComments();
        $start = $comments !== [] ? $comments[0]->getStartFilePos() : $stmt->getStartFilePos();
        $end = $stmt->getEndFilePos();
        if ($start >= 0 && $end >= $start) {
            $targets[] = [
                'start' => $start,
                'end' => $end,
                'startLine' => $stmt->getStartLine(),
                'endLine' => $stmt->getEndLine(),
            ];
        }
    }
}

/**
 * @param list<Stmt> $stmts
 */
function hasConstantVarContract(array $stmts): bool
{
    foreach ($stmts as $stmt) {
        if ($stmt instanceof Stmt\Namespace_) {
            if (hasConstantVarContract($stmt->stmts)) {
                return true;
            }
            continue;
        }
        if ($stmt instanceof Stmt\Const_) {
            $doc = $stmt->getDocComment();
            if ($doc !== null && str_contains($doc->getText(), '@var')) {
                return true;
            }
        }
        if ($stmt instanceof Stmt\Class_ || $stmt instanceof Stmt\Interface_ || $stmt instanceof Stmt\Trait_ || $stmt instanceof Stmt\Enum_) {
            foreach ($stmt->stmts as $member) {
                if ($member instanceof Stmt\ClassConst) {
                    $doc = $member->getDocComment();
                    if ($doc !== null && str_contains($doc->getText(), '@var')) {
                        return true;
                    }
                }
            }
        }
    }

    return false;
}
