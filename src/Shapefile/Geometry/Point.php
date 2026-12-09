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
 * Point Geometry.
 *
 *  - Array: [
 *      [x] => float
 *      [y] => float
 *      [z] => float
 *      [m] => float/bool
 *  ]
 *
 *  - WKT:
 *      POINT [Z][M] (x y z m)
 *
 *
 *  - GeoJSON:
 *      {
 *          "type": "Point" / "PointM"
 *          "coordinates": [x, y, z] / [x, y, m] / [x, y, z, m]
 *      }
 */
class Point extends Geometry
{
    /**
     * WKT and GeoJSON basetypes
     */
    public const WKT_BASETYPE      = 'POINT';
    public const GEOJSON_BASETYPE  = 'Point';

    /**
     * @var float|null  X coordinate
     */
    private ?float $x = null;

    /**
     * @var float|null  Y coordinate
     */
    private ?float $y = null;

    /**
     * @var float|null  Z coordinate
     */
    private ?float $z = null;

    /**
     * @var float|false|null    M coordinate (false means "no data")
     */
    private float|false|null $m = null;


    /////////////////////////////// PUBLIC ///////////////////////////////
    /**
     * Constructor.
     *
     * @param   mixed   $x      X coordinate (float or numeric string)
     * @param   mixed   $y      Y coordinate (float or numeric string)
     * @param   mixed   $z      Z coordinate (float or numeric string)
     * @param   mixed   $m      M coordinate (float, numeric string or false for "no data")
     */
    public function __construct($x = null, $y = null, $z = null, $m = null)
    {
        $this->init($x, $y, $z, $m);
    }

    /**
     * @param   array<mixed>    $array  Array with "x", "y" and optional "z" and "m" members.
     *
     * @return  static
     */
    public function initFromArray($array)
    {
        $this->checkInit();
        $this->init($array['x'] ?? null, $array['y'] ?? null, $array['z'] ?? null, $array['m'] ?? null);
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
            $coordinates = $this->wktParseCoordinates(
                (string) $this->wktExtractData($wkt),
                $this->wktIsZ($wkt),
                $this->wktIsM($wkt)
            );
            $this->init($coordinates['x'], $coordinates['y'], $coordinates['z'], $coordinates['m']);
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
            $coordinates = $this->geojsonParseCoordinates($geojson['coordinates'], $geojson['flag_m']);
            $this->init($coordinates['x'], $coordinates['y'], $coordinates['z'], $coordinates['m']);
        }
        return $this;
    }


    /**
     * @return  array{x: float, y: float, z?: float, m?: float|false}|null
     */
    public function getArray()
    {
        if ($this->isEmpty()) {
            return null;
        }

        $ret = [
            'x' => (float) $this->x,
            'y' => (float) $this->y,
        ];
        if ($this->isZ()) {
            $ret['z'] = (float) $this->z;
        }
        if ($this->isM()) {
            $ret['m'] = $this->m ?? false;
        }
        return $ret;
    }

    /**
     * @return  string
     */
    public function getWKT()
    {
        $ret = $this->wktInitializeOutput();
        if (!$this->isEmpty()) {
            $ret .= '(' . implode(' ', $this->getRawArray()) . ')';
        }
        return $ret;
    }

    /**
     * @param   bool    $flag_bbox
     * @param   bool    $flag_feature
     *
     * @return  string
     */
    public function getGeoJSON($flag_bbox = false, $flag_feature = false)
    {
        if ($this->isEmpty()) {
            return 'null';
        }
        return $this->geojsonPackOutput($this->getRawArray(), $flag_bbox, $flag_feature);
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
            $ret = [
                'xmin' => (float) $this->x,
                'xmax' => (float) $this->x,
                'ymin' => (float) $this->y,
                'ymax' => (float) $this->y,
            ];
            if ($this->isZ()) {
                $ret['zmin'] = (float) $this->z;
                $ret['zmax'] = (float) $this->z;
            }
            if ($this->isM()) {
                $ret['mmin'] = $this->m ?? false;
                $ret['mmax'] = $this->m ?? false;
            }
        }
        return $ret;
    }


    /**
     * @return  int
     */
    public function getSHPBasetype()
    {
        return Shapefile::SHAPE_TYPE_POINT;
    }


    /**
     * Gets X coordinate
     *
     * @return  float|null
     */
    public function getX()
    {
        return $this->x;
    }

    /**
     * Gets Y coordinate
     *
     * @return  float|null
     */
    public function getY()
    {
        return $this->y;
    }

    /**
     * Gets Z coordinate
     *
     * @return  float|null
     */
    public function getZ()
    {
        return $this->z;
    }

    /**
     * Gets M coordinate (false means "no data")
     *
     * @return  float|false|null
     */
    public function getM()
    {
        return $this->m;
    }


    /**
     * @internal
     *
     * Gets an indexed array of coordinates.
     * This is not actually for public use, rather it is used by other classes in the library.
     *
     * @return  list<float|int>
     */
    public function getRawArray()
    {
        $ret = [];
        if (!$this->isEmpty()) {
            $ret[] = (float) $this->x;
            $ret[] = (float) $this->y;
            if ($this->isZ()) {
                $ret[] = (float) $this->z;
            }
            if ($this->isM()) {
                $ret[] = $this->m === false || $this->m === null ? 0 : $this->m;
            }
        }
        return $ret;
    }


    /****************************** PROTECTED ******************************/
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


    /****************************** PRIVATE ******************************/
    /**
     * Initializes Geometry with coordinates.
     *
     * @param   mixed   $x      X coordinate
     * @param   mixed   $y      Y coordinate
     * @param   mixed   $z      Z coordinate
     * @param   mixed   $m      M coordinate
     */
    private function init(mixed $x = null, mixed $y = null, mixed $z = null, mixed $m = null): void
    {
        if ($x === null xor $y === null) {
            throw new ShapefileException(Shapefile::ERR_GEOM_POINT_NOT_VALID);
        }
        if ($x !== null && $y !== null) {
            $this->x = $this->validateCoordValue($x);
            $this->y = $this->validateCoordValue($y);
            $this->setFlagEmpty(false);
            if ($z !== null) {
                $this->z = $this->validateCoordValue($z);
                $this->setFlagZ(true);
            }
            if ($m !== null) {
                $this->m = ($m === false) ? $m : $this->validateCoordValue($m);
                $this->setFlagM(true);
            }
        }
    }

    /**
     * Validates a coordinate value.
     *
     * @param   mixed   $value  Coordinate value
     */
    private function validateCoordValue(mixed $value): float
    {
        if (!is_numeric($value)) {
            throw new ShapefileException(Shapefile::ERR_GEOM_COORD_VALUE_NOT_VALID, is_scalar($value) ? (string) $value : get_debug_type($value));
        }
        return floatval($value);
    }
}
