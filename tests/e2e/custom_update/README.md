# custom_update UI end-to-end test kit

This is a manually requested test of the `custom_update` module in the designated
Perfex test installation. It is not a CI test and does not start automatically.
Use the repository skill at
[`custom-update-ui-tests`](../../../.github/skills/custom-update-ui-tests/SKILL.md)
when the user explicitly asks to run it.

The test uses Chrome DevTools MCP to operate the Settings > System Update screen.
It replaces the installation's existing custom update channels without backing
them up. The installation is treated as disposable test data.

## Hard exclusions

- Do not start `server/real-update.sh` or test the `real-update` scenario.
- Do not download or install any update. Never click **Download and Install**.
- Do not test package ZIP contents, extraction, integrity, or installation. Mark
  those behaviors **Not executed** even when their channel check succeeds.
- Do not change production code, use real purchase codes, or invoke installation
  endpoints.

## Separate local signing test

The signed-package regression test is a command-line test, separate from this UI
procedure. When explicitly requested, run:

```bash
./scripts/test-custom-update-signing.sh --signs-dir ./dist/signs
```

It tests `CUSTOM_UPDATE_SIGNING_KEY_FILE` and package checksum/signature
verification in a temporary build workspace. It does not start a server, access
the CRM, download or apply an update. The reusable test keys, signed ZIP, and
manifest are stored in the Git-ignored `dist/signs/` directory. Report this result
separately from UI scenarios; the UI test's package downloads and installations
remain **Not executed**.

## Test phases and confirmation gates

Run one server phase at a time; the UI has a 25-channel limit.

### Optional local HTTPS from a Docker CRM

The current Python/PHP GitHub-emulation test injects an HTTP callback and does
not exercise real TLS transport. The proposed real-cURL test would run on the
host, where `127.0.0.1` is appropriate. For this UI test, the PHP request
originates inside the CRM container: `127.0.0.1` points to the container, not
the host running the fake server.

Use the default trusted HTTPS tunnel unless local HTTPS is specifically needed.
For local HTTPS, first confirm a host name/address reachable from the CRM
container. On Docker Desktop, try `host.docker.internal`; if it is unavailable,
use a reachable host LAN or Docker-network address. Bind the server to the
required host interface and use the same reachable host in `--public-url`,
`CUSTOM_UPDATE_GITHUB_API_BASE`, and the certificate SAN. Add the exact asset
host, including its port, to **Additional package download hosts**. The CRM
container must trust the certificate's issuing CA.

For example, only after confirming that `host.docker.internal` resolves and is
reachable from the CRM container:

```bash
./server/github-release.sh --no-ngrok --host 0.0.0.0 --port 8082 \
  --public-url https://host.docker.internal:8082 \
  --tls-cert cert.pem --tls-key key.pem
```

The certificate must include `DNS:host.docker.internal` in its SAN. Binding to
`0.0.0.0` exposes the server on all host interfaces; use a narrower interface
when possible, restrict access with the host firewall, and stop the server
after testing.

Direct local HTTPS may require user-managed environment changes: add
`define('CUSTOM_UPDATE_GITHUB_API_BASE', 'https://<reachable-host>:8082');` to
`application/config/app-config.php` and configure the CRM container's PHP/cURL
runtime to trust the issuing CA. Do not replace the existing system CA bundle
with only the development CA or trust only the server's leaf certificate.
phpinfo for the designated CRM reports PHP 8.4.14, cURL 8.14.1 and OpenSSL
3.5.1, with `curl.cainfo` and `openssl.cafile` unset. If PHP's CA configuration
is changed, preserve the existing system roots, restart the relevant PHP/web
server process, and verify the effective setting. If `openssl.cafile` is set,
account for its precedence over `curl.cainfo` in the PHP cURL configuration.

Do not edit `app-config.php`, PHP configuration, the container, or firewall
settings yourself. Provide the required values to the user and wait for them to
make and confirm any changes before proceeding. The tunnel route avoids the
PHP CA configuration change and remains recommended.

1. **GitHub Releases emulation:** start `./server/github-release.sh` with the
   versions found on the test CRM, using its default ngrok tunnel or another
   CRM-reachable trusted HTTPS tunnel. Local HTTPS is permitted only with the
   network reachability, certificate SAN, and PHP trust requirements above;
   never use local HTTP for a module check. Provide
   the HTTPS base URL printed by the launcher and wait while the user adds
   `define('CUSTOM_UPDATE_GITHUB_API_BASE', '<https-base-url>');` to
   `application/config/app-config.php`. Do not proceed until they confirm. Then
   delete the existing channels and add the GitHub fake channels. For each channel
   that resolves a package, add the exact hostname from the server's package URL
   to **Additional package download hosts** (no scheme or path; include an
   explicit port if the URL contains one) before checking.
   For `additional-download-host`, keep the server's asset host configured and check
   without `downloads.example.com`; the external URL should be rejected. Add
   exactly `downloads.example.com` to that channel and repeat **Check all
   channels**; the module update should then be offered. This is a check-only
   policy test; do not contact the external host or download the package.
   Afterward stop the server and ask the user to remove the constant. Wait for
   confirmation before starting another test server.
2. **Private server (public access):** after the GitHub setting is confirmed
   removed, start `./server/public-access.sh`. Replace the previous phase's test
   channels with the public-access scenarios, run the checks, and remove those
   channels before the next phase.
3. **Private server (purchase code):** start
   `./server/purchase-code.sh --codes TEST-VALID-CODE --require-site <crm-base-url>`
   with the actual CRM base URL. Add the purchase-code scenarios and run the
   checks. Reuse a channel to simulate the invalid, expired, and rate-limited
   codes. To verify site binding, restart the server with a deliberately
   different `--require-site` value, check the error, then restart it with the
   correct CRM URL and verify the valid code succeeds. Preserve the logs across
   these restarts, then remove the test channels.

Public-access and purchase-code channels require HTTPS with a certificate trusted
by the CRM's PHP runtime. Use the documented ngrok/external-tunnel mode or a
trusted TLS certificate; local plain HTTP is only suitable for inspecting a
server, not for checking the module. For server startup options, CRM reachability,
and scenario descriptions, see
[`server/README.md`](../../../server/README.md) and its linked server guides. Use
the actual installed core and module versions when starting each server.

## Scenario inventory

Run every listed fake scenario through the UI check flow. Public-access and
purchase-code servers share the 21 scenarios below. GitHub-specific cases are
listed separately. Expected error responses are part of the test; compare the
result with the documented behavior rather than treating every error as a defect.

| Public-access and purchase-code scenario | Expected check result / scope |
|---|---|
| `core-update` | Core update available |
| `module-update` | `custom_update` module update available |
| `core-and-module` | Both updates reported; module dependency is shown |
| `core-history` | Historical core package is resolved |
| `absolute-url` | Same-host absolute package URL is resolved |
| `up-to-date` | Up to date |
| `no-package` | Update announced, no compatible package |
| `foreign-url` | Inspect check result only; cross-host download refusal is Not executed |
| `http-url` | Inspect check result only; plain-HTTP download refusal is Not executed |
| `missing-asset` | Check result only; package 404 is Not executed |
| `empty-zip` | Check result only; empty-package rejection is Not executed |
| `corrupt-zip` | Check result only; invalid-ZIP rejection is Not executed |
| `traversal-zip` | Check result only; traversal rejection is Not executed |
| `disallowed-zip` | Check result only; disallowed-path rejection is Not executed |
| `invalid-json` | Manifest parse error is shown |
| `empty-manifest` | Up to date / nothing offered |
| `server-error` | Server error is shown |
| `not-found` | Not-found error is shown |
| `slow` | Timeout error is shown; the server's delayed response is expected |
| `oversized` | Oversized-manifest error is shown |
| `redirect` | Redirect error is shown; the redirect is not followed |

| GitHub Releases repository scenario | Expected check result / scope |
|---|---|
| `mixed-history` | Core and compatible module package resolved across releases |
| `core-only` | Core update available |
| `module-only` | Module update available |
| `core-and-module` | Both updates reported; module dependency is shown |
| `other-module` | Incompatible/other-module packages ignored; no compatible package |
| `module-chain` | First compatible module upgrade is offered; applying the chain is Not executed |
| `up-to-date` | Up to date |
| `legacy-assets` | Core package resolved from legacy asset name |
| `deep-history` | Module package found within the release search limit |
| `too-deep-history` | Package outside the search limit is not found |
| `no-package` | Update announced, no compatible package |
| `foreign-url` | Package resolution fails because `evil.example.org` is not allowlisted |
| `http-url` | Package resolution fails because the direct package URL is not HTTPS |
| `additional-download-host` | Rejected with only the tunnel host allowlisted; module update offered after exact `downloads.example.com` is added; package request is Not executed |
| `rate-limited` | GitHub API rate-limit error is shown |
| `no-releases` | No-releases error is shown |

For purchase-code authentication, reuse a channel and test these fake values:

| Code/configuration | Expected result |
|---|---|
| `TEST-VALID-CODE` | Successful check; authentication is masked in logs |
| Any other non-special fake value | Invalid-code error |
| `TEST-EXPIRED-CODE` | Expired-code error |
| `TEST-RATELIMIT` | Rate-limit response |
| Valid code with a mismatched `--require-site` value | Site-binding error |

Also edit a channel with the purchase-code field blank and verify that the saved
fake code remains usable, as documented by the purchase-code server guide. Never
include authorization values in screenshots or the final report.

## Cache and localization

`Custom_update` currently sets the successful-check cache TTL to 900 seconds
(15 minutes). Temporarily disable the other channels in the current phase so
**Check all channels** checks only one successful cache-test channel. This avoids
repeating slow/error scenarios while waiting for expiry. **Check all channels**
requests checks with `force=0`; the single-channel refresh control forces a
network request and cannot demonstrate cache reuse.

1. Check one successful channel and note its new check timestamp and the matching
   manifest/API request in the fake-server log.
2. Run **Check all channels** again within 15 minutes. Confirm the result is
   reused and there is no corresponding new manifest/API request.
3. Change the UI language and repeat **Check all channels** before the cache
   expires. Confirm the interface labels are in the selected language, the
   response reports `cached: true`, and no new manifest/API request appears.
4. After more than 15 minutes from the original check, run **Check all channels**
   again. Confirm the channel is checked on the server again.

Record actual elapsed time and evidence for each observation. The expiry check
requires waiting until more than 15 minutes after the original successful check.
Restore the user's original UI language and re-enable the temporarily disabled
channels after the cache check.

## Logs and evidence

Fake server requests and responses are recorded in each server's
`server.log`. These logs append across server starts. The launcher truncates
`ngrok.log` on startup, so copy it into the current run's evidence directory
before restarting if it contains relevant evidence. Do not clear either log.

Store run-specific screenshots and copied excerpts, if needed, in
`test-artifacts/custom-update-e2e/<timestamp>/`. This is ignored by Git; the
tracked runbook and skill are the reusable kit. Correlate evidence using the
scenario, request path, timestamp, and response status. Inspect browser console
and network activity; inspect CRM PHP/web-server logs only if available.

## Final report

Report each phase and scenario as **Passed**, **Failed**, **Blocked**, or
**Not executed**. Include:

- The test CRM's core/module versions and the fake server/scenario.
- Expected versus observed UI status/message and relevant timestamp.
- Unexpected console or network errors and correlated server-log evidence.
- Any inaccessible logs or blocked checks.
- Cache/localization observations and elapsed time for the TTL-expiry check.
- Explicit confirmation that `real-update`, package downloads, and installations
  were not executed.
- Confirmation that the test channels were removed, the GitHub API-base constant
  was removed by the user, and only servers started for this test were stopped.

Do not report package validation or installation behavior as passed.
