# Building and publishing module releases

The release tools build and publish `custom_update` only. They do not build,
serve, or upload Perfex core packages. Generated files in `dist/` stay untracked.

## Build

```bash
./scripts/build-custom-update-module-package.sh --from-version 0.8.8 --to-version 0.8.9
```

The target must match the module's `Version:` header and have a matching
`migrations/<NNN>_version_<NNN>.php`. The builder reads the nonempty target
section from the [module changelog](../modules/custom_update/CHANGELOG.md)
and stores it in `module_packages[].additional_data`.

Set `MODULE_ANY_FROM=1` before the command to omit `from_version` and let the
entry match any older installed version.

| File in `dist/modules/` | Use |
|---|---|
| `custom_update-<version>.zip` | First installation via **Setup > Modules > Upload module**. Root: `custom_update/`. |
| `custom_update-<version>-update.zip` | Remote self-update. Root: `modules/custom_update/`. This is the file referenced by the manifest. |

The builder writes `dist/update-manifest.json` with only the latest module
entry, its SHA-256 checksum, and an optional Ed25519 signature when
`CUSTOM_UPDATE_SIGNING_KEY_FILE` is set. Existing ZIPs are not overwritten.

## Publish on GitHub

```bash
./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates v0.8.9
```

The script uploads a module-only copy of the manifest, the referenced ZIP from
`dist/modules/`, and the matching first-install ZIP if present. It leaves the
local manifest unchanged. A newly created release is marked as latest. Keep
older module releases available: the updater can search up to five pages of four
releases for a compatible step.

Use the [local GitHub Releases emulation](../server/github-release/README.md)
to test without publishing.

## Publish on an HTTPS server

Place the module-only `update-manifest.json` and its referenced module ZIP in
the channel folder. Then configure the channel's base URL in Perfex. See
[channels.md](channels.md) and [manifest.md](manifest.md).

## Before publishing

- Run the [standalone regression commands](../README.md#translations-and-automated-testing).
- Verify that the update ZIP contains only `modules/custom_update/`, has no
  `.DS_Store` entries, and includes the matching migration and version header.
- Verify that the manifest contains one module entry and its SHA-256 matches the ZIP.
- Check the channel from a staging installation before announcing the release.
