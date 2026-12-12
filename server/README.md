# Fake and real update servers

These local servers provide fake scenarios and real release packages for testing the `custom_update` module.
Do not use them in production.

- In the fake servers, manifests and ZIPs are generated at runtime, in memory. They do **not** read
  `./dist`, `security/` or `CHANGELOG.md`, so they never serve the real release packages
  or release notes. The `additional_data` values in the fake manifests are hard-coded.
- Fake module ZIPs are built from the repository's `modules/custom_update/` (without `tests/`)
  with the `Version:` header set to the offered version and a no-op migration for it, because
  `custom_update` 0.8.9 and later accept only packages inside `modules/custom_update/` whose
  header matches the manifest. **Applying one really installs that module code and raises the
  installed module version**: use a disposable test installation. Set
  `CUSTOM_UPDATE_MODULE_SOURCE` to build them from another module folder.
- Fake core ZIPs contain only `application/custom_update_test_marker.txt`. They are never
  installed; they exercise the *core data is ignored* note.
- Fake manifests are built relative to the versions the CRM currently runs
  (`--core-current`, `--module-current`).

Three fake servers are available, one per channel type:

| Launcher | Channel type | Authentication | Default port |
|---|---|---|---|
| `./server/public-access.sh` | Private server (public access) | none | 8080 |
| `./server/purchase-code.sh` | Private server (purchase code) | purchase code | 8081 |
| `./server/github-release.sh` | GitHub Releases (emulated API) | none | 8082 |

For **real packages** instead of generated scenarios, run
`./server/real-update.sh --github-release --artifacts-dir "$RUN_DIR/real-update"`
(port 8083; create `RUN_DIR` as described below). It serves only the
`real-update` repository using a snapshot of `dist/update-manifest.json` and
its referenced ZIPs. The same ngrok, port and TLS launcher options apply.
Unlike the fake servers above, applying these packages changes the installation;
use a backed-up test CRM.
See [the real-update guide](real-update/README.md).

## Requirements

- Python 3.8 or later; the servers use only the standard library. The launchers
  check, in order, the active virtualenv, `server/venv/bin/python` and every `python3`
  on `PATH`. An unusable local virtualenv produces a warning.
- [ngrok](https://ngrok.com/) in `PATH`, configured with an account and auth token, for
  the default tunnel mode only.
- `openssl` in `PATH` only for `--generate-cert`.

## HTTPS requirement and connection modes

The module accepts only `https://` channel URLs and verifies the certificate, so the
URL must be served over HTTPS with a certificate trusted by the PHP running the CRM.
Choose one mode:

| Mode | Command | Certificate | Notes |
|---|---|---|---|
| ngrok, random URL (default) | `./server/public-access.sh` | ngrok (trusted) | Recommended. The URL changes at every start. |
| ngrok, fixed domain | `--ngrok-domain my-domain.ngrok-free.dev` | ngrok (trusted) | The domain must belong to your ngrok account. |
| Existing external tunnel | `--public-url https://your-tunnel.example` | tunnel (trusted) | Only the server starts; point the tunnel at the local port. |
| Local HTTPS, own certificate | `--no-ngrok --tls-cert "$RUN_DIR/tls/cert.pem" --tls-key "$RUN_DIR/tls/key.pem"` | yours | Generate the test pair in the run directory, for example with [mkcert](https://github.com/FiloSottile/mkcert); the CRM's PHP/cURL runtime must trust its CA. Preserve system roots when configuring a CA bundle. |
| Local HTTPS, self-signed | `--no-ngrok --generate-cert` | self-signed | See the limits below. |
| Local HTTP | `--no-ngrok` | none | Inspection with `curl` only. The module rejects `http://` channel URLs. |

Limits and warnings:

- A self-signed certificate (`--generate-cert`) is rejected by the module unless PHP's CA
  bundle trusts it. Use it for isolated loopback checks with a per-process CA file,
  not as a substitute for configuring a trusted issuing CA in a CRM.
  Each invocation generates a fresh `tls-*/cert.pem` and `key.pem` under
  `--artifacts-dir`, or a new `tests-server/manual/` run directory when omitted.
  The pair is valid for 365 days and only for `localhost` and `127.0.0.1`.
  Its directory is private and its key has mode `0600`; previous pairs are retained.
  OpenSSL output is kept beside the pair. Do not combine `--generate-cert` with
  `--tls-cert` or `--tls-key`, or disable TLS verification.
- `localhost` addresses are not reachable from another host or container. When the CRM
  runs elsewhere, use a tunnel or pass `--public-url` with an address that CRM can reach.
- ngrok forwards plain HTTP to the local server, so TLS options (`--tls-cert`,
  `--tls-key`, `--generate-cert`) cannot be combined with an ngrok tunnel. The launcher
  stops with an error; add `--no-ngrok` (or `--public-url`) to serve HTTPS directly.
- `--ngrok` and `--ngrok-domain` cannot be combined with `--no-ngrok` or `--public-url`.
- Without `--public-url`, the server advertises `http(s)://localhost:<port>` in absolute
  package URLs (the `absolute-url` scenario needs a reachable public URL).
- The default bind address is `0.0.0.0`, so the server is reachable from your network.
  Use `--host 127.0.0.1` for local-only access. A public tunnel exposes a test server to
  the internet: use test codes only, stop it when finished and never expose production
  credentials or data.

## Start a server

Run from the repository root. Create a private retained run directory first, then
start only the server needed for the current phase. Keep the process running while
testing; press `Ctrl+C` to stop the server and its tunnel.

```bash
mkdir -p tests-server
RUN_DIR="$(mktemp -d "$PWD/tests-server/manual-$(date +%Y%m%d-%H%M%S)-XXXXXX")"
./server/public-access.sh --artifacts-dir "$RUN_DIR/public-access"
# Alternative phases:
./server/purchase-code.sh --artifacts-dir "$RUN_DIR/purchase-code" --codes TEST-VALID-CODE
./server/github-release.sh --artifacts-dir "$RUN_DIR/github-release"
```

For every automatic, manual or skill-driven test, generate local TLS files in that
test's run directory and pass their paths with `--tls-cert` and `--tls-key`.
Do not generate or reuse test keys in `server/<server>/`. Existing explicit PEM
path options remain supported; they do not copy, relocate or change trust in a
certificate. Generate CA-issued test pairs with the confirmed reachable host in
the SAN. Never use production keys. HTTPS tunnels need no local certificate.
The browser skill uses its separate `test-artifacts/` layout described below.

The launcher prints the tunnel URL. For public-access and purchase-code servers, create a channel of the matching type
with the URL `https://<host>/<scenario>`, for example `https://<tunnel-host>/module-update`.
If the tunnel URL changes, update the channel URL.

## Options

Launcher options (handled by the `.sh` scripts):

| Option | Meaning |
|---|---|
| `--ngrok` | Start an ngrok tunnel (default). |
| `--ngrok-domain HOST` | Start ngrok on a specific domain (hostname only). |
| `--no-ngrok` | Start only the local server. |
| `--public-url URL` | Use an existing public base URL; no ngrok. |
| `--port N` | Local port. |
| `-h`, `--help` | Show launcher and server options. |

Server options (passed to `app.py`, all servers):

| Option | Default | Meaning |
|---|---|---|
| `--host` | `0.0.0.0` | Bind address. |
| `--core-current` | `342` | Core version installed in the CRM, digits only. |
| `--module-current` | `0.5.0` | `custom_update` version installed in the CRM. |
| `--tls-cert`, `--tls-key` | none | PEM certificate and key to serve HTTPS directly. |
| `--generate-cert` | off | Generate and use a self-signed `cert.pem`/`key.pem`. |
| `--artifacts-dir DIR` | none | Retained run directory for server logs and generated TLS; the launcher also puts uniquely named tunnel logs here. |
| `--log-file PATH` | `<artifacts-dir>/server.log`, otherwise `<server-folder>/server.log` | Explicit server log destination; its parent must exist and be writable. |

Set `--core-current` and `--module-current` to the versions installed in the CRM so the
"update available" fake scenarios offer a newer version. These options do not alter
the real-update manifest or package versions. Options specific to a server are
described in its own guide:

- [Public-access server](public-access/README.md)
- [Purchase-code server](purchase-code/README.md)
- [GitHub Releases emulation](github-release/README.md)
- [Real update server](real-update/README.md)

## Scenarios

The server root (`/`) lists the scenarios. Each channel URL uses one scenario. The
public-access and purchase-code servers expose the same ones (the GitHub emulation has
its own scenarios, see its guide):

| Scenario | Expected module behavior |
|---|---|
| `core-update` | Core-only manifest: "Up to date" plus the *core data is ignored* note |
| `module-update` | Module update available and installable |
| `core-and-module` | Module update offered plus the *core data is ignored* note |
| `core-history` | Core manifest with `core_history`: "Up to date" plus the note |
| `absolute-url` | Module package resolved from an absolute same-host `url` (needs a reachable `--public-url`) |
| `up-to-date` | "Up to date" |
| `no-package` | Newer module version, no compatible package |
| `foreign-url` | Package refused (other host) |
| `http-url` | Package refused (plain http) |
| `missing-asset` | Check OK, download fails with 404 |
| `empty-zip` | "Downloaded package is empty" |
| `corrupt-zip` | ZIP rejected |
| `traversal-zip` | ZIP rejected (`../` entry) |
| `disallowed-zip` | ZIP rejected (core path outside `modules/custom_update/`) |
| `other-module-zip` | ZIP rejected (path in another module folder) |
| `version-mismatch` | ZIP rejected (`Version:` header differs from the manifest) |
| `invalid-json` | Check error: invalid manifest |
| `empty-manifest` | Up to date / nothing offered |
| `server-error` | Check error: HTTP 500 |
| `not-found` | Check error: HTTP 404 |
| `slow` | Check error: timeout (30s) |
| `oversized` | Check error: response too large |
| `redirect` | Check error: redirect not followed |

## GitHub Releases emulation

`./server/github-release.sh` emulates the GitHub REST API (`/repos/<owner>/<repo>/releases`)
and the asset downloads, so GitHub channels can be tested without publishing anything.
The module only talks to it when `CUSTOM_UPDATE_GITHUB_API_BASE` is defined in the CRM
`app-config.php`; this is deliberately not configurable from the UI. For module checks,
use a CRM-reachable trusted HTTPS tunnel, such as the launcher's default ngrok tunnel.
Package asset URLs use the server's `--public-url`; with plain HTTP the module rejects
them, so local HTTP is suitable only for inspecting endpoints with `curl`, not for
checking package updates. Add the package asset hostname (and any explicit port in the
asset URL) to
**Additional package download hosts** on each GitHub channel that resolves a package;
the host is not in the module's default download-host allowlist. Remove the API constant
after testing. See [the guide](github-release/README.md).

## Troubleshooting

- `ERR_NGROK_334`: the requested domain is already online. Stop the existing tunnel,
  including one running on another machine, or choose another domain. Check active
  endpoints in the ngrok dashboard or the local inspector at `http://127.0.0.1:4040`.
  Do not enable endpoint pooling unless load balancing between servers is intentional.
- The module reports a certificate error: the certificate is not trusted by PHP. Use ngrok,
  a trusted tunnel, or a certificate whose issuing CA is trusted by PHP/cURL. Preserve the
  system roots when configuring a CA bundle; if `openssl.cafile` is set, account for its
  precedence over `curl.cainfo`.
- The CRM cannot reach the server: see the `localhost` and bind-address warnings above.

## Logs and tests

With `--artifacts-dir`, requests and responses are printed to the terminal and
appended to `<artifacts-dir>/server.log`, unless `--log-file` overrides it.
Tunnel output uses a new `<artifacts-dir>/ngrok.log.*` at every start, preserving
earlier starts. A bad log destination stops startup instead of falling back.

For compatibility, omitting both destination options still appends server logs to
`server/<server>/server.log` and truncates its `ngrok.log` when a tunnel starts.
Use the retained mode above for tests; do not clear existing logs.
The manually requested browser test kit is documented in
[`tests/e2e/custom_update/README.md`](../tests/e2e/custom_update/README.md).

Server source and documentation are tracked. Logs, virtual environments and caches
are ignored by Git, as are `tests-server/` and `test-artifacts/`. These are local,
potentially sensitive evidence, not release assets. Never add keys to Git or
publish entire run directories. There is no automatic archive cleanup.

### Automatic server regressions

```bash
python3 -m unittest discover -s server/tests
```

The suite creates one lazy shared
`tests-server/<timestamp-microseconds>-<short-HEAD>-<unique>/` directory per process
when a test first needs artifacts, not just on import. Repeated cases receive
distinct subdirectories. Fixtures, PHP drivers, synthetic packages written to
disk, API response snapshots, stdout/stderr (including failed/timed-out commands),
server/tunnel logs and ephemeral TLS files are retained. Intentional negative-test
mutations, such as deleting a missing-package fixture, are not undone.
The in-process real-update test uses only generated fixtures, never `dist/`;
its scoped log handler is removed after its server and threads stop.

`metadata.json` records the timezone-aware start/end times, actual command, tool
versions, full/short commit, dirty state and initial/final input hashes.
With Git, inputs are tracked and non-ignored source files under `server/` and
`modules/custom_update/`, plus `.gitignore` and the focused helper test. Without
Git/HEAD, an explicit filesystem inventory covers those roots using source
extensions (`.py`, `.sh`, `.php`, `.json`, `.md`, `.js`, `.css`, `.html`, `.txt`).
Virtualenvs, caches, logs and TLS material are excluded. Missing Git/HEAD is
reported in the terminal and metadata (`no-git` directory); tests may still run,
but cannot serve as final verification.

Finalization normally runs at process exit. `status: complete` means metadata
finalization completed, **not that tests passed**. An interrupted process can
leave `running` or `incomplete` metadata. Input changes make the run non-conclusive
even if unittest exits successfully. A final verification requires the expected
commit, clean tree at both ends, stable inputs and complete metadata; check the
terminal result and skip count separately. Start/end hashes cannot detect a change
that was reverted between snapshots or reconstruct a dirty source tree.
Python import caches may be recreated and remain ignored; they are not test inputs.

Focused infrastructure regressions use
`python3 -m unittest discover -s tests -p test_server_artifacts.py`; their minimal
temporary contexts do not recursively run the server suite.

### Browser evidence

The manually requested UI skill retains its own
`test-artifacts/custom-update-e2e/<timestamp>/` tree, including per-server logs,
TLS pairs when needed, and screenshots. Pass a phase subdirectory with
`--artifacts-dir` at every start. Keep this tree distinct from `tests-server/`.
No server regression authorizes CRM access, package installation, or a browser run.
