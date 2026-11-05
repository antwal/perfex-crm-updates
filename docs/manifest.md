# update-manifest.json reference

The manifest is a JSON file that tells `custom_update` which packages exist. It is the same format for GitHub
releases, public servers and purchase-code servers.

## Minimal examples

Core update only:

```json
{
  "latest_version": "3.4.2",
  "packages": [
    {
      "from_version": "3.4.1",
      "to_version": "3.4.2",
      "asset_name": "perfex-crm-update-from-3.4.1-to-3.4.2.zip"
    }
  ]
}
```

Module update only:

```json
{
  "module_latest_version": "0.6.2",
  "module_packages": [
    {
      "from_version": "0.6.1",
      "to_version": "0.6.2",
      "asset_name": "custom_update-0.6.2-update.zip"
    }
  ]
}
```

## Complete example

```json
{
  "latest_version": 342,
  "additional_data": "Core update release.",
  "module_additional_data": "Runs the module database migrations automatically after the update.",
  "packages": [
    {
      "from_version": 341,
      "to_version": 342,
      "asset_name": "perfex-crm-update-from-3.4.1-to-3.4.2.zip",
      "sha256": "<64 hex characters>",
      "signature": "<base64 Ed25519 signature>"
    }
  ],
  "module_latest_version": "0.6.2",
  "module_packages": [
    {
      "from_version": "0.6.1",
      "to_version": "0.6.2",
      "asset_name": "custom_update-0.6.2-update.zip",
      "sha256": "<64 hex characters>"
    }
  ]
}
```

## Top-level fields

| Field | Type | Description |
|-------|------|-------------|
| `latest_version` | number or string | Latest Perfex core version offered by this source |
| `packages` | array | Core packages. `package` (a single object) is accepted too |
| `module_latest_version` | string | Latest `custom_update` module version offered |
| `module_packages` | array | Module packages. `module_package` (single object) is accepted too |
| `additional_data` | string | Plain text note shown only when the core update is selected |
| `module_additional_data` | string | Plain text note shown only when the custom_update module update is selected |
| `depends_on` | object | GitHub channels only: where to find a package for an older core version (`release_tag`, `url`, or `page` + `per_page`) |

## Package entry fields

| Field | Required | Description |
|-------|----------|-------------|
| `to_version` | yes | Version installed by the package |
| `from_version` | recommended | Only installations on exactly this version can use the package. Omit it to allow any older version |
| `asset_name` | one of | File name of the package: release asset (GitHub) or file in the channel folder (servers) |
| `url` / `download_url` | one of | Absolute `https` URL. On servers it must have the same host as the channel |
| `sha256` | optional | Lowercase hex SHA-256 of the ZIP, see [integrity.md](integrity.md) |
| `signature` | optional | Base64 Ed25519 signature of the `sha256` string, see [integrity.md](integrity.md) |

`from_version` / `to_version` accept `"3.4.2"`, `"342"` or `342`.

## Choosing packages

For each target (core, module) the module picks the first entry where:

1. `from_version` equals the installed version (or is missing);
2. `to_version` is greater than the installed version.

If both the core and the module have an update, the core package is applied first. To keep the file small and
unambiguous list only the **latest** package of each kind. A site that is several versions behind needs either a
package without `from_version`, or one update per step.

## Package contents

Core packages are extracted over the Perfex root, so paths start with `application/`, `assets/`, `system/` or
`pipe.php`:

```
application/controllers/Core_controller.php
application/config/migration.php        <- contains the new migration_version
application/migrations/342_version_342.php
```

Include the new `application/migrations/<NNN>_version_<NNN>.php` and bump `migration_version` in
`application/config/migration.php`, otherwise Perfex will not run the database upgrade.

Module packages used by the updater must be rooted at `modules/custom_update/` (the build script produces them as
`custom_update-<version>-update.zip`). The module also needs a migration file matching its version
(`0.6.2` requires `migrations/062_version_062.php`).

## Validation checklist

- the file is valid JSON and under 1 MiB;
- every `asset_name` exists next to the manifest (same release on GitHub);
- the ZIP only contains the allowed paths listed in [README.md](README.md);
- `sha256` matches `shasum -a 256 <file.zip>`;
- **Check all channels** shows the expected version and package name.
