<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package OzanYucelLocalSeoForTurkiye
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'lslt_settings' );
delete_transient( 'lslt_llms_cache' );
