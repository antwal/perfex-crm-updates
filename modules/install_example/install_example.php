<?php

/*
 * Copyright 2026 Walter Antolini
 * SPDX-License-Identifier: Apache-2.0
 */

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Install Example
Module URI: https://github.com/antwal/perfex-crm-updates
Author: Walter Antolini
Author URI: https://github.com/antwal
Description: Example module that adds its update channel to Custom Update Channel 1.0.0 or later.
Version: 0.1.1
Requires at least: 3.4.*
*/

/*
 * This module is a template for third-party modules: it only adds a preconfigured update channel
 * through the custom_update API. Checks, downloads, integrity checks and installation are always
 * performed by custom_update. Replace "install_example" with your module name everywhere.
 *
 * Guide: docs/integration.md in the custom_update repository.
 */

define('INSTALL_EXAMPLE_MODULE_NAME', 'install_example');
// Lowest custom_update API version this module needs (custom_update_api_version()).
define('INSTALL_EXAMPLE_REQUIRED_API', 1);

register_activation_hook(INSTALL_EXAMPLE_MODULE_NAME, 'install_example_activation_hook');
register_language_files(INSTALL_EXAMPLE_MODULE_NAME, [INSTALL_EXAMPLE_MODULE_NAME]);

hooks()->add_action('module_activated', 'install_example_on_module_activated');
hooks()->add_action('admin_init', 'install_example_retry_on_update_settings');

function install_example_activation_hook()
{
    install_example_load_activation_language();

    // Not require_once: install.php must run at every activation (see install.php).
    require __DIR__ . '/install.php';
}

function install_example_load_activation_language()
{
    $language = $GLOBALS['language'] ?? 'english';
    if (!is_string($language)
        || !preg_match('/^[a-zA-Z0-9_-]+$/D', $language)
        || !is_file(__DIR__ . '/language/' . $language . '/install_example_lang.php')) {
        $language = 'english';
    }

    get_instance()->lang->load('install_example/install_example', $language);
}

/**
 * Whether the custom_update API can be used.
 *
 * @param bool $checkActive false only while Perfex activates custom_update: its active-module list is
 *                          refreshed on the next request, so is_active('custom_update') is still false.
 */
function install_example_custom_update_ready($checkActive = true)
{
    return function_exists('custom_update_api_version')
        && (!$checkActive || get_instance()->app_modules->is_active('custom_update'))
        && custom_update_api_version() >= INSTALL_EXAMPLE_REQUIRED_API;
}

/**
 * Add the update channel of this module. An existing channel is left as the administrator set it.
 *
 * @param bool $checkActive   see install_example_custom_update_ready()
 * @param bool $warnIfMissing show a warning when custom_update cannot be used
 *
 * @return bool true when the channel exists after the call
 */
function install_example_register_channel($checkActive = true, $warnIfMissing = true)
{
    if (!install_example_custom_update_ready($checkActive)) {
        if ($warnIfMissing) {
            set_alert('warning', _l('install_example_custom_update_missing'));
        }

        return false;
    }

    // Default: a GitHub Releases channel. "example/mymodule" is a placeholder repository.
    $result = custom_update_register_channel(INSTALL_EXAMPLE_MODULE_NAME, 'github', [
        'name'    => 'My Module updates',
        'type'    => 'github',
        'owner'   => 'example',
        'repo'    => 'mymodule',
        // Optional: exact extra package hosts, e.g. a Cloudflare R2 bucket.
        // 'allowed_download_hosts' => 'pub-1a2b3c.r2.dev',
        'enabled' => 1,
    ]);

    // Other channel types. Use one of these instead of, or in addition to, the GitHub channel;
    // give every channel of the module its own key (second argument).
    //
    // Private HTTPS server (public access): the server exposes <url>/update-manifest.json.
    // $result = custom_update_register_channel(INSTALL_EXAMPLE_MODULE_NAME, 'http', [
    //     'name'    => 'My Module updates (HTTPS)',
    //     'type'    => 'http',
    //     'url'     => 'https://updates.example.com/mymodule',
    //     'enabled' => 1,
    // ]);
    //
    // Private HTTPS server with a purchase code: the code is stored encrypted by custom_update.
    // $result = custom_update_register_channel(INSTALL_EXAMPLE_MODULE_NAME, 'license', [
    //     'name'          => 'My Module updates (licensed)',
    //     'type'          => 'license',
    //     'url'           => 'https://updates.example.com/mymodule',
    //     'purchase_code' => 'XXXX-XXXX-XXXX-XXXX',
    //     'enabled'       => 1,
    // ]);
    //
    // Every type also accepts 'require_checksum' => 1 and 'public_key' => '<Ed25519 public key, base64>'.

    if (!empty($result['success'])) {
        // Automatic retries stop here; only a new activation of this module restores a deleted channel.
        update_option('install_example_channel_registered', 1);

        return true;
    }

    $error = (string) ($result['error'] ?? 'unknown error');
    log_message('error', 'install_example: update channel not added: ' . $error);
    set_alert('warning', _l('install_example_channel_failed', $error));

    return false;
}

/**
 * Add the channel when custom_update is activated after this module.
 */
function install_example_on_module_activated($module)
{
    if (($module['system_name'] ?? '') !== 'custom_update' || get_option('install_example_channel_registered')) {
        return;
    }

    install_example_register_channel(false);
}

/**
 * Add the channel when custom_update was upgraded to 1.0.0 without being activated again.
 * Runs only on Setup > Settings > Update until the channel has been added once.
 */
function install_example_retry_on_update_settings()
{
    if (get_option('install_example_channel_registered') || !is_admin()) {
        return;
    }

    $CI = &get_instance();
    if ($CI->router->fetch_class() !== 'settings' || $CI->input->get('group') !== 'update') {
        return;
    }

    install_example_register_channel(true, false);
}
