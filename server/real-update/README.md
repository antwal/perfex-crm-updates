# Real package update server

This server emulates GitHub Releases while serving **real release packages** from
the repository's `dist/` directory. It is for backed-up test installations only:
applying a package modifies the CRM, including the module version and migrations.
It does not publish anything to GitHub or modify `dist`.

## Launch and test

From the repository root:

```bash
./server/real-update.sh --github-release --artifacts-dir "$RUN_DIR/real-update"
```

The default port is 8083. The existing launcher options for ngrok, an external
tunnel, local TLS, bind address and port apply; see [the launcher guide](../README.md).
Create `RUN_DIR` as described there. Keep logs and any generated TLS pair in its
phase subdirectory; see the [canonical retention rules](../README.md#logs-and-tests).
The automatic server tests use only synthetic fixtures for this server, not the
real launch commands below; the browser skill still excludes real-update.
For local endpoint inspection with `curl` (not for module package checks):

```bash
./server/real-update.sh --github-release --no-ngrok --host 127.0.0.1 \
  --artifacts-dir "$RUN_DIR/real-update"
```

1. Add `CUSTOM_UPDATE_GITHUB_API_BASE` in the test CRM's `application/config/app-config.php`,
   using the public base URL printed by the launcher:

   ```php
   define('CUSTOM_UPDATE_GITHUB_API_BASE', 'https://your-tunnel.example');
   ```

2. Add a GitHub Releases channel with owner `fake`, repository `real-update`.
   Add the exact package-asset hostname from the tunnel URL to **Additional
   package download hosts** (no scheme or path; include an explicit port if it
   appears in the asset URL). The release assets use the tunnel host, which is not
   in the module's default GitHub-host allowlist.
3. With custom_update 0.7.9 installed and the 0.8.0 manifest built, force a check
   with the channel's refresh button, then download and install the update.
   Verify the module version is 0.8.0 and the button uses the channel name.
4. Remove the API override after testing and stop the server/tunnel.

The API override affects all GitHub channels in the installation; only this
repository is served, so other scenario repositories return 404. The local
`--no-ngrok` HTTP mode is only for `curl` inspection: package URLs require HTTPS
and will be rejected during module resolution.

## Local HTTPS with a Debian-based Docker container

Use this setup for a backed-up test CRM when the package should stay on a
private network. Choose a host IP reachable from the PHP container and a free
port. `127.0.0.1` inside the container points to the container, not the host.
The example assumes the host can bind to `192.168.1.10` and the container
reaches it at that address; replace the IP and port for your environment.

On the host, from the repository root, create a temporary CA (`ca.pem`) and a
server certificate with the reachable IP in its subject alternative name:

```bash
HOST_IP=192.168.1.10
PORT=18443
umask 077
mkdir -p tests-server
RUN_DIR="$(mktemp -d "$PWD/tests-server/manual-$(date +%Y%m%d-%H%M%S)-XXXXXX")"
mkdir "$RUN_DIR/tls"
TLS_DIR="$RUN_DIR/tls"

openssl req -x509 -newkey rsa:3072 -nodes -days 3 -sha256 \
  -subj '/CN=Temporary Perfex update test CA' \
  -addext 'basicConstraints=critical,CA:TRUE,pathlen:0' \
  -addext 'keyUsage=critical,keyCertSign,cRLSign' \
  -keyout "$TLS_DIR/ca.key" -out "$TLS_DIR/ca.pem"

openssl req -new -newkey rsa:2048 -nodes -sha256 \
  -subj "/CN=$HOST_IP" \
  -keyout "$TLS_DIR/key.pem" -out "$TLS_DIR/server.csr"

cat > "$TLS_DIR/server.ext" <<EOF
subjectAltName=IP:$HOST_IP
basicConstraints=critical,CA:FALSE
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
EOF

openssl x509 -req -in "$TLS_DIR/server.csr" \
  -CA "$TLS_DIR/ca.pem" -CAkey "$TLS_DIR/ca.key" -CAcreateserial \
  -days 2 -sha256 -extfile "$TLS_DIR/server.ext" -out "$TLS_DIR/cert.pem"
openssl verify -purpose sslserver -verify_ip "$HOST_IP" \
  -CAfile "$TLS_DIR/ca.pem" "$TLS_DIR/cert.pem"
```

Copy **only** `ca.pem` into the Debian container that runs PHP, not the
reverse-proxy container. Debian automatically includes local `.crt` files from
`/usr/local/share/ca-certificates/`. Copying a file to
`/usr/share/ca-certificates/` alone does not install it.

```bash
PHP_CONTAINER=your-php-fpm-container
docker cp "$TLS_DIR/ca.pem" "$PHP_CONTAINER:/tmp/patch1-update-test.crt"
docker exec -u 0 "$PHP_CONTAINER" install -D -m 0644 \
  /tmp/patch1-update-test.crt /usr/local/share/ca-certificates/patch1-update-test.crt
docker exec -u 0 "$PHP_CONTAINER" update-ca-certificates
docker exec -u 0 "$PHP_CONTAINER" openssl verify \
  -CAfile /etc/ssl/certs/ca-certificates.crt \
  /usr/local/share/ca-certificates/patch1-update-test.crt
docker restart "$PHP_CONTAINER"
```

Check `curl.cainfo` and `openssl.cafile` in the PHP configuration used by the
web request, not just PHP CLI. If both are unset, test with the default trust
store. If either names a custom bundle, ensure the effective bundle includes
the test CA as well as the existing roots. Do not disable TLS verification or
replace a CA bundle with the test certificate.

Start the server without a tunnel:

```bash
BASE_URL="https://$HOST_IP:$PORT"
./server/real-update.sh --github-release --no-ngrok --host "$HOST_IP" \
  --port "$PORT" --tls-cert "$TLS_DIR/cert.pem" --tls-key "$TLS_DIR/key.pem" \
  --artifacts-dir "$RUN_DIR/real-update"
```

From another terminal, with the same `PHP_CONTAINER` and `BASE_URL`, verify
connectivity from the PHP container without overriding TLS verification:

```bash
docker exec "$PHP_CONTAINER" curl --fail --silent --show-error \
  "$BASE_URL/repos/fake/real-update/releases/latest"
```

Use `BASE_URL` as the API override in the GitHub Releases setup above and add
the exact `HOST_IP:PORT` as an additional package download host. Configure the
channel with the signing public key if the package is signed. Keep the CA and
server private keys out of the container and the repository.

### Cleanup after testing

Remove the test channel, the API override and the extra download host from the
CRM, then stop the server. Remove the temporary CA from the PHP container,
including any copy placed in `/usr/share/ca-certificates/`, rebuild the bundle
and restart PHP:

```bash
docker exec -u 0 "$PHP_CONTAINER" rm -f \
  /usr/local/share/ca-certificates/patch1-update-test.crt \
  /usr/share/ca-certificates/patch1-update-test.crt
docker exec -u 0 "$PHP_CONTAINER" update-ca-certificates --fresh
docker exec "$PHP_CONTAINER" openssl verify \
  -CAfile /etc/ssl/certs/ca-certificates.crt /tmp/patch1-update-test.crt
docker exec -u 0 "$PHP_CONTAINER" rm -f /tmp/patch1-update-test.crt
docker restart "$PHP_CONTAINER"
```

`update-ca-certificates --fresh` rebuilds every link, so it reports all
system certificates as added and `0 removed`; this is expected. The
`openssl verify` step must now fail with `self-signed certificate`; `OK` means
the CA is still trusted. If `/tmp/patch1-update-test.crt` is no longer in the
container, copy `$TLS_DIR/ca.pem` there again first, as in the install step.
If `/usr/share/ca-certificates/` contained a copy, also remove its line from
`/etc/ca-certificates.conf` if present.

To confirm with the CRM, start the server again and check a temporary
**Private server (public access)** channel pointing to `BASE_URL`: the check
must fail with `SSL certificate problem: unable to get local issuer
certificate (code 60)`. Then delete the channel and stop the server.
Finally, delete the run directory under `tests-server/` with its private keys.

## Source and validation

At startup the server reads `dist/update-manifest.json` without rewriting it,
including release notes, source versions, checksums and signatures.
The manifest must contain only `module_latest_version` (`X.Y.Z`) and a
non-empty `module_packages` list. Each entry must name its `module` and a
`<module>-*.zip` `asset_name` under `dist/modules/` with a matching SHA-256
checksum. Missing assets, symbolic links and explicit package download URLs
stop startup.
Only the manifest and its referenced ZIPs are exposed, not the whole directory.

The data is held in memory for the lifetime of the server. Restart after a new
build; `--module-current` does not alter real package versions. This server
offers a single release, not an emulation of release history.

The tag uses `module_latest_version`. The endpoints are:

- `/repos/fake/real-update/releases/latest`
- `/repos/fake/real-update/releases?per_page=4&page=1`
- `/repos/fake/real-update/releases/tags/v0.8.0` (tag depends on the manifest)
- `/download/real-update/<tag>/<asset>`

As in the fake GitHub server, the owner is ignored; `fake` is the recommended
test owner. No authentication is required, so a public tunnel exposes the
allowlisted release assets. Stop it when finished.
