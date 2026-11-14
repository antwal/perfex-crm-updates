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
./server/github-release.sh --core-current 342 --module-current 0.7.1
```

The default port is 8082. The root page lists the scenarios and prints the line to add to
the CRM configuration.

## Point the CRM at the server

1. In the CRM `application/config/app-config.php` add (use the public/base URL of the server,
   without a trailing path):

   ```php
   define('CUSTOM_UPDATE_GITHUB_API_BASE', 'http://192.168.1.10:8082');
   ```

2. In Setup > Settings > Update add a **GitHub Releases** channel with any owner (for example
   `fake`) and a scenario name as repository (for example `mixed-history`). Optionally set
   **Updates to show** to test the scope filter.
3. Remove the constant when the test is over; the module then uses `api.github.com` again.

The constant accepts only `http://` or `https://` URLs. Use the same value as `--public-url`
when the server sits behind a tunnel, because asset links are built from it.

## Endpoints

- `GET /repos/<owner>/<scenario>/releases/latest`
- `GET /repos/<owner>/<scenario>/releases?per_page=N&page=P`
- `GET /repos/<owner>/<scenario>/releases/tags/<tag>`
- `GET /download/<scenario>/<tag>/<asset>`

Releases are returned newest first. The owner is ignored.

## Scenarios (repository name)

| Scenario | Releases (newest first) | Expected behavior |
|---|---|---|
| `mixed-history` | newer module-only, core-only, older module-only | Core and the next compatible module package found across releases |
| `core-only` | core only | Core update, no module |
| `module-only` | module only | Module update, no core |
| `core-and-module` | one release with both | Module required before the core |
| `other-module` | newer module announced, but only packages of other modules / other versions | "No compatible package": entries for other modules and incompatible versions are ignored |
| `module-chain` | chained custom_update upgrades plus an ignored other module | The upgrade for the installed version is offered, then the next one |
| `up-to-date` | nothing newer | "Up to date" |
| `legacy-assets` | no manifest, ZIP names only | Package resolved from asset names |
| `deep-history` | module package about 18 releases back | Found within 5 pages of 4 releases |
| `too-deep-history` | module package 23 releases back | Not found (search limit) |
| `no-package` | newer module and core releases whose packages target other versions | Update reported, no compatible package |
| `additional-download-host` | module package has a direct URL on `downloads.example.com` | Rejected until that exact host is added to the GitHub channel's **Additional package download hosts**; check-only, no package request |
| `rate-limited` | HTTP 403 | Rate-limit error |
| `no-releases` | HTTP 404 | "No releases" error |

Set `--core-current` / `--module-current` to the installed versions so the scenarios offer
newer ones. Applying an update installs a marker-only ZIP and never changes the installed
version.
