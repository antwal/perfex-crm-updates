# Release scripts

Run these commands from the repository root. The shell scripts are the supported
entry points; they validate inputs and call the implementation files in `lib/`.

| Script | Purpose |
|---|---|
| `build-perfex-update-package.sh` | Build a core update ZIP from a versioned Perfex snapshot and a complete core patch. |
| `build-custom-update-module-package.sh` | Build the install and remote-update ZIPs for `custom_update`, then update the module manifest entry. |
| `test-custom-update-signing.sh` | Build and verify a signed module update ZIP in an isolated test workspace. |
| `upload-github-release-assets.sh` | Upload the manifest and its referenced release assets to a GitHub Release; `--only module --module-only-manifest` uploads a manifest without core keys. |
| `custom-update-sign.php` | Generate an Ed25519 key pair or sign a module update ZIP checksum. |

Use `--help` on each shell script for command options. Detailed release steps
and package contracts are in [../docs/publishing.md](../docs/publishing.md);
signature setup is in [../docs/integrity.md](../docs/integrity.md).
The local signing regression test writes its reusable test key pair and signed
artifacts to the ignored `dist/signs/` directory by default.

## Implementation files

`lib/` contains the Python implementation modules used by the wrappers:

- `build-perfex-update-package.py` builds core packages;
- `module_package_manifest.py` reads module changelog notes and updates the
  module portion of `update-manifest.json`;
- `release_assets.py` lists assets selected from the manifest for upload and
  writes the module-only manifest copy.

The core build script is unchanged, but `custom_update` 0.8.9 and later no
longer install core packages; they ignore core keys in the manifest.

These are internal commands. Invoke the shell wrappers rather than relying on
their arguments directly.
