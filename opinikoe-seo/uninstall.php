<?php
/**
 * Fired when the plugin is uninstalled (deleted) from WordPress.
 * Removes plugin options, custom tables, and _opinikoe_* metadata cleanly.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'opinikoe_seo_settings' );
delete_option( 'opinikoe_seo_modules' );
delete_option( 'opinikoe_seo_migrated_rankmath' );
delete_option( 'opinikoe_seo_notice_dismissed' );
delete_option( 'opinikoe_seo_ai_profiles' );

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}opinikoe_redirections" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}opinikoe_404_logs" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_opinikoe_%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE '_opinikoe_%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('opinikoe_job_title','opinikoe_knows_about','opinikoe_same_as')" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
