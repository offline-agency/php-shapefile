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
use Shapefile\ShapefileReader;
use Shapefile\ShapefileWriter;

/**
 * Writes the given geometries (null shapes allowed) to a layer with an ID field and returns
 * the geometries read back, record by record.
 *
 * @param  list<Geometry>  $geometries
 * @return list<Geometry>
 */
function roundTrip(string $shp, int $shapeType, array $geometries, array $writerOptions = [], array $readerOptions = []): array
{
    $writer = new ShapefileWriter($shp, $writerOptions);
    $writer->setShapeType($shapeType);
    $writer->addNumericField('ID', 5, 0);
    foreach ($geometries as $i => $geometry) {
        $geometry->setData('ID', $i + 1);
        $writer->writeRecord($geometry);
    }
    $writer = null;

    $read = [];
    foreach (new ShapefileReader($shp, $readerOptions) as $key => $geometry) {
        expect($key)->toBe(count($read) + 1)
            ->and($geometry->getData('ID'))->toBe((string) ($key));
        $read[] = $geometry;
    }

    return $read;
}

describe('geometry round trips', function (): void {
    it('round-trips every shape type with Z and M ordinates, including zeros', function (int $type, array $wkts, array $expected, array $writerOptions = []): void {
        $class = match ($type % 10) {
            Shapefile::SHAPE_TYPE_POINT => Point::class,
            Shapefile::SHAPE_TYPE_MULTIPOINT => MultiPoint::class,
            Shapefile::SHAPE_TYPE_POLYLINE => MultiLinestring::class,
            default => MultiPolygon::class,
        };
        $geometries = array_map(fn (string $wkt): Geometry => (new $class())->initFromWKT($wkt), $wkts);
        $read = roundTrip("{$this->dir}/layer.shp", $type, $geometries, $writerOptions);

        expect(array_map(fn (Geometry $g): string => $g->getWKT(), $read))->toBe($expected);
    })->with([
        'Point' => [Shapefile::SHAPE_TYPE_POINT, ['POINT(1 2)'], ['POINT(1 2)']],
        'PointM' => [Shapefile::SHAPE_TYPE_POINTM, ['POINTM(1 2 0)', 'POINTM(3 4 -3)'], ['POINTM(1 2 0)', 'POINTM(3 4 -3)']],
        'PointZ (ZM)' => [Shapefile::SHAPE_TYPE_POINTZ, ['POINTZM(1 2 0 0)', 'POINTZM(1 2 12.5 7)'], ['POINTZM(1 2 0 0)', 'POINTZM(1 2 12.5 7)']],
        'PointM suppressed' => [Shapefile::SHAPE_TYPE_POINTM, ['POINT(1 2)'], ['POINTM(1 2 0)'], [Shapefile::OPTION_SUPPRESS_M => true]],
        'PointZ with Z suppressed' => [Shapefile::SHAPE_TYPE_POINTZ, ['POINTM(1 2 5)'], ['POINTZM(1 2 0 5)'], [Shapefile::OPTION_SUPPRESS_Z => true]],
        'MultiPoint' => [Shapefile::SHAPE_TYPE_MULTIPOINT, ['MULTIPOINT(1 1, 2 2)'], ['MULTIPOINT(1 1, 2 2)']],
        'MultiPointZ' => [Shapefile::SHAPE_TYPE_MULTIPOINTZ, ['MULTIPOINTZM(1 1 0 0, 2 2 3 4)'], ['MULTIPOINTZM(1 1 0 0, 2 2 3 4)']],
        'MultiPointZ, M suppressed' => [Shapefile::SHAPE_TYPE_MULTIPOINTZ, ['MULTIPOINTZ(1 1 0, 2 2 3)'], ['MULTIPOINTZM(1 1 0 0, 2 2 3 0)'], [Shapefile::OPTION_SUPPRESS_M => true]],
        'MultiPointM' => [Shapefile::SHAPE_TYPE_MULTIPOINTM, ['MULTIPOINTM(1 1 0, 2 2 -1)'], ['MULTIPOINTM(1 1 0, 2 2 -1)']],
        'PolyLine' => [Shapefile::SHAPE_TYPE_POLYLINE, ['MULTILINESTRING((0 0, 1 1), (2 2, 3 3))', 'MULTILINESTRING((5 5, 6 6))'], ['MULTILINESTRING((0 0, 1 1), (2 2, 3 3))', 'LINESTRING(5 5, 6 6)']],
        'PolyLineZ' => [Shapefile::SHAPE_TYPE_POLYLINEZ, ['MULTILINESTRINGZM((0 0 0 0, 1 1 10 0.5))'], ['LINESTRINGZM(0 0 0 0, 1 1 10 0.5)']],
        'PolyLineM' => [Shapefile::SHAPE_TYPE_POLYLINEM, ['MULTILINESTRINGM((0 0 1, 1 1 2))'], ['LINESTRINGM(0 0 1, 1 1 2)']],
        'Polygon (hole + disjoint shell)' => [
            Shapefile::SHAPE_TYPE_POLYGON,
            ['MULTIPOLYGON(((20 0, 30 0, 30 10, 20 10, 20 0), (22 2, 22 4, 24 4, 24 2, 22 2)), ((40 0, 45 0, 45 5, 40 5, 40 0)))', 'MULTIPOLYGON(((0 0, 1 0, 1 1, 0 0)))'],
            ['MULTIPOLYGON(((20 0, 30 0, 30 10, 20 10, 20 0), (22 2, 22 4, 24 4, 24 2, 22 2)), ((40 0, 45 0, 45 5, 40 5, 40 0)))', 'POLYGON((0 0, 1 0, 1 1, 0 0))'],
        ],
        'PolygonZ' => [Shapefile::SHAPE_TYPE_POLYGONZ, ['MULTIPOLYGONZM(((0 0 1 0, 1 0 2 0, 1 1 3 0, 0 0 1 0)))'], ['POLYGONZM((0 0 1 0, 1 0 2 0, 1 1 3 0, 0 0 1 0))']],
        'PolygonM' => [Shapefile::SHAPE_TYPE_POLYGONM, ['MULTIPOLYGONM(((0 0 1, 1 0 2, 1 1 3, 0 0 1)))'], ['POLYGONM((0 0 1, 1 0 2, 1 1 3, 0 0 1))']],
    ]);

    it('writes single-part geometries and null shapes between records', function (int $type, Geometry $geometry, Geometry $empty, string $class, string $multiClass): void {
        $read = roundTrip("{$this->dir}/layer.shp", $type, [$geometry, $empty, clone $geometry]);

        expect($read[0])->toBeInstanceOf($class)
            ->and($read[1]->isEmpty())->toBeTrue()
            ->and($read[1])->toBeInstanceOf($class)
            ->and($read[2]->getWKT())->toBe($read[0]->getWKT());

        $multi = [];
        foreach (new ShapefileReader("{$this->dir}/layer.shp", [Shapefile::OPTION_FORCE_MULTIPART_GEOMETRIES => true]) as $g) {
            $multi[] = $g;
        }
        expect($multi[0])->toBeInstanceOf($multiClass)
            ->and($multi[1])->toBeInstanceOf($multiClass)
            ->and($multi[1]->isEmpty())->toBeTrue();
    })->with([
        'point' => [Shapefile::SHAPE_TYPE_POINT, new Point(1, 2), new Point(), Point::class, Point::class],
        'multipoint' => [Shapefile::SHAPE_TYPE_MULTIPOINT, (new MultiPoint())->initFromWKT('MULTIPOINT(1 2)'), new MultiPoint(), MultiPoint::class, MultiPoint::class],
        'linestring' => [Shapefile::SHAPE_TYPE_POLYLINE, (new Linestring())->initFromWKT('LINESTRING(0 0, 1 1)'), new Linestring(), Linestring::class, MultiLinestring::class],
        'polygon' => [Shapefile::SHAPE_TYPE_POLYGON, (new Polygon())->initFromWKT('POLYGON((0 0, 1 0, 1 1, 0 0))'), new Polygon(), Polygon::class, MultiPolygon::class],
    ]);

    it('keeps record bounding boxes unless told to ignore them', function (): void {
        $line = (new Linestring())->initFromWKT('LINESTRING(0 0, 1 1)');
        $line->setCustomBoundingBox(['xmin' => -5, 'xmax' => 5, 'ymin' => -5, 'ymax' => 5]);
        $points = (new MultiPoint())->initFromWKT('MULTIPOINT(1 1, 2 2)');
        roundTrip("{$this->dir}/l.shp", Shapefile::SHAPE_TYPE_POLYLINE, [$line]);
        roundTrip("{$this->dir}/p.shp", Shapefile::SHAPE_TYPE_MULTIPOINT, [$points]);

        expect((new ShapefileReader("{$this->dir}/l.shp"))->fetchRecord()->getBoundingBox())->toBe(['xmin' => -5.0, 'xmax' => 5.0, 'ymin' => -5.0, 'ymax' => 5.0])
            ->and((new ShapefileReader("{$this->dir}/l.shp", [Shapefile::OPTION_IGNORE_GEOMETRIES_BBOXES => true]))->fetchRecord()->getBoundingBox())->toBe(['xmin' => 0.0, 'xmax' => 1.0, 'ymin' => 0.0, 'ymax' => 1.0])
            ->and((new ShapefileReader("{$this->dir}/l.shp"))->getBoundingBox())->toBe(['xmin' => -5.0, 'xmax' => 5.0, 'ymin' => -5.0, 'ymax' => 5.0])
            ->and((new ShapefileReader("{$this->dir}/l.shp", [Shapefile::OPTION_IGNORE_SHAPEFILE_BBOX => true]))->getBoundingBox())->toBeNull()
            ->and((new ShapefileReader("{$this->dir}/p.shp", [Shapefile::OPTION_IGNORE_GEOMETRIES_BBOXES => true]))->fetchRecord()->getBoundingBox())->toBe(['xmin' => 1.0, 'xmax' => 2.0, 'ymin' => 1.0, 'ymax' => 2.0]);
    });

    it('honours the polygon reading options', function (): void {
        roundTrip("{$this->dir}/p.shp", Shapefile::SHAPE_TYPE_POLYGON, [(new Polygon())->initFromWKT('POLYGON((0 0, 10 0, 10 10, 0 10, 0 0), (2 2, 2 4, 4 4, 4 2, 2 2))')]);

        $cw = (new ShapefileReader("{$this->dir}/p.shp", [Shapefile::OPTION_POLYGON_OUTPUT_ORIENTATION => Shapefile::ORIENTATION_CLOCKWISE]))->fetchRecord();
        $unchanged = (new ShapefileReader("{$this->dir}/p.shp", [Shapefile::OPTION_POLYGON_OUTPUT_ORIENTATION => Shapefile::ORIENTATION_UNCHANGED]))->fetchRecord();
        // Deprecated v2 options are still honoured.
        $deprecatedCw = (new ShapefileReader("{$this->dir}/p.shp", [Shapefile::OPTION_INVERT_POLYGONS_ORIENTATION => false, Shapefile::OPTION_ENFORCE_POLYGON_CLOSED_RINGS => true]))->fetchRecord();
        $deprecatedCcw = (new ShapefileReader("{$this->dir}/p.shp", [Shapefile::OPTION_INVERT_POLYGONS_ORIENTATION => true, Shapefile::OPTION_ENFORCE_POLYGON_CLOSED_RINGS => false]))->fetchRecord();

        expect($cw->isClockwise())->toBeTrue()
            ->and($unchanged->isClockwise())->toBeTrue() // as stored: ESRI outer rings are clockwise
            ->and($deprecatedCw->isClockwise())->toBeTrue()
            ->and($deprecatedCcw->isCounterClockwise())->toBeTrue();
    });
});

describe('DBF values', function (): void {
    it('round-trips every field type, NULLs and boundary widths', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/dbf.shp", [Shapefile::OPTION_DBF_NULLIFY_INVALID_DATES => false]);
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->setCharset('UTF-8');
        $writer->addCharField('TEXT', 254);
        $writer->addCharField('SHORT', 4);
        $writer->addNumericField('INT', 5, 0);
        $writer->addNumericField('DEC', 8, 2);
        $writer->addFloatField('FLT', 10, 3);
        $writer->addDateField('DAY');
        $writer->addLogicalField('FLAG');
        $writer->addMemoField('NOTE');

        expect($writer->getFieldsNames())->toBe(['TEXT', 'SHORT', 'INT', 'DEC', 'FLT', 'DAY', 'FLAG', 'NOTE'])
            ->and($writer->getFieldType('DEC'))->toBe('N')
            ->and($writer->getFieldSize('DEC'))->toBe(8)
            ->and($writer->getFieldDecimals('DEC'))->toBe(2)
            ->and($writer->getField('NOTE'))->toBe(['type' => 'M', 'size' => 10, 'decimals' => 0]);

        $rows = [
            ['TEXT' => str_repeat('é', 127), 'SHORT' => 'abcdef', 'INT' => 99999, 'DEC' => '-1234.567', 'FLT' => 1.5, 'DAY' => '2024-02-29', 'FLAG' => true, 'NOTE' => str_repeat('x', 511)],
            ['TEXT' => null, 'SHORT' => 12, 'INT' => '  -42 ', 'DEC' => 0, 'FLT' => -0.0005, 'DAY' => '20000101', 'FLAG' => 'n', 'NOTE' => ''],
            ['TEXT' => 'Città', 'SHORT' => null, 'INT' => null, 'DEC' => null, 'FLT' => null, 'DAY' => new DateTimeImmutable('1999-12-31'), 'FLAG' => 0, 'NOTE' => null],
            ['TEXT' => 'x', 'SHORT' => 'y', 'INT' => '1.9', 'DEC' => '.5', 'FLT' => 'abc', 'DAY' => 'not a date', 'FLAG' => 'maybe', 'NOTE' => 'a'],
            ['TEXT' => 'x', 'SHORT' => 'y', 'INT' => 1, 'DEC' => 1, 'FLT' => 1, 'DAY' => null, 'FLAG' => null, 'NOTE' => 'b'],
            ['TEXT' => 'x', 'SHORT' => 'y', 'INT' => 1, 'DEC' => 1, 'FLT' => 1, 'DAY' => [], 'FLAG' => [], 'NOTE' => 'c'],
        ];
        foreach ($rows as $row) {
            $writer->writeRecord((new Point(1, 2))->setDataArray($row));
        }
        $writer = null;

        $read = [];
        foreach (new ShapefileReader("{$this->dir}/dbf.shp", [Shapefile::OPTION_DBF_NULLIFY_INVALID_DATES => false]) as $g) {
            $read[] = $g->getDataArray();
        }

        expect($read)->toBe([
            ['TEXT' => str_repeat('é', 127), 'SHORT' => 'abcd', 'INT' => '99999', 'DEC' => '-1234.56', 'FLT' => '1.500', 'DAY' => '2024-02-29', 'FLAG' => true, 'NOTE' => str_repeat('x', 511)],
            ['TEXT' => '', 'SHORT' => '12', 'INT' => '-42', 'DEC' => '0.00', 'FLT' => '-0.001', 'DAY' => '2000-01-01', 'FLAG' => false, 'NOTE' => ''],
            ['TEXT' => 'Città', 'SHORT' => '', 'INT' => '', 'DEC' => '', 'FLT' => '', 'DAY' => '1999-12-31', 'FLAG' => false, 'NOTE' => ''],
            // Numeric strings are truncated, not rounded; non-numeric characters are dropped (upstream behaviour).
            ['TEXT' => 'x', 'SHORT' => 'y', 'INT' => '1', 'DEC' => '.50', 'FLT' => '.000', 'DAY' => '', 'FLAG' => null, 'NOTE' => 'a'],
            // With OPTION_DBF_NULLIFY_INVALID_DATES off a blank date is returned as ''.
            ['TEXT' => 'x', 'SHORT' => 'y', 'INT' => '1', 'DEC' => '1.00', 'FLT' => '1.000', 'DAY' => '', 'FLAG' => null, 'NOTE' => 'b'],
            ['TEXT' => 'x', 'SHORT' => 'y', 'INT' => '1', 'DEC' => '1.00', 'FLT' => '1.000', 'DAY' => '', 'FLAG' => null, 'NOTE' => 'c'],
        ]);
    });

    it('rejects numeric values wider than the field and accepts the exact width', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/w.shp");
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addNumericField('N', 6, 2);
        $writer->writeRecord((new Point(1, 2))->setDataArray(['N' => '-99.99']));

        // (keep no reference to the exception: its trace holds the closure, which holds the writer)
        $details = expectShapefileError(Shapefile::ERR_INPUT_NUMERIC_VALUE_OVERFLOW, fn () => $writer->writeRecord((new Point(1, 2))->setDataArray(['N' => 1000])))->getDetails();
        expect($details)->toBe('value:1000.00 - size:(6.2)')
            ->and($writer->getTotRecords())->toBe(1); // the failed record was not written
        $writer = null;

        expect((new ShapefileReader("{$this->dir}/w.shp"))->fetchRecord()->getData('N'))->toBe('-99.99');
    });

    it('reads dates as objects, keeps invalid dates raw and honours ignored fields, padding and case options', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/o.shp", [Shapefile::OPTION_DBF_NULL_PADDING_CHAR => '*', Shapefile::OPTION_DBF_FORCE_ALL_CAPS => false, Shapefile::OPTION_DBF_NULLIFY_INVALID_DATES => false]);
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addDateField('Day');
        $writer->addCharField('Skip', 3);
        $writer->addCharField('Txt', 3);
        $writer->writeRecord((new Point(1, 2))->setDataArray(['Day' => '2024-01-02', 'Skip' => 'x', 'Txt' => null]));
        $writer->writeRecord((new Point(1, 2))->setDataArray(['Day' => '20241399', 'Skip' => 'x', 'Txt' => 'a']));
        $writer = null;

        $reader = new ShapefileReader("{$this->dir}/o.shp", [
            Shapefile::OPTION_DBF_RETURN_DATES_AS_OBJECTS => true,
            Shapefile::OPTION_DBF_NULLIFY_INVALID_DATES => false,
            Shapefile::OPTION_DBF_IGNORED_FIELDS => ['Skip'],
            Shapefile::OPTION_DBF_NULL_PADDING_CHAR => '*',
            Shapefile::OPTION_DBF_FORCE_ALL_CAPS => false,
        ]);
        $first = $reader->fetchRecord();
        $second = $reader->fetchRecord();

        expect($reader->getFieldsNames())->toBe(['Day', 'Txt'])
            ->and($first->getData('Day'))->toEqual(new DateTime('2024-01-02 00:00:00'))
            ->and($first->getData('Txt'))->toBeNull()
            ->and($second->getData('Day'))->toBe('20241399')
            ->and($reader->fetchRecord())->toBeFalse();

        $raw = new ShapefileReader("{$this->dir}/o.shp", [Shapefile::OPTION_DBF_CONVERT_TO_UTF8 => false]);
        expect($raw->fetchRecord()->getData('TXT'))->toBe('***');
    });

    it('rejects missing data by default and fills it with NULLs when OPTION_ENFORCE_GEOMETRY_DATA_STRUCTURE is off', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/m.shp", [Shapefile::OPTION_ENFORCE_GEOMETRY_DATA_STRUCTURE => false]);
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addCharField('A', 3);
        $writer->writeRecord(new Point(1, 2));
        $writer = null;
        expect((new ShapefileReader("{$this->dir}/m.shp"))->fetchRecord()->getData('A'))->toBe('');

        $strict = new ShapefileWriter("{$this->dir}/s.shp"); // enforced by default
        $strict->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $strict->addCharField('A', 3);
        expect(expectShapefileError(Shapefile::ERR_GEOM_MISSING_FIELD, fn () => $strict->writeRecord(new Point(1, 2)))->getDetails())->toBe('A');
    });

    it('marks deleted records and lets readers skip them', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/d.shp");
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addNumericField('ID', 3, 0);
        foreach ([1, 2, 3] as $id) {
            $writer->writeRecord((new Point($id, $id))->setDataArray(['ID' => $id])->setFlagDeleted($id === 2));
        }
        $writer = null;

        $deleted = [];
        foreach (new ShapefileReader("{$this->dir}/d.shp") as $id => $g) {
            $deleted[$id] = $g->isDeleted();
        }
        expect($deleted)->toBe([1 => false, 2 => true, 3 => false]);
    });
});

describe('reader cursor', function (): void {
    it('supports random access, iteration and fetching', function (): void {
        roundTrip("{$this->dir}/r.shp", Shapefile::SHAPE_TYPE_POINT, [new Point(1, 1), new Point(2, 2), new Point(3, 3)]);
        $reader = new ShapefileReader("{$this->dir}/r.shp");

        expect($reader->getCurrentRecord())->toBe(1)
            ->and($reader->setCurrentRecord(3)->fetchRecord()->getX())->toBe(3.0)
            ->and($reader->getCurrentRecord())->toBe(Shapefile::EOF)
            ->and($reader->fetchRecord())->toBeFalse()
            ->and($reader->current())->toBeFalse()
            ->and($reader->getShapeType(Shapefile::FORMAT_STR))->toBe('Point')
            ->and($reader->isZ())->toBeFalse()
            ->and($reader->isM())->toBeFalse();
        $reader->rewind();
        expect($reader->key())->toBe(1)
            ->and($reader->current()->getX())->toBe(1.0);

        expect(expectShapefileError(Shapefile::ERR_INPUT_RECORD_NOT_FOUND, fn () => $reader->setCurrentRecord(4))->getDetails())->toBe('4');
        expectShapefileError(Shapefile::ERR_INPUT_RECORD_NOT_FOUND, fn () => $reader->setCurrentRecord(0));
    });

    it('reads sequentially without the SHX file', function (): void {
        roundTrip("{$this->dir}/r.shp", Shapefile::SHAPE_TYPE_POINT, [new Point(1, 1), new Point(2, 2)]);
        unlink("{$this->dir}/r.shx");
        $reader = new ShapefileReader("{$this->dir}/r.shp", [Shapefile::OPTION_IGNORE_FILE_SHX => true]);

        expect($reader->getTotRecords())->toBe(Shapefile::UNKNOWN)
            ->and($reader->fetchRecord()->getX())->toBe(1.0)
            ->and($reader->fetchRecord()->getX())->toBe(2.0);
        expectShapefileError(Shapefile::ERR_INPUT_RANDOM_ACCESS_UNAVAILABLE, fn () => $reader->setCurrentRecord(1));
    });

    it('reads geometries only without the DBF file', function (): void {
        roundTrip("{$this->dir}/r.shp", Shapefile::SHAPE_TYPE_POINT, [new Point(1, 1)]);
        unlink("{$this->dir}/r.dbf");
        $geometry = (new ShapefileReader("{$this->dir}/r.shp", [Shapefile::OPTION_IGNORE_FILE_DBF => true]))->fetchRecord();

        expect($geometry->getX())->toBe(1.0)
            ->and($geometry->getDataArray())->toBe([]);
    });
});
