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

use Shapefile\Geometry\Geometry;
use Shapefile\Geometry\MultiPolygon;
use Shapefile\Geometry\Polygon;

/**
 * ShapefileWriter class.
 *
 * Files are finalized (headers, DBF EOF marker, PRJ and CPG) when the writer is destroyed:
 * release the last reference (eg. `$writer = null;` or `unset($writer)`) before reading the files.
 */
class ShapefileWriter extends Shapefile
{
    /** Buffered file types */
    private const BUFFERED_FILES = [
        Shapefile::FILE_SHP,
        Shapefile::FILE_SHX,
        Shapefile::FILE_DBF,
        Shapefile::FILE_DBT,
    ];


    /**
     * @var array<string, string>   File writing buffers.
     */
    private array $buffers = [];

    /**
     * @var int     Buffered records count.
     */
    private int $buffered_record_count = 0;

    /**
     * @var int     Current offset in SHP file and buffer (in 16-bit words).
     *              First 50 16-bit are reserved for file header.
     */
    private int $shp_current_offset = 50;

    /**
     * @var int     Next available block in DBT file.
     */
    private int $dbt_next_available_block = 0;

    /**
     * @var bool    Flag representing whether file headers have been initialized or not.
     */
    private bool $flag_init_headers = false;



    /////////////////////////////// PUBLIC ///////////////////////////////
    /**
     * Constructor.
     *
     * @param   string|array<mixed>     $files      Path to SHP file / Array of paths / Array of handles of individual files.
     * @param   array<mixed>            $options    Optional associative array of options.
     */
    public function __construct($files, $options = [])
    {
        // Options
        $this->initOptions([
            Shapefile::OPTION_BUFFERED_RECORDS,
            Shapefile::OPTION_CPG_ENABLE_FOR_DEFAULT_CHARSET,
            Shapefile::OPTION_DBF_ALLOW_FIELD_SIZE_255,
            Shapefile::OPTION_DBF_FORCE_ALL_CAPS,
            Shapefile::OPTION_DBF_NULL_PADDING_CHAR,
            Shapefile::OPTION_DBF_NULLIFY_INVALID_DATES,
            Shapefile::OPTION_DELETE_EMPTY_FILES,
            Shapefile::OPTION_ENFORCE_GEOMETRY_DATA_STRUCTURE,
            Shapefile::OPTION_EXISTING_FILES_MODE,
            Shapefile::OPTION_SUPPRESS_M,
            Shapefile::OPTION_SUPPRESS_Z,
        ], $options);

        // Open files
        $this->openFiles($files, true);

        // Init Buffers
        $this->buffers = array_fill_keys(array_values(array_intersect(self::BUFFERED_FILES, array_keys($this->getFiles()))), '');

        // Mode overwrite
        if ($this->getOption(Shapefile::OPTION_EXISTING_FILES_MODE) === Shapefile::MODE_OVERWRITE) {
            $this->truncateFiles();
        }

        // Mode append
        if ($this->getOption(Shapefile::OPTION_EXISTING_FILES_MODE) === Shapefile::MODE_APPEND && $this->getFileSize(Shapefile::FILE_SHP) > 0) {
            // Open Shapefile in reading mode
            $ShapefileReader = new ShapefileReader($this->getFiles(), [
                Shapefile::OPTION_DBF_CONVERT_TO_UTF8   => false,
                Shapefile::OPTION_DBF_FORCE_ALL_CAPS    => $this->getOption(Shapefile::OPTION_DBF_FORCE_ALL_CAPS),
                Shapefile::OPTION_DBF_IGNORED_FIELDS    => [],
                Shapefile::OPTION_IGNORE_SHAPEFILE_BBOX => false,
            ]);
            // Shape type
            $this->setShapeType((int) $ShapefileReader->getShapeType(Shapefile::FORMAT_INT));
            // PRJ
            $this->setPRJ($ShapefileReader->getPRJ());
            // Charset
            $this->setCharset($ShapefileReader->getCharset());
            // Bounding Box
            $this->overwriteComputedBoundingBox($ShapefileReader->getBoundingBox());
            // Fields
            foreach ($ShapefileReader->getFields() as $name => $field) {
                $this->addField($name, $field['type'], $field['size'], $field['decimals']);
            }
            // Next DBT available block
            if ($this->isFileOpen(Shapefile::FILE_DBT) && $this->getFileSize(Shapefile::FILE_DBT) > 0) {
                $this->dbt_next_available_block = intdiv($this->getFileSize(Shapefile::FILE_DBT), Shapefile::DBT_BLOCK_SIZE);
            }
            // Number of records
            $this->setTotRecords($ShapefileReader->getTotRecords());
            // Close Shapefile in reading mode
            $ShapefileReader = null;

            if ($this->getTotRecords() > 0) {
                // Mark Shapefile as initialized
                $this->setFlagInitialized(true);
                // Set flag init headers
                $this->flag_init_headers = true;
                // SHP current offset (in 16-bit words)
                $this->shp_current_offset = intdiv($this->getFileSize(Shapefile::FILE_SHP), 2);
                // Remove DBF EOF marker
                $dbf_size_without_eof = $this->getFileSize(Shapefile::FILE_DBF) - 1;
                $this->setFilePointer(Shapefile::FILE_DBF, $dbf_size_without_eof);
                if ($this->readData(Shapefile::FILE_DBF, 1) === $this->packChar(Shapefile::DBF_EOF_MARKER)) {
                    $this->fileTruncate(Shapefile::FILE_DBF, $dbf_size_without_eof);
                }
                // Reset pointers
                foreach (array_keys($this->getFiles()) as $file_type) {
                    $this->resetFilePointer($file_type);
                }
            } else {
                $this->truncateFiles();
            }
        }
    }

    /**
     * Destructor.
     *
     * Finalizes open files.
     * If files were NOT passed as stream resources, empty useless files will be removed.
     */
    public function __destruct()
    {
        // Flush buffers
        $this->writeBuffers();

        // Try setting Shapefile as NULL SHAPE if it hasn't been initialized yet (no records written)
        if (!$this->isInitialized()) {
            try {
                $this->setShapeType(Shapefile::SHAPE_TYPE_NULL);
            } catch (ShapefileException $e) {
                // Shape type had already been set by the user.
            }
        }

        // Set buffered file pointers to beginning of files
        foreach (array_keys($this->buffers) as $file_type) {
            $this->setFilePointer($file_type, 0);
        }
        // Write SHP, SHX, DBF and DBT headers to buffers
        // (an empty layer has no records yet: its files will be exactly as long as the header)
        $this->bufferData(Shapefile::FILE_SHP, $this->packSHPOrSHXHeader(max($this->getFileSize(Shapefile::FILE_SHP), Shapefile::SHP_HEADER_SIZE)));
        $this->bufferData(Shapefile::FILE_SHX, $this->packSHPOrSHXHeader(max($this->getFileSize(Shapefile::FILE_SHX), Shapefile::SHX_HEADER_SIZE)));
        $this->bufferData(Shapefile::FILE_DBF, $this->packDBFHeader());
        if ($this->dbt_next_available_block > 0) {
            $this->bufferData(Shapefile::FILE_DBT, $this->packDBTHeader());
        }
        // Write buffers containing the headers
        $this->writeBuffers();
        // Reset buffered file pointers
        foreach (array_keys($this->buffers) as $file_type) {
            $this->resetFilePointer($file_type);
        }

        // Write DBF EOF marker
        $this->writeData(Shapefile::FILE_DBF, $this->packChar(Shapefile::DBF_EOF_MARKER));

        // Write PRJ file
        if ($this->isFileOpen(Shapefile::FILE_PRJ)) {
            $this->fileTruncate(Shapefile::FILE_PRJ);
            $this->writeData(Shapefile::FILE_PRJ, $this->packString((string) $this->getPRJ()));
        }

        // Write CPG file
        if ($this->isFileOpen(Shapefile::FILE_CPG)) {
            $this->fileTruncate(Shapefile::FILE_CPG);
            if ($this->getCharset() !== Shapefile::DBF_DEFAULT_CHARSET || $this->getOption(Shapefile::OPTION_CPG_ENABLE_FOR_DEFAULT_CHARSET)) {
                $this->writeData(Shapefile::FILE_CPG, $this->packString($this->getCharset()));
            }
        }

        // Close files and delete empty ones
        $this->closeFiles();
        if ($this->getOption(Shapefile::OPTION_DELETE_EMPTY_FILES)) {
            foreach ($this->getFilenames() as $filename) {
                clearstatcache(true, $filename);
                if (filesize($filename) === 0) {
                    unlink($filename);
                }
            }
        }
    }


    /**
     * @param   int     $type
     *
     * @return  static
     */
    public function setShapeType($type)
    {
        return parent::setShapeType($type);
    }

    /**
     * @param   array<string, mixed>    $bounding_box
     *
     * @return  static
     */
    public function setCustomBoundingBox($bounding_box)
    {
        return parent::setCustomBoundingBox($bounding_box);
    }

    /**
     * @return  static
     */
    public function resetCustomBoundingBox()
    {
        return parent::resetCustomBoundingBox();
    }

    /**
     * @param   string|null|false   $prj
     *
     * @return  static
     */
    public function setPRJ($prj)
    {
        return parent::setPRJ($prj);
    }


    /**
     * @param   string  $name
     * @param   string  $type
     * @param   int     $size
     * @param   int     $decimals
     *
     * @return  string
     */
    public function addField($name, $type, $size, $decimals)
    {
        return parent::addField($name, $type, $size, $decimals);
    }

    /**
     * Adds a char field to the Shapefile definition.
     * Returns the effective field name after eventual sanitization.
     *
     * @param   string  $name               Name of the field. Invalid names will be sanitized
     *                                      (maximum 10 characters, only letters, numbers and underscores are allowed).
     * @param   int     $size               Lenght of the field in BYTES, between 1 and 254. Defaults to 254.
     *
     * @return  string
     */
    public function addCharField($name, $size = 254)
    {
        return $this->addField($name, Shapefile::DBF_TYPE_CHAR, $size, 0);
    }

    /**
     * Adds a date field to the Shapefile definition.
     * Returns the effective field name after eventual sanitization.
     *
     * @param   string  $name               Name of the field. Invalid names will be sanitized
     *                                      (maximum 10 characters, only letters, numbers and underscores are allowed).
     *
     * @return  string
     */
    public function addDateField($name)
    {
        return $this->addField($name, Shapefile::DBF_TYPE_DATE, 8, 0);
    }

    /**
     * Adds a logical/boolean field to the Shapefile definition.
     * Returns the effective field name after eventual sanitization.
     *
     * @param   string  $name               Name of the field. Invalid names will be sanitized
     *                                      (maximum 10 characters, only letters, numbers and underscores are allowed).
     *
     * @return  string
     */
    public function addLogicalField($name)
    {
        return $this->addField($name, Shapefile::DBF_TYPE_LOGICAL, 1, 0);
    }

    /**
     * Adds a memo field to the Shapefile definition.
     * Returns the effective field name after eventual sanitization.
     *
     * @param   string  $name               Name of the field. Invalid names will be sanitized
     *                                      (maximum 10 characters, only letters, numbers and underscores are allowed).
     *
     * @return  string
     */
    public function addMemoField($name)
    {
        return $this->addField($name, Shapefile::DBF_TYPE_MEMO, 10, 0);
    }

    /**
     * Adds numeric to the Shapefile definition.
     * Returns the effective field name after eventual sanitization.
     *
     * @param   string  $name               Name of the field. Invalid names will be sanitized
     *                                      (maximum 10 characters, only letters, numbers and underscores are allowed).
     * @param   int     $size               Lenght of the field, between 1 and 254 characters. Defaults to 10.
     * @param   int     $decimals           Optional number of decimal digits. Defaults to 0.
     *
     * @return  string
     */
    public function addNumericField($name, $size = 10, $decimals = 0)
    {
        return $this->addField($name, Shapefile::DBF_TYPE_NUMERIC, $size, $decimals);
    }

    /**
     * Adds floating point to the Shapefile definition.
     * Returns the effective field name after eventual sanitization.
     *
     * @param   string  $name               Name of the field. Invalid names will be sanitized
     *                                      (maximum 10 characters, only letters, numbers and underscores are allowed).
     * @param   int     $size               Lenght of the field, between 1 and 254 characters. Defaults to 20.
     * @param   int     $decimals           Number of decimal digits. Defaults to 10.
     *
     * @return  string
     */
    public function addFloatField($name, $size = 20, $decimals = 10)
    {
        return $this->addField($name, Shapefile::DBF_TYPE_FLOAT, $size, $decimals);
    }


    /**
     * Writes a record to the Shapefile.
     *
     * @param   \Shapefile\Geometry\Geometry    $Geometry   Geometry to write.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function writeRecord(Geometry $Geometry)
    {
        // Init headers
        if (!$this->flag_init_headers) {
            $this->bufferData(Shapefile::FILE_SHP, $this->packNulPadding(Shapefile::SHP_HEADER_SIZE));
            $this->bufferData(Shapefile::FILE_SHX, $this->packNulPadding(Shapefile::SHX_HEADER_SIZE));
            $this->bufferData(Shapefile::FILE_DBF, $this->packNulPadding($this->getDBFHeaderSize()));
            if (in_array(Shapefile::DBF_TYPE_MEMO, array_column($this->getFields(), 'type'), true)) {
                if (!$this->isFileOpen(Shapefile::FILE_DBT)) {
                    throw new ShapefileException(Shapefile::ERR_FILE_MISSING, strtoupper(Shapefile::FILE_DBT));
                }
                $this->bufferData(Shapefile::FILE_DBT, $this->packNulPadding(Shapefile::DBT_BLOCK_SIZE));
                ++$this->dbt_next_available_block;
            }
            $this->flag_init_headers = true;
        }

        // Pair with Geometry
        $this->pairGeometry($Geometry);

        // Write data to temporary buffers to make sure no exceptions are raised within current record
        $shp = $this->packSHPAndSHXData($Geometry);
        $dbf = $this->packDBFAndDBTData($Geometry);
        $temp = [
            Shapefile::FILE_SHP => $shp[Shapefile::FILE_SHP],
            Shapefile::FILE_SHX => $shp[Shapefile::FILE_SHX],
            Shapefile::FILE_DBF => $dbf[Shapefile::FILE_DBF],
            Shapefile::FILE_DBT => $dbf[Shapefile::FILE_DBT],
        ];
        // Write data to real buffers
        foreach (array_keys($this->buffers) as $file_type) {
            $this->bufferData($file_type, $temp[$file_type]);
        }
        $this->shp_current_offset       = $shp['shp_current_offset'];
        $this->dbt_next_available_block = $dbf['dbt_next_available_block'];
        $this->setTotRecords($this->getTotRecords() + 1);
        ++$this->buffered_record_count;

        // Eventually flush buffers
        $option_buffered_records = $this->getOption(Shapefile::OPTION_BUFFERED_RECORDS);
        if ($option_buffered_records > 0 && $this->buffered_record_count == $option_buffered_records) {
            $this->writeBuffers();
        }

        return $this;
    }

    /**
     * Writes buffers to files.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function flushBuffer()
    {
        $this->writeBuffers();
        return $this;
    }



    /////////////////////////////// PRIVATE ///////////////////////////////
    /**
     * Truncates open files.
     */
    private function truncateFiles(): void
    {
        foreach (array_keys($this->getFiles()) as $file_type) {
            if ($this->getFileSize($file_type) > 0) {
                $this->fileTruncate($file_type);
                $this->setFilePointer($file_type, 0);
            }
        }
    }


    /**
     * Stores binary string packed data into a buffer.
     */
    private function bufferData(string $file_type, string $data): void
    {
        if (isset($this->buffers[$file_type])) {
            $this->buffers[$file_type] .= $data;
        }
    }

    /**
     * Writes buffers to files.
     */
    private function writeBuffers(): void
    {
        foreach ($this->buffers as $file_type => $buffer) {
            if ($buffer !== '') {
                $this->writeData($file_type, $buffer);
                $this->buffers[$file_type] = '';
            }
        }
        $this->buffered_record_count = 0;
    }


    /**
     * Packs an unsigned char into binary string.
     */
    private function packChar(int $data): string
    {
        return pack('C', $data);
    }

    /**
     * Packs an unsigned short, 16 bit, little endian byte order, into binary string.
     */
    private function packInt16L(int $data): string
    {
        return pack('v', $data);
    }

    /**
     * Packs an unsigned long, 32 bit, big endian byte order, into binary string.
     */
    private function packInt32B(int $data): string
    {
        return pack('N', $data);
    }

    /**
     * Packs an unsigned long, 32 bit, little endian byte order, into binary string.
     */
    private function packInt32L(int $data): string
    {
        return pack('V', $data);
    }

    /**
     * Packs a double, 64 bit, little endian byte order, into binary string.
     */
    private function packDoubleL(float|false $data): string
    {
        return pack('e', (float) $data);
    }

    /**
     * Packs a string into binary string.
     */
    private function packString(string $data): string
    {
        return pack('A*', $data);
    }

    /**
     * Packs a NUL-padding of given length into binary string.
     */
    private function packNulPadding(int $lenght): string
    {
        return str_repeat("\0", $lenght);
    }


    /**
     * Packs some XY coordinates into binary string.
     *
     * @param   array<string, mixed>    $coordinates    Array with "x" and "y" coordinates.
     */
    private function packXY(array $coordinates): string
    {
        return $this->packDoubleL(self::coord($coordinates, 'x'))
             . $this->packDoubleL(self::coord($coordinates, 'y'));
    }

    /**
     * Packs a Z coordinate into binary string.
     *
     * @param   array<string, mixed>    $coordinates    Array with "z" coordinate.
     */
    private function packZ(array $coordinates): string
    {
        return $this->packDoubleL($this->getOption(Shapefile::OPTION_SUPPRESS_Z) ? 0.0 : self::coord($coordinates, 'z'));
    }

    /**
     * Tells whether records carry the M part.
     * In Z shape types the M part is optional: with OPTION_SUPPRESS_M it is omitted (as shapelib
     * and GDAL do), so that readers see XYZ geometries instead of XYZM ones with M = 0.
     * In M shape types it is mandatory and written as 0 when suppressed.
     */
    private function writesMeasures(): bool
    {
        return $this->isM() && !($this->isZ() && $this->getOption(Shapefile::OPTION_SUPPRESS_M));
    }

    /**
     * Packs an M coordinate into binary string.
     *
     * @param   array<string, mixed>    $coordinates    Array with "m" coordinate.
     */
    private function packM(array $coordinates): string
    {
        return $this->packDoubleL($this->getOption(Shapefile::OPTION_SUPPRESS_M) ? 0.0 : $this->parseM($coordinates['m'] ?? false));
    }

    /**
     * Parses an M coordinate according to the ESRI specs:
     * «Any floating point number smaller than –10^38 is considered by a shapefile reader to represent a "no data" value»
     * This library uses bool value false to represent "no data".
     */
    private function parseM(mixed $value): float
    {
        return ($value === false || !is_numeric($value)) ? Shapefile::SHP_NO_DATA_VALUE : (float) $value;
    }

    /**
     * Gets a numeric coordinate from an array.
     *
     * @param   array<string, mixed>    $coordinates
     */
    private static function coord(array $coordinates, string $key): float
    {
        $value = $coordinates[$key] ?? 0.0;
        return is_numeric($value) ? (float) $value : 0.0;
    }


    /**
     * Packs an XY bounding box into binary string.
     *
     * @param   array<string, mixed>    $bounding_box   Associative array with xmin, xmax, ymin, ymax values.
     */
    private function packXYBoundingBox(array $bounding_box): string
    {
        return $this->packDoubleL(self::coord($bounding_box, 'xmin'))
             . $this->packDoubleL(self::coord($bounding_box, 'ymin'))
             . $this->packDoubleL(self::coord($bounding_box, 'xmax'))
             . $this->packDoubleL(self::coord($bounding_box, 'ymax'));
    }

    /**
     * Packs a Z range into binary string.
     *
     * @param   array<string, mixed>    $bounding_box   Associative array with zmin and zmax values.
     */
    private function packZRange(array $bounding_box): string
    {
        $suppress = (bool) $this->getOption(Shapefile::OPTION_SUPPRESS_Z);
        return $this->packDoubleL($suppress ? 0.0 : self::coord($bounding_box, 'zmin'))
             . $this->packDoubleL($suppress ? 0.0 : self::coord($bounding_box, 'zmax'));
    }

    /**
     * Packs an M range into binary string.
     *
     * @param   array<string, mixed>    $bounding_box   Associative array with mmin and mmax values.
     */
    private function packMRange(array $bounding_box): string
    {
        $suppress = (bool) $this->getOption(Shapefile::OPTION_SUPPRESS_M);
        return $this->packDoubleL($suppress ? 0.0 : $this->parseM($bounding_box['mmin'] ?? false))
             . $this->packDoubleL($suppress ? 0.0 : $this->parseM($bounding_box['mmax'] ?? false));
    }


    /**
     * Packs a Point, PointM or PointZ shape into binary string.
     */
    private function packPoint(Geometry $Geometry): string
    {
        $array      = (array) $Geometry->getArray();
        $is_m       = $this->isM();
        $is_z       = $this->isZ();
        $shape_type = $is_z ? Shapefile::SHAPE_TYPE_POINTZ : ($is_m ? Shapefile::SHAPE_TYPE_POINTM : Shapefile::SHAPE_TYPE_POINT);

        // Shape type
        $ret = $this->packInt32L($shape_type);
        // XY Coordinates
        $ret .= $this->packXY($array);

        if ($is_z) {
            // Z Coordinate
            $ret .= $this->packZ($array);
        }

        if ($this->writesMeasures()) {
            // M Coordinate
            $ret .= $this->packM($array);
        }

        return $ret;
    }

    /**
     * Packs a MultiPoint, MultiPointM or MultiPointZ shape into binary string.
     */
    private function packMultiPoint(Geometry $Geometry): string
    {
        $bounding_box   = (array) $Geometry->getBoundingBox();
        $is_m           = $this->isM();
        $is_z           = $this->isZ();
        $shape_type     = $is_z ? Shapefile::SHAPE_TYPE_MULTIPOINTZ : ($is_m ? Shapefile::SHAPE_TYPE_MULTIPOINTM : Shapefile::SHAPE_TYPE_MULTIPOINT);
        $points         = self::listOfArrays(((array) $Geometry->getArray())['points'] ?? []);

        // Shape type
        $ret = $this->packInt32L($shape_type);
        // XY Bounding Box
        $ret .= $this->packXYBoundingBox($bounding_box);
        // NumPoints
        $ret .= $this->packInt32L(count($points));
        // Points
        foreach ($points as $coordinates) {
            $ret .= $this->packXY($coordinates);
        }

        if ($is_z) {
            // Z Range
            $ret .= $this->packZRange($bounding_box);
            // Z Array
            foreach ($points as $coordinates) {
                $ret .= $this->packZ($coordinates);
            }
        }

        if ($this->writesMeasures()) {
            // M Range
            $ret .= $this->packMRange($bounding_box);
            // M Array
            foreach ($points as $coordinates) {
                $ret .= $this->packM($coordinates);
            }
        }

        return $ret;
    }

    /**
     * Packs a PolyLine, PolyLineM or PolyLineZ shape into binary string.
     *
     * @param   Geometry    $Geometry       Geometry to pack.
     * @param   bool        $flag_polygon   Optional flag to pack Polygon shapes.
     */
    private function packPolyLine(Geometry $Geometry, bool $flag_polygon = false): string
    {
        $array          = (array) $Geometry->getArray();
        $bounding_box   = (array) $Geometry->getBoundingBox();
        $is_m           = $this->isM();
        $is_z           = $this->isZ();
        if ($flag_polygon) {
            $shape_type = $is_z ? Shapefile::SHAPE_TYPE_POLYGONZ : ($is_m ? Shapefile::SHAPE_TYPE_POLYGONM : Shapefile::SHAPE_TYPE_POLYGON);
        } else {
            $shape_type = $is_z ? Shapefile::SHAPE_TYPE_POLYLINEZ : ($is_m ? Shapefile::SHAPE_TYPE_POLYLINEM : Shapefile::SHAPE_TYPE_POLYLINE);
        }

        // PolyLines and Polygons are always MultiLinestrings and MultiPolygons in Shapefiles
        $parts = isset($array['parts']) ? self::listOfArrays($array['parts']) : [$array];

        // Polygons need to be reduced as PolyLines
        if ($flag_polygon) {
            $rings = [];
            foreach ($parts as $part) {
                foreach (self::listOfArrays($part['rings'] ?? []) as $ring) {
                    $rings[] = $ring;
                }
            }
            $parts = $rings;
        }

        // Points of every part
        $parts_points = [];
        foreach ($parts as $part) {
            $parts_points[] = self::listOfArrays($part['points'] ?? []);
        }

        // Shape type
        $ret = $this->packInt32L($shape_type);
        // XY Bounding Box
        $ret .= $this->packXYBoundingBox($bounding_box);
        // NumParts
        $ret .= $this->packInt32L(count($parts_points));
        // NumPoints
        $ret .= $this->packInt32L(array_sum(array_map('count', $parts_points)));
        // Parts
        $part_first_index = 0;
        foreach ($parts_points as $points) {
            $ret .= $this->packInt32L($part_first_index);
            $part_first_index += count($points);
        }
        // Points
        foreach ($parts_points as $points) {
            foreach ($points as $coordinates) {
                $ret .= $this->packXY($coordinates);
            }
        }

        if ($is_z) {
            // Z Range
            $ret .= $this->packZRange($bounding_box);
            // Z Array
            foreach ($parts_points as $points) {
                foreach ($points as $coordinates) {
                    $ret .= $this->packZ($coordinates);
                }
            }
        }

        if ($this->writesMeasures()) {
            // M Range
            $ret .= $this->packMRange($bounding_box);
            // M Array
            foreach ($parts_points as $points) {
                foreach ($points as $coordinates) {
                    $ret .= $this->packM($coordinates);
                }
            }
        }

        return $ret;
    }

    /**
     * Packs a Polygon, PolygonM or PolygonZ shape into binary string.
     * It forces closed rings and clockwise orientation in order to comply with ESRI Shapefile specifications.
     */
    private function packPolygon(Geometry $Geometry): string
    {
        if ($Geometry instanceof Polygon || $Geometry instanceof MultiPolygon) {
            $Geometry->forceClosedRings();
            $Geometry->forceClockwise();
        }
        return $this->packPolyLine($Geometry, true);
    }

    /**
     * Normalizes a mixed value into a list of string-keyed arrays.
     *
     * @return  list<array<string, mixed>>
     */
    private static function listOfArrays(mixed $value): array
    {
        $ret = [];
        foreach (is_array($value) ? $value : [] as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $ret[] = $item;
            }
        }
        return $ret;
    }


    /**
     * Packs SHP and SHX data from a Geometry object into binary strings and returns an array with SHP, SHX and "shp_current_offset" members.
     *
     * @return  array{shp: string, shx: string, shp_current_offset: int}
     */
    private function packSHPAndSHXData(Geometry $Geometry): array
    {
        // Pack Geometry data
        $shp_data = $Geometry->isEmpty() ? $this->packInt32L(Shapefile::SHAPE_TYPE_NULL) : match ($this->getBasetype()) {
            Shapefile::SHAPE_TYPE_POINT         => $this->packPoint($Geometry),
            Shapefile::SHAPE_TYPE_MULTIPOINT    => $this->packMultiPoint($Geometry),
            Shapefile::SHAPE_TYPE_POLYLINE      => $this->packPolyLine($Geometry),
            default                             => $this->packPolygon($Geometry),
        };

        // Compute content lenght in 16-bit words
        $shp_content_length = intdiv(strlen($shp_data), 2);

        return [
            Shapefile::FILE_SHP     => $this->packInt32B($this->getTotRecords() + 1)
                                     . $this->packInt32B($shp_content_length)
                                     . $shp_data,
            Shapefile::FILE_SHX     => $this->packInt32B($this->shp_current_offset)
                                     . $this->packInt32B($shp_content_length),
            'shp_current_offset'    => $this->shp_current_offset + $shp_content_length + 4,
        ];
    }

    /**
     * Packs DBF and DBT data from a Geometry object into binary strings and returns an array with DBF, DBT and "dbt_next_available_block" members.
     *
     * @return  array{dbf: string, dbt: string, dbt_next_available_block: int}
     */
    private function packDBFAndDBTData(Geometry $Geometry): array
    {
        $ret = [
            Shapefile::FILE_DBF         => '',
            Shapefile::FILE_DBT         => '',
            'dbt_next_available_block'  => $this->dbt_next_available_block,
        ];

        // Deleted flag
        $ret[Shapefile::FILE_DBF] = $this->packChar($Geometry->isDeleted() ? Shapefile::DBF_DELETED_MARKER : Shapefile::DBF_BLANK);

        // Data
        $data = $Geometry->getDataArray();
        if ($this->getOption(Shapefile::OPTION_DBF_FORCE_ALL_CAPS)) {
            $data = array_change_key_case($data, CASE_UPPER);
        }
        $null_padding_char = $this->getOption(Shapefile::OPTION_DBF_NULL_PADDING_CHAR);
        foreach ($this->getFields() as $name => $field) {
            if (!array_key_exists($name, $data)) {
                if ($this->getOption(Shapefile::OPTION_ENFORCE_GEOMETRY_DATA_STRUCTURE)) {
                    throw new ShapefileException(Shapefile::ERR_GEOM_MISSING_FIELD, $name);
                }
                $data[$name] = null;
            }
            $value = $this->encodeFieldValue($field['type'], $field['size'], $field['decimals'], $data[$name]);
            // Memo (DBT): an empty memo is stored as a blank pointer, without DBT blocks
            if ($field['type'] == Shapefile::DBF_TYPE_MEMO && $value === '') {
                $value = null;
            }
            if ($field['type'] == Shapefile::DBF_TYPE_MEMO && $value !== null) {
                $dbt    = $this->packDBTData($value);
                $value  = str_pad((string) $ret['dbt_next_available_block'], $field['size'], chr(Shapefile::DBF_BLANK), STR_PAD_LEFT);
                $ret[Shapefile::FILE_DBT]           .= $dbt['data'];
                $ret['dbt_next_available_block']    += $dbt['blocks'];
            }
            // Null
            if ($value === null) {
                $value = str_repeat(is_string($null_padding_char) ? $null_padding_char : chr(Shapefile::DBF_BLANK), $field['size']);
            }
            // Add packed value to temp buffer
            $ret[Shapefile::FILE_DBF] .= $this->packString($value);
        }

        return $ret;
    }

    /**
     * Packs DBT data into a binary string and return an array with "blocks" and "data" members.
     *
     * @param   string  $data           Data to write (not empty).
     *
     * @return  array{blocks: int, data: string}
     */
    private function packDBTData(string $data): array
    {
        $ret = [
            'blocks'    => 0,
            'data'      => '',
        ];

        // Corner case: there's not enough space at the end of the last block for 2 field terminators. Add a space and switch to the next block!
        if (strlen($data) % Shapefile::DBT_BLOCK_SIZE == Shapefile::DBT_BLOCK_SIZE - 1) {
            $data .= chr(Shapefile::DBF_BLANK);
        }
        // Add TWO field terminators
        $data .= str_repeat(chr(Shapefile::DBT_FIELD_TERMINATOR), 2);
        // Write data to DBT buffer
        foreach (str_split($data, Shapefile::DBT_BLOCK_SIZE) as $block) {
            $ret['blocks']  += 1;
            $ret['data']    .= $this->packString(str_pad($block, Shapefile::DBT_BLOCK_SIZE, "\0", STR_PAD_RIGHT));
        }

        return $ret;
    }

    /**
     * Encodes a value to be written into a DBF field as a raw string.
     *
     * @param   string  $type       Type of the field.
     * @param   int     $size       Lenght of the field.
     * @param   int     $decimals   Number of decimal digits for numeric type.
     * @param   mixed   $value      Value to encode.
     */
    private function encodeFieldValue(string $type, int $size, int $decimals, mixed $value): ?string
    {
        if ($value === null) {
            return $type === Shapefile::DBF_TYPE_LOGICAL ? Shapefile::DBF_VALUE_NULL : null;
        }
        return match ($type) {
            Shapefile::DBF_TYPE_CHAR    => $this->truncateOrPadString(self::stringify($value), $size),
            Shapefile::DBF_TYPE_DATE    => $this->encodeDate($value, $size),
            Shapefile::DBF_TYPE_LOGICAL => self::encodeLogical($value),
            Shapefile::DBF_TYPE_MEMO    => self::stringify($value),
            // Shapefile::DBF_TYPE_NUMERIC and Shapefile::DBF_TYPE_FLOAT
            default                     => $this->encodeNumber($value, $size, $decimals),
        };
    }

    /**
     * Encodes a date value (DateTimeInterface, "Y-m-d" or "Ymd" string) as "Ymd".
     */
    private function encodeDate(mixed $value, int $size): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Ymd');
        }
        $value = self::stringify($value);
        foreach (['Y-m-d', 'Ymd'] as $format) {
            $DateTime   = \DateTime::createFromFormat($format, $value);
            $errors     = \DateTime::getLastErrors();
            if ($DateTime !== false && !(is_array($errors) && ($errors['warning_count'] || $errors['error_count']))) {
                return $DateTime->format('Ymd');
            }
        }
        return $this->getOption(Shapefile::OPTION_DBF_NULLIFY_INVALID_DATES) ? null : $this->truncateOrPadString($this->sanitizeNumber($value), $size);
    }

    /**
     * Encodes a logical value: strings by their first character, numbers and booleans by truthiness.
     */
    private static function encodeLogical(mixed $value): string
    {
        if (is_string($value)) {
            $value = substr(trim($value), 0, 1);
            if ($value !== '' && strpos(Shapefile::DBF_VALUE_MASK_TRUE, $value) !== false) {
                return Shapefile::DBF_VALUE_TRUE;
            }
            if ($value !== '' && strpos(Shapefile::DBF_VALUE_MASK_FALSE, $value) !== false) {
                return Shapefile::DBF_VALUE_FALSE;
            }
            return Shapefile::DBF_VALUE_NULL;
        }
        if (is_bool($value) || is_int($value) || is_float($value)) {
            return $value ? Shapefile::DBF_VALUE_TRUE : Shapefile::DBF_VALUE_FALSE;
        }
        return Shapefile::DBF_VALUE_NULL;
    }

    /**
     * Encodes a numeric value right-aligned in the field, throwing if it does not fit.
     * Strings are truncated (not rounded) to the field decimals.
     */
    private function encodeNumber(mixed $value, int $size, int $decimals): string
    {
        if (is_string($value)) {
            $value          = trim($value);
            $flag_negative  = substr($value, 0, 1) === '-';
            $intpart        = $this->sanitizeNumber(strpos($value, '.') === false ? $value : (string) strstr($value, '.', true));
            $decpart        = $this->sanitizeNumber(substr((string) strstr($value, '.', false), 1));
            $decpart        = strlen($decpart) > $decimals ? substr($decpart, 0, $decimals) : str_pad($decpart, $decimals, '0', STR_PAD_RIGHT);
            $value          = ($flag_negative ? '-' : '') . $intpart . ($decimals > 0 ? '.' : '') . $decpart;
        } else {
            $value = number_format(is_numeric($value) ? (float) $value : 0.0, $decimals, '.', '');
        }
        if (strlen($value) > $size) {
            throw new ShapefileException(Shapefile::ERR_INPUT_NUMERIC_VALUE_OVERFLOW, "value:$value - size:($size.$decimals)");
        }
        return str_pad($value, $size, chr(Shapefile::DBF_BLANK), STR_PAD_LEFT);
    }

    /**
     * Converts a scalar or Stringable value to string (other values become an empty string).
     */
    private static function stringify(mixed $value): string
    {
        return (is_scalar($value) || $value instanceof \Stringable) ? (string) $value : '';
    }

    /**
     * Truncates long input strings and right-pads short ones to maximum/minimun lenght (in bytes).
     * When the DBF charset is UTF-8, truncation never splits a multi-byte character.
     */
    private function truncateOrPadString(string $value, int $size): string
    {
        $ret = substr($value, 0, $size);
        if (strlen($value) > $size && preg_match('/^UTF-?8$/i', $this->getCharset()) === 1 && preg_match('//u', $value) === 1) {
            while (preg_match('//u', $ret) !== 1) {
                $ret = substr($ret, 0, -1);
            }
        }
        return str_pad($ret, $size, chr(Shapefile::DBF_BLANK), STR_PAD_RIGHT);
    }

    /**
     * Removes illegal characters from a numeric string.
     */
    private function sanitizeNumber(string $value): string
    {
        return (string) preg_replace('/[^0-9]/', '', $value);
    }


    /**
     * Packs SHP or SHX file header into a binary string.
     *
     * @param   int     $file_size      File size in bytes.
     */
    private function packSHPOrSHXHeader(int $file_size): string
    {
        $ret = '';

        // File Code
        $ret .= $this->packInt32B(Shapefile::SHP_FILE_CODE);

        // Unused bytes
        $ret .= $this->packNulPadding(20);

        // File Length (in 16-bit words)
        $ret .= $this->packInt32B(intdiv($file_size, 2));

        // Version
        $ret .= $this->packInt32L(Shapefile::SHP_VERSION);

        // Shape Type
        $ret .= $this->packInt32L((int) $this->getShapeType(Shapefile::FORMAT_INT));

        //Bounding Box (Defaults to all zeros for empty Shapefile)
        $bounding_box = $this->getBoundingBox() ?: [
            'xmin' => -Shapefile::SHP_NO_DATA_VALUE,
            'ymin' => -Shapefile::SHP_NO_DATA_VALUE,
            'xmax' => Shapefile::SHP_NO_DATA_VALUE,
            'ymax' => Shapefile::SHP_NO_DATA_VALUE,
            'zmin' => -Shapefile::SHP_NO_DATA_VALUE,
            'zmax' => Shapefile::SHP_NO_DATA_VALUE,
            'mmin' => -Shapefile::SHP_NO_DATA_VALUE,
            'mmax' => Shapefile::SHP_NO_DATA_VALUE,
        ];
        $ret .= $this->packXYBoundingBox($bounding_box);
        $ret .= $this->packZRange($this->isZ() ? $bounding_box : ['zmin' => 0, 'zmax' => 0]);
        $ret .= $this->packMRange($this->isM() ? $bounding_box : ['mmin' => 0, 'mmax' => 0]);

        return $ret;
    }

    /**
     * Packs DBF file header into a binary string.
     */
    private function packDBFHeader(): string
    {
        $ret = '';

        // Version number
        $ret .= $this->packChar($this->dbt_next_available_block > 0 ? Shapefile::DBF_VERSION_WITH_DBT : Shapefile::DBF_VERSION);

        // Date of last update
        $ret .= $this->packChar(intval(date('Y')) - 1900);
        $ret .= $this->packChar(intval(date('m')));
        $ret .= $this->packChar(intval(date('d')));

        // Number of records
        $ret .= $this->packInt32L($this->getTotRecords());

        // Header size
        $ret .= $this->packInt16L($this->getDBFHeaderSize());

        // Record size
        $ret .= $this->packInt16L($this->getDBFRecordSize());

        // Reserved bytes
        $ret .= $this->packNulPadding(20);

        // Field descriptor array
        foreach ($this->getFields() as $name => $field) {
            // Name
            $ret .= $this->packString(str_pad($name, 10, "\0", STR_PAD_RIGHT));
            $ret .= $this->packNulPadding(1);
            // Type
            $ret .= $this->packString($field['type']);
            $ret .= $this->packNulPadding(4);
            // Size
            $ret .= $this->packChar($field['size']);
            // Decimals
            $ret .= $this->packChar($field['decimals']);
            $ret .= $this->packNulPadding(14);
        }

        // Field terminator
        $ret .= $this->packChar(Shapefile::DBF_FIELD_TERMINATOR);

        return $ret;
    }

    /**
     * Packs DBT file header into a binary string.
     */
    private function packDBTHeader(): string
    {
        $ret = '';

        // Next available block
        $ret .= $this->packInt32L($this->dbt_next_available_block);

        // Reserved bytes
        $ret .= $this->packNulPadding(12);

        // Version number
        $ret .= $this->packChar(Shapefile::DBF_VERSION);

        return $ret;
    }

    /**
     * Computes DBF header size.
     * 32bytes + (number of fields x 32) + 1 (field terminator character).
     */
    private function getDBFHeaderSize(): int
    {
        return 33 + (32 * count($this->getFields()));
    }

    /**
     * Computes DBF record size.
     * Sum of all fields sizes + 1 (record deleted flag).
     */
    private function getDBFRecordSize(): int
    {
        return array_sum(array_column($this->getFields(), 'size')) + 1;
    }
}
