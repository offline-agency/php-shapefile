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
