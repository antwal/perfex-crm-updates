<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
 * Runs at every activation of the module. Adding the channel here is the explicit action that
 * restores a channel the administrator deleted; an existing channel is never changed.
 */
add_option('install_example_channel_registered', 0);

install_example_register_channel();
