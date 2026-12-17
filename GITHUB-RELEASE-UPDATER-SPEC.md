# Update channel specification

GitHub releases and HTTPS servers use the same module-only release contract.
See [docs/manifest.md](docs/manifest.md) for fields, examples and the forms
retired in 0.9.0. Since 0.9.0 `custom_update` resolves and installs updates for
every installed module named by a manifest entry.

GitHub resolves `asset_name` against the assets of the corresponding release.
Every release used by the updater must carry `update-manifest.json`; for
installed modules without an offer in the latest release, the updater searches
older releases and applies one compatible step at a time.

HTTPS servers serve `update-manifest.json` and the referenced module ZIPs from
the channel folder. See [docs/publishing.md](docs/publishing.md) for building
and publishing the two module ZIP layouts.
