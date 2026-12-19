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
Before the first start, create a private run directory from the repository root:

```bash
mkdir -p test-artifacts/custom-update-e2e
RUN_DIR="$(mktemp -d "$PWD/test-artifacts/custom-update-e2e/$(date +%Y%m%d-%H%M%S)-XXXXXX")"
```

Keep that path for the whole run. Pass a phase subdirectory with
`--artifacts-dir` at every start/restart so all logs and any generated TLS files
stay under this run, not the server source directories. See
[the canonical artifact contract](../../../server/README.md#logs-and-tests).
The automatic suite's `tests-server/` tree is separate.

1. **GitHub Releases emulation:** start
   `./server/github-release.sh --artifacts-dir "$RUN_DIR/github-release"` with the
   versions found on the test CRM, using its default ngrok tunnel or another
   CRM-reachable trusted HTTPS tunnel. Local HTTPS is permitted only with the
   network reachability, certificate SAN, and PHP trust requirements below;
   never use local HTTP for a module check. Before starting the server or changing
   the CRM, use `ask_user` to ask for any missing test-environment details. Report
   the exact `CUSTOM_UPDATE_GITHUB_API_BASE` setting and any required command; if
   the user needs help, give environment-specific instructions only after asking
   for the relevant runtime details. Stop until the user confirms each manual
   change. Then delete the existing channels and add the GitHub fake channels.
   For each channel that resolves a package, add the exact hostname from the
   server's package URL to **Additional package download hosts** (no scheme or
   path; include an explicit port if the URL contains one) before checking.
   For `additional-download-host`, keep the server's asset host configured and
   check without `downloads.example.com`; the external URL should be rejected.
   Add exactly `downloads.example.com` to that channel and repeat **Check all
   channels**; the module update should then be offered. This is a check-only
   policy test; do not contact the external host or download the package.
   Afterward stop the server and ask the user to remove the constant. Wait for
   confirmation before starting another test server.
2. **Private server (public access):** after the GitHub setting is confirmed
   removed, start `./server/public-access.sh --artifacts-dir "$RUN_DIR/public-access"`.
   Replace the previous phase's test
   channels with the public-access scenarios, run the checks, and remove those
   channels before the next phase.
3. **Private server (purchase code):** start
   `./server/purchase-code.sh --artifacts-dir "$RUN_DIR/purchase-code" --codes TEST-VALID-CODE --require-site <crm-base-url>`
   with the confirmed CRM base URL. Ask the user for it if it is not already
   known; do not infer it. Add the purchase-code scenarios and run the checks.
   Reuse a channel to simulate the invalid, expired, and rate-limited codes. To
   verify site binding, restart the server with a deliberately different
   `--require-site` value, check the error, then restart it with the correct CRM
   URL and verify the valid code succeeds. Preserve the logs across these
   restarts, then remove the test channels.

Public-access and purchase-code channels require HTTPS with a certificate trusted
by the CRM's PHP runtime. Use the documented ngrok/external-tunnel mode or a
trusted TLS certificate; local plain HTTP is only suitable for inspecting a
server, not for checking the module. For server startup options, CRM reachability,
and scenario descriptions, see
[`server/README.md`](../../../server/README.md) and its linked server guides. Use
the actual installed module version when starting each server.

### Optional local HTTPS for a containerized CRM

The automated PHP transport test runs on the machine executing the test, where
loopback is appropriate. For a UI test, PHP runs in the CRM container, so
`127.0.0.1` refers to that container rather than the machine hosting the fake
server. Use the default trusted HTTPS tunnel unless local HTTPS is specifically
needed.

For local HTTPS, first ask the user for the host name/IP and port reachable from
the CRM's PHP runtime and the server bind address. Do not assume the host's LAN
address, DNS name, or container gateway. The same reachable host must be used
in the server's `--public-url`, the CRM's `CUSTOM_UPDATE_GITHUB_API_BASE`, and
the certificate SAN. Add that exact asset host and port to **Additional package
download hosts**.

Generate the test certificate/key directly in `"$RUN_DIR/tls"` with the confirmed
SAN, a private directory and key mode `0600`; never use production keys or
generate/reuse the pair in a server source directory. Use an appropriate
CA-issued pair and reuse it within this run when needed. The automatic
`--generate-cert` localhost pair does not establish CRM trust.

Use this command template only after confirming the values and generating the
run-local pair. Replace every placeholder before sharing or running it:

```bash
./server/github-release.sh --no-ngrok --host <bind-address> --port <port> \
  --artifacts-dir "$RUN_DIR/github-release" \
  --public-url https://<crm-reachable-host>:<port> \
  --tls-cert "$RUN_DIR/tls/cert.pem" --tls-key "$RUN_DIR/tls/key.pem"
```

The certificate must include the reachable DNS name or IP in its SAN, and the
CRM container's PHP/cURL runtime must trust the issuing CA. If CA configuration
is needed, do not give generic install commands: ask for the container's OS/base
image and PHP configuration method, then provide the matching commands. Preserve
the system CA roots; do not trust only the server leaf certificate or replace
the system bundle with a development-only CA. When `openssl.cafile` is set,
account for its precedence over `curl.cainfo`.

Do not edit `app-config.php`, PHP/container configuration, firewall settings,
or server networking yourself. Use `ask_user` to pause for the user's decision
and confirmation, and do not proceed while waiting. The tunnel route avoids
changing the CRM's PHP trust configuration and remains recommended.

## Scenario inventory

Run every listed fake scenario through the UI check flow. Public-access and
purchase-code servers share the 18 check scenarios below. The servers also expose
`other-module-zip` and `version-mismatch`, which require downloading a package to
reach validation and are not executed in this check-only UI procedure.
GitHub-specific cases are listed separately. Expected error responses are part
of the test; compare the result with the documented behavior rather than treating
every error as a defect.

| Public-access and purchase-code scenario | Expected check result / scope |
|---|---|
| `module-update` | `custom_update` module update available |
| `absolute-url` | Same-host absolute package URL is resolved |
| `up-to-date` | Up to date |
| `no-package` | Up to date: nothing applies to the installed version |
| `foreign-url` | Entry discarded and listed in the channel card warning (other host) |
| `http-url` | Entry discarded and listed in the channel card warning (plain HTTP) |
| `missing-asset` | Check result only; package 404 is Not executed |
| `empty-zip` | Check result only; empty-package rejection is Not executed |
| `corrupt-zip` | Check result only; invalid-ZIP rejection is Not executed |
| `traversal-zip` | Check result only; traversal rejection is Not executed |
| `disallowed-zip` | Check result only; disallowed-path rejection is Not executed |
| `invalid-json` | Manifest parse error is shown |
| `empty-manifest` | Channel error: `module_packages` missing or empty |
| `server-error` | Server error is shown |
| `not-found` | Not-found error is shown |
| `slow` | Timeout error is shown; the server's delayed response is expected |
| `oversized` | Oversized-manifest error is shown |
| `redirect` | Redirect error is shown; the redirect is not followed |

| GitHub Releases repository scenario | Expected check result / scope |
|---|---|
| `module-history` | Compatible module package resolved across releases |
| `module-only` | Module update available |
| `other-module` | Entries for modules that are not installed and incompatible versions ignored; up to date |
| `module-chain` | First compatible module upgrade is offered; applying the chain is Not executed |
| `up-to-date` | Up to date |
| `multi-module` | `custom_update` offered; entries for modules that are not installed are ignored; the entry without `module` is counted in the channel card warning |
| `no-manifest` | Channel error: the latest release has no `update-manifest.json` |
| `deep-history` | Module package found within the release search limit |
| `too-deep-history` | Package outside the search limit is not found |
| `no-package` | Up to date: nothing applies to the installed version |
| `foreign-url` | Entry discarded and listed in the channel card warning: `evil.example.org` is not allowlisted |
| `http-url` | Entry discarded and listed in the channel card warning: the direct package URL is not HTTPS |
| `additional-download-host` | Entry discarded with only the server's asset host allowlisted; module update offered after exact `downloads.example.com` is added; package request is Not executed |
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

Fake server requests and responses are recorded in
`"$RUN_DIR/<server>/server.log"`. These logs append across phase restarts.
With `--artifacts-dir`, each tunnel start writes a distinct `ngrok.log.*` beside
the server log, rather than truncating an earlier tunnel log. Do not clear logs.

Store run-specific screenshots and copied excerpts, if needed, in
`test-artifacts/custom-update-e2e/<timestamp>/`. This is ignored by Git; the
tracked runbook and skill are the reusable kit. Correlate evidence using the
scenario, request path, timestamp, and response status. Inspect browser console
and network activity; inspect CRM PHP/web-server logs only if available.
The same private run tree holds any TLS pair. Do not publish private keys or
entire artifact directories with a report.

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
