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
