<?php

declare(strict_types=1);

use Shapefile\Geometry\Geometry;
use Shapefile\Geometry\Linestring;
use Shapefile\Geometry\MultiLinestring;
use Shapefile\Geometry\MultiPoint;
use Shapefile\Geometry\MultiPolygon;
use Shapefile\Geometry\Point;
use Shapefile\Geometry\Polygon;
use Shapefile\Shapefile;
use Shapefile\ShapefileWriter;
use Shapefile\Tests\Support\Csv;
use Shapefile\Tests\Support\Gdal;
use Shapefile\Tests\Support\Geom;

/*
 * PHP -> GDAL: layers written by the library, read back by GDAL (ogr2ogr CSV with ISO WKT
 * geometries, ogrinfo -json for layer metadata) and compared with the hand-written sources.
 */

const WGS84_ESRI = 'GEOGCS["GCS_WGS_1984",DATUM["D_WGS_1984",SPHEROID["WGS_1984",6378137.0,298.257223563]],PRIMEM["Greenwich",0.0],UNIT["Degree",0.0174532925199433]]';

/**
 * Writes a layer whose geometries come from the source WKT through the library WKT parser.
 *
 * @param  callable(ShapefileWriter): void  $defineFields
 * @param  callable(array<string, string>): array<string, mixed>  $data
 * @param  list<array<string, string>>  $rows
 */
function writeLayerFromRows(string $shp, int $shapeType, array $rows, callable $defineFields, callable $data, ?string $charset = null, ?string $prj = null, array $options = []): void
{
    $writer = new ShapefileWriter($shp, $options);
    $writer->setShapeType($shapeType);
    if ($charset !== null) {
        $writer->setCharset($charset);
    }
    if ($prj !== null) {
        $writer->setPRJ($prj);
    }
    $defineFields($writer);
    foreach ($rows as $row) {
        $geometry = geometryFromWkt($row['WKT'], $shapeType);
        $geometry->setDataArray($data($row));
        $writer->writeRecord($geometry);
    }
    $writer = null; // closes and finalises the files
}

/** Builds a library geometry from ISO WKT; an empty string gives a null shape of the layer type. */
function geometryFromWkt(string $wkt, int $shapeType): Geometry
{
    if ($wkt === '') {
        return match ($shapeType % 10) {
            Shapefile::SHAPE_TYPE_POLYGON => new Polygon(),
            Shapefile::SHAPE_TYPE_POLYLINE => new Linestring(),
            Shapefile::SHAPE_TYPE_MULTIPOINT => new MultiPoint(),
            default => new Point(),
        };
    }
    $class = match (true) {
        str_starts_with($wkt, 'MULTIPOINT') => MultiPoint::class,
        str_starts_with($wkt, 'MULTILINESTRING') => MultiLinestring::class,
        str_starts_with($wkt, 'MULTIPOLYGON') => MultiPolygon::class,
        str_starts_with($wkt, 'LINESTRING') => Linestring::class,
        str_starts_with($wkt, 'POLYGON') => Polygon::class,
        default => Point::class,
    };

    return (new $class())->initFromWKT($wkt);
}

function assertGdalGeometries(string $shp, array $sourceRows): array
{
    $gdalRows = Gdal::readAsCsv($shp);
    expect($gdalRows)->toHaveCount(count($sourceRows));
    foreach ($sourceRows as $i => $row) {
        $diff = Geom::diff(Geom::fromIsoWkt($row['WKT']), Geom::fromIsoWkt($gdalRows[$i]['WKT']));
        expect($diff)->toBeNull("record " . ($i + 1) . ": {$diff} (GDAL: {$gdalRows[$i]['WKT']})");
    }

    return $gdalRows;
}

it('writes points with UTF-8 text, numbers, dates, logicals and NULLs that GDAL reads back', function (): void {
    $shp = "{$this->dir}/points.shp";
    $rows = Csv::read(fixtureSource('points.csv'));
    writeLayerFromRows(
        $shp,
        Shapefile::SHAPE_TYPE_POINT,
        $rows,
        function (ShapefileWriter $w): void {
            $w->addNumericField('ID', 9, 0);
            $w->addCharField('NAME', 20);
            $w->addNumericField('VALUE', 12, 4);
            $w->addDateField('DAY');
            $w->addLogicalField('FLAG');
        },
        fn (array $r): array => [
            'ID' => (int) $r['id'],
            'NAME' => $r['name'],
            'VALUE' => $r['value'] === '' ? null : $r['value'],
            'DAY' => $r['day'] === '' ? null : str_replace('-', '', $r['day']),
            'FLAG' => $r['flag'] === '' ? null : $r['flag'] === '1',
        ],
        'UTF-8',
        WGS84_ESRI,
    );

    expect(file_get_contents("{$this->dir}/points.cpg"))->toBe('UTF-8')
        ->and(file_get_contents("{$this->dir}/points.prj"))->toBe(WGS84_ESRI);

    $info = Gdal::layerInfo($shp);
    expect($info['featureCount'])->toBe(4)
        ->and($info['geometryFields'][0]['type'])->toBe('Point')
        ->and($info['geometryFields'][0]['coordinateSystem']['projjson']['id'] ?? null)->toBe(['authority' => 'EPSG', 'code' => 4326])
        ->and($info['metadata']['SHAPEFILE']['SOURCE_ENCODING'])->toBe('UTF-8')
        ->and(array_map(fn (array $f): array => [$f['name'], $f['type'], $f['width'], $f['precision'] ?? 0], $info['fields']))->toBe([
            ['ID', 'Integer', 9, 0],
            ['NAME', 'String', 20, 0],
            ['VALUE', 'Real', 12, 4],
            ['DAY', 'Date', 10, 0], // stored as D(8); OGR reports Date fields with width 10
            ['FLAG', 'Integer', 1, 0], // GDAL maps the DBF logical type to Integer(Boolean)
        ])
        ->and($info['fields'][4]['subType'] ?? null)->toBe('Boolean');

    $gdal = assertGdalGeometries($shp, $rows);
    expect(array_map(fn (array $r): array => array_diff_key($r, ['WKT' => 1]), $gdal))->toBe([
        ['ID' => '1', 'NAME' => 'Città', 'VALUE' => '3.2500', 'DAY' => '2024/02/29', 'FLAG' => '1'],
        ['ID' => '2', 'NAME' => '', 'VALUE' => '', 'DAY' => '', 'FLAG' => ''],
        ['ID' => '3', 'NAME' => 'Zürich', 'VALUE' => '-7.5000', 'DAY' => '1999/12/31', 'FLAG' => '0'],
        ['ID' => '4', 'NAME' => 'Señor Ñandú €', 'VALUE' => '1234.5678', 'DAY' => '2000/01/01', 'FLAG' => '1'],
    ]);
});

it('writes text bytes as given (no transcoding) and declares a non-default charset in the .cpg', function (): void {
    // Default charset (ISO-8859-1): no .cpg is written; strings must already be ISO-8859-1.
    $latin1 = "{$this->dir}/latin1.shp";
    $writer = new ShapefileWriter($latin1);
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->addCharField('NAME', 10);
    $point = new Point(1, 2);
    $point->setData('NAME', (string) iconv('UTF-8', 'ISO-8859-1', 'Città'));
    $writer->writeRecord($point);
    $writer = null;

    expect(file_exists("{$this->dir}/latin1.cpg"))->toBeFalse()
        ->and(str_contains((string) file_get_contents("{$this->dir}/latin1.dbf"), "Citt\xE0"))->toBeTrue()
        ->and((new \Shapefile\ShapefileReader($latin1))->fetchRecord()->getData('NAME'))->toBe('Città');

    // CP1252 declared: GDAL honours the .cpg and decodes "€" (0x80), which ISO-8859-1 lacks.
    $cp1252 = "{$this->dir}/cp1252.shp";
    $writer = new ShapefileWriter($cp1252);
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->setCharset('CP1252');
    $writer->addCharField('NAME', 10);
    $point = new Point(1, 2);
    $point->setData('NAME', (string) iconv('UTF-8', 'CP1252', 'Città €'));
    $writer->writeRecord($point);
    $writer = null;

    expect(file_get_contents("{$this->dir}/cp1252.cpg"))->toBe('CP1252')
        ->and(Gdal::readAsCsv($cp1252)[0]['NAME'])->toBe('Città €')
        ->and((new \Shapefile\ShapefileReader($cp1252))->fetchRecord()->getData('NAME'))->toBe('Città €');
});

it('writes lines and multilines GDAL reads back', function (): void {
    $shp = "{$this->dir}/lines.shp";
    $rows = Csv::read(fixtureSource('lines.csv'));
    writeLayerFromRows($shp, Shapefile::SHAPE_TYPE_POLYLINE, $rows, function (ShapefileWriter $w): void {
        $w->addNumericField('ID', 9, 0);
        $w->addCharField('LABEL', 10);
    }, fn (array $r): array => ['ID' => $r['id'], 'LABEL' => $r['label']]);

    expect(Gdal::layerInfo($shp)['geometryFields'][0]['type'])->toBe('LineString');
    $gdal = assertGdalGeometries($shp, $rows);
    expect(array_column($gdal, 'LABEL'))->toBe(['single', 'multi', 'last']);
});

it('writes multipoints GDAL reads back', function (): void {
    $shp = "{$this->dir}/multipoints.shp";
    $rows = Csv::read(fixtureSource('multipoints.csv'));
    writeLayerFromRows($shp, Shapefile::SHAPE_TYPE_MULTIPOINT, $rows, fn (ShapefileWriter $w) => $w->addNumericField('ID', 9, 0), fn (array $r): array => ['ID' => $r['id']]);

    expect(Gdal::layerInfo($shp)['geometryFields'][0]['type'])->toBe('MultiPoint');
    assertGdalGeometries($shp, $rows);
});

it('writes polygons with holes, disjoint shells and a null shape between records', function (): void {
    $shp = "{$this->dir}/polygons.shp";
    $rows = Csv::read(fixtureSource('polygons.csv'));
    writeLayerFromRows($shp, Shapefile::SHAPE_TYPE_POLYGON, $rows, function (ShapefileWriter $w): void {
        $w->addNumericField('ID', 9, 0);
        $w->addCharField('KIND', 10);
    }, fn (array $r): array => ['ID' => $r['id'], 'KIND' => $r['kind']]);

    $gdal = assertGdalGeometries($shp, $rows);
    expect(array_column($gdal, 'KIND'))->toBe(['hole', 'null', 'disjoint', 'square'])
        ->and($gdal[1]['WKT'])->toBe('')
        ->and(Gdal::layerInfo($shp)['featureCount'])->toBe(4);
});

it('writes Z, M and ZM geometries with the dimensions GDAL expects', function (string $source, int $shapeType, string $gdalType, array $options): void {
    $shp = "{$this->dir}/{$source}.shp";
    $rows = Csv::read(fixtureSource("{$source}.csv"));
    writeLayerFromRows($shp, $shapeType, $rows, fn (ShapefileWriter $w) => $w->addNumericField('ID', 9, 0), fn (array $r): array => ['ID' => $r['id']], null, null, $options);

    expect(Gdal::layerInfo($shp)['geometryFields'][0]['type'])->toBe($gdalType);
    assertGdalGeometries($shp, $rows);
})->with([
    // Z shape types carry M too: Z-only geometries need OPTION_SUPPRESS_M (upstream behaviour).
    'PointZ' => ['pointz', Shapefile::SHAPE_TYPE_POINTZ, 'PointZ', [Shapefile::OPTION_SUPPRESS_M => true]],
    'PointM' => ['pointm', Shapefile::SHAPE_TYPE_POINTM, 'PointM', []],
    'PolyLineZM' => ['linezm', Shapefile::SHAPE_TYPE_POLYLINEZ, 'LineStringZM', []],
    'PolygonZ' => ['polygonz', Shapefile::SHAPE_TYPE_POLYGONZ, 'PolygonZ', [Shapefile::OPTION_SUPPRESS_M => true]],
]);

it('writes a projected .prj GDAL recognises', function (): void {
    $shp = "{$this->dir}/utm.shp";
    $rows = Csv::read(fixtureSource('utm.csv'));
    $prj = (string) file_get_contents(dirname(gdalFixture('utm')) . '/utm.prj');
    writeLayerFromRows($shp, Shapefile::SHAPE_TYPE_POINT, $rows, fn (ShapefileWriter $w) => $w->addNumericField('ID', 9, 0), fn (array $r): array => ['ID' => $r['id']], null, $prj);

    expect(Gdal::layerInfo($shp)['geometryFields'][0]['coordinateSystem']['projjson']['id'] ?? null)->toBe(['authority' => 'EPSG', 'code' => 32632]);
    assertGdalGeometries($shp, $rows);
});

it('writes an empty layer GDAL opens with zero features', function (): void {
    $shp = "{$this->dir}/empty.shp";
    $writer = new ShapefileWriter($shp);
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POLYGON);
    $writer->addNumericField('ID', 9, 0);
    $writer = null;

    expect(filesize($shp))->toBe(100)
        ->and(filesize("{$this->dir}/empty.shx"))->toBe(100);
    $info = Gdal::layerInfo($shp);
    expect($info['featureCount'])->toBe(0)
        ->and($info['geometryFields'][0]['type'])->toBe('Polygon')
        ->and(Gdal::readAsCsv($shp))->toBe([]);
});

it('writes a deleted DBF row that GDAL hides', function (): void {
    $shp = "{$this->dir}/deleted.shp";
    $writer = new ShapefileWriter($shp);
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->addNumericField('ID', 9, 0);
    foreach ([1, 2, 3] as $id) {
        $point = new Point($id, $id);
        $point->setData('ID', $id);
        $point->setFlagDeleted($id === 2);
        $writer->writeRecord($point);
    }
    $writer = null;

    expect(array_column(Gdal::readAsCsv($shp), 'ID'))->toBe(['1', '3']);
});
