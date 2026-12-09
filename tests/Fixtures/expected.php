<?php

/**
 * Hand-written expectations for the GDAL-written fixtures, derived from the CSV sources in
 * tests/Fixtures/sources and from the documented GDAL Shapefile driver behaviour
 * (https://gdal.org/en/stable/drivers/vector/shapefile.html), not from the library output.
 *
 * Values are the PHP reader's documented representation (see docs/DATA-CONTRACT.md):
 *  - N/F fields: trimmed strings as stored ("3.2500"), null when the field is all asterisks;
 *  - D fields: "Y-m-d" strings, null for empty/invalid dates;
 *  - L fields: true/false, null for "?";
 *  - C fields: trimmed strings ("" for NULL, the DBF format has no NULL text).
 */

declare(strict_types=1);

$pointsFields = [
    'ID' => ['type' => 'N', 'size' => 9, 'decimals' => 0],      // GDAL: Integer without width => N(9,0)
    'NAME' => ['type' => 'C', 'size' => 20, 'decimals' => 0],   // String(20)
    'VALUE' => ['type' => 'N', 'size' => 12, 'decimals' => 4],  // Real(12.4)
    'DAY' => ['type' => 'D', 'size' => 8, 'decimals' => 0],     // Date
    'FLAG' => ['type' => 'L', 'size' => 1, 'decimals' => 0],    // Integer(Boolean)
];
$pointsRows = [
    ['ID' => '1', 'NAME' => 'Città', 'VALUE' => '3.2500', 'DAY' => '2024-02-29', 'FLAG' => true],
    ['ID' => '2', 'NAME' => '', 'VALUE' => null, 'DAY' => null, 'FLAG' => null],
    ['ID' => '3', 'NAME' => 'Zürich', 'VALUE' => '-7.5000', 'DAY' => '1999-12-31', 'FLAG' => false],
    ['ID' => '4', 'NAME' => 'Señor Ñandú €', 'VALUE' => '1234.5678', 'DAY' => '2000-01-01', 'FLAG' => true],
];
$wgs84 = 'GEOGCS["GCS_WGS_1984",DATUM["D_WGS_1984",SPHEROID["WGS_1984",6378137.0,298.257223563]],PRIMEM["Greenwich",0.0],UNIT["Degree",0.0174532925199433]]';
$idOnly = ['ID' => ['type' => 'N', 'size' => 9, 'decimals' => 0]];

return [
    'points_utf8' => [
        'source' => 'points.csv', 'shape_type' => 1, 'charset' => 'UTF-8', 'prj' => $wgs84,
        'fields' => $pointsFields, 'rows' => $pointsRows,
    ],
    'points_cp1252' => [
        'source' => 'points.csv', 'shape_type' => 1, 'charset' => 'CP1252', 'prj' => null,
        'fields' => $pointsFields, 'rows' => $pointsRows,
    ],
    'points_latin1' => [
        // No .cpg: the reader defaults to ISO-8859-1, matching GDAL's default LDID/87.
        // "€" does not exist in ISO-8859-1: GDAL replaced it with "?" when writing (warning recorded in manifest.json).
        'source' => 'points.csv', 'shape_type' => 1, 'charset' => 'ISO-8859-1', 'prj' => null,
        'fields' => $pointsFields,
        'rows' => [...array_slice($pointsRows, 0, 3), [...$pointsRows[3], 'NAME' => 'Señor Ñandú ?']],
    ],
    'lines' => [
        'source' => 'lines.csv', 'shape_type' => 3, 'charset' => 'ISO-8859-1', 'prj' => $wgs84,
        'fields' => $idOnly + ['LABEL' => ['type' => 'C', 'size' => 10, 'decimals' => 0]],
        'rows' => [['ID' => '1', 'LABEL' => 'single'], ['ID' => '2', 'LABEL' => 'multi'], ['ID' => '3', 'LABEL' => 'last']],
    ],
    'multipoints' => [
        'source' => 'multipoints.csv', 'shape_type' => 8, 'charset' => 'ISO-8859-1', 'prj' => null,
        'fields' => $idOnly, 'rows' => [['ID' => '1'], ['ID' => '2']],
    ],
    'polygons' => [
        'source' => 'polygons.csv', 'shape_type' => 5, 'charset' => 'ISO-8859-1', 'prj' => $wgs84,
        'fields' => $idOnly + ['KIND' => ['type' => 'C', 'size' => 10, 'decimals' => 0]],
        'rows' => [['ID' => '1', 'KIND' => 'hole'], ['ID' => '2', 'KIND' => 'null'], ['ID' => '3', 'KIND' => 'disjoint'], ['ID' => '4', 'KIND' => 'square']],
    ],
    'pointz' => [
        'source' => 'pointz.csv', 'shape_type' => 11, 'charset' => 'ISO-8859-1', 'prj' => null,
        'fields' => $idOnly, 'rows' => [['ID' => '1'], ['ID' => '2'], ['ID' => '3']],
    ],
    'linezm' => [
        'source' => 'linezm.csv', 'shape_type' => 13, 'charset' => 'ISO-8859-1', 'prj' => null,
        'fields' => $idOnly, 'rows' => [['ID' => '1'], ['ID' => '2']],
    ],
    'polygonz' => [
        'source' => 'polygonz.csv', 'shape_type' => 15, 'charset' => 'ISO-8859-1', 'prj' => null,
        'fields' => $idOnly, 'rows' => [['ID' => '1']],
    ],
    'pointm' => [
        'source' => 'pointm.csv', 'shape_type' => 21, 'charset' => 'ISO-8859-1', 'prj' => null,
        'fields' => $idOnly, 'rows' => [['ID' => '1'], ['ID' => '2']],
    ],
    'utm' => [
        'source' => 'utm.csv', 'shape_type' => 1, 'charset' => 'ISO-8859-1',
        'prj' => 'PROJCS["WGS_1984_UTM_Zone_32N",GEOGCS["GCS_WGS_1984",DATUM["D_WGS_1984",SPHEROID["WGS_1984",6378137.0,298.257223563]],PRIMEM["Greenwich",0.0],UNIT["Degree",0.0174532925199433]],PROJECTION["Transverse_Mercator"],PARAMETER["False_Easting",500000.0],PARAMETER["False_Northing",0.0],PARAMETER["Central_Meridian",9.0],PARAMETER["Scale_Factor",0.9996],PARAMETER["Latitude_Of_Origin",0.0],UNIT["Meter",1.0]]',
        'fields' => $idOnly, 'rows' => [['ID' => '1'], ['ID' => '2']],
    ],
    'empty' => [
        'source' => null, 'shape_type' => 5, 'charset' => 'ISO-8859-1', 'prj' => null,
        'fields' => $idOnly + ['KIND' => ['type' => 'C', 'size' => 10, 'decimals' => 0]],
        'rows' => [],
    ],
];
