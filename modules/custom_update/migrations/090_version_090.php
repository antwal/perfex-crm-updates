<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_090
{
    /**
     * Cached check results of earlier versions describe a single custom_update package: clear them so
     * every channel is checked again with per-module offers. Channel settings are left unchanged.
     *
     * Failures throw before Perfex records the new module version, because the migration
     * runner ignores the return value of up().
     */
    public function up()
    {
        require_once dirname(__DIR__) . '/libraries/custom_update/Custom_update_schema.php';

        $CI = get_instance();
        Custom_update_schema::ensure($CI);

        $cleared = $CI->db->update(Custom_update_schema::channelsTable(), [
            'last_status'     => null,
            'last_message'    => null,
            'last_result'     => null,
            'last_checked_at' => null,
        ]);

        if (!$cleared) {
            throw new Exception('custom_update 0.9.0 migration failed to clear the cached channel checks.');
        }
    }

    public function down()
    {
    }
}
