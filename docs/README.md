# custom_update documentation

`custom_update` extends **Setup > Settings > Update** in Perfex CRM with a list of *update channels*,
similar to the repositories of a package manager. Each channel is a source of module updates; currently
only the `custom_update` module itself is updated. Since 0.8.9 Perfex core updates and the manual ZIP upload
are no longer part of the module: use the official Perfex update for the core.

| Document | Content |
|----------|---------|
| [channels.md](channels.md) | Channel types (GitHub, public server, purchase-code server) and how to host them |
| [manifest.md](manifest.md) | Complete reference of `update-manifest.json` with examples |
| [integrity.md](integrity.md) | SHA-256 checksums and Ed25519 signatures |
| [publishing.md](publishing.md) | Building packages and publishing a release with the helper scripts |

## How it works

1. The administrator adds one or more channels. Their order is their priority.
2. **Check all channels** downloads the manifest of every enabled channel, compares it with the installed
   module version and shows which channel offers an applicable update. The first channel (by priority)
   with an applicable update is selected automatically. Results are cached for 15 minutes.
3. **Download and Install** asks for confirmation, then downloads the package from the selected channel under an
   exclusive lock, verifies it (see [integrity.md](integrity.md)), validates the ZIP paths and the module `Version:`
   header, extracts it into the module folder, runs the module migrations and records the outcome in the Perfex
   activity log.

The row's download icon selects an applicable result already shown on the page, or performs a
non-forced check that may use the cache. **Select** on a result card selects that channel.
Neither control installs anything; **Download and Install** is a separate action.

### ZIP path policy

A package may write only inside the folder of the module it updates
(`modules/custom_update/`). Perfex core paths (`application/`, `assets/`,
`system/`, `pipe.php`), other module folders and any other path cause the entire
package to be rejected. The package must contain `modules/<module>/<module>.php`
with a `Version:` header equal to the manifest `to_version`.

Update resolution supports only `custom_update` module entries; entries for
other modules are ignored.

## Version numbers

Versions are compared as numbers after removing every separator: module `0.6.2` becomes `062`. In manifests
you can write either form (`"0.6.2"` or `62`). Module versions always increase by one step (`0.8.9` → `0.9.0`,
never `0.8.10`) because Perfex derives the migration number from the version.
