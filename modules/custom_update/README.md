# Custom Update Channel Module

This module extends the Perfex system update page (`admin/settings?group=update`) with:
- a list of update channels (currently GitHub Releases owner/repository sources), managed from the settings page; each channel is checked and applied individually,
- a ZIP upload update flow with a restricted core-only policy.

## GitHub Remote Channel Contract

- Each GitHub channel uses only:
  - `GitHub owner`
  - `GitHub repository`
- The module checks `GET /repos/{owner}/{repo}/releases/latest` and also loads recent releases for update context in UI.
- For automated package selection, release ZIP asset names should include the explicit range pattern:
  - `...from-<fromVersion>-to-<toVersion>...zip`
  - Example: `perfex-crm-update-from-3.4.1-to-3.4.2.zip`
- Optional manifest asset (`update-manifest.json`) can define:
  - core metadata: `latest_version`, `packages`, `depends_on`
  - module metadata: `module_latest_version`, `module_package` / `module_packages`
  for dependency-aware core and `custom_update` module updates.
- Self-update is allowed only for `modules/custom_update` in addition to core/default Perfex paths.

## Private Server Channels

Two additional channel types serve updates from your own HTTPS server:

- **Private server (public access)**: no authentication.
- **Private server (purchase code)**: the purchase code is sent as `Authorization: Bearer <code>` plus `X-Site-Url: <crm url>`. It is stored encrypted, never shown again in the UI, and sent only to the configured server (never followed across redirects to other hosts).

Server contract (base URL such as `https://updates.example.com/perfex`):

- `GET <base>/update-manifest.json` returns the same manifest used for GitHub releases.
- A manifest package entry is resolved either from `asset_name` (downloaded from `<base>/<asset_name>`) or from an absolute `url`/`download_url`, which must be an `https` URL on the same host and port as the base URL.
- Respond with HTTP `401`/`403` when the purchase code is not valid.
- Only manifest-listed packages are used; there is no release-history scanning for these channels.

## Aggregated Check and Cache

- **Check all channels** queries every enabled channel sequentially and shows which ones offer an update; use the download button on a row to select its update, then apply it.
- Successful results are cached per channel for 15 minutes. The cache is skipped when the installed core/module version changed, and the per-row check button always bypasses it. Applying an update always re-resolves the package from the channel.
