# Release policy

## How releases happen

Releases are automatic and come only from CI:

1. A commit reaches `main`, usually through a squash-merged pull request.
2. The `CI` workflow (`.github/workflows/ci.yml`) runs every required job on that commit:
   - `quality`: Composer validation, audit, strict PSR-4, Pint and PHPStan level 10;
   - `tests` on PHP 8.4, 8.5 and 8.6, including the GDAL interoperability tests;
   - `coverage`: 100% of the statements in `src/`;
   - `examples`: the README examples in a clean Composer project;
   - `benchmark`.
3. When all of them pass, the `release` job runs
   [offline-agency/conventional-release-action](https://github.com/offline-agency/conventional-release-action)
   **v1.0.0**, pinned to commit `ec74df5287edba2bd42e4a1f058948db4168bc2d`. It tags that exact commit and
   publishes a GitHub Release with generated notes. Packagist then picks up the tag.

Only the `release` job has `contents: write`. Pull requests, other branches and tag pushes never release: the
job's `if` condition skips them, and the action checks the same condition again (result `skipped`).

## Versions

The action computes the next version from the Conventional Commits since the highest stable `vX.Y.Z` tag on
`main`:

| Commits since the last tag | Next version |
| --- | --- |
| a breaking change: `type!:` in the header, or a `BREAKING CHANGE:` footer | next major, for example 4.0.0 → 5.0.0 |
| at least one `feat:` | next minor |
| at least one `fix:`, `perf:`, `refactor:` or `revert:` | next patch |
| anything else (`docs:`, `test:`, `ci:`, `build:`, `chore:` …) | no release (result `no-release`) |

With squash merges, the pull request title becomes the commit header, so **the PR title decides the version**.

## Inherited upstream tags and the first release

The repository keeps the upstream tags (`v2.0.0` to `v3.4.1`, plus the non-SemVer tags `v`, `v1.0` and `v1.1`,
which the action ignores). They are releases of `gasparesganga/php-shapefile`, **not** of
`offline-agency/php-shapefile`. Packagist does not list them for this package, because the `composer.json` at
those tags declares the upstream name. (Expected from Packagist's documented behaviour; to be confirmed after
the package is submitted.)

They still matter: the action continues from the highest stable tag, `v3.4.1`. The first Offline Agency release
is **4.0.0**, produced by merging the fork with a breaking-change title such as
`feat!: Offline Agency fork for PHP 8.4+`.

Without `v3.4.1` on `origin`, the action would start from 0.0.0 and publish **v0.1.0**. To prevent this, the
`release` job first checks that `v3.4.1` exists, and fails if it does not.

## One-time setup before the first merge

1. Push the upstream history and tags:
   `git push origin 7285fdb3302655f421ff39b690514f884788ebdc:refs/heads/main` and `git push origin --tags`.
2. Push the fork branch and open a pull request to `main`.
3. In Settings → Pages, set the source to "GitHub Actions". The coverage badge reads the report this
   publishes.
4. Make the CI jobs required checks for `main`.
5. If a ruleset protects `v*` tags, allow GitHub Actions to create them.
6. Submit the repository to Packagist.

## Reruns and edge cases

These outcomes come from the action's documentation, and each was rehearsed locally against a copy of this
repository with a mock Releases API:

| Situation | Result |
| --- | --- |
| Rerun of a released commit | `already-released`, nothing changes |
| Rerun after an interrupted release (tag pushed, release missing) | `released`: the action finishes the release |
| Older commit, after a newer commit was released | `superseded` |
| Commit that already has a manually created version tag | `manual-tag`, no release |
| Commit no longer on `main` | `not-on-branch` |
| Pull request, other branch, tag push or branch deletion | `skipped` |

To rehearse without publishing, call the action with `dry-run: 'true'` in a separate workflow or job. The
committed job always runs in the default live mode.
