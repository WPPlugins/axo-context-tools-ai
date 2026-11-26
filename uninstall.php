<?php
/** Remove AXO's saved installation settings. */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'axoct_install' );
delete_option( 'axoct_prehide_config' );
delete_option( 'axoct_prehide_refresh.lock' );
wp_clear_scheduled_hook( 'axoct_refresh_prehide' );
wp_clear_scheduled_hook( 'axoct_refresh_prehide_once' );
