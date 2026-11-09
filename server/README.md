# Fake update servers

These local servers simulate update channels for testing the `custom_update` module.
They generate test manifests and ZIPs; the ZIPs contain marker files rather than real
updates and do not change the installed version. Do not use them in production.

## Requirements

- Python 3.8 or later; the servers use only the standard library. The launchers
  verify the active virtualenv, `server/venv/bin/python`, and then `python3`
  interpreters on `PATH`. An unusable local virtualenv produces a warning.
- [ngrok](https://ngrok.com/) installed in `PATH` and configured with an account and
  auth token for the default tunnel.

The module requires HTTPS with a trusted certificate. ngrok provides a public HTTPS
tunnel for these local servers and is required for the recommended setup below. Plain
HTTP is useful for local inspection but cannot be used as a channel URL. Other trusted
HTTPS configurations are possible; see the individual server guides.

## Start a server

Run these commands from the repository root. Keep the chosen process running while
testing; press `Ctrl+C` to stop the server and its tunnel.

```bash
# Private server (public access), default port 8080
./server/public-access.sh

# Private server (purchase code), default port 8081
./server/purchase-code.sh --codes TEST-VALID-CODE
```

Set `--core-current` and `--module-current` to the versions installed in the CRM.
Use `--port N` to change the local port. Additional options are passed to `app.py`:

```bash
./server/public-access.sh --help
./server/purchase-code.sh --help
```

By default the launcher starts ngrok with a random URL and passes the resulting
address to the server as `--public-url`. To request a domain available to your
ngrok account, pass it explicitly:

```bash
./server/public-access.sh --ngrok-domain my-domain.ngrok-free.dev
./server/purchase-code.sh --ngrok-domain my-domain.ngrok-free.dev
```

For an existing external tunnel, pass `--public-url https://your-tunnel.example`;
the launcher will start only the server. Use `--no-ngrok` for local HTTP or a
separately configured TLS server. `--ngrok` remains available explicitly but
cannot be combined with `--public-url` or `--no-ngrok`.

If ngrok reports `ERR_NGROK_334`, the requested domain is already online.
Stop the existing tunnel, including one running on another machine, or choose
another domain. Check active endpoints in the ngrok dashboard or the local
inspector at `http://127.0.0.1:4040`. Do not enable endpoint pooling unless
load balancing between servers is intentional.

The launcher prints the tunnel URL. In the module, create a channel with the
corresponding server type and use `https://<tunnel-host>/<scenario>` as its URL,
for example `https://<tunnel-host>/core-update`. For the purchase-code channel,
enter a code accepted by the server, such as `TEST-VALID-CODE` with the defaults.
If the tunnel URL changes, update the channel URL.

The public tunnel exposes a test server to the internet. Use test codes only, and
stop it when finished. Do not expose production credentials or data.

## Scenarios and logs

The server root lists the available scenarios. See the detailed guides for expected
behavior and authentication tests:

- [Public-access server](public-access/README.md)
- [Purchase-code server](purchase-code/README.md)

Requests and responses are printed to the terminal and written to
`server/public-access/server.log` or `server/purchase-code/server.log`. Tunnel output
is written to the corresponding `ngrok.log`.

Server source and documentation are tracked. Logs, virtual environments, caches,
and locally generated TLS certificates and keys are ignored by Git.

Run launcher regression checks with `python3 -m unittest discover -s server/tests`.
