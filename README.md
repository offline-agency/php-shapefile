# PHP Shapefile

[![CI status of offline-agency/php-shapefile](https://github.com/offline-agency/php-shapefile/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/offline-agency/php-shapefile/actions/workflows/ci.yml?query=branch%3Amain)
[![Line coverage of offline-agency/php-shapefile](https://img.shields.io/endpoint?url=https%3A%2F%2Foffline-agency.github.io%2Fphp-shapefile%2Fcoverage%2Fbadge.json)](https://offline-agency.github.io/php-shapefile/coverage/)
[![Latest stable version of offline-agency/php-shapefile on Packagist](https://img.shields.io/packagist/v/offline-agency/php-shapefile)](https://packagist.org/packages/offline-agency/php-shapefile)
[![License of offline-agency/php-shapefile: MIT](https://img.shields.io/badge/license-MIT-blue)](https://github.com/offline-agency/php-shapefile/blob/main/LICENSE)

Status links without images: [CI runs on the main branch](https://github.com/offline-agency/php-shapefile/actions/workflows/ci.yml?query=branch%3Amain) ·
[coverage report of the main branch](https://offline-agency.github.io/php-shapefile/coverage/) ·
[package page on Packagist](https://packagist.org/packages/offline-agency/php-shapefile) ·
[MIT license text](https://github.com/offline-agency/php-shapefile/blob/main/LICENSE).

> Offline Agency versions start at **1.0.0**. See the [release policy](docs/RELEASE-POLICY.md) for the first tag and subsequent releases.

A PHP library to read and write ESRI Shapefiles (SHP, SHX, DBF, DBT, PRJ, CPG), with WKT and GeoJSON input and
output. It is a maintained fork of [gasparesganga/php-shapefile](https://github.com/gasparesganga/php-shapefile)
3.4.1 by Gaspare Sganga, with PHP 8.4+ support, fixes for reading and writing defects, and an interoperability
test suite against GDAL. It has no framework dependency.

## Supported versions

| PHP | Status |
| --- | --- |
| 8.4 | Supported, tested in CI |
| 8.5 | Supported, tested in CI (coverage gate runs here) |
| 8.6 | Supported, tested in CI |
| 8.3 and older | Not supported: use the upstream package 3.4.1 |

The only runtime requirement besides PHP is the `iconv` extension (enabled in standard PHP builds).

## Installation

Prerequisites: PHP 8.4 or later with `iconv`, and [Composer](https://getcomposer.org/) 2.

Once the first stable release is available on Packagist, install the 1.x series:

```shell
composer require offline-agency/php-shapefile:^1.0
```

To try the development branch in a separate Composer project before publication, use a GitHub account with read access:

```shell
composer config repositories.php-shapefile vcs https://github.com/offline-agency/php-shapefile
composer require offline-agency/php-shapefile:dev-main
```

Expected result: Composer installs `offline-agency/php-shapefile` and registers the `Shapefile\` namespace in
`vendor/autoload.php`. If your project requires `gasparesganga/php-shapefile`, Composer stops with a conflict:
see [Migrating from gasparesganga/php-shapefile](#migrating-from-gasparesgangaphp-shapefile).

## Documentation

Use the [documentation index](docs/README.md) to find the reading and writing examples, data contract, migration guide and release instructions.

## Examples

Both examples are complete scripts. Run them from your project root, the directory that contains `vendor/`.
CI runs these exact files in a clean Composer project and compares their output with the text shown here.

### Read the records of a shapefile

The script reads `fixtures/places.shp` with its sidecar files `places.shx` (index), `places.dbf` (attributes),
`places.prj` (WGS 84) and `places.cpg` (UTF-8). Copy the five files from
[the examples/fixtures directory](examples/fixtures) into `fixtures/` under your project root. GDAL 3.13.3 wrote
them.

<!-- example-file: examples/read-records.php -->
```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Shapefile\ShapefileReader;

// GDAL-written point layer: places.shp + .shx + .dbf (+ .prj, .cpg declaring UTF-8)
$reader = new ShapefileReader(__DIR__ . '/fixtures/places.shp');

printf("%d records, %s\n", $reader->getTotRecords(), $reader->getShapeType(Shapefile\Shapefile::FORMAT_STR));

foreach ($reader as $index => $geometry) {
    // One Geometry per record; its DBF attributes travel with it.
    printf("%d %s %s\n", $index, $geometry->getWKT(), json_encode($geometry->getData('NAME'), JSON_UNESCAPED_UNICODE));
}
```

Run it with `php read-records.php`. Expected output:

<!-- example-file: examples/read-records.expected.txt -->
```text
4 records, Point
1 POINT(12.4924 41.8902) "Città"
2 POINT(9.19 45.4642) ""
3 POINT(8.5417 47.3769) "Zürich"
4 POINT(-3.7038 40.4168) "Señor Ñandú €"
```

Each record is a `Shapefile\Geometry\Geometry`: `getWKT()`, `getGeoJSON()` and `getArray()` export it, and
`getData('NAME')` returns the DBF value of the same record. Text is converted to UTF-8 using the `.cpg` charset.

### Write points, then read them back

The script writes `stops.shp` with `stops.shx`, `stops.dbf` and `stops.cpg` into the system temporary
directory, reopens the dataset, checks the record count, the coordinates and the text value, and deletes the
files.

<!-- example-file: examples/write-and-verify.php -->
```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Shapefile\Geometry\Point;
use Shapefile\Shapefile;
use Shapefile\ShapefileReader;
use Shapefile\ShapefileWriter;

$path = sys_get_temp_dir() . '/stops-' . getmypid() . '.shp';

// 1. Write two points with a UTF-8 text field.
$writer = new ShapefileWriter($path, [Shapefile::OPTION_EXISTING_FILES_MODE => Shapefile::MODE_OVERWRITE]);
$writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
$writer->setCharset('UTF-8');           // declared in stops.cpg; text is written as given
$writer->addCharField('NAME', 20);
$writer->writeRecord((new Point(11.2558, 43.7696))->setData('NAME', 'Firenze SMN'));
$writer->writeRecord((new Point(12.3155, 45.4408))->setData('NAME', 'Venezia Santa Lucia'));
$writer = null;                         // closing the writer finalises the files

// 2. Reopen and check what was written.
$reader = new ShapefileReader($path);
$first = $reader->fetchRecord();

if ($reader->getTotRecords() !== 2
    || $first->getArray() !== ['x' => 11.2558, 'y' => 43.7696]
    || $first->getData('NAME') !== 'Firenze SMN'
) {
    throw new RuntimeException('Round trip failed');
}
printf("OK: %d records, first %s %s\n", $reader->getTotRecords(), $first->getWKT(), $first->getData('NAME'));

$reader = null;
foreach (['shp', 'shx', 'dbf', 'cpg'] as $extension) {
    unlink(substr($path, 0, -3) . $extension);
}
```

Run it with `php write-and-verify.php`. Expected output:

<!-- example-file: examples/write-and-verify.expected.txt -->
```text
OK: 2 records, first POINT(11.2558 43.7696) Firenze SMN
```

The writer completes the files when it is destroyed: set the variable to `null`, or let it go out of scope,
before reading them. Do not keep other references to it, such as an exception or closure that captured it.

## Data handling

[The data contract](docs/DATA-CONTRACT.md) documents, with tests for each rule:

- geometry types, Z and M dimensions, polygon rings and orientation, and the coordinate tolerance;
- DBF value types, NULLs, deleted rows, text encoding and `.cpg` charsets, and field width overflow;
- the sidecar files each operation requires, and the exception raised for missing, truncated or corrupted
  files.

## Migrating from gasparesganga/php-shapefile

1. Replace the package. Composer refuses to install both, because the fork declares a conflict with the upstream
   package:

   ```shell
   composer remove gasparesganga/php-shapefile --no-update
   composer require offline-agency/php-shapefile
   ```

2. Keep your code. Namespaces (`Shapefile\…`), class names, public methods, options and error constants are
   unchanged.
3. Check the changed behaviours listed in [the migration guide](docs/MIGRATION.md). Examples include
   PHP 8.4+, GDAL Z files without M values, NULL numbers written by GDAL, empty memos, and blank logical fields.

If another package you use requires `gasparesganga/php-shapefile`, the conflict also applies to it. The fork
does not declare `replace`, because its behaviour is not identical to 3.4.1.

## Development

```shell
composer install
composer test           # Pest 5, in parallel; GDAL interop tests need GDAL, see below
composer analyse        # PHPStan level 10
composer lint           # Laravel Pint, check mode
composer test:coverage  # needs pcov or Xdebug; fails below 100% line coverage
```

The interoperability tests run GDAL 3.13.3 in Docker:

```shell
eval "$(tests/bin/gdal-container.sh start)"   # exports GDAL_DOCKER_CONTAINER
composer test
tests/bin/gdal-container.sh stop
```

Every pull request must keep line coverage at 100% of the statements in `src/`. The CI `coverage` job compares
the covered and total statements reported by Clover, and fails if they differ.

## Release policy

CI publishes every release, starting with 1.0.0. [The release policy](docs/RELEASE-POLICY.md) explains how versions are computed from
Conventional Commits, when the release job runs, and how the first release 1.0.0 is created.

## License and credits

[MIT](https://github.com/offline-agency/php-shapefile/blob/main/LICENSE). Copyright Gaspare Sganga (original author, 2014–2023) and Offline Agency (fork maintainer, 2026).
The fork keeps the upstream history. [Fork notes](docs/FORK.md) record the fork point and the
differences.
