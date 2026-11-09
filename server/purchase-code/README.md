# Fake update server – Private server (purchase code)

Local test server for the `custom_update` channel type **Private server (purchase code)**.
Every request (manifest and package) needs `Authorization: Bearer <purchase code>`.
Pure Python 3.8+ standard library.

## Run

From the repository root, `./server/purchase-code.sh --codes TEST-VALID-CODE`
starts the server and a random ngrok tunnel. Use
`--ngrok-domain my-domain.ngrok-free.dev` for a specific domain,
`--public-url https://your-tunnel.example` for an existing tunnel, or
`--no-ngrok` for local-only use. See [the launcher guide](../README.md).

Options: `--codes a,b` (accepted codes, default `TEST-VALID-CODE`), `--require-site https://my-crm.example.com`
(reject requests whose `X-Site-Url` differs), `--host`, `--port`, `--core-current 342`, `--module-current 0.5.0`,
`--public-url https://...`, `--tls-cert/--tls-key`, `--generate-cert`.

Open `http://localhost:8081/` to list all scenarios and accepted codes.

## Purchase codes to type in the channel form

| Code | Server answer |
|---|---|
| any code listed in `--codes` (default `TEST-VALID-CODE`) | 200 |
| `TEST-EXPIRED-CODE` | 403 "Purchase code expired" |
| `TEST-RATELIMIT` | 429 |
| any other code | 401 "Invalid purchase code" |

The module must show a clear purchase-code error for 401/403 and keep the stored code encrypted
(editing a channel with a blank code field keeps the current one: edit, save, check again).

## HTTPS is mandatory in the module

The module accepts only `https://` server URLs and verifies certificates:

1. **Tunnel (easiest)**: `cloudflared tunnel --url http://localhost:8081` (or `ngrok http 8081`), then use the
   tunnel URL and start with `--public-url <tunnel-url>`.
2. **mkcert**: `mkcert -install && mkcert localhost 127.0.0.1`, then
   `python3 app.py --tls-cert localhost+1.pem --tls-key localhost+1-key.pem` (PHP must trust the mkcert CA).
3. **Self-signed**: `python3 app.py --generate-cert` (works with `curl -k`; rejected by the module unless trusted).

## Channel URLs (one scenario per URL)

Add a channel of type *Private server (purchase code)* with server URL `https://<host>/<scenario>`
and a code from the table above. Scenarios are the same as the public-access server:

`core-update`, `module-update`, `core-and-module`, `core-history`, `absolute-url`, `up-to-date`, `no-package`,
`foreign-url`, `http-url`, `missing-asset`, `empty-zip`, `corrupt-zip`, `traversal-zip`,
`disallowed-zip`, `invalid-json`, `empty-manifest`, `server-error`, `not-found`, `slow`,
`oversized`, `redirect` (see `../public-access/README.md` for the expected result of each one).

Extra checks specific to this server:

- Valid code + `core-update`: check succeeds and the package downloads (the download is authenticated too).
- Wrong code: check fails with a purchase-code message.
- `foreign-url`: the module must refuse the download, so the code is never sent to `evil.example.org`
  (verify in the log that no request reaches this server for that URL).
- `--require-site https://your-crm` with a different CRM URL: 403, proving `X-Site-Url` is sent.

Fake packages only contain a harmless marker file and do not change the installed version.

## Log

Written to `server/purchase-code/server.log` (and stdout): every request with `Authorization`
(masked, e.g. `Bearer TEST***DE`), `X-Site-Url`, `User-Agent`, plus `AUTH DENIED` lines with the reason and every
response status.

```bash
tail -f server/purchase-code/server.log
```

## Quick check without the module

```bash
curl -s -H "Authorization: Bearer TEST-VALID-CODE" http://localhost:8081/core-update/update-manifest.json
```
