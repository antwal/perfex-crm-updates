# Perfex CRM Core Updates, Bug Fixes, and Custom Update Module

This repository contains core patches for **Perfex CRM 3.4.1 -> 3.4.2 -> 3.4.3** and a custom module used to manage update delivery from GitHub Releases.

## Core Patch Scope (3.4.1 -> 3.4.2)

The core patch updates selected Perfex CRM core files.

## Core Patch Scope (3.4.2 -> 3.4.3)

The core patch updates selected Perfex CRM core files and includes the 3.4.3 migration metadata.

## Update Package Contract

Core update assets follow this naming format:

- `perfex-crm-update-from-<fromVersion>-to-<toVersion>.zip`

Current core package chain prepared in this workspace:

- `3.4.1 -> 3.4.2`
- `3.4.2 -> 3.4.3`

Local release metadata is stored in:

- `dist/update-manifest.json`

Documentation for channel and manifest authors is in `docs/` (start with `docs/README.md`).

The full release contract and selection logic are documented in:

- `GITHUB-RELEASE-UPDATER-SPEC.md`

## custom_update Module

The repository includes a module at `modules/custom_update` that extends `admin/settings?group=update` with:

- GitHub-based remote update checks (`owner/repository`)
- package compatibility resolution from release assets and manifest
- restricted ZIP extraction policy (core paths + `modules/custom_update`)
- support for both:
  - core update packages
  - `custom_update` module self-update packages
- optional "Updates to show" scope (core only / modules only) for GitHub channels
- search of older GitHub releases (up to 5 pages of 4) when the latest release carries only a core or only a module package, so core and module can be published in separate releases or repositories

## Fake and real update servers

`server/` contains local test servers for every channel type: public access, purchase code and an
emulated GitHub Releases API (`./server/github-release.sh`), plus a real update server
for release packages from `dist/`. See [server/README.md](server/README.md).

## Build and Release Scripts

Scripts are provided in `scripts/`:

- Build core patch package:
  - `./scripts/build-perfex-update-package.sh --to-version X.X.X --patch security/<file>.patch --base-dir perfex-crm-X.X.X`
- Build module package:
  - `./scripts/build-custom-update-module-package.sh [--from-version X.X.X] [--to-version X.X.X]`
- Upload release assets from manifest:
  - `./scripts/upload-github-release-assets.sh [--only all|core|module] <owner/repo> <tag>`

The upload script publishes `update-manifest.json` and selected assets referenced by manifest `asset_name` entries.  
Use `--only module` when the core patch is already applied and only the latest module package must be released.

Core packages are built from the source snapshot and its complete patch:

```bash
./scripts/build-perfex-update-package.sh --to-version 3.4.2 --patch security/perfex-3.4.2-core-fix.patch --base-dir perfex-crm-3.4.1
./scripts/build-perfex-update-package.sh --to-version 3.4.3 --patch security/perfex-3.4.3-core-fix.patch --base-dir perfex-crm-3.4.2
```

Alternatively, `--from-version 3.4.2` selects the `perfex-crm-3.4.2` snapshot. If both options are given, the version must match the snapshot. The patch must include the target migration configuration and migration file; deleted or renamed files are not supported. The builder refuses to replace an existing package folder or ZIP, adds the new core entry and checksum to the local manifest, and archives the previous entry for HTTP server history.

Each core patch requires a matching JSON file in `security/` with the same basename and an `.json` extension. For example, `perfex-3.4.2-core-fix.patch` uses `perfex-3.4.2-core-fix.json`, containing a nonempty `additional_data` string. The builder copies that note to the package entry in `dist/update-manifest.json`; keep the note with its patch so releases can be rebuilt consistently.

```json
{
  "additional_data": "Core update release."
}
```

Module release notes come from the complete section in `modules/custom_update/CHANGELOG.md` matching the module's `Version` header. The section contents (such as `Changed`, `Fixed`, and `Added`) are stored in the module package's `additional_data` and formatted in the update screen.

### Module ZIP files: which one to use

The module build produces two ZIP files with different folder layouts. They are not interchangeable:

| File | Root folder | Use |
|------|-------------|-----|
| `custom_update-<version>.zip` | `custom_update/` | **First installation** on a new Perfex CRM: Setup > Modules > Upload module |
| `custom_update-<version>-update.zip` | `modules/custom_update/` | **Remote self-update**: referenced by `module_packages` in the manifest |

The remote updater extracts packages into the Perfex root and only accepts allowed paths (`application/`, `assets/`, `system/`, `modules/custom_update/`, ...). A ZIP rooted at `custom_update/` is rejected with "Disallowed path", so the manifest must always reference the `-update.zip` file.

The upload script publishes both files for the module: the `-update.zip` referenced by the manifest and the matching first-install `custom_update-<version>.zip`, so new installations can download the module from the release page.

## Translations and automated testing

The module's English and Italian translations were written manually. All other
module translations were generated using AI and may contain errors.

Automated testing is performed by AI using the dedicated
[`custom-update-ui-tests` skill](.github/skills/custom-update-ui-tests/SKILL.md).
