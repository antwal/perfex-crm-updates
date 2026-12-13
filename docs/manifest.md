# update-manifest.json reference

The same JSON contract is used by GitHub releases and HTTPS update servers:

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
      "additional_data": "Module release notes."
    }
  ]
}
```

Since `custom_update` 0.8.9 only module updates are supported. The updater reads
`module_latest_version`, `module_packages` and the singular `module_package`.
Keep one current package entry.

Every other top-level key is ignored. When a manifest still contains a former
core key (`core_latest_version`, `latest_version`, `core_packages`, `packages`,
`package`, `core_history`, `depends_on`, `core_patch`), the module entries are
used as usual and the result card shows *This channel also publishes core data,
which is ignored.* Publish module-only manifests for new releases; `custom_update`
0.8.8 also reads them correctly.

A GitHub release may carry no module data; the updater then looks at older
releases for it (see the module README). The build script emits
`"module": "custom_update"` for its entry. If `module` is absent,
`custom_update` is assumed; entries for other modules are ignored for now.

Each package has `to_version`, `asset_name` (or `url` / `download_url`),
optional `sha256`, `signature`, and `additional_data`. Package notes contain the
Markdown from the matching module `CHANGELOG.md` version section; the update
screen renders changelog headings, lists, emphasis, and inline code while
escaping HTML. `module_additional_data` at the top level is used when the entry
has no note. `from_version`, when present, must equal the installed version.
Omit it only for a package that has been verified to support every older
installation. Versions accept dotted strings or normalized digits, e.g.
`"0.9.0"` or `90`.

## Module history

GitHub channels search previous published releases (at most 5 pages of 4) for a
compatible module entry in their manifests. Each entry's asset is resolved in its
own release and retains its checksum, signature and notes. Older releases without
a manifest may be searched by asset filename (`<module>-from-<a>-to-<b>.zip`), but
these assets have no manifest integrity metadata and cannot be installed when a
checksum or signature is required. HTTPS servers cannot enumerate releases: they
offer only the entries of their current manifest.

`asset_name` is resolved against the relevant GitHub release or the server channel
folder. For GitHub channels, a matching release asset takes precedence over a
direct package URL; the direct `url`/`download_url` is used only when the named
asset is not present. Direct GitHub package URLs must use
HTTPS and an exact host allowed by that channel. `github.com`,
`objects.githubusercontent.com`, and `release-assets.githubusercontent.com`
are always allowed; add other exact host names in the channel settings to use
external package storage such as Cloudflare R2 (see
[channels.md](channels.md#cloudflare-r2-package-storage)). Wildcards and URL credentials are not supported, and
explicit ports must be listed as `host:port`.
Query strings are allowed for signed URLs. Redirects are limited to five HTTPS
hops, and each destination must also match the channel allowlist.

For HTTPS server channels, direct URLs must use HTTPS on the configured host and
port, and redirects must remain on that host and port.
Checksums and signatures are described in [integrity.md](integrity.md).

## Package contents

Module update ZIPs may contain only `modules/<module>/` (currently
`modules/custom_update/`); any other path rejects the whole package. The ZIP must
contain the module's main file `modules/<module>/<module>.php` whose `Version:`
header equals the entry's `to_version`, plus the matching module migration (for
example `migrations/090_version_090.php` for `0.9.0`). Module versions always
increase by one step (`0.8.9` → `0.9.0`, never `0.8.10`) because Perfex derives
the migration number from the version. First-install ZIPs use a different root and
cannot be used for remote updates. See [publishing.md](publishing.md).
