# update-manifest.json reference

The same JSON contract is used by GitHub releases and HTTPS update servers:

```json
{
  "core_latest_version": 343,
  "core_packages": [
    {
      "from_version": 342,
      "to_version": 343,
      "asset_name": "perfex-crm-update-from-3.4.2-to-3.4.3.zip",
      "sha256": "<64 hex characters>",
      "additional_data": "Core release notes."
    }
  ],
  "module_latest_version": "0.6.8",
  "module_packages": [
    {
      "to_version": "0.6.8",
      "asset_name": "custom_update-0.6.8-update.zip",
      "sha256": "<64 hex characters>",
      "additional_data": "Module release notes."
    }
  ],
  "core_history": ["core-history-342.json"]
}
```

`core_latest_version` and `core_packages` describe the latest core update;
`module_latest_version` and `module_packages` describe the latest module update. A
module-only manifest may omit the core fields. A core-only manifest may omit the
module fields. Keep one current package entry for each kind.

A GitHub release may publish only one kind of package; the updater looks at
older releases for the other kind (see the module README). The build script emits
`"module": "custom_update"` for its entry. A module entry may
include `"module": "<folder>"`; if it is absent, `custom_update` is assumed and
entries for other modules are ignored for now.

Each package has `to_version`, `asset_name` (or `url` / `download_url`),
optional `sha256`, `signature`, and `additional_data`. Core package notes are
plain text and come from the JSON file paired with the patch. Module package
notes contain the Markdown from the matching module `CHANGELOG.md` version
section; the update screen renders changelog headings, lists, emphasis, and
inline code while escaping HTML. `from_version`, when present, must equal the
installed version. Omit it only for a package that has been verified to
support every older installation. Core and module versions accept dotted
strings or normalized digits, e.g. `"3.4.2"` or `342`.

When both package arrays are nonempty, `module_latest_version` is the **minimum
required module version** for the core update. The updater selects a compatible
module update first if the installed module is older; if none is available, the
core is blocked. An equal or newer module satisfies the requirement. After every
update, complete the database migrations and check again.

## Core history

GitHub channels search previous published releases, including further pages, for
a compatible core entry in their manifests. Each entry's asset is resolved in its
own release and retains its checksum, signature and notes. Older releases without
a manifest may be searched by asset filename, but these assets have no manifest
integrity metadata and cannot be installed when a checksum or signature is required.

HTTPS servers cannot enumerate releases. `core_history` is an optional,
newest-first list of JSON filenames in the same channel folder, such as
`core-history-342.json`. Each file contains a `core_packages` array with the
original metadata; its referenced assets must also exist in that folder. Only
simple filenames are accepted, and requests use the same authentication as the
latest manifest. The core build script archives the previous entry and updates
the list when building the next core release. Copy the history files and ZIPs to
the server as well as the latest manifest. Missing history or a missing compatible
step results in a warning, not a jump to an incompatible package.

`asset_name` is resolved against the relevant GitHub release or the server channel
folder. For GitHub channels, a matching release asset takes precedence over a
direct package URL; the direct `url`/`download_url` is used only when the named
asset is not present. Direct GitHub package URLs and `depends_on.url` must use
HTTPS and an exact host allowed by that channel. `github.com`,
`objects.githubusercontent.com`, and `release-assets.githubusercontent.com`
are always allowed; add other exact host names in the channel settings to use
external package storage. Wildcards and URL credentials are not supported, and
explicit ports must be listed as `host:port`.
Query strings are allowed for signed URLs. Redirects are limited to five HTTPS
hops, and each destination must also match the channel allowlist.

For HTTPS server channels, direct URLs must use HTTPS on the configured host and
port, and redirects must remain on that host and port.
Checksums and signatures are described in [integrity.md](integrity.md).

## Package contents

Core ZIP paths start with `application/`, `assets/`, `system/` or `pipe.php`.
Include `application/config/migration.php` with the target `migration_version`
and the matching `application/migrations/<NNN>_version_<NNN>.php`.

Module update ZIPs must be rooted at `modules/custom_update/` and contain the
matching module migration (for example `migrations/068_version_068.php` for
`0.6.8`). First-install ZIPs use a different root and cannot be used for remote
updates. See [publishing.md](publishing.md).
