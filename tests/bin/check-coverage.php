<?php

/**
 * Coverage gate: fails unless the Clover report exists, measures the library's production
 * files (src/) and covers every executable statement.
 *
 *   php tests/bin/check-coverage.php build/coverage.xml [--badge=build/coverage-badge.json]
 *
 * Exit codes: 0 = all statements covered, 1 = gate failed, 2 = usage error.
 * The optional badge file is a shields.io "endpoint" document built from the same totals.
 */

declare(strict_types=1);

$report = $argv[1] ?? null;
$badge = null;
foreach (array_slice($argv, 2) as $arg) {
    if (str_starts_with($arg, '--badge=')) {
        $badge = substr($arg, 8);
    }
}
if ($report === null) {
    fwrite(STDERR, "usage: php tests/bin/check-coverage.php <clover.xml> [--badge=<file.json>]\n");
    exit(2);
}

$fail = static function (string $message): never {
    fwrite(STDERR, "Coverage gate FAILED: {$message}\n");
    exit(1);
};

if (!is_file($report) || filesize($report) === 0) {
    $fail("report {$report} is missing or empty");
}
$xml = @simplexml_load_file($report);
if ($xml === false || !isset($xml->project->metrics)) {
    $fail("report {$report} is not a Clover document");
}

$metrics = $xml->project->metrics;
$statements = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$files = (int) $metrics['files'];

// Every production file must be measured, including files no test touches.
$src = realpath(__DIR__ . '/../../src');
$expected = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string) $src, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php') {
        $expected[] = $file->getRealPath();
    }
}
$measured = [];
foreach ($xml->xpath('//file') ?: [] as $file) {
    $measured[] = (string) $file['name'];
}
$missing = array_diff($expected, $measured);
$foreign = array_filter($measured, static fn (string $name): bool => !str_starts_with($name, (string) $src . DIRECTORY_SEPARATOR));

printf("Clover project totals: %d/%d statements covered in %d files\n", $covered, $statements, $files);

if ($statements === 0) {
    $fail('the report contains no executable statements');
}
if ($missing !== []) {
    $fail('production files not measured: ' . implode(', ', $missing));
}
if ($foreign !== []) {
    $fail('files outside src/ in the denominator: ' . implode(', ', $foreign));
}
if ($covered !== $statements) {
    $uncovered = [];
    foreach ($xml->xpath('//file') ?: [] as $file) {
        foreach ($file->line as $line) {
            if ((string) $line['type'] === 'stmt' && (int) $line['count'] === 0) {
                $uncovered[] = substr((string) $file['name'], strlen((string) $src) + 1) . ':' . $line['num'];
            }
        }
    }
    $fail(sprintf('%d of %d statements are not covered: %s', $statements - $covered, $statements, implode(', ', $uncovered)));
}

if ($badge !== null) {
    file_put_contents($badge, json_encode([
        'schemaVersion' => 1,
        'label' => 'coverage',
        'message' => sprintf('%d%% (%d/%d lines)', intdiv($covered * 100, $statements), $covered, $statements),
        'color' => 'brightgreen',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}

echo "Coverage gate passed\n";
