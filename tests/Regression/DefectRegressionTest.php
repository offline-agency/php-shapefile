<?php

declare(strict_types=1);

/*
 * Permanent regression tests for defects reproduced on gasparesganga/php-shapefile v3.4.1
 * (7285fdb3302655f421ff39b690514f884788ebdc). Each test goes through a public entry point.
 * The failing output against v3.4.1 is recorded in docs/DATA-CONTRACT.md ("Reproduced defects").
 */

use Shapefile\Geometry\MultiPoint;
use Shapefile\Geometry\Point;
use Shapefile\Shapefile;
use Shapefile\ShapefileReader;
use Shapefile\ShapefileWriter;
use Shapefile\Tests\Support\Workspace;

it('D1: loads the geometry classes on PHP >= 8.4 without deprecations', function (): void {
    $script = 'require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';'
        . 'new Shapefile\Geometry\Polygon(); new Shapefile\Geometry\MultiPolygon(); new Shapefile\Geometry\MultiLinestring();';
    $output = shell_exec(escapeshellarg(PHP_BINARY) . ' -n -d error_reporting=-1 -d display_errors=1 -r ' . escapeshellarg($script) . ' 2>&1');

    expect($output)->toBeNull();
});

it('D2: returns null from Geometry::getData() for an existing field whose value is null', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/d2.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->addDateField('WHEN');
    $point = new Point(1, 2);
    $point->setData('WHEN', null);
    $writer->writeRecord($point);
    $writer = null;

    $record = (new ShapefileReader("{$this->dir}/d2.shp"))->fetchRecord();

    expect($record->getDataArray())->toBe(['WHEN' => null])
        ->and($record->getData('WHEN'))->toBeNull();
    expectShapefileError(Shapefile::ERR_INPUT_FIELD_NOT_FOUND, fn () => $record->getData('MISSING'));
});

it('D3: rejects WKT without parentheses with ERR_INPUT_WKT_NOT_VALID', function (): void {
    expectShapefileError(Shapefile::ERR_INPUT_WKT_NOT_VALID, fn () => (new Point())->initFromWKT('POINT 1 2'));
    expectShapefileError(Shapefile::ERR_INPUT_WKT_NOT_VALID, fn () => (new Point())->initFromWKT('POINT (1 2'));
});

it('D4: reports a numeric overflow of a non-string value as ShapefileException, not as a PHP warning', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/d4.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->addNumericField('N', 3, 0);
    $point = new Point(1, 2);
    $point->setData('N', 12345);

    $e = withStrictErrors(fn () => expectShapefileError(
        Shapefile::ERR_INPUT_NUMERIC_VALUE_OVERFLOW,
        fn () => $writer->writeRecord($point),
    ));
    expect($e->getDetails())->toBe('value:12345 - size:(3.0)');
});

it('D5: reports a truncated SHP record as ERR_FILE_READING after yielding the intact records', function (): void {
    $shp = Workspace::copyLayer(gdalFixture('points_utf8'), $this->dir);
    truncateFile($shp, 170); // record 3 spans bytes 156..183

    $reader = new ShapefileReader($shp);
    $ids = [];
    $e = expectShapefileError(Shapefile::ERR_FILE_READING, function () use ($reader, &$ids): void {
        foreach ($reader as $geometry) {
            $ids[] = $geometry->getData('ID');
        }
    });
    expect($ids)->toBe(['1', '2'])
        ->and($e->getDetails())->toContain('SHP');
});

it('D6: rejects an SHX whose size is not a whole number of index records', function (): void {
    $shp = Workspace::copyLayer(gdalFixture('points_utf8'), $this->dir);
    truncateFile(substr($shp, 0, -4) . '.shx', 100 + 8 * 2 + 4);

    $e = expectShapefileError(Shapefile::ERR_FILE_READING, fn () => new ShapefileReader($shp, [
        Shapefile::OPTION_IGNORE_FILE_DBF => true,
    ]));
    expect($e->getDetails())->toContain('SHX');
});

it('D7: reports a truncated DBF header as ERR_FILE_READING', function (): void {
    $shp = Workspace::copyLayer(gdalFixture('points_utf8'), $this->dir);
    truncateFile(substr($shp, 0, -4) . '.dbf', 40);

    $e = expectShapefileError(Shapefile::ERR_FILE_READING, fn () => new ShapefileReader($shp));
    expect($e->getDetails())->toContain('DBF');
});

it('D8: decodes the GDAL/shapelib NULL marker of numeric fields (all asterisks) as null', function (): void {
    $reader = new ShapefileReader(gdalFixture('points_utf8'));
    $reader->setCurrentRecord(2);

    expect($reader->fetchRecord()->getDataArray())->toBe([
        'ID' => '2',
        'NAME' => '',
        'VALUE' => null,
        'DAY' => null,
        'FLAG' => null,
    ]);
});

it('D9: truncates UTF-8 text on a character boundary so the value can be read back', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/d9.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->setCharset('UTF-8');
    $writer->addCharField('NAME', 5);
    $point = new Point(1, 2);
    $point->setData('NAME', 'Città'); // 6 bytes: "Citt" + 2-byte "à"
    $writer->writeRecord($point);
    $writer = null;

    $reader = new ShapefileReader("{$this->dir}/d9.shp");

    expect($reader->getCharset())->toBe('UTF-8')
        ->and($reader->fetchRecord()->getData('NAME'))->toBe('Citt');
});

it('D10: rejects malformed GeoJSON coordinates with ERR_INPUT_GEOJSON_NOT_VALID', function (): void {
    expectShapefileError(
        Shapefile::ERR_INPUT_GEOJSON_NOT_VALID,
        fn () => (new MultiPoint())->initFromGeoJSON('{"type":"MultiPoint","coordinates":[1,2]}'),
    );
});

it('D11: reads a UTF-8 memo whose multi-byte character spans two DBT blocks', function (): void {
    $memo = str_repeat('a', 511) . 'è' . str_repeat('b', 100); // "è" occupies bytes 511-512
    $writer = new ShapefileWriter("{$this->dir}/d11.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->setCharset('UTF-8');
    $writer->addMemoField('NOTE');
    $point = new Point(1, 2);
    $point->setData('NOTE', $memo);
    $writer->writeRecord($point);
    $writer = null;

    expect((new ShapefileReader("{$this->dir}/d11.shp"))->fetchRecord()->getData('NOTE'))->toBe($memo);
});

it('D12: reads a memo terminated by a single 0x1A byte without dropping its last character', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/d12.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->addMemoField('NOTE');
    $point = new Point(1, 2);
    $point->setData('NOTE', 'hello');
    $writer->writeRecord($point);
    $writer = null;
    // Some producers write a single field terminator: rewrite block 1 as "hello\x1A" + NUL padding.
    $dbt = file_get_contents("{$this->dir}/d12.dbt");
    file_put_contents("{$this->dir}/d12.dbt", substr($dbt, 0, 512) . str_pad("hello\x1A", 512, "\0"));

    expect((new ShapefileReader("{$this->dir}/d12.shp"))->fetchRecord()->getData('NOTE'))->toBe('hello');
});

it('D13: reads Z records written without the optional M part (GDAL PointZ/PolygonZ) as M "no data"', function (): void {
    $points = [];
    foreach (new ShapefileReader(gdalFixture('pointz')) as $geometry) {
        $points[] = $geometry->getArray();
    }
    expect($points)->toBe([
        ['x' => 1.0, 'y' => 2.0, 'z' => 0.0, 'm' => false],
        ['x' => 3.0, 'y' => 4.0, 'z' => 12.5, 'm' => false],
        ['x' => 5.0, 'y' => 6.0, 'z' => -0.25, 'm' => false],
    ]);

    $polygon = (new ShapefileReader(gdalFixture('polygonz')))->fetchRecord();
    expect($polygon->getBoundingBox())->toHaveKeys(['zmin', 'zmax'])
        ->and($polygon->getBoundingBox()['mmin'])->toBeFalse();
});

it('D14: writes the file length of an empty layer as the 100-byte header (50 words) in SHP and SHX', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/d14.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POLYGON);
    $writer->addNumericField('ID', 9, 0);
    $writer = null;

    foreach (['shp', 'shx'] as $extension) {
        $header = (string) file_get_contents("{$this->dir}/d14.{$extension}");
        expect(strlen($header))->toBe(100)
            ->and(unpack('N', substr($header, 24, 4))[1])->toBe(50, "{$extension} file length (16-bit words)");
    }
    expect((new ShapefileReader("{$this->dir}/d14.shp"))->getTotRecords())->toBe(0);
});

it('D15: omits the optional M part of Z shapes when OPTION_SUPPRESS_M is set, instead of inventing M = 0', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/d15.shp", [Shapefile::OPTION_SUPPRESS_M => true]);
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINTZ);
    $writer->addNumericField('ID', 9, 0);
    $point = new Point(1, 2, 3);
    $point->setData('ID', 1);
    $writer->writeRecord($point);
    $writer = null;

    // M is reported as "no data", not as a measured 0.
    expect((new ShapefileReader("{$this->dir}/d15.shp"))->fetchRecord()->getArray())
        ->toBe(['x' => 1.0, 'y' => 2.0, 'z' => 3.0, 'm' => false]);
});

it('D16: writes an empty string in a logical field as NULL ("?"), not as true', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/d16.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->addLogicalField('FLAG');
    $point = new Point(1, 2);
    $point->setData('FLAG', '');
    $writer->writeRecord($point);
    $writer = null;

    expect((new ShapefileReader("{$this->dir}/d16.shp"))->fetchRecord()->getData('FLAG'))->toBeNull();
});

it('D17: writes an empty memo as a blank pointer, so it does not read back the next record memo', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/d17.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->addMemoField('NOTE');
    foreach (['', 'second', str_repeat('x', 600), 'fourth'] as $note) {
        $point = new Point(1, 2);
        $point->setData('NOTE', $note);
        $writer->writeRecord($point);
    }
    $writer = null;

    $notes = [];
    foreach (new ShapefileReader("{$this->dir}/d17.shp") as $geometry) {
        $notes[] = $geometry->getData('NOTE');
    }
    expect($notes)->toBe(['', 'second', str_repeat('x', 600), 'fourth'])
        ->and(filesize("{$this->dir}/d17.dbt") % 512)->toBe(0); // DBT made of whole blocks only
});

it('D18: reads a blank (uninitialised) logical field as NULL, not as true', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/d18.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->addLogicalField('FLAG');
    $point = new Point(1, 2);
    $point->setData('FLAG', null); // written as "?"
    $writer->writeRecord($point);
    $writer = null;
    // dBase also uses a blank for "not initialised": replace "?" with a space.
    $dbf = (string) file_get_contents("{$this->dir}/d18.dbf");
    expect(substr($dbf, -2))->toBe("?\x1A");
    file_put_contents("{$this->dir}/d18.dbf", substr($dbf, 0, -2) . " \x1A");

    expect((new ShapefileReader("{$this->dir}/d18.shp"))->fetchRecord()->getData('FLAG'))->toBeNull();
});
