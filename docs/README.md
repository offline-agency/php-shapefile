# PHP Shapefile documentation

## Read and write a dataset

| Task | Guide |
| --- | --- |
| Install the package in a Composer project | [Installation and requirements](../README.md#installation) |
| Iterate geometries and read a DBF attribute by name | [Read the records of a shapefile](../README.md#read-the-records-of-a-shapefile) |
| Define a layer, write two points and verify the resulting files | [Write points, then read them back](../README.md#write-points-then-read-them-back) |
| Interpret missing measures, DBF null values, character encodings or missing sidecars | [Data contract and interoperability tests](DATA-CONTRACT.md) |

The [example scripts and fixtures](../examples) include the expected output for both examples. From a development checkout, run `composer examples` to install the checkout in a clean consumer project and compare the results.

## Migrate an existing application

Start with the [migration guide](MIGRATION.md) for Composer conflicts, namespace compatibility and changes to record handling. The [fork notes](FORK.md) identify the upstream commit and explain which changes the fork carries.

## Maintain the package

Follow the [development instructions](../README.md#development) to run tests with GDAL, check code style and measure coverage. The [release policy](RELEASE-POLICY.md) covers the one-time setup for v1.0.0 and how subsequent commits determine the next version.
