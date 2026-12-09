<?php

declare(strict_types=1);

use Shapefile\Geometry\Point;
use Shapefile\Shapefile;

describe('Point construction and output', function (): void {
    it('builds 2D, Z, M and ZM points with dimension-aware WKT, GeoJSON and arrays', function (
        array $args,
        string $wkt,
        string $geojson,
        array $array,
    ): void {
        $point = new Point(...$args);

        expect($point->getWKT())->toBe($wkt)
            ->and($point->getGeoJSON())->toBe($geojson)
            ->and($point->getArray())->toBe($array)
            ->and($point->isEmpty())->toBeFalse();
    })->with([
        '2D' => [[1, 2], 'POINT(1 2)', '{"type":"Point","coordinates":[1,2]}', ['x' => 1.0, 'y' => 2.0]],
        'Z' => [[1, 2, 3], 'POINTZ(1 2 3)', '{"type":"Point","coordinates":[1,2,3]}', ['x' => 1.0, 'y' => 2.0, 'z' => 3.0]],
        'M' => [[1, 2, null, 4], 'POINTM(1 2 4)', '{"type":"PointM","coordinates":[1,2,4]}', ['x' => 1.0, 'y' => 2.0, 'm' => 4.0]],
        'ZM' => [[1.5, -2.25, 0, 0], 'POINTZM(1.5 -2.25 0 0)', '{"type":"PointM","coordinates":[1.5,-2.25,0,0]}', ['x' => 1.5, 'y' => -2.25, 'z' => 0.0, 'm' => 0.0]],
        'M no-data' => [[1, 2, null, false], 'POINTM(1 2 0)', '{"type":"PointM","coordinates":[1,2,0]}', ['x' => 1.0, 'y' => 2.0, 'm' => false]],
    ]);

    it('exposes coordinates and an empty state', function (): void {
        $point = new Point('1.5', '2', '3', '4');
        expect([$point->getX(), $point->getY(), $point->getZ(), $point->getM()])->toBe([1.5, 2.0, 3.0, 4.0])
            ->and($point->getRawArray())->toBe([1.5, 2.0, 3.0, 4.0]);

        $empty = new Point();
        expect($empty->isEmpty())->toBeTrue()
            ->and($empty->getArray())->toBeNull()
            ->and($empty->getWKT())->toBe('POINT EMPTY')
            ->and($empty->getGeoJSON())->toBe('null')
            ->and($empty->getBoundingBox())->toBeNull()
            ->and($empty->getRawArray())->toBe([]);
    });

    it('outputs bounding boxes and GeoJSON features with data', function (): void {
        $point = new Point(1, 2, 3, 4);
        $point->setDataArray(['NAME' => 'Città', 'N' => 3]);
        $point->setData('X', null);

        expect($point->getBoundingBox())->toBe(['xmin' => 1.0, 'xmax' => 1.0, 'ymin' => 2.0, 'ymax' => 2.0, 'zmin' => 3.0, 'zmax' => 3.0, 'mmin' => 4.0, 'mmax' => 4.0])
            ->and(json_decode($point->getGeoJSON(true, true), true))->toBe([
                'type' => 'Feature',
                'geometry' => ['type' => 'PointM', 'bbox' => [1, 2, 3, 4, 1, 2, 3, 4], 'coordinates' => [1, 2, 3, 4]],
                'properties' => ['NAME' => 'Città', 'N' => 3, 'X' => null],
            ])
            ->and($point->getData('X'))->toBeNull()
            ->and($point->getDataArray())->toBe(['NAME' => 'Città', 'N' => 3, 'X' => null]);
    });

    it('manages custom bounding boxes', function (): void {
        $point = new Point(1, 2, null, false);
        $point->setCustomBoundingBox(['xmin' => 0, 'xmax' => '5', 'ymin' => 0, 'ymax' => 5, 'mmin' => false, 'mmax' => false, 'extra' => 1]);
        expect($point->getBoundingBox())->toBe(['xmin' => 0.0, 'xmax' => 5.0, 'ymin' => 0.0, 'ymax' => 5.0, 'mmin' => false, 'mmax' => false]);

        $point->resetCustomBoundingBox();
        expect($point->getBoundingBox())->toBe(['xmin' => 1.0, 'xmax' => 1.0, 'ymin' => 2.0, 'ymax' => 2.0, 'mmin' => false, 'mmax' => false]);
    });

    it('rejects bounding boxes that do not match its dimensions or are not numeric', function (array $bbox, ?Point $point = null): void {
        expectShapefileError(Shapefile::ERR_GEOM_MISMATCHED_BBOX, fn () => ($point ?? new Point(1, 2))->setCustomBoundingBox($bbox));
    })->with([
        'missing y' => [['xmin' => 0, 'xmax' => 1, 'ymin' => 0]],
        'unexpected z' => [['xmin' => 0, 'xmax' => 1, 'ymin' => 0, 'ymax' => 1, 'zmin' => 0, 'zmax' => 0]],
        'unexpected m' => [['xmin' => 0, 'xmax' => 1, 'ymin' => 0, 'ymax' => 1, 'mmin' => 0, 'mmax' => 0]],
        'missing z' => [['xmin' => 0, 'xmax' => 1, 'ymin' => 0, 'ymax' => 1], new Point(1, 2, 3)],
        'missing m' => [['xmin' => 0, 'xmax' => 1, 'ymin' => 0, 'ymax' => 1], new Point(1, 2, null, 3)],
        'not numeric' => [['xmin' => 'a', 'xmax' => 1, 'ymin' => 0, 'ymax' => 1]],
        'empty geometry' => [['xmin' => 0, 'xmax' => 1, 'ymin' => 0, 'ymax' => 1], new Point()],
    ]);

    it('rejects invalid coordinates and re-initialization', function (): void {
        expectShapefileError(Shapefile::ERR_GEOM_POINT_NOT_VALID, fn () => new Point(1));
        $e = expectShapefileError(Shapefile::ERR_GEOM_COORD_VALUE_NOT_VALID, fn () => new Point('a', 1));
        expect($e->getDetails())->toBe('a');
        expect(expectShapefileError(Shapefile::ERR_GEOM_COORD_VALUE_NOT_VALID, fn () => new Point([], 1))->getDetails())->toBe('array');
        expectShapefileError(Shapefile::ERR_GEOM_NOT_EMPTY, fn () => (new Point(1, 2))->initFromArray(['x' => 1, 'y' => 2]));
        expectShapefileError(Shapefile::ERR_INPUT_FIELD_NOT_FOUND, fn () => (new Point(1, 2))->getData('NOPE'));
    });

    it('tracks the deleted flag', function (): void {
        $point = new Point(1, 2);
        expect($point->isDeleted())->toBeFalse()
            ->and($point->setFlagDeleted(1)->isDeleted())->toBeTrue();
    });
});

describe('Point WKT input (preserved WKT/EWKT-style behaviour)', function (): void {
    it('parses OGC, ISO and EWKT-style dimension markers', function (string $wkt, array $expected): void {
        expect((new Point())->initFromWKT($wkt)->getArray())->toBe($expected);
    })->with([
        'OGC 2D' => ['POINT(1 2)', ['x' => 1.0, 'y' => 2.0]],
        'lowercase, spaces' => ["  point ( 1   2 ) ", ['x' => 1.0, 'y' => 2.0]],
        'ISO Z' => ['POINT Z (1 2 3)', ['x' => 1.0, 'y' => 2.0, 'z' => 3.0]],
        'compact Z' => ['POINTZ(1 2 3)', ['x' => 1.0, 'y' => 2.0, 'z' => 3.0]],
        'ISO M' => ['POINT M (1 2 4)', ['x' => 1.0, 'y' => 2.0, 'm' => 4.0]],
        'EWKT-style M' => ['POINTM(1 2 4)', ['x' => 1.0, 'y' => 2.0, 'm' => 4.0]],
        'ISO ZM' => ['POINT ZM (1 2 3 4)', ['x' => 1.0, 'y' => 2.0, 'z' => 3.0, 'm' => 4.0]],
        '3 values without marker = Z' => ['POINT(1 2 3)', ['x' => 1.0, 'y' => 2.0, 'z' => 3.0]],
        '4 values without marker = ZM' => ['POINT(1 2 3 4)', ['x' => 1.0, 'y' => 2.0, 'z' => 3.0, 'm' => 4.0]],
    ]);

    it('parses EMPTY', function (): void {
        expect((new Point())->initFromWKT('POINT EMPTY')->isEmpty())->toBeTrue();
    });

    it('rejects invalid WKT, including an EWKT SRID prefix (not supported)', function (string $wkt): void {
        expectShapefileError(Shapefile::ERR_INPUT_WKT_NOT_VALID, fn () => (new Point())->initFromWKT($wkt));
    })->with([
        'SRID prefix' => ['SRID=4326;POINT(1 2)'],
        'wrong type' => ['LINESTRING(1 2, 3 4)'],
        'one coordinate' => ['POINT(1)'],
        'five coordinates' => ['POINT(1 2 3 4 5)'],
        'Z marker, 2 values' => ['POINT Z (1 2)'],
        'ZM marker, 3 values' => ['POINT ZM (1 2 3)'],
        'reversed parentheses' => ['POINT )1 2('],
    ]);
});

describe('Point GeoJSON input', function (): void {
    it('parses geometries and features', function (string $json, ?array $expected, array $data = []): void {
        $point = (new Point())->initFromGeoJSON($json);
        expect($point->getArray())->toBe($expected)
            ->and($point->getDataArray())->toBe($data);
    })->with([
        '2D' => ['{"type":"Point","coordinates":[1,2]}', ['x' => 1.0, 'y' => 2.0]],
        'Z' => ['{"type":"Point","coordinates":[1,2,3]}', ['x' => 1.0, 'y' => 2.0, 'z' => 3.0]],
        'M' => ['{"type":"PointM","coordinates":[1,2,3]}', ['x' => 1.0, 'y' => 2.0, 'm' => 3.0]],
        'ZM' => ['{"TYPE":"pointm","COORDINATES":[1,2,3,4]}', ['x' => 1.0, 'y' => 2.0, 'z' => 3.0, 'm' => 4.0]],
        'empty coordinates' => ['{"type":"Point","coordinates":[]}', null],
        'JSON null' => ['null', null],
        'feature' => ['{"type":"Feature","properties":{"a":1},"geometry":{"type":"Point","coordinates":[1,2]}}', ['x' => 1.0, 'y' => 2.0], ['a' => 1]],
        'feature without geometry' => ['{"type":"Feature","properties":{"a":1},"geometry":null}', null, ['a' => 1]],
    ]);

    it('rejects invalid GeoJSON', function (string $json, string $details): void {
        $e = expectShapefileError(Shapefile::ERR_INPUT_GEOJSON_NOT_VALID, fn () => (new Point())->initFromGeoJSON($json));
        expect($e->getDetails())->toBe($details);
    })->with([
        'syntax' => ['{', 'Cannot parse JSON input'],
        'feature without properties' => ['{"type":"Feature","geometry":null}', 'Feature "properties" not defined'],
        'missing coordinates' => ['{"type":"Point"}', 'Geometry "type" or "coordinates" not correctly defined'],
        'wrong type' => ['{"type":"LineString","coordinates":[[1,2],[3,4]]}', 'Wrong Geometry type - LineString'],
        'too many values' => ['{"type":"Point","coordinates":[1,2,3,4,5]}', 'Wrong coordinates format'],
    ]);
});
