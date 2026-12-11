<?php
// removes the data of the plugin when it gets deleted via the WordPress backend
if ( !defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'gw_wp_update_log_entries' );
delete_option( 'gw_wp_update_log_settings' );
if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	delete_site_option( 'gw_wp_update_log_entries' );
	delete_site_option( 'gw_wp_update_log_settings' );
}
delete_site_transient( 'gw_wp_update_log_github_release' );
