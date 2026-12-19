# Custom Update Channel Module

This module extends the Perfex system update page (`admin/settings?group=update`) with a list of update channels of three types: **GitHub Releases** (`owner/repository`), **Private server (public access)** and **Private server (purchase code)**, managed from the settings page. Each channel is checked and applied individually.

The module updates **modules only**. Since 0.9.0 it offers updates for every installed Perfex module, active or disabled, when a channel publishes a package for it; it never installs new modules. Since 0.8.9 Perfex core updates and the manual ZIP upload are removed: core files installed by earlier versions are left unchanged; use the official Perfex update for the core.

After **Check all channels**, a card per channel lists one row per offered module with its current and new version, notes and state: **Disabled** for a disabled module (installing does not activate it), **Blocked** with the reason when a requirement is not met, **Selected** for the chosen update. The new version links to the GitHub release that carries its package. For each module the offer of the highest-priority channel is selected; other channels offering the same version show *Also offered by*. **Select** on a row changes the selection without installing. Use **Download and Install** separately to apply the selected update, one module at a time. When `custom_update` itself has an update, the page suggests installing it first.

## GitHub Remote Channel Contract

- Each GitHub channel requires:
  - `GitHub owner`
  - `GitHub repository`
- The module checks `GET /repos/{owner}/{repo}/releases/latest` and loads recent releases only to search older packages (history); they are not listed in the UI.
- Every release must carry the manifest asset (`update-manifest.json`) with a non-empty
  `module_packages` list; each entry names its `module`. Notes, requirements and integrity
  metadata belong to each entry. Packages are no longer matched by release asset file name.
  Module notes are Markdown copied from the matching version section in this
  module's `CHANGELOG.md` and are rendered safely in the update screen. See
  [the manifest reference](../../docs/manifest.md).
- Unknown keys, including former core keys and the forms retired in 0.9.0 (singular `module_package`, top-level `module_additional_data`), are ignored without notice. An invalid entry of an installed module is discarded alone and listed in the channel card with its reason.
- The former **Updates to show** option was removed. Migration 0.8.9 drops it from existing channels and disables channels that were set to *Core only*; they stay listed and can be enabled again.
- **Additional package download hosts** (optional): permits GitHub package URLs from exact HTTPS hosts outside GitHub. `github.com`, `objects.githubusercontent.com`, and `release-assets.githubusercontent.com` are always allowed. Enter host names only, one per line or comma-separated; use `host:port` for explicit ports. Wildcards and URL credentials are rejected, query strings are allowed, and every redirect is checked against the same allowlist. Matching `asset_name` release assets take precedence over a manifest URL. Allowlisting a host does not verify package contents, so prefer a SHA-256 checksum or signature for external packages.
- When installed modules have no offer in the latest release, older releases are searched (at most 5 pages of 4 releases) until every installed module has one; drafts, prereleases and releases without a readable manifest are skipped. Timeouts, API errors and rate limits may interrupt the search; unauthenticated GitHub API calls are limited to 60 requests per hour.
- A package may write only inside the folder of the module it updates (`modules/<module>/`); any other path, including Perfex core paths and other modules, rejects the whole package. The ZIP must contain the module's main file (`modules/<module>/<module>.php`) whose `Version:` header equals the manifest `to_version`. An optional `Requires at least:` header (`X.Y.Z` or `X.Y.*`) is checked against the Perfex version before extraction; an invalid value blocks the installation. See the [ZIP path policy](../../docs/README.md#zip-path-policy) and [publishing](../../docs/publishing.md#minimum-perfex-version).
- Entries may declare `requires` on other installed modules; an unmet requirement or a module that still needs **Upgrade database** blocks the offer. See [the manifest reference](../../docs/manifest.md#requirements-between-modules).

> **Security notice:** beyond the path policy, the version header and the optional checksum and signature, the module performs no check on the content of module files. Only add channels and download hosts you trust, and prefer `require_checksum` or a public key.

## Private Server Channels

Two additional channel types serve updates from your own HTTPS server:

- **Private server (public access)**: no authentication.
- **Private server (purchase code)**: the purchase code is sent as `Authorization: Bearer <code>` plus `X-Site-Url: <crm url>`. It is stored encrypted, never shown again in the UI, and sent only to the configured server (never followed across redirects to other hosts).

Server contract (base URL such as `https://updates.example.com/perfex`):

- `GET <base>/update-manifest.json` returns the same manifest used for GitHub releases.
- A manifest package entry is resolved either from `asset_name` (downloaded from `<base>/<asset_name>`) or from an absolute `url`/`download_url`, which must be an `https` URL on the same host and port as the base URL.
- Redirects must remain on the configured host and port.
- Respond with HTTP `401`/`403` when the purchase code is not valid.

## Aggregated Check and Cache

- **Check all channels** queries every enabled channel sequentially and shows which ones offer updates. The download icon on a row selects that channel's offers already on the page, or performs a non-forced check that may use the cache. Neither it nor **Select** on a card installs anything; use **Download and Install** separately.
- Successful results are cached per channel for 15 minutes. The cache is skipped when any installed module, its version or its state changed, saving a channel clears its cached result, and the per-row check button always bypasses it. Applying an update always re-resolves the offer from the channel. Migration 0.9.0 clears the cached results of earlier versions.

## Package Integrity and Signatures

Module package entries can include:

- `sha256`: lowercase hex SHA-256 of the ZIP;
- `signature`: base64 Ed25519 detached signature of that lowercase hex SHA-256 string.

Channel options: **Require SHA-256 checksum** refuses packages without `sha256`; **Signing public key** (base64 Ed25519) additionally requires a valid `signature` (needs the PHP `sodium` extension). Verification happens right after download and before extraction; failing files are deleted.

Generate keys and signatures with `php scripts/custom-update-sign.php keygen <secret-file>` and `... sign <secret-file> <package.zip>`; keep the secret key out of the repository. The module build script always writes `sha256` and adds `signature` when `CUSTOM_UPDATE_SIGNING_KEY_FILE` is set.

## Installation

**Download and Install** asks to confirm the module, its current and new version and the channel, then:

1. takes an exclusive lock in the temporary folder; a second update started meanwhile is refused (*Another update is already running*);
2. resolves the offer again from the channel (cached results are never trusted) and checks that the installed version, the target version and the module requirements still match; otherwise nothing is downloaded;
3. checks that every file and folder under `modules/<module>/` is writable;
4. downloads the ZIP, verifies checksum/signature, validates paths, the `Version:` header and the optional `Requires at least:` header;
5. extracts the files, resets OPcache and runs the module database migrations; a failed migration is reported as a failed update and leaves the module waiting for **Upgrade database**;
6. writes the outcome to **Utilities > Activity Log**, then removes the temporary ZIP and releases the lock, also on failure.

No backup is made. If an extraction is interrupted, the module folder can be left inconsistent: restore it by uploading the contents of the module install ZIP (`<module>-<version>.zip`) to `modules/<module>/` via FTP or your hosting file manager, then run **Upgrade database** from **Setup > Modules** if requested. Until then, the offers of that module and of modules that require it stay blocked.

## Channels Added by Other Modules

Since 1.0.0 other modules can add a preconfigured channel of the built-in types through
`custom_update_register_channel()`. Such a channel shows **Added by <module>** under its name, or
*(module not installed)* when that module is gone, and stays fully editable. It is kept when the module is
deactivated and deleted when the module is uninstalled. The table holds at most 25 channels in total. See
`docs/integration.md` in the repository and the example module `install_example`.

## Priority

Channels are ordered with the up/down buttons. **Check all channels** selects, for each module, the offer of the first channel in that order; blocked offers are never selected.

## Release Notes

The module package builder selects the section in `CHANGELOG.md` matching the
module `Version` header and copies all of its content into
`module_packages[].additional_data`. Notes are shown only from the entry of each module. Include headings such as `Changed`,
`Fixed`, or `Added` and their complete lists. The update screen formats these
headings, bullet lists, bold/italic text, and inline code; embedded HTML is
escaped. A missing or empty section stops the build rather than publishing an
incomplete note.
