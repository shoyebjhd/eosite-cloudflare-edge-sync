<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_cf_edgesync_settings' );
delete_option( 'eosite_cf_edgesync_log' );

