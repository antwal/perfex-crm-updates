# update-manifest.json reference

The same JSON contract is used by GitHub releases and HTTPS update servers.
Since `custom_update` 0.9.0 one manifest can offer packages for several modules:

```json
{
  "module_latest_version": "0.9.0",
  "module_packages": [
    {
      "module": "custom_update",
      "from_version": "0.8.9",
      "to_version": "0.9.0",
      "asset_name": "custom_update-0.9.0-update.zip",
      "sha256": "<64 hex characters>",
      "additional_data": "### Added\n- Module release notes."
    },
    {
      "module": "sysinfo",
      "from_version": "1.2.5",
      "to_version": "1.2.6",
      "asset_name": "sysinfo-1.2.6-update.zip",
      "sha256": "<64 hex characters>",
      "requires": {
        "report_helper": { "min_version": "1.1.0", "max_version_exclusive": "2.0.0" }
      }
    }
  ]
}
```

## Top-level keys

| Key | Rule |
|---|---|
| `module_packages` | Required non-empty list of package entries. A manifest that is not a JSON object, or whose `module_packages` is missing, empty or not a list, puts the whole channel in error. |
| `module_latest_version` | Optional; describes `custom_update` only. |

Every other top-level key is ignored without notice, including the former core
keys and the legacy forms retired in 0.9.0 (see below). Keep one current entry
per module and source version.

## Package entries

| Field | Rule |
|---|---|
| `module` | Required. Folder name under `modules/` (`A-Z`, `a-z`, `0-9`, `_`, `-`). |
| `to_version` | Required. `X.Y.Z` with one digit per component. |
| `from_version` | Optional `X.Y.Z`. When present it must equal the installed version. Omit it only for a package verified to upgrade every older installation. |
| `asset_name` | ZIP file name, resolved in the same GitHub release or in the server channel folder. |
| `url` / `download_url` | Absolute HTTPS package URL, used when no `asset_name` asset is available (see [channels.md](channels.md)). |
| `sha256`, `signature` | Optional integrity data, see [integrity.md](integrity.md). |
| `additional_data` | Optional Markdown release notes of this entry. When absent, no note is shown. |
| `requires` | Optional requirements on other installed modules (below). |

An entry applies when its module is installed (active or disabled), its
`to_version` is newer than the installed version and its `from_version`, if any,
equals the installed version. Entries for modules that are not installed, entries
that do not apply and unknown fields are ignored without notice.

Versions are compared component by component: `0.8.9` → `0.9.0`, never
`0.8.10`, because Perfex derives the migration number from the version.

### Discarded entries

An applicable entry that is not valid is discarded alone; the other entries of
the channel are still offered. The channel card lists discarded entries of
installed modules in a warning with module, versions and a translated reason:

| Reason | Cause |
|---|---|
| Version format | `from_version` or `to_version` is not `X.Y.Z` |
| Field type | `additional_data`, `signature`, `url`, `download_url` or `requires` has the wrong type |
| Checksum format | `sha256` is not 64 hexadecimal characters |
| Requirements | `requires` is malformed or names the module itself |
| Asset name | `asset_name` is not a plain file name |
| Download source | No `asset_name` asset and no URL |
| Download URL | The URL breaks the channel's HTTPS or host policy |

Entries without a valid `module` are only counted. Full URLs are never shown
and this diagnostic is not written to the activity log.

### Requirements between modules

```json
"requires": {
  "report_helper": { "min_version": "1.1.0", "max_version_exclusive": "2.0.0" }
}
```

`min_version` is required and included; `max_version_exclusive` is optional,
excluded and must be greater than `min_version`. Requirements are checked
against installed versions only, when the channel is checked and again under the
installation lock. Dependencies are never installed automatically.

- A missing dependency, a version outside the range or a dependency that still
  needs its database upgrade blocks the offer; the card shows **Blocked** with
  the reason and the channels that offer the required version.
- A disabled dependency inside the range only shows a warning.
- Mutual requirements (A requires the new B and B requires the new A) are not
  resolved: both offers stay blocked. Publish packages whose requirements can be
  met one at a time.

A module that still needs **Upgrade database** in **Setup > Modules** has its
own offers blocked until the upgrade is run or its files are restored.

## Release notes

`additional_data` contains the Markdown of the matching module `CHANGELOG.md`
version section. The update screen renders headings, lists, emphasis and inline
code and escapes HTML. Notes are read only from the entry.

## Module history

GitHub channels search previous published releases (at most 5 pages of 4) for
installed modules that have no offer in the latest manifest, and stop as soon as
every installed module has one. Drafts, prereleases and releases without a
readable `update-manifest.json` are skipped. Each entry's asset is resolved in its
own release and keeps its checksum, signature and notes. HTTPS servers cannot
enumerate releases: they offer only the entries of their current manifest.

A latest GitHub release without `update-manifest.json` puts the channel in error.

## Download sources

`asset_name` is resolved against the relevant GitHub release or the server
channel folder. For GitHub channels a matching release asset takes precedence
over a direct URL; `url`/`download_url` is used only when the named asset is not
present. Direct GitHub package URLs must use HTTPS and an exact host allowed by
that channel. `github.com`, `objects.githubusercontent.com` and
`release-assets.githubusercontent.com` are always allowed; add other exact host
names in the channel settings to use external storage such as Cloudflare R2 (see
[channels.md](channels.md#cloudflare-r2-package-storage)). Wildcards and URL
credentials are not supported, explicit ports must be listed as `host:port`, and
query strings are allowed for signed URLs. Redirects are limited to five HTTPS
hops, and each destination must also match the channel allowlist.

For HTTPS server channels, direct URLs must use HTTPS on the configured host and
port, and redirects must remain on that host and port.

## Package contents

Module update ZIPs may contain only `modules/<module>/` for the entry's module;
any other path rejects the whole package. The ZIP must contain the main file
`modules/<module>/<module>.php` whose `Version:` header equals the entry's
`to_version`, plus the matching migration when the module uses them (for
example `migrations/090_version_090.php` for `0.9.0`). The optional
`Requires at least:` header is checked against the Perfex version before
extraction (see [publishing.md](publishing.md#minimum-perfex-version)).
First-install ZIPs use a different root and cannot be used for remote updates.

## Retired in 0.9.0

The following forms are no longer read: the singular `module_package` and the
top-level `module_additional_data` note (ignored like any unknown key), numeric
versions such as `90` (the entry is discarded), entries without `module`
(formerly attributed to `custom_update`; now only counted), and the lookup of
packages by release asset file name (`<module>-from-<a>-to-<b>.zip`) without a
manifest. Former core keys no longer produce a note.
