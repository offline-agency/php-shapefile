<?php

declare(strict_types=1);

use Shapefile\Geometry\Linestring;
use Shapefile\Geometry\MultiLinestring;
use Shapefile\Geometry\MultiPoint;
use Shapefile\Geometry\MultiPolygon;
use Shapefile\Geometry\Point;
use Shapefile\Geometry\Polygon;
use Shapefile\Shapefile;

const SQUARE_CCW = 'POLYGON((0 0, 10 0, 10 10, 0 10, 0 0), (2 2, 2 4, 4 4, 4 2, 2 2))';

describe('MultiPoint and Linestring', function (): void {
    it('round-trips WKT, GeoJSON and arrays', function (): void {
        $mp = (new MultiPoint())->initFromWKT('MULTIPOINT ((1 2), (3 4))');
        expect($mp->getWKT())->toBe('MULTIPOINT(1 2, 3 4)')
            ->and($mp->getNumPoints())->toBe(2)
            ->and($mp->getPoint(1)->getX())->toBe(3.0)
            ->and($mp->getArray())->toBe(['numpoints' => 2, 'points' => [['x' => 1.0, 'y' => 2.0], ['x' => 3.0, 'y' => 4.0]]])
            ->and($mp->getGeoJSON())->toBe('{"type":"MultiPoint","bbox":[1,2,3,4],"coordinates":[[1,2],[3,4]]}')
            ->and($mp->getSHPBasetype())->toBe(Shapefile::SHAPE_TYPE_MULTIPOINT);

        expect((new MultiPoint())->initFromWKT('MULTIPOINT Z (1 2 3, 4 5 6)')->getWKT())->toBe('MULTIPOINTZ(1 2 3, 4 5 6)')
            ->and((new MultiPoint())->initFromGeoJSON('{"type":"MultiPointM","coordinates":[[1,2,3]]}')->getWKT())->toBe('MULTIPOINTM(1 2 3)')
            ->and((new MultiPoint())->initFromArray(['points' => [['x' => 1, 'y' => 2]]])->getWKT())->toBe('MULTIPOINT(1 2)')
            ->and((new MultiPoint())->initFromWKT('MULTIPOINT EMPTY')->getGeoJSON())->toBe('null')
            ->and((new MultiPoint())->initFromGeoJSON('{"type":"MultiPoint","coordinates":[]}')->isEmpty())->toBeTrue();

        $line = (new Linestring())->initFromWKT('LINESTRING ZM (0 0 1 2, 1 1 3 4)');
        expect($line->getWKT())->toBe('LINESTRINGZM(0 0 1 2, 1 1 3 4)')
            ->and($line->getGeoJSON(false))->toBe('{"type":"LineStringM","coordinates":[[0,0,1,2],[1,1,3,4]]}')
            ->and($line->getBoundingBox())->toBe(['xmin' => 0.0, 'xmax' => 1.0, 'ymin' => 0.0, 'ymax' => 1.0, 'zmin' => 1.0, 'zmax' => 3.0, 'mmin' => 2.0, 'mmax' => 4.0])
            ->and($line->getSHPBasetype())->toBe(Shapefile::SHAPE_TYPE_POLYLINE);
    });

    it('rejects invalid input arrays and points', function (): void {
        expectShapefileError(Shapefile::ERR_INPUT_ARRAY_NOT_VALID, fn () => (new MultiPoint())->initFromArray([]));
        expectShapefileError(Shapefile::ERR_INPUT_ARRAY_NOT_VALID, fn () => (new MultiPoint())->initFromArray(['points' => [1]]));
        expectShapefileError(Shapefile::ERR_INPUT_GEOMETRY_INDEX_NOT_VALID, fn () => (new MultiPoint())->getPoint(0));
        expectShapefileError(Shapefile::ERR_GEOM_MISMATCHED_DIMENSIONS, fn () => new MultiPoint([new Point(1, 2), new Point(1, 2, 3)]));
        expectShapefileError(Shapefile::ERR_INPUT_GEOMETRY_TYPE_NOT_VALID, fn () => new MultiLinestring([new Polygon()]));
    });

    it('ignores empty members', function (): void {
        $mp = new MultiPoint([new Point(), new Point(1, 2)]);
        expect($mp->getNumPoints())->toBe(1);
    });

    it('computes ring orientation and closes rings', function (): void {
        $ring = (new Linestring())->initFromWKT('LINESTRING(0 0, 0 10, 10 10, 10 0)');
        expect($ring->isClockwise())->toBeTrue()
            ->and($ring->isClosedRing())->toBeFalse()
            ->and($ring->forceClosedRing()->isClosedRing())->toBeTrue()
            ->and($ring->forceClosedRing()->getNumPoints())->toBe(5)
            ->and($ring->forceCounterClockwise()->isClockwise())->toBeFalse()
            ->and($ring->forceClockwise()->isClockwise())->toBeTrue();

        // Tiny areas are scaled until the sign is known.
        expect((new Linestring())->initFromWKT('LINESTRING(0 0, 0.0000001 0, 0.0000001 0.0000001, 0 0)')->isClockwise())->toBeFalse();
    });

    it('reports undefined or impossible orientations', function (): void {
        expect((new Linestring())->isClockwise())->toBeNull()
            ->and((new Linestring())->initFromWKT('LINESTRING(0 0, 1 1)')->isClockwise())->toBeNull();
        expectShapefileError(Shapefile::ERR_GEOM_RING_NOT_ENOUGH_VERTICES, fn () => (new Linestring())->initFromWKT('LINESTRING(0 0, 1 1)')->isClockwise(true));
        expectShapefileError(Shapefile::ERR_GEOM_RING_NOT_ENOUGH_VERTICES, fn () => (new Linestring())->initFromWKT('LINESTRING(0 0, 1 1)')->forceClosedRing());
        expectShapefileError(Shapefile::ERR_GEOM_RING_AREA_TOO_SMALL, fn () => (new Linestring())->initFromWKT('LINESTRING(0 0, 1 1, 2 2, 0 0)')->isClockwise());
    });
});

describe('MultiLinestring', function (): void {
    it('round-trips WKT, GeoJSON and arrays', function (): void {
        $wkt = 'MULTILINESTRING((0 0, 1 1), (2 2, 3 3, 4 5))';
        $ml = (new MultiLinestring())->initFromWKT($wkt);
        expect($ml->getWKT())->toBe($wkt)
            ->and($ml->getNumLinestrings())->toBe(2)
            ->and($ml->getLinestring(1)->getNumPoints())->toBe(3)
            ->and($ml->getGeoJSON())->toBe('{"type":"MultiLineString","bbox":[0,0,4,5],"coordinates":[[[0,0],[1,1]],[[2,2],[3,3],[4,5]]]}');

        $copy = (new MultiLinestring())->initFromArray($ml->getArray());
        expect($copy->getWKT())->toBe($wkt)
            ->and((new MultiLinestring())->initFromGeoJSON($ml->getGeoJSON())->getWKT())->toBe($wkt)
            ->and((new MultiLinestring())->initFromWKT('MULTILINESTRING EMPTY')->getWKT())->toBe('MULTILINESTRING EMPTY')
            ->and((new MultiLinestring())->getGeoJSON())->toBe('null')
            ->and((new MultiLinestring())->initFromGeoJSON('null')->isEmpty())->toBeTrue();
    });

    it('rejects invalid input', function (): void {
        expectShapefileError(Shapefile::ERR_INPUT_ARRAY_NOT_VALID, fn () => (new MultiLinestring())->initFromArray(['parts' => 1]));
        expectShapefileError(Shapefile::ERR_INPUT_ARRAY_NOT_VALID, fn () => (new MultiLinestring())->initFromArray(['parts' => [['nopoints' => []]]]));
        expectShapefileError(Shapefile::ERR_INPUT_GEOJSON_NOT_VALID, fn () => (new MultiLinestring())->initFromGeoJSON('{"type":"MultiLineString","coordinates":[1]}'));
    });
});

describe('Polygon', function (): void {
    it('outputs counterclockwise outer rings by default (GeoJSON / OGC convention)', function (): void {
        $polygon = (new Polygon())->initFromWKT('POLYGON((0 0, 0 10, 10 10, 10 0, 0 0), (2 2, 4 2, 4 4, 2 4, 2 2))');
        expect($polygon->getWKT())->toBe(SQUARE_CCW)
            ->and($polygon->isCounterClockwise())->toBeTrue()
            ->and($polygon->isClockwise())->toBeFalse()
            ->and($polygon->getNumRings())->toBe(2)
            ->and($polygon->getOuterRing()?->getNumPoints())->toBe(5)
            ->and($polygon->getInnerRings())->toHaveCount(1)
            ->and($polygon->getRing(1)->isClockwise())->toBeTrue()
            ->and($polygon->getSHPBasetype())->toBe(Shapefile::SHAPE_TYPE_POLYGON)
            ->and($polygon->getArray()['numrings'])->toBe(2);
    });

    it('honours the closed rings action and orientation options', function (): void {
        $open = 'POLYGON((0 0, 10 0, 10 10, 0 10))';
        expectShapefileError(Shapefile::ERR_GEOM_POLYGON_OPEN_RING, fn () => (new Polygon())->initFromWKT($open));
        expect((new Polygon(null, Shapefile::ACTION_FORCE))->initFromWKT($open)->getWKT())->toBe('POLYGON((0 0, 10 0, 10 10, 0 10, 0 0))')
            ->and((new Polygon(null, Shapefile::ACTION_IGNORE))->initFromWKT($open)->getWKT())->toBe('POLYGON((0 0, 10 0, 10 10, 0 10))')
            ->and((new Polygon(null, Shapefile::ACTION_CHECK, Shapefile::ORIENTATION_CLOCKWISE))->initFromWKT(SQUARE_CCW)->isClockwise())->toBeTrue()
            ->and((new Polygon(null, Shapefile::ACTION_CHECK, Shapefile::ORIENTATION_UNCHANGED))->initFromWKT(SQUARE_CCW)->getWKT())->toBe(SQUARE_CCW);

        $polygon = (new Polygon())->initFromWKT(SQUARE_CCW);
        expect($polygon->forceClockwise()->isClockwise())->toBeTrue()
            ->and($polygon->forceCounterClockwise()->isCounterClockwise())->toBeTrue()
            ->and($polygon->forceClosedRings()->getWKT())->toBe(SQUARE_CCW);
    });

    it('builds from arrays and rings and handles the empty state', function (): void {
        $source = (new Polygon())->initFromWKT(SQUARE_CCW);
        expect((new Polygon())->initFromArray($source->getArray())->getWKT())->toBe(SQUARE_CCW)
            ->and((new Polygon($source->getRings()))->getWKT())->toBe(SQUARE_CCW)
            ->and((new Polygon())->initFromGeoJSON($source->getGeoJSON())->getWKT())->toBe(SQUARE_CCW);

        $empty = new Polygon();
        expect($empty->getOuterRing())->toBeNull()
            ->and($empty->getInnerRings())->toBe([])
            ->and($empty->isClockwise())->toBeNull()
            ->and($empty->isCounterClockwise())->toBeNull()
            ->and($empty->forceClockwise()->getWKT())->toBe('POLYGON EMPTY');

        expectShapefileError(Shapefile::ERR_INPUT_ARRAY_NOT_VALID, fn () => (new Polygon())->initFromArray(['parts' => []]));
    });
});

describe('MultiPolygon', function (): void {
    $disjoint = 'MULTIPOLYGON(((20 0, 30 0, 30 10, 20 10, 20 0), (22 2, 22 4, 24 4, 24 2, 22 2)), ((40 0, 45 0, 45 5, 40 5, 40 0)))';

    it('keeps a disjoint shell and a hole in separate parts', function () use ($disjoint): void {
        $mp = (new MultiPolygon())->initFromWKT($disjoint);
        expect($mp->getWKT())->toBe($disjoint)
            ->and($mp->getNumPolygons())->toBe(2)
            ->and($mp->getPolygon(0)->getNumRings())->toBe(2)
            ->and($mp->getPolygons()[1]->getNumRings())->toBe(1)
            ->and($mp->isCounterClockwise())->toBeTrue()
            ->and($mp->isClockwise())->toBeFalse()
            ->and($mp->getBoundingBox())->toBe(['xmin' => 20.0, 'xmax' => 45.0, 'ymin' => 0.0, 'ymax' => 10.0])
            ->and($mp->getSHPBasetype())->toBe(Shapefile::SHAPE_TYPE_POLYGON)
            ->and((new MultiPolygon())->initFromArray($mp->getArray())->getWKT())->toBe($disjoint)
            ->and((new MultiPolygon())->initFromGeoJSON($mp->getGeoJSON())->getWKT())->toBe($disjoint);

        expect($mp->forceClockwise()->isClockwise())->toBeTrue()
            ->and($mp->isCounterClockwise())->toBeFalse()
            ->and($mp->forceCounterClockwise()->getWKT())->toBe($disjoint)
            ->and($mp->forceClosedRings()->getWKT())->toBe($disjoint);
    });

    it('applies closed rings and orientation options to added polygons', function (): void {
        $polygon = (new Polygon(null, Shapefile::ACTION_IGNORE, Shapefile::ORIENTATION_UNCHANGED))->initFromWKT('POLYGON((0 0, 0 1, 1 1, 1 0))');
        expectShapefileError(Shapefile::ERR_GEOM_POLYGON_OPEN_RING, fn () => (new MultiPolygon())->addPolygon($polygon));

        $forced = new MultiPolygon([$polygon], Shapefile::ACTION_FORCE, Shapefile::ORIENTATION_CLOCKWISE);
        expect($forced->getWKT())->toBe('MULTIPOLYGON(((0 0, 0 1, 1 1, 1 0, 0 0)))')
            ->and($forced->isClockwise())->toBeTrue();

        $untouched = new MultiPolygon([(new Polygon(null, Shapefile::ACTION_IGNORE, Shapefile::ORIENTATION_UNCHANGED))->initFromWKT('POLYGON((0 0, 0 1, 1 1, 1 0))')], Shapefile::ACTION_IGNORE, Shapefile::ORIENTATION_UNCHANGED);
        expect($untouched->getWKT())->toBe('MULTIPOLYGON(((0 0, 0 1, 1 1, 1 0)))');

        $ccw = new MultiPolygon([(new Polygon())->initFromWKT(SQUARE_CCW)], Shapefile::ACTION_CHECK, Shapefile::ORIENTATION_COUNTERCLOCKWISE);
        expect($ccw->isCounterClockwise())->toBeTrue();
    });

    it('handles empty input and rejects invalid input', function (): void {
        expect((new MultiPolygon())->initFromWKT('MULTIPOLYGON EMPTY')->getWKT())->toBe('MULTIPOLYGON EMPTY')
            ->and((new MultiPolygon())->getGeoJSON())->toBe('null')
            ->and((new MultiPolygon())->isClockwise())->toBeNull()
            ->and((new MultiPolygon())->initFromGeoJSON('null')->isEmpty())->toBeTrue();

        expectShapefileError(Shapefile::ERR_INPUT_ARRAY_NOT_VALID, fn () => (new MultiPolygon())->initFromArray([]));
        expectShapefileError(Shapefile::ERR_INPUT_ARRAY_NOT_VALID, fn () => (new MultiPolygon())->initFromArray(['parts' => [['norings' => 1]]]));
        expectShapefileError(Shapefile::ERR_INPUT_GEOJSON_NOT_VALID, fn () => (new MultiPolygon())->initFromGeoJSON('{"type":"MultiPolygon","coordinates":[1]}'));
        expectShapefileError(Shapefile::ERR_INPUT_GEOJSON_NOT_VALID, fn () => (new MultiPolygon())->initFromGeoJSON('{"type":"MultiPolygon","coordinates":[[1]]}'));
    });

    it('merges Z and M bounding boxes, ignoring M "no data" values', function (): void {
        $mp = new MultiPoint([new Point(1, 1, 5, false), new Point(3, -1, -2, 7), new Point(0, 0, 0, 2)]);
        expect($mp->getBoundingBox())->toBe(['xmin' => 0.0, 'xmax' => 3.0, 'ymin' => -1.0, 'ymax' => 1.0, 'zmin' => -2.0, 'zmax' => 5.0, 'mmin' => 2.0, 'mmax' => 7.0]);
    });
});
