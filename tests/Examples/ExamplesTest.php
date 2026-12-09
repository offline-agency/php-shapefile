<?php

declare(strict_types=1);

use Shapefile\Tests\Support\ReadmeExamples;

/*
 * The README examples are the files in examples/: they must stay identical to the README code
 * blocks and produce the documented output. tests/bin/run-examples.sh runs the same files in a
 * clean Composer consumer (CI job "examples").
 */

const REPO_ROOT = __DIR__ . '/../..';

it('keeps every README example block identical to its example file', function (): void {
    $blocks = ReadmeExamples::blocks(REPO_ROOT . '/README.md');
    $files = array_merge(
        glob(REPO_ROOT . '/examples/*.php') ?: [],
        glob(REPO_ROOT . '/examples/*.expected.txt') ?: [],
    );

    expect(array_keys($blocks))->toEqualCanonicalizing(array_map(fn (string $f): string => 'examples/' . basename($f), $files));
    foreach ($blocks as $file => $content) {
        expect($content)->toBe(file_get_contents(REPO_ROOT . '/' . $file), "README block for {$file} drifted");
    }
});

it('ships the example fixture as the GDAL-written points_utf8 layer', function (string $extension): void {
    expect(file_get_contents(REPO_ROOT . "/examples/fixtures/places.{$extension}"))
        ->toBe(file_get_contents(REPO_ROOT . "/tests/Fixtures/gdal/points_utf8/points_utf8.{$extension}"));
})->with(['shp', 'shx', 'dbf', 'prj', 'cpg']);

it('runs each example and prints the documented output', function (string $example): void {
    // Same layout as a consumer project: the script, vendor/autoload.php and fixtures/ side by side.
    copy(REPO_ROOT . "/examples/{$example}.php", "{$this->dir}/{$example}.php");
    mkdir("{$this->dir}/vendor");
    file_put_contents("{$this->dir}/vendor/autoload.php", '<?php require ' . var_export(realpath(REPO_ROOT . '/vendor/autoload.php'), true) . ';');
    mkdir("{$this->dir}/fixtures");
    foreach (glob(REPO_ROOT . '/examples/fixtures/*') ?: [] as $fixture) {
        copy($fixture, "{$this->dir}/fixtures/" . basename($fixture));
    }

    $process = proc_open([PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', "{$example}.php"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->dir);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    $exit = proc_close($process);

    expect($stderr)->toBe('')
        ->and($exit)->toBe(0)
        ->and($stdout)->toBe(file_get_contents(REPO_ROOT . "/examples/{$example}.expected.txt"));
})->with(['read-records', 'write-and-verify']);
