<?php

declare(strict_types=1);

/**
 * Test runner CyberLab.
 *
 * Pemakaian (CLI):
 *   php tests/run.php
 *   php tests/run.php --filter=login
 *   php tests/run.php --list
 *
 * Exit code 0 = seluruh test lulus, 1 = ada kegagalan, 2 = database test
 * tidak dapat disiapkan.
 */

use CyberLab\Tests\AssertionFailed;
use CyberLab\Tests\TestCase;

require __DIR__ . '/bootstrap.php';

/**
 * Menulis keluaran standar (aman untuk SAPI CLI maupun web).
 */
function runner_out(string $text): void
{
    if (defined('STDOUT')) {
        fwrite(STDOUT, $text);
        return;
    }

    echo $text;
}

/**
 * Menulis pesan kesalahan (fallback ke stdout bila STDERR tidak ada).
 */
function runner_err(string $text): void
{
    if (defined('STDERR')) {
        fwrite(STDERR, $text);
        return;
    }

    echo $text;
}

/**
 * Opsi dari argumen CLI (--filter=login) maupun query string (?filter=login).
 *
 * @return array<string,string>
 */
function runner_options(): array
{
    $options = [];

    if (isset($GLOBALS['argv']) && is_array($GLOBALS['argv'])) {
        foreach (array_slice($GLOBALS['argv'], 1) as $argument) {
            if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', (string) $argument, $matches) === 1) {
                $options[$matches[1]] = $matches[2] ?? '1';
            }
        }
    }

    foreach ($_GET as $key => $value) {
        if (is_string($key) && is_string($value) && !isset($options[$key])) {
            $options[$key] = $value;
        }
    }

    return $options;
}

$options  = runner_options();
$filter   = $options['filter'] ?? '';
$listOnly = isset($options['list']);
$verbose  = isset($options['verbose']);

$start = microtime(true);

runner_out("\n");
runner_out("  CyberLab V4 — test suite\n");
runner_out("  database : " . test_db_config()['name'] . "\n");
runner_out("  PHP      : " . PHP_VERSION . "\n");
runner_out(str_repeat('─', 72) . "\n");

try {
    test_prepare_database();
} catch (Throwable $e) {
    runner_err("\n  [FATAL] Tidak dapat menyiapkan database test:\n  " . $e->getMessage() . "\n\n");
    runner_err("  Periksa variabel TEST_DB_* / DB_* dan pastikan server MySQL berjalan.\n\n");
    exit(2);
}

$caseFiles = glob(__DIR__ . '/cases/*.php') ?: [];
sort($caseFiles);

$total    = 0;
$passed   = 0;
$failed   = 0;
$failures = [];

foreach ($caseFiles as $file) {
    /** @var array<string,callable> $cases */
    $cases = require $file;

    if (!is_array($cases)) {
        continue;
    }

    $group = basename($file, '.php');

    if ($filter !== '') {
        $matched = [];

        foreach ($cases as $name => $callback) {
            if (stripos($group . ' ' . $name, $filter) !== false) {
                $matched[$name] = $callback;
            }
        }

        if ($matched === []) {
            continue;
        }

        $cases = $matched;
    }

    if ($listOnly) {
        foreach (array_keys($cases) as $name) {
            runner_out('  [' . $group . '] ' . $name . "\n");
        }

        $total += count($cases);
        continue;
    }

    runner_out("\n  ▸ " . $group . "\n");

    foreach ($cases as $name => $callback) {
        $total++;
        $testStart = microtime(true);

        try {
            test_reset();
            $callback();
            $passed++;
            runner_out(sprintf("    ✓ %s (%d ms)\n", $name, (int) ((microtime(true) - $testStart) * 1000)));
        } catch (AssertionFailed $e) {
            $failed++;
            $failures[] = [$group . ' → ' . $name, $e->getMessage()];
            runner_out(sprintf("    ✗ %s\n      %s\n", $name, $e->getMessage()));
        } catch (Throwable $e) {
            $failed++;
            $failures[] = [$group . ' → ' . $name, $e::class . ': ' . $e->getMessage()];
            runner_out(sprintf("    ✗ %s\n      %s: %s\n", $name, $e::class, $e->getMessage()));

            if ($verbose) {
                runner_out('      at ' . $e->getFile() . ':' . $e->getLine() . "\n");
            }
        }
    }
}

$elapsed = microtime(true) - $start;

runner_out("\n" . str_repeat('─', 72) . "\n");

if ($listOnly) {
    runner_out(sprintf("  %d test terdaftar\n\n", $total));
    exit(0);
}

runner_out(sprintf(
    "  Hasil: %d lulus, %d gagal, %d total · %d assertion · %.2fs\n",
    $passed,
    $failed,
    $total,
    TestCase::$assertions,
    $elapsed
));

if ($failures !== []) {
    runner_out("\n  Kegagalan:\n");

    foreach ($failures as [$name, $message]) {
        runner_out('   - ' . $name . "\n     " . $message . "\n");
    }

    runner_out("\n");
    exit(1);
}

runner_out("  Semua test lulus.\n\n");
exit(0);
