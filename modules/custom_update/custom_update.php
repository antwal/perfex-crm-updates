<?php

/*
 * Copyright 2026 Walter Antolini
 * SPDX-License-Identifier: Apache-2.0
 */

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Custom Update Channel
Description: Adds a custom update channel and ZIP upload to the core system update page.
Version: 0.8.8
Requires at least: 3.4.*
*/

define('CUSTOM_UPDATE_MODULE_NAME', 'custom_update');

hooks()->add_action('after_settings_group_view', 'custom_update_render_update_section');
hooks()->add_action('before_start_render_dashboard_content', 'custom_update_render_user_agent_warning');
hooks()->add_filter('module_custom_update_action_links', 'module_custom_update_action_links');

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
