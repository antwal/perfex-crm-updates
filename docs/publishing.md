# Building and publishing releases

The `scripts/` folder contains everything needed to build the packages and the manifest. The output goes to
`dist/` (not tracked by git).

Before publishing, run the [standalone regression commands](../README.md#translations-and-automated-testing).
The linked section also explains snapshot-dependent skips and links to the server evidence requirements.

> Since `custom_update` 0.8.9 the module installs **module packages only** and ignores every core key
> in the manifest. The core package sections below document the repository's core build scripts, which
> are unchanged; core ZIPs are no longer installed by the module.

## Core update package

Core patches live in `security/` as plain `git apply` patches written relative to the Perfex root.
To build the update ZIP you need a pristine copy of the **source** Perfex version (for example in
`perfex-crm-3.4.1/`, not tracked by git):

```bash
./scripts/build-perfex-update-package.sh --to-version 3.4.2 \
  --patch security/perfex-3.4.2-core-fix.patch \
  --base-dir perfex-crm-3.4.1
```

The script copies the files touched by the patch from the base tree and applies it in a temporary folder.
The patch must include the target `migration_version` and its matching migration file. After verifying both,
the script writes `dist/perfex-crm-update-from-3.4.1-to-3.4.2.zip` and its checksum in the core manifest entry.
Existing package folders and ZIPs are never overwritten. `--patch` is required; `--from-version` can select
the corresponding versioned snapshot instead of `--base-dir`.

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

Core notes are stored beside their patches in JSON files with the same basename
and an `.json` extension. Each file must contain a nonempty `additional_data`
string; for example, the builder reads
`security/perfex-3.4.2-core-fix.json` for
`security/perfex-3.4.2-core-fix.patch`.

Module notes are read from the complete section in
`modules/custom_update/CHANGELOG.md` matching the module `Version` header. The
builder stores that section in `module_packages[].additional_data`. The update
screen formats changelog headings, bullet lists, emphasis, and inline code
while escaping embedded HTML. A missing or empty version section stops the
build.

Set `MODULE_ANY_FROM=1` to write the manifest entry without `from_version`, so a single entry upgrades every older installed version:

```bash
MODULE_ANY_FROM=1 ./scripts/build-custom-update-module-package.sh --from-version 0.6.6 --to-version 0.6.7
```

Output in `dist/modules/`:

| File | Use |
|------|-----|
| `custom_update-0.6.2.zip` | First installation: **Modules > Upload module** (root folder `custom_update/`) |
| `custom_update-0.6.2-update.zip` | Remote updates (root `modules/custom_update/`), referenced by the manifest. The manifest must never reference the plain `custom_update-0.6.2.zip`: its root folder is not an allowed path and the update fails with "Disallowed path" |

The manifest receives the latest module entry, with the `sha256` of the update ZIP (and a `signature` when
`CUSTOM_UPDATE_SIGNING_KEY_FILE` is set).

## Publishing on GitHub

All files of a release must be assets of the **same** release, because the manifest is read from the latest
release and `asset_name` is resolved against its assets.

> **Core asset publication is pending a distribution-rights decision.** Core ZIPs in `dist/` contain
> complete Perfex CRM files, not just the patches in `security/`. Do not upload core ZIPs to a public
> GitHub release until redistribution rights have been confirmed and publication has been explicitly
> approved. The core commands below are conditional instructions, not authorization to publish.

```bash
# current core + module release, or when the core changes
./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates v3.4.3

# module only (core already published and unchanged)
./scripts/upload-github-release-assets.sh --only module antwal/perfex-crm-updates v0.8.3

# module only, with a manifest stripped of every core key (custom_update 0.8.9 and later)
./scripts/upload-github-release-assets.sh --only module --module-only-manifest antwal/perfex-crm-updates v0.8.9
```

`--module-only-manifest` uploads a copy of `dist/update-manifest.json` that keeps only
`module_latest_version`, `module_packages`, `module_package` and `module_additional_data`; the local
manifest is not changed. Installations still running 0.8.8 then no longer see core offers either.
Releases created with `--only module` are titled `Custom Update Channel <tag>`.

The upload script also publishes the matching first-install `custom_update-<version>.zip` (not listed in the manifest) so new installations can download the module from the release page and install it with Setup > Modules > Upload module.

When the latest release carries no module data, the module looks through older releases (up to 5 pages
of 4 releases) for it. The module build script writes `"module": "custom_update"` in its manifest entry.
To rehearse a publication without
touching GitHub, use the [GitHub Releases emulation](../server/github-release/README.md).

The upload script creates a missing current release and marks it as the repository's **latest**
release. Do not use it to create a historical release; the initial core chain below marks the
historical `v3.4.2` release as non-latest.

### Publishing the initial core update chain to GitHub

Publish the older core step as a release before publishing the latest manifest. The first release
can contain just the update ZIP; when the current release has no compatible core package, the module
searches older releases and can resolve a package from its asset name without a manifest.

```bash
gh release create v3.4.2 \
  --latest=false \
  --repo antwal/perfex-crm-updates \
  --title "Perfex CRM v3.4.2" \
  --notes "Core update package from 3.4.1 to 3.4.2."
gh release upload v3.4.2 \
  dist/perfex-crm-update-from-3.4.1-to-3.4.2.zip \
  --repo antwal/perfex-crm-updates
```

This asset-name fallback has no manifest checksum or signature. GitHub channels
configured to require SHA-256 or a signing key will reject the package. For those
channels, publish a release-specific manifest with a valid `sha256` (and
`signature`, when required) for the historical package instead of relying on
asset-name fallback.

Then publish the current release, whose manifest contains only the 3.4.2-to-3.4.3 core package
and the latest module package:

```bash
./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates v3.4.3
```

When the upload script creates a release, it explicitly marks it as latest. If
`v3.4.3` already exists, mark it explicitly with:

```bash
gh release edit v3.4.3 --repo antwal/perfex-crm-updates --latest
gh api repos/antwal/perfex-crm-updates/releases/latest --jq .tag_name
```

Confirm that the API reports `v3.4.3` before announcing the channel. The historical
`v3.4.2` release must remain non-latest.

Do not upload `core-history-342.json` as a substitute for the older GitHub release: `core_history`
is the history mechanism for HTTPS server channels. Keep the 3.4.2 release available so installations
starting at 3.4.1 can find and apply that first step before checking again for 3.4.3.

## Publishing on a server

Copy the files referenced by the manifest next to `update-manifest.json`:

```bash
scp dist/update-manifest.json dist/modules/custom_update-0.6.2-update.zip user@server:/var/www/updates/perfex/
```

Then add the channel with the base URL (`https://updates.example.com/perfex`). See [channels.md](channels.md).
Publish any `core-history-*.json` files listed in `core_history` and the ZIPs
they reference in the same folder. The core builder archives the previous
manifest entry when creating the next core package; keep older history files and
assets available.

## Checks before publishing

- `php -l` on the changed PHP files and the module tests in `modules/custom_update/tests/`;
- the module update ZIP contains only `modules/custom_update/`, including `migrations/<NNN>_version_<NNN>.php`
  and `custom_update.php` whose `Version:` header equals the manifest `to_version`;
- the published manifest has one module entry with `sha256` (use `--module-only-manifest` for module releases);
- test the channel from a staging Perfex installation with **Check all channels** before announcing the release.
