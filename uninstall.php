<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;
global $wpdb;
 $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ccm_cookies" );
 $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ccm_consent_logs" );
delete_option( 'ccm_settings' );
delete_option( 'ccm_legal' );
delete_option( 'ccm_legal_pages' );
delete_option( 'ccm_version' );
delete_option( 'ccm_scan_token' );
wp_clear_scheduled_hook( 'ccm_scan_event' );
wp_clear_scheduled_hook( 'ccm_cleanup_event' );