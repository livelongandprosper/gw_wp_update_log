<?php
// removes the data of the plugin when it gets deleted via the WordPress backend
if ( !defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'gw_wp_update_log_entries' );
delete_option( 'gw_wp_update_log_settings' );
