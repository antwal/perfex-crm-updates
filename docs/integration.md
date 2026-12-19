# Adding update channels from other modules

Since 1.0.0 `custom_update` provides a small PHP API that lets another Perfex module add its own update
channel when it is activated. The channel is a normal channel of one of the built-in types (GitHub Releases,
private server with public access, private server with a purchase code, see [channels.md](channels.md)):
the other module only provides its settings. Checks, downloads, integrity checks and the installation always
stay in `custom_update`; no code of the other module runs during an update.

The example module [`modules/install_example`](../modules/install_example) is a complete template.

## Requirements

- `custom_update` 1.0.0 or later, installed and active. Without it the other module keeps working and shows a
  warning; it can retry later (see [Activation order](#activation-order)).
- The module adding the channel must be installed: Perfex inserts its row in the modules table before running
  its activation hook, so calling the API from the activation hook works.

## API

All functions are global functions defined by `custom_update.php`. The channel mutation functions never throw:
they return `['success' => false, 'error' => '<English message>']` on failure, which the caller may log or show.

| Function | Result |
|----------|--------|
| `custom_update_api_version()` | `int` API version, currently `1`. Check `function_exists()` first. |
| `custom_update_register_channel($module, $key, $definition)` | Adds the channel of `$module` identified by `$key` only if it does not exist. Returns `['success' => true, 'id' => <int>, 'created' => true\|false]` or the standard error result. |
| `custom_update_update_channel($module, $key, $definition)` | Changes the type and settings of an existing channel. Keeps its name, enabled state and priority and clears its cached check. Returns `['success' => true, 'id' => <int>, 'created' => false]` on success or the standard error result, including `['success' => false, 'error' => 'Channel not found.']` if the administrator deleted it; it is not recreated. |
| `custom_update_unregister_channels($module)` | Deletes every channel of `$module`, also after the module has been removed. Returns `['success' => true, 'deleted' => <int>]` or the standard error result. |

- `$module`: the module system name (its folder name), 1–100 characters `A-Z a-z 0-9 _ -`. `custom_update`
  cannot own channels.
- `$key`: identifies a channel of the module, 1–100 characters `a-z 0-9 _ -`. Use one key per channel,
  for example `github` or `licensed`.
- `$definition`: the same fields as the channel form.

| Field | Types | Notes |
|-------|-------|-------|
| `name` | all | Required. Shown in the channel table. |
| `type` | all | `github`, `http` or `license`. |
| `enabled` | all | `1` (default) or `0`. |
| `owner`, `repo` | `github` | Public repository `owner/repo`. |
| `allowed_download_hosts` | `github` | Optional exact extra package hosts, comma-separated (for example a Cloudflare R2 bucket). |
| `url` | `http`, `license` | HTTPS base URL; the server exposes `<url>/update-manifest.json`. |
| `purchase_code` | `license` | Stored encrypted by `custom_update`. |
| `require_checksum` | all | `1` to require a SHA-256 checksum in the manifest. |
| `public_key` | all | Ed25519 public key (base64) to require signed packages, see [integrity.md](integrity.md). |

The definition is validated exactly like the settings form; an invalid value returns an error and nothing is
saved. At most 25 channels exist in total: when the limit is reached, `register` returns
`Maximum number of update channels reached (25).`

## Channel lifecycle

| Event | Effect |
|-------|--------|
| `register` on a new key | The channel is added at the end of the list (lowest priority), with **Added by `<module>`** under its name. |
| `register` on an existing key | Nothing changes: the administrator's edits are kept. |
| Administrator edits the channel | Allowed like any other channel (name, settings, order, enable/disable). |
| Administrator deletes the channel | It stays deleted until the module calls `register` again (the example module does so only when it is activated again). |
| Module deactivated | The channel stays. |
| Module uninstalled | `custom_update` deletes its channels on `module_uninstalled`; the module should also call `custom_update_unregister_channels()` from its `uninstall.php`. |
| Module files removed without uninstalling | The channel stays and shows **(module not installed)**; the administrator can delete it. |

## Activation order

```php
function mymodule_custom_update_ready($checkActive = true)
{
    return function_exists('custom_update_api_version')
        && (!$checkActive || get_instance()->app_modules->is_active('custom_update'))
        && custom_update_api_version() >= 1;
}
```

Three cases must be handled; `install_example.php` implements all of them:

1. **`custom_update` active first.** Call `custom_update_register_channel()` from the activation hook
   (`install.php`). Store an option such as `mymodule_channel_registered` after success.
2. **`custom_update` activated later.** Listen to `module_activated` and react when
   `$module['system_name'] === 'custom_update'` and the option is not set. During that request Perfex has
   already loaded `custom_update.php` but `is_active('custom_update')` is still false, so check only
   `function_exists()` and the API version (`$checkActive = false`).
3. **`custom_update` upgraded from 0.9.0 to 1.0.0** without being activated again. No hook fires; retry on
   `admin_init` only on **Setup > Settings > Update** (`settings`, `group=update`), only for administrators
   and only while the option is not set.

After the first success the option stops the automatic retries, so a channel deleted by the administrator is
not recreated by later page visits or by activating `custom_update` again.

`uninstall.php` runs while the module is deactivated, so the main module file is not loaded and
`register_uninstall_hook()` callbacks never run: put the cleanup directly in `uninstall.php`.

```php
if (function_exists('custom_update_unregister_channels')) {
    $result = custom_update_unregister_channels('mymodule');
    if (empty($result['success'])) {
        log_message('error', 'mymodule: failed to remove update channels: ' . $result['error']);
    }
}
delete_option('mymodule_channel_registered');
```

## Example

```php
$result = custom_update_register_channel('mymodule', 'github', [
    'name'    => 'My Module updates',
    'type'    => 'github',
    'owner'   => 'example',
    'repo'    => 'mymodule',
    'enabled' => 1,
]);

if (empty($result['success'])) {
    log_message('error', 'mymodule: update channel not added: ' . $result['error']);
}
```

Private server, public access:

```php
custom_update_register_channel('mymodule', 'http', [
    'name' => 'My Module updates (HTTPS)',
    'type' => 'http',
    'url'  => 'https://updates.example.com/mymodule',
]);
```

Private server with a purchase code:

```php
custom_update_register_channel('mymodule', 'license', [
    'name'          => 'My Module updates (licensed)',
    'type'          => 'license',
    'url'           => 'https://updates.example.com/mymodule',
    'purchase_code' => $purchaseCode,
]);
```

Moving an existing channel to a new server:

```php
custom_update_update_channel('mymodule', 'http', [
    'type' => 'http',
    'url'  => 'https://new-updates.example.com/mymodule',
]);
```

For `license`, an empty `purchase_code` keeps the stored one only when the type does not change.

## Trust

Perfex modules run with the same privileges: any installed module can already change the database and the
files. The API does not add a permission check between modules; it only limits what a well-behaved module
needs to do. A channel decides which packages are offered, so add channels only from modules you trust, and
prefer `public_key` so that packages must be signed by the module author. The administrator always sees the
owner under the channel name and confirms every installation.

## Compatibility

`custom_update_api_version()` increases only when the API changes incompatibly. Compatible additions do not
change the version. Version `1` functions and fields remain available in later 1.x releases. Check the version
before calling the API and treat a missing function as "custom_update not available".

## Publishing updates for your module

The channel serves `update-manifest.json` with entries for your module, see [manifest.md](manifest.md) and
[publishing.md](publishing.md). The package may write only inside `modules/<your-module>/`.
