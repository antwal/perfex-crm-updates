# Custom Update Module for Perfex CRM

This independent, unofficial project provides update channels for Perfex CRM
modules through the `custom_update` module. It is not affiliated with or endorsed by Perfex CRM.
Core patch tooling has been retired; only module updates are supported. A local
`security/` folder, if present, is ignored and is not a release input.

Generated release assets and `dist/update-manifest.json` are stored in the
Git-ignored `dist/` directory.

Documentation for channel and manifest authors is in `docs/` (start with `docs/README.md`).

[`GITHUB-RELEASE-UPDATER-SPEC.md`](GITHUB-RELEASE-UPDATER-SPEC.md) provides an overview.
For the current contracts and behavior, see the [manifest reference](docs/manifest.md),
[channel guide](docs/channels.md) and [module README](modules/custom_update/README.md).

## custom_update Module

The repository includes a module at `modules/custom_update` that extends `admin/settings?group=update` with:

- remote update checks from GitHub Releases (`owner/repository`) or a private HTTPS server (public access or purchase code)
- update offers for every installed module (active or disabled) from `update-manifest.json`, one row per module in each channel card, with optional requirements between modules
- module-only extraction policy: a package may write only inside `modules/<module>/`, must carry a `Version:` header equal to the manifest `to_version` and may declare a minimum Perfex version with `Requires at least:`
- since 0.8.9 core update packages and the manual ZIP upload are no longer supported (use the official Perfex update for the core)
- search of older GitHub releases (up to 5 pages of 4) for installed modules without an offer in the latest release
- since 1.0.0 a PHP API that lets other modules add their own preconfigured update channel ([integration guide](docs/integration.md)); `modules/install_example` is an unreleased example module

## End-User Installation and Updates

### Requirements

- Perfex CRM 3.4.x and module update packages compatible with the installed module versions.
- PHP with the `curl` and `zip` extensions enabled.
- The PHP `sodium` extension is needed to verify Ed25519 package signatures, including the signed `custom_update` releases of this project.
- The web server user must be able to write to the folder of the module being updated (`modules/<module>/`); the module checks write permissions there before applying an update.
- Only Perfex administrators can access the module; managing or applying updates also requires permission to edit settings.

### Install the module

1. Download `custom_update-<version>.zip` from the project's GitHub Releases.
2. In Perfex CRM, open **Setup > Modules > Upload**, select the ZIP, and upload it.
3. Activate **Custom Update Channel** in the Modules page.

### Configure the GitHub channel

1. Open **Setup > Settings > Update** and add a GitHub Releases channel.
2. Enter owner `antwal` and repository `perfex-crm-updates`.
3. Paste the project's signing public key into **Signing public key** and save the channel:

   ```text
   whVlHcaFFjXDoXsP74HTaqc3Gn1wTVz3zXjbVtiZ3+Q=
   ```

   `custom_update` releases are signed with this key; the channel then accepts
   only packages with a valid signature and checksum. This requires the PHP
   `sodium` extension.
4. Select **Check all channels** to look for compatible updates.
5. Review the available update and select **Download and Install** to apply it.

The GitHub channel can be checked only after a release has been published. If no
release is available, GitHub will return **Not Found**; if a release does not
contain a package compatible with the installed module version, no update can
be installed from that release.

## Fake and real update servers

`server/` contains local test servers for every channel type: public access, purchase code and an
emulated GitHub Releases API (`./server/github-release.sh`), plus a real update server
for release packages from `dist/`. See [server/README.md](server/README.md).

## Build and Release Scripts

Scripts are provided in `scripts/`:

- Build module package:
  - `./scripts/build-custom-update-module-package.sh [--module NAME] [--from-version X.Y.Z] [--to-version X.Y.Z]`
- Upload release assets from manifest:
  - `./scripts/upload-github-release-assets.sh <owner/repo> <tag>`

The upload script publishes only module metadata and module ZIPs from `dist/modules/`, and only
to a new release: a tag that already has a release or draft stops it. The release is created as a
draft and published as latest only after every asset was uploaded.

After `custom_update` 0.9.0, pushing a `<module>-vX.Y.Z` tag on the default branch runs
`.github/workflows/module-release.yml`, which tests, builds, verifies and publishes the release.
Run the same checks locally with `./scripts/run-module-tests.sh --module <module>`.
See [docs/publishing.md](docs/publishing.md#automated-github-release).

Module release notes come from the complete section in `modules/custom_update/CHANGELOG.md` matching the module's `Version` header. The section contents (such as `Changed`, `Fixed`, and `Added`) are stored in the module package's `additional_data` and formatted in the update screen.

### Module ZIP files: which one to use

The module build produces two ZIP files with different folder layouts. They are not interchangeable:

| File | Root folder | Use |
|------|-------------|-----|
| `custom_update-<version>.zip` | `custom_update/` | **First installation** on a new Perfex CRM: Setup > Modules > Upload module |
| `custom_update-<version>-update.zip` | `modules/custom_update/` | **Remote self-update**: referenced by `module_packages` in the manifest |

The remote updater extracts packages into the Perfex root and enforces the
[ZIP path policy](docs/README.md#zip-path-policy). A ZIP rooted at `custom_update/`
is rejected with "Disallowed path", so the manifest must always reference the `-update.zip` file.

The upload script publishes both files for the module: the `-update.zip` referenced by the manifest and the matching first-install `custom_update-<version>.zip`, so new installations can download the module from the release page.

## Translations and automated testing

The module's English and Italian translations were written manually. All other
module translations were generated using AI and may contain errors.

Run the standalone regressions from the repository root. Each `*_test.php` must run
in its own PHP process because the tests use isolated bootstrap stubs:

```bash
(
    set -e
    php modules/custom_update/tests/run.php
    for test_file in modules/custom_update/tests/*_test.php modules/install_example/tests/*_test.php; do
        php "$test_file"
    done
    python3 -m unittest discover -s tests
    python3 -m unittest discover -s server/tests
)
```

See the [server testing guide](server/README.md#logs-and-tests) for
the additional server prerequisites and evidence requirements.

Manually requested end-to-end testing uses the dedicated
[`custom-update-ui-tests` skill](.github/skills/custom-update-ui-tests/SKILL.md).

The standalone server regression suite uses
`python3 -m unittest discover -s server/tests` and retains local evidence under
`tests-server/`. See the [canonical server testing guide](server/README.md#logs-and-tests)
for prerequisites, metadata and retention. Manually requested browser tests keep
their separate `test-artifacts/custom-update-e2e/` evidence tree.

## License

Original project code and documentation, including the `custom_update` module,
scripts, and test servers, are licensed under the Apache License 2.0. See
[`LICENSE`](LICENSE) and [`NOTICE`](NOTICE). Please retain the NOTICE file when
redistributing this work and cite this repository when referencing the project.

The license does not apply to Perfex CRM code or other third-party material,
which remain subject to their respective license terms.
