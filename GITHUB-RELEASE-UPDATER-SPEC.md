# Update channel specification

GitHub releases and HTTPS servers use the same `update-manifest.json` contract,
documented in [docs/manifest.md](docs/manifest.md). The latest manifest identifies
the current core and/or module package. Each entry contains its own release note
and integrity metadata. A manifest containing both package lists requires the
installed module to be at least `module_latest_version` before applying the core.

GitHub resolves `asset_name` within the corresponding release. If the current core
version does not match the latest package, the updater searches older published
releases, paging through release history and reading their manifests. It applies
one compatible step at a time; the administrator checks again after the update.
Legacy releases without a manifest may be matched by asset filename, but do not
provide checksum or signature metadata.

HTTPS servers provide older core entries via the `core_history` list of manifest
filenames and serve those files and their ZIPs from the same channel folder.
The fake servers implement the same contract for local tests.

Build and publishing instructions, including the two different module ZIP layouts,
are in [docs/publishing.md](docs/publishing.md). Keep generated `dist/` assets
untracked and preserve previous releases. When the core is unchanged, publish
only the module assets.
