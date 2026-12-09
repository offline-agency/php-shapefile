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
 * Polygon Geometry.
 *
 *  - Array: [
 *      [numrings]  => int
 *      [rings]     => [
 *          [
 *              [numpoints] => int
 *              [points]    => [
 *                  [
 *                      [x] => float
 *                      [y] => float
 *                      [z] => float
 *                      [m] => float/bool
 *                  ]
 *              ]
 *          ]
 *      ]
 *  ]
 *
 *  - WKT:
 *      POLYGON [Z][M] ((x y z m, x y z m, x y z m, x y z m), (x y z m, x y z m, x y z m))
 *
 *  - GeoJSON:
 *      {
 *          "type": "Polygon" / "PolygonM"
 *          "coordinates": [
 *              [
 *                  [x, y, z] / [x, y, m] / [x, y, z, m]
 *              ]
 *          ]
 *      }
 */
class Polygon extends MultiLinestring
{
    /**
     * WKT and GeoJSON basetypes, collection class type
     */
    public const WKT_BASETYPE      = 'POLYGON';
    public const GEOJSON_BASETYPE  = 'Polygon';
    public const COLLECTION_CLASS  = 'Linestring';


    /**
     * @var int     Action to perform on polygon rings.
     */
    private int $closed_rings;

    /**
     * @var int     Orientation to force for polygon rings.
     */
    private int $force_orientation;



    /////////////////////////////// PUBLIC ///////////////////////////////
    /**
     * Constructor.
     *
     * @param   \Shapefile\Geometry\Linestring[]|null   $linestrings        Optional array of linestrings to initialize the polygon.
     * @param   int                                 $closed_rings       Optional action to perform on polygon rings. Possible values:
     *                                                                      - Shapefile::ACTION_IGNORE
     *                                                                      - Shapefile::ACTION_CHECK
     *                                                                      - Shapefile::ACTION_FORCE
     * @param   int                                 $force_orientation  Optional orientation to force for polygon rings. Possible values:
     *                                                                      - Shapefile::ORIENTATION_CLOCKWISE
     *                                                                      - Shapefile::ORIENTATION_COUNTERCLOCKWISE
     *                                                                      - Shapefile::ORIENTATION_UNCHANGED
     */
    public function __construct(?array $linestrings = null, $closed_rings = Shapefile::ACTION_CHECK, $force_orientation = Shapefile::ORIENTATION_COUNTERCLOCKWISE)
    {
        $this->closed_rings         = (int) $closed_rings;
        $this->force_orientation    = (int) $force_orientation;
        parent::__construct($linestrings);
    }


    /**
     * @param   array<mixed>    $array  Array with a "rings" member.
     *
     * @return  static
     */
    public function initFromArray($array)
    {
        $this->checkInit();
        if (!isset($array['rings']) || !is_array($array['rings'])) {
            throw new ShapefileException(Shapefile::ERR_INPUT_ARRAY_NOT_VALID);
        }
        foreach ($array['rings'] as $part) {
            $this->addRing(self::linestringFromArray($part));
        }
        return $this;
    }


    /**
     * @return  array<string, mixed>
     */
    public function getArray()
    {
        $rings = [];
        foreach ($this->getLinestrings() as $Linestring) {
            $rings[] = $Linestring->getArray();
        }
        return [
            'numrings'  => $this->getNumGeometries(),
            'rings'     => $rings,
        ];
    }


    /**
     * Adds a ring to the collection.
     *
     * @param   \Shapefile\Geometry\Linestring  $Linestring
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function addRing(Linestring $Linestring)
    {
        $this->addGeometry($Linestring);
        return $this;
    }

    /**
     * Gets a ring at specified index from the collection.
     *
     * @param   int     $index      The index of the ring.
     *
     * @return  \Shapefile\Geometry\Linestring
     */
    public function getRing($index)
    {
        return $this->getGeometry($index);
    }

    /**
     * Gets all the rings in the collection.
     *
     * @return  list<\Shapefile\Geometry\Linestring>
     */
    public function getRings()
    {
        return $this->getGeometries();
    }

    /**
     * Gets the number of rings in the collection.
     *
     * @return  int
     */
    public function getNumRings()
    {
        return $this->getNumGeometries();
    }

    /**
     * Gets the polygon outer ring.
     *
     * @return  \Shapefile\Geometry\Linestring|null
     */
    public function getOuterRing()
    {
        return $this->isEmpty() ? null : $this->getRing(0);
    }

    /**
     * Gets polygon inners rings.
     *
     * @return  list<\Shapefile\Geometry\Linestring>
     */
    public function getInnerRings()
    {
        return array_slice($this->getRings(), 1);
    }


    /**
     * Forces polygon rings to be closed.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function forceClosedRings()
    {
        foreach ($this->getRings() as $Linestring) {
            $Linestring->forceClosedRing();
        }
        return $this;
    }


    /**
     * Checks whether polygon outer ring has a clockwise orientation and all the inner rings have a counterclockwise one.
     * Note that a false return value does not guarantee polygon is strictly counterclockwise. Use Polygon::forceCounterClockwise() to enforce that!
     *
     * Returns Shapefile::UNDEFINED if geometry is empty.
     *
     * @return  bool|null
     */
    public function isClockwise()
    {
        return $this->isEmpty() ? Shapefile::UNDEFINED : self::checkOrientation($this, true);
    }

    /**
     * Checks whether polygon outer ring has a counterclockwise orientation and all the inner rings have a clockwise one.
     * Note that a false return value does not guarantee polygon is strictly clockwise. Use Polygon::forceClockwise() to enforce that!
     *
     * Returns Shapefile::UNDEFINED if geometry is empty.
     *
     * @return  bool|null
     */
    public function isCounterClockwise()
    {
        return $this->isEmpty() ? Shapefile::UNDEFINED : self::checkOrientation($this, false);
    }

    /**
     * Forces polygon outer ring to have a clockwise orientation and all the inner rings to have a counterclockwise one.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function forceClockwise()
    {
        self::applyOrientation($this, true);
        return $this;
    }

    /**
     * Forces polygon outer ring to have a counterclockwise orientation and all the inner rings to have a clockwise one.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function forceCounterClockwise()
    {
        self::applyOrientation($this, false);
        return $this;
    }


    /**
     * @return  int
     */
    public function getSHPBasetype()
    {
        return Shapefile::SHAPE_TYPE_POLYGON;
    }



    /////////////////////////////// INTERNAL ///////////////////////////////
    /**
     * Checks whether the outer ring of a polygon has the given orientation and the inner rings the opposite one.
     *
     * @internal
     */
    public static function checkOrientation(Polygon $Polygon, bool $outer_clockwise): bool
    {
        foreach ($Polygon->getRings() as $i => $Linestring) {
            if ($Linestring->isClockwise(true) !== ($i === 0 ? $outer_clockwise : !$outer_clockwise)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Forces the outer ring of a polygon to the given orientation and the inner rings to the opposite one.
     *
     * @internal
     */
    public static function applyOrientation(Polygon $Polygon, bool $outer_clockwise): void
    {
        foreach ($Polygon->getRings() as $i => $Linestring) {
            self::orientRing($Linestring, $i === 0 ? $outer_clockwise : !$outer_clockwise);
        }
    }

    /**
     * Applies closed rings action and orientation to a ring.
     *
     * @internal
     */
    public static function prepareRing(Linestring $Linestring, bool $is_outer, int $closed_rings, int $force_orientation): void
    {
        // Closed rings
        if ($closed_rings == Shapefile::ACTION_FORCE) {
            $Linestring->forceClosedRing();
        } elseif ($closed_rings == Shapefile::ACTION_CHECK && !$Linestring->isClosedRing()) {
            throw new ShapefileException(Shapefile::ERR_GEOM_POLYGON_OPEN_RING);
        }

        // Orientation
        if ($force_orientation == Shapefile::ORIENTATION_CLOCKWISE) {
            self::orientRing($Linestring, $is_outer);
        } elseif ($force_orientation == Shapefile::ORIENTATION_COUNTERCLOCKWISE) {
            self::orientRing($Linestring, !$is_outer);
        }
    }



    /////////////////////////////// PROTECTED ///////////////////////////////
    /**
     * Performs selected action and eventually forces orientation for polygon rings.
     *
     * @param   \Shapefile\Geometry\Linestring  $Linestring
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function addGeometry(Geometry $Linestring)
    {
        parent::addGeometry($Linestring);
        self::prepareRing($Linestring, $this->getNumGeometries() == 1, $this->closed_rings, $this->force_orientation);
        return $this;
    }



    /////////////////////////////// PRIVATE ///////////////////////////////
    /**
     * Forces a ring to be clockwise or counterclockwise.
     */
    private static function orientRing(Linestring $Linestring, bool $clockwise): void
    {
        if ($clockwise) {
            $Linestring->forceClockwise();
        } else {
            $Linestring->forceCounterClockwise();
        }
    }
}
