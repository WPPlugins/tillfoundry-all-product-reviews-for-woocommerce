<?php
/**
 * Plugin bootstrap.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class TILLAPR_Plugin {

	/**
	 * Option recording that the pre-1.24.1 `awr_*` data belonged to this plugin.
	 *
	 * `tillapr_legacy_keys_migrated` only records that the one-time scan ran; a
	 * fresh install sets it too. It therefore cannot prove that a generic
	 * `awr_*` key found later (or in `uninstall.php`) is ours. This marker is
	 * written only when a legacy value passed the ownership checks below.
	 *
	 * @var string
	 */
	const LEGACY_AWR_OWNED_OPTION = 'tillapr_legacy_awr_owned';

	/**
	 * Singleton instance.
	 *
	 * @var TILLAPR_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return TILLAPR_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor. Registers hooks.
	 */
	private function __construct() {
		/*
		 * No `load_plugin_textdomain()`: WordPress loads a directory plugin's translations itself
		 * since 4.6, and loads any install's from `wp-content/languages/plugins/`, so the explicit
		 * call is dead weight — and WordPress.org's Plugin Check reports it, costing a review
		 * question on every submission. This plugin ships no compiled `.mo`, only the `.pot`
		 * template. If a translation is ever compiled into `languages/`, register it again on
		 * `init`, never earlier: WordPress 6.7 warns about a text domain loaded before then.
		 */
		add_action( 'init', array( __CLASS__, 'init' ), 5 );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_missing_woocommerce_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_notice_assets' ) );
		add_filter( 'plugin_action_links_' . TILLAPR_BASENAME, array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Boot the plugin features.
	 *
	 * @return void
	 */
	public static function init() {
		self::maybe_migrate_legacy_keys();

		self::register_assets();

		/*
		 * The review query layer filters comment clauses to add the product_cat
		 * JOIN and the seeded random order. Registered here so it is present
		 * for front-end, admin and AJAX requests alike.
		 */
		add_filter( 'comments_clauses', array( 'TILLAPR_Reviews', 'filter_comments_clauses' ), 10, 2 );

		/*
		 * Cache invalidation: comment and term mutations bump the plugin's own
		 * version options, so the deterministic cache keys actually turn over
		 * without depending on a request-local object cache salt.
		 */
		TILLAPR_Reviews::init();

		TILLAPR_Shortcode::init();
		TILLAPR_Ajax::init();
		TILLAPR_Blocks::init();
		TILLAPR_Photo_Submission::init();

		if ( is_admin() ) {
			TILLAPR_Admin::init();
		}
	}

	/**
	 * Register the plugin styles so any feature (admin screens, blocks) can
	 * depend on them without worrying about load order.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( 'tillapr-reviews', TILLAPR_URL . 'assets/css/reviews.css', array(), self::asset_version( 'assets/css/reviews.css' ) );
		wp_register_style( 'tillapr-admin', TILLAPR_URL . 'assets/css/admin.css', array( 'tillapr-reviews' ), self::asset_version( 'assets/css/admin.css' ) );
	}

	/**
	 * Cache busting version for one of the plugin's assets.
	 *
	 * The file's modification time changes whenever the file changes, so a
	 * customer's browser and any CDN pick up a new build immediately. Falls back
	 * to the plugin version when the file cannot be stat()ed (a read only or
	 * streamed filesystem).
	 *
	 * @param string $relative Path relative to the plugin directory.
	 * @return string
	 */
	public static function asset_version( $relative ) {
		$path = TILLAPR_PATH . ltrim( (string) $relative, '/' );

		if ( is_readable( $path ) ) {
			$modified = filemtime( $path );

			if ( false !== $modified ) {
				return (string) $modified;
			}
		}

		return TILLAPR_VERSION;
	}

	/**
	 * Whether WooCommerce is available.
	 *
	 * @return bool
	 */
	public static function is_woocommerce_active() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Message shown to privileged users when WooCommerce is missing.
	 *
	 * @return string
	 */
	public static function requirement_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return '';
		}

		return '<div class="awr-notice awr-notice--error">' . esc_html__( 'All Product Reviews needs WooCommerce to be installed and active.', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</div>';
	}

	/**
	 * Load the script WordPress needs to make the missing-WooCommerce notice
	 * dismissible. `common` is the handle that carries the `.is-dismissible`
	 * click handler.
	 *
	 * @return void
	 */
	public static function enqueue_notice_assets() {
		if ( self::is_woocommerce_active() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		wp_enqueue_script( 'common' );
	}

	/**
	 * Admin notice when WooCommerce is missing.
	 *
	 * @return void
	 */
	public static function maybe_show_missing_woocommerce_notice() {
		if ( self::is_woocommerce_active() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		/*
		 * Scope the notice instead of bannering every admin screen. The
		 * plugin's own screens render their own scoped message, so the global
		 * notice is skipped there; elsewhere it belongs on the Plugins screen,
		 * where an administrator installs and activates WooCommerce.
		 */
		if ( ! self::should_show_missing_woocommerce_notice() ) {
			return;
		}

		printf(
			'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
			esc_html__( 'All Product Reviews needs WooCommerce to show reviews on your site. Its settings and the review list in wp-admin work without it.', 'tillfoundry-all-product-reviews-for-woocommerce' )
		);
	}

	/**
	 * Whether the current admin request is one of the plugin's own screens.
	 *
	 * Delegates to the one combined check on TILLAPR_Admin, so the notice scoping here, the asset
	 * enqueue and the admin footer can never drift apart: a third screen added to the menu changes
	 * one method and is picked up by all three.
	 *
	 * @return bool
	 */
	private static function is_plugin_screen() {
		return class_exists( 'TILLAPR_Admin' ) && TILLAPR_Admin::is_own_screen();
	}

	/**
	 * Whether the missing-WooCommerce notice belongs on the current screen.
	 *
	 * The plugin's own screens print their own scoped warning and every other
	 * admin screen stays unobstructed. The notice is kept for the Plugins
	 * screen, where an administrator installs and activates WooCommerce. A real
	 * admin request always defines $pagenow; when WordPress has not declared a
	 * screen (WP-CLI, cron, or a request that does not set one) the historical
	 * global notice is kept rather than silently dropped.
	 *
	 * @return bool
	 */
	private static function should_show_missing_woocommerce_notice() {
		if ( self::is_plugin_screen() ) {
			return false;
		}

		if ( isset( $GLOBALS['pagenow'] ) ) {
			return 'plugins.php' === $GLOBALS['pagenow'];
		}

		return true;
	}

	/**
	 * Add a shortcut link on the Plugins screen.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			return $links;
		}

		$url = admin_url( 'admin.php?page=' . TILLAPR_Admin::PAGE_SLUG );

		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'All Reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</a>' );

		return $links;
	}

	/**
	 * Carry stored data from the pre-1.24.1 key names onto the new prefix.
	 *
	 * The directory review required a prefix of at least four characters, so every key this plugin
	 * stores moved from `awr_*` to `tillapr_*`. Renaming a key without moving its value looks, to an
	 * existing install, exactly like a fresh one: settings back at their defaults, every cache cold,
	 * and the reviews page created on activation silently orphaned — the plugin would publish a
	 * second one on the next activation instead.
	 *
	 * `awr_` is only three characters, so it is not a unique namespace. A site can run another
	 * plugin that owns `awr_settings` or `awr_reviews_page_id`, and the old build deleted those
	 * values on its first load. Move or delete a legacy value only when its shape proves it is this
	 * plugin's data: settings must be a complete settings array with a known layout, and the page ID
	 * must resolve to a page containing `[all_reviews]` (or the historical `[awr_reviews]`). The
	 * meta rename runs only when at least one of those checks passed, and the ownership marker is
	 * recorded so `uninstall.php` never treats an unproven `awr_*` transient as ours.
	 *
	 * Runs once, at the start of `init` (priority 5, before anything reads these options) and before
	 * the old keys are deleted, so a failure to write leaves the old value in place rather than
	 * losing it. Runs on the front end as well as in wp-admin, because a front-end request can be the
	 * first one after an update.
	 *
	 * @return void
	 */
	public static function maybe_migrate_legacy_keys() {
		if ( get_option( 'tillapr_legacy_keys_migrated' ) ) {
			return;
		}

		$owns_legacy = false;

		$legacy_settings = get_option( 'awr_settings', null );

		if ( null !== $legacy_settings && self::is_legacy_settings( $legacy_settings ) ) {
			$owns_legacy = true;

			if ( false === get_option( 'tillapr_settings', false ) ) {
				update_option( 'tillapr_settings', $legacy_settings, false );
			}

			delete_option( 'awr_settings' );
		}

		$legacy_page_id = get_option( 'awr_reviews_page_id', null );

		if ( null !== $legacy_page_id && self::is_legacy_reviews_page( $legacy_page_id ) ) {
			$owns_legacy = true;

			if ( false === get_option( 'tillapr_reviews_page_id', false ) ) {
				update_option( 'tillapr_reviews_page_id', (int) $legacy_page_id, false );
			}

			delete_option( 'awr_reviews_page_id' );
		}

		if ( $owns_legacy ) {
			global $wpdb;

			/*
			 * Comment and term meta, which no option API call can move in bulk. The meta keys are the
			 * plugin's own cache-version counters: losing them only invalidates caches, but leaving them
			 * behind means two counters that disagree about the same data.
			 *
			 * This only runs after an option above proved the legacy namespace was this plugin's; a
			 * foreign `awr_comment_version` row is left untouched.
			 */
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off rename of our own meta keys; there is no API for changing a meta key in place.
			$wpdb->query( "UPDATE {$wpdb->commentmeta} SET meta_key = 'tillapr_comment_version' WHERE meta_key = 'awr_comment_version'" );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above, for term meta.
			$wpdb->query( "UPDATE {$wpdb->termmeta} SET meta_key = 'tillapr_term_version' WHERE meta_key = 'awr_term_version'" );

			update_option( self::LEGACY_AWR_OWNED_OPTION, 1, false );
		}

		update_option( 'tillapr_legacy_keys_migrated', 1, false );
	}

	/**
	 * Whether a legacy `awr_settings` value has this plugin's settings shape.
	 *
	 * A foreign plugin's option is left alone rather than copied or deleted. Every key must be one
	 * of the settings this plugin actually stores, and the layout must be one this plugin knows:
	 * an array with unrelated keys, or one that merely happens to be called `awr_settings`, is not
	 * this plugin's.
	 *
	 * @param mixed $value Raw option value.
	 * @return bool
	 */
	private static function is_legacy_settings( $value ) {
		if ( ! is_array( $value ) || array() === $value ) {
			return false;
		}

		$known = array_keys( TILLAPR_Settings::defaults() );

		foreach ( array_keys( $value ) as $key ) {
			if ( ! is_string( $key ) || ! in_array( $key, $known, true ) ) {
				return false;
			}
		}

		return isset( $value['layout'] ) && in_array( $value['layout'], TILLAPR_Settings::layout_slugs(), true );
	}

	/**
	 * Whether a legacy `awr_reviews_page_id` value points at this plugin's page.
	 *
	 * The page has to exist, be a page, and contain the shortcode this plugin renders. A bare
	 * integer is not proof of ownership, so a page that was deleted or belongs to another plugin is
	 * left in place rather than renamed or removed.
	 *
	 * @param mixed $value Raw option value.
	 * @return bool
	 */
	private static function is_legacy_reviews_page( $value ) {
		$page_id = absint( $value );

		if ( ! $page_id ) {
			return false;
		}

		$page = get_post( $page_id );

		if ( ! $page instanceof WP_Post || 'page' !== $page->post_type ) {
			return false;
		}

		$content = (string) $page->post_content;

		/*
		 * Match the shortcode names in the content rather than calling
		 * has_shortcode(): the historical `[awr_reviews]` tag may no longer be
		 * registered, and has_shortcode() requires shortcode_exists() first.
		 * `tillapr_reviews` is the other historical alias the shortcode class
		 * still registers.
		 */
		return (bool) preg_match( '/' . get_shortcode_regex( array( 'all_reviews', 'tillapr_reviews', 'awr_reviews' ) ) . '/', $content );
	}

	/**
	 * Find a published page that already renders this plugin's reviews.
	 *
	 * Uninstall deliberately leaves the "Customer Reviews" page in place as
	 * user content while removing the option that pointed at it. Without this
	 * lookup the next activation sees no option and publishes a second page,
	 * so the store ends up with duplicates after every uninstall/reinstall
	 * cycle. Only a published page (not a draft or a trashed one) containing a
	 * real shortcode is adopted.
	 *
	 * @return int Page ID, or 0 when no reviews page exists.
	 */
	private static function find_existing_reviews_page_id() {
		global $wpdb;

		$tags  = array( 'all_reviews', 'tillapr_reviews', 'awr_reviews' );
		$likes = array();

		foreach ( $tags as $tag ) {
			$likes[] = '%' . $wpdb->esc_like( '[' . $tag ) . '%';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-off activation lookup; there is no API for matching a shortcode across pages without loading all of them.
		$page_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID ASC LIMIT 20",
				$likes[0],
				$likes[1],
				$likes[2]
			)
		);

		foreach ( (array) $page_ids as $page_id ) {
			if ( self::is_legacy_reviews_page( $page_id ) ) {
				return (int) $page_id;
			}
		}

		return 0;
	}

	/**
	 * Activation routine: publish a reviews page when one does not exist yet.
	 *
	 * @return void
	 */
	public static function activate() {
		/*
		 * Seed the autoloaded cache version options so the first front-end
		 * request after activation does not have to write them.
		 */
		TILLAPR_Reviews::comment_version();
		TILLAPR_Reviews::term_version();

		$stored_page_id = (int) get_option( 'tillapr_reviews_page_id' );

		if ( $stored_page_id ) {
			$stored_page = get_post( $stored_page_id );

			/*
			 * Respect the stored page even when the owner has edited its
			 * content: it is still the page the plugin was pointed at, and
			 * creating a second one would duplicate it.
			 */
			if ( $stored_page instanceof WP_Post && 'page' === $stored_page->post_type ) {
				return;
			}
		} else {
			/*
			 * The option can be absent because the site was uninstalled: the
			 * page is user content and survives, so adopt it instead of
			 * publishing a duplicate on the next activation.
			 */
			$existing_page_id = self::find_existing_reviews_page_id();

			if ( $existing_page_id ) {
				update_option( 'tillapr_reviews_page_id', $existing_page_id, false );

				return;
			}
		}

		/**
		 * Filters whether the plugin creates a "Customer Reviews" page on activation.
		 *
		 * @param bool $create Whether to create the page.
		 */
		if ( ! apply_filters( 'tillapr_create_reviews_page_on_activate', true ) ) {
			return;
		}

		/**
		 * The inserted page ID on success, or a WP_Error on failure.
		 *
		 * @var int|WP_Error $page_id
		 */
		$page_id = wp_insert_post(
			array(
				'post_title'     => __( 'Customer Reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'post_content'   => '[all_reviews show_summary="yes" show_filters="yes" per_page="10" pagination="loadmore"]',
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
			)
		);

		// wp_insert_post() can return a WP_Error at runtime. The @var above widens
		// the type the stub gives it so the guard is a real, analysable branch.
		if ( $page_id && ! is_wp_error( $page_id ) ) {
			update_option( 'tillapr_reviews_page_id', (int) $page_id, false );
		}
	}

	/**
	 * Deactivation routine: clear cached statistics.
	 *
	 * @return void
	 */
	public static function deactivate() {
		global $wpdb;

		// Statistics are cached in transients named "tillapr_stats_*" / "tillapr_status_counts_*".
		//
		// Deleting the option rows with raw SQL bypasses the WordPress object
		// cache, so a persistent cache (Redis, Memcached, APCu) would keep
		// serving the stale value until its 6-hour TTL, including across a
		// re-activation. Delete each transient through the API instead:
		// delete_transient() removes both the option row and the cache entry.
		//
		// Legacy `awr_*` transients are never touched: `awr_` is three characters and
		// is not provably ours. They expire on their own.
		$prefixes = array( '_transient_tillapr_', '_transient_timeout_tillapr_' );

		$transient_names = array();

		foreach ( $prefixes as $prefix ) {
			$transient_names = array_merge(
				$transient_names,
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The read only discovers the transient keys we then delete through the API.
				(array) $wpdb->get_col(
					$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' )
				)
			);
		}

		foreach ( $transient_names as $transient_name ) {
			if ( 0 === strpos( $transient_name, '_transient_timeout_' ) ) {
				$transient_key = substr( $transient_name, strlen( '_transient_timeout_' ) );
			} else {
				$transient_key = substr( $transient_name, strlen( '_transient_' ) );
			}

			delete_transient( $transient_key );
		}
	}
}
