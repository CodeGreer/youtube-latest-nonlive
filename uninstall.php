<?php
/**
 * Cleanup for "YouTube – Latest Non-Live".
 * Deletes settings and cached transients on uninstall.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/inc/Admin.php';

global $wpdb;

// Delete plugin options.
delete_option( \YTLatest\Admin\Admin::OPTION_KEY );

// Delete our transients: _transient_ytlatest_result_% and _site_transient_ytlatest_result_%
$like1 = $wpdb->esc_like( '_transient_ytlatest_result_' ) . '%';
$like2 = $wpdb->esc_like( '_site_transient_ytlatest_result_' ) . '%';

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$like1,
		$like2
	)
);

