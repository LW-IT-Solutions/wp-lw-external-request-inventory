<?php
/**
 * Remove everything the plugin stored. On multisite this is done for every site.
 *
 * @package ExternalRequestInventory
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the options of the current site.
 */
function erinv_uninstall_site() {
	delete_option( 'erinv_server' );
	delete_option( 'erinv_browser' );
	delete_option( 'erinv_settings' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $erinv_site_id ) {
		switch_to_blog( $erinv_site_id );
		erinv_uninstall_site();
		restore_current_blog();
	}
} else {
	erinv_uninstall_site();
}
