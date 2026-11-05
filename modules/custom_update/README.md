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
