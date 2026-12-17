# Building and publishing module releases

The release tools build and publish module packages: `custom_update` by default,
or another module stored under `modules/<module>/`. They do not build, serve, or
upload Perfex core packages. Generated files in `dist/` stay untracked.

## Build

```bash
./scripts/build-custom-update-module-package.sh --from-version 0.8.9 --to-version 0.9.0
./scripts/build-custom-update-module-package.sh --module sysinfo
```

`--module` defaults to `custom_update`. The target must match the module's
`Version:` header (`X.Y.Z`, one digit per component) and have a matching
`migrations/<NNN>_version_<NNN>.php`. The builder reads the nonempty target
section from `modules/<module>/CHANGELOG.md` and stores it in the entry's
`additional_data`.

The source version comes from `--from-version`, otherwise from the release
descriptor below, otherwise from the previous patch version (not possible for a
target `X.Y.0`). Set `MODULE_ANY_FROM=1` to omit `from_version` and let the entry
match any older installed version.

| File in `dist/modules/` | Use |
|---|---|
| `<module>-<version>.zip` | First installation via **Setup > Modules > Upload module**. Root: `<module>/`. |
| `<module>-<version>-update.zip` | Remote update. Root: `modules/<module>/`. This is the file referenced by the manifest. |

The builder writes `dist/update-manifest.json` with only the latest entry of the
built module, its SHA-256 checksum, and an optional Ed25519 signature when
`CUSTOM_UPDATE_SIGNING_KEY_FILE` is set. `module_latest_version` is written only
for `custom_update`. Existing ZIPs are not overwritten. Both ZIPs are checked
after the build: a `release.json`, `tests/` folder or `.DS_Store` entry removes
them and stops the build.

## Release descriptor

`modules/<module>/release.json` records the release data that cannot be derived
from the module files. It is committed with the module, validated by the builder
and never packaged:

```json
{
  "module": "sysinfo",
  "from_version": "1.2.5",
  "to_version": "1.2.6",
  "requires": {
    "report_helper": { "min_version": "1.1.0", "max_version_exclusive": "2.0.0" }
  }
}
```

| Field | Rule |
|---|---|
| `module` | Required; equal to the module folder. |
| `to_version` | Required; equal to the `Version:` header. |
| `from_version` | Required unless `any_from` is `true`; lower than `to_version`. An explicit `--from-version` must match it. |
| `any_from` | Optional, default `false`; `true` omits `from_version` from the manifest. Use it only for packages verified to upgrade every older version. |
| `requires` | Optional; copied to the manifest entry (see [manifest.md](manifest.md#requirements-between-modules)). |

Checksums, signatures, notes, URLs and asset names do not belong in the
descriptor: the builder computes them.

## Minimum Perfex version

A module can declare the oldest Perfex version it supports in the header of its
main file. The header is optional:

```php
/*
Module Name: Sysinfo
Version: 1.2.6
Requires at least: 3.4.*
*/
```

| Header | Effect |
|---|---|
| Absent | No Perfex version check. |
| `3.4.1` | Installs on Perfex 3.4.1 or later. |
| `3.4.*` | Installs on any Perfex 3.4 revision or later. |
| Anything else, for example empty, `3.4`, `>=3.4.0`, `3.*` or `latest` | Invalid: the installation is blocked with an error. |

`custom_update` reads the header from the downloaded ZIP after verifying its
integrity and before extracting anything. When the installed Perfex version is
older, the update stops with *&lt;module&gt; requires Perfex CRM &lt;version&gt; or later;
detected version: &lt;version&gt;.* and no file is changed; update Perfex first or
install an older package. Perfex reads the same header in **Setup > Modules**
to flag modules that need a newer CRM version.

## Publish on GitHub

```bash
./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates <tag>
```

The script uploads a module-only copy of the manifest (`module_latest_version`
and `module_packages`), the referenced ZIPs from `dist/modules/`, and the
matching first-install ZIPs if present. Every entry must name its `module` and
an `asset_name` starting with `<module>-`. It leaves the local manifest
unchanged. A newly created release is marked as latest. Keep older module
releases available: the updater can search up to five pages of four releases for
a compatible step.

Use the [local GitHub Releases emulation](../server/github-release/README.md)
to test without publishing.

## Publish on an HTTPS server

Place the module-only `update-manifest.json` and its referenced module ZIPs in
the channel folder. Then configure the channel's base URL in Perfex. See
[channels.md](channels.md) and [manifest.md](manifest.md).

## Before publishing

- Run the [standalone regression commands](../README.md#translations-and-automated-testing).
- Verify that the update ZIP contains only `modules/<module>/`, has no
  `.DS_Store` or `release.json` entries, and includes the matching migration and
  version header.
- Verify that the manifest has one entry per module and that each SHA-256 matches its ZIP.
- Check the channel from a staging installation before announcing the release.
