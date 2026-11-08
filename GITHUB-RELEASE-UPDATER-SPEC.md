# GitHub Release Updater Specification

This document defines the release contract for the `custom_update` module remote channel based on GitHub public repositories.

## Goals

- Use GitHub REST API as the only remote source.
- Support deterministic package selection for the currently installed Perfex DB version.
- Support dependency-aware update chains via manifest metadata.
- Keep the existing restricted extraction policy (core paths + `modules/custom_update` only).

## Remote API Endpoints Used

- Latest release:
  - `GET https://api.github.com/repos/{owner}/{repo}/releases/latest`
- Releases list (UI context and fallback lookup):
  - `GET https://api.github.com/repos/{owner}/{repo}/releases?per_page={n}&page={p}`
- Release by tag (dependency fallback):
  - `GET https://api.github.com/repos/{owner}/{repo}/releases/tags/{tag}`

## Required Admin Settings

- `GitHub owner`
- `GitHub repository`

No purchase key is required for public repositories.

## Package Asset Naming Contract

For automatic matching, ZIP assets should include explicit version range:

- `...from-<fromVersion>-to-<toVersion>...zip`

Examples:

- `perfex-crm-update-from-3.4.1-to-3.4.2.zip`
- `custom_update-from-0.2.5-to-0.2.6.zip`

Version normalization rule:

- Dots and separators are stripped for numeric comparison (`3.4.2` -> `342`, `0.2.6` -> `026`).

## Optional Manifest Asset

Attach one JSON asset to the latest release:

- Recommended name: `update-manifest.json`

Example:

```json
{
  "latest_version": 342,
  "additional_data": "Optional plain-text note shown in UI for the core update.",
  "module_additional_data": "Optional plain-text note shown in UI for the module update.",
  "packages": [
    {
      "from_version": 341,
      "to_version": 342,
      "asset_name": "perfex-crm-update-from-3.4.1-to-3.4.2.zip"
    }
  ],
  "module_latest_version": "0.2.8",
  "module_packages": [
    {
      "from_version": "0.2.7",
      "to_version": "0.2.8",
      "asset_name": "custom_update-0.2.8.zip"
    }
  ],
  "depends_on": {
    "version": 341,
    "release_tag": "v3.4.1"
  }
}
```

Supported package fields:

- `from_version` (optional if single-path package)
- `to_version` (required for reliable chaining)
- `url` or `download_url` (direct package URL), or
- `asset_name` (resolved against release assets)

Additional module package fields:

- `module_latest_version` (latest `custom_update` module version, e.g. `0.2.7`)
- `module_package` (single module package entry), or
- `module_packages` (array of module package entries, same shape as `packages`)

Supported dependency fields (`depends_on`):

- `url` / `download_url` (direct dependency package)
- `release_tag` / `tag` (fetch release by tag and resolve package there)
- `page` + `per_page` (fallback releases list page lookup)
- `version` (informational dependency target)

## Selection Algorithm (Current Module Behavior)

1. Load latest release and recent releases.
2. Resolve **core** `latest_version` from manifest (`latest_version`) or latest `tag_name`.
3. Resolve compatible **core** package in this order:
   1. manifest `package` / `packages`
   2. latest release assets by naming pattern `from-...-to-...`
   3. manifest `depends_on` (direct URL, tag-based, or page-based fallback)
   4. recent releases list fallback by naming pattern
4. Resolve compatible **module** package (`custom_update`) in this order:
   1. manifest `module_package` / `module_packages`
   2. latest release assets named `custom_update-...from-...-to-...zip`
   3. recent releases list fallback with the same pattern
5. Prefer core package when both are available; otherwise use module package.
6. If update exists but no compatible package is found, show warning and keep apply disabled.

## GitHub Action Design (Future)

Implement two workflows (or one parameterized workflow):

1. **Core update release workflow**
   - Build/update ZIP package for core update.
   - Validate package root paths before release upload.
   - Generate/update `update-manifest.json`.
   - Create or update GitHub release and upload assets.

2. **Module update release workflow (`custom_update`)**
   - Build module ZIP (`custom_update-<version>.zip`).
   - Ensure migration parity (`<version>` -> `migrations/<NNN>_version_<NNN>.php`).
   - Upload module package and manifest metadata.

Recommended CI checks before publishing:

- PHP lint on module/controller files.
- ZIP structure validation.
- Manifest schema validation.
- Version consistency checks between code, migration file, and asset names.

## Local Packaging and Release Scripts

The repository includes reusable helper scripts under `scripts/`:

- `scripts/build-perfex-update-package.sh --to-version X.X.X --patch security/<file>.patch --base-dir perfex-crm-X.X.X`
  - Reads the source Perfex version from the selected snapshot and verifies target migration metadata from the patch.
  - Builds a distributable core update package in `dist/`, refusing to overwrite an existing package.
  - Updates `dist/update-manifest.json` with a single latest core package entry under `packages`.

- `scripts/build-custom-update-module-package.sh [--from-version X.X.X] [--to-version X.X.X]`
  - Reads module version from `modules/custom_update/custom_update.php`.
  - Builds `dist/modules/custom_update-<version>.zip`.
  - Verifies migration parity for target module version (`migrations/<NNN>_version_<NNN>.php`).
  - Updates `dist/update-manifest.json` with module metadata under:
    - `module_latest_version`
    - `module_packages` (single latest entry)

- `scripts/upload-github-release-assets.sh [--only all|core|module] <owner/repo> <tag>`
  - Uploads `dist/update-manifest.json` and selected assets referenced by manifest `asset_name` fields via `gh`.
  - Use `--only module` when the core patch is already applied and you only want to publish module updates.
  - Creates the release automatically if the tag does not exist.

Example:

```bash
./scripts/build-perfex-update-package.sh --to-version 3.4.3 --patch security/perfex-3.4.3-core-fix.patch --base-dir perfex-crm-3.4.2
./scripts/build-custom-update-module-package.sh --from-version 0.2.7 --to-version 0.2.8
./scripts/upload-github-release-assets.sh --only module antwal/perfex-crm-updates v0.2.8
```
