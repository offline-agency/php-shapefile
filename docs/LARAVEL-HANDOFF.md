# Handoff to the Laravel adapter (offline-agency/laravel-shapefile)

## Core package status

| | |
| --- | --- |
| Package | `offline-agency/php-shapefile` |
| Version | **4.0.0, not released yet.** The release job publishes it when the fork is merged into `main` (see [the release policy](RELEASE-POLICY.md)). Until then, use the branch or commit below. |
| Proposed constraint for the adapter | `"offline-agency/php-shapefile": "^4.0"` (only after 4.0.0 is published) |
| Tested PHP | 8.4, 8.5 and 8.6 (`"php": "^8.4"`) |
| Runtime dependencies | `ext-iconv` only; no framework, GDAL is test-only |
| Conflicts with | `gasparesganga/php-shapefile` (any version) |

## Classes (PSR-4 `Shapefile\` → `src/Shapefile/`)

| Class | Role |
| --- | --- |
| `Shapefile\ShapefileReader` | Reads a layer; `Iterator<int, Geometry>` with 1-based keys |
| `Shapefile\ShapefileWriter` | Writes a layer |
| `Shapefile\ShapefileException` | The only exception type the library throws; `getErrorType()` returns a `Shapefile::ERR_*` constant |
| `Shapefile\Shapefile` | Constants: shape types, options, errors |
| `Shapefile\Geometry\Geometry` | Abstract base: WKT, GeoJSON, array, data, deleted flag |
| `Shapefile\Geometry\Point`, `MultiPoint`, `Linestring`, `MultiLinestring`, `Polygon`, `MultiPolygon` | Concrete geometries |
| `Shapefile\Geometry\GeometryCollection` | Abstract base of the multi-geometries |
| `Shapefile\ShapefileAutoloader` | Only for installations without Composer; not needed in Laravel |

## Reader example

The script below writes a fixture, then reads it the way the adapter should. Run it from the root of a Composer
project that requires the core package.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Shapefile\Geometry\Polygon;
use Shapefile\Shapefile;
use Shapefile\ShapefileException;
use Shapefile\ShapefileReader;
use Shapefile\ShapefileWriter;

// 1. Generate a fixture: two parcels and a NULL geometry between them, plus a deleted row.
$path = __DIR__ . '/parcels.shp';
$writer = new ShapefileWriter($path, [Shapefile::OPTION_EXISTING_FILES_MODE => Shapefile::MODE_OVERWRITE]);
$writer->setShapeType(Shapefile::SHAPE_TYPE_POLYGON);
$writer->setCharset('UTF-8');
$writer->setPRJ('GEOGCS["GCS_WGS_1984",DATUM["D_WGS_1984",SPHEROID["WGS_1984",6378137.0,298.257223563]],PRIMEM["Greenwich",0.0],UNIT["Degree",0.0174532925199433]]');
$writer->addNumericField('ID', 9, 0);
$writer->addCharField('OWNER', 30);
$writer->writeRecord((new Polygon())->initFromWKT('POLYGON((0 0, 10 0, 10 10, 0 10, 0 0))')->setDataArray(['ID' => 1, 'OWNER' => 'Comune di Città']));
$writer->writeRecord((new Polygon())->setDataArray(['ID' => 2, 'OWNER' => 'no geometry']));
$writer->writeRecord((new Polygon())->initFromWKT('POLYGON((20 0, 30 0, 30 10, 20 0))')->setDataArray(['ID' => 3, 'OWNER' => 'deleted'])->setFlagDeleted(true));
$writer = null; // the files are complete only once the writer is destroyed

// 2. Read it record by record. Only the current record is in memory.
/** @return \Generator<int, array{geometry: ?string, attributes: array<string, mixed>}> */
function readLayer(string $shp): \Generator
{
    $reader = new ShapefileReader($shp, [Shapefile::OPTION_DBF_RETURN_DATES_AS_OBJECTS => true]);
    try {
        foreach ($reader as $number => $geometry) {
            if ($geometry->isDeleted()) {
                continue; // GDAL hides deleted rows too
            }
            yield $number => [
                'geometry' => $geometry->isEmpty() ? null : $geometry->getWKT(),
                'attributes' => $geometry->getDataArray(),
            ];
        }
    } finally {
        $reader = null; // releases the file handles
    }
}

try {
    foreach (readLayer($path) as $number => $record) {
        echo $number, ' ', $record['geometry'] ?? 'NULL', ' ', json_encode($record['attributes'], JSON_UNESCAPED_UNICODE), "\n";
    }
} catch (ShapefileException $e) {
    // For example ERR_FILE_EXISTS (missing .shp/.shx/.dbf), ERR_FILE_READING (truncated file).
    echo $e->getErrorType(), ': ', $e->getMessage(), ' [', $e->getDetails(), "]\n";
}

// 3. Incomplete input: remove the .shx sidecar.
unlink(__DIR__ . '/parcels.shx');
try {
    new ShapefileReader($path);
} catch (ShapefileException $e) {
    echo $e->getErrorType(), ' [', basename($e->getDetails()), "]\n";
}
```

Expected output:

```text
1 POLYGON((0 0, 10 0, 10 10, 0 10, 0 0)) {"ID":"1","OWNER":"Comune di Città"}
2 NULL {"ID":"2","OWNER":"no geometry"}
ERR_FILE_EXISTS [parcels.shx]
```

## Iteration and resource lifetime

- `new ShapefileReader($path)` opens `.shp`, `.shx` and `.dbf`, plus `.dbt`, `.prj` and `.cpg` when present. It
  reads the headers immediately and keeps the handles open **until the object is destroyed**. In queued jobs,
  set the reader to `null` when you are done; do not store it on long-lived services.
- Iteration reads one record per step. Memory stays flat: 52,936 bytes at both 10,000 and 100,000 records (see
  [the data contract](DATA-CONTRACT.md#performance)). `foreach` calls `rewind()`, so it starts again from record
  1 each time.
- Keys are record numbers starting at 1. Deleted DBF rows are returned with `isDeleted() === true`, and null
  shapes are returned as empty geometries. Neither shifts the attributes of the following records.
- The writer completes its files in its destructor. A Laravel upload handler must therefore drop **every**
  reference to the writer (`$writer = null`) before it moves or reads the files. Exceptions or closures that
  captured the writer count as references.

## Sidecar files

| File | Required | Notes |
| --- | --- | --- |
| `.shp` | yes | geometries |
| `.shx` | yes, unless `OPTION_IGNORE_FILE_SHX` | record index; without it, only sequential reading works and the record count is unknown |
| `.dbf` | yes, unless `OPTION_IGNORE_FILE_DBF` | attributes |
| `.dbt` | only with memo fields | otherwise `ERR_FILE_MISSING` with `DBT` as details |
| `.prj` | no | `getPRJ()` returns the WKT, or `null` |
| `.cpg` | no | text charset; `ISO-8859-1` when absent |

An upload should accept the files with matching base names. All file names are derived from the `.shp` path,
and the reader also accepts an array of paths or stream resources:
`['shp' => …, 'shx' => …, 'dbf' => …]`.

## Exceptions for unreadable or incomplete input

| Condition | `getErrorType()` | `getDetails()` |
| --- | --- | --- |
| `.shp`, `.shx` or `.dbf` missing or unreadable | `ERR_FILE_EXISTS` | path |
| `.dbt` missing for a memo field | `ERR_FILE_MISSING` | `DBT` |
| file list without `shp`, `shx` or `dbf` | `ERR_FILE_MISSING` | `SHP`, `SHX` or `DBF` |
| truncated SHP header or record, DBF header | `ERR_FILE_READING` | `SHP: expected N bytes at offset O, got G (…)` |
| SHX size inconsistent | `ERR_FILE_READING` | `SHX: size of N bytes is not …` |
| DBF with fewer records than the SHX | `ERR_DBF_EOF_REACHED` | |
| DBF record count different from the SHX | `ERR_DBF_MISMATCHED_FILE` | |
| DBF header corrupted | `ERR_DBF_FILE_NOT_VALID` or `ERR_DBF_FIELD_TYPE_NOT_VALID` | field type |
| truncated DBT | `ERR_DBT_EOF_REACHED` | |
| unknown `.cpg` charset (for example `1252`) | `ERR_DBF_CHARSET_CONVERSION` | charset |
| record type different from the header, or an unsupported type | `ERR_SHP_WRONG_RECORD_TYPE`, `ERR_SHP_TYPE_NOT_SUPPORTED` | type |

A truncated record raises its error during iteration, after the earlier records have been yielded. Catch
`ShapefileException` around the whole loop, not only around the constructor.

## Local consumer pinned to the fork (until 4.0.0 is published)

```json
{
    "repositories": [
        {"type": "vcs", "url": "/path/to/php-shapefile"}
    ],
    "require": {
        "offline-agency/php-shapefile": "dev-feat/oa-fork#<commit SHA from the handoff report>"
    }
}
```

After 4.0.0 is published, remove the repository entry and require `"offline-agency/php-shapefile": "^4.0"`.
