# custom_update documentation

`custom_update` extends **Setup > Settings > Update** in Perfex CRM with a list of *update channels*,
similar to the repositories of a package manager. Each channel is a source of module updates: since 0.9.0
every installed Perfex module, active or disabled, can be updated when a channel publishes a package for it.
New modules are not installed. Since 0.8.9 Perfex core updates and the manual ZIP upload are no longer part
of the module: use the official Perfex update for the core.

| Document | Content |
|----------|---------|
| [channels.md](channels.md) | Channel types (GitHub, public server, purchase-code server) and how to host them |
| [manifest.md](manifest.md) | Complete reference of `update-manifest.json` with examples |
| [integrity.md](integrity.md) | SHA-256 checksums and Ed25519 signatures |
| [publishing.md](publishing.md) | Building packages and publishing a release with the helper scripts |
| [integration.md](integration.md) | API for other modules to add their own update channel (since 1.0.0) |

## How it works

1. The administrator adds one or more channels. Their order is their priority.
2. **Check all channels** downloads the manifest of every enabled channel and compares it with the installed
   modules. Each channel card lists one row per offered module with its versions, notes and state
   (**Disabled**, **Blocked**, **Selected**). For each module the offer of the highest-priority channel is
   selected automatically; other channels offering the same version say so. Results are cached for 15 minutes.
3. **Select** on a row chooses that module update; **Download and Install** asks for confirmation of the module,
   versions and channel, then resolves the offer again under an exclusive lock, checks module requirements,
   downloads and verifies the package (see [integrity.md](integrity.md)), validates the ZIP paths, the module
   `Version:` header and the optional `Requires at least:` header, extracts it into the module folder, runs the
   module migrations and records the outcome in the Perfex activity log. One module is installed at a time.

When an update of `custom_update` itself is offered, the page suggests installing it before other modules.
The row's download icon in the channel table selects that channel's offers already shown on the page, or
performs a non-forced check that may use the cache; it never installs anything.

### ZIP path policy

A package may write only inside the folder of the module it updates
(`modules/<module>/`). Perfex core paths (`application/`, `assets/`,
`system/`, `pipe.php`), other module folders and any other path cause the entire
package to be rejected. The package must contain `modules/<module>/<module>.php`
with a `Version:` header equal to the manifest `to_version`.

## Version numbers

Versions use `X.Y.Z` with one digit per component and are compared component by component. Numeric forms
such as `62` were retired in 0.9.0. Module versions always increase by one step (`0.8.9` → `0.9.0`, never
`0.8.10`) because Perfex derives the migration number from the version.
