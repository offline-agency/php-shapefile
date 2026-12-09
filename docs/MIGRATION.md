# Migrating from gasparesganga/php-shapefile 3.4.1

`offline-agency/php-shapefile` 1.0.0 is a drop-in replacement for upstream 3.4.1 at the source level:

- The namespace (`Shapefile\…`), class names, public methods, constructor options and `Shapefile::ERR_*`
  constants are unchanged.
- WKT and GeoJSON input and output are unchanged.

Its version numbers start again at 1.0.0 and do not continue the upstream ones. Compared with upstream 3.4.1 it requires PHP 8.4 and changes some behaviours, all listed below.

## Replace the package

```shell
composer remove gasparesganga/php-shapefile --no-update
composer require offline-agency/php-shapefile
```

Expected result: Composer removes `gasparesganga/php-shapefile` and installs `offline-agency/php-shapefile`.

The fork declares `"conflict": {"gasparesganga/php-shapefile": "*"}`, because both packages define the same
classes. These are the solver results verified with Composer 2.11.2:

| Situation | Result |
| --- | --- |
| `require` both packages | fails: "offline-agency/php-shapefile 1.0.0 conflicts with gasparesganga/php-shapefile v3.4.1" (exit 2) |
| `composer require offline-agency/php-shapefile` while upstream is installed | fails, and Composer restores `composer.json` and `composer.lock` (exit 2) |
| `composer remove gasparesganga/php-shapefile --no-update`, then `composer require offline-agency/php-shapefile` | succeeds |

The fork does not declare `replace`. A `replace` would tell Composer that the fork *is* upstream 3.4.1, and it is
not: the behaviours below differ. If a dependency of your project requires `gasparesganga/php-shapefile`, that
dependency must move to the fork first, or you must stay on upstream.

## Breaking changes

| Area | upstream 3.4.1 | 1.0.0 |
| --- | --- | --- |
| PHP | `>=5.4` | `^8.4` (tested on 8.4, 8.5 and 8.6) |
| Package name | `gasparesganga/php-shapefile` | `offline-agency/php-shapefile`, conflicts with upstream |
| `VERSION` file | present | removed: the version comes from Git tags and Composer |
| Writing Z shapes with `OPTION_SUPPRESS_M` | M part written as 0 | M part omitted, as GDAL and shapelib do; readers see XYZ (D15) |
| Logical field written with `''` | `T` (true) | `?` (NULL) (D16) |
| Memo field written with `''` | pointed to the *next* record's memo, and misaligned the DBT | blank pointer, read back as `''` (D17) |
| Blank logical field read | `true` | `null` (D18) |
| Numeric field read as all `*` (NULL written by GDAL and shapelib) | `"**********"` | `null` (D8) |
| Z record without an M part read (written by GDAL) | `TypeError` | M is `false`, meaning "no data" (D13) |

## Errors that changed type

These conditions now raise a `Shapefile\ShapefileException`. Code that caught PHP errors for them needs updating.

| Condition | upstream 3.4.1 | 1.0.0 |
| --- | --- | --- |
| Truncated SHP record or DBF header | `TypeError` from `current()` | `ERR_FILE_READING`, with the file, offset and byte counts as details (D5, D7) |
| SHX size that is not a header plus whole records | silently ignored | `ERR_FILE_READING` (D6) |
| WKT without parentheses | `Error: Undefined constant` | `ERR_INPUT_WKT_NOT_VALID` (D3) |
| Malformed GeoJSON coordinates | `TypeError` | `ERR_INPUT_GEOJSON_NOT_VALID` (D10) |
| Numeric overflow of a non-string value | PHP warning "Undefined variable $intpart" | `ERR_INPUT_NUMERIC_VALUE_OVERFLOW` (D4) |
| `getData()` on a field whose value is NULL | `ERR_INPUT_FIELD_NOT_FOUND` | returns `null` (D2) |

## Other fixes and additions

- Behaviour of the classes on PHP 8.4 and later:
  - They load without "implicitly nullable" deprecations (D1).
  - The library emits no PHP warnings: failed `fopen()`, `fwrite()` and `iconv()` calls are reported only as
    exceptions.
- Writing:
  - Text is truncated on a UTF-8 character boundary when the charset is UTF-8 (D9).
  - An empty layer gets a valid file length in the SHP and SHX headers, so GDAL opens it (D14).
  - Date fields also accept `DateTimeInterface` values.
- Reading:
  - Memos are converted to UTF-8 as a whole, so a character spanning two DBT blocks stays intact (D11).
  - A memo ending with a single terminator keeps its last character (D12).
  - `ERR_DBF_CHARSET_CONVERSION` names the charset in its details.
  - When collection bounding boxes are merged, an M "no data" value no longer replaces a real M range.

## For code that extends the library classes

- Properties are now typed and private.
- Public and protected method signatures keep their upstream form, with PHPDoc types only, so subclasses still
  compile. Check any override of a protected helper that changed for the defect fixes:
  - `Geometry::wktExtractData()`
  - `Geometry::geojsonParseCoordinates()`
  - `Shapefile::readData()`
  - `Shapefile::writeData()`
- `Shapefile::isBigEndianMachine()` is deprecated, because doubles are packed little-endian explicitly. It is
  kept for subclasses.
- New public static methods are marked `@internal` and are not part of the API:
  - `Shapefile::mergeBoundingBoxes()`
  - `Shapefile::withoutWarnings()`
  - `Polygon::checkOrientation()`, `Polygon::applyOrientation()`, `Polygon::prepareRing()`

## Not included

The upstream `master` branch has unreleased 4.0.0-dev work, for example a `File\FileInterface` abstraction. The
fork does not include it: it was never released, and it removes the `#[\ReturnTypeWillChange]` attributes that
keep `ShapefileReader` free of deprecations on PHP 8.1 and later. The fork's 4.0.0 and a future upstream 4.0.0
are different packages.
