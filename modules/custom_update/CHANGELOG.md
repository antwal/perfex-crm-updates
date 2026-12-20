# Changelog

All notable changes to this module are documented in this file.

## [1.0.3] - 2026-12-20

### Fixed
- Show channel, download, integrity and installation errors in the administrator's language instead of English on the System Update page and in the stored channel status. Errors returned by the channel API to other modules and activity-log entries stay in English.
- Add migration file `103` to match module version `1.0.3`.

## [1.0.2] - 2026-12-20

### Fixed
- Run the 1.0.0 channel-owner migration even when the previous schema class is already loaded during a self-update.
- Display database migration errors as readable text instead of HTML entities.
- Add migration file `102` to match module version `1.0.2`.

## [1.0.1] - 2026-12-19

### Added
- Add migration file `101` to match module version `1.0.1`.

### Fixed
- Add localized enable and disable labels for update-channel actions.

## [1.0.0] - 2026-12-19

### Added
- Public PHP API for other modules to add preconfigured channels of the built-in types (`github`, `http`, `license`): `custom_update_api_version()` (returns `1`), `custom_update_register_channel()`, `custom_update_update_channel()` and `custom_update_unregister_channels()`. Channel mutations never throw and return structured success/error results.
- `custom_update_register_channel()` adds a channel only if the module has no channel with that key, so a channel edited by the administrator is never overwritten; `custom_update_update_channel()` changes its type and settings, keeps its name, state and priority, and clears its cached check.
- Store the owning module and key of a channel (`owner_module`, `owner_key`, added by migration `100`) and show "Added by <module>" under its name, with "(module not installed)" when the module was removed. These channels remain fully editable.
- Delete the channels of a module when Perfex uninstalls it (`module_uninstalled`); deactivating a module keeps its channels.
- Add the example module `install_example` 0.1.0 (not released) and the integration guide `docs/integration.md`.
- Add the `Module URI`, `Author` and `Author URI` headers shown in the Perfex modules list.
- Add migration file `100` to match module version `1.0.0`.

### Changed
- Enforce the limit of 25 channels in the channel model, for the settings page and the API alike.
- Return structured cleanup results from `custom_update_unregister_channels()` and report failed channel deletions instead of treating them as zero deletions.

## [0.9.0] - Unreleased


### Added
- Offer updates for every installed Perfex module, including disabled ones, from the existing channels: each channel card lists one row per module with its versions, notes and its own install button.
- Preselect the offer of the highest-priority channel for each module and show which other channels offer the same version.
- Support the optional `requires` field of a manifest entry (`min_version` included, `max_version_exclusive` excluded): an unmet requirement blocks that offer with a translated reason; a disabled dependency only shows a warning. Mutual requirements are not resolved.
- Block the offers of a module that still needs its database upgrade, and the offers that require such a module.
- Check the `Requires at least:` header of the downloaded module against the Perfex version before extraction (`X.Y.Z` or `X.Y.*`); an invalid header blocks the installation. The header stays optional.
- List discarded manifest entries of installed modules in the channel card with a translated reason, and count the entries without a valid module name.
- Validate the optional release descriptor `modules/<module>/release.json` in the package builder and never package it; the builder accepts `--module` for other modules.
- Add migration file `090` to match module version `0.9.0`.

### Changed
- Require a non-empty `module_packages` list and an explicit `module` name in every entry; an invalid entry discards only that package (versions, checksum, field types, `requires`, asset name, download source or URL policy) instead of the whole channel.
- Versions must use `X.Y.Z` with one digit per component, in manifests and in the package builder.
- Show the release notes of an offer only from the `additional_data` of its own entry.
- Install exactly the confirmed module, source and target version, resolved again under the lock; a changed or blocked offer is refused without downloading.
- Report a failed module database migration as a failed update.
- Search older GitHub releases only for installed modules that still have no offer, and stop as soon as none is missing.
- Clear cached channel checks during the upgrade, because they describe a single package.
- Clear the cached check of a channel when its settings are saved, so the next check uses them.

### Removed
- Retire the legacy manifest forms: the singular `module_package`, entries implicitly attributed to `custom_update`, numeric versions, top-level release notes and the package lookup by release asset filename without a manifest.
- Remove the recognition of core manifest keys and the informational note about ignored core data.

## [0.8.9] - Unreleased

### Removed
- Core updates are no longer supported: remove the manual core ZIP upload, core package resolution, core history and `depends_on` handling. Core files installed by earlier versions are left unchanged; use the official Perfex update for the core.
- Remove the GitHub channel option **Updates to show**. Core-only GitHub channels are disabled during the upgrade and stay listed so they can be enabled again.
- Remove the `before_perform_update` hook call, which belongs to the Perfex core update.

### Changed
- Read only `module_latest_version`, `module_packages` and `module_package` from manifests; core keys are ignored and the result card shows an informational note.
- Restrict every package to the folder of the module it updates (`modules/custom_update/`) and require its `Version:` header to match the manifest `to_version`.
- Check write permissions only inside the module folder.
- Show the update panel without tabs and with native Perfex classes only, highlight the selected channel with a blue card border and a highlighted table row, and confirm the module, current and target version before installing.
- Clear cached channel check results and the last check time during the upgrade, because they may describe core packages.

### Added
- Refuse a concurrent installation with a non-blocking lock in the temporary folder.
- Record successful and failed module updates in the Perfex activity log.
- Add `--module-only-manifest` to the release upload script to publish manifests without core keys.
- Add migration file `089` to match module version `0.8.9`.

## [0.8.8] - Unreleased

### Changed
- Identify channel checks and downloads as `Custom-Update-Channel/<module-version>`, without the core version or CRM URL in the User-Agent.
- Clarify channel labels, selection versus installation, allowed package paths and the separate GitHub history search limits in the documentation.

### Fixed
- Send the configured User-Agent explicitly when downloading GitHub packages.
- Use a channel-neutral error when update data does not provide a usable latest version.
- Correct the recorded date of version 0.3.0 to 2026-11-05.

### Added
- Show a localized, non-blocking warning when neither module version source is usable, alongside cached results, errors and multi-channel summaries.
- Preserve that warning once on the dashboard after a successful update, without replacing other session messages.
- Add isolated regressions for User-Agent construction, warning responses and dashboard rendering, plus checksum-only integrity coverage.
- Add migration file `088` to match module version `0.8.8`.

## [0.8.7] - Unreleased

### Fixed
- Show the write-permission error as localized plain text with line breaks and identify the first file that is not writable, without suggesting an inferred server user or permission commands.
- Preserve line breaks in alert messages without interpreting server-provided HTML.

### Added
- Add regression coverage for controller write-permission errors and evaluated permission-message translations.
- Add migration file `087` to match module version `0.8.7`.

## [0.8.6] - Unreleased

### Added
- Allow the integrity regression test to verify signed package artifacts from a specified directory.
- Add migration file `086` to match module version `0.8.6`.

## [0.8.5] - Unreleased

### Changed
- Add translations for the additional package download host settings to every shipped language.

### Added
- Add a regression test that checks language-key parity against English.
- Add migration file `085` to match module version `0.8.5`.

## [0.8.4] - Unreleased

### Security
- Restrict GitHub package URLs and every redirect to HTTPS destinations on the channel's exact-host allowlist; validate dependency URLs and resolved packages.
- Render error messages as text so untrusted server or package errors cannot inject HTML into the admin page.

### Added
- Add per-channel additional download hosts for trusted external package storage, while always allowing GitHub's release hosts.
- Add regression coverage for URL allowlists, asset-name precedence, dependency URLs and redirect restrictions.
- Add migration file `084` to match module version `0.8.4`.

### Removed
- Remove unused package-resolution and formatting code.

## [0.8.3] - Unreleased

### Added
- Added Apache License 2.0 and NOTICE files to the module distribution.
- Added SPDX license identifier to the module entry point.
- Added migration file `083` to match module version `0.8.3`.

## [0.8.2] - Unreleased

### Fixed
- Treat an empty JSON object from a private update server as having no updates.

### Added
- Added migration file `082` to match module version `0.8.2`.

## [0.8.1] - Unreleased

### Removed
- Removed internal testing instructions and roadmap notes from the official module README.

### Added
- Added migration file `081` to match module version `0.8.1`.

## [0.8.0] - Unreleased

### Changed
- The "Download and Install" button now shows the selected channel name in parentheses instead of its source.
- Added migration file `080` to match module version `0.8.0`.

## [0.7.9] - Unreleased

### Fixed
- Update blocks respect the channel scope: a core-only channel no longer shows the custom_update module block, and a modules-only channel no longer shows the Core block.
- Added migration file `079` to match module version `0.7.9`.

## [0.7.8] - Unreleased

### Changed
- The apply button now reads "Download and Install" followed by the selected repository in parentheses.
- Update blocks (Core, module, versions, package, notes, dependency and priority notices), the HTTP server label and the controller messages are now translatable instead of hard-coded English.
- Completed the translations of every language file shipped with the module (same keys as English); removed unused keys.
- Added migration file `078` to match module version `0.7.8`.

## [0.7.7] - Unreleased

### Changed
- Update cards: the channel name is followed by a colon and the source, and the GitHub release list is no longer shown.
- The "New version" of an available update links to the GitHub release that carries its package.
- Added migration file `077` to match module version `0.7.7`.

## [0.7.6] - Unreleased

### Changed
- Renamed the manual tab to "Core only (Manual)"; manual uploads are now strictly core only and refuse `modules/custom_update` and installed third-party modules (channel updates keep their policy).
- Update details are shown as one card per channel, with a Select button to choose which update to apply; the apply button names the selected channel.
- Check all keeps its summary and no longer shows the "Custom update available" message.
- Added migration file `076` to match module version `0.7.6`.

## [0.7.5] - Unreleased

### Changed
- Channels table: the actions column is now 20% wide.
- Added migration file `075` to match module version `0.7.5`.

## [0.7.4] - Unreleased

### Changed
- Channels table: the actions column is 15% wide and the icons are a single group again, wrapping according to the available width.
- Added migration file `074` to match module version `0.7.4`.

## [0.7.3] - Unreleased

### Changed
- Channels table: the actions column is narrower and always uses two rows of icons, and the part of the type in parentheses goes on its own line.
- Added migration file `073` to match module version `0.7.3`.

## [0.7.2] - Unreleased

### Changed
- Remove the "Available" column from the channels table; the update details are shown below the table after a check.
- Added migration file `072` to match module version `0.7.2`.

## [0.7.1] - Unreleased

### Added
- Optional `CUSTOM_UPDATE_GITHUB_API_BASE` constant (set in `app-config.php`) to point GitHub channels at a test server such as the fake GitHub Releases server; it is not configurable from the UI.
- Added migration file `071` to match module version `0.7.1`.

## [0.7.0] - Unreleased

### Added
- Optional "Updates to show" scope (core only or modules only) for GitHub channels.
- Optional `module` field in `module_packages` entries (default `custom_update`); entries for other modules are ignored.
- Package paths may target the folder of any module installed in the current installation, with a security notice in the README.
- Added migration file `070` to match module version `0.7.0`.

### Fixed
- A newer module-only release no longer hides core updates published in earlier releases.
- A module that is several releases behind finds its next package by reading older release manifests.

## [0.6.9] - Unreleased

### Changed
- Render module release notes from the matching `CHANGELOG.md` section.
- Format changelog headings, lists, and inline styles safely in the update screen.
- Added migration file `069` to match module version `0.6.9`.

## [0.6.8] - Unreleased

### Changed
- Support core and module package manifests with per-package release notes.
- Require the stated minimum module version before applying a core update when both packages are published together.
- Find older core packages using paginated GitHub releases or a server history index, preserving their integrity metadata.
- Added migration file `068` to match module version `0.6.8`.

## [0.6.7] - Unreleased

### Changed
- "You are already using the latest version." is now shown only inside the **Core** and **custom_update module** blocks when they are up to date; the generic message above the output was removed and the text no longer says "custom".
- Added migration file `067` to match module version `0.6.7`.

## [0.6.6] - Unreleased

### Changed
- Remote check output redesigned into distinct blocks: source header, **Core** (current version, new version, package, `additional_data`) and **custom_update module** (current version, new version, package, `module_additional_data`).
- Notes are shown only for a pending update; a priority notice explains that the core update is applied first when both are pending.
- Added migration file `066` to match module version `0.6.6`. (Version `0.6.5` already ships migration `065`.)

## [0.6.5] - Unreleased

### Fixed
- Added no-op migration files `031`-`039`, `041`-`049`, `051`-`059` so the database can be upgraded from old versions (for example 0.2.6) without hitting the "migration sequence gap" error.
- Added migration file `065` to match module version `0.6.5`.

## [0.6.4] - Unreleased

### Fixed
- Module self-update now runs the module database migrations right after extraction (module headers were cached with the old version, so nothing ran).

### Added
- Manifest field `module_additional_data`: the note for the module update. The core and module notes are shown separately, each in a labelled box with its version range, only for the selected target.
- `MODULE_NOTE` environment variable in the module build script to set `module_additional_data`.
- Tests for the release note rendering.
- Added migration file `064` to match module version `0.6.4`.

## [0.6.3] - Unreleased

### Changed
- Test release identical to 0.6.2 in code, used only to verify remote self-updates from a release channel.
- Added no-op migration file `063` to match module version `0.6.3`.

## [0.6.2] - Unreleased

### Removed
- The "Latest Version" box; the update state is already shown in the channel table and messages.
- Added no-op migration file `062` to match module version `0.6.2`.

## [0.6.1] - Unreleased

### Removed
- The "Your custom version" box: the default current-version field already reflects the custom version after an update.
- Added no-op migration file `061` to match module version `0.6.1`.

## [0.6.0] - Unreleased

### Added
- Package integrity: manifest entries may declare `sha256` and `signature` (Ed25519 over the lowercase hex SHA-256); the downloaded ZIP is verified before extraction and deleted on failure.
- Per-channel options: **Require SHA-256 checksum** and **Signing public key** (a configured key makes checksum and a valid signature mandatory).
- The sodium extension is required only when a channel has a public key.
- Priority: channels show their order (#), and "Check all" automatically selects the highest-priority channel that offers an applicable update.
- `scripts/custom-update-sign.php` (keygen/sign) and automatic `sha256` (plus optional `signature` via `CUSTOM_UPDATE_SIGNING_KEY_FILE`) in the module manifest entry written by the build script.
- Added no-op migration file `060` to match module version `0.6.0`.

## [0.5.0] - Unreleased

### Added
- **Check all channels** button: checks every enabled channel one request at a time and summarizes how many have updates.
- Per-channel result cache (`last_result` column, 15 minute TTL): "Check all" and the new per-row select button reuse a fresh result instead of contacting the server again; the per-row check button always forces a fresh check.
- The cache is ignored when the installed core or module version changed, and error results are never cached.
- New "Available" column listing the package offered by each channel and a select button to prepare applying it.
- Migration `050` adds the cache column to existing installations (also applied lazily on load).

## [0.4.0] - Unreleased

### Added
- Channel type **Private server (public access)**: HTTPS base URL serving `update-manifest.json` and package ZIPs.
- Channel type **Private server (purchase code)**: same as above with `Authorization: Bearer <purchase code>` and `X-Site-Url` headers; the code is stored encrypted and never returned to the browser (blank on edit keeps the current code).
- Download URLs from these servers must be `https` on the configured host; redirects are limited to `https` and credentials are not forwarded to other hosts.
- Unit tests for the HTTP provider and the extended channel factory.
- Added no-op migration file `040` to match module version `0.4.0`.

## [0.3.0] - Unreleased

### Added
- Update channels: a user-managed list (table `custom_update_channels`) of update sources, each checked and applied independently from the update settings page.
- Channel management UI: add, edit, delete, enable/disable and reorder channels; each row shows the last check status and time.
- New endpoints `save_channel`, `delete_channel`, `toggle_channel`, `move_channel`; `check_update_info` and `apply_remote_update` now take `channel_id`.
- The legacy GitHub owner/repository options are imported automatically as a "GitHub" channel.
- English fallback for missing language keys, so locales without translations never show raw keys.
- Migration `030` creates the channels table.

### Changed
- Removed the single owner/repository inputs from the settings page in favor of the channel list.

## [0.2.9] - Unreleased

### Changed
- Refactored the monolithic controller into `libraries/custom_update/`: a provider interface, a GitHub provider, a provider-agnostic manifest resolver and a ZIP package policy class. No behavior change; this prepares support for multiple update channels.
- The controller now only handles input, orchestration and JSON responses; endpoints, POST parameters and JSON payloads are unchanged.
- Added characterization tests (`tests/`, excluded from release ZIPs) comparing the new code against the legacy implementation output.
- Added no-op migration file `029` to match module version `0.2.9`.

## [0.2.8] - Unreleased

### Changed
- Added dynamic release tooling for core/module packaging and release uploads in `scripts/`.
- Added manifest support for module-specific package metadata (`module_latest_version`, `module_package` / `module_packages`).
- Extended remote resolver to detect and apply compatible `custom_update` module packages from GitHub releases in addition to core packages.
- Added no-op migration file `028` to match module version `0.2.8`.

## [0.2.7] - Unreleased

### Changed
- Updated GitHub remote placeholders to `antwal` (owner) and `perfex-crm-updates` (repository).
- Updated the manual tab primary action label to **Upload and Install**.
- Improved and aligned current EN/IT translations for the updated UI labels.
- Added module language packs for all Perfex core-supported locales under `modules/custom_update/language/*/custom_update_lang.php`.
- Added no-op migration file `027` to match module version `0.2.7`.

## [0.2.6] - Unreleased

### Changed
- Replaced the remote source configuration with GitHub-only settings: **GitHub owner** and **GitHub repository**.
- Switched remote update checks to GitHub Releases API (`/releases/latest` + recent releases list) and added release-list rendering in the remote tab output.
- Added manifest-driven dependency resolution support (`depends_on`) with fallback release lookups when the latest release does not include a directly compatible package.
- Updated remote apply flow to download the selected GitHub release asset package instead of custom endpoint payload posts.
- Extended ZIP whitelist policy to allow self-update for `modules/custom_update` while preserving core-restricted behavior.
- Added no-op migration file `026` to match module version `0.2.6`.

## [0.2.5] - Unreleased

### Changed
- Split the custom update UI into native tabs: **Remote** (custom endpoints flow) and **Manual** (ZIP upload flow).
- Moved the version comparison row outside tabs and renamed the custom current version label to **Your custom version**.
- Applied a dedicated custom color style for the custom current version box to visually separate it from Perfex core update colors.
- In remote checks, render `additional_data` as HTML below endpoint controls (matching core update behavior where provider content can appear even when already up-to-date).
- Added no-op migration file `025` to match module version `0.2.5`.

## [0.2.4] - Unreleased

### Fixed
- After ZIP/remote apply, force a full navigation to `admin/` with cache-busting instead of a plain page reload, so the "Database upgrade is required" screen appears immediately.
- Added post-apply runtime cache refresh (`clearstatcache` and `opcache_reset` when available) to reduce stale file/config reads right after extraction.
- Added no-op migration file `024` to match module version `0.2.4`.

## [0.2.3] - Unreleased

### Fixed
- Accepted root directory entries (`application`, `assets`, `system`, `modules`) in ZIP validation, so valid update archives that include directory entries are no longer rejected.
- Added no-op migration file `023` to match module version `0.2.3`.

## [0.2.2] - Unreleased

### Fixed
- Added missing no-op migration files `011` through `021` to match module version `0.2.1`/`0.2.2` upgrade expectations in Perfex module migration flow.
- Resolved "Upgrade database" failure caused by missing sequential migration files.
- Added missing no-op migration file `022` required by module version `0.2.2`.

## [0.2.1] - Unreleased

### Fixed
- Prevented early JavaScript execution errors on `admin/settings?group=update` by deferring custom update bindings until jQuery is available.
- Restored button behavior for the "Apply uploaded ZIP package" action after page load.

## [0.2.0] - Unreleased

### Changed
- Moved the module from `./perfex-crm/modules/custom_update` to `./modules/custom_update`.
- Kept feature set unchanged while aligning directory layout with project expectations.

## [0.1.0] - Unreleased

### Added
- Initial module release.
- Native custom update section inside `admin/settings?group=update`.
- Perfex-compatible custom update info/update endpoint flow with alternate purchase key.
- Restricted ZIP update apply flow (core-only paths validation).
- Module migration chain `001` to `010` (no-op files).
