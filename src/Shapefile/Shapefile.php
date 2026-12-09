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

namespace Shapefile;

/**
 * Abstract base class for ShapefileReader and ShapefileWriter.
 * It provides some common public methods to both of them and exposes package-wide constants.
 *
 * Since 1.0.0 of the Offline Agency fork the library requires PHP 8.4 or later.
 */
abstract class Shapefile
{
    /////////////////////////////// PUBLIC CONSTANTS ///////////////////////////////
    /** Actions */
    public const ACTION_IGNORE     = 0;
    public const ACTION_CHECK      = 1;
    public const ACTION_FORCE      = 2;

    /** DBF fields types */
    public const DBF_TYPE_CHAR     = 'C';
    public const DBF_TYPE_DATE     = 'D';
    public const DBF_TYPE_LOGICAL  = 'L';
    public const DBF_TYPE_MEMO     = 'M';
    public const DBF_TYPE_NUMERIC  = 'N';
    public const DBF_TYPE_FLOAT    = 'F';

    /** File types */
    public const FILE_SHP  = 'shp';
    public const FILE_SHX  = 'shx';
    public const FILE_DBF  = 'dbf';
    public const FILE_DBT  = 'dbt';
    public const FILE_PRJ  = 'prj';
    public const FILE_CPG  = 'cpg';

    /** Return formats  */
    public const FORMAT_INT = 0;
    public const FORMAT_STR = 1;

    /** File modes */
    public const MODE_PRESERVE     = 0;
    public const MODE_OVERWRITE    = 1;
    public const MODE_APPEND       = 2;

    /** Polygon orientations */
    public const ORIENTATION_CLOCKWISE         = 0;
    public const ORIENTATION_COUNTERCLOCKWISE  = 1;
    public const ORIENTATION_UNCHANGED         = 2;

    /** Shape types */
    public const SHAPE_TYPE_NULL           = 0;
    public const SHAPE_TYPE_POINT          = 1;
    public const SHAPE_TYPE_POLYLINE       = 3;
    public const SHAPE_TYPE_POLYGON        = 5;
    public const SHAPE_TYPE_MULTIPOINT     = 8;
    public const SHAPE_TYPE_POINTZ         = 11;
    public const SHAPE_TYPE_POLYLINEZ      = 13;
    public const SHAPE_TYPE_POLYGONZ       = 15;
    public const SHAPE_TYPE_MULTIPOINTZ    = 18;
    public const SHAPE_TYPE_POINTM         = 21;
    public const SHAPE_TYPE_POLYLINEM      = 23;
    public const SHAPE_TYPE_POLYGONM       = 25;
    public const SHAPE_TYPE_MULTIPOINTM    = 28;

    /** Misc */
    public const EOF       = 0;
    public const UNDEFINED = null;
    public const UNKNOWN   = -1;



    /////////////////////////////// OPTIONS ///////////////////////////////
    /**
     * Number of records to keep into buffer before writing them.
     * Use a value equal or less than 0 to keep all records into buffer and write them at once.
     * ShapefileWriter
     * Value type: int
     */
    public const OPTION_BUFFERED_RECORDS = 'OPTION_BUFFERED_RECORDS';
    public const OPTION_BUFFERED_RECORDS_DEFAULT = 10;

    /**
     * Converts from input charset to UTF-8 all strings read from DBF files.
     * ShapefileWriter
     * Value type: bool
     */
    public const OPTION_CPG_ENABLE_FOR_DEFAULT_CHARSET = 'OPTION_CPG_ENABLE_FOR_DEFAULT_CHARSET';
    public const OPTION_CPG_ENABLE_FOR_DEFAULT_CHARSET_DEFAULT = false;

    /**
     * Allows a maximum field size of 255 bytes instead of 254 bytes in DBF files.
     * ShapefileReader and ShapefileWriter
     * Value type: bool
     */
    public const OPTION_DBF_ALLOW_FIELD_SIZE_255 = 'OPTION_DBF_ALLOW_FIELD_SIZE_255';
    public const OPTION_DBF_ALLOW_FIELD_SIZE_255_DEFAULT = false;

    /**
     * Converts from input charset to UTF-8 all strings read from DBF files.
     * ShapefileReader
     * Value type: bool
     */
    public const OPTION_DBF_CONVERT_TO_UTF8 = 'OPTION_DBF_CONVERT_TO_UTF8';
    public const OPTION_DBF_CONVERT_TO_UTF8_DEFAULT = true;

    /**
     * Forces all capitals field names in DBF files.
     * ShapefileReader and ShapefileWriter
     * Value type: bool
     */
    public const OPTION_DBF_FORCE_ALL_CAPS = 'OPTION_DBF_FORCE_ALL_CAPS';
    public const OPTION_DBF_FORCE_ALL_CAPS_DEFAULT = true;

    /**
     * Ignored fields in DBF file.
     * An array of fields to ignore when reading the DBF file.
     * ShapefileReader
     * Value type: array|null
     */
    public const OPTION_DBF_IGNORED_FIELDS = 'OPTION_DBF_IGNORED_FIELDS';
    public const OPTION_DBF_IGNORED_FIELDS_DEFAULT = null;

    /**
     * Defines a null padding character to represent null values in DBF files.
     * ShapefileReader and ShapefileWriter
     * Value type: string|null
     */
    public const OPTION_DBF_NULL_PADDING_CHAR = 'OPTION_DBF_NULL_PADDING_CHAR';
    public const OPTION_DBF_NULL_PADDING_CHAR_DEFAULT = null;

    /**
     * Returns a null value for invalid dates when reading DBF files and nullify invalid dates when writing them.
     * ShapefileReader and ShapefileWriter
     * Value type: bool
     */
    public const OPTION_DBF_NULLIFY_INVALID_DATES = 'OPTION_DBF_NULLIFY_INVALID_DATES';
    public const OPTION_DBF_NULLIFY_INVALID_DATES_DEFAULT = true;

    /**
     * Returns dates as DateTime objects instead of ISO strings (YYYY-MM-DD).
     * ShapefileReader
     * Value type: bool
     */
    public const OPTION_DBF_RETURN_DATES_AS_OBJECTS = 'OPTION_DBF_RETURN_DATES_AS_OBJECTS';
    public const OPTION_DBF_RETURN_DATES_AS_OBJECTS_DEFAULT = false;

    /**
     * Deletes empty files after closing them (only if they were passed as resource handles).
     * ShapefileWriter
     * Value type: bool
     */
    public const OPTION_DELETE_EMPTY_FILES = 'OPTION_DELETE_EMPTY_FILES';
    public const OPTION_DELETE_EMPTY_FILES_DEFAULT = true;

    /**
     * Enforces Geometries to have all data fields defined in Shapefile.
     * ShapefileWriter
     * Value type: bool
     */
    public const OPTION_ENFORCE_GEOMETRY_DATA_STRUCTURE = 'OPTION_ENFORCE_GEOMETRY_DATA_STRUCTURE';
    public const OPTION_ENFORCE_GEOMETRY_DATA_STRUCTURE_DEFAULT = true;

    /**
     * Defines behaviour with existing files with the same name.
     * Possible values:
     *    MODE_PRESERVE  : Throws Shapefile::ERR_FILE_EXISTS
     *    MODE_OVERWRITE : Overwrites existing files
     *    MODE_APPEND    : Appends new records to existing files
     * ShapefileWriter
     * Value type: int
     */
    public const OPTION_EXISTING_FILES_MODE = 'OPTION_EXISTING_FILES_MODE';
    public const OPTION_EXISTING_FILES_MODE_DEFAULT = self::MODE_PRESERVE;

    /**
     * Reads all Polyline and Polygon Geometries as Multi.
     * ShapefileReader
     * Value type: bool
     */
    public const OPTION_FORCE_MULTIPART_GEOMETRIES = 'OPTION_FORCE_MULTIPART_GEOMETRIES';
    public const OPTION_FORCE_MULTIPART_GEOMETRIES_DEFAULT = false;

    /**
     * Ignores DBF file (useful to recover corrupted Shapefiles).
     * Data will not be available for geometries.
     * ShapefileReader
     * Value type: bool
     */
    public const OPTION_IGNORE_FILE_DBF = 'OPTION_IGNORE_FILE_DBF';
    public const OPTION_IGNORE_FILE_DBF_DEFAULT = false;

    /**
     * Ignores SHX file (useful to recover corrupted Shapefiles).
     * This might not always work as it relies on SHP record headers content lengths
     * and assumes there are no unused bytes between records in SHP file.
     * Random access to specific records will not be possible.
     * ShapefileReader
     * Value type: bool
     */
    public const OPTION_IGNORE_FILE_SHX = 'OPTION_IGNORE_FILE_SHX';
    public const OPTION_IGNORE_FILE_SHX_DEFAULT = false;

    /**
     * Ignores Geometries bounding box found in Shapefile.
     * ShapefileReader
     * Value type: bool
     */
    public const OPTION_IGNORE_GEOMETRIES_BBOXES = 'OPTION_IGNORE_GEOMETRIES_BBOXES';
    public const OPTION_IGNORE_GEOMETRIES_BBOXES_DEFAULT = false;

    /**
     * Ignores bounding box found in Shapefile.
     * ShapefileReader
     * Value type: bool
     */
    public const OPTION_IGNORE_SHAPEFILE_BBOX = 'OPTION_IGNORE_SHAPEFILE_BBOX';
    public const OPTION_IGNORE_SHAPEFILE_BBOX_DEFAULT = false;

    /**
     * Defines action to perform on Polygons rings.
     * They should be closed but some software do not enforce that, creating uncompliant Shapefiles.
     * Possible values:
     *    Shapefile::ACTION_IGNORE : No action taken
     *    Shapefile::ACTION_CHECK  : Checks for open rings and eventually throws Shapefile::ERR_GEOM_POLYGON_OPEN_RING
     *    Shapefile::ACTION_FORCE  : Forces all rings to be closed in Polygons
     * ShapefileReader
     * Value type: int
     */
    public const OPTION_POLYGON_CLOSED_RINGS_ACTION = 'OPTION_POLYGON_CLOSED_RINGS_ACTION';
    public const OPTION_POLYGON_CLOSED_RINGS_ACTION_DEFAULT = self::ACTION_CHECK;

    /**
     * Allows Polygons orientation to be either clockwise or counterclockwise when reading Shapefiles.
     * Set to false to enforce strict ESRI Shapefile specs (clockwise outer rings and counterclockwise inner ones)
     * and raise a Shapefile::ERR_GEOM_POLYGON_WRONG_ORIENTATION error for uncompliant Shapefiles.
     * ShapefileReader
     * Value type: bool
     */
    public const OPTION_POLYGON_ORIENTATION_READING_AUTOSENSE = 'OPTION_POLYGON_ORIENTATION_READING_AUTOSENSE';
    public const OPTION_POLYGON_ORIENTATION_READING_AUTOSENSE_DEFAULT = true;

    /**
     * Forces a specific orientation for Polygons after reading them.
     * ESRI Shapefile specs establish clockwise orientation for outer rings and counterclockwise for inner ones,
     * GeoJSON require the opposite (counterclockwise outer rings and clockwise inner ones)
     * and Simple Features used to be the same as GeoJSON but is currently allowing both.
     * Possible values:
     *    Shapefile::ORIENTATION_CLOCKWISE        : Forces clockwise outer ring and counterclockwise inner rings
     *    Shapefile::ORIENTATION_COUNTERCLOCKWISE : Forces counterclockwise outer ring and clockwise inner rings
     *    Shapefile::ORIENTATION_UNCHANGED        : Preserves original Shapefile orientation depending on file
     * ShapefileReader
     * Value type: int
     */
    public const OPTION_POLYGON_OUTPUT_ORIENTATION = 'OPTION_POLYGON_OUTPUT_ORIENTATION';
    public const OPTION_POLYGON_OUTPUT_ORIENTATION_DEFAULT = self::ORIENTATION_COUNTERCLOCKWISE;

    /**
     * Suppresses M dimension.
     * ShapefileReader and ShapefileWriter
     * Value type: bool
     */
    public const OPTION_SUPPRESS_M = 'OPTION_SUPPRESS_M';
    public const OPTION_SUPPRESS_M_DEFAULT = false;

    /**
     * Suppresses Z dimension.
     * ShapefileReader and ShapefileWriter
     * Value type: bool
     */
    public const OPTION_SUPPRESS_Z = 'OPTION_SUPPRESS_Z';
    public const OPTION_SUPPRESS_Z_DEFAULT = false;



    /////////////////////////////// ERRORS ///////////////////////////////
    public const ERR_UNDEFINED = 'ERR_UNDEFINED';
    public const ERR_UNDEFINED_MESSAGE = "Undefined error.";

    public const ERR_FILE_MISSING = 'ERR_FILE_MISSING';
    public const ERR_FILE_MISSING_MESSAGE = "A required file is missing";

    public const ERR_FILE_EXISTS = 'ERR_FILE_EXISTS';
    public const ERR_FILE_EXISTS_MESSAGE = "Check if the file exists and is readable and/or writable";

    public const ERR_FILE_INVALID_RESOURCE = 'ERR_FILE_INVALID_RESOURCE';
    public const ERR_FILE_INVALID_RESOURCE_MESSAGE = "File pointer resource not valid";

    public const ERR_FILE_OPEN = 'ERR_FILE_OPEN';
    public const ERR_FILE_OPEN_MESSAGE = "Unable to open file";

    public const ERR_FILE_READING = 'ERR_FILE_READING';
    public const ERR_FILE_READING_MESSAGE = "Error during binary file reading";

    public const ERR_FILE_WRITING = 'ERR_FILE_WRITING';
    public const ERR_FILE_WRITING_MESSAGE = "Error during binary file writing";

    public const ERR_SHP_TYPE_NOT_SUPPORTED = 'ERR_SHP_TYPE_NOT_SUPPORTED';
    public const ERR_SHP_TYPE_NOT_SUPPORTED_MESSAGE = "Shape type not supported";

    public const ERR_SHP_TYPE_NOT_SET = 'ERR_SHP_TYPE_NOT_SET';
    public const ERR_SHP_TYPE_NOT_SET_MESSAGE = "Shape type not set";

    public const ERR_SHP_TYPE_ALREADY_SET = 'ERR_SHP_TYPE_ALREADY_SET';
    public const ERR_SHP_TYPE_ALREADY_SET_MESSAGE = "Shape type has already been set";

    public const ERR_SHP_GEOMETRY_TYPE_NOT_COMPATIBLE = 'ERR_SHP_GEOMETRY_TYPE_NOT_COMPATIBLE';
    public const ERR_SHP_GEOMETRY_TYPE_NOT_COMPATIBLE_MESSAGE = "Geometry type must be compatible with Shapefile shape type";

    public const ERR_SHP_MISMATCHED_BBOX = 'ERR_SHP_MISMATCHED_BBOX';
    public const ERR_SHP_MISMATCHED_BBOX_MESSAGE = "Bounding box must have the same dimensions as the Shapefile (2D, 3D or 4D)";

    public const ERR_SHP_FILE_ALREADY_INITIALIZED = 'ERR_SHP_FILE_ALREADY_INITIALIZED';
    public const ERR_SHP_FILE_ALREADY_INITIALIZED_MESSAGE = "Cannot change Shapefile definition after it has been initialized with data";

    public const ERR_SHP_WRONG_RECORD_TYPE = 'ERR_SHP_WRONG_RECORD_TYPE';
    public const ERR_SHP_WRONG_RECORD_TYPE_MESSAGE = "Wrong record shape type";

    public const ERR_DBF_FILE_NOT_VALID = 'ERR_DBF_FILE_NOT_VALID';
    public const ERR_DBF_FILE_NOT_VALID_MESSAGE = "DBF file doesn't seem to be a valid dBase III or dBase IV format";

    public const ERR_DBF_MISMATCHED_FILE = 'ERR_DBF_MISMATCHED_FILE';
    public const ERR_DBF_MISMATCHED_FILE_MESSAGE = "Mismatched DBF file. Number of records not corresponding to the SHP file";

    public const ERR_DBF_EOF_REACHED = 'ERR_DBF_EOF_REACHED';
    public const ERR_DBF_EOF_REACHED_MESSAGE = "End of DBF file reached. Number of records not corresponding to the SHP file";

    public const ERR_DBF_MAX_FIELD_COUNT_REACHED = 'ERR_DBF_MAX_FIELD_COUNT_REACHED';
    public const ERR_DBF_MAX_FIELD_COUNT_REACHED_MESSAGE = "Cannot add other fields, maximum number of fields in a DBF file reached";

    public const ERR_DBF_FIELD_NAME_NOT_VALID = 'ERR_DBF_FIELD_NAME_NOT_VALID';
    public const ERR_DBF_FIELD_NAME_NOT_VALID_MESSAGE = "Too many field names conflicting";

    public const ERR_DBF_FIELD_TYPE_NOT_VALID = 'ERR_DBF_FIELD_TYPE_NOT_VALID';
    public const ERR_DBF_FIELD_TYPE_NOT_VALID_MESSAGE = "Field type must be CHAR, DATE, LOGICAL, MEMO or NUMERIC";

    public const ERR_DBF_FIELD_SIZE_NOT_VALID = 'ERR_DBF_FIELD_SIZE_NOT_VALID';
    public const ERR_DBF_FIELD_SIZE_NOT_VALID_MESSAGE = "Field size incorrect according to its type";

    public const ERR_DBF_FIELD_DECIMALS_NOT_VALID = 'ERR_DBF_FIELD_DECIMALS_NOT_VALID';
    public const ERR_DBF_FIELD_DECIMALS_NOT_VALID_MESSAGE = "Field decimals incorrect according to its type";

    public const ERR_DBF_CHARSET_CONVERSION = 'ERR_DBF_CHARSET_CONVERSION';
    public const ERR_DBF_CHARSET_CONVERSION_MESSAGE = "Error during conversion from provided DBF input charset to UTF-8";

    public const ERR_DBT_EOF_REACHED = 'ERR_DBT_EOF_REACHED';
    public const ERR_DBT_EOF_REACHED_MESSAGE = "End of DBT file reached. File might be corrupted";

    public const ERR_GEOM_NOT_EMPTY = 'ERR_GEOM_NOT_EMPTY';
    public const ERR_GEOM_NOT_EMPTY_MESSAGE = "Cannot reinitialize non-empty Geometry";

    public const ERR_GEOM_COORD_VALUE_NOT_VALID = 'ERR_GEOM_COORD_VALUE_NOT_VALID';
    public const ERR_GEOM_COORD_VALUE_NOT_VALID_MESSAGE = "Invalid coordinate value";

    public const ERR_GEOM_MISMATCHED_DIMENSIONS = 'ERR_GEOM_MISMATCHED_DIMENSIONS';
    public const ERR_GEOM_MISMATCHED_DIMENSIONS_MESSAGE = "All geometries in a collection must have the same dimensions (2D, 3D or 4D)";

    public const ERR_GEOM_MISMATCHED_BBOX = 'ERR_GEOM_MISMATCHED_BBOX';
    public const ERR_GEOM_MISMATCHED_BBOX_MESSAGE = "Bounding box must have the same dimensions as the Geometry (2D, 3D or 4D)";

    public const ERR_GEOM_MISSING_FIELD = 'ERR_GEOM_MISSING_FIELD';
    public const ERR_GEOM_MISSING_FIELD_MESSAGE = "Geometry is missing a field defined in the Shapefile";

    public const ERR_GEOM_POINT_NOT_VALID = 'ERR_GEOM_POINT_NOT_VALID';
    public const ERR_GEOM_POINT_NOT_VALID_MESSAGE = "A Point can be either EMPTY or al least 2D";

    public const ERR_GEOM_POLYGON_OPEN_RING = 'ERR_GEOM_POLYGON_OPEN_RING';
    public const ERR_GEOM_POLYGON_OPEN_RING_MESSAGE = "Polygons cannot contain open rings";

    public const ERR_GEOM_POLYGON_WRONG_ORIENTATION = 'ERR_GEOM_POLYGON_WRONG_ORIENTATION';
    public const ERR_GEOM_POLYGON_WRONG_ORIENTATION_MESSAGE = "Polygon orientation not compliant with Shapefile specifications";

    public const ERR_GEOM_RING_AREA_TOO_SMALL = 'ERR_GEOM_RING_AREA_TOO_SMALL';
    public const ERR_GEOM_RING_AREA_TOO_SMALL_MESSAGE = "Ring area too small. Cannot determine ring orientation";

    public const ERR_GEOM_RING_NOT_ENOUGH_VERTICES = 'ERR_GEOM_RING_NOT_ENOUGH_VERTICES';
    public const ERR_GEOM_RING_NOT_ENOUGH_VERTICES_MESSAGE = "Not enough vertices. Cannot determine ring orientation";

    public const ERR_INPUT_RANDOM_ACCESS_UNAVAILABLE = 'ERR_INPUT_RANDOM_ACCESS_UNAVAILABLE';
    public const ERR_INPUT_RANDOM_ACCESS_UNAVAILABLE_MESSAGE = "Cannot change current record without a valid SHX file";

    public const ERR_INPUT_RECORD_NOT_FOUND = 'ERR_INPUT_RECORD_NOT_FOUND';
    public const ERR_INPUT_RECORD_NOT_FOUND_MESSAGE = "Record index not found (check the total number of records in the SHP file)";

    public const ERR_INPUT_FIELD_NOT_FOUND = 'ERR_INPUT_FIELD_NOT_FOUND';
    public const ERR_INPUT_FIELD_NOT_FOUND_MESSAGE = "Field not found";

    public const ERR_INPUT_GEOMETRY_TYPE_NOT_VALID = 'ERR_INPUT_GEOMETRY_TYPE_NOT_VALID';
    public const ERR_INPUT_GEOMETRY_TYPE_NOT_VALID_MESSAGE = "Geometry type not valid. Must be of specified type";

    public const ERR_INPUT_GEOMETRY_INDEX_NOT_VALID = 'ERR_INPUT_GEOMETRY_INDEX_NOT_VALID';
    public const ERR_INPUT_GEOMETRY_INDEX_NOT_VALID_MESSAGE = "Geometry index not valid (check the total number of geometries in the collection)";

    public const ERR_INPUT_ARRAY_NOT_VALID = 'ERR_INPUT_ARRAY_NOT_VALID';
    public const ERR_INPUT_ARRAY_NOT_VALID_MESSAGE = "Array not valid";

    public const ERR_INPUT_WKT_NOT_VALID = 'ERR_INPUT_WKT_NOT_VALID';
    public const ERR_INPUT_WKT_NOT_VALID_MESSAGE = "WKT not valid";

    public const ERR_INPUT_GEOJSON_NOT_VALID = 'ERR_INPUT_GEOJSON_NOT_VALID';
    public const ERR_INPUT_GEOJSON_NOT_VALID_MESSAGE = "GeoJSON not valid";

    public const ERR_INPUT_NUMERIC_VALUE_OVERFLOW = 'ERR_INPUT_NUMERIC_VALUE_OVERFLOW';
    public const ERR_INPUT_NUMERIC_VALUE_OVERFLOW_MESSAGE = "Integer value overflows field size definition";



    /////////////////////////////// DEPRECATED CONSTANTS ///////////////////////////////
    /**
     * @deprecated  This option was deprecated with v3.3.0 and will disappear in the next releases.
     *              Use OPTION_POLYGON_CLOSED_RINGS_ACTION instead.
     */
    public const OPTION_ENFORCE_POLYGON_CLOSED_RINGS = 'OPTION_ENFORCE_POLYGON_CLOSED_RINGS';

    /**
     * @deprecated  This option was deprecated with v3.3.0 and will disappear in the next releases.
     *              Use OPTION_POLYGON_OUTPUT_ORIENTATION instead.
     */
    public const OPTION_INVERT_POLYGONS_ORIENTATION = 'OPTION_INVERT_POLYGONS_ORIENTATION';

    /**
     * @deprecated  This constant was deprecated with v3.3.0 and will disappear in the next releases.
     *              Use ERR_GEOM_RING_AREA_TOO_SMALL instead.
     */
    public const ERR_GEOM_POLYGON_AREA_TOO_SMALL = 'ERR_GEOM_RING_AREA_TOO_SMALL';

    /**
     * @deprecated  This constant was deprecated with v3.3.0 and will disappear in the next releases.
     *              Use ERR_GEOM_POLYGON_WRONG_ORIENTATION instead.
     */
    public const ERR_GEOM_POLYGON_NOT_VALID = 'ERR_GEOM_POLYGON_WRONG_ORIENTATION';



    /////////////////////////////// INTERNAL CONSTANTS ///////////////////////////////
    /** SHP files constants */
    public const SHP_FILE_CODE         = 9994;
    public const SHP_HEADER_SIZE       = 100;
    public const SHP_NO_DATA_THRESHOLD = -1e38;
    public const SHP_NO_DATA_VALUE     = -1e40;
    public const SHP_REC_HEADER_SIZE   = 8;
    public const SHP_VERSION           = 1000;
    /** SHX files constants */
    public const SHX_HEADER_SIZE       = 100;
    public const SHX_RECORD_SIZE       = 8;
    /** DBF files constants */
    public const DBF_BLANK             = 0x20;
    public const DBF_DEFAULT_CHARSET   = 'ISO-8859-1';
    public const DBF_DELETED_MARKER    = 0x2a;
    public const DBF_EOF_MARKER        = 0x1a;
    public const DBF_FIELD_TERMINATOR  = 0x0d;
    public const DBF_MAX_FIELD_COUNT   = 255;
    public const DBF_VALUE_MASK_FALSE  = 'FfNn0';
    public const DBF_VALUE_MASK_TRUE   = 'TtYy1';
    public const DBF_VALUE_FALSE       = 'F';
    public const DBF_VALUE_NULL        = '?';
    public const DBF_VALUE_TRUE        = 'T';
    public const DBF_VERSION           = 0x03;
    public const DBF_VERSION_WITH_DBT  = 0x83;
    /** DBT files constants */
    public const DBT_BLOCK_SIZE        = 512;
    public const DBT_FIELD_TERMINATOR  = 0x1a;

    /**
     * Shape types text description.
     *
     * @var array<int, string>
     */
    public static $shape_types = [
        self::SHAPE_TYPE_NULL           => 'Null Shape',
        self::SHAPE_TYPE_POINT          => 'Point',
        self::SHAPE_TYPE_POLYLINE       => 'PolyLine',
        self::SHAPE_TYPE_POLYGON        => 'Polygon',
        self::SHAPE_TYPE_MULTIPOINT     => 'MultiPoint',
        self::SHAPE_TYPE_POINTZ         => 'PointZ',
        self::SHAPE_TYPE_POLYLINEZ      => 'PolyLineZ',
        self::SHAPE_TYPE_POLYGONZ       => 'PolygonZ',
        self::SHAPE_TYPE_MULTIPOINTZ    => 'MultiPointZ',
        self::SHAPE_TYPE_POINTM         => 'PointM',
        self::SHAPE_TYPE_POLYLINEM      => 'PolyLineM',
        self::SHAPE_TYPE_POLYGONM       => 'PolygonM',
        self::SHAPE_TYPE_MULTIPOINTM    => 'MultiPointM',
    ];



    /////////////////////////////// PRIVATE VARIABLES ///////////////////////////////
    /**
     * @var int|null    Shapefile type.
     */
    private ?int $shape_type = null;

    /**
     * @var array<string, float|false>|null     Custom bounding box set with setCustomBoundingBox() method.
     */
    private ?array $custom_bounding_box = null;

    /**
     * @var array<string, float|false>|null     Computed bounding box.
     */
    private ?array $computed_bounding_box = null;

    /**
     * @var string|null     PRJ well-known-text.
     */
    private ?string $prj = null;

    /**
     * @var string|null     DBF charset.
     */
    private ?string $charset = null;

    /**
     * @var array<string, array{type: string, size: int, decimals: int}>   Fields definition.
     */
    private array $fields = [];

    /**
     * @var array<string, resource>     Array of file pointer resource handles.
     */
    private array $files = [];

    /**
     * @var array<string, string>   Array of canonicalized absolute pathnames of open files.
     *                              It will be populated only if files are NOT passed as stream resources.
     */
    private array $filenames = [];

    /**
     * @var array<string, mixed>    Options.
     */
    private array $options = [];

    /**
     * @var int     Total number of records.
     */
    private int $tot_records = 0;

    /**
     * @var bool    Flag representing whether the Shapefile has been initialized with any Geometry or not.
     */
    private bool $flag_initialized = false;



    /////////////////////////////// PUBLIC ///////////////////////////////
    /**
     * Checks if Shapefile is of type Z.
     *
     * @return  bool
     */
    public function isZ()
    {
        $shape_type = $this->getShapeTypeInt();
        return $shape_type > 10 && $shape_type < 20;
    }

    /**
     * Checks if Shapefile is of type M.
     *
     * @return  bool
     */
    public function isM()
    {
        return $this->getShapeTypeInt() > 10;
    }


    /**
     * Gets shape type either as integer or string.
     *
     * @param   int     $format     Optional desired output format.
     *                              It can be on of the following:
     *                              - Shapefile::FORMAT_INT [default]
     *                              - Shapefile::FORMAT_STR
     *
     * @return  int|string
     */
    public function getShapeType($format = Shapefile::FORMAT_INT)
    {
        $shape_type = $this->getShapeTypeInt();
        return $format == Shapefile::FORMAT_STR ? self::shapeTypeName($shape_type) : $shape_type;
    }


    /**
     * Gets Shapefile bounding box.
     *
     * @return  array<string, float|false>|null
     */
    public function getBoundingBox()
    {
        return $this->custom_bounding_box ?: $this->computed_bounding_box;
    }


    /**
     * Gets PRJ well-known-text.
     *
     * @return  string|null
     */
    public function getPRJ()
    {
        return $this->prj;
    }


    /**
     * Gets DBF charset.
     *
     * @return  string
     */
    public function getCharset()
    {
        return $this->charset ?: Shapefile::DBF_DEFAULT_CHARSET;
    }

    /**
     * Sets or resets DBF charset.
     *
     * @param   mixed   $charset    Name of the charset.
     *                              Pass a falsy value (eg. false or "") to reset it to default.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function setCharset($charset)
    {
        $this->charset = is_string($charset) && $charset !== '' ? $charset : Shapefile::DBF_DEFAULT_CHARSET;
        return $this;
    }


    /**
     * Gets all fields names.
     *
     * @return  list<string>
     */
    public function getFieldsNames()
    {
        return array_keys($this->fields);
    }

    /**
     * Gets all fields definitions.
     *
     * @return  array<string, array{type: string, size: int, decimals: int}>
     */
    public function getFields()
    {
        return $this->fields;
    }

    /**
     * Gets a field type.
     *
     * @param   string  $name   Name of the field.
     *
     * @return  string
     */
    public function getFieldType($name)
    {
        return $this->getField($name)['type'];
    }

    /**
     * Gets a field size.
     *
     * @param   string  $name   Name of the field.
     *
     * @return  int
     */
    public function getFieldSize($name)
    {
        return $this->getField($name)['size'];
    }

    /**
     * Gets a field decimals.
     *
     * @param   string  $name   Name of the field.
     *
     * @return  int
     */
    public function getFieldDecimals($name)
    {
        return $this->getField($name)['decimals'];
    }

    /**
     * Gets a complete field definition.
     *
     * The returned array contains the following elements:
     *  [
     *      "type"      => string
     *      "size"      => int
     *      "decimals"  => int
     *  ]
     *
     * @param   string  $name   Name of the field.
     *
     * @return  array{type: string, size: int, decimals: int}
     */
    public function getField($name)
    {
        $name = $this->normalizeDBFFieldNameCase($name);
        if (!isset($this->fields[$name])) {
            throw new ShapefileException(Shapefile::ERR_INPUT_FIELD_NOT_FOUND, $name);
        }
        return $this->fields[$name];
    }


    /**
     * Gets total number of records in SHP and DBF files.
     * Returns Shapefile::UNKNOWN when the SHX file is ignored.
     *
     * @return  int
     */
    public function getTotRecords()
    {
        return $this->tot_records;
    }



    /////////////////////////////// PROTECTED ///////////////////////////////
    /**
     * Opens file pointer resource handles to specified files with binary read or write access.
     *
     * (Filenames are mapped here because files are closed in destructors and working directory may be different!)
     *
     * @param   string|array<mixed>     $files          Path to SHP file / Array of paths / Array of resource handles of individual files.
     * @param   bool                    $write_access   Access type: false = read; true = write.
     * @param   array<string, bool>     $ignored_files  Optional map of files to ignore [filetype => bool].
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function openFiles($files, $write_access, $ignored_files = [])
    {
        // Create $files array from single string (SHP filename)
        if (is_string($files)) {
            $basename = (substr($files, -4) == '.' . Shapefile::FILE_SHP) ? substr($files, 0, -4) : $files;
            $files = [
                Shapefile::FILE_SHP => $basename . '.' . Shapefile::FILE_SHP,
                Shapefile::FILE_SHX => $basename . '.' . Shapefile::FILE_SHX,
                Shapefile::FILE_DBF => $basename . '.' . Shapefile::FILE_DBF,
                Shapefile::FILE_DBT => $basename . '.' . Shapefile::FILE_DBT,
                Shapefile::FILE_PRJ => $basename . '.' . Shapefile::FILE_PRJ,
                Shapefile::FILE_CPG => $basename . '.' . Shapefile::FILE_CPG,
            ];
        }

        // Ignored files
        $ignored_files = $ignored_files + [
            Shapefile::FILE_SHX => false,
            Shapefile::FILE_DBF => false,
        ];

        // Make sure required files are specified
        foreach ([Shapefile::FILE_SHP, Shapefile::FILE_SHX, Shapefile::FILE_DBF] as $type) {
            if (!is_array($files) || (!isset($files[$type]) && !$ignored_files[$type])) {
                throw new ShapefileException(Shapefile::ERR_FILE_MISSING, strtoupper($type));
            }
        }


        $mode = $write_access ? 'c+b' : 'rb';
        if ($files === array_filter($files, 'is_resource')) {
            // Resource handles
            foreach ($files as $type => $file) {
                $type = (string) $type;
                if (empty($ignored_files[$type])) {
                    $file_mode = stream_get_meta_data($file)['mode'];
                    if (
                        get_resource_type($file) != 'stream'
                        ||  (!$write_access && !in_array($file_mode, ['rb', 'r+b', 'w+b', 'x+b', 'c+b']))
                        ||  ($write_access && !in_array($file_mode, ['r+b', 'wb', 'w+b', 'xb', 'x+b', 'cb', 'c+b']))
                    ) {
                        throw new ShapefileException(Shapefile::ERR_FILE_INVALID_RESOURCE, strtoupper($type));
                    }
                    $this->files[$type] = $file;
                }
            }
            $this->filenames = [];
        } else {
            // Filenames
            foreach (
                [
                    Shapefile::FILE_SHP => true,
                    Shapefile::FILE_SHX => !$ignored_files[Shapefile::FILE_SHX],
                    Shapefile::FILE_DBF => !$ignored_files[Shapefile::FILE_DBF],
                    Shapefile::FILE_DBT => false,
                    Shapefile::FILE_PRJ => false,
                    Shapefile::FILE_CPG => false,
                ] as $type => $required
            ) {
                if (isset($files[$type]) && empty($ignored_files[$type])) {
                    $filename = $files[$type];
                    if (!is_string($filename)) {
                        throw new ShapefileException(Shapefile::ERR_FILE_INVALID_RESOURCE, strtoupper($type));
                    }
                    if (
                        (!$write_access && is_readable($filename) && is_file($filename))
                        ||  ($write_access && is_writable(dirname($filename)) && (!file_exists($filename) || ($this->getOption(Shapefile::OPTION_EXISTING_FILES_MODE) != Shapefile::MODE_PRESERVE && is_readable($filename) && is_file($filename))))
                    ) {
                        $handle = self::withoutWarnings(static fn () => fopen($filename, $mode));
                        if ($handle === false) {
                            throw new ShapefileException(Shapefile::ERR_FILE_OPEN, $filename);
                        }
                        $this->files[$type]     = $handle;
                        $this->filenames[$type] = (string) realpath(stream_get_meta_data($handle)['uri'] ?? $filename);
                    } elseif ($required) {
                        throw new ShapefileException(Shapefile::ERR_FILE_EXISTS, $filename);
                    }
                }
            }
        }
        foreach (array_keys($this->files) as $file_type) {
            $this->setFilePointer($file_type, 0);
        }

        return $this;
    }

    /**
     * Closes all open resource handles.
     * Handles passed by the caller as stream resources are never closed by the library.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function closeFiles()
    {
        if (count($this->filenames) > 0) {
            foreach ($this->files as $handle) {
                fclose($handle);
            }
        }
        return $this;
    }

    /**
     * Truncates an open resource handle to a given length.
     *
     * @param   string  $file_type  File type.
     * @param   int     $size       Optional size to truncate to.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function fileTruncate($file_type, $size = 0)
    {
        ftruncate($this->getHandle($file_type), max(0, $size));
        return $this;
    }

    /**
     * Checks if file type has been opened.
     *
     * @param   string  $file_type  File type.
     *
     * @return  bool
     */
    protected function isFileOpen($file_type)
    {
        return isset($this->files[$file_type]);
    }

    /**
     * Gets an array of the open resource handles.
     *
     * @return  array<string, resource>
     */
    protected function getFiles()
    {
        return $this->files;
    }

    /**
     * Gets an array of canonicalized absolute pathnames if files were NOT passed as stream resources, or an empty array if they were.
     *
     * @return  array<string, string>
     */
    protected function getFilenames()
    {
        return $this->filenames;
    }

    /**
     * Gets size of an open a resource handle.
     *
     * @param   string  $file_type  File type (member of $this->files array).
     *
     * @return  int
     */
    protected function getFileSize($file_type)
    {
        $stat = fstat($this->getHandle($file_type));
        return $stat === false ? 0 : $stat['size'];
    }

    /**
     * Gets current pointer position of a resource handle.
     *
     * @param   string  $file_type  File type (member of $this->files array).
     *
     * @return  int
     */
    protected function getFilePointer($file_type)
    {
        return (int) ftell($this->getHandle($file_type));
    }

    /**
     * Sets the pointer position of a resource handle to specified value.
     *
     * @param   string  $file_type  File type (member of $this->files array).
     * @param   int     $position   The position to set the pointer to.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function setFilePointer($file_type, $position)
    {
        fseek($this->getHandle($file_type), $position, SEEK_SET);
        return $this;
    }

    /**
     * Resets the pointer position of a resource handle to its end.
     *
     * @param   string  $file_type  File type (member of $this->files array).
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function resetFilePointer($file_type)
    {
        fseek($this->getHandle($file_type), 0, SEEK_END);
        return $this;
    }

    /**
     * Increase the pointer position of a resource handle of specified value.
     *
     * @param   string  $file_type  File type (member of $this->files array).
     * @param   int     $offset     The offset to move the pointer for.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function setFileOffset($file_type, $offset)
    {
        fseek($this->getHandle($file_type), $offset, SEEK_CUR);
        return $this;
    }

    /**
     * Reads data from an open resource handle.
     *
     * Throws Shapefile::ERR_FILE_READING when fewer bytes than requested are available
     * (truncated or corrupted file).
     *
     * @param   string  $file_type      File type.
     * @param   int     $length         Number of bytes to read.
     *
     * @return  string
     */
    protected function readData($file_type, $length)
    {
        if ($length < 1) {
            return '';
        }
        $position = $this->getFilePointer($file_type);
        $ret = fread($this->getHandle($file_type), $length);
        if ($ret === false || strlen($ret) !== $length) {
            throw new ShapefileException(Shapefile::ERR_FILE_READING, sprintf(
                '%s: expected %d bytes at offset %d, got %d (file truncated or corrupted)',
                strtoupper($file_type),
                $length,
                $position,
                $ret === false ? 0 : strlen($ret)
            ));
        }
        return $ret;
    }

    /**
     * Writes binary string packed data to an open resource handle.
     *
     * @param   string  $file_type      File type.
     * @param   string  $data           Binary string packed data to write.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function writeData($file_type, $data)
    {
        $handle = $this->getHandle($file_type);
        if (self::withoutWarnings(static fn () => fwrite($handle, $data)) !== strlen($data)) {
            throw new ShapefileException(Shapefile::ERR_FILE_WRITING, strtoupper($file_type));
        }
        return $this;
    }

    /**
     * Checks if machine is big endian.
     *
     * @deprecated  Since 1.0.0 of the Offline Agency fork, binary doubles are packed with explicit little-endian formats
     *              and the library no longer needs this check. Kept for subclasses.
     *
     * @return  bool
     */
    protected function isBigEndianMachine()
    {
        return pack('S', 0xff) !== pack('v', 0xff);
    }


    /**
     * Initializes options with default and user-provided values.
     *
     * @param   list<string>            $options_list   Array of options to initialize.
     * @param   array<array-key, mixed> $user_values    User-provided options values.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function initOptions($options_list, $user_values)
    {
        // Make sure compulsory options used in this abstract class are defined
        $options_list = array_unique(array_merge($options_list, [
            Shapefile::OPTION_DBF_ALLOW_FIELD_SIZE_255,
            Shapefile::OPTION_DBF_FORCE_ALL_CAPS,
            Shapefile::OPTION_SUPPRESS_M,
            Shapefile::OPTION_SUPPRESS_Z,
        ]));

        // Defaults
        $defaults = [];
        foreach ($options_list as $option) {
            $defaults[$option] = constant(Shapefile::class . '::' . $option . '_DEFAULT');
        }

        // Filter custom options
        $user_values = array_intersect_key(array_change_key_case($user_values, CASE_UPPER), $defaults);

        // Initialize option array
        $this->options = $user_values + $defaults;

        // Use only the first character of OPTION_DBF_NULL_PADDING_CHAR if it's set and is not false or empty
        $k = Shapefile::OPTION_DBF_NULL_PADDING_CHAR;
        if (array_key_exists($k, $this->options)) {
            $value = $this->options[$k];
            $this->options[$k] = (is_scalar($value) && $value !== false && $value !== '') ? substr((string) $value, 0, 1) : null;
        }

        // Parse OPTION_DBF_IGNORED_FIELDS
        $k = Shapefile::OPTION_DBF_IGNORED_FIELDS;
        if (array_key_exists($k, $this->options)) {
            $value = $this->options[$k];
            $this->options[$k] = is_array($value) ? array_values(array_map(fn ($name): string => $this->normalizeDBFFieldNameCase(is_scalar($name) ? (string) $name : ''), $value)) : [];
        }

        return $this;
    }

    /**
     * Gets option value.
     *
     * @param   string  $option     Name of the option.
     *
     * @return  mixed
     */
    protected function getOption($option)
    {
        return $this->options[$option] ?? null;
    }


    /**
     * Sets shape type.
     * It can be called just once for an instance of the class.
     *
     * @param   int     $type   Shape type. It can be on of the following:
     *                          - Shapefile::SHAPE_TYPE_NULL
     *                          - Shapefile::SHAPE_TYPE_POINT
     *                          - Shapefile::SHAPE_TYPE_POLYLINE
     *                          - Shapefile::SHAPE_TYPE_POLYGON
     *                          - Shapefile::SHAPE_TYPE_MULTIPOINT
     *                          - Shapefile::SHAPE_TYPE_POINTZ
     *                          - Shapefile::SHAPE_TYPE_POLYLINEZ
     *                          - Shapefile::SHAPE_TYPE_POLYGONZ
     *                          - Shapefile::SHAPE_TYPE_MULTIPOINTZ
     *                          - Shapefile::SHAPE_TYPE_POINTM
     *                          - Shapefile::SHAPE_TYPE_POLYLINEM
     *                          - Shapefile::SHAPE_TYPE_POLYGONM
     *                          - Shapefile::SHAPE_TYPE_MULTIPOINTM
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function setShapeType($type)
    {
        if ($this->shape_type !== null) {
            throw new ShapefileException(Shapefile::ERR_SHP_TYPE_ALREADY_SET);
        }
        if (!is_int($type) || !isset(Shapefile::$shape_types[$type])) {
            throw new ShapefileException(Shapefile::ERR_SHP_TYPE_NOT_SUPPORTED, is_scalar($type) ? (string) $type : get_debug_type($type));
        }
        $this->shape_type = $type;
        return $this;
    }

    /**
     * Gets Shapefile base type, regardless of Z and M dimensions.
     *
     * @return  int
     */
    protected function getBasetype()
    {
        return $this->getShapeTypeInt() % 10;
    }


    /**
     * Overwrites computed bounding box for the Shapefile.
     * No check is carried out except a formal compliance of dimensions.
     *
     * @param   array<string, mixed>|null   $bounding_box   Associative array with the xmin, xmax, ymin, ymax and optional zmin, zmax, mmin, mmax values.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function overwriteComputedBoundingBox($bounding_box)
    {
        if ($bounding_box) {
            $this->computed_bounding_box = $this->sanitizeBoundingBox($bounding_box);
        }
        return $this;
    }

    /**
     * Sets a custom bounding box for the Shapefile.
     * No check is carried out except a formal compliance of dimensions.
     *
     * @param   array<string, mixed>    $bounding_box   Associative array with the xmin, xmax, ymin, ymax and optional zmin, zmax, mmin, mmax values.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function setCustomBoundingBox($bounding_box)
    {
        $this->custom_bounding_box = $this->sanitizeBoundingBox($bounding_box);
        return $this;
    }

    /**
     * Resets custom bounding box for the Shapefile.
     * It will cause getBoundingBox() method to return a normally computed bbox instead of a custom one.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function resetCustomBoundingBox()
    {
        $this->custom_bounding_box = null;
        return $this;
    }


    /**
     * Sets PRJ well-known-text.
     *
     * @param   string|null|false   $prj    PRJ well-known-text.
     *                                      Pass a falsy value (eg. false or "") to delete it.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function setPRJ($prj)
    {
        $this->prj = is_string($prj) && $prj !== '' ? $prj : null;
        return $this;
    }


    /**
     * Sets current total number of records.
     *
     * @param   int     $tot_records    Total number of records currently in the files.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function setTotRecords($tot_records)
    {
        $this->tot_records = $tot_records;
        return $this;
    }

    /**
     * Gets the state of the initialized flag.
     *
     * @return  bool
     */
    protected function isInitialized()
    {
        return $this->flag_initialized;
    }

    /**
     * Sets the state of the initialized flag.
     *
     * @param   bool    $value
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function setFlagInitialized($value)
    {
        $this->flag_initialized = $value;
        return $this;
    }


    /**
     * Adds a field to the shapefile definition.
     * Returns the effective field name after eventual sanitization.
     *
     * @param   string  $name               Name of the field. Invalid names will be sanitized
     *                                      (maximum 10 characters, only letters, numbers and underscores are allowed).
     * @param   string  $type               Type of the field. It can be on of the following:
     *                                      - Shapefile::DBF_TYPE_CHAR
     *                                      - Shapefile::DBF_TYPE_DATE
     *                                      - Shapefile::DBF_TYPE_LOGICAL
     *                                      - Shapefile::DBF_TYPE_MEMO
     *                                      - Shapefile::DBF_TYPE_NUMERIC
     *                                      - Shapefile::DBF_TYPE_FLOAT
     * @param   int     $size               Lenght of the field, depending on the type.
     * @param   int     $decimals           Optional number of decimal digits for numeric type.
     *
     * @return  string
     */
    protected function addField($name, $type, $size, $decimals)
    {
        // Check init
        if ($this->isInitialized()) {
            throw new ShapefileException(Shapefile::ERR_SHP_FILE_ALREADY_INITIALIZED);
        }
        // Check filed count
        if (count($this->fields) >= Shapefile::DBF_MAX_FIELD_COUNT) {
            throw new ShapefileException(Shapefile::ERR_DBF_MAX_FIELD_COUNT_REACHED, (string) Shapefile::DBF_MAX_FIELD_COUNT);
        }

        // Sanitize name and normalize case
        $name = $this->normalizeDBFFieldNameCase($this->sanitizeDBFFieldName($name));

        // Check type
        if (
            $type !== Shapefile::DBF_TYPE_CHAR
            &&  $type !== Shapefile::DBF_TYPE_DATE
            &&  $type !== Shapefile::DBF_TYPE_LOGICAL
            &&  $type !== Shapefile::DBF_TYPE_MEMO
            &&  $type !== Shapefile::DBF_TYPE_NUMERIC
            &&  $type !== Shapefile::DBF_TYPE_FLOAT
        ) {
            throw new ShapefileException(Shapefile::ERR_DBF_FIELD_TYPE_NOT_VALID, $type);
        }

        // Check size
        $size       = intval($size);
        $max_size   = $this->getOption(Shapefile::OPTION_DBF_ALLOW_FIELD_SIZE_255) ? 255 : 254;
        if (
            ($size < 1)
            ||  ($type == Shapefile::DBF_TYPE_CHAR && $size > $max_size)
            ||  ($type == Shapefile::DBF_TYPE_DATE && $size !== 8)
            ||  ($type == Shapefile::DBF_TYPE_LOGICAL && $size !== 1)
            ||  ($type == Shapefile::DBF_TYPE_MEMO && $size !== 10)
            ||  ($type == Shapefile::DBF_TYPE_NUMERIC && $size > $max_size)
            ||  ($type == Shapefile::DBF_TYPE_FLOAT && $size > $max_size)
        ) {
            throw new ShapefileException(Shapefile::ERR_DBF_FIELD_SIZE_NOT_VALID, (string) $size);
        }

        // Minimal decimal formal check
        $decimals = intval($decimals);
        if (
            ($type != Shapefile::DBF_TYPE_NUMERIC && $type != Shapefile::DBF_TYPE_FLOAT && $decimals !== 0)
            ||  ($type == Shapefile::DBF_TYPE_FLOAT && $decimals === 0)
            ||  ($decimals < 0)
            ||  ($decimals > 0 && $size - 1 <= $decimals)
        ) {
            throw new ShapefileException(Shapefile::ERR_DBF_FIELD_DECIMALS_NOT_VALID, $type . ' - ' . $decimals);
        }

        // Add field
        $this->fields[$name] = [
            'type'      => $type,
            'size'      => $size,
            'decimals'  => $decimals,
        ];

        return $name;
    }


    /**
     * Normalize field name case according to OPTION_DBF_FORCE_ALL_CAPS status.
     *
     * @param   string  $input      Field name to be case-normalized.
     *
     * @return  string
     */
    protected function normalizeDBFFieldNameCase($input)
    {
        return $this->getOption(Shapefile::OPTION_DBF_FORCE_ALL_CAPS) ? strtoupper($input) : $input;
    }


    /**
     * Pairs a Geometry with the Shapefile.
     * It enforces the Geometry type and computes Shapefile bounding box.
     * After that the Shapefile will be considered as "initialized" and no changes will be allowd to its structure.
     *
     * @param   \Shapefile\Geometry\Geometry    $Geometry   Geometry to pair with.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    protected function pairGeometry(Geometry\Geometry $Geometry)
    {
        // Geometry type
        if (
            $this->getBasetype() !== $Geometry->getSHPBasetype()
            ||  (!$Geometry->isEmpty() && $Geometry->isZ() !== $this->isZ() && !$this->getOption(Shapefile::OPTION_SUPPRESS_Z))
            ||  (!$Geometry->isEmpty() && $Geometry->isM() !== $this->isM() && !$this->getOption(Shapefile::OPTION_SUPPRESS_M))
        ) {
            throw new ShapefileException(Shapefile::ERR_SHP_GEOMETRY_TYPE_NOT_COMPATIBLE, $this->getShapeTypeInt() . ' - ' . self::shapeTypeName($this->getShapeTypeInt()));
        }

        // Bounding box
        $bbox = $Geometry->getBoundingBox();
        if ($bbox) {
            if ($this->getOption(Shapefile::OPTION_SUPPRESS_Z)) {
                unset($bbox['zmin'], $bbox['zmax']);
            }
            if ($this->getOption(Shapefile::OPTION_SUPPRESS_M)) {
                unset($bbox['mmin'], $bbox['mmax']);
            }
            $this->computed_bounding_box = $this->computed_bounding_box
                ? self::mergeBoundingBoxes($this->computed_bounding_box, $bbox)
                : $bbox;
        }

        // Mark Shapefile as initialized
        $this->setFlagInitialized(true);

        return $this;
    }



    /////////////////////////////// INTERNAL ///////////////////////////////
    /**
     * Merges $bbox into $ret, extending its ranges.
     * The "no data" M value (false) never wins against a real measure.
     *
     * @internal
     *
     * @param   array<string, float|false>  $ret
     * @param   array<string, float|false>  $bbox
     *
     * @return  array<string, float|false>
     */
    public static function mergeBoundingBoxes(array $ret, array $bbox): array
    {
        foreach (['xmin', 'ymin', 'zmin', 'mmin'] as $k) {
            if (isset($bbox[$k]) && (!isset($ret[$k]) || $ret[$k] === false || ($bbox[$k] !== false && $bbox[$k] < $ret[$k]))) {
                $ret[$k] = $bbox[$k];
            }
        }
        foreach (['xmax', 'ymax', 'zmax', 'mmax'] as $k) {
            if (isset($bbox[$k]) && (!isset($ret[$k]) || $ret[$k] === false || ($bbox[$k] !== false && $bbox[$k] > $ret[$k]))) {
                $ret[$k] = $bbox[$k];
            }
        }
        return $ret;
    }



    /////////////////////////////// PRIVATE ///////////////////////////////
    /**
     * Gets the shape type as integer or throws Shapefile::ERR_SHP_TYPE_NOT_SET.
     */
    private function getShapeTypeInt(): int
    {
        if ($this->shape_type === null) {
            throw new ShapefileException(Shapefile::ERR_SHP_TYPE_NOT_SET);
        }
        return $this->shape_type;
    }

    /**
     * Runs a filesystem or conversion call whose failure is reported through its return value,
     * discarding the PHP warning it would emit: the library reports the failure as a
     * ShapefileException instead. Unlike the @ operator, no error handler (test runners,
     * frameworks) is notified of the discarded warning.
     *
     * @internal
     *
     * @template T
     *
     * @param   callable(): T   $callback
     *
     * @return  T
     */
    public static function withoutWarnings(callable $callback): mixed
    {
        set_error_handler(static fn (): bool => true, E_WARNING | E_NOTICE);
        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Gets the text description of a shape type.
     */
    private static function shapeTypeName(int $shape_type): string
    {
        $name = Shapefile::$shape_types[$shape_type] ?? null;
        return is_string($name) ? $name : '';
    }

    /**
     * Gets an open resource handle.
     *
     * @return  resource
     */
    private function getHandle(string $file_type)
    {
        if (!isset($this->files[$file_type])) {
            throw new ShapefileException(Shapefile::ERR_FILE_MISSING, strtoupper($file_type));
        }
        return $this->files[$file_type];
    }

    /**
     * Checks formal compliance of a bounding box dimensions.
     *
     * @param   array<string, mixed>    $bounding_box   Associative array with the xmin, xmax, ymin, ymax and optional zmin, zmax, mmin, mmax values.
     *
     * @return  array<string, float|false>
     */
    private function sanitizeBoundingBox(array $bounding_box): array
    {
        $bounding_box = array_intersect_key($bounding_box, array_flip(['xmin', 'xmax', 'ymin', 'ymax', 'zmin', 'zmax', 'mmin', 'mmax']));
        if ($this->getOption(Shapefile::OPTION_SUPPRESS_Z)) {
            unset($bounding_box['zmin'], $bounding_box['zmax']);
        }
        if ($this->getOption(Shapefile::OPTION_SUPPRESS_M)) {
            unset($bounding_box['mmin'], $bounding_box['mmax']);
        }

        if (
            !isset($bounding_box['xmin'], $bounding_box['xmax'], $bounding_box['ymin'], $bounding_box['ymax'])
            || (
                ($this->isZ() && !$this->getOption(Shapefile::OPTION_SUPPRESS_Z) && !isset($bounding_box['zmin'], $bounding_box['zmax']))
                || (!$this->isZ() && (isset($bounding_box['zmin']) || isset($bounding_box['zmax'])))
            )
            || (
                ($this->isM() && !$this->getOption(Shapefile::OPTION_SUPPRESS_M) && !isset($bounding_box['mmin'], $bounding_box['mmax']))
                || (!$this->isM() && (isset($bounding_box['mmin']) || isset($bounding_box['mmax'])))
            )
        ) {
            throw new ShapefileException(Shapefile::ERR_SHP_MISMATCHED_BBOX);
        }

        $ret = [];
        foreach ($bounding_box as $k => $v) {
            if (($k === 'mmin' || $k === 'mmax') && $v === false) {
                $ret[$k] = false;
            } elseif (is_numeric($v)) {
                $ret[$k] = (float) $v;
            } else {
                throw new ShapefileException(Shapefile::ERR_SHP_MISMATCHED_BBOX);
            }
        }
        return $ret;
    }


    /**
     * Returns a valid name for a DBF field.
     *
     * Only letters, numbers and underscores are allowed, everything else is converted to underscores.
     * Field names get truncated to 10 characters and conflicting ones are truncated to 8 characters adding a number from 1 to 99.
     *
     * @param   string  $input      Raw name to be sanitized.
     *
     * @return  string
     */
    private function sanitizeDBFFieldName($input): string
    {
        if ($input === '') {
            return $input;
        }

        $ret        = substr((string) preg_replace('/[^a-zA-Z0-9]/', '_', $input), 0, 10);
        $fieldnames = array_fill_keys(array_keys(array_change_key_case($this->fields, CASE_UPPER)), true);
        if (isset($fieldnames[strtoupper($ret)])) {
            $ret = substr($ret, 0, 8) . '_1';
            while (isset($fieldnames[strtoupper($ret)])) {
                $n = intval(trim(substr($ret, -2), '_')) + 1;
                if ($n > 99) {
                    throw new ShapefileException(Shapefile::ERR_DBF_FIELD_NAME_NOT_VALID, $input);
                }
                $ret = substr($ret, 0, -2) . str_pad((string) $n, 2, '_', STR_PAD_LEFT);
            }
        }
        return $ret;
    }
}
