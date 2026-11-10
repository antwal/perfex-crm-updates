# Fake update server – Private server (purchase code)

Local test server for the `custom_update` channel type **Private server (purchase code)**.
Every request (manifest and package) needs `Authorization: Bearer <purchase code>`.
Pure Python 3.8+ standard library.

Launch modes (ngrok, external tunnel, local HTTPS), common options, HTTPS limits and the
full scenario table are described in the [launcher guide](../README.md).

## Run

From the repository root:

```bash
./server/purchase-code.sh --codes TEST-VALID-CODE
```

The default port is 8081. Open `http://localhost:8081/` (or `https://` when serving TLS
directly) to list the scenarios and the accepted codes.

## Server options

| Option | Default | Meaning |
|---|---|---|
| `--codes a,b` | `TEST-VALID-CODE` | Accepted purchase codes. |
| `--require-site URL` | none | Reject requests whose `X-Site-Url` header differs from this CRM URL (403). |

## Purchase codes to type in the channel form

| Code | Server answer |
|---|---|
| any code listed in `--codes` | 200 |
| `TEST-EXPIRED-CODE` | 403 "Purchase code expired" |
| `TEST-RATELIMIT` | 429 |
| any other code | 401 "Invalid purchase code" |

The module must show a clear purchase-code error for 401/403 and keep the stored code
encrypted (editing a channel with a blank code field keeps the current one: edit, save,
check again).

## Channel setup

Add a channel of type *Private server (purchase code)* with the server URL
`https://<host>/<scenario>` and a code from the table above. The scenarios are the same as
the public-access server; see the [launcher guide](../README.md#scenarios).

Extra checks specific to this server:

- Valid code + `core-update`: the check succeeds and the package downloads (the download
  is authenticated too).
- Wrong code: the check fails with a purchase-code message.
- `foreign-url`: the module must refuse the download, so the code is never sent to
  `evil.example.org` (verify in the log that no request reaches this server for that URL).
- `--require-site https://your-crm` with a different CRM URL: 403, proving `X-Site-Url`
  is sent.

## Log

Written to `server/purchase-code/server.log` (and stdout): every request with
`Authorization` (masked), `X-Site-Url` and `User-Agent`, plus `AUTH DENIED` lines with the
reason and every response status.

```bash
tail -f server/purchase-code/server.log
```

## Quick check without the module

```bash
curl -s -H "Authorization: Bearer TEST-VALID-CODE" http://localhost:8081/core-update/update-manifest.json
```
