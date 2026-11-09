# Fake update server – Private server (public access)

Local test server for the `custom_update` channel type **Private server (public access)**.
No authentication. Pure Python 3.8+ standard library.

## Run

From the repository root, `./server/public-access.sh` starts the server and a
random ngrok tunnel. Use `--ngrok-domain my-domain.ngrok-free.dev` for a specific
domain, `--public-url https://your-tunnel.example` for an existing tunnel, or
`--no-ngrok` for local-only use. See [the launcher guide](../README.md).

Options: `--host` (default `0.0.0.0`), `--port`, `--core-current 342`, `--module-current 0.5.0`
(set them to the versions installed in your CRM so "update available" scenarios offer a newer one),
`--public-url https://...` (base advertised in absolute package URLs), `--tls-cert/--tls-key`, `--generate-cert`.

Open `http://localhost:8080/` to list all scenarios.

## HTTPS is mandatory in the module

The module accepts only `https://` server URLs and verifies certificates. Choose one:

1. **Tunnel (easiest, real certificate)**: `cloudflared tunnel --url http://localhost:8080` (or `ngrok http 8080`),
   then use the tunnel URL as server URL and start the server with `--public-url <tunnel-url>`.
2. **mkcert (trusted local CA)**: `mkcert -install && mkcert localhost 127.0.0.1`, then
   `python3 app.py --tls-cert localhost+1.pem --tls-key localhost+1-key.pem`.
   PHP must trust the mkcert CA (`curl.cainfo` / `openssl.cafile` pointing to a bundle that includes it).
3. **Self-signed**: `python3 app.py --generate-cert` (creates `cert.pem`/`key.pem`). Works with `curl -k`,
   but the module will reject it unless PHP's CA bundle trusts that certificate.

## Channel URLs (one scenario per URL)

Add a channel of type *Private server (public access)* with server URL `https://<host>/<scenario>`:

| Scenario | Expected module behavior |
|---|---|
| `core-update` | Update available, package applies (marker file only) |
| `module-update` | Module update available |
| `core-and-module` | Module update required before the core update |
| `core-history` | Historical core manifest resolves the first update step |
| `absolute-url` | Package resolved from an absolute same-host `url` (needs `--public-url`) |
| `up-to-date` | "Up to date" |
| `no-package` | Newer version, no compatible package |
| `foreign-url` | Download refused (other host) |
| `http-url` | Download refused (plain http) |
| `missing-asset` | Check OK, download fails with 404 |
| `empty-zip` | "Downloaded package is empty" |
| `corrupt-zip` | ZIP rejected |
| `traversal-zip` | ZIP rejected (`../` entry) |
| `disallowed-zip` | ZIP rejected (path outside allowed roots) |
| `invalid-json` | Check error: invalid manifest |
| `empty-manifest` | Up to date / nothing offered |
| `server-error` | Check error: HTTP 500 |
| `not-found` | Check error: HTTP 404 |
| `slow` | Check error: timeout (30s) |
| `oversized` | Check error: response too large |
| `redirect` | Check error: redirect not followed |

Fake packages contain only a harmless marker file (`application/custom_update_test_marker.txt` or
`modules/custom_update/TEST_MARKER.txt`); they do not change the installed version, so the same
update keeps being offered after applying it.

## Log

Everything is written to `server/public-access/server.log` (and stdout): each request with its
relevant headers, and each response with status and size. Follow it live:

```bash
tail -f server/public-access/server.log
```

## Quick check without the module

```bash
curl -s http://localhost:8080/core-update/update-manifest.json
```
