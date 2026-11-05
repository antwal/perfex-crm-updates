# Building and publishing releases

The `scripts/` folder contains everything needed to build the packages and the manifest. The output goes to
`dist/` (not tracked by git).

## Core update package

Core patches live in `security/` as plain `git apply` patches written relative to the Perfex root.
To build the update ZIP you need a pristine copy of the **source** Perfex version (for example in
`perfex-crm-3.4.1/`, not tracked by git):

```bash
./scripts/build-perfex-update-package.sh --to-version 3.4.2 \
  --patch security/perfex-3.4.2-core-fix.patch \
  --base-dir perfex-crm-3.4.1
```

The script copies the files touched by the patch from the base tree, applies the patch in a temporary folder,
bumps `migration_version`, adds the migration file and writes
`dist/perfex-crm-update-from-3.4.1-to-3.4.2.zip` plus the core entry of `dist/update-manifest.json`.

Without `--patch` the script packages the files from `perfex-crm/` as they are (already patched tree).

To apply a patch directly to a Perfex installation:

```bash
cd /path/to/perfex-crm
git apply --check /path/to/security/perfex-3.4.2-core-fix.patch
git apply /path/to/security/perfex-3.4.2-core-fix.patch
```

## Module package

```bash
./scripts/build-custom-update-module-package.sh --from-version 0.6.1 --to-version 0.6.2
```

Set `MODULE_ANY_FROM=1` to write the manifest entry without `from_version`, so a single entry upgrades every older installed version:

```bash
MODULE_ANY_FROM=1 ./scripts/build-custom-update-module-package.sh --from-version 0.6.6 --to-version 0.6.7
```

Output in `dist/modules/`:

| File | Use |
|------|-----|
| `custom_update-0.6.2.zip` | First installation: **Modules > Upload module** (root folder `custom_update/`) |
| `custom_update-0.6.2-update.zip` | Remote updates (root `modules/custom_update/`), referenced by the manifest |

The manifest receives the latest module entry, with the `sha256` of the update ZIP (and a `signature` when
`CUSTOM_UPDATE_SIGNING_KEY_FILE` is set).

## Publishing on GitHub

All files of a release must be assets of the **same** release, because the manifest is read from the latest
release and `asset_name` is resolved against its assets.

```bash
# core + module (first publication, or when the core changes)
./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates v3.4.2

# module only (core already published and unchanged)
./scripts/upload-github-release-assets.sh --only module antwal/perfex-crm-updates v0.6.2
```

Create the release first (`gh release create <tag>`) if it does not exist. It must be the repository's **latest**
release (not a draft or pre-release).

## Publishing on a server

Copy the files referenced by the manifest next to `update-manifest.json`:

```bash
scp dist/update-manifest.json dist/modules/custom_update-0.6.2-update.zip user@server:/var/www/updates/perfex/
```

Then add the channel with the base URL (`https://updates.example.com/perfex`). See [channels.md](channels.md).

## Checks before publishing

- `php -l` on the changed PHP files and the module tests in `modules/custom_update/tests/`;
- the ZIP contains only allowed paths and, for the module, `modules/custom_update/migrations/<NNN>_version_<NNN>.php`;
- the manifest has one core entry and one module entry, with `sha256`;
- test the channel from a staging Perfex installation with **Check all channels** before announcing the release.
