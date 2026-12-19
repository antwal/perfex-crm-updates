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
        require_once dirname(__DIR__) . '/libraries/custom_update/Custom_update_schema.php';

        $CI = get_instance();
        Custom_update_schema::ensure($CI);

        if (!$CI->db->field_exists('owner_module', Custom_update_schema::channelsTable())) {
            throw new Exception('custom_update 1.0.0 migration failed to add the channel owner columns.');
        }
    }

    public function down()
    {
    }
}
