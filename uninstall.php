<?php
// Remove stored settings when the plugin is deleted.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'tkrp_rules' );
