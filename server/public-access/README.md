# Fake update server – Private server (public access)

Local test server for the `custom_update` channel type **Private server (public access)**.
No authentication. Pure Python 3.8+ standard library.

Launch modes (ngrok, external tunnel, local HTTPS), common options, HTTPS limits and the
full scenario table are described in the [launcher guide](../README.md).

## Run

From the repository root:

```bash
./server/public-access.sh
```

The default port is 8080. Open `http://localhost:8080/` (or `https://` when serving TLS
directly) to list the scenarios. This server has no options beyond the common ones.

## Channel setup

Add a channel of type *Private server (public access)* with the server URL
`https://<host>/<scenario>`, for example `https://<tunnel-host>/core-update`. No code or
credentials are needed.

## Log

Everything is written to `server/public-access/server.log` (and stdout): each request with
its relevant headers, and each response with status and size. Follow it live:

```bash
tail -f server/public-access/server.log
```

## Quick check without the module

```bash
curl -s http://localhost:8080/core-update/update-manifest.json
```
