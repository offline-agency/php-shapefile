<?php

/**
 * PHP Shapefile - PHP library to read and write ESRI Shapefiles, compatible with WKT and GeoJSON
 *
 * @package Shapefile
 * @author  Gaspare Sganga
 * @author  Offline Agency (fork maintainer)
 * @license MIT
 * @link    https://github.com/offline-agency/php-shapefile
 */

namespace Shapefile\Geometry;

use Shapefile\Shapefile;
use Shapefile\ShapefileException;

/**
 * MultiPolygon Geometry.
 *
 *  - Array: [
 *      [numparts]  => int
 *      [parts]     => [
 *          [
 *              [numrings]  => int
 *              [rings]     => [
 *                  [
 *                      [numpoints] => int
 *                      [points]    => [
 *                          [
 *                              [x] => float
 *                              [y] => float
 *                              [z] => float
 *                              [m] => float/bool
 *                          ]
 *                      ]
 *                  ]
 *              ]
 *          ]
 *      ]
 *  ]
 *
 *  - WKT:
 *      MULTIPOLYGON [Z][M] (((x y z m, x y z m, x y z m, x y z m), (x y z m, x y z m, x y z m)), ((x y z m, x y z m, x y z m, x y z m), (x y z m, x y z m, x y z m)))
 *
 *  - GeoJSON:
 *      {
 *          "type": "MultiPolygon" / "MultiPolygonM"
 *          "coordinates": [
 *              [
 *                  [
 *                      [x, y, z] / [x, y, m] / [x, y, z, m]
 *                  ]
 *              ]
 *          ]
 *      }
 */
/**
 * @extends GeometryCollection<Polygon>
 */
class MultiPolygon extends GeometryCollection
{
    /**
     * WKT and GeoJSON basetypes, collection class type
     */
    public const WKT_BASETYPE      = 'MULTIPOLYGON';
    public const GEOJSON_BASETYPE  = 'MultiPolygon';
    public const COLLECTION_CLASS  = 'Polygon';


    /**
     * @var int     Action to perform on polygons rings.
     */
    private int $closed_rings;

    /**
     * @var int     Orientation to force for polygons rings.
     */
    private int $force_orientation;



    /////////////////////////////// PUBLIC ///////////////////////////////
    /**
     * Constructor.
     *
     * @param   \Shapefile\Geometry\Polygon[]|null  $polygons           Optional array of polygons to initialize the multipolygon.
     * @param   int                             $closed_rings       Optional action to perform on polygons rings. Possible values:
     *                                                                  - Shapefile::ACTION_IGNORE
     *                                                                  - Shapefile::ACTION_CHECK
     *                                                                  - Shapefile::ACTION_FORCE
     * @param   int                             $force_orientation  Optional orientation to force for polygons rings. Possible values:
     *                                                                  - Shapefile::ORIENTATION_CLOCKWISE
     *                                                                  - Shapefile::ORIENTATION_COUNTERCLOCKWISE
     *                                                                  - Shapefile::ORIENTATION_UNCHANGED
     */
    public function __construct(?array $polygons = null, $closed_rings = Shapefile::ACTION_CHECK, $force_orientation = Shapefile::ORIENTATION_COUNTERCLOCKWISE)
    {
        $this->closed_rings         = (int) $closed_rings;
        $this->force_orientation    = (int) $force_orientation;
        parent::__construct($polygons);
    }


    /**
     * @param   array<mixed>    $array  Array with a "parts" member.
     *
     * @return  static
     */
    public function initFromArray($array)
    {
        $this->checkInit();
        if (!isset($array['parts']) || !is_array($array['parts'])) {
            throw new ShapefileException(Shapefile::ERR_INPUT_ARRAY_NOT_VALID);
        }
        foreach ($array['parts'] as $part) {
            if (!is_array($part) || !isset($part['rings']) || !is_array($part['rings'])) {
                throw new ShapefileException(Shapefile::ERR_INPUT_ARRAY_NOT_VALID);
            }
            $Polygon = $this->newPolygon();
            foreach ($part['rings'] as $ring) {
                $Polygon->addLinestring(self::linestringFromArray($ring));
            }
            $this->addGeometry($Polygon, false);
        }
        return $this;
    }

    /**
     * @param   string  $wkt
     *
     * @return  static
     */
    public function initFromWKT($wkt)
    {
        $this->checkInit();
        $wkt = $this->wktSanitize($wkt);
        if (!$this->wktIsEmpty($wkt)) {
            $force_z = $this->wktIsZ($wkt);
            $force_m = $this->wktIsM($wkt);
            foreach (explode(')),((', substr((string) $this->wktExtractData($wkt), 2, -2)) as $part) {
                $Polygon = $this->newPolygon();
                foreach (explode('),(', $part) as $ring) {
                    $Polygon->addLinestring($this->linestringFromWKT($ring, $force_z, $force_m));
                }
                $this->addGeometry($Polygon, false);
            }
        }
        return $this;
    }

    /**
     * @param   string  $geojson
     *
     * @return  static
     */
    public function initFromGeoJSON($geojson)
    {
        $this->checkInit();
        $geojson = $this->geojsonSanitize($geojson);
        if ($geojson !== null) {
            foreach ($geojson['coordinates'] as $part) {
                if (!is_array($part)) {
                    throw new ShapefileException(Shapefile::ERR_INPUT_GEOJSON_NOT_VALID, 'Wrong coordinates format');
                }
                $Polygon = $this->newPolygon();
                foreach ($part as $ring) {
                    $Polygon->addLinestring($this->linestringFromGeoJSON($ring, $geojson['flag_m']));
                }
                $this->addGeometry($Polygon, false);
            }
        }
        return $this;
    }


    /**
     * @return  array<string, mixed>
     */
    public function getArray()
    {
        $parts = [];
        foreach ($this->getPolygons() as $Polygon) {
            $parts[] = $Polygon->getArray();
        }
        return [
            'numparts'  => $this->getNumGeometries(),
            'parts'     => $parts,
        ];
    }

    /**
     * @return  string
     */
    public function getWKT()
    {
        $ret = $this->wktInitializeOutput();
        if (!$this->isEmpty()) {
            $parts = [];
            foreach ($this->getPolygons() as $Polygon) {
                $rings = [];
                foreach ($Polygon->getLinestrings() as $Linestring) {
                    $rings[] = '(' . self::linestringCoordinates($Linestring)[0] . ')';
                }
                $parts[] = '(' . implode(', ', $rings) . ')';
            }
            $ret .= '(' . implode(', ', $parts) . ')';
        }
        return $ret;
    }

    /**
     * @param   bool    $flag_bbox
     * @param   bool    $flag_feature
     *
     * @return  string
     */
    public function getGeoJSON($flag_bbox = true, $flag_feature = false)
    {
        if ($this->isEmpty()) {
            return 'null';
        }
        $coordinates = [];
        foreach ($this->getPolygons() as $Polygon) {
            $parts = [];
            foreach ($Polygon->getLinestrings() as $Linestring) {
                $parts[] = self::linestringCoordinates($Linestring)[1];
            }
            $coordinates[] = $parts;
        }
        return $this->geojsonPackOutput($coordinates, $flag_bbox, $flag_feature);
    }


    /**
     * Adds a polygon to the collection.
     *
     * @param   \Shapefile\Geometry\Polygon     $Polygon
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function addPolygon(Polygon $Polygon)
    {
        $this->addGeometry($Polygon, true);
        return $this;
    }

    /**
     * Gets a polygon at specified index from the collection.
     *
     * @param   int     $index      The index of the polygon.
     *
     * @return  \Shapefile\Geometry\Polygon
     */
    public function getPolygon($index)
    {
        return $this->getGeometry($index);
    }

    /**
     * Gets all the polygons in the collection.
     *
     * @return  list<\Shapefile\Geometry\Polygon>
     */
    public function getPolygons()
    {
        return $this->getGeometries();
    }

    /**
     * Gets the number of polygons in the collection.
     *
     * @return  int
     */
    public function getNumPolygons()
    {
        return $this->getNumGeometries();
    }


    /**
     * Forces multipolygon rings to be closed.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function forceClosedRings()
    {
        foreach ($this->getPolygons() as $Polygon) {
            $Polygon->forceClosedRings();
        }
        return $this;
    }


    /**
     * Checks whether all multipolygon outer rings have a clockwise orientation and all the inner rings have a counterclockwise one.
     * Note that a false return value does not guarantee multipolygon is strictly counterclockwise. Use MultiPolygon::forceCounterClockwise() to enforce that!
     *
     * Returns Shapefile::UNDEFINED if geometry is empty.
     *
     * @return  bool|null
     */
    public function isClockwise()
    {
        return $this->checkOrientation(true);
    }

    /**
     * Checks whether all multipolygon outer rings have a counterclockwise orientation and all the inner rings have a clockwise one.
     * Note that a false return value does not guarantee multipolygon is strictly clockwise. Use MultiPolygon::forceClockwise() to enforce that!
     *
     * Returns Shapefile::UNDEFINED if geometry is empty.
     *
     * @return  bool|null
     */
    public function isCounterClockwise()
    {
        return $this->checkOrientation(false);
    }

    /**
     * Forces all multipolygon outer rings to have a clockwise orientation and all the inner rings to have a counterclockwise one.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function forceClockwise()
    {
        foreach ($this->getPolygons() as $Polygon) {
            Polygon::applyOrientation($Polygon, true);
        }
        return $this;
    }

    /**
     * Forces all multipolygon outer rings to have a counterclockwise orientation and all the inner rings to have a clockwise one.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function forceCounterClockwise()
    {
        foreach ($this->getPolygons() as $Polygon) {
            Polygon::applyOrientation($Polygon, false);
        }
        return $this;
    }


    /**
     * @return  int
     */
    public function getSHPBasetype()
    {
        return Shapefile::SHAPE_TYPE_POLYGON;
    }


    /////////////////////////////// PROTECTED ///////////////////////////////
    /**
     * Enforces class-wide action and orientation for polygons rings.
     *
     * @param   \Shapefile\Geometry\Polygon     $Polygon
     * @param   bool                            $flag_rings_and_orientation     Optionally enforce class action and orientation for rings.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function addGeometry(Geometry $Polygon, $flag_rings_and_orientation = true)
    {
        parent::addGeometry($Polygon);

        if ($flag_rings_and_orientation && ($this->closed_rings != Shapefile::ACTION_IGNORE || $this->force_orientation != Shapefile::ORIENTATION_UNCHANGED)) {
            foreach ($Polygon->getRings() as $i => $Linestring) {
                Polygon::prepareRing($Linestring, $i == 0, $this->closed_rings, $this->force_orientation);
            }
        }

        return $this;
    }

    /**
     * @return  string
     */
    protected function getWKTBasetype()
    {
        return is_string(static::WKT_BASETYPE) ? static::WKT_BASETYPE : self::WKT_BASETYPE;
    }

    /**
     * @return  string
     */
    protected function getGeoJSONBasetype()
    {
        return is_string(static::GEOJSON_BASETYPE) ? static::GEOJSON_BASETYPE : self::GEOJSON_BASETYPE;
    }

    /**
     * @return  class-string<Polygon>
     */
    protected function getCollectionClass()
    {
        return Polygon::class;
    }


    /////////////////////////////// PRIVATE ///////////////////////////////
    /**
     * Creates an empty Polygon sharing this multipolygon closed rings action and orientation.
     */
    private function newPolygon(): Polygon
    {
        return new Polygon(null, $this->closed_rings, $this->force_orientation);
    }

    /**
     * Checks the orientation of every polygon.
     */
    private function checkOrientation(bool $outer_clockwise): ?bool
    {
        if ($this->isEmpty()) {
            return Shapefile::UNDEFINED;
        }
        foreach ($this->getPolygons() as $Polygon) {
            if (!Polygon::checkOrientation($Polygon, $outer_clockwise)) {
                return false;
            }
        }
        return true;
    }
}
