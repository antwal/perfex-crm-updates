<?php

/*
 * Copyright 2026 Walter Antolini
 * SPDX-License-Identifier: Apache-2.0
 */

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Custom Update Channel
Module URI: https://github.com/antwal/perfex-crm-updates
Author: Walter Antolini
Author URI: https://github.com/antwal
Description: Adds update channels for module updates to the system update page.
Version: 1.0.1
Requires at least: 3.4.*
*/

define('CUSTOM_UPDATE_MODULE_NAME', 'custom_update');
// Public API version for other modules: raised only for incompatible changes (see docs/integration.md).
define('CUSTOM_UPDATE_API_VERSION', 1);

hooks()->add_action('after_settings_group_view', 'custom_update_render_update_section');
hooks()->add_action('before_start_render_dashboard_content', 'custom_update_render_user_agent_warning');
hooks()->add_filter('module_custom_update_action_links', 'module_custom_update_action_links');
hooks()->add_action('module_uninstalled', 'custom_update_remove_uninstalled_module_channels');

register_activation_hook(CUSTOM_UPDATE_MODULE_NAME, 'custom_update_activation_hook');
register_language_files(CUSTOM_UPDATE_MODULE_NAME, [CUSTOM_UPDATE_MODULE_NAME]);

function module_custom_update_action_links($actions)
{
    if (get_instance()->app_modules->is_active(CUSTOM_UPDATE_MODULE_NAME)) {
        $actions[] = '<a href="' . admin_url('settings?group=update') . '">' . _l('settings_update') . '</a>';
    }

    return $actions;
}

function custom_update_activation_hook()
{
    require_once(__DIR__ . '/install.php');
}

/**
 * Fill missing language keys with the English strings so locales without a translation never show raw keys.
 */
function custom_update_load_language_fallbacks()
{
    static $loaded = false;

    if ($loaded) {
        return;
    }

    $loaded = true;

    $lang = [];
    include __DIR__ . '/language/english/custom_update_lang.php';

    $CI = &get_instance();

    foreach ($lang as $key => $value) {
        if (!isset($CI->lang->language[$key])) {
            $CI->lang->language[$key] = $value;
        }
    }
}

function custom_update_render_update_section($group)
{
    if (!isset($group['id']) || $group['id'] !== 'update' || !is_admin()) {
        return;
    }

    $CI = &get_instance();
    $CI->load->model('custom_update/custom_update_channels_model');
    custom_update_load_language_fallbacks();

    $CI->load->view('custom_update/settings_update', [
        'custom_update_channels' => $CI->custom_update_channels_model->get_all(),
    ]);
}

function custom_update_render_user_agent_warning()
{
    if (!is_admin()) {
        return;
    }

    $CI = &get_instance();
    if (!$CI->session->userdata('custom_update_user_agent_warning')) {
        return;
    }

    custom_update_load_language_fallbacks();
    $CI->load->view('custom_update/user_agent_warning');
    $CI->session->unset_userdata('custom_update_user_agent_warning');
}

/*
 * Public API for other modules. These functions exist only while custom_update is active;
 * check function_exists('custom_update_api_version') before calling them.
 */

function custom_update_api_version()
{
    return CUSTOM_UPDATE_API_VERSION;
}

/**
 * Add a preconfigured channel of a built-in type (github, http, license) unless the channel
 * of $module identified by $key already exists.
 *
 * @return array{success:bool,id?:int,created?:bool,error?:string}
 */
function custom_update_register_channel($module, $key, $definition)
{
    $api = custom_update_channel_api();

    return $api ? $api->register($module, $key, $definition) : ['success' => false, 'error' => 'custom_update is not available.'];
}

/**
 * Change the type and settings of an existing channel of $module, keeping its name, state and priority.
 *
 * @return array{success:bool,id?:int,created?:bool,error?:string}
 */
function custom_update_update_channel($module, $key, $definition)
{
    $api = custom_update_channel_api();

    return $api ? $api->update($module, $key, $definition) : ['success' => false, 'error' => 'custom_update is not available.'];
}

/**
 * Delete every channel of $module, also after the module has been removed.
 *
 * @return array{success:bool,deleted?:int,error?:string}
 */
function custom_update_unregister_channels($module)
{
    $api = custom_update_channel_api();

    return $api ? $api->unregister($module) : ['success' => false, 'error' => 'custom_update is not available.'];
}

/**
 * @return Custom_update_channel_api|null
 */
function custom_update_channel_api()
{
    try {
        $CI = &get_instance();
        $CI->load->model('custom_update/custom_update_channels_model');

        return new Custom_update_channel_api($CI->custom_update_channels_model, 'custom_update_module_is_installed');
    } catch (Throwable $e) {
        log_message('error', 'custom_update API unavailable: ' . $e->getMessage());

        return null;
    }
}

/**
 * Read the modules table directly: Perfex caches the installed state at the start of the request,
 * so a module being activated for the first time would not be seen yet.
 */
function custom_update_module_is_installed($module)
{
    return get_instance()->db
        ->where('module_name', (string) $module)
        ->count_all_results(db_prefix() . 'modules') > 0;
}

/**
 * Perfex removes a module's row and files before firing module_uninstalled with the module array.
 */
function custom_update_remove_uninstalled_module_channels($module)
{
    $name = is_array($module) ? (string) ($module['system_name'] ?? '') : '';

    if ($name !== '' && $name !== CUSTOM_UPDATE_MODULE_NAME) {
        $result = custom_update_unregister_channels($name);
        if (!is_array($result) || empty($result['success'])) {
            $error = is_array($result) && isset($result['error']) ? $result['error'] : 'Unknown error.';
            log_message('error', 'custom_update: failed to remove update channels for ' . $name . ': ' . $error);
        }
    }
}
