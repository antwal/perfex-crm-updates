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
3. **Download and Install** downloads the package from the selected channel, verifies it (see [integrity.md](integrity.md)),
   validates the ZIP paths and extracts it over the Perfex installation.

The row's download icon selects an applicable result already shown on the page, or performs a
non-forced check that may use the cache. **Select** on a result card selects that channel.
Neither control installs anything; **Download and Install** is a separate action.

### ZIP path policy

Remote packages may write to `application/`, `assets/`, `system/`, `pipe.php`,
`modules/custom_update/`, the preinstalled module names allowlisted by Perfex
(even if their folders are absent), and other module folders recognized by Perfex
and already present in the installation, whether active or inactive.

Manual uploads from **Core only (Manual)** are stricter: **Upload and Install**
allows only core paths and allowlisted preinstalled module folders, not
`modules/custom_update/` or other module folders. Other paths cause the entire
package to be rejected.

These are ZIP path checks, not guarantees of module installation, activation or
migration. Update resolution supports only `custom_update` module entries; entries
for other modules are ignored.

## Version numbers

Versions are compared as numbers after removing every separator: core `3.4.2` becomes `342`, module `0.6.2`
becomes `062`. In manifests you can write either form (`"3.4.2"` or `342`).
