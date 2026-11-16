# Perfex CRM Core Updates, Bug Fixes, and Custom Update Module

This repository provides **unofficial core patches for Perfex CRM 3.4.1 (project-assigned patch versions 3.4.2 and 3.4.3)** and an independent module for managing update delivery from GitHub Releases.

## Unofficial Project and Core Version Numbers

This is an independent, unofficial project and is not affiliated with or endorsed by Perfex CRM.
The upstream release referenced when this patch line was prepared is
[Perfex CRM 3.4.1](https://help.perfexcrm.com/version-3-4-1-security-maintenance-release/).
The `3.4.2` and `3.4.3` targets in this repository are project-assigned patch versions, not
official Perfex CRM releases.

These patch versions use the same numeric migration-version scheme as Perfex. If Perfex later
publishes an official `3.4.2` or `3.4.3`, an installation already patched to the matching number
may be treated as current by the official updater, and the official migration may not run.

Before applying a future official release that reuses one of these numbers, back up both the
database and files and follow release-specific recovery guidance. Do not lower the database
migration version or manually rerun migrations without release-specific, tested instructions.
Recovery steps will be finalized after the
official migration files are available and the required reconciliation has been tested on a copy
of an installation.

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

The `dist/` directory and the `perfex-crm/` and `perfex-crm-<version>/` snapshots
are generated or downloaded locally, ignored by Git, and are not part of this
repository. The core build commands below require the corresponding local
snapshot.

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

## End-User Installation and Updates

### Requirements

- Perfex CRM 3.4.x with a compatible update package available from the release channel.
- PHP with the `curl` and `zip` extensions enabled.
- The PHP `sodium` extension is optional; it is needed only when verifying Ed25519 package signatures.
- The web server user must be able to write to the Perfex installation files; the module checks write permissions before applying an update.
- Only Perfex administrators can access the module and manage or apply updates.

### Install the module

1. Download `custom_update-<version>.zip` from the project's GitHub Releases.
2. In Perfex CRM, open **Setup > Modules > Upload**, select the ZIP, and upload it.
3. Activate **Custom Update Channel** in the Modules page.

### Configure the GitHub channel

1. Open **Setup > Settings > Update** and add a GitHub Releases channel.
2. Enter owner `antwal` and repository `perfex-crm-updates`, then save the channel.
3. Select **Check all channels** to look for compatible updates.
4. Review the available update and select **Download and Install** to apply it.

The GitHub channel can be checked only after a release has been published. If no
release is available, GitHub will return **Not Found**; if a release does not
contain a package compatible with the installed Perfex version, no update can
be installed from that release.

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

The standalone server regression suite uses
`python3 -m unittest discover -s server/tests` and retains local evidence under
`tests-server/`. See the [canonical server testing guide](server/README.md#logs-and-tests)
for prerequisites, metadata and retention. Manually requested browser tests keep
their separate `test-artifacts/custom-update-e2e/` evidence tree.

## License

Original project code and documentation, including the `custom_update` module,
scripts, and test servers, are licensed under the Apache License 2.0. See
[`LICENSE`](LICENSE) and [`NOTICE`](NOTICE). Please retain the NOTICE file when
redistributing this work and cite this repository when referencing the project.

The license does not apply to Perfex CRM code. In particular, patches in
`security/` and core packages in `dist/` contain Perfex CRM material and remain
subject to their respective authors' and CodeCanyon's terms. Third-party
materials remain under their own licenses.
