# custom_update documentation

`custom_update` extends **Setup > Settings > Update** in Perfex CRM with a list of *update channels*,
similar to the repositories of a package manager. Each channel is a source that can offer a Perfex core
update and/or an update of the `custom_update` module itself.

| Document | Content |
|----------|---------|
| [channels.md](channels.md) | Channel types (GitHub, public server, purchase-code server) and how to host them |
| [manifest.md](manifest.md) | Complete reference of `update-manifest.json` with examples |
| [integrity.md](integrity.md) | SHA-256 checksums and Ed25519 signatures |
| [publishing.md](publishing.md) | Building packages and publishing a release with the helper scripts |

## How it works

1. The administrator adds one or more channels. Their order is their priority.
2. **Check all channels** downloads the manifest of every enabled channel, compares it with the installed
   core and module versions and shows which channel offers an applicable update. The first channel (by priority)
   with an applicable update is selected automatically. Results are cached for 15 minutes.
3. **Update** downloads the package from the selected channel, verifies it (see [integrity.md](integrity.md)),
   validates the ZIP paths and extracts it over the Perfex installation.

Only these paths can be written by a package: `application/`, `assets/`, `system/`, `pipe.php`, the default
Perfex modules and `modules/custom_update/`. Anything else makes the whole package be rejected.

## Version numbers

Versions are compared as numbers after removing every separator: core `3.4.2` becomes `342`, module `0.6.2`
becomes `062`. In manifests you can write either form (`"3.4.2"` or `342`).
