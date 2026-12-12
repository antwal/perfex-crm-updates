# Custom Update Channel Module

This module extends the Perfex system update page (`admin/settings?group=update`) with a list of update channels of three types: **GitHub Releases** (`owner/repository`), **Private server (public access)** and **Private server (purchase code)**, managed from the settings page. Each channel is checked and applied individually.

Since 0.8.9 the module updates **modules only** (currently the `custom_update` module itself). Perfex core updates and the manual ZIP upload were removed: core files installed by earlier versions are left unchanged; use the official Perfex update for the core.

After **Check all channels**, a card per channel shows its details (versions, package and release notes); the **New version** of an available update links to the GitHub release that carries its package. The first channel by priority with an applicable update is selected; The selected channel has a blue card border and a highlighted row in the channel table. **Select** on another card changes the selection without installing. Use **Download and Install** separately to apply the selected update.

## GitHub Remote Channel Contract

- Each GitHub channel requires:
  - `GitHub owner`
  - `GitHub repository`
- The module checks `GET /repos/{owner}/{repo}/releases/latest` and loads recent releases only to search older packages (history); they are not listed in the UI.
- Without a manifest, release ZIP asset names must start with the module name and include the explicit range pattern:
  - `<module>-from-<fromVersion>-to-<toVersion>.zip`
  - Example: `custom_update-from-0.8.9-to-0.9.0.zip`
- The manifest asset (`update-manifest.json`) defines `module_latest_version`
  and `module_packages`. Notes and integrity metadata belong to each package.
  Module notes are Markdown copied from the matching version section in this
  module's `CHANGELOG.md` and are rendered safely in the update screen. See
  [the manifest reference](../../docs/manifest.md).
- Core keys (`core_latest_version`, `latest_version`, `core_packages`, `packages`, `package`, `core_history`, `depends_on`, `core_patch`) are ignored; when a manifest contains any of them, the result card shows *This channel also publishes core data, which is ignored.*
- The former **Updates to show** option was removed. Migration 0.8.9 drops it from existing channels and disables channels that were set to *Core only*; they stay listed and can be enabled again.
- **Additional package download hosts** (optional): permits GitHub package URLs from exact HTTPS hosts outside GitHub. `github.com`, `objects.githubusercontent.com`, and `release-assets.githubusercontent.com` are always allowed. Enter host names only, one per line or comma-separated; use `host:port` for explicit ports. Wildcards and URL credentials are rejected, query strings are allowed, and every redirect is checked against the same allowlist. Matching `asset_name` release assets take precedence over a manifest URL; `depends_on.url` follows the same policy. Allowlisting a host does not verify package contents, so prefer a SHA-256 checksum or signature for external packages.
- When the latest release carries no module data, older releases are searched; looking for that release and looking for a compatible module package each scan at most 5 pages of 4 releases. Manifests are fetched once per check. Timeouts, API errors and rate limits may interrupt any search; unauthenticated GitHub API calls are limited to 60 requests per hour.
- Module package entries may carry an optional `module` field naming the module folder. When it is absent, `custom_update` is assumed. Only `custom_update` is updated for now; entries for other modules are ignored.
- A package may write only inside the folder of the module it updates (`modules/custom_update/`); any other path, including Perfex core paths and other modules, rejects the whole package. The ZIP must contain the module's main file (`modules/custom_update/custom_update.php`) whose `Version:` header equals the manifest `to_version`. See the [ZIP path policy](../../docs/README.md#zip-path-policy).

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

- **Check all channels** queries every enabled channel sequentially and shows which ones offer an update. The download icon on a row selects an applicable result already on the page, or performs a non-forced check that may use the cache. Neither it nor **Select** on a card installs anything; use **Download and Install** separately.
- Successful results are cached per channel for 15 minutes. The cache is skipped when the installed module version changed, and the per-row check button always bypasses it. Applying an update always re-resolves the package from the channel.

## Package Integrity and Signatures

Module package entries can include:

- `sha256`: lowercase hex SHA-256 of the ZIP;
- `signature`: base64 Ed25519 detached signature of that lowercase hex SHA-256 string.

Channel options: **Require SHA-256 checksum** refuses packages without `sha256`; **Signing public key** (base64 Ed25519) additionally requires a valid `signature` (needs the PHP `sodium` extension). Verification happens right after download and before extraction; failing files are deleted. Packages found by scanning GitHub release assets have no checksum, so they are refused when a channel requires one.

Generate keys and signatures with `php scripts/custom-update-sign.php keygen <secret-file>` and `... sign <secret-file> <package.zip>`; keep the secret key out of the repository. The module build script always writes `sha256` and adds `signature` when `CUSTOM_UPDATE_SIGNING_KEY_FILE` is set.

## Installation

**Download and Install** asks for confirmation, then:

1. takes an exclusive lock in the temporary folder; a second update started meanwhile is refused (*Another update is already running*);
2. resolves the package again from the channel (cached results are never trusted);
3. checks that every file and folder under `modules/<module>/` is writable;
4. downloads the ZIP, verifies checksum/signature, validates paths and the `Version:` header;
5. extracts the files, resets OPcache and runs the module database migrations;
6. writes the outcome to **Utilities > Activity Log**, then removes the temporary ZIP and releases the lock, also on failure.

No backup is made. If an extraction is interrupted, the module folder can be left inconsistent: restore it by uploading the contents of the module install ZIP (`custom_update-<version>.zip`) to `modules/custom_update/` via FTP or your hosting file manager, then run **Upgrade database** from **Setup > Modules** if requested.

## Priority

Channels are ordered with the up/down buttons. **Check all channels** auto-selects the first channel in that order that offers an applicable update.

## Release Notes

The module package builder selects the section in `CHANGELOG.md` matching the
module `Version` header and copies all of its content into
`module_packages[].additional_data`. Include headings such as `Changed`,
`Fixed`, or `Added` and their complete lists. The update screen formats these
headings, bullet lists, bold/italic text, and inline code; embedded HTML is
escaped. A missing or empty section stops the build rather than publishing an
incomplete note.
