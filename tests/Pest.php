<?php

declare(strict_types=1);

use Shapefile\Shapefile;
use Shapefile\ShapefileException;
use Shapefile\Tests\Support\Workspace;

/*
 * Every test gets a fresh scratch directory in $this->dir, removed afterwards.
 */
pest()->beforeEach(function (): void {
    $this->dir = Workspace::create('t');
})->afterEach(function (): void {
    Workspace::remove($this->dir);
})->in('Unit', 'Regression', 'Interop', 'Examples');

/** Absolute path of a committed GDAL-written fixture layer (.shp). */
function gdalFixture(string $layer): string
{
    return __DIR__ . "/Fixtures/gdal/{$layer}/{$layer}.shp";
}

/** Absolute path of a fixture source file. */
function fixtureSource(string $name): string
{
    return __DIR__ . "/Fixtures/sources/{$name}";
}

/**
 * Asserts that $callback throws a ShapefileException of the given error type and returns it.
 */
function expectShapefileError(string $errorType, callable $callback): ShapefileException
{
    try {
        $callback();
    } catch (ShapefileException $e) {
        expect($e->getErrorType())->toBe($errorType, 'Details: ' . $e->getDetails());
        expect($e->getMessage())->toBe(constant(Shapefile::class . '::' . $errorType . '_MESSAGE'));

        return $e;
    }

    throw new \PHPUnit\Framework\AssertionFailedError("Expected ShapefileException {$errorType}, nothing was thrown");
}

/**
 * Runs $callback with an error handler that turns every PHP warning/notice/deprecation into an
 * ErrorException, as frameworks such as Laravel do.
 */
function withStrictErrors(callable $callback): mixed
{
    set_error_handler(static function (int $no, string $str, string $file, int $line): never {
        throw new \ErrorException($str, 0, $no, $file, $line);
    });
    try {
        return $callback();
    } finally {
        restore_error_handler();
    }
}

/** Truncates a file to $size bytes. */
function truncateFile(string $path, int $size): void
{
    $h = fopen($path, 'r+b');
    ftruncate($h, $size);
    fclose($h);
}
