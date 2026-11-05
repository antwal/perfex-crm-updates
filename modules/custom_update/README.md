# Custom Update Channel Module

This module extends the Perfex system update page (`admin/settings?group=update`) with:
- a custom update channel (GitHub Releases owner/repository source),
- a ZIP upload update flow with a restricted core-only policy.

## GitHub Remote Channel Contract

- Remote settings use only:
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

## Maintenance Notes

- Module path in this repository: `./modules/custom_update`
- Keep the module changelog in `CHANGELOG.md` updated at every module change.
- Every module change must be committed with:
  - the module version used in the release, and
  - a concise description of what changed.
- Version progression must follow single-step semantic increments (for example `0.0.9 -> 0.1.0`, not `0.0.10`).
- Every module version must have its matching migration file (example: `0.2.2` requires `migrations/022_version_022.php`).
- After each module commit, create an installable ZIP in `./dist/modules`.
- ZIP naming convention: `<module-name>-<version>.zip` (example: `custom_update-0.2.0.zip`).
- Never delete older ZIP versions from `./dist`; keep all historical build artifacts.
- `./dist` must stay untracked and must not be committed.
