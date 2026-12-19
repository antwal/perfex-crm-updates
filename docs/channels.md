# Update channels

A channel is configured in **Setup > Settings > Update > Update channels**. Three types are available.

| Type | Source | Authentication |
|------|--------|----------------|
| GitHub Releases | Releases of `owner/repository` through the GitHub API | none (public repositories) |
| Private server (public access) | `https://host/path/update-manifest.json` | none |
| Private server (purchase code) | same as above | purchase code sent as a Bearer token |

Every channel can additionally require a SHA-256 checksum and/or a signing public key, see
[integrity.md](integrity.md).

Since 1.0.0 another module can add a preconfigured channel of these types when it is activated; the channel
shows **Added by <module>** under its name and can be edited or deleted like any other. See
[integration.md](integration.md). The table holds at most 25 channels.

## GitHub Releases

Enter the owner and the repository name (for example `antwal` / `perfex-crm-updates`).

The module reads the **latest release** of the repository and looks for one of these assets, in this order:
`update-manifest.json`, `perfex-update-manifest.json`, `custom-update-manifest.json`, `manifest.json`.
The manifest format is described in [manifest.md](manifest.md). All packages referenced by `asset_name`
must be assets of the **same release** as the manifest.

Each GitHub channel has an **Additional package download hosts** field for
external package storage. `github.com`, `objects.githubusercontent.com`, and
`release-assets.githubusercontent.com` are always allowed. Add exact host names
(one per line or comma-separated); do not include a scheme or path, and use
`host:port` for an explicit port. Wildcards and credentials are rejected.
GitHub package URLs and every redirect must use HTTPS and match this list;
signed URL query strings are allowed. A matching release asset named by
`asset_name` takes precedence over a direct manifest URL.
Allowlisting a host does not verify package contents; prefer SHA-256 checksums
or signatures for packages served from external storage.

### Cloudflare R2 package storage

Large packages can be stored in a Cloudflare R2 bucket while the manifest stays
in the GitHub release. Expose the bucket through its public `r2.dev` host (for
example `pub-1a2b3c.r2.dev`) or a custom domain, add that exact host to
**Additional package download hosts**, and reference the package with `url`:

```json
{
  "module": "custom_update",
  "from_version": "0.8.8",
  "to_version": "0.8.9",
  "url": "https://pub-1a2b3c.r2.dev/custom_update/custom_update-0.8.9-update.zip",
  "sha256": "<64 hex characters>"
}
```

No GitHub or purchase-code credentials are sent to the storage host. A release
manifest is static, so avoid presigned URLs that expire before customers check
for updates. If the entry also has an `asset_name` that exists in the release,
the release asset is downloaded instead of the R2 file. R2 and other external hosts are
supported only on GitHub channels; HTTPS server channels accept package URLs on
their own host and port only.

The release workflow can upload the package to R2 and write this `url` for you:
see [publishing.md](publishing.md#cloudflare-r2-storage-optional).

Every release used by the updater must carry `update-manifest.json`: since 0.9.0 ZIP assets are no longer
matched by file name, and a latest release without a manifest puts the channel in error.

Publishing steps: see [publishing.md](publishing.md).

## Private server (public access)

Any HTTPS web server that can serve static files works. The channel URL is the base folder; the module requests:

```
GET https://updates.example.com/perfex/update-manifest.json
GET https://updates.example.com/perfex/<asset_name>       (for every package)
```

Rules enforced by the module:

- the URL must be `https://`, without credentials, query string or fragment (max 255 characters);
- `asset_name` may only contain letters, digits, `.`, `_` and `-` and is resolved as `<base URL>/<asset_name>`;
- an absolute `url` in a package entry is accepted only if it has the **same host and port** as the channel;
- redirects must remain on the configured host and port;
- the manifest must be a JSON object and at most 1 MiB; only its module entries are used
  (see [manifest.md](manifest.md)).

Example layout on the server:

```
/var/www/updates/perfex/
├── update-manifest.json
└── custom_update-0.9.0-update.zip
```

No server-side code is required.

## Private server (purchase code)

Same layout as the public server, but the server decides whether to serve the files. For every request
(manifest and packages) the module sends:

```
Authorization: Bearer <purchase code>
X-Site-Url: https://crm.customer.example
User-Agent: Custom-Update-Channel/0.8.8
```

The purchase code is stored encrypted in the database, is sent only to the channel host, and is never shown again
in the interface (leave the field empty when editing to keep the stored code). Allowed characters are letters,
digits, `.`, `_` and `-` (max 128).

Your server must answer `401` or `403` for a missing, wrong or revoked code. A minimal PHP example of a
gatekeeper placed in front of the files (every request is rewritten to this script):

```php
<?php
$header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$code   = preg_match('/^Bearer\s+(\S+)$/', $header, $m) ? $m[1] : '';

if ($code === '' || !is_valid_purchase_code($code, $_SERVER['HTTP_X_SITE_URL'] ?? '')) {
    http_response_code(403);
    exit;
}

$file = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));   // never trust the path
$path = __DIR__ . '/files/' . $file;

if (!is_file($path)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . (substr($file, -5) === '.json' ? 'application/json' : 'application/zip'));
header('Content-Length: ' . filesize($path));
readfile($path);
```

`is_valid_purchase_code()` is yours: check the code against your own sales records (or a marketplace API) and,
if you want, bind it to the `X-Site-Url` value. You can serve different manifests per code, for example to offer
a customer only the packages they paid for. Some web servers do not pass the `Authorization` header to PHP by
default; with Apache add `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1`.

## Request identity and compatibility

Starting with module 0.8.8, checks and package downloads for all three channel types
use `User-Agent: Custom-Update-Channel/<module-version>`. The version is read
dynamically from Perfex module metadata, then from `custom_update.php` if the
metadata is missing or not in `X.Y.Z` form. It identifies the requesting module,
not the package being downloaded. No core version or CRM URL is included.

If neither source provides a valid version, requests continue with the bare
`Custom-Update-Channel` name and a localized, non-blocking warning. Check/apply
JSON responses include the optional `user_agent_warning` text separately from
their normal outcome; it is calculated for the current request, not cached.
The page preserves it alongside errors, successes and the multi-channel summary.
After a successful update with an automatic redirect, the dashboard displays a
separate one-time warning about that completed operation. If the dashboard is not
reached, it remains pending in the same session until displayed.
Continuing the request does not guarantee that a compatible package can be resolved.

Servers that interpreted `Perfex-Custom-Update/<core-version> (<site-url>)` must
adapt to the new format, including the versionless fallback. An existing 0.8.7
client still uses its legacy header while downloading 0.8.8; allow for both
formats during the transition. `X-Site-Url` remains a separate header sent only
by purchase-code channels, so the CRM URL is still transmitted in that flow.

## Priority and automatic selection

Channels are ordered with the arrows in the table; the number in the **#** column is the priority (1 = highest).
After **Check all channels**, for each module the offer of the highest-priority channel is selected;
blocked offers are never selected. Disabled channels are skipped.

The download icon in a channel row selects that channel's offers if they are already
shown on the page; otherwise it performs a non-forced check, which may reuse the cache. **Select** on a module row of a result card selects that update without installing.
Use **Download and Install** separately to apply the selected update.
