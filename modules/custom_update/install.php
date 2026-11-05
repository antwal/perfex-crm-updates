<?php

defined('BASEPATH') or exit('No direct script access allowed');

add_option('custom_update_github_owner', '');
add_option('custom_update_github_repo', '');

require_once __DIR__ . '/libraries/custom_update/Custom_update_schema.php';

Custom_update_schema::ensure(get_instance());
