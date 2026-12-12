# Fake update server – Private server (public access)

Local test server for the `custom_update` channel type **Private server (public access)**.
No authentication. Pure Python 3.8+ standard library.

Launch modes (ngrok, external tunnel, local HTTPS), common options, HTTPS limits and the
full scenario table are described in the [launcher guide](../README.md).

## Run

From the repository root:

```bash
./server/public-access.sh --artifacts-dir "$RUN_DIR/public-access"
```

The default port is 8080. Open `http://localhost:8080/` (or `https://` when serving TLS
directly) to list the scenarios. This server has no options beyond the common ones.
Create `RUN_DIR` as described in the [canonical guide](../README.md#start-a-server).
Generate any local TLS pair in that run directory and pass its paths; never put
test keys in this source folder.

## Channel setup

Add a channel of type *Private server (public access)* with the server URL
`https://<host>/<scenario>`, for example `https://<tunnel-host>/module-update`. No code or
credentials are needed.

## Log

In retained mode, requests with their relevant headers and responses with status
and size go to `$RUN_DIR/public-access/server.log` and stdout. Follow it live:

```bash
tail -f "$RUN_DIR/public-access/server.log"
```

`--log-file` can override the server log destination. See the
[canonical log and artifact rules](../README.md#logs-and-tests), including the
legacy default when `--artifacts-dir` is omitted.

## Quick check without the module

```bash
curl -s http://localhost:8080/module-update/update-manifest.json
```
