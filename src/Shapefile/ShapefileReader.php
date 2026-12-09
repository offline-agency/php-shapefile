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
use Shapefile\Geometry\Linestring;
use Shapefile\Geometry\MultiLinestring;
use Shapefile\Geometry\MultiPoint;
use Shapefile\Geometry\MultiPolygon;
use Shapefile\Geometry\Point;
use Shapefile\Geometry\Polygon;

/**
 * ShapefileReader class.
 *
 * Records are read lazily, one at a time, from the open file handles:
 * memory usage does not grow with the number of records.
 *
 * @implements \Iterator<int, Geometry>
 */
class ShapefileReader extends Shapefile implements \Iterator
{
    /**
     * @var list<array{name: string|null, ignored: bool, size: int}>   DBF fields in file order.
     */
    private array $dbf_fields = [];

    /**
     * @var int     DBF file size in bytes.
     */
    private int $dbf_file_size = 0;

    /**
     * @var int     DBF file header size in bytes.
     */
    private int $dbf_header_size = 0;

    /**
     * @var int     DBF file record size in bytes.
     */
    private int $dbf_record_size = 0;

    /**
     * @var int     DBT file size in bytes.
     */
    private int $dbt_file_size = 0;

    /**
     * @var int     SHP file size in bytes (used when SHX file is not available).
     */
    private int $shp_file_size = 0;

    /**
     * @var int     Pointer to current SHP and DBF files record.
     */
    private int $current_record = 0;



    /////////////////////////////// PUBLIC ///////////////////////////////
    /**
     * Constructor.
     *
     * @param   string|array<mixed>     $files      Path to SHP file / Array of paths / Array of handles of individual files.
     * @param   array<mixed>            $options    Optional associative array of options.
     */
    public function __construct($files, $options = [])
    {
        // Deprecated options
        if (isset($options[Shapefile::OPTION_ENFORCE_POLYGON_CLOSED_RINGS])) {
            $options = array_merge([
                Shapefile::OPTION_POLYGON_CLOSED_RINGS_ACTION => $options[Shapefile::OPTION_ENFORCE_POLYGON_CLOSED_RINGS] ? Shapefile::ACTION_CHECK : Shapefile::ACTION_IGNORE,
            ], $options);
        }
        if (isset($options[Shapefile::OPTION_INVERT_POLYGONS_ORIENTATION])) {
            $options = array_merge([
                Shapefile::OPTION_POLYGON_OUTPUT_ORIENTATION => $options[Shapefile::OPTION_INVERT_POLYGONS_ORIENTATION] ? Shapefile::ORIENTATION_COUNTERCLOCKWISE : Shapefile::ORIENTATION_CLOCKWISE,
            ], $options);
        }

        // Options
        $this->initOptions([
            Shapefile::OPTION_DBF_ALLOW_FIELD_SIZE_255,
            Shapefile::OPTION_DBF_CONVERT_TO_UTF8,
            Shapefile::OPTION_DBF_FORCE_ALL_CAPS,
            Shapefile::OPTION_DBF_IGNORED_FIELDS,
            Shapefile::OPTION_DBF_NULL_PADDING_CHAR,
            Shapefile::OPTION_DBF_NULLIFY_INVALID_DATES,
            Shapefile::OPTION_DBF_RETURN_DATES_AS_OBJECTS,
            Shapefile::OPTION_FORCE_MULTIPART_GEOMETRIES,
            Shapefile::OPTION_IGNORE_FILE_DBF,
            Shapefile::OPTION_IGNORE_FILE_SHX,
            Shapefile::OPTION_IGNORE_GEOMETRIES_BBOXES,
            Shapefile::OPTION_IGNORE_SHAPEFILE_BBOX,
            Shapefile::OPTION_POLYGON_CLOSED_RINGS_ACTION,
            Shapefile::OPTION_POLYGON_ORIENTATION_READING_AUTOSENSE,
            Shapefile::OPTION_POLYGON_OUTPUT_ORIENTATION,
            Shapefile::OPTION_SUPPRESS_M,
            Shapefile::OPTION_SUPPRESS_Z,
        ], $options);

        // Open files
        $this->openFiles($files, false, [
            Shapefile::FILE_DBF => (bool) $this->getOption(Shapefile::OPTION_IGNORE_FILE_DBF),
            Shapefile::FILE_SHX => (bool) $this->getOption(Shapefile::OPTION_IGNORE_FILE_SHX),
        ]);

        // SHX
        if ($this->getOption(Shapefile::OPTION_IGNORE_FILE_SHX)) {
            $this->setTotRecords(Shapefile::UNKNOWN);
        } else {
            $shx_size = $this->getFileSize(Shapefile::FILE_SHX);
            if ($shx_size < Shapefile::SHX_HEADER_SIZE || ($shx_size - Shapefile::SHX_HEADER_SIZE) % Shapefile::SHX_RECORD_SIZE !== 0) {
                throw new ShapefileException(Shapefile::ERR_FILE_READING, sprintf(
                    'SHX: size of %d bytes is not a %d-byte header followed by %d-byte index records (file truncated or corrupted)',
                    $shx_size,
                    Shapefile::SHX_HEADER_SIZE,
                    Shapefile::SHX_RECORD_SIZE
                ));
            }
            $this->setTotRecords(intdiv($shx_size - Shapefile::SHX_HEADER_SIZE, Shapefile::SHX_RECORD_SIZE));
        }

        // SHP
        $this->shp_file_size = $this->getFileSize(Shapefile::FILE_SHP);
        $this->readSHPHeader();

        // DBF and DBT
        if (!$this->getOption(Shapefile::OPTION_IGNORE_FILE_DBF)) {
            // DBF file size
            $this->dbf_file_size = $this->getFileSize(Shapefile::FILE_DBF);
            // DBT file size
            $this->dbt_file_size = $this->isFileOpen(Shapefile::FILE_DBT) ? $this->getFileSize(Shapefile::FILE_DBT) : 0;
            // Read DBF header
            $this->readDBFHeader();
        }
        // PRJ
        if ($this->isFileOpen(Shapefile::FILE_PRJ) && $this->getFileSize(Shapefile::FILE_PRJ) > 0) {
            $this->setPRJ($this->readString(Shapefile::FILE_PRJ, $this->getFileSize(Shapefile::FILE_PRJ)));
        }

        // CPG
        if ($this->isFileOpen(Shapefile::FILE_CPG) && $this->getFileSize(Shapefile::FILE_CPG) > 0) {
            $this->setCharset($this->readString(Shapefile::FILE_CPG, $this->getFileSize(Shapefile::FILE_CPG)));
        }

        // Init record pointer
        $this->rewind();
    }

    /**
     * Destructor.
     *
     * Closes all files.
     */
    public function __destruct()
    {
        $this->closeFiles();
    }


    #[\ReturnTypeWillChange]
    public function rewind()
    {
        $this->current_record = 0;
        $this->setFilePointer(Shapefile::FILE_SHP, Shapefile::SHP_HEADER_SIZE);
        $this->next();
    }

    #[\ReturnTypeWillChange]
    public function next()
    {
        ++$this->current_record;
        if (($this->getTotRecords() !== Shapefile::UNKNOWN && !$this->checkRecordIndex($this->current_record)) || $this->getFilePointer(Shapefile::FILE_SHP) >= $this->shp_file_size) {
            $this->current_record = Shapefile::EOF;
        }
    }

    /**
     * @return  Geometry|false
     */
    #[\ReturnTypeWillChange]
    public function current()
    {
        return $this->readCurrentRecord();
    }

    /**
     * @return  int
     */
    #[\ReturnTypeWillChange]
    public function key()
    {
        return $this->current_record;
    }

    /**
     * @return  bool
     */
    #[\ReturnTypeWillChange]
    public function valid()
    {
        return ($this->current_record !== Shapefile::EOF);
    }


    /**
     * Gets current record index.
     *
     * Note that records count starts from 1 in Shapefiles.
     * When the last record is reached, the special value Shapefile::EOF will be returned.
     *
     * @return  int
     */
    public function getCurrentRecord()
    {
        return $this->current_record;
    }

    /**
     * Sets current record index. Throws an exception if provided index is out of range.
     *
     * @param   int     $index   Index of the record to select.
     *
     * @return  static  Returns $this to provide a fluent interface.
     */
    public function setCurrentRecord($index)
    {
        if ($this->getTotRecords() === Shapefile::UNKNOWN) {
            throw new ShapefileException(Shapefile::ERR_INPUT_RANDOM_ACCESS_UNAVAILABLE);
        }
        if (!$this->checkRecordIndex($index)) {
            throw new ShapefileException(Shapefile::ERR_INPUT_RECORD_NOT_FOUND, (string) $index);
        }
        $this->current_record = $index;
        return $this;
    }

    /**
     * Gets current record and moves the cursor to the next one.
     * Returns false when there are no more records.
     *
     * @return  Geometry|false
     */
    public function fetchRecord()
    {
        $ret = $this->readCurrentRecord();
        if ($ret !== false) {
            $this->next();
        }
        return $ret;
    }



    /////////////////////////////// PRIVATE ///////////////////////////////
    /**
     * Unpacks a single value from binary data.
     */
    private function unpackValue(string $format, string $data): int|float|string
    {
        $values = unpack($format, $data);
        $value  = is_array($values) ? current($values) : false;
        // unpack() cannot fail here: readData() guarantees the exact number of bytes.
        assert(is_int($value) || is_float($value) || is_string($value));
        return $value;
    }

    /**
     * Reads an unsigned char from a resource handle.
     */
    private function readChar(string $file_type): int
    {
        return (int) $this->unpackValue('C', $this->readData($file_type, 1));
    }

    /**
     * Reads an unsigned short, 16 bit, little endian byte order, from a resource handle.
     */
    private function readInt16L(string $file_type): int
    {
        return (int) $this->unpackValue('v', $this->readData($file_type, 2));
    }

    /**
     * Reads an unsigned long, 32 bit, big endian byte order, from a resource handle.
     */
    private function readInt32B(string $file_type): int
    {
        return (int) $this->unpackValue('N', $this->readData($file_type, 4));
    }

    /**
     * Reads an unsigned long, 32 bit, little endian byte order, from a resource handle.
     */
    private function readInt32L(string $file_type): int
    {
        return (int) $this->unpackValue('V', $this->readData($file_type, 4));
    }

    /**
     * Reads a double, 64 bit, little endian byte order, from a resource handle.
     */
    private function readDoubleL(string $file_type): float
    {
        return (float) $this->unpackValue('e', $this->readData($file_type, 8));
    }

    /**
     * Reads a string of given length from a resource handle and optionally converts it to UTF-8.
     *
     * @param   string  $file_type          File type.
     * @param   int     $length             Length of the string to read.
     * @param   bool    $flag_utf8_encode   Optional flag to convert output to UTF-8 if OPTION_DBF_CONVERT_TO_UTF8 is enabled.
     */
    private function readString(string $file_type, int $length, bool $flag_utf8_encode = false): string
    {
        $ret = (string) $this->unpackValue('A*', $this->readData($file_type, $length));
        return trim($flag_utf8_encode ? $this->convertToUtf8($ret) : $ret);
    }


    /**
     * Checks whether a record index value is valid or not.
     */
    private function checkRecordIndex(int $index): bool
    {
        return ($index > 0 && $index <= $this->getTotRecords());
    }


    /**
     * Reads SHP file header.
     */
    private function readSHPHeader(): void
    {
        // Shape Type
        $this->setFilePointer(Shapefile::FILE_SHP, 32);
        $this->setShapeType($this->readInt32L(Shapefile::FILE_SHP));

        // Read Bounding Box if there are any records in the file.
        // Z and M ranges are always present in the Shapefile, although with value 0 if not used.
        if (!$this->getOption(Shapefile::OPTION_IGNORE_SHAPEFILE_BBOX) && ($this->getTotRecords() === Shapefile::UNKNOWN || $this->getTotRecords() > 0)) {
            $bounding_box = $this->readXYBoundingBox() + $this->readZRange() + $this->readMRange();
            if (!$this->isZ()) {
                unset($bounding_box['zmin']);
                unset($bounding_box['zmax']);
            }
            if (!$this->isM()) {
                unset($bounding_box['mmin']);
                unset($bounding_box['mmax']);
            }
            $this->setCustomBoundingBox($bounding_box);
        }

        // Set SHP file pointer to first record
        $this->setFilePointer(Shapefile::FILE_SHP, Shapefile::SHP_HEADER_SIZE);
    }

    /**
     * Reads DBF file header.
     */
    private function readDBFHeader(): void
    {
        // Number of records
        $this->setFilePointer(Shapefile::FILE_DBF, 4);
        if ($this->readInt32L(Shapefile::FILE_DBF) !== $this->getTotRecords() && $this->getTotRecords() !== Shapefile::UNKNOWN) {
            throw new ShapefileException(Shapefile::ERR_DBF_MISMATCHED_FILE);
        }

        // Header and Record size
        $this->dbf_header_size = $this->readInt16L(Shapefile::FILE_DBF);
        $this->dbf_record_size = $this->readInt16L(Shapefile::FILE_DBF);

        // Fields
        $this->dbf_fields = [];
        $ignored_fields = $this->getOption(Shapefile::OPTION_DBF_IGNORED_FIELDS);
        $this->setFilePointer(Shapefile::FILE_DBF, 32);
        while ($this->getFilePointer(Shapefile::FILE_DBF) < $this->dbf_header_size - 1) {
            $name       = $this->normalizeDBFFieldNameCase($this->readString(Shapefile::FILE_DBF, 10));
            $this->setFileOffset(Shapefile::FILE_DBF, 1);
            $type       = $this->readString(Shapefile::FILE_DBF, 1);
            $this->setFileOffset(Shapefile::FILE_DBF, 4);
            $size       = $this->readChar(Shapefile::FILE_DBF);
            $decimals   = $this->readChar(Shapefile::FILE_DBF);
            $ignored    = is_array($ignored_fields) && in_array($name, $ignored_fields, true);
            if ($type === Shapefile::DBF_TYPE_MEMO && !$ignored && !$this->isFileOpen(Shapefile::FILE_DBT)) {
                throw new ShapefileException(Shapefile::ERR_FILE_MISSING, strtoupper(Shapefile::FILE_DBT));
            }
            $this->dbf_fields[] = [
                'name'      => $ignored ? null : $this->addField($name, $type, $size, $decimals),
                'ignored'   => $ignored,
                'size'      => $size,
            ];
            $this->setFileOffset(Shapefile::FILE_DBF, 14);
        }

        // Field terminator byte
        if ($this->readChar(Shapefile::FILE_DBF) !== Shapefile::DBF_FIELD_TERMINATOR) {
            throw new ShapefileException(Shapefile::ERR_DBF_FILE_NOT_VALID);
        }
    }


    /**
     * Reads current record in both SHP and DBF files and returns a Geometry.
     *
     * @return  Geometry|false
     */
    private function readCurrentRecord(): Geometry|false
    {
        if (!$this->valid()) {
            return false;
        }

        // === SHX ===
        if (!$this->getOption(Shapefile::OPTION_IGNORE_FILE_SHX)) {
            $this->setFilePointer(Shapefile::FILE_SHX, Shapefile::SHX_HEADER_SIZE + (($this->current_record - 1) * Shapefile::SHX_RECORD_SIZE));
            // Offset (stored as 16-bit words)
            $shp_offset = $this->readInt32B(Shapefile::FILE_SHX) * 2;
        } else {
            $shp_offset = $this->getFilePointer(Shapefile::FILE_SHP);
        }

        // === SHP ===
        $this->setFilePointer(Shapefile::FILE_SHP, $shp_offset);
        // Skip Record Number
        $this->setFileOffset(Shapefile::FILE_SHP, 4);
        // Content length (stored as 16-bit words and missing the record header size)
        $content_length = ($this->readInt32B(Shapefile::FILE_SHP) * 2) + Shapefile::SHP_REC_HEADER_SIZE;
        // Shape type
        $shape_type = $this->readInt32L(Shapefile::FILE_SHP);
        if ($shape_type != Shapefile::SHAPE_TYPE_NULL && $shape_type != $this->getShapeType()) {
            throw new ShapefileException(Shapefile::ERR_SHP_WRONG_RECORD_TYPE, (string) $shape_type);
        }
        // Read Geometry (the record end is needed to detect the optional M part of Z shapes)
        $Geometry = $this->readGeometry($shape_type, $shp_offset + $content_length);
        // Set SHP file pointer position to next record if there is no SHX file available
        if ($this->getOption(Shapefile::OPTION_IGNORE_FILE_SHX)) {
            $this->setFilePointer(Shapefile::FILE_SHP, $shp_offset + $content_length);
        }

        // === DBF ===
        if (!$this->getOption(Shapefile::OPTION_IGNORE_FILE_DBF)) {
            $dbf_file_position = $this->dbf_header_size + (($this->current_record - 1) * $this->dbf_record_size);
            // Check if DBF is not corrupted (some "naive" users try to edit the DBF separately...)
            // Some GIS do not include the last Shapefile::DBF_EOF_MARKER (0x1a) byte in the DBF file, hence the "- 1" in the following line
            if ($dbf_file_position - 1 >= $this->dbf_file_size - $this->dbf_record_size) {
                throw new ShapefileException(Shapefile::ERR_DBF_EOF_REACHED);
            }
            $this->setFilePointer(Shapefile::FILE_DBF, $dbf_file_position);
            $Geometry->setFlagDeleted($this->readChar(Shapefile::FILE_DBF) === Shapefile::DBF_DELETED_MARKER);
            foreach ($this->dbf_fields as $f) {
                if ($f['name'] === null) {
                    $this->setFileOffset(Shapefile::FILE_DBF, $f['size']);
                    continue;
                }
                $type   = $this->getField($f['name'])['type'];
                $value  = $this->decodeFieldValue($f['name'], $type, $this->readString(Shapefile::FILE_DBF, $f['size'], true));
                // Memo (DBT)
                if ($type === Shapefile::DBF_TYPE_MEMO && is_string($value) && $value !== '') {
                    $value = $this->readMemo(intval($value));
                }
                $Geometry->setData($f['name'], $value);
            }
        }

        // Pair Geometry with Shapefile and return it
        $this->pairGeometry($Geometry);
        return $Geometry;
    }

    /**
     * Reads a memo value from the DBT file, starting at the given block.
     * The value ends at the first field terminator (0x1A); the charset conversion is applied
     * to the whole value, so multi-byte characters spanning two blocks are preserved.
     */
    private function readMemo(int $block): string
    {
        $this->setFilePointer(Shapefile::FILE_DBT, $block * Shapefile::DBT_BLOCK_SIZE);
        $raw = '';
        do {
            $remaining = $this->dbt_file_size - $this->getFilePointer(Shapefile::FILE_DBT);
            if ($remaining <= 0) {
                throw new ShapefileException(Shapefile::ERR_DBT_EOF_REACHED);
            }
            $raw .= $this->readData(Shapefile::FILE_DBT, min(Shapefile::DBT_BLOCK_SIZE, $remaining));
            $end = strpos($raw, chr(Shapefile::DBT_FIELD_TERMINATOR));
        } while ($end === false);
        return trim($this->convertToUtf8(substr($raw, 0, $end)));
    }

    /**
     * Converts a string from the DBF charset to UTF-8 if OPTION_DBF_CONVERT_TO_UTF8 is enabled.
     */
    private function convertToUtf8(string $value): string
    {
        if (!$this->getOption(Shapefile::OPTION_DBF_CONVERT_TO_UTF8)) {
            return $value;
        }
        $charset = $this->getCharset();
        $ret = Shapefile::withoutWarnings(static fn () => iconv($charset, 'UTF-8', $value));
        if ($ret === false) {
            throw new ShapefileException(Shapefile::ERR_DBF_CHARSET_CONVERSION, $this->getCharset());
        }
        return $ret;
    }


    /**
     * Decodes a raw value read from a DBF field.
     *
     * @param   string  $field      Name of the field.
     * @param   string  $type       Type of the field.
     * @param   string  $value      Raw value to decode.
     */
    private function decodeFieldValue(string $field, string $type, string $value): mixed
    {
        $null_padding_char = $this->getOption(Shapefile::OPTION_DBF_NULL_PADDING_CHAR);
        if (is_string($null_padding_char) && $value == str_repeat($null_padding_char, $this->getField($field)['size'])) {
            return null;
        }
        return match ($type) {
            Shapefile::DBF_TYPE_DATE                                => $this->decodeDate($value),
            Shapefile::DBF_TYPE_LOGICAL                             => self::decodeLogical($value),
            // dBase/shapelib/GDAL write NULL numeric values as a field filled with asterisks.
            Shapefile::DBF_TYPE_NUMERIC, Shapefile::DBF_TYPE_FLOAT  => ($value !== '' && trim($value, '*') === '') ? null : $value,
            default                                                 => $value,
        };
    }

    /**
     * Decodes a "Ymd" date as a "Y-m-d" string or a DateTime object, according to the options.
     */
    private function decodeDate(string $value): \DateTime|string|null
    {
        $DateTime   = \DateTime::createFromFormat('Ymd', $value);
        $errors     = \DateTime::getLastErrors();
        if ($DateTime === false || (is_array($errors) && ($errors['warning_count'] || $errors['error_count']))) {
            return $this->getOption(Shapefile::OPTION_DBF_NULLIFY_INVALID_DATES) ? null : $value;
        }
        if ($this->getOption(Shapefile::OPTION_DBF_RETURN_DATES_AS_OBJECTS)) {
            $DateTime->setTime(0, 0, 0);
            return $DateTime;
        }
        return $DateTime->format('Y-m-d');
    }

    /**
     * Decodes a logical value: "?" and blank (not initialised) values are null.
     */
    private static function decodeLogical(string $value): ?bool
    {
        if ($value === '') {
            return null;
        }
        if (strpos(Shapefile::DBF_VALUE_MASK_TRUE, $value) !== false) {
            return true;
        }
        if (strpos(Shapefile::DBF_VALUE_MASK_FALSE, $value) !== false) {
            return false;
        }
        return null;
    }


    /**
     * Reads an XY pair of coordinates and returns an associative array.
     *
     * @return  array{x: float, y: float}
     */
    private function readXY(): array
    {
        return [
            'x' => $this->readDoubleL(Shapefile::FILE_SHP),
            'y' => $this->readDoubleL(Shapefile::FILE_SHP),
        ];
    }

    /**
     * Reads a Z coordinate.
     *
     * @return  array{z?: float}
     */
    private function readZ(): array
    {
        $z = $this->readDoubleL(Shapefile::FILE_SHP);
        return $this->getOption(Shapefile::OPTION_SUPPRESS_Z) ? [] : ['z' => $z];
    }

    /**
     * Reads an M coordinate.
     *
     * @return  array{m?: float|false}
     */
    private function readM(): array
    {
        $m = $this->readDoubleL(Shapefile::FILE_SHP);
        return $this->getOption(Shapefile::OPTION_SUPPRESS_M) ? [] : ['m' => $this->parseM($m)];
    }


    /**
     * Parses an M coordinate according to the ESRI specs:
     * «Any floating point number smaller than –10^38 is considered by a shapefile reader to represent a "no data" value»
     */
    private function parseM(float $value): float|false
    {
        return ($value <= Shapefile::SHP_NO_DATA_THRESHOLD) ? false : $value;
    }


    /**
     * Reads an XY bounding box and returns an associative array.
     *
     * @return  array{xmin: float, xmax: float, ymin: float, ymax: float}
     */
    private function readXYBoundingBox(): array
    {
        // Variables are used here because the order of the output array elements is different!
        $xmin = $this->readDoubleL(Shapefile::FILE_SHP);
        $ymin = $this->readDoubleL(Shapefile::FILE_SHP);
        $xmax = $this->readDoubleL(Shapefile::FILE_SHP);
        $ymax = $this->readDoubleL(Shapefile::FILE_SHP);
        return [
            'xmin'  => $xmin,
            'xmax'  => $xmax,
            'ymin'  => $ymin,
            'ymax'  => $ymax,
        ];
    }

    /**
     * Reads a Z range and returns an associative array.
     * If flag OPTION_SUPPRESS_Z is set, an empty array will be returned.
     *
     * @return  array{zmin?: float, zmax?: float}
     */
    private function readZRange(): array
    {
        $values = [
            'zmin'  => $this->readDoubleL(Shapefile::FILE_SHP),
            'zmax'  => $this->readDoubleL(Shapefile::FILE_SHP),
        ];
        return $this->getOption(Shapefile::OPTION_SUPPRESS_Z) ? [] : $values;
    }

    /**
     * Reads an M range and returns an associative array.
     * If flag OPTION_SUPPRESS_M is set, an empty array will be returned.
     *
     * @return  array{mmin?: float|false, mmax?: float|false}
     */
    private function readMRange(): array
    {
        $values = [
            'mmin'  => $this->parseM($this->readDoubleL(Shapefile::FILE_SHP)),
            'mmax'  => $this->parseM($this->readDoubleL(Shapefile::FILE_SHP)),
        ];
        return $this->getOption(Shapefile::OPTION_SUPPRESS_M) ? [] : $values;
    }


    /**
     * Reads a Geometry of the given record shape type from the SHP file.
     *
     * @param   int     $shape_type     Record shape type.
     * @param   int     $record_end     Offset of the first byte after the record.
     */
    private function readGeometry(int $shape_type, int $record_end): Geometry
    {
        if ($shape_type === Shapefile::SHAPE_TYPE_NULL) {
            return $this->readNull();
        }
        $is_z = $shape_type > 10 && $shape_type < 20;
        $is_m = $shape_type > 10;
        return match ($shape_type % 10) {
            Shapefile::SHAPE_TYPE_POINT         => $this->createPoint($this->readPointData($is_z, $is_m, $record_end)),
            Shapefile::SHAPE_TYPE_MULTIPOINT    => $this->createMultiPoint($this->readMultiPointData($is_z, $is_m, $record_end)),
            Shapefile::SHAPE_TYPE_POLYLINE      => $this->createLinestring($this->readPolyLineData($is_z, $is_m, $record_end)),
            default                             => $this->createPolygon($this->readPolyLineData($is_z, $is_m, $record_end)),
        };
    }

    /**
     * Reads Point, PointM or PointZ coordinates from the SHP file.
     *
     * @return  array<string, float|false>
     */
    private function readPointData(bool $is_z, bool $is_m, int $record_end): array
    {
        $data = $this->readXY() + ($is_z ? $this->readZ() : []);
        if ($is_m) {
            $data += $this->hasMeasures($record_end) ? $this->readM() : $this->noDataM();
        }
        return $data;
    }

    /**
     * Checks whether the current record still contains the M part.
     * In Z shapes (PointZ, MultiPointZ, PolyLineZ, PolygonZ) the M part is optional and some
     * writers, GDAL included, omit it: the record content length is the only way to know.
     */
    private function hasMeasures(int $record_end): bool
    {
        return $this->getFilePointer(Shapefile::FILE_SHP) < $record_end;
    }

    /**
     * Returns an M coordinate representing "no data" (or nothing if OPTION_SUPPRESS_M is set).
     *
     * @return  array{m?: false}
     */
    private function noDataM(): array
    {
        return $this->getOption(Shapefile::OPTION_SUPPRESS_M) ? [] : ['m' => false];
    }

    /**
     * Reads the M range and the M array of a multi-point shape, or fills them with "no data"
     * when the record does not contain them.
     *
     * @param   array<string, float|false>          $bbox
     * @param   list<array<string, float|false>>    $points
     */
    private function readMeasures(array &$bbox, array &$points, int $record_end): void
    {
        $has_measures = $this->hasMeasures($record_end);
        $bbox += $has_measures ? $this->readMRange() : ($this->getOption(Shapefile::OPTION_SUPPRESS_M) ? [] : ['mmin' => false, 'mmax' => false]);
        foreach ($points as $i => $point) {
            $points[$i] = $point + ($has_measures ? $this->readM() : $this->noDataM());
        }
    }

    /**
     * Returns an empty Geometry depending on the base type of the Shapefile.
     */
    private function readNull(): Geometry
    {
        $multipart = (bool) $this->getOption(Shapefile::OPTION_FORCE_MULTIPART_GEOMETRIES);
        return match ($this->getBasetype()) {
            Shapefile::SHAPE_TYPE_POINT         => new Point(),
            Shapefile::SHAPE_TYPE_MULTIPOINT    => new MultiPoint(),
            Shapefile::SHAPE_TYPE_POLYLINE      => $multipart ? new MultiLinestring() : new Linestring(),
            Shapefile::SHAPE_TYPE_POLYGON       => $multipart ? new MultiPolygon() : new Polygon(),
            default                             => throw new ShapefileException(Shapefile::ERR_SHP_TYPE_NOT_SUPPORTED, (string) $this->getBasetype()),
        };
    }


    /**
     * Helper method to create the actual Point Geometry using data read from SHP file.
     *
     * @param   array<string, float|false>  $data   Array with "x", "y" and optional "z" and "m" values.
     */
    private function createPoint(array $data): Point
    {
        $Geometry = new Point();
        $Geometry->initFromArray($data);
        return $Geometry;
    }


    /**
     * Reads MultiPoint, MultiPointM or MultiPointZ data from the SHP file.
     *
     * @param   bool    $is_z
     * @param   bool    $is_m
     * @param   int     $record_end     Offset of the first byte after the record.
     *
     * @return  array{bbox: array<string, float|false>, geometry: array{numpoints: int, points: list<array<string, float|false>>}}
     */
    private function readMultiPointData(bool $is_z, bool $is_m, int $record_end): array
    {
        // Header
        $bbox       = $this->readXYBoundingBox();
        $numpoints  = $this->readInt32L(Shapefile::FILE_SHP);
        // Points
        $points = [];
        for ($i = 0; $i < $numpoints; ++$i) {
            $points[] = $this->readXY();
        }

        if ($is_z) {
            // Z Range and Array
            $bbox += $this->readZRange();
            foreach ($points as $i => $point) {
                $points[$i] = $point + $this->readZ();
            }
        }
        if ($is_m) {
            // M Range and Array (optional in Z shapes)
            $this->readMeasures($bbox, $points, $record_end);
        }

        return [
            'bbox'      => $bbox,
            'geometry'  => [
                'numpoints' => $numpoints,
                'points'    => $points,
            ],
        ];
    }

    /**
     * Helper method to create the actual MultiPoint Geometry using data read from SHP file.
     *
     * @param   array{bbox: array<string, float|false>, geometry: array{numpoints: int, points: list<array<string, float|false>>}}  $data
     */
    private function createMultiPoint(array $data): MultiPoint
    {
        $Geometry = new MultiPoint();
        $Geometry->initFromArray($data['geometry']);
        if (!$this->getOption(Shapefile::OPTION_IGNORE_GEOMETRIES_BBOXES)) {
            $Geometry->setCustomBoundingBox($data['bbox']);
        }
        return $Geometry;
    }


    /**
     * Reads PolyLine or Polygon data (and their M and Z variants) from the SHP file.
     *
     * @param   bool    $is_z
     * @param   bool    $is_m
     * @param   int     $record_end     Offset of the first byte after the record.
     *
     * @return  array{bbox: array<string, float|false>, geometry: array{numparts: int, parts: list<array{numpoints: int, points: list<array<string, float|false>>}>}}
     */
    private function readPolyLineData(bool $is_z, bool $is_m, int $record_end): array
    {
        // Header
        $bbox       = $this->readXYBoundingBox();
        $numparts   = $this->readInt32L(Shapefile::FILE_SHP);
        $tot_points = $this->readInt32L(Shapefile::FILE_SHP);
        // Parts
        $parts_first_index = [];
        for ($i = 0; $i < $numparts; ++$i) {
            $parts_first_index[$i] = $this->readInt32L(Shapefile::FILE_SHP);
        }
        // Points (flat list, split into parts at the end)
        $points = [];
        for ($i = 0; $i < $tot_points; ++$i) {
            $points[] = $this->readXY();
        }

        if ($is_z) {
            // Z Range and Array
            $bbox += $this->readZRange();
            foreach ($points as $i => $point) {
                $points[$i] = $point + $this->readZ();
            }
        }
        if ($is_m) {
            // M Range and Array (optional in Z shapes)
            $this->readMeasures($bbox, $points, $record_end);
        }

        $parts = [];
        for ($i = 0; $i < $numparts; ++$i) {
            $first  = $parts_first_index[$i];
            $last   = $parts_first_index[$i + 1] ?? $tot_points;
            $part_points = array_slice($points, $first, max(0, $last - $first));
            $parts[] = [
                'numpoints' => count($part_points),
                'points'    => $part_points,
            ];
        }

        return [
            'bbox'      => $bbox,
            'geometry'  => [
                'numparts'  => $numparts,
                'parts'     => $parts,
            ],
        ];
    }

    /**
     * Helper method to create the actual Linestring Geometry using data read from SHP file.
     * If OPTION_FORCE_MULTIPART_GEOMETRIES is set, a MultiLinestring is returned instead.
     *
     * @param   array{bbox: array<string, float|false>, geometry: array{numparts: int, parts: list<array{numpoints: int, points: list<array<string, float|false>>}>}}  $data
     */
    private function createLinestring(array $data): Linestring|MultiLinestring
    {
        if (!$this->getOption(Shapefile::OPTION_FORCE_MULTIPART_GEOMETRIES) && $data['geometry']['numparts'] == 1) {
            $Geometry = new Linestring();
            $Geometry->initFromArray($data['geometry']['parts'][0]);
        } else {
            $Geometry = new MultiLinestring();
            $Geometry->initFromArray($data['geometry']);
        }
        if (!$this->getOption(Shapefile::OPTION_IGNORE_GEOMETRIES_BBOXES)) {
            $Geometry->setCustomBoundingBox($data['bbox']);
        }
        return $Geometry;
    }


    /**
     * Helper method to create the actual Polygon Geometry using data read from SHP file.
     * If OPTION_FORCE_MULTIPART_GEOMETRIES is set, a MultiPolygon is returned instead.
     *
     * Rings are grouped into polygons by orientation: every ring having the same orientation
     * as the first one (clockwise in compliant files) starts a new polygon, the others are holes.
     *
     * @param   array{bbox: array<string, float|false>, geometry: array{numparts: int, parts: list<array{numpoints: int, points: list<array<string, float|false>>}>}}  $data
     */
    private function createPolygon(array $data): Polygon|MultiPolygon
    {
        $closed_rings       = $this->getOptionInt(Shapefile::OPTION_POLYGON_CLOSED_RINGS_ACTION);
        $output_orientation = $this->getOptionInt(Shapefile::OPTION_POLYGON_OUTPUT_ORIENTATION);
        $MultiPolygon       = new MultiPolygon(null, $closed_rings, $output_orientation);
        $Polygon            = null;
        $temp_state         = null;
        foreach ($data['geometry']['parts'] as $part) {
            $Linestring = new Linestring();
            $Linestring->initFromArray($part);
            $is_clockwise = $Linestring->isClockwise();
            if ($Polygon === null && !$is_clockwise && !$this->getOption(Shapefile::OPTION_POLYGON_ORIENTATION_READING_AUTOSENSE)) {
                throw new ShapefileException(Shapefile::ERR_GEOM_POLYGON_WRONG_ORIENTATION);
            }
            if ($Polygon === null || $temp_state === $is_clockwise) {
                if ($Polygon !== null) {
                    $MultiPolygon->addPolygon($Polygon);
                }
                $Polygon    = new Polygon(null, $closed_rings, $output_orientation);
                $temp_state = $is_clockwise;
            }
            $Polygon->addRing($Linestring);
        }
        if ($Polygon !== null) {
            $MultiPolygon->addPolygon($Polygon);
        }

        $Geometry = (!$this->getOption(Shapefile::OPTION_FORCE_MULTIPART_GEOMETRIES) && $MultiPolygon->getNumPolygons() == 1) ? $MultiPolygon->getPolygon(0) : $MultiPolygon;
        if (!$this->getOption(Shapefile::OPTION_IGNORE_GEOMETRIES_BBOXES)) {
            $Geometry->setCustomBoundingBox($data['bbox']);
        }
        return $Geometry;
    }

    /**
     * Gets an integer option value.
     */
    private function getOptionInt(string $option): int
    {
        $value = $this->getOption($option);
        return is_numeric($value) ? (int) $value : 0;
    }
}
