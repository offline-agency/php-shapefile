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
| a breaking change: `type!:` in the header, or a `BREAKING CHANGE:` footer | next major, for example 1.4.2 → 2.0.0 |
| at least one `feat:` | next minor |
| at least one `fix:`, `perf:`, `refactor:` or `revert:` | next patch |
| anything else (`docs:`, `test:`, `ci:`, `build:`, `chore:` …) | no release (result `no-release`) |

With squash merges, the pull request title becomes the commit header, so **the PR title decides the version**.

## Offline Agency versions and the first release

`offline-agency/php-shapefile` has its own version numbers, starting at **v1.0.0**. They do not continue the
upstream numbering, which ended at 3.4.1.

- The upstream tags (`v`, `v1.0`, `v1.1` and `v2.0.0` to `v3.4.1`) exist in local clones that fetched
  `upstream`, but they are **never pushed** to this repository. Do not run `git push --tags` or
  `git push origin --tags`.
- Because of this, Packagist sees only Offline Agency tags.

The action computes versions from the stable tags it finds on `origin`. With no tag at all, it would start from
0.0.0 and publish **v0.1.0**. For this reason:

1. The `release` job first checks whether a `v1.0.0` or later tag exists. Until one does, it does not run the
   action. Instead it prints a notice in the job summary: "No v1.0.0 or later tag yet: create the first release
   v1.0.0 by hand".
2. After the fork pull request is squash-merged into `main` and its CI is green, the maintainer creates the
   first release once. Replace `<merge commit SHA>` with the commit `main` points to:

   ```shell
   git fetch origin main
   git tag -a v1.0.0 <merge commit SHA> -m "Release v1.0.0"
   git push origin refs/tags/v1.0.0
   gh release create v1.0.0 -R offline-agency/php-shapefile --verify-tag --generate-notes --latest
   ```

   Expected result: `v1.0.0` points to the merge commit, and a GitHub Release `v1.0.0` exists. Rerunning the
   `release` job on that commit reports `manual-tag`, and nothing changes.
3. From then on, releases are automatic. The next `fix:` publishes v1.0.1, a `feat:` v1.1.0, and a breaking
   change v2.0.0.

All of these steps were rehearsed against a local copy without the upstream tags, using the action's scripts at
the pinned commit and a mock Releases API:

| Step | Result |
| --- | --- |
| merge without any tag (what the action would do) | v0.1.0, which is why the job stops first |
| rerun after the manual v1.0.0 | `manual-tag` |
| `docs:` | `no-release` |
| `fix:` | v1.0.1 |
| `feat:` | v1.1.0 |
| `feat!:` | v2.0.0 |
| rerun of a released commit | `already-released` |

## One-time setup before the first merge

1. Make the CI jobs required checks for `main`.
2. If a ruleset protects `v*` tags, allow GitHub Actions to create them.
3. In Settings → Pages, set the source to "GitHub Actions". The coverage badge reads the report this publishes.
   GitHub Pages for a private repository requires a paid plan. While the repository is private, CI skips the
   "Deploy the coverage report" job; the coverage job still enforces 100% of `src/`.
4. Submit the repository to Packagist. This requires a public repository, or Private Packagist.
5. After the merge, create v1.0.0 as described above.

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
