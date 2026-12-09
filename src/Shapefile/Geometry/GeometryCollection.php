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
 * Abstract base class for all Geometry Collections.
 * It defines some common public methods and some helper protected functions.
 *
 * @template T of Geometry
 */
abstract class GeometryCollection extends Geometry
{
    /**
     * @var list<T>     The actual geometries in the collection.
     *                  They are enforced to be all of the same type by addGeometry() method.
     */
    protected $geometries = [];



    /////////////////////////////// ABSTRACT ///////////////////////////////
    /**
     * Gets the class name of the base geometries in the collection.
     *
     * @return  class-string<T>
     */
    abstract protected function getCollectionClass();



    /////////////////////////////// PUBLIC ///////////////////////////////
    /**
     * Constructor.
     *
     * @param   T[]|null    $geometries     Optional array of geometries to initialize the collection.
     */
    public function __construct(?array $geometries = null)
    {
        if ($geometries !== null) {
            foreach ($geometries as $Geometry) {
                $this->addGeometry($Geometry);
            }
        }
    }


    /**
     * @return  array<string, float|false>|null
     */
    public function getBoundingBox()
    {
        if ($this->isEmpty()) {
            return null;
        }
        $ret = $this->getCustomBoundingBox();
        if (!$ret) {
            foreach ($this->geometries as $Geometry) {
                $bbox = $Geometry->getBoundingBox();
                if ($bbox) {
                    $ret = $ret ? Shapefile::mergeBoundingBoxes($ret, $bbox) : $bbox;
                }
            }
        }
        return $ret ?: null;
    }



    /////////////////////////////// PROTECTED ///////////////////////////////
    /**
     * Adds a Geometry to the collection.
     * It enforces all geometries to be of the same type.
     *
     * @param   T   $Geometry
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function addGeometry(Geometry $Geometry)
    {
        if (!is_a($Geometry, $this->getCollectionClass())) {
            throw new ShapefileException(Shapefile::ERR_INPUT_GEOMETRY_TYPE_NOT_VALID, $this->getCollectionClass());
        }
        if (!$Geometry->isEmpty()) {
            if ($this->isEmpty()) {
                $this->setFlagEmpty(false);
                $this->setFlagZ($Geometry->isZ());
                $this->setFlagM($Geometry->isM());
            } elseif ($this->isZ() !== $Geometry->isZ() || $this->isM() !== $Geometry->isM()) {
                throw new ShapefileException(Shapefile::ERR_GEOM_MISMATCHED_DIMENSIONS);
            }
            $this->geometries[] = $Geometry;
        }
        return $this;
    }

    /**
     * Gets a Geometry at specified index from the collection.
     *
     * @param   int     $index      The index of the Geometry.
     *
     * @return  T
     */
    protected function getGeometry($index)
    {
        if (!isset($this->geometries[$index])) {
            throw new ShapefileException(Shapefile::ERR_INPUT_GEOMETRY_INDEX_NOT_VALID, (string) $index);
        }
        return $this->geometries[$index];
    }

    /**
     * Gets all the geometries in the collection.
     *
     * @return  list<T>
     */
    protected function getGeometries()
    {
        return $this->geometries;
    }

    /**
     * Gets the number of geometries in the collection.
     *
     * @return  int
     */
    protected function getNumGeometries()
    {
        return count($this->geometries);
    }

    /**
     * Reverses the order of geometries in the collection.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function reverseGeometries()
    {
        $this->geometries = array_reverse($this->geometries);
        return $this;
    }


    /**
     * Builds a Linestring from an array with a "points" member.
     *
     * @param   mixed   $part
     */
    protected static function linestringFromArray($part): Linestring
    {
        if (!is_array($part) || !isset($part['points']) || !is_array($part['points'])) {
            throw new ShapefileException(Shapefile::ERR_INPUT_ARRAY_NOT_VALID);
        }
        $Linestring = new Linestring();
        $Linestring->initFromArray($part);
        return $Linestring;
    }

    /**
     * Builds a Linestring from a WKT coordinates list (without parentheses).
     */
    protected function linestringFromWKT(string $wkt_coordinates_list, bool $force_z, bool $force_m): Linestring
    {
        $Linestring = new Linestring();
        foreach (explode(',', $wkt_coordinates_list) as $wkt_coordinates) {
            $coordinates = $this->wktParseCoordinates($wkt_coordinates, $force_z, $force_m);
            $Linestring->addPoint(new Point($coordinates['x'], $coordinates['y'], $coordinates['z'], $coordinates['m']));
        }
        return $Linestring;
    }

    /**
     * Builds a Linestring from a GeoJSON array of positions.
     *
     * @param   mixed   $positions
     */
    protected function linestringFromGeoJSON($positions, bool $force_m): Linestring
    {
        if (!is_array($positions)) {
            throw new ShapefileException(Shapefile::ERR_INPUT_GEOJSON_NOT_VALID, 'Wrong coordinates format');
        }
        $Linestring = new Linestring();
        foreach ($positions as $geojson_coordinates) {
            $coordinates = $this->geojsonParseCoordinates($geojson_coordinates, $force_m);
            $Linestring->addPoint(new Point($coordinates['x'], $coordinates['y'], $coordinates['z'], $coordinates['m']));
        }
        return $Linestring;
    }

    /**
     * Gets the coordinates of a Linestring as WKT (without parentheses) and as GeoJSON positions.
     *
     * @return  array{0: string, 1: list<list<float|int>>}
     */
    protected static function linestringCoordinates(Linestring $Linestring): array
    {
        $wkt        = [];
        $geojson    = [];
        foreach ($Linestring->getPoints() as $Point) {
            $raw        = $Point->getRawArray();
            $wkt[]      = implode(' ', $raw);
            $geojson[]  = $raw;
        }
        return [implode(', ', $wkt), $geojson];
    }
}
