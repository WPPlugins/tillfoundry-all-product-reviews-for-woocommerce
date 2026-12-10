<?php
/**
 * Uninstall routine.
 *
 * Removes the plugin's cached data. The "Customer Reviews" page created on
 * activation and every review are left untouched, because they are user data.
 *
 * @package All_Product_Reviews
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

/**
 * Drop the current site's cached option-name index after direct SQL deletes.
 *
 * Older WordPress releases do not expose wp_cache_flush_group(). The options
 * group is shared with unrelated settings, so deleting alloptions/notoptions
 * is the narrow fallback that invalidates the option values affected here.
 *
 * @return void
 */
$tillapr_clear_option_cache_indexes = static function () {
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
};

/**
 * Delete this plugin's cached transients (`tillapr_*` only).
 *
 * Legacy `awr_*` transients are deliberately left alone: `awr_` is three
 * characters, so nothing proves those rows are ours, and transients expire on
 * their own.
 *
 * @return void
 */
$tillapr_delete_transients = static function () use ( $wpdb, $tillapr_clear_option_cache_indexes ) {
	$patterns = array(
		$wpdb->esc_like( '_transient_tillapr_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_tillapr_' ) . '%',
	);

	/*
	 * One fully prepared query per pattern rather than one built with an OR
	 * list: the SQL is then a literal that Plugin Check and reviewers can read.
	 */
	$tillapr_transient_rows = array();

	foreach ( $patterns as $tillapr_pattern ) {
		$tillapr_transient_rows = array_merge(
			$tillapr_transient_rows,
			(array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The read only discovers the transient keys we then delete through the API.
				$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $tillapr_pattern )
			)
		);
	}

	foreach ( (array) $tillapr_transient_rows as $tillapr_option_name ) {
		$tillapr_transient_name = preg_replace( '/^_transient_(timeout_)?/', '', (string) $tillapr_option_name );
		wp_cache_delete( $tillapr_transient_name, 'transient' );
		delete_option( $tillapr_option_name );
	}

	$tillapr_clear_option_cache_indexes();
};

/**
 * Delete this plugin's option rows on the current site.
 *
 * @return void
 */
$tillapr_delete_options = static function () {
	global $wpdb;

	delete_option( 'tillapr_reviews_page_id' );
	delete_option( 'tillapr_settings' );
	delete_option( 'tillapr_comment_version' );
	delete_option( 'tillapr_term_version' );
	delete_option( 'tillapr_legacy_keys_migrated' );
	delete_option( 'tillapr_legacy_awr_owned' );
	delete_option( 'tillapr_form_policy_seen' );

	/*
	 * The submission throttle uses short-lived atomic guard options. They are
	 * deleted as soon as the claim finishes, but a fatal error can leave one
	 * behind; remove any stragglers with the rest of the plugin's options.
	 */
	$tillapr_guard_like = $wpdb->esc_like( 'tillapr_submit_' ) . '%' . $wpdb->esc_like( '_guard' );
	$tillapr_guard_rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The read only discovers the guard rows we then delete through the API.
		$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $tillapr_guard_like )
	);

	foreach ( (array) $tillapr_guard_rows as $tillapr_guard_name ) {
		delete_option( $tillapr_guard_name );
	}
};

$tillapr_delete_transients();
$tillapr_delete_options();

if ( is_multisite() ) {
	// number => 0 removes WP_Site_Query's default 100-site cap so every blog is cleaned.
	$tillapr_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $tillapr_site_ids as $tillapr_site_id ) {
		switch_to_blog( (int) $tillapr_site_id );

		$tillapr_delete_transients();
		$tillapr_delete_options();

		restore_current_blog();
	}
}
