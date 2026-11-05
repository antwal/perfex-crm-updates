<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_030
{
    public function up()
    {
        require_once dirname(__DIR__) . '/libraries/custom_update/Custom_update_schema.php';

        Custom_update_schema::ensure(get_instance());
    }

    public function down()
    {
    }
}
