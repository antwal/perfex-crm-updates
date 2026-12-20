<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_100
{
    /**
     * Add the owner columns of channels registered by other modules. Existing channels keep
     * their settings and stay without an owner.
     */
    public function up()
    {
        if (!class_exists('Custom_update_schema', false)) {
            require_once dirname(__DIR__) . '/libraries/custom_update/Custom_update_schema.php';
        }

        $CI = get_instance();
        Custom_update_schema::ensure($CI);

        $table = db_prefix() . 'custom_update_channels';
        $changes = [];
        if (!$CI->db->field_exists('owner_module', $table)) {
            $changes[] = 'ADD `owner_module` VARCHAR(100) NULL DEFAULT NULL AFTER `last_result`';
        }
        if (!$CI->db->field_exists('owner_key', $table)) {
            $changes[] = 'ADD `owner_key` VARCHAR(100) NULL DEFAULT NULL AFTER `owner_module`';
        }
        if ($changes) {
            $changes[] = 'ADD UNIQUE KEY `owner` (`owner_module`, `owner_key`)';
            $CI->db->query('ALTER TABLE `' . $table . '` ' . implode(', ', $changes));
        }

        if (!$CI->db->field_exists('owner_module', $table)
            || !$CI->db->field_exists('owner_key', $table)) {
            throw new Exception('custom_update 1.0.0 migration failed to add the channel owner columns.');
        }
    }

    public function down()
    {
    }
}
