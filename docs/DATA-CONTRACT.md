# Data contract

This document states what `offline-agency/php-shapefile` returns when it reads a shapefile, what it writes, and
how it reports unreadable or incomplete input. Every rule links to the tests that enforce it. Defect numbers
(D1–D18) refer to `tests/Regression/DefectRegressionTest.php`. Each defect test fails on upstream 3.4.1 and passes
on this fork.

The interoperability reference is GDAL 3.13.3 "Iowa City" (Docker image
`ghcr.io/osgeo/gdal@sha256:64250faf833c06d4b21afce4c27190039ba7ab58d70f0eebc87cf77d929c0b40`,
tag `ubuntu-small-3.13.3`):

- GDAL-written files read by PHP: `tests/Interop/GdalToPhpTest.php`, with the fixtures in `tests/Fixtures/gdal`.
- PHP-written files read by GDAL: `tests/Interop/PhpToGdalTest.php`.

The expected values come from hand-written sources (`tests/Fixtures/sources/*.csv`) and from
`tests/Fixtures/expected.php`. They do not come from the output of either implementation.

## Coordinates and tolerance

Coordinates are IEEE 754 doubles, stored little-endian and read back bit for bit. The tests compare coordinates
with the tolerance `|a − b| ≤ 1e-9 × max(1, |a|)`. That tolerance only absorbs the decimal formatting of WKT text:
every comparison made so far, in both directions, has been exact.

## Reading

### Records and iteration

- `ShapefileReader` is an `Iterator`. Keys are record numbers starting at **1**. Each value is a
  `Shapefile\Geometry\Geometry` that also carries the DBF attributes of the same record. `getData()` and
  `getDataArray()` return them.
- `fetchRecord()` returns the current record and advances. After the last record it returns `false`.
- `setCurrentRecord($n)` gives random access. It needs the SHX file: with `OPTION_IGNORE_FILE_SHX` the reader
  only reads sequentially, and `getTotRecords()` returns `Shapefile::UNKNOWN`.
- The reader keeps one record in memory at a time. Peak memory while iterating does not depend on the number of
  records: the measurement below gives 52,936 bytes for both 10,000 and 100,000 polygons. Run
  `composer benchmark` to repeat it.
- The reader keeps its files open until it is destroyed.

### Geometry classes

| Shape types | Class returned | With `OPTION_FORCE_MULTIPART_GEOMETRIES` |
| --- | --- | --- |
| Point, PointM, PointZ | `Point` | `Point` |
| MultiPoint, MultiPointM, MultiPointZ | `MultiPoint` | `MultiPoint` |
| PolyLine, PolyLineM, PolyLineZ | `Linestring` (one part) or `MultiLinestring` | `MultiLinestring` |
| Polygon, PolygonM, PolygonZ | `Polygon` (one outer ring) or `MultiPolygon` | `MultiPolygon` |

Polygon rings are grouped by orientation. A ring with the same orientation as the first ring starts a new
polygon. A ring with the opposite orientation is a hole of the current polygon. As a result, a record holding a
shell with a hole plus a disjoint shell becomes a `MultiPolygon` of two polygons. The ESRI specification stores
outer rings clockwise. Output rings are **counterclockwise** by default, following the OGC and GeoJSON
convention (`OPTION_POLYGON_OUTPUT_ORIENTATION`). Tests: `GdalToPhpTest` (polygons), `GeometryCollectionTest`.

### Z and M

- Z shape types always expose a Z value and an M value. M shape types expose an M value.
- In Z shape types the M part of a record is optional. GDAL, for example, omits it. A missing M is returned as
  `false`, which means "no data" (D13). Before the fork, reading such a file failed.
- An M value below −10³⁸ is also "no data" (`false`).
- `OPTION_SUPPRESS_Z` and `OPTION_SUPPRESS_M` drop a dimension from the returned geometries.
- WKT output names the dimensions: `POINT(1 2)`, `POINTZ(1 2 3)`, `POINTM(1 2 4)`, `POINTZM(1 2 3 4)`. A "no data"
  M is printed as 0. GeoJSON output uses the standard types for 2D and Z geometries. Geometries with M use
  non-standard types such as `PointM` and `LineStringM`. This is the upstream behaviour, and it is unchanged.
- WKT input accepts the OGC, ISO and compact forms: `POINT Z (…)`, `POINTZ(…)` and `POINT ZM (…)`. A coordinate
  count without a marker also works: 3 values mean XYZ, 4 values mean XYZM. EWKT `SRID=…;` prefixes are not
  supported and raise `ERR_INPUT_WKT_NOT_VALID`. Test: `GeometryPointTest`.

### Null shapes, empty layers and deleted rows

- A null shape (type 0) becomes an *empty* geometry of the layer's class. `isEmpty()` returns `true`,
  `getWKT()` returns for example `POLYGON EMPTY`, `getGeoJSON()` returns `null` and `getBoundingBox()` returns
  `null`. The record keeps its DBF attributes, and the next records stay aligned. Tests:
  `GdalToPhpTest` (null shape between two records), `WriterReaderRoundTripTest`.
- An empty layer (100-byte SHP and SHX) has `getTotRecords() === 0`. Iteration yields nothing, and
  `getBoundingBox()` returns `null`.
- A row marked deleted in the DBF (`*`) is **returned**, and `isDeleted()` is `true` for it. Record numbers and
  attribute alignment do not change. GDAL hides deleted rows: to see the layer the way GDAL does, skip
  geometries where `isDeleted()` is true. Tests: `GdalToPhpTest` (deleted), `PhpToGdalTest` (deleted).

### DBF values

| DBF type | Returned value | NULL or invalid |
| --- | --- | --- |
| `C` character | trimmed string, converted to UTF-8 | `''` (the DBF format has no NULL text) |
| `N` numeric, `F` float | trimmed string as stored, for example `"3.2500"`; the reader does not cast | `null` when the field is all `*`, which is how shapelib and GDAL write NULL (D8); `''` when blank |
| `D` date | `"Y-m-d"` string, or a `DateTime` with `OPTION_DBF_RETURN_DATES_AS_OBJECTS` | `null` (`OPTION_DBF_NULLIFY_INVALID_DATES`, enabled by default) |
| `L` logical | `true` (`TtYy1`) or `false` (`FfNn0`) | `null` for `?`, for a blank value (D18) and for any other character |
| `M` memo | string read from the DBT file, converted to UTF-8 | `''` |

- Field names are upper case by default (`OPTION_DBF_FORCE_ALL_CAPS`). `getData()` returns `null` for an existing
  field whose value is NULL (D2). For a field that does not exist, it throws `ERR_INPUT_FIELD_NOT_FOUND`.
- A memo is read up to its terminator, and its charset is converted once for the whole value. A multi-byte
  character that spans two DBT blocks therefore stays intact (D11). A memo with a single terminator keeps its
  last character (D12).

### Text encoding

- The reader passes the `.cpg` content to `iconv` as the source charset. Without a `.cpg` the charset is
  `ISO-8859-1`, which matches what GDAL writes by default. The DBF language-driver byte (LDID) is ignored.
- Charsets that work: `UTF-8`, `ISO-8859-1`, `CP1252`, `WINDOWS-1252`. Tests: `GdalToPhpTest` (UTF-8, CP1252 and
  ISO-8859-1 layers).
- **Known limitation:** numeric code pages written by some ESRI tools, such as `1252`, are not mapped to an iconv
  name. Reading text from such a layer raises `ERR_DBF_CHARSET_CONVERSION`, with the charset as details. The same
  applies to any name the platform's iconv rejects, for example `UTF8` without the hyphen on macOS. Workaround:
  read with `OPTION_DBF_CONVERT_TO_UTF8 => false` and convert the strings yourself.
- `OPTION_DBF_CONVERT_TO_UTF8 => false` returns the raw bytes.

## Writing

- Set the shape type before writing the first record. A geometry must match the layer's dimensions. Z shape types
  expect XYZM geometries: with `OPTION_SUPPRESS_M` you can write XYZ geometries, and the optional M part is then
  **omitted**, as shapelib and GDAL do. GDAL reads such a layer as `PointZ` or `PolygonZ` (D15). Before the fork it
  was written with M = 0, and GDAL read it as ZM.
- Polygons are written with clockwise outer rings and closed rings, as the ESRI specification requires. The writer
  applies this to the `Polygon` or `MultiPolygon` object you pass, so the object changes after the call.
- **Text is written as given:** the writer does not transcode. `setCharset()` only declares the charset in the
  `.cpg` file. Pass strings that are already in that charset, for example UTF-8 strings with `setCharset('UTF-8')`.
  Without `setCharset()` no `.cpg` is written (unless `OPTION_CPG_ENABLE_FOR_DEFAULT_CHARSET` is set), and readers
  assume ISO-8859-1. Test: `PhpToGdalTest` (UTF-8, ISO-8859-1 and CP1252 read by GDAL).
- Field widths count bytes. A `C` value longer than its field is truncated. When the charset is UTF-8, truncation
  never splits a character (D9). A `C` field holds up to 254 bytes, or 255 with `OPTION_DBF_ALLOW_FIELD_SIZE_255`.
- A numeric value wider than its field raises `ERR_INPUT_NUMERIC_VALUE_OVERFLOW`, with details such as
  `value:1000.00 - size:(6.2)` (D4), and the record is not written. Numeric strings are truncated to the field's
  decimals, not rounded, and characters other than digits, `-` and `.` are dropped.
- NULL values are written as blanks in `C`, `N`, `F` and `D` fields (or with `OPTION_DBF_NULL_PADDING_CHAR`), as
  `?` in `L` fields, and as a blank pointer in memo fields. The empty string is NULL in logical fields (D16) and
  in memo fields (D17).
- Dates accept a `DateTimeInterface`, `"Y-m-d"` or `"Ymd"`. Other values are written as NULL by default.
- A record without a value for a defined field raises `ERR_GEOM_MISSING_FIELD`, unless
  `OPTION_ENFORCE_GEOMETRY_DATA_STRUCTURE` is false; the missing value is then written as NULL.
- The writer completes the files when it is destroyed. It writes headers, the DBF end-of-file marker, the PRJ and
  the CPG, then deletes empty sidecar files (`OPTION_DELETE_EMPTY_FILES`). It buffers `OPTION_BUFFERED_RECORDS`
  records (default 10) at a time; `flushBuffer()` writes them immediately. An empty layer gets valid 100-byte SHP and
  SHX files that GDAL opens (D14).
- Existing files raise `ERR_FILE_EXISTS` unless `OPTION_EXISTING_FILES_MODE` is `MODE_OVERWRITE` or `MODE_APPEND`.
- A failed write, such as a full disk, raises `ERR_FILE_WRITING`.

## Sidecar files and errors

Every error is a `Shapefile\ShapefileException`. `getErrorType()` returns one of the `Shapefile::ERR_*` constants,
`getMessage()` returns its message, and `getDetails()` adds context. No PHP warnings are emitted. The tests run
with every warning, notice and deprecation turned into a failure. Tests: `FilesAndErrorsTest`, D5–D7.

| File | Needed for | If missing | If truncated or corrupted |
| --- | --- | --- | --- |
| `.shp` | always | `ERR_FILE_EXISTS` (details: path) | header: `ERR_FILE_READING` when the reader opens; record: the earlier records are returned, then `ERR_FILE_READING` (details `SHP: expected N bytes at offset O, got G`) (D5) |
| `.shx` | record count, random access | `ERR_FILE_EXISTS`; use `OPTION_IGNORE_FILE_SHX` to read sequentially | `ERR_FILE_READING` when the reader opens (details `SHX: size of N bytes is not …`) (D6) |
| `.dbf` | attributes | `ERR_FILE_EXISTS`; use `OPTION_IGNORE_FILE_DBF` for geometries only | header: `ERR_FILE_READING` (D7); records: `ERR_DBF_EOF_REACHED` at the first missing record; record count different from the SHX: `ERR_DBF_MISMATCHED_FILE`; header without terminator: `ERR_DBF_FILE_NOT_VALID` |
| `.dbt` | memo fields | `ERR_FILE_MISSING` (details `DBT`), or ignore the field with `OPTION_DBF_IGNORED_FIELDS` | `ERR_DBT_EOF_REACHED` |
| `.prj` | optional | `getPRJ()` returns `null` | returned as stored |
| `.cpg` | optional | the charset is `ISO-8859-1` | unknown charset: `ERR_DBF_CHARSET_CONVERSION` on the first text value |

Other errors while reading:

- A record whose shape type differs from the header: `ERR_SHP_WRONG_RECORD_TYPE`.
- An unsupported shape type: `ERR_SHP_TYPE_NOT_SUPPORTED`.
- A counterclockwise first ring with `OPTION_POLYGON_ORIENTATION_READING_AUTOSENSE => false`:
  `ERR_GEOM_POLYGON_WRONG_ORIENTATION`.

## Performance

`composer benchmark` writes polygon layers with a deterministic generator (6 vertices per ring, a hole every third
record, three DBF fields), then reads each layer record by record. On PHP 8.5.13 on macOS (Apple silicon laptop,
2026-12-09):

| Records | SHP + DBF size | Read time | Records per second | Peak memory while iterating |
| --- | --- | --- | --- | --- |
| 10,000 | 1.8 MB + 0.5 MB | 0.35–0.39 s | 25,000–28,000 | 52,936 bytes |
| 100,000 | 18.0 MB + 5.4 MB | 5.7–8.2 s | 12,000–17,500 | 52,936 bytes |

The first layer read in a process also loads the classes: its peak memory is 323,672 bytes, whatever the size.
Runtime varies by about ±20% between runs on this machine. Peak memory is the stable measurement.
