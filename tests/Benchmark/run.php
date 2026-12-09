<?php

/**
 * Deterministic read benchmark: writes polygon layers of increasing size (same geometry and
 * attributes generator, no randomness), then iterates each one record by record and reports
 * runtime and peak memory. Peak memory must not grow with the number of records.
 *
 *   php tests/Benchmark/run.php [records ...]      default: 10000 100000
 *
 * Output: one JSON object per size, then a summary line.
 */

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

use Shapefile\Geometry\Polygon;
use Shapefile\Shapefile;
use Shapefile\ShapefileReader;
use Shapefile\ShapefileWriter;

$sizes = array_map('intval', array_slice($argv, 1)) ?: [10000, 100000];
$dir = sys_get_temp_dir() . '/php-shapefile-bench-' . getmypid();
@mkdir($dir);

/** A 6-vertex ring around a grid cell, with a hole every third record. */
function benchPolygon(int $i): Polygon
{
    $x = ($i % 1000) * 10.0;
    $y = intdiv($i, 1000) * 10.0;
    $wkt = sprintf('POLYGON((%1$F %2$F, %3$F %2$F, %3$F %4$F, %5$F %4$F, %1$F %4$F, %1$F %2$F)', $x, $y, $x + 8, $y + 8, $x + 4);
    if ($i % 3 === 0) {
        $wkt .= sprintf(', (%1$F %2$F, %1$F %3$F, %4$F %3$F, %4$F %2$F, %1$F %2$F)', $x + 2, $y + 2, $y + 4, $x + 4);
    }

    return (new Polygon())->initFromWKT($wkt . ')');
}

$results = [];
foreach ($sizes as $size) {
    $shp = "{$dir}/bench_{$size}.shp";
    $writer = new ShapefileWriter($shp, [Shapefile::OPTION_EXISTING_FILES_MODE => Shapefile::MODE_OVERWRITE, Shapefile::OPTION_BUFFERED_RECORDS => 1000]);
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POLYGON);
    $writer->setCharset('UTF-8');
    $writer->addNumericField('ID', 9, 0);
    $writer->addCharField('NAME', 32);
    $writer->addNumericField('AREA', 12, 3);
    $start = hrtime(true);
    for ($i = 0; $i < $size; ++$i) {
        $writer->writeRecord(benchPolygon($i)->setDataArray(['ID' => $i, 'NAME' => "Città n. {$i}", 'AREA' => 56 - ($i % 3 === 0 ? 4 : 0)]));
    }
    $writer = null;
    $writeSeconds = (hrtime(true) - $start) / 1e9;

    gc_collect_cycles();
    memory_reset_peak_usage();
    $baseline = memory_get_usage();
    $start = hrtime(true);
    $records = 0;
    $vertices = 0;
    $checksum = 0.0;
    foreach (new ShapefileReader($shp) as $polygon) {
        ++$records;
        foreach ($polygon->getRings() as $ring) {
            $vertices += $ring->getNumPoints();
        }
        $checksum += (float) $polygon->getData('AREA');
    }
    $readSeconds = (hrtime(true) - $start) / 1e9;
    $peak = memory_get_peak_usage() - $baseline;

    $results[$size] = [
        'records' => $records,
        'vertices' => $vertices,
        'shp_bytes' => filesize($shp),
        'dbf_bytes' => filesize(substr($shp, 0, -3) . 'dbf'),
        'write_seconds' => round($writeSeconds, 3),
        'read_seconds' => round($readSeconds, 3),
        'records_per_second' => (int) round($records / $readSeconds),
        'read_peak_memory_bytes' => $peak,
        'area_checksum' => $checksum,
    ];
    echo json_encode(['size' => $size] + $results[$size]), PHP_EOL;

    foreach (glob(substr($shp, 0, -4) . '.*') ?: [] as $file) {
        unlink($file);
    }
    if ($records !== $size) {
        fwrite(STDERR, "Expected {$size} records, read {$records}\n");
        exit(1);
    }
}
@rmdir($dir);

$peaks = array_column($results, 'read_peak_memory_bytes');
printf("PHP %s, %s: peak memory while iterating %s bytes (max/min ratio %.2F)\n", PHP_VERSION, PHP_OS_FAMILY, implode(' / ', $peaks), max($peaks) / max(1, min($peaks)));
