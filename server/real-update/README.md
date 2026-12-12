# Real package update server

This server emulates GitHub Releases while serving **real release packages** from
the repository's `dist/` directory. It is for backed-up test installations only:
applying a package modifies the CRM, including the module version and migrations.
It does not publish anything to GitHub or modify `dist`.

## Launch and test

From the repository root:

```bash
./server/real-update.sh --github-release --artifacts-dir "$RUN_DIR/real-update"
```

The default port is 8083. The existing launcher options for ngrok, an external
tunnel, local TLS, bind address and port apply; see [the launcher guide](../README.md).
Create `RUN_DIR` as described there. Keep logs and any generated TLS pair in its
phase subdirectory; see the [canonical retention rules](../README.md#logs-and-tests).
The automatic server tests use only synthetic fixtures for this server, not the
real launch commands below; the browser skill still excludes real-update.
For local endpoint inspection with `curl` (not for module package checks):

```bash
./server/real-update.sh --github-release --no-ngrok --host 127.0.0.1 \
  --artifacts-dir "$RUN_DIR/real-update"
```

1. Add `CUSTOM_UPDATE_GITHUB_API_BASE` in the test CRM's `application/config/app-config.php`,
   using the public base URL printed by the launcher:

   ```php
   define('CUSTOM_UPDATE_GITHUB_API_BASE', 'https://your-tunnel.example');
   ```

2. Add a GitHub Releases channel with owner `fake`, repository `real-update`.
   Add the exact package-asset hostname from the tunnel URL to **Additional
   package download hosts** (no scheme or path; include an explicit port if it
   appears in the asset URL). The release assets use the tunnel host, which is not
   in the module's default GitHub-host allowlist. Up to 0.8.8 select **Modules
   only** to test the custom_update module without applying core packages also
   present in the manifest; 0.8.9 and later ignore core packages and no longer
   have this option.
3. With custom_update 0.7.9 installed and the 0.8.0 manifest built, force a check
   with the channel's refresh button, then download and install the update.
   Verify the module version is 0.8.0 and the button uses the channel name.
4. Remove the API override after testing and stop the server/tunnel.

The API override affects all GitHub channels in the installation; only this
repository is served, so other scenario repositories return 404. The local
`--no-ngrok` HTTP mode is only for `curl` inspection: package URLs require HTTPS
and will be rejected during module resolution.

## Source and validation

At startup the server reads `dist/update-manifest.json` without rewriting it,
including release notes, source versions, checksums and signatures.
ZIP assets are located in `dist/` or `dist/modules/`. Each entry must specify a
plain ZIP `asset_name` and a matching SHA-256 checksum. Missing or ambiguous
assets, paths escaping `dist`, and explicit package download URLs stop startup.
Only the manifest and its referenced ZIPs are exposed, not the whole directory.

The data is held in memory for the lifetime of the server. Restart after a new
build; `--core-current` and `--module-current` do not alter real package versions.
Historical core manifests are not loaded into extra releases: this server
offers a single release, not an emulation of release history.

The tag uses `module_latest_version` when present, otherwise the latest core
version. The endpoints are:

- `/repos/fake/real-update/releases/latest`
- `/repos/fake/real-update/releases?per_page=4&page=1`
- `/repos/fake/real-update/releases/tags/v0.8.0` (tag depends on the manifest)
- `/download/real-update/<tag>/<asset>`

As in the fake GitHub server, the owner is ignored; `fake` is the recommended
test owner. No authentication is required, so a public tunnel exposes the
allowlisted release assets. Stop it when finished.
