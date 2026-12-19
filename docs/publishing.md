# Building and publishing module releases

The release tools build and publish module packages: `custom_update` by default,
or another module stored under `modules/<module>/`. They do not build, serve, or
upload Perfex core packages. Generated files in `dist/` stay untracked.

## Build

```bash
./scripts/build-custom-update-module-package.sh --from-version 0.8.9 --to-version 0.9.0
./scripts/build-custom-update-module-package.sh --module sysinfo
```

`--module` defaults to `custom_update`. The target must match the module's
`Version:` header (`X.Y.Z`, one digit per component) and have a matching
`migrations/<NNN>_version_<NNN>.php`. The builder reads the nonempty target
section from `modules/<module>/CHANGELOG.md` and stores it in the entry's
`additional_data`.

The source version comes from `--from-version`, otherwise from the release
descriptor below, otherwise from the previous patch version (not possible for a
target `X.Y.0`). Set `MODULE_ANY_FROM=1` to omit `from_version` and let the entry
match any older installed version.

| File in `dist/modules/` | Use |
|---|---|
| `<module>-<version>.zip` | First installation via **Setup > Modules > Upload module**. Root: `<module>/`. |
| `<module>-<version>-update.zip` | Remote update. Root: `modules/<module>/`. This is the file referenced by the manifest. |

The builder writes `dist/update-manifest.json` with only the latest entry of the
built module, its SHA-256 checksum, and an optional Ed25519 signature when
`CUSTOM_UPDATE_SIGNING_KEY_FILE` is set. `module_latest_version` is written only
for `custom_update`. Existing ZIPs are not overwritten. Both ZIPs are checked
after the build: a `release.json`, `tests/` folder or `.DS_Store` entry removes
them and stops the build.

## Release descriptor

`modules/<module>/release.json` records the release data that cannot be derived
from the module files. It is committed with the module, validated by the builder
and never packaged:

```json
{
  "module": "sysinfo",
  "from_version": "1.2.5",
  "to_version": "1.2.6",
  "requires": {
    "report_helper": { "min_version": "1.1.0", "max_version_exclusive": "2.0.0" }
  }
}
```

| Field | Rule |
|---|---|
| `module` | Required; equal to the module folder. |
| `to_version` | Required; equal to the `Version:` header. |
| `from_version` | Required unless `any_from` is `true`; lower than `to_version`. An explicit `--from-version` must match it. |
| `any_from` | Optional, default `false`; `true` omits `from_version` from the manifest. Use it only for packages verified to upgrade every older version, and for the first release of a module (see below). |
| `requires` | Optional; copied to the manifest entry (see [manifest.md](manifest.md#requirements-between-modules)). |
| `package_storage` | Optional, `"github"` (default) or `"r2"`. `"r2"` stores the update ZIP in Cloudflare R2 (see [Cloudflare R2 storage](#cloudflare-r2-storage-optional)). |

Checksums, signatures, notes, URLs and asset names do not belong in the
descriptor: the builder computes them.

### First release of a module

Publish the first release of a module like any other, with `"any_from": true`
and no `from_version`:

```json
{ "module": "sysinfo", "to_version": "1.0.0", "any_from": true }
```

The release still carries both ZIPs and an `update-manifest.json` with one
entry. A GitHub channel fails when its latest release has no manifest or an
empty `module_packages`, which would also stop updates of every other module of
that channel. Installations without the module ignore the entry; an older
version installed by hand is offered the update.

## Minimum Perfex version

A module can declare the oldest Perfex version it supports in the header of its
main file. The header is optional:

```php
/*
Module Name: Sysinfo
Version: 1.2.6
Requires at least: 3.4.*
*/
```

| Header | Effect |
|---|---|
| Absent | No Perfex version check. |
| `3.4.1` | Installs on Perfex 3.4.1 or later. |
| `3.4.*` | Installs on any Perfex 3.4 revision or later. |
| Anything else, for example empty, `3.4`, `>=3.4.0`, `3.*` or `latest` | Invalid: the installation is blocked with an error. |

`custom_update` reads the header from the downloaded ZIP after verifying its
integrity and before extracting anything. When the installed Perfex version is
older, the update stops with *&lt;module&gt; requires Perfex CRM &lt;version&gt; or later;
detected version: &lt;version&gt;.* and no file is changed; update Perfex first or
install an older package. Perfex reads the same header in **Setup > Modules**
to flag modules that need a newer CRM version.

## Automated GitHub release

`.github/workflows/module-release.yml` publishes a module version when its tag
is pushed. The first `custom_update` release (0.9.0) is published manually;
later releases use the workflow.

1. On the default branch, commit the module version: `Version:` header,
   migration, `CHANGELOG.md` section and `release.json`.
2. Create and push the tag `<module>-vX.Y.Z` on that commit, for example
   `custom_update-v0.9.1` or `sysinfo-v1.0.0`.

The **Verify and build** job (`contents: read`) stops unless the tagged commit
belongs to the default branch and the tag matches the module header and
`release.json`. It runs `./scripts/run-module-tests.sh`, then
`./scripts/build-module-release.sh`, which builds from the committed tree and
checks that the release holds exactly the install ZIP, the update ZIP and a
one-entry manifest whose SHA-256 matches. When the `MODULE_SIGNING_KEY` secret
(the base64 secret key written by `custom-update-sign.php keygen`) is set, the
update package is signed; without it the release is unsigned.

The **Publish** job (`contents: write`) runs
`./scripts/publish-module-release.sh`. It stops if a release or draft already
exists for the tag, creates a draft with the CHANGELOG notes, uploads the
assets, downloads them again and compares them byte by byte, then publishes the
draft as the latest release. Nothing is overwritten: after a failure, inspect
the draft on GitHub and publish or delete it by hand before pushing a new tag
or rerunning the workflow.

To reuse the workflow for another module, clone the repository and replace
`modules/custom_update/` with the module; scripts and workflow stay the same.
Actions are pinned to commit SHAs.

### Cloudflare R2 storage (optional)

By default every asset is attached to the GitHub release. A release can instead
store its update ZIP in a Cloudflare R2 bucket, for example when packages are
large. The choice is made per release in `release.json`; the tag is the same.

**One-time setup**

1. In Cloudflare, create an R2 bucket (for example `perfex-modules`) and make it
   publicly readable through its `r2.dev` URL or a custom domain. Note the public
   bucket URL, for example `https://pub-1a2b3c.r2.dev`.
2. Create an R2 API token with **Object Read & Write** permission limited to that
   bucket. Note its access key ID, secret access key and your account ID.
3. In the GitHub repository, open **Settings > Secrets and variables > Actions**:
   - variables: `R2_ACCOUNT_ID`, `R2_BUCKET` and `R2_PUBLIC_BASE_URL` (the public
     bucket URL, https, without a trailing slash);
   - secrets: `R2_ACCESS_KEY_ID` and `R2_SECRET_ACCESS_KEY`.
4. In every Perfex installation, add the exact public host (for example
   `pub-1a2b3c.r2.dev`) to **Additional package download hosts** of the GitHub
   channel. Without it, the entry is discarded and the channel card shows the
   reason. HTTPS server channels cannot use R2 (see [channels.md](channels.md#cloudflare-r2-package-storage)).

**Publishing a release on R2**

1. Add `"package_storage": "r2"` to `modules/<module>/release.json`, for example:

   ```json
   { "module": "sysinfo", "from_version": "1.0.0", "to_version": "1.0.1", "package_storage": "r2" }
   ```

2. Commit on the default branch and push the tag `<module>-vX.Y.Z` as usual.

The build writes the entry `url` as
`<R2_PUBLIC_BASE_URL>/<module>/<module>-X.Y.Z-update.zip`; the SHA-256 and the
optional signature still cover the ZIP. Before creating the draft, the publish
job uploads the ZIP to that key with the AWS CLI on the R2 S3 endpoint; an
existing identical object is kept and a different one stops the release. It
then downloads the ZIP from the public URL and compares it byte by byte. The
GitHub release receives only `update-manifest.json` and the install ZIP: a
release asset named like the update ZIP would take precedence over R2.

If `package_storage` is `"r2"` and the variables or secrets are missing, the
release stops without publishing. Releases without `package_storage` never
use R2, even when it is configured. Remove the field, or set it to `"github"`,
for the next release that should go back to GitHub assets.

## Publish on GitHub manually

```bash
./scripts/upload-github-release-assets.sh antwal/perfex-crm-updates <tag>
```

The script uploads a module-only copy of the manifest (`module_latest_version`
and `module_packages`), the referenced ZIPs from `dist/modules/`, and the
matching first-install ZIPs if present. Every entry must name its `module` and
an `asset_name` starting with `<module>-`. It leaves the local manifest
unchanged. A newly created release is marked as latest. Keep older module
releases available: the updater can search up to five pages of four releases for
a compatible step.

Use the [local GitHub Releases emulation](../server/github-release/README.md)
to test without publishing.

## Publish on an HTTPS server

Place the module-only `update-manifest.json` and its referenced module ZIPs in
the channel folder. Then configure the channel's base URL in Perfex. See
[channels.md](channels.md) and [manifest.md](manifest.md).

## Before publishing

- Run the [standalone regression commands](../README.md#translations-and-automated-testing).
- Verify that the update ZIP contains only `modules/<module>/`, has no
  `.DS_Store` or `release.json` entries, and includes the matching migration and
  version header.
- Verify that the manifest has one entry per module and that each SHA-256 matches its ZIP.
- Check the channel from a staging installation before announcing the release.
