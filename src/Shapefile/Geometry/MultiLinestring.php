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
 * MultiLinestring Geometry.
 *
 *  - Array: [
 *      [numparts]  => int
 *      [parts]     => [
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
 *      MULTILINESTRING [Z][M] ((x y z m, x y z m, x y z m), (x y z m, x y z m))
 *
 *  - GeoJSON:
 *      {
 *          "type": "MultiLineString" / "MultiLineStringM"
 *          "coordinates": [
 *              [
 *                  [x, y, z] / [x, y, m] / [x, y, z, m]
 *              ]
 *          ]
 *      }
 */
/**
 * @extends GeometryCollection<Linestring>
 */
class MultiLinestring extends GeometryCollection
{
    /**
     * WKT and GeoJSON basetypes, collection class type
     */
    public const WKT_BASETYPE      = 'MULTILINESTRING';
    public const GEOJSON_BASETYPE  = 'MultiLineString';
    public const COLLECTION_CLASS  = 'Linestring';


    /////////////////////////////// PUBLIC ///////////////////////////////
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
            $this->addLinestring(self::linestringFromArray($part));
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
            foreach (explode('),(', substr((string) $this->wktExtractData($wkt), 1, -1)) as $part) {
                $this->addLinestring($this->linestringFromWKT($part, $force_z, $force_m));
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
                $this->addLinestring($this->linestringFromGeoJSON($part, $geojson['flag_m']));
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
        foreach ($this->getLinestrings() as $Linestring) {
            $parts[] = $Linestring->getArray();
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
            foreach ($this->getLinestrings() as $Linestring) {
                $parts[] = '(' . self::linestringCoordinates($Linestring)[0] . ')';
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
        foreach ($this->getLinestrings() as $Linestring) {
            $coordinates[] = self::linestringCoordinates($Linestring)[1];
        }
        return $this->geojsonPackOutput($coordinates, $flag_bbox, $flag_feature);
    }


    /**
     * Adds a linestring to the collection.
     *
     * @param   \Shapefile\Geometry\Linestring  $Linestring
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function addLinestring(Linestring $Linestring)
    {
        $this->addGeometry($Linestring);
        return $this;
    }

    /**
     * Gets a linestring at specified index from the collection.
     *
     * @param   int     $index  The index of the linestring.
     *
     * @return  \Shapefile\Geometry\Linestring
     */
    public function getLinestring($index)
    {
        return $this->getGeometry($index);
    }

    /**
     * Gets all the linestrings in the collection.
     *
     * @return  list<\Shapefile\Geometry\Linestring>
     */
    public function getLinestrings()
    {
        return $this->getGeometries();
    }

    /**
     * Gets the number of linestrings in the collection.
     *
     * @return  int
     */
    public function getNumLinestrings()
    {
        return $this->getNumGeometries();
    }


    /**
     * @return  int
     */
    public function getSHPBasetype()
    {
        return Shapefile::SHAPE_TYPE_POLYLINE;
    }


    /////////////////////////////// PROTECTED ///////////////////////////////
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
     * @return  class-string<Linestring>
     */
    protected function getCollectionClass()
    {
        return Linestring::class;
    }
}
