# Fork notes

## Fork point

| | |
| --- | --- |
| Upstream repository | https://github.com/gasparesganga/php-shapefile |
| Upstream release | v3.4.1 (2023-08-29), the latest upstream release |
| Fork commit | `7285fdb3302655f421ff39b690514f884788ebdc` ("Update CHANGELOG.md", branch `v3`), tagged `v3.4.1` |
| Upstream `master` | not merged: unreleased 4.0.0-dev work (see [the migration guide](MIGRATION.md#not-included)) |

The fork keeps the complete upstream commit history. The upstream tags are not published here: Offline Agency
versions start at 1.0.0 (see [the release policy](RELEASE-POLICY.md)). Gaspare Sganga's MIT copyright notice in
[the license](../LICENSE) is unchanged. `composer.json` lists him as the original author and Offline Agency as
the maintainer.

## Intentional differences

- **Package:**
  - Composer name `offline-agency/php-shapefile`, with a conflict against `gasparesganga/php-shapefile`.
  - PHP `^8.4`; the only runtime dependency is `ext-iconv`.
  - No framework dependency. GDAL is used only by tests.
- **Code:**
  - Typed properties.
  - PHPDoc types that pass PHPStan level 10.
  - `match` expressions in place of `switch`.
  - No `@` error suppression.
  - Public and protected signatures stay compatible with 3.4.1.
- **Behaviour:** fixes D1–D18. Each has a regression test that fails on 3.4.1 and passes on the fork
  (`tests/Regression/DefectRegressionTest.php`). [The migration guide](MIGRATION.md) lists them.
- **Tests:**
  - Pest 5 suites: Unit, Regression, Interop (GDAL 3.13.3, both directions) and Examples.
  - 100% statement coverage gate.
  - Deterministic benchmark.
- **Releases:** automatic, from Conventional Commits. See [the release policy](RELEASE-POLICY.md).
