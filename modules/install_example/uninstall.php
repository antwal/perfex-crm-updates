<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
 * Perfex uninstalls only deactivated modules, so install_example.php is not loaded here and
 * register_uninstall_hook() would never run: cleanup belongs in this file.
 * custom_update also removes these channels on module_uninstalled; a second call deletes nothing.
 */
if (function_exists('custom_update_unregister_channels')) {
    $result = custom_update_unregister_channels('install_example');
    if (!is_array($result) || empty($result['success'])) {
        $error = is_array($result) && isset($result['error']) ? $result['error'] : 'Unknown error.';
        log_message('error', 'install_example: failed to remove update channels: ' . $error);
    }
}

delete_option('install_example_channel_registered');
