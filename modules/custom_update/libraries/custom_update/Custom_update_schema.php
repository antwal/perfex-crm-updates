<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Database schema for update channels.
 */
class Custom_update_schema
{
    public static function channelsTable()
    {
        return db_prefix() . 'custom_update_channels';
    }

    /**
     * Create the channels table when missing and import the legacy GitHub options as the first channel.
     *
     * @return bool true when the table has been created by this call
     */
    public static function ensure($CI = null)
    {
        $CI    = $CI ?: get_instance();
        $table = self::channelsTable();

        if ($CI->db->table_exists($table)) {
            if (!$CI->db->field_exists('last_result', $table)) {
                $CI->db->query('ALTER TABLE `' . $table . '` ADD `last_result` TEXT NULL AFTER `last_message`');
            }

            // 1.0.0: channels added by other modules. Applied here too, so the API works before
            // "Upgrade database" when the 1.0.0 files are copied by hand.
            if (!$CI->db->field_exists('owner_module', $table)) {
                $CI->db->query('ALTER TABLE `' . $table . '`
                    ADD `owner_module` VARCHAR(100) NULL DEFAULT NULL AFTER `last_result`,
                    ADD `owner_key` VARCHAR(100) NULL DEFAULT NULL AFTER `owner_module`,
                    ADD UNIQUE KEY `owner` (`owner_module`, `owner_key`)');
            }

            return false;
        }

        $CI->db->query('CREATE TABLE `' . $table . '` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(191) NOT NULL,
            `type` VARCHAR(32) NOT NULL DEFAULT \'github\',
            `config` TEXT NULL,
            `enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `priority` INT(11) NOT NULL DEFAULT 0,
            `last_checked_at` DATETIME NULL DEFAULT NULL,
            `last_status` VARCHAR(32) NULL DEFAULT NULL,
            `last_message` VARCHAR(255) NULL DEFAULT NULL,
            `last_result` TEXT NULL,
            `owner_module` VARCHAR(100) NULL DEFAULT NULL,
            `owner_key` VARCHAR(100) NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `owner` (`owner_module`, `owner_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $CI->db->char_set . ';');

        self::importLegacyOptions($CI, $table);

        return true;
    }

    private static function importLegacyOptions($CI, $table)
    {
        $owner = trim((string) get_option('custom_update_github_owner'));
        $repo  = trim((string) get_option('custom_update_github_repo'));

        if ($owner === '' || $repo === '') {
            return;
        }

        $CI->db->insert($table, [
            'name'       => 'GitHub',
            'type'       => 'github',
            'config'     => json_encode(['owner' => $owner, 'repo' => $repo]),
            'enabled'    => 1,
            'priority'   => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
