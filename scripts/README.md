# Release scripts

Run these commands from the repository root. The shell scripts are the supported
entry points; they validate inputs and call the implementation files in `lib/`.

| Script | Purpose |
|---|---|
| `build-custom-update-module-package.sh` | Build the install and remote-update ZIPs for `custom_update` or another module (`--module`), then update the module manifest entry. |
| `test-custom-update-signing.sh` | Build and verify a signed module update ZIP in an isolated test workspace. |
| `upload-github-release-assets.sh` | Upload a module-only manifest and its module release assets to GitHub. |
| `custom-update-sign.php` | Generate an Ed25519 key pair or sign a module update ZIP checksum. |

Use `--help` on each shell script for command options. Detailed release steps
and package contracts are in [../docs/publishing.md](../docs/publishing.md);
signature setup is in [../docs/integrity.md](../docs/integrity.md).
The local signing regression test writes its reusable test key pair and signed
artifacts to the ignored `dist/signs/` directory by default.

## Implementation files

`lib/` contains the Python implementation modules used by the wrappers:

- `module_package_manifest.py` reads module changelog notes, validates the
  release descriptor `modules/<module>/release.json` and updates the
  module-only `update-manifest.json`;
- `release_assets.py` lists assets selected from the manifest for upload and
  writes the module-only manifest copy.

These are internal commands. Invoke the shell wrappers rather than relying on
their arguments directly.
