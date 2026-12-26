# Release scripts

Run these commands from the repository root. The shell scripts are the supported
entry points; they validate inputs and call the implementation files in `lib/`.

| Script | Purpose |
|---|---|
| `build-custom-update-module-package.sh` | Build the install and remote-update ZIPs for `custom_update` or another module (`--module`), then update the module manifest entry. |
| `run-module-tests.sh` | Run the PHP tests of a module (`--module`) and the Python tests of the repository. |
| `build-module-release.sh` | Check a `<module>-vX.Y.Z` tag, run the tests, build from the committed tree and verify the three release assets. Used by the release workflow. |
| `publish-module-release.sh` | Create a draft GitHub release, verify the uploaded assets and publish it, never overwriting an existing release; when the build set an R2 `url` (repository variable `R2_PUBLIC_BASE_URL`), the update ZIP goes to Cloudflare R2. Used by the release workflow. |
| `test-custom-update-signing.sh` | Build and verify a signed module update ZIP in an isolated test workspace. |
| `upload-github-release-assets.sh` | Upload a module-only manifest and its module release assets to a new GitHub release, created as a draft and published only after the upload; a tag that already has a release or draft stops it. |
| `custom-update-sign.php` | Generate an Ed25519 key pair or sign a module update ZIP checksum. |

Use `--help` on each shell script for command options. Detailed release steps
and package contracts are in [../docs/publishing.md](../docs/publishing.md);
signature setup is in [../docs/integrity.md](../docs/integrity.md).
The local signing regression test writes its reusable test key pair and signed
artifacts to the ignored `dist/signs/` directory by default.

## Implementation files

`lib/` contains the Python implementation modules used by the wrappers:

- `module_package_manifest.py` reads module changelog notes, validates the
  release descriptor `modules/<module>/release.json` and a release tag, and
  updates the module-only `update-manifest.json`;
- `release_assets.py` lists assets selected from the manifest for upload,
  writes the module-only manifest copy and verifies the assets of one release.

These are internal commands. Invoke the shell wrappers rather than relying on
their arguments directly.
