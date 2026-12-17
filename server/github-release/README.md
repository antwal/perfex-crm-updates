# Fake update server – GitHub Releases emulation

Local test server for the `custom_update` channel type **GitHub Releases**. It emulates the
parts of the GitHub REST API and the asset downloads that the module uses. Pure Python 3.8+
standard library. Manifests and ZIPs are generated at runtime (nothing is read from `./dist`).

For actual release packages from `dist`, use the separate
[real-update server](../real-update/README.md); the scenarios here remain fake.

Launch modes (ngrok, external tunnel, local HTTPS), common options and HTTPS limits are
described in the [launcher guide](../README.md).

## Run

```bash
./server/github-release.sh --artifacts-dir "$RUN_DIR/github-release" \
  --module-current 0.7.1
```

The default port is 8082. The root page lists the scenarios and prints the line to add to
the CRM configuration.
Create `RUN_DIR` using the [canonical guide](../README.md#start-a-server).
Its phase folder holds server/tunnel logs and any generated TLS pair, not this
source folder. See the [retention and testing contract](../README.md#logs-and-tests);
the browser skill keeps its separate `test-artifacts/` run tree.

## Point the CRM at the server

1. In the CRM `application/config/app-config.php` add the HTTPS public/base URL of the
   server, without a trailing path:

   ```php
   define('CUSTOM_UPDATE_GITHUB_API_BASE', 'https://<crm-reachable-host>');
   ```

   Include a port in the URL when the CRM reaches the server on a non-default HTTPS port.

2. In Setup > Settings > Update add a **GitHub Releases** channel with any owner (for example
   `fake`) and a scenario name as repository (for example `module-history`). For scenarios
   that resolve a package, add the exact package-asset hostname to **Additional package
   download hosts**. Enter only the hostname, without scheme or path; include an explicit
   port if it appears in the asset URL. This is needed because the emulator serves
   assets from its public host, which is not in the module's default GitHub-host allowlist.
3. Remove the constant when the test is over; the module then uses `api.github.com` again.

Use the same HTTPS value as `--public-url` when the server sits behind a tunnel, because
asset links are built from it. Package URLs use the server's public base URL; if it uses
plain HTTP, the module rejects those package URLs. Use local HTTP only to inspect endpoints
with `curl`, not to check package resolution.

## Endpoints

- `GET /repos/<owner>/<scenario>/releases/latest`
- `GET /repos/<owner>/<scenario>/releases?per_page=N&page=P`
- `GET /repos/<owner>/<scenario>/releases/tags/<tag>`
- `GET /download/<scenario>/<tag>/<asset>`

Releases are returned newest first. The owner is ignored.

## Scenarios (repository name)

| Scenario | Releases (newest first) | Expected behavior |
|---|---|---|
| `module-history` | newer and older module releases | The next compatible module package found across releases |
| `module-only` | module only | Module update |
| `other-module` | newer module announced, but only packages of other modules / other versions | "Up to date": entries for modules that are not installed and incompatible versions are ignored |
| `module-chain` | chained custom_update upgrades plus an ignored other module | The upgrade for the installed version is offered, then the next one |
| `multi-module` | one manifest for `custom_update` and `other_module`, plus an entry without `module` and one with a malformed checksum | Offers for every installed module; the malformed entry is listed as discarded and the unnamed one is only counted |
| `up-to-date` | the only entry targets the installed version | "Up to date" |
| `no-manifest` | module ZIP without `update-manifest.json` | Channel error: release asset filenames are no longer used (0.9.0) |
| `deep-history` | module package about 18 releases back | Found within 5 pages of 4 releases |
| `too-deep-history` | module package 23 releases back | Not found (search limit) |
| `no-package` | newer module release targets another installed version | "Up to date": nothing applies to the installed version |
| `additional-download-host` | module package has a direct URL on `downloads.example.com` | Discarded with only the server's asset host allowlisted; offered after the exact `downloads.example.com` host is added; check-only, no package request |
| `foreign-url` | manifest module package URL points to `evil.example.org` | Entry discarded and listed in the channel card: the host is not allowlisted |
| `http-url` | manifest module package URL uses plain HTTP | Entry discarded and listed in the channel card: package URLs must use HTTPS |
| `rate-limited` | HTTP 403 | Rate-limit error |
| `no-releases` | HTTP 404 | "No releases" error |

Set `--module-current` to the installed module version so the scenarios offer
newer versions. Module packages are built from the repository module with the offered
`Version:` header (see the [server guide](../README.md)); applying one raises the installed
module version, so use a disposable test installation.
