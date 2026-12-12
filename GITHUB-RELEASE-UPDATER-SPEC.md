# Update channel specification

GitHub releases and HTTPS servers use the same module-only release contract.
See [docs/manifest.md](docs/manifest.md) for fields, examples and legacy
compatibility. `custom_update` resolves and installs updates only for itself.

GitHub resolves `asset_name` against the assets of the corresponding release.
If the latest release does not include a compatible module package, the
updater searches older releases and applies one compatible step at a time.
Legacy module asset names can identify a version range without a manifest,
but cannot provide checksum or signature metadata.

HTTPS servers serve `update-manifest.json` and the referenced module ZIP from
the channel folder. See [docs/publishing.md](docs/publishing.md) for building
and publishing the two module ZIP layouts.
