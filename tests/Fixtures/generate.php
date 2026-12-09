<?php

/**
 * Regenerates the GDAL-written fixtures in tests/Fixtures/gdal from the hand-authored
 * sources in tests/Fixtures/sources.
 *
 *   GDAL_DOCKER_IMAGE=ghcr.io/osgeo/gdal@sha256:... php tests/Fixtures/generate.php
 *
 * The sources are original works of Offline Agency, released under the MIT license of
 * this repository; the generated files are therefore redistributable.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Shapefile\Tests\Support\Gdal;

$root = __DIR__;
$src = "{$root}/sources";
$out = "{$root}/gdal";

$layers = [
    // name => [source, -nlt, extra args]
    'points_utf8' => ['points', 'POINT', ['-lco', 'ENCODING=UTF-8', '-a_srs', 'EPSG:4326']],
    'points_cp1252' => ['points', 'POINT', ['-lco', 'ENCODING=CP1252']],
    'points_latin1' => ['points', 'POINT', []], // driver default: LDID/87, no .cpg
    'lines' => ['lines', 'MULTILINESTRING', ['-a_srs', 'EPSG:4326']],
    'multipoints' => ['multipoints', 'MULTIPOINT', []],
    'polygons' => ['polygons', 'MULTIPOLYGON', ['-a_srs', 'EPSG:4326']],
    'pointz' => ['pointz', 'POINTZ', []],
    'linezm' => ['linezm', 'LINESTRINGZM', []],
    'polygonz' => ['polygonz', 'POLYGONZ', []],
    'pointm' => ['pointm', 'POINTM', ['-dim', 'XYM']],
    'utm' => ['utm', 'POINT', ['-a_srs', 'EPSG:32632']],
    'empty' => ['polygons', 'POLYGON', ['-where', 'id > 100']],
];

if (is_dir($out)) {
    foreach (glob("{$out}/*/*") ?: [] as $file) {
        unlink($file);
    }
}

$manifest = ['gdal' => Gdal::version(), 'image' => Gdal::image(), 'layers' => []];
foreach ($layers as $name => [$source, $nlt, $extra]) {
    $dir = "{$out}/{$name}";
    is_dir($dir) || mkdir($dir, 0777, true);
    $result = Gdal::run('ogr2ogr', [
        '-f', 'ESRI Shapefile', $dir, "{$src}/{$source}.csv",
        '-oo', 'GEOM_POSSIBLE_NAMES=WKT', '-oo', 'KEEP_GEOM_COLUMNS=NO',
        '-nlt', $nlt, '-nln', $name, ...$extra,
    ]);
    if ($result['exit'] !== 0) {
        fwrite(STDERR, $result['stderr']);
        exit(1);
    }
    $manifest['layers'][$name] = ['source' => "sources/{$source}.csv", 'warnings' => trim($result['stderr'])];
}

// Deleted row: copy points_utf8 and let GDAL mark FID 1 (id = 2) as deleted without repacking.
$dir = "{$out}/deleted";
is_dir($dir) || mkdir($dir, 0777, true);
foreach (glob("{$out}/points_utf8/points_utf8.*") ?: [] as $file) {
    copy($file, $dir . '/deleted.' . pathinfo($file, PATHINFO_EXTENSION));
}
Gdal::mustRun('python3', ['-c', implode("\n", [
    'from osgeo import gdal',
    'gdal.UseExceptions()',
    "ds = gdal.OpenEx('{$dir}/deleted.shp', gdal.OF_VECTOR | gdal.OF_UPDATE, open_options=['AUTO_REPACK=NO'])",
    'ds.GetLayer(0).DeleteFeature(1)',
    'ds = None',
])]);
$manifest['layers']['deleted'] = ['source' => 'gdal/points_utf8 with FID 1 deleted (AUTO_REPACK=NO)', 'warnings' => ''];

ksort($manifest['layers']);
file_put_contents("{$out}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
echo "Generated fixtures with {$manifest['gdal']}\n";
