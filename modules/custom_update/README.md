# Custom Update Channel Module

This module extends the Perfex system update page (`admin/settings?group=update`) with:
- a list of update channels (currently GitHub Releases owner/repository sources), managed from the settings page; each channel is checked and applied individually,
- a **Core only (Manual)** ZIP upload flow: only Perfex core files and the preinstalled Perfex modules can be written; `modules/custom_update` and other installed modules are refused (update them from a channel).

After **Check all**, a card per channel shows its details (notes, priority, dependencies); the **New version** of an available update links to the GitHub release that carries its package. The first channel by priority with an applicable update is selected; use **Select** on another card to apply that one instead.

## GitHub Remote Channel Contract

- Each GitHub channel uses only:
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
- A release may carry only core packages or only module packages. The module searches older releases (up to 5 pages of 4 releases, manifests fetched once per check) for the missing kind, so a newer module-only release does not hide a core update and a module several releases behind can still find its next package. Unauthenticated GitHub API calls are limited to 60 requests per hour.
- Module package entries may carry an optional `module` field naming the module folder. When it is absent, `custom_update` is assumed. Only `custom_update` is updated for now; entries for other modules are ignored.
- Package ZIPs may write to the Perfex core paths, to `modules/custom_update`, to the preinstalled Perfex modules and to the folder of any module installed in the current installation.

- **Testing against a fake GitHub server** (optional): define `CUSTOM_UPDATE_GITHUB_API_BASE` (an `http(s)` URL) in `application/config/app-config.php` to send the GitHub API calls to a test server, such as `./server/github-release.sh`. It is not configurable from the UI and must be removed after testing.

- **Testing real packages from dist**: run `./server/real-update.sh --github-release`
  and use a `fake/real-update` channel with the same API override. Choose
  *Modules only* for a module-only test. These packages modify the installation;
  use a backed-up test CRM. See [the real-update guide](../../server/real-update/README.md).

> **Security notice:** the module applies the same restricted path policy to every package and performs no other check on the content of module files beyond the optional checksum and signature. Only add channels you trust, and prefer `require_checksum` or a public key.

Planned for later releases: updating several installed modules from one manifest (modules that are not installed will be ignored) and an "Apply all" action.

## Private Server Channels

Two additional channel types serve updates from your own HTTPS server:

- **Private server (public access)**: no authentication.
- **Private server (purchase code)**: the purchase code is sent as `Authorization: Bearer <code>` plus `X-Site-Url: <crm url>`. It is stored encrypted, never shown again in the UI, and sent only to the configured server (never followed across redirects to other hosts).

Server contract (base URL such as `https://updates.example.com/perfex`):

- `GET <base>/update-manifest.json` returns the same manifest used for GitHub releases.
- A manifest package entry is resolved either from `asset_name` (downloaded from `<base>/<asset_name>`) or from an absolute `url`/`download_url`, which must be an `https` URL on the same host and port as the base URL.
- Respond with HTTP `401`/`403` when the purchase code is not valid.
- Older core manifests can be listed by filename in `core_history`; publish them
  and their packages in the same channel folder.

## Aggregated Check and Cache

- **Check all channels** queries every enabled channel sequentially and shows which ones offer an update; use the download button on a row to select its update, then apply it.
- Successful results are cached per channel for 15 minutes. The cache is skipped when the installed core/module version changed, and the per-row check button always bypasses it. Applying an update always re-resolves the package from the channel.

## Package Integrity and Signatures

Manifest package entries (core or module) can include:

- `sha256`: lowercase hex SHA-256 of the ZIP;
- `signature`: base64 Ed25519 detached signature of that lowercase hex SHA-256 string.

Channel options: **Require SHA-256 checksum** refuses packages without `sha256`; **Signing public key** (base64 Ed25519) additionally requires a valid `signature` (needs the PHP `sodium` extension). Verification happens right after download and before extraction; failing files are deleted. Packages found by scanning GitHub release assets have no checksum, so they are refused when a channel requires one. Manual ZIP uploads are not affected.

Generate keys and signatures with `php scripts/custom-update-sign.php keygen <secret-file>` and `... sign <secret-file> <package.zip>`; keep the secret key out of the repository. The module build script always writes `sha256` and adds `signature` when `CUSTOM_UPDATE_SIGNING_KEY_FILE` is set.

## Priority

Channels are ordered with the up/down buttons. "Check all" auto-selects the first channel in that order that offers an applicable update.

## Release Notes

The module package builder selects the section in `CHANGELOG.md` matching the
module `Version` header and copies all of its content into
`module_packages[].additional_data`. Include headings such as `Changed`,
`Fixed`, or `Added` and their complete lists. The update screen formats these
headings, bullet lists, bold/italic text, and inline code; embedded HTML is
escaped. A missing or empty section stops the build rather than publishing an
incomplete note.
