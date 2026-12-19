# Changelog

All notable changes to this module are documented in this file.

## [0.1.1] - Unreleased

### Added
- Add migration file `011` to match module version `0.1.1`.

### Fixed
- Load the selected module language before showing activation warnings.

## [0.1.0] - Unreleased

### Added
- Add the update channel "My Module updates" (GitHub Releases of `example/mymodule`) through the custom_update 1.0.0 channel API, with commented examples of the private server channel types.
- Warn when custom_update 1.0.0 or later is not installed and active; add the channel when custom_update is activated later or, after an upgrade, when Setup > Settings > Update is opened.
- Remove the channel and the module option on uninstall.
- Log a structured API error if channel cleanup fails during uninstall.
- Add the `Module URI`, `Author` and `Author URI` headers shown in the Perfex modules list.
- Add migration file `010` to match module version `0.1.0`.
