# Custom Update Channel Module

This module extends the Perfex system update page (`admin/settings?group=update`) with:
- a list of update channels of three types: **GitHub Releases** (`owner/repository`), **Private server (public access)** and **Private server (purchase code)**, managed from the settings page; each channel is checked and applied individually,
- a **Core only (Manual)** ZIP upload flow: only Perfex core files and the preinstalled Perfex modules can be written; `modules/custom_update` and other installed modules are refused (update them from a channel).

After **Check all channels**, a card per channel shows its details (notes, priority, dependencies); the **New version** of an available update links to the GitHub release that carries its package. The first channel by priority with an applicable update is selected; **Select** on another card changes the selection without installing. Use **Download and Install** separately to apply the selected update.

## GitHub Remote Channel Contract

- Each GitHub channel requires:
  - `GitHub owner`
  - `GitHub repository`
- The module checks `GET /repos/{owner}/{repo}/releases/latest` and loads recent releases only to search older packages (history); they are not listed in the UI.
- For automated package selection, release ZIP asset names should include the explicit range pattern:
  - `...from-<fromVersion>-to-<toVersion>...zip`
  - Example: `perfex-crm-update-from-3.4.1-to-3.4.2.zip`
- The manifest asset (`update-manifest.json`) defines `core_latest_version`,
  `core_packages`, `module_latest_version`, and `module_packages`. Notes and
  integrity metadata belong to each package. Module notes are Markdown copied
  from the matching version section in this module's `CHANGELOG.md` and are
  rendered safely in the update screen. See [the manifest reference](../../docs/manifest.md).
- When both package lists are present, the module version is a minimum
  prerequisite for the core update; update the module first if required.
- **Updates to show** (optional): limits a GitHub channel to *Core only* or *Modules only*. The default shows both. Private server channels have no such option because the server URL already decides what is offered.
- **Additional package download hosts** (optional): permits GitHub package URLs from exact HTTPS hosts outside GitHub. `github.com`, `objects.githubusercontent.com`, and `release-assets.githubusercontent.com` are always allowed. Enter host names only, one per line or comma-separated; use `host:port` for explicit ports. Wildcards and URL credentials are rejected, query strings are allowed, and every redirect is checked against the same allowlist. Matching `asset_name` release assets take precedence over a manifest URL; `depends_on.url` follows the same policy. Allowlisting a host does not verify package contents, so prefer a SHA-256 checksum or signature for external packages.
- A release may carry only core packages or only module packages. Looking for the missing kind of release context and looking for a compatible module package each scan at most 5 pages of 4 releases. The compatible core-step search has no page cap: it stops at a match, a short or empty page, or an error. Manifests are fetched once per check. Timeouts, API errors and rate limits may interrupt any search; unauthenticated GitHub API calls are limited to 60 requests per hour.
- Module package entries may carry an optional `module` field naming the module folder. When it is absent, `custom_update` is assumed. Only `custom_update` is updated for now; entries for other modules are ignored.
- Remote package ZIPs may write to the Perfex core paths, `modules/custom_update/`, preinstalled module names allowlisted by Perfex (even if their folders are absent), and other module folders recognized by Perfex and already present, whether active or inactive. These path checks do not guarantee module installation, activation or migration. See the [complete ZIP path policy](../../docs/README.md#zip-path-policy), including the stricter manual upload flow.

> **Security notice:** the module applies the same restricted path policy to every package and performs no other check on the content of module files beyond the optional checksum and signature. Only add channels and download hosts you trust, and prefer `require_checksum` or a public key.

## Private Server Channels

Two additional channel types serve updates from your own HTTPS server:

- **Private server (public access)**: no authentication.
- **Private server (purchase code)**: the purchase code is sent as `Authorization: Bearer <code>` plus `X-Site-Url: <crm url>`. It is stored encrypted, never shown again in the UI, and sent only to the configured server (never followed across redirects to other hosts).

Server contract (base URL such as `https://updates.example.com/perfex`):

- `GET <base>/update-manifest.json` returns the same manifest used for GitHub releases.
- A manifest package entry is resolved either from `asset_name` (downloaded from `<base>/<asset_name>`) or from an absolute `url`/`download_url`, which must be an `https` URL on the same host and port as the base URL.
- Redirects must remain on the configured host and port.
- Respond with HTTP `401`/`403` when the purchase code is not valid.
- Older core manifests can be listed by filename in `core_history`; publish them
  and their packages in the same channel folder.

## Aggregated Check and Cache

- **Check all channels** queries every enabled channel sequentially and shows which ones offer an update. The download icon on a row selects an applicable result already on the page, or performs a non-forced check that may use the cache. Neither it nor **Select** on a card installs anything; use **Download and Install** separately.
- Successful results are cached per channel for 15 minutes. The cache is skipped when the installed core/module version changed, and the per-row check button always bypasses it. Applying an update always re-resolves the package from the channel.

## Package Integrity and Signatures

Manifest package entries (core or module) can include:

- `sha256`: lowercase hex SHA-256 of the ZIP;
- `signature`: base64 Ed25519 detached signature of that lowercase hex SHA-256 string.

Channel options: **Require SHA-256 checksum** refuses packages without `sha256`; **Signing public key** (base64 Ed25519) additionally requires a valid `signature` (needs the PHP `sodium` extension). Verification happens right after download and before extraction; failing files are deleted. Packages found by scanning GitHub release assets have no checksum, so they are refused when a channel requires one. Manual ZIP uploads are not affected.

Generate keys and signatures with `php scripts/custom-update-sign.php keygen <secret-file>` and `... sign <secret-file> <package.zip>`; keep the secret key out of the repository. The module build script always writes `sha256` and adds `signature` when `CUSTOM_UPDATE_SIGNING_KEY_FILE` is set.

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
