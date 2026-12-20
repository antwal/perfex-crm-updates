# Package integrity

Two optional protections are verified right after the download and **before** anything is extracted. If a check
fails the downloaded file is deleted and nothing is installed. They apply to every
remote module update.

## SHA-256 checksum

Add `sha256` to the package entry:

```bash
shasum -a 256 custom_update-0.9.0-update.zip
```

Enable **Require SHA-256 checksum** on a channel to refuse packages that have no `sha256`.
A checksum detects corrupted or swapped files but does not prove who published them: whoever can replace the ZIP
can usually replace the manifest too.

## Ed25519 signature

For authenticity, sign the package and give the channel the public key. The module then requires **both**
`sha256` and a valid `signature`.

1. Generate a key pair (once). The command prints the public key and writes the secret key to the file:

   ```bash
   php scripts/custom-update-sign.php keygen ~/.custom-update-signing.key
   ```

   Keep the secret key private and out of the repository.

2. Sign a package (prints the base64 signature):

   ```bash
   php scripts/custom-update-sign.php sign ~/.custom-update-signing.key package.zip
   ```

   The signature covers the lowercase hex SHA-256 string of the ZIP.

3. Put it in the manifest entry:

   ```json
   {
     "to_version": "0.6.2",
     "asset_name": "custom_update-0.6.2-update.zip",
     "sha256": "<hex sha256>",
     "signature": "<base64 signature>"
   }
   ```

4. In the channel, paste the **public key** into *Signing public key* (base64, 32 bytes). This also enables
   *Require SHA-256 checksum*.

The `custom_update` releases published by this project are signed with the public key
`whVlHcaFFjXDoXsP74HTaqc3Gn1wTVz3zXjbVtiZ3+Q=`.

The module build script signs automatically when `CUSTOM_UPDATE_SIGNING_KEY_FILE` points to the secret key:

```bash
CUSTOM_UPDATE_SIGNING_KEY_FILE=~/.custom-update-signing.key \
  ./scripts/build-custom-update-module-package.sh --from-version 0.6.1 --to-version 0.6.2
```

The PHP `sodium` extension is required on the Perfex server for channels that have a public key.

## Local signing regression test

Run the signing integration test without contacting a CRM or modifying the release manifest:

```bash
./scripts/test-custom-update-signing.sh --signs-dir ./dist/signs
```

The test builds the current module package in a temporary workspace with
`CUSTOM_UPDATE_SIGNING_KEY_FILE` set, then verifies the generated package using
`modules/custom_update/tests/integrity_test.php`. It stores a reusable test key pair,
the signed update ZIP, and a test manifest in `dist/signs/`; existing matching keys
are reused, and an incomplete key pair is never overwritten. The repository's
`.gitignore` excludes all of `dist/`.

## Recommendations

- Public GitHub repository: a checksum is enough in most cases; use a signature if several people can publish releases.
- Private or purchase-code servers: use a signature, so a compromised download host cannot push code to customers.
