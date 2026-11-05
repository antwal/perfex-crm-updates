<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_050
{
    public function up()
    {
        require_once dirname(__DIR__) . '/libraries/custom_update/Custom_update_schema.php';

        // Adds the last_result cache column to existing channel tables.
        Custom_update_schema::ensure(get_instance());
    }

    public function down()
    {
    }
}
