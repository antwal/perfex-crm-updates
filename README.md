# Perfex CRM Core Updates, Bug Fixes, and Custom Update Module

This repository contains a core patch workflow for **Perfex CRM 3.4.1 -> 3.4.2** and a custom module used to manage update delivery from GitHub Releases.

## Core Patch Scope (3.4.1 -> 3.4.2)

The core patch updates selected Perfex CRM core files.

## Update Package Contract

Core update assets follow this naming format:

- `perfex-crm-update-from-<fromVersion>-to-<toVersion>.zip`

Current core package chain prepared in this workspace:

- `3.4.1 -> 3.4.2`

Release metadata is tracked in:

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

## Build and Release Scripts

Scripts are provided in `scripts/`:

- Build core patch package:
  - `./scripts/build-perfex-update-package.sh --to-version X.X.X [--from-version X.X.X]`
- Build module package:
  - `./scripts/build-custom-update-module-package.sh [--from-version X.X.X] [--to-version X.X.X]`
- Upload release assets from manifest:
  - `./scripts/upload-github-release-assets.sh [--only all|core|module] <owner/repo> <tag>`

The upload script publishes `update-manifest.json` and selected assets referenced by manifest `asset_name` entries.  
Use `--only module` when the core patch is already applied and only the latest module package must be released.

Core packages can be rebuilt from a pristine tree plus the patch:
`./scripts/build-perfex-update-package.sh --to-version 3.4.2 --patch security/perfex-3.4.2-core-fix.patch --base-dir perfex-crm-3.4.1`.
The module build also produces `custom_update-<version>-update.zip` (root `modules/custom_update/`), the file referenced by the manifest for remote self-updates; `custom_update-<version>.zip` is for installing through Perfex Modules.
