<?php

declare(strict_types=1);

use Shapefile\Geometry\Geometry;
use Shapefile\Shapefile;
use Shapefile\ShapefileReader;
use Shapefile\Tests\Support\Csv;
use Shapefile\Tests\Support\Geom;

/*
 * GDAL -> PHP: layers written by GDAL 3.13.3 (tests/Fixtures/gdal, see manifest.json) read by
 * the library, compared with the independent hand-written sources (tests/Fixtures/sources)
 * and expectations (tests/Fixtures/expected.php).
 */

/** @return array<string, array<string, mixed>> */
function expectedLayers(): array
{
    return require __DIR__ . '/../Fixtures/expected.php';
}

/**
 * Reads every record of a layer, record by record.
 *
 * @return list<array{geometry: Geometry, data: array<string, mixed>, deleted: bool}>
 */
function readAllRecords(string $shp, array $options = []): array
{
    $records = [];
    $reader = new ShapefileReader($shp, $options);
    while ($geometry = $reader->fetchRecord()) {
        $records[] = ['geometry' => $geometry, 'data' => $geometry->getDataArray(), 'deleted' => $geometry->isDeleted()];
    }

    return $records;
}

dataset('gdal_layers', array_keys(expectedLayers()));

it('reads the GDAL layer header, sidecars and fields as documented', function (string $layer): void {
    $expected = expectedLayers()[$layer];
    $reader = new ShapefileReader(gdalFixture($layer));

    expect($reader->getShapeType(Shapefile::FORMAT_INT))->toBe($expected['shape_type'])
        ->and($reader->getTotRecords())->toBe(count($expected['rows']))
        ->and($reader->getCharset())->toBe($expected['charset'])
        ->and($reader->getPRJ())->toBe($expected['prj'])
        ->and($reader->getFields())->toBe($expected['fields']);
})->with('gdal_layers');

it('aligns DBF attributes with geometries and matches the source values', function (string $layer): void {
    $expected = expectedLayers()[$layer];
    $records = readAllRecords(gdalFixture($layer));

    expect(array_column($records, 'data'))->toBe($expected['rows'])
        ->and(array_column($records, 'deleted'))->each->toBeFalse();
})->with('gdal_layers');

it('reads geometries equal to the source WKT within the documented tolerance', function (string $layer): void {
    $expected = expectedLayers()[$layer];
    if ($expected['source'] === null) {
        expect(readAllRecords(gdalFixture($layer)))->toBe([]);

        return;
    }
    $source = Csv::read(fixtureSource($expected['source']));
    $hasM = (bool) array_filter($source, fn (array $row): bool => (bool) preg_match('/^\w+\s+Z?M\b/i', $row['WKT']));
    // Z shapes written by GDAL carry no measures: read them as pure Z (see D13 for the default).
    $records = readAllRecords(gdalFixture($layer), $hasM ? [] : [Shapefile::OPTION_SUPPRESS_M => true]);

    expect($records)->toHaveCount(count($source));
    foreach ($source as $i => $row) {
        $actual = Geom::fromLibrary($records[$i]['geometry']);
        $diff = Geom::diff(Geom::fromIsoWkt($row['WKT']), $actual);
        expect($diff)->toBeNull("{$layer} record " . ($i + 1) . ": {$diff}");
        // Record ID alignment: the geometry at position $i carries the attribute row of the source.
        expect($records[$i]['data']['ID'])->toBe($row['id']);
    }
})->with('gdal_layers');

it('outputs dimension-aware WKT and GeoJSON for Z, M and ZM layers', function (): void {
    $z = (new ShapefileReader(gdalFixture('pointz'), [Shapefile::OPTION_SUPPRESS_M => true]))->fetchRecord();
    $m = (new ShapefileReader(gdalFixture('pointm')))->fetchRecord();
    $zm = (new ShapefileReader(gdalFixture('linezm')))->fetchRecord();

    expect($z->getWKT())->toBe('POINTZ(1 2 0)')
        ->and($z->getGeoJSON(false))->toBe('{"type":"Point","coordinates":[1,2,0]}')
        ->and($m->getWKT())->toBe('POINTM(1 2 0)')
        ->and($m->getGeoJSON(false))->toBe('{"type":"PointM","coordinates":[1,2,0]}')
        ->and($zm->getWKT())->toBe('LINESTRINGZM(0 0 0 0, 1 1 10 0.5, 2 0 20 -1)')
        ->and($zm->getGeoJSON(false))->toBe('{"type":"LineStringM","coordinates":[[0,0,0,0],[1,1,10,0.5],[2,0,20,-1]]}');
});

it('reads a polygon with a hole and a disjoint shell as one MultiPolygon record', function (): void {
    $records = readAllRecords(gdalFixture('polygons'));

    expect($records[1]['geometry']->isEmpty())->toBeTrue()                     // null shape between two records
        ->and($records[1]['data'])->toBe(['ID' => '2', 'KIND' => 'null'])     // keeps its attributes
        ->and($records[2]['geometry']->getWKT())->toBe('MULTIPOLYGON(((20 0, 30 0, 30 10, 20 10, 20 0), (22 2, 22 4, 24 4, 24 2, 22 2)), ((40 0, 45 0, 45 5, 40 5, 40 0)))')
        ->and($records[0]['geometry']->getWKT())->toBe('POLYGON((0 0, 10 0, 10 10, 0 10, 0 0), (2 2, 2 4, 4 4, 4 2, 2 2))');
});

it('returns a DBF row deleted by GDAL flagged as deleted, keeping record alignment', function (): void {
    $records = readAllRecords(gdalFixture('deleted'));

    expect(array_column($records, 'deleted'))->toBe([false, true, false, false])
        ->and(array_column(array_column($records, 'data'), 'ID'))->toBe(['1', '2', '3', '4'])
        ->and(Geom::diff(Geom::fromLibrary($records[1]['geometry']), Geom::fromIsoWkt('POINT (9.19 45.4642)')))->toBeNull();

    // GDAL hides the deleted row when it reads the same file.
    expect(array_column(\Shapefile\Tests\Support\Gdal::readAsCsv(gdalFixture('deleted')), 'id'))->toBe(['1', '3', '4']);

    // Consumers that want GDAL's view skip flagged rows.
    $live = array_values(array_filter($records, fn (array $r): bool => !$r['deleted']));
    expect(array_column(array_column($live, 'data'), 'ID'))->toBe(['1', '3', '4']);
});

it('reads an empty GDAL layer without records', function (): void {
    $reader = new ShapefileReader(gdalFixture('empty'));

    expect($reader->getTotRecords())->toBe(0)
        ->and($reader->fetchRecord())->toBeFalse()
        ->and(iterator_to_array($reader))->toBe([])
        ->and(filesize(gdalFixture('empty')))->toBe(100)
        ->and($reader->getBoundingBox())->toBeNull(); // all-zero header bbox of an empty layer is reported as null
});
