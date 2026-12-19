# Install Example

Example Perfex CRM module that adds its own update channel to **Custom Update Channel** (`custom_update`)
1.0.0 or later. It is a template for module authors: it is not released and is not meant to be installed on
production sites.

When activated, it adds the channel **My Module updates** (GitHub Releases of the placeholder repository
`example/mymodule`), shown with **Added by install_example** in **Setup > Settings > Update**. The
administrator can edit or delete it like any other channel. The commented code in `install_example.php`
shows the private server channel types (`http` and `license`).

| File | Purpose |
|------|---------|
| `install_example.php` | Module header, readiness check and channel registration, `module_activated` and `admin_init` retries. |
| `install.php` | Runs at every activation and adds the channel if it is missing. |
| `uninstall.php` | Deletes the module's channels, logs a failed API cleanup, and deletes its option. |
| `migrations/010_version_010.php` | Migration matching version 0.1.0 (no database changes). |
| `migrations/011_version_011.php` | Migration matching version 0.1.1 (no database changes). |
| `language/` | English and Italian messages. |
| `tests/install_example_test.php` | Standalone test with a simulated `custom_update` API: `php tests/install_example_test.php`. |

Behavior:

- `custom_update` missing, inactive or older than 1.0.0: a warning is shown and nothing else changes.
- `custom_update` activated later: the channel is added once.
- `custom_update` upgraded to 1.0.0 without reactivation: the channel is added when an administrator opens
  **Setup > Settings > Update**.
- A channel deleted by the administrator is restored only by activating this module again.
- Deactivating keeps the channel; uninstalling removes it.

To build your own module, copy this folder, replace `install_example` with your module name everywhere and set
the channel definition. The full API reference is in [`docs/integration.md`](../../docs/integration.md).
