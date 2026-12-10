<?php
/**
 * Review querying, filtering and statistics.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Query layer for WooCommerce product reviews.
 *
 * Reviews are WordPress comments on `product` posts, so everything is built on
 * top of WP_Comment_Query. Two WooCommerce specifics are handled explicitly:
 *
 * 1. Reviews are stored with the `review` comment type, while reviews created
 *    in wp-admin (or by older versions) can be `comment` or an empty string.
 *    WooCommerce itself queries `array( 'review', 'comment' )`.
 * 2. WooCommerce filters `comments_clauses` to hide product reviews from
 *    generic comment queries. Passing `post_type => 'product'` opts the query
 *    out of that filter, which is why it is always set here.
 */
class TILLAPR_Reviews {

	/**
	 * Comment types that count as a review.
	 *
	 * @var string[]
	 */
	const REVIEW_COMMENT_TYPES = array( 'review', 'comment' );

	/**
	 * Review statuses handled by the plugin.
	 *
	 * @var string[]
	 */
	const REVIEW_STATUSES = array( 'approve', 'hold', 'spam', 'trash' );

	/**
	 * WooCommerce taxonomy that stores product visibility.
	 *
	 * WooCommerce hides a product from the catalogue by assigning it a
	 * `product_visibility` term, not by changing its post status. Public
	 * review queries therefore have to consult this taxonomy as well as
	 * `post_status`.
	 *
	 * @var string
	 */
	const PRODUCT_VISIBILITY_TAXONOMY = 'product_visibility';

	/**
	 * Visibility term for a product hidden from the catalogue.
	 *
	 * WooCommerce assigns both `exclude-from-catalog` and `exclude-from-search`
	 * to a fully hidden product, so matching the catalogue term is enough to
	 * catch the storefront-hidden case without also dropping products that are
	 * deliberately visible in the catalogue but omitted from search.
	 *
	 * @var string
	 */
	const CATALOG_HIDDEN_TERM = 'exclude-from-catalog';

	/**
	 * Cache lifetime for aggregate statistics.
	 *
	 * @var int
	 */
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Autoloaded option holding the comment cache version.
	 *
	 * @var string
	 */
	const COMMENT_VERSION_OPTION = 'tillapr_comment_version';

	/**
	 * Autoloaded option holding the term cache version.
	 *
	 * @var string
	 */
	const TERM_VERSION_OPTION = 'tillapr_term_version';

	/**
	 * Comment version read during this request.
	 *
	 * @var string|null
	 */
	private static $comment_version = null;

	/**
	 * Term version read during this request.
	 *
	 * @var string|null
	 */
	private static $term_version = null;

	/**
	 * Register the cache invalidation hooks.
	 *
	 * @return void
	 */
	public static function init() {
		/*
		 * Any comment mutation can change the stats aggregate, so all five
		 * paths bump the same version.
		 */
		foreach ( array( 'wp_insert_comment', 'edit_comment', 'transition_comment_status', 'deleted_comment', 'wp_set_comment_status' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'bump_comment_version' ), 10, 0 );
		}

		/*
		 * get_categories() also depends on the product_cat taxonomy, so term
		 * and term relationship changes bump a separate version.
		 */
		foreach ( array( 'created_term', 'edited_term', 'delete_term', 'set_object_terms' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'bump_term_version' ), 10, 0 );
		}

		/*
		 * A product_visibility change (WooCommerce hides a product by
		 * assigning a term, not by changing post status) also changes which
		 * reviews a public query matches, so the comment-query object cache
		 * needs advancing on that taxonomy alone. product_cat edits still
		 * only move the term version.
		 */
		add_action( 'set_object_terms', array( __CLASS__, 'invalidate_visibility_comment_cache' ), 10, 4 );
	}

	/**
	 * The deterministic comment cache version.
	 *
	 * The core wp_cache_get_last_changed( 'comment' ) helper is request local
	 * on a site with no persistent object cache, so a transient key salted with
	 * it changes on every request and every lookup misses, re-running the
	 * aggregate and inserting a fresh option row per pageview. This autoloaded
	 * option is loaded with the alloptions cache, so reading it costs no query,
	 * and it is bumped on every comment mutation listed in init().
	 *
	 * @return string
	 */
	public static function comment_version() {
		if ( null !== self::$comment_version ) {
			return self::$comment_version;
		}

		$version = get_option( self::COMMENT_VERSION_OPTION );

		if ( ! $version ) {
			$version = '1';
			update_option( self::COMMENT_VERSION_OPTION, $version, true );
		}

		self::$comment_version = (string) $version;

		return self::$comment_version;
	}

	/**
	 * Invalidate every comment-derived cache.
	 *
	 * @return void
	 */
	public static function bump_comment_version() {
		$version = (string) ( (int) self::comment_version() + 1 );

		update_option( self::COMMENT_VERSION_OPTION, $version, true );

		self::$comment_version = $version;
	}

	/**
	 * The deterministic term cache version.
	 *
	 * Same problem and same fix as comment_version(): a persistent salt for
	 * anything derived from the product_cat taxonomy.
	 *
	 * @return string
	 */
	public static function term_version() {
		if ( null !== self::$term_version ) {
			return self::$term_version;
		}

		$version = get_option( self::TERM_VERSION_OPTION );

		if ( ! $version ) {
			$version = '1';
			update_option( self::TERM_VERSION_OPTION, $version, true );
		}

		self::$term_version = (string) $version;

		return self::$term_version;
	}

	/**
	 * Invalidate every term-derived cache.
	 *
	 * @return void
	 */
	public static function bump_term_version() {
		$version = (string) ( (int) self::term_version() + 1 );

		update_option( self::TERM_VERSION_OPTION, $version, true );

		self::$term_version = $version;
	}

	/**
	 * Invalidate the comment-query object cache after a visibility change.
	 *
	 * WooCommerce hides a product from the catalogue by assigning the
	 * `product_visibility` term, not by changing the post status.
	 * WP_Comment_Query keys its object cache on
	 * wp_cache_get_last_changed( 'comment' ), which `wp_set_object_terms()`
	 * does not advance, so without this an identical public query can be
	 * served the hidden product's reviews for the rest of the request (and,
	 * with a persistent object cache, beyond it). The term version bumped by
	 * init() still invalidates the term-derived aggregates; this is the
	 * separate comment-cache salt. Only `product_visibility` triggers it:
	 * `product_cat` edits change which chip is shown, not which reviews
	 * match.
	 *
	 * @param int    $object_id Object ID whose terms changed.
	 * @param array  $terms     Terms assigned to the object.
	 * @param array  $tt_ids    Term taxonomy IDs assigned to the object.
	 * @param string $taxonomy  Taxonomy name.
	 * @return void
	 */
	public static function invalidate_visibility_comment_cache( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( self::PRODUCT_VISIBILITY_TAXONOMY !== $taxonomy ) {
			return;
		}

		if ( function_exists( 'wp_cache_set_comments_last_changed' ) ) {
			wp_cache_set_comments_last_changed();

			return;
		}

		/*
		 * WordPress 4.9 shipped wp_cache_set_comments_last_changed(); the
		 * fallback keeps the same salt advanced on an older core.
		 */
		wp_cache_set( 'last_changed', microtime(), 'comment' );
	}

	/**
	 * Coarse invalidation salt for the admin-only product/category aggregates.
	 *
	 * The comment_version() salt moves on every comment insert, edit and status
	 * change. Keying the full-table GROUP BY aggregates below on it makes a
	 * store with a steady review flow re-run them on almost every All Reviews
	 * page load. They only need to be fresh to within half an hour, so they are
	 * keyed on a 30-minute time bucket plus the term version (taxonomy edits
	 * are rare and already tracked). The bucket collapses a review flow's churn
	 * while a new product's reviews still appear within half an hour.
	 *
	 * @return string
	 */
	public static function aggregate_version() {
		return (string) (int) floor( time() / ( 30 * MINUTE_IN_SECONDS ) ) . '_' . self::term_version();
	}

	/**
	 * Whether the given query arguments narrow the aggregate to a scope that
	 * an anonymous visitor can vary from the URL.
	 *
	 * The product_id, category and search arguments are all reachable from the
	 * front end and all have unbounded cardinality. Scoped aggregates are
	 * therefore held in the object cache only: keying a persistent transient on
	 * them would let a crawler enumerate values and grow wp_options without
	 * bound.
	 *
	 * @param array $args Parsed query arguments.
	 * @return bool
	 */
	private static function stats_is_scoped( array $args ) {
		if ( ! empty( $args['product_id'] ) ) {
			return true;
		}

		if ( isset( $args['category'] ) && '' !== $args['category'] ) {
			return true;
		}

		return isset( $args['search'] ) && '' !== $args['search'];
	}

	/**
	 * Read a derived value from the right cache for its scope.
	 *
	 * @param string $key    Cache key.
	 * @param bool   $scoped Whether the value is scoped.
	 * @return mixed Cached value, or false on a miss.
	 */
	private static function cache_get_derived( $key, $scoped ) {
		if ( $scoped ) {
			return wp_cache_get( $key, 'tillapr-reviews' );
		}

		return get_transient( $key );
	}

	/**
	 * Store a derived value in the right cache for its scope.
	 *
	 * @param string $key    Cache key.
	 * @param mixed  $value  Value to store.
	 * @param bool   $scoped Whether the value is scoped.
	 * @return void
	 */
	private static function cache_set_derived( $key, $value, $scoped ) {
		if ( $scoped ) {
			wp_cache_set( $key, $value, 'tillapr-reviews', self::CACHE_TTL );

			return;
		}

		set_transient( $key, $value, self::CACHE_TTL );
	}

	/**
	 * Default query arguments.
	 *
	 * @return array
	 */
	public static function default_args() {
		return array(
			'per_page'        => 10,
			'page'            => 1,
			'product_id'      => array(),
			'category'        => '',
			'rating'          => 0,
			'verified'        => '',
			'photos'          => '',
			'status'          => 'approve',
			'search'          => '',
			'orderby'         => 'date',
			'seed'            => 0,
			'order'           => 'DESC',
			'include_replies' => false,
			'clamp_page'      => true,
			'post_status'     => 'publish',
			'type__in'        => self::REVIEW_COMMENT_TYPES,
		);
	}

	/**
	 * Default display options.
	 *
	 * The saved settings provide the defaults, so a store owner can pick a
	 * design once and keep using a plain `[all_reviews]` shortcode.
	 *
	 * @return array
	 */
	public static function display_defaults() {
		$settings = TILLAPR_Settings::all();

		return array(
			'layout'            => $settings['layout'],
			'columns'           => $settings['columns'],
			'rows'              => 0,
			'masonry'           => '',
			'accent'            => $settings['accent'],
			'accent_color'      => '',
			'bg_color'          => '',
			'surface_color'     => '',
			'text_color'        => '',
			'heading_color'     => '',
			'line_color'        => '',
			'star_color'        => '',
			'muted_color'       => '',
			'button_color'      => '',
			'button_text_color' => '',
			'badge_color'       => '',
			'badge_text_color'  => '',
			'chip_color'        => '',
			'chip_text_color'   => '',
			'overlay_color'     => '',
			'text_size'         => '',
			'spacing'           => '',
			'radius'            => '',
			'photo_size'        => '',
			'photo_height'      => '',
			'avatar_size'       => '',
			'show_summary'      => $settings['show_summary'],
			'show_filters'      => $settings['show_filters'],
			'show_search'       => $settings['show_search'],
			'show_photo_filter' => $settings['show_photo_filter'],
			'show_product'      => $settings['show_product'],
			'show_avatar'       => $settings['show_avatar'],
			'show_date'         => $settings['show_date'],
			'pagination'        => $settings['pagination'],
			'title'             => '',
			'eyebrow'           => '',
			'intro'             => '',
			'hero_image'        => '',
			'grid_title'        => '',
			'gallery_title'     => '',
			'gallery_note'      => '',
			'cta_label'         => '',
			'cta_url'           => '',
			'show_categories'   => '',
			'show_hero'         => 'yes',
			'show_stats'        => 'yes',
			'show_grid_head'    => 'yes',
			'show_featured'     => 'yes',
			'show_gallery'      => 'yes',
			'show_score'        => 'yes',
			'show_bars'         => 'yes',
			'show_reset'        => 'yes',
			'show_rating'       => 'yes',
			'show_content'      => 'yes',
			'show_photos'       => 'yes',
			'show_verified'     => 'yes',
			'show_permalink'    => 'yes',
			'closing_quote'     => '',
			'closing_byline'    => '',
			'class'             => '',
			'label'             => '',
			'show_count'        => 'yes',
			'empty_message'     => __( 'No reviews found.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		);
	}

	/**
	 * Sanitise a display options array.
	 *
	 * @param array $display Raw display options.
	 * @return array
	 */
	public static function parse_display_args( $display = array() ) {
		$provided = is_array( $display ) ? $display : array();
		$provided = array_filter(
			$provided,
			static function ( $value ) {
				return null !== $value;
			}
		);
		$display  = wp_parse_args( $provided, self::display_defaults() );

		/*
		 * show_categories is tri state: an empty value means "decide from the
		 * design", which is on for Stories and off elsewhere.
		 */
		$categories_flag = $display['show_categories'];

		if ( null === $categories_flag || '' === $categories_flag ) {
			$display['show_categories'] = ( 'stories' === $display['layout'] ) ? 'yes' : 'no';
		}

		$display['layout']  = TILLAPR_Settings::sanitize_layout( $display['layout'] );
		$display['columns'] = min( 4, max( 1, (int) $display['columns'] ) );
		$display['rows']    = min( 12, max( 0, (int) $display['rows'] ) );

		/*
		 * Masonry suits the stacked card designs, where reviews are different
		 * lengths, and adds nothing to single column or fixed height grids.
		 */
		if ( '' === $display['masonry'] || null === $display['masonry'] ) {
			$display['masonry'] = in_array( $display['layout'], array( 'testimonials', 'stories', 'journal', 'customer-stories' ), true ) ? 'yes' : 'no';
		} else {
			$display['masonry'] = self::sanitize_yes_no( $display['masonry'] );
		}

		foreach ( array( 'accent_color', 'bg_color', 'surface_color', 'text_color', 'heading_color', 'line_color', 'star_color', 'muted_color', 'button_color', 'button_text_color', 'badge_color', 'badge_text_color', 'chip_color', 'chip_text_color', 'overlay_color' ) as $color_key ) {
			$display[ $color_key ] = self::sanitize_style_color( $display[ $color_key ] );
		}

		$display['text_size']         = in_array( $display['text_size'], array( 's', 'm', 'l' ), true ) ? $display['text_size'] : '';
		$display['spacing']           = in_array( $display['spacing'], array( 'compact', 'comfortable', 'spacious' ), true ) ? $display['spacing'] : '';
		$display['radius']            = self::sanitize_px( $display['radius'], 1, 48 );
		$display['photo_size']        = self::sanitize_px( $display['photo_size'], 32, 240 );
		$display['photo_height']      = self::sanitize_px( $display['photo_height'], 120, 800 );
		$display['avatar_size']       = self::sanitize_px( $display['avatar_size'], 24, 120 );
		$display['accent']            = TILLAPR_Settings::sanitize_color( $display['accent'] );
		$display['pagination']        = in_array( $display['pagination'], array( 'numbers', 'loadmore', 'none' ), true ) ? $display['pagination'] : 'numbers';
		$display['show_summary']      = self::sanitize_yes_no( $display['show_summary'] );
		$display['show_filters']      = self::sanitize_yes_no( $display['show_filters'] );
		$display['show_search']       = self::sanitize_yes_no( $display['show_search'] );
		$display['show_photo_filter'] = self::sanitize_yes_no( $display['show_photo_filter'] );
		$display['show_product']      = self::sanitize_yes_no( $display['show_product'] );
		$display['show_avatar']       = self::sanitize_yes_no( $display['show_avatar'] );
		$display['show_date']         = self::sanitize_yes_no( $display['show_date'] );
		$display['title']             = (string) $display['title'];
		$display['eyebrow']           = (string) $display['eyebrow'];
		$display['intro']             = (string) $display['intro'];
		$display['hero_image']        = (string) esc_url_raw( (string) $display['hero_image'] );
		$display['grid_title']        = (string) $display['grid_title'];
		$display['gallery_title']     = (string) $display['gallery_title'];
		$display['gallery_note']      = (string) $display['gallery_note'];
		$display['cta_label']         = (string) $display['cta_label'];
		$display['cta_url']           = (string) esc_url_raw( (string) $display['cta_url'] );
		$display['show_categories']   = self::sanitize_yes_no( $display['show_categories'] );

		foreach ( array( 'show_hero', 'show_stats', 'show_grid_head', 'show_featured', 'show_gallery', 'show_score', 'show_bars', 'show_reset', 'show_rating', 'show_content', 'show_photos', 'show_verified', 'show_permalink' ) as $part ) {
			$display[ $part ] = self::sanitize_yes_no( $display[ $part ] );
		}
		$display['closing_quote']  = (string) $display['closing_quote'];
		$display['closing_byline'] = (string) $display['closing_byline'];
		$display['class']          = (string) $display['class'];
		$display['label']          = (string) $display['label'];
		$display['show_count']     = self::sanitize_yes_no( $display['show_count'] );
		$display['empty_message']  = (string) $display['empty_message'];

		/**
		 * Filters the display options.
		 *
		 * @param array $display Display options.
		 */
		return (array) apply_filters( 'tillapr_display_args', $display );
	}

	/**
	 * Normalise a boolean-ish display flag to "yes" or "no".
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function sanitize_yes_no( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? 'yes' : 'no';
		}

		return in_array( strtolower( (string) $value ), array( 'yes', 'true', '1', 'on' ), true ) ? 'yes' : 'no';
	}

	/**
	 * Sanitise and normalise query arguments.
	 *
	 * @param array $args Raw arguments.
	 * @return array
	 */
	public static function parse_args( $args = array() ) {
		$args = wp_parse_args( (array) $args, self::default_args() );

		/*
		 * Every array field below can arrive from the public load-more endpoint
		 * as nested JSON. Non-scalar elements are dropped before any string-only
		 * helper (sanitize_title(), strval()) sees them: on PHP 8 those helpers
		 * throw a TypeError or emit an "Array to string conversion" warning.
		 */
		$args['per_page']        = min( 200, max( 1, (int) $args['per_page'] ) );
		$args['page']            = max( 1, (int) $args['page'] );
		$args['product_id']      = wp_parse_id_list( $args['product_id'] );
		$args['category']        = is_array( $args['category'] )
			? implode( ',', array_filter( array_map( 'sanitize_title', array_filter( $args['category'], 'is_scalar' ) ) ) )
			: trim( sanitize_text_field( (string) $args['category'] ) );
		$args['rating']          = min( 5, max( 0, (int) $args['rating'] ) );
		$args['verified']        = in_array( $args['verified'], array( 'yes', 'no' ), true ) ? $args['verified'] : '';
		$args['photos']          = in_array( $args['photos'], array( 'yes', 'no' ), true ) ? $args['photos'] : '';
		$args['status']          = self::sanitize_status( $args['status'] );
		$args['search']          = ( isset( $args['search'] ) && ! is_array( $args['search'] ) ) ? trim( sanitize_text_field( (string) $args['search'] ) ) : '';
		$args['orderby']         = in_array( $args['orderby'], array( 'date', 'rating', 'random' ), true ) ? $args['orderby'] : 'date';
		$args['seed']            = absint( $args['seed'] );
		$args['order']           = ( isset( $args['order'] ) && ! is_array( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ) ? 'ASC' : 'DESC';
		$args['include_replies'] = (bool) $args['include_replies'];
		$args['clamp_page']      = (bool) $args['clamp_page'];
		$args['post_status']     = self::sanitize_post_status( $args['post_status'] );
		$args['type__in']        = self::sanitize_types( $args['type__in'] );

		/**
		 * Filters the parsed query arguments.
		 *
		 * @param array $args Parsed arguments.
		 */
		return apply_filters( 'tillapr_parse_args', $args );
	}

	/**
	 * The largest page size a visitor without moderation rights may request.
	 *
	 * A per_page up to 200 is accepted by parse_args(), which is the ceiling
	 * for an explicitly configured shortcode. The public load-more endpoint
	 * builds its query arguments from a request-supplied JSON blob, so that
	 * ceiling is not by itself a bound: a forged request could repeatedly ask
	 * for the whole 200-row page, priming comment meta and product caches each
	 * time. Non-moderators are therefore held to the site's configured
	 * reviews-per-page value, which is the page size a default `[all_reviews]`
	 * list already renders (and so keeps load-more in step with the first
	 * page for every unchanged configuration).
	 *
	 * @return int
	 */
	public static function public_per_page_limit() {
		$settings = TILLAPR_Settings::all();
		$limit    = isset( $settings['per_page'] ) ? (int) $settings['per_page'] : 10;

		return min( 200, max( 1, $limit ) );
	}

	/**
	 * Whitelist a comment status argument.
	 *
	 * @param string|string[] $status Raw status.
	 * @return string|string[]
	 */
	public static function sanitize_status( $status ) {
		if ( is_array( $status ) ) {
			$status = array_filter( $status, 'is_scalar' );
			$status = array_values( array_intersect( array_map( 'sanitize_key', $status ), self::REVIEW_STATUSES ) );

			return $status ? $status : 'approve';
		}

		$status = sanitize_key( (string) $status );

		if ( 'any' === $status || 'all' === $status ) {
			return 'all';
		}

		return in_array( $status, self::REVIEW_STATUSES, true ) ? $status : 'approve';
	}

	/**
	 * Convert a status argument into the value WP_Comment_Query expects.
	 *
	 * `all` expands to every review status, including spam and trash, so that
	 * "all reviews" really means all reviews.
	 *
	 * @param string|string[] $status Sanitised status.
	 * @return string|string[]
	 */
	public static function resolve_status( $status ) {
		if ( 'all' === $status ) {
			return self::REVIEW_STATUSES;
		}

		return $status;
	}

	/**
	 * Whitelist a post status argument.
	 *
	 * @param string|string[] $post_status Raw post status.
	 * @return string|string[]
	 */
	private static function sanitize_post_status( $post_status ) {
		$allowed = array( 'publish', 'draft', 'pending', 'private', 'future', 'any' );

		if ( is_array( $post_status ) ) {
			$post_status = array_filter( $post_status, 'is_scalar' );
			$post_status = array_values( array_intersect( array_map( 'sanitize_key', $post_status ), $allowed ) );

			return $post_status ? $post_status : 'publish';
		}

		$post_status = sanitize_key( (string) $post_status );

		return in_array( $post_status, $allowed, true ) ? $post_status : 'publish';
	}

	/**
	 * Whitelist comment types.
	 *
	 * @param string|string[] $types Raw comment types.
	 * @return string[]
	 */
	private static function sanitize_types( $types ) {
		// strval() on a nested array emits "Array to string conversion"; the
		// is_scalar() filter drops those elements before the cast.
		$allowed = array( 'review', 'comment', '' );
		$types   = array_map( 'strval', array_filter( (array) $types, 'is_scalar' ) );
		$types   = array_values( array_intersect( $types, $allowed ) );

		return $types ? $types : self::REVIEW_COMMENT_TYPES;
	}

	/**
	 * Whether a query is an unscoped public review query.
	 *
	 * Public review counts promise "every review in one place", so a product a
	 * merchant has hidden from the catalogue must not contribute to them. The
	 * exclusion applies to the published, store-wide query only:
	 *
	 * - The admin moderation screen passes `post_status => any` and must keep
	 *   seeing reviews of hidden products so it can moderate them.
	 * - A shortcode that names an explicit `product_id` is a deliberate
	 *   single-product view, not an aggregate count; a product hidden from the
	 *   catalogue can still have a public product page, and its own reviews
	 *   stay visible there.
	 *
	 * @param array $args Parsed query arguments.
	 * @return bool
	 */
	private static function should_exclude_catalog_hidden( array $args ) {
		if ( ! empty( $args['product_id'] ) ) {
			return false;
		}

		if ( is_array( $args['post_status'] ) ) {
			return 1 === count( $args['post_status'] ) && in_array( 'publish', $args['post_status'], true );
		}

		return 'publish' === $args['post_status'];
	}

	/**
	 * SQL condition excluding reviews of catalogue-hidden products.
	 *
	 * WooCommerce records visibility in the `product_visibility` taxonomy.
	 * A `NOT EXISTS` semi-join is used instead of pre-fetching every hidden
	 * product ID, so the query cost is bounded by the page being read rather
	 * than by the size of the catalogue. The rating distribution counts through
	 * the same WP_Comment_Query arguments, so the same condition applies to both
	 * the total and the per-star counts.
	 *
	 * The condition is emitted even when WooCommerce is inactive. The core
	 * term tables always exist, so there is no fatal, and a product that was
	 * hidden before WooCommerce was deactivated stays hidden instead of
	 * silently reappearing in the public count.
	 *
	 * @param string $object_column Qualified comments table column holding the product ID.
	 * @return string SQL condition.
	 */
	private static function catalog_hidden_where( $object_column ) {
		global $wpdb;

		// The only column ever passed in is one of this class's own literals;
		// anything else gets no condition rather than a spliced identifier.
		if ( ! in_array( $object_column, array( 'c.comment_post_ID', $wpdb->comments . '.comment_post_ID' ), true ) ) {
			return '';
		}

		/*
		 * The taxonomy and the term slug are bound values. Table names are
		 * $wpdb properties and the column was checked against a literal above.
		 */
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- See comment above.
		$sql = $wpdb->prepare(
			"NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} AS tillapr_vtr"
			. " INNER JOIN {$wpdb->term_taxonomy} AS tillapr_vtt ON tillapr_vtt.term_taxonomy_id = tillapr_vtr.term_taxonomy_id"
			. ' AND tillapr_vtt.taxonomy = %s'
			. " INNER JOIN {$wpdb->terms} AS tillapr_vt ON tillapr_vt.term_id = tillapr_vtt.term_id"
			. " WHERE tillapr_vtr.object_id = {$object_column}"
			. ' AND tillapr_vt.slug = %s )',
			self::PRODUCT_VISIBILITY_TAXONOMY,
			self::CATALOG_HIDDEN_TERM
		);
		// phpcs:enable

		return $sql;
	}

	/**
	 * Build WP_Comment_Query arguments from parsed plugin arguments.
	 *
	 * @param array $args Parsed arguments.
	 * @return array
	 */
	public static function build_query_args( array $args ) {
		$args = self::parse_args( $args );

		$query_args = array(
			'post_type'   => 'product',
			'post_status' => $args['post_status'],
			'type__in'    => $args['type__in'],
			'status'      => self::resolve_status( $args['status'] ),
			'order'       => $args['order'],
			'orderby'     => 'comment_date_gmt',
		);

		$post_ids = self::resolve_post_ids( $args );

		if ( null !== $post_ids ) {
			// An empty list must match nothing, so use an ID that cannot exist.
			$query_args['post__in'] = ! empty( $post_ids ) ? $post_ids : array( 0 );
		}

		/*
		 * A published, unscoped query is the storefront view. Exclude products
		 * the merchant hid from the catalogue; the admin screen uses
		 * `post_status => any`, so its moderation table is unaffected.
		 */
		$catalog_hidden = self::should_exclude_catalog_hidden( $args );

		if ( $catalog_hidden ) {
			$query_args['tillapr_catalog_hidden'] = true;
		}

		$category_filter = self::category_filter_arg( $args['category'] );

		if ( null !== $category_filter ) {
			/*
			 * The category restriction is applied as a semi-join through the
			 * comments_clauses filter instead of pre-fetching every product ID
			 * in the category. An IN (...) list built from the whole catalogue
			 * would make the cost scale with the catalogue, not the page, and
			 * is reachable from an anonymous ?tillapr_category= request.
			 */
			$query_args['tillapr_category_filter'] = $category_filter;
		}

		/*
		 * WP_Comment_Query builds its object cache key from known query vars
		 * only, so the custom category/random filters above would otherwise
		 * share cached rows with a different filter. cache_domain is part of
		 * that key and never reaches the SQL.
		 */
		$query_args['cache_domain'] = 'tillapr-reviews'
			. ( null !== $category_filter ? '_cat_' . md5( wp_json_encode( $category_filter ) ) : '' )
			. ( $catalog_hidden ? '_nocatalog' : '' );

		if ( empty( $args['include_replies'] ) ) {
			$query_args['parent'] = 0;
		}

		$meta_query = array();

		if ( $args['rating'] ) {
			$meta_query['tillapr_rating'] = array(
				'key'     => 'rating',
				'value'   => (int) $args['rating'],
				'compare' => '=',
				'type'    => 'NUMERIC',
			);
		}

		if ( 'yes' === $args['verified'] ) {
			$meta_query['tillapr_verified'] = array(
				'key'     => 'verified',
				'value'   => '1',
				'compare' => '=',
				'type'    => 'NUMERIC',
			);
		} elseif ( 'no' === $args['verified'] ) {
			$meta_query['tillapr_verified'] = array(
				'relation' => 'OR',
				array(
					'key'     => 'verified',
					'value'   => '1',
					'compare' => '!=',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => 'verified',
					'compare' => 'NOT EXISTS',
				),
			);
		}

		if ( 'yes' === $args['photos'] ) {
			/*
			 * Reviews with media attached by a photo review plugin. The meta
			 * value is a serialized array, and an empty list is stored as
			 * "a:0:{}", which must not count as having photos.
			 */
			$meta_query['tillapr_photos'] = array(
				'relation' => 'AND',
				array(
					'key'     => tillapr_get_review_images_meta_key(),
					'compare' => 'EXISTS',
				),
				array(
					'key'     => tillapr_get_review_images_meta_key(),
					'value'   => 'a:0:{}',
					'compare' => '!=',
				),
			);
		} elseif ( 'no' === $args['photos'] ) {
			$meta_query['tillapr_photos'] = array(
				'relation' => 'OR',
				array(
					'key'     => tillapr_get_review_images_meta_key(),
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => tillapr_get_review_images_meta_key(),
					'value'   => 'a:0:{}',
					'compare' => '=',
				),
			);
		}

		if ( 'rating' === $args['orderby'] ) {
			if ( isset( $meta_query['tillapr_rating'] ) ) {
				$query_args['orderby'] = 'tillapr_rating';
			} else {
				$meta_query['tillapr_rating_order'] = array(
					'key'     => 'rating',
					'compare' => 'EXISTS',
					'type'    => 'NUMERIC',
				);
				$query_args['orderby']              = 'tillapr_rating_order';
			}
		}

		if ( $meta_query ) {
			$query_args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded key/value pairs built inside this class; not user-controlled keys.
		}

		if ( '' !== $args['search'] ) {
			$query_args['search'] = $args['search'];
		}

		/**
		 * Filters the WP_Comment_Query arguments.
		 *
		 * @param array $query_args Query arguments.
		 * @param array $args       Parsed plugin arguments.
		 */
		return apply_filters( 'tillapr_query_args', $query_args, $args );
	}

	/**
	 * Fetch reviews.
	 *
	 * @param array $args Query arguments.
	 * @return array{reviews: WP_Comment[], total: int, pages: int, page: int, per_page: int, args: array}
	 */
	public static function get_reviews( $args = array() ) {
		$args       = self::parse_args( $args );
		$query_args = self::build_query_args( $args );

		$query_args['number']                    = $args['per_page'];
		$query_args['paged']                     = $args['page'];
		$query_args['no_found_rows']             = false;
		$query_args['update_comment_meta_cache'] = true;
		$query_args['update_comment_post_cache'] = true;

		$is_random        = ( 'random' === $args['orderby'] );
		$per_page         = max( 1, (int) $args['per_page'] );
		$random_page      = max( 1, (int) $args['page'] );
		$random_total     = 0;
		$random_page_size = 0;

		if ( $is_random ) {
			/*
			 * The shuffle is a seeded rotation over the primary key, not a
			 * MOD() expression in ORDER BY. The matching reviews are counted,
			 * a start offset is derived from the seed, and the page is fetched
			 * as one bounded LIMIT/OFFSET slice ordered by comment_ID. A page
			 * that runs off the end is completed from the start, so the
			 * rotation wraps exactly once. Ordering by the primary key keeps
			 * the plan index-ordered instead of filesorting the comments
			 * table; the seed keeps the order stable across pages and
			 * requests, and cache_domain carries it so WP's object cache
			 * cannot serve one seed's rows for another.
			 */
			$seed = self::random_seed( $args['seed'] );

			$query_args['tillapr_random'] = $seed;
			$query_args['cache_domain']   = ( isset( $query_args['cache_domain'] ) ? $query_args['cache_domain'] : 'tillapr-reviews' ) . '_rand_' . $seed;
		}

		/**
		 * Filters the final WP_Comment_Query arguments before they run.
		 *
		 * @param array $query_args Query arguments.
		 * @param array $args       Parsed plugin arguments.
		 */
		$query_args = apply_filters( 'tillapr_get_reviews_query_args', $query_args, $args );

		if ( $is_random ) {
			$random_total = self::count_reviews( $query_args );

			if ( $random_total > 0 ) {
				$pages = (int) ceil( $random_total / $per_page );

				if ( $args['clamp_page'] ) {
					$random_page = min( $random_page, $pages );
				}

				$random_page = max( 1, $random_page );
				$seed        = (int) $query_args['tillapr_random'];
				$offset      = ( ( $seed % $random_total ) + ( ( $random_page - 1 ) * $per_page ) ) % $random_total;

				/*
				 * The last page holds only the rows the rotation has left.
				 * Fetching a full page there would run past the conceptual end
				 * of the walk and repeat rows already served earlier. Outside
				 * the last page a full page is always available.
				 */
				$remaining        = $random_total - ( ( $random_page - 1 ) * $per_page );
				$random_page_size = ( $remaining > 0 ) ? min( $per_page, $remaining ) : $per_page;

				$query_args['number'] = $random_page_size;
				$query_args['paged']  = 1;
				$query_args['offset'] = $offset;
			}
		}

		$query   = new WP_Comment_Query();
		$reviews = $query->query( $query_args );

		if ( ! is_array( $reviews ) ) {
			$reviews = array();
		}

		if ( $is_random ) {
			if ( $random_total > 0 ) {
				$returned = count( $reviews );

				/*
				 * The slice can run past the last row when the seeded start is
				 * not a multiple of per_page. Complete it from the beginning;
				 * that is the single wrap of the walk, and it never fetches
				 * more than one page.
				 */
				if ( $returned > 0 && $returned < $random_page_size && $returned < $random_total ) {
					$wrap_args           = $query_args;
					$wrap_args['offset'] = 0;
					$wrap_args['paged']  = 1;
					$wrap_args['number'] = min( $random_page_size - $returned, $random_total - $returned );

					$wrap_query = new WP_Comment_Query();
					$wrapped    = $wrap_query->query( $wrap_args );

					if ( is_array( $wrapped ) && $wrapped ) {
						$reviews = array_merge( $reviews, $wrapped );
					}
				}

				$total        = $random_total;
				$pages        = (int) ceil( $random_total / $per_page );
				$args['page'] = $random_page;
			} else {
				$total = 0;
				$pages = 0;
			}
		} else {
			$total = (int) $query->found_comments;
			$pages = (int) $query->max_num_pages;

			/*
			 * WP_Comment_Query only fills found_comments when the requested
			 * page returned rows, so a page past the end reports an empty
			 * result set. Recount in that case and, unless the caller opted
			 * out, show the last page that actually contains reviews.
			 */
			if ( $args['page'] > 1 && ! $reviews ) {
				$total = self::count_reviews( $query_args );
				$pages = $total ? (int) ceil( $total / $args['per_page'] ) : 0;

				if ( $total && $args['clamp_page'] ) {
					$args['page']        = max( 1, min( $args['page'], $pages ) );
					$query_args['paged'] = $args['page'];
					$reviews             = $query->query( $query_args );

					if ( ! is_array( $reviews ) ) {
						$reviews = array();
					}
				}
			}
		}

		return array(
			'reviews'  => $reviews,
			'total'    => $total,
			'pages'    => $pages,
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
			'args'     => $args,
		);
	}

	/**
	 * Count the reviews matching already built WP_Comment_Query arguments.
	 *
	 * @param array $query_args WP_Comment_Query arguments.
	 * @return int
	 */
	private static function count_reviews( array $query_args ) {
		unset( $query_args['number'], $query_args['paged'], $query_args['offset'] );

		$query_args['count']                     = true;
		$query_args['no_found_rows']             = true;
		$query_args['update_comment_meta_cache'] = false;
		$query_args['update_comment_post_cache'] = false;

		return (int) get_comments( $query_args );
	}

	/**
	 * Aggregate rating statistics for the given filters.
	 *
	 * Returns the total number of matching reviews, the average rating and the
	 * per-star distribution. A store-wide result is cached in a transient whose
	 * key is salted with the plugin's comment and term versions: a review
	 * change or a product visibility change (which fires set_object_terms
	 * without touching a comment) both invalidate it. A scoped result is held
	 * in the object cache instead, so an anonymous visitor cannot mint
	 * wp_options rows by varying product_id, category or search.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public static function get_stats( $args = array() ) {
		$args      = self::parse_args( $args );
		$scoped    = self::stats_is_scoped( $args );
		$cache_key = 'tillapr_stats_' . md5( wp_json_encode( self::stats_cache_args( $args ) ) . '|' . self::comment_version() . '|' . self::term_version() );
		$cached    = self::cache_get_derived( $cache_key, $scoped );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$base = self::build_query_args( $args );
		unset( $base['number'], $base['paged'] );

		$base['count']                     = true;
		$base['no_found_rows']             = true;
		$base['update_comment_meta_cache'] = false;
		$base['update_comment_post_cache'] = false;

		list( $counts, $rated_total, $total ) = self::rating_distribution( $base );

		$rated_sum = 0;

		foreach ( $counts as $star => $count ) {
			$rated_sum += (int) $count * (int) $star;
		}

		$stats = array(
			'total'       => $total,
			'rated_total' => $rated_total,
			'unrated'     => max( 0, $total - $rated_total ),
			'average'     => $rated_total ? round( $rated_sum / $rated_total, 2 ) : 0,
			'counts'      => $counts,
			'percents'    => array(),
		);

		foreach ( $counts as $star => $count ) {
			$stats['percents'][ $star ] = $rated_total ? round( ( $count / $rated_total ) * 100, 1 ) : 0;
		}

		self::cache_set_derived( $cache_key, $stats, $scoped );

		return $stats;
	}

	/**
	 * Total review count plus the per-star distribution.
	 *
	 * Every number comes from WP_Comment_Query counting for itself: the total
	 * query runs as built, and each star adds one `rating` meta clause to the
	 * same arguments. No SQL clause is captured from core and re-used in a
	 * hand-written query, so every condition (visibility, category, catalogue
	 * hiding, search) is applied exactly as it is for the review list. The
	 * result is cached by get_stats(), so the extra count queries run once per
	 * cache lifetime rather than once per pageview.
	 *
	 * @param array $base WP_Comment_Query arguments with count enabled.
	 * @return array{0: array<int, int>, 1: int, 2: int} Counts by star, rated total, total.
	 */
	private static function rating_distribution( array $base ) {
		unset( $base['orderby'] );

		$total = (int) get_comments( $base );

		$counts = array(
			5 => 0,
			4 => 0,
			3 => 0,
			2 => 0,
			1 => 0,
		);

		$rated_total = 0;

		if ( $total > 0 ) {
			$meta_query = isset( $base['meta_query'] ) && is_array( $base['meta_query'] ) ? $base['meta_query'] : array();

			foreach ( array_keys( $counts ) as $star ) {
				$star_args               = $base;
				$star_args['meta_query'] = array_merge( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One bounded rating clause added to the plugin's own meta query.
					$meta_query,
					array(
						'tillapr_star_count' => array(
							'key'     => 'rating',
							'value'   => (string) $star,
							'compare' => '=',
						),
					)
				);

				$counts[ $star ] = (int) get_comments( $star_args );
				$rated_total    += $counts[ $star ];
			}
		}

		return array( $counts, $rated_total, $total );
	}

	/**
	 * Headline numbers for the testimonials stat row.
	 *
	 * Everything comes from the reviews themselves: no invented marketing claims.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public static function get_highlights( $args = array() ) {
		$args      = self::parse_args( $args );
		$scoped    = self::stats_is_scoped( $args );
		$cache_key = 'tillapr_highlights_' . md5( wp_json_encode( self::stats_cache_args( $args ) ) . '|' . self::comment_version() . '|' . self::term_version() );
		$cached    = self::cache_get_derived( $cache_key, $scoped );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$stats    = self::get_stats( array_merge( $args, array( 'rating' => 0 ) ) );
		$verified = self::count_reviews(
			self::build_query_args(
				array_merge(
					$args,
					array(
						'verified' => 'yes',
						'rating'   => 0,
					)
				)
			)
		);
		$positive = (int) $stats['counts'][5] + (int) $stats['counts'][4];

		$highlights = array(
			'average'        => (float) $stats['average'],
			'total'          => (int) $stats['total'],
			'rated_total'    => (int) $stats['rated_total'],
			'positive_share' => $stats['rated_total'] ? (int) round( ( $positive / $stats['rated_total'] ) * 100 ) : 0,
			'verified_share' => $stats['total'] ? (int) round( ( $verified / $stats['total'] ) * 100 ) : 0,
		);

		self::cache_set_derived( $cache_key, $highlights, $scoped );

		/**
		 * Filters the headline numbers.
		 *
		 * @param array $highlights Highlight values.
		 * @param array $args       Query arguments.
		 */
		return (array) apply_filters( 'tillapr_highlights', $highlights, $args );
	}

	/**
	 * The query dimensions that change an aggregate, for the stats cache key.
	 *
	 * Paging, ordering and the random seed do not change the total, average or
	 * distribution, so leaving them out keeps one cached aggregate per filter
	 * set instead of one per `?tillapr_seed=` value an anonymous visitor invents.
	 *
	 * @param array $args Parsed query arguments.
	 * @return array
	 */
	private static function stats_cache_args( array $args ) {
		$keys  = array( 'status', 'post_status', 'type__in', 'include_replies', 'product_id', 'category', 'rating', 'verified', 'photos', 'search' );
		$keyed = array();

		foreach ( $keys as $key ) {
			$keyed[ $key ] = isset( $args[ $key ] ) ? $args[ $key ] : null;
		}

		/*
		 * Keep an aggregate computed before 1.26.5, when hidden products still
		 * contributed, out of the new cache entry. The flag is derived from
		 * post_status and product_id but the extra key makes the upgrade
		 * boundary explicit and invalidates the old transient once.
		 */
		$keyed['catalog_hidden'] = self::should_exclude_catalog_hidden( $args ) ? 1 : 0;

		return $keyed;
	}

	/**
	 * Sanitise a colour a user typed into a style control.
	 *
	 * Only hex colours are accepted, so nothing can escape the declaration and
	 * an empty value means "use the design default".
	 *
	 * @param mixed $value Raw value.
	 * @return string Hex colour or an empty string.
	 */
	public static function sanitize_style_color( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		$hex = sanitize_hex_color( $value );

		return $hex ? $hex : '';
	}

	/**
	 * Sanitise a pixel size, where 0 or an empty value means "design default".
	 *
	 * @param mixed $value Raw value.
	 * @param int   $min   Smallest allowed value.
	 * @param int   $max   Largest allowed value.
	 * @return int|string Clamped integer, or an empty string.
	 */
	public static function sanitize_px( $value, $min = 1, $max = 200 ) {
		if ( '' === $value || null === $value || 0 === $value || '0' === $value ) {
			return '';
		}

		if ( ! is_numeric( $value ) ) {
			return '';
		}

		return max( (int) $min, min( (int) $max, (int) $value ) );
	}

	/**
	 * The per instance CSS variables for a set of display options.
	 *
	 * @param array $display Display options.
	 * @return string CSS declarations.
	 */
	public static function style_variables( $display ) {
		$display = self::parse_display_args( $display );

		$colors = array(
			'accent_color'      => '--awr-user-accent',
			'bg_color'          => '--awr-user-bg',
			'surface_color'     => '--awr-user-surface',
			'text_color'        => '--awr-user-text',
			'heading_color'     => '--awr-user-heading',
			'line_color'        => '--awr-user-line',
			'star_color'        => '--awr-user-star',
			'muted_color'       => '--awr-user-muted',
			'button_color'      => '--awr-user-button',
			'button_text_color' => '--awr-user-button-text',
			'badge_color'       => '--awr-user-badge',
			'badge_text_color'  => '--awr-user-badge-text',
			'chip_color'        => '--awr-user-chip',
			'chip_text_color'   => '--awr-user-chip-text',
			'overlay_color'     => '--awr-user-overlay',
		);

		$css = '--awr-accent:' . $display['accent'] . ';--awr-cols:' . (int) $display['columns'] . ';';

		foreach ( $colors as $key => $variable ) {
			if ( '' !== $display[ $key ] ) {
				$css .= $variable . ':' . $display[ $key ] . ';';
			}
		}

		$sizes = array(
			'radius'       => '--awr-user-radius',
			'photo_size'   => '--awr-user-photo',
			'photo_height' => '--awr-user-photo-height',
			'avatar_size'  => '--awr-user-avatar',
		);

		foreach ( $sizes as $key => $variable ) {
			if ( '' !== $display[ $key ] ) {
				$css .= $variable . ':' . (int) $display[ $key ] . 'px;';
			}
		}

		$text_scales = array(
			's' => '0.9',
			'm' => '1',
			'l' => '1.15',
		);

		if ( '' !== $display['text_size'] ) {
			$css .= '--awr-user-text-scale:' . $text_scales[ $display['text_size'] ] . ';';
		}

		$spacing_scales = array(
			'compact'     => '0.8',
			'comfortable' => '1',
			'spacious'    => '1.25',
		);

		if ( '' !== $display['spacing'] ) {
			$css .= '--awr-user-space:' . $spacing_scales[ $display['spacing'] ] . ';';
		}

		return $css;
	}

	/**
	 * A seed for a random order. Zero asks for a fresh one.
	 *
	 * @param int $seed Optional seed.
	 * @return int
	 */
	public static function random_seed( $seed = 0 ) {
		$seed = absint( $seed );

		return $seed ? $seed : (int) wp_rand( 1, 999999 );
	}

	/**
	 * Whether any filter narrows the list, so an empty result can explain
	 * itself and offer a way back.
	 *
	 * @param array $args Query arguments.
	 * @return bool
	 */
	public static function has_active_filters( $args ) {
		foreach ( array( 'rating', 'verified', 'photos', 'search', 'category', 'product_id' ) as $key ) {
			if ( ! empty( $args[ $key ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Pick the review that best represents the store: a verified purchase that
	 * has a photo, then a verified one, then the first review given.
	 *
	 * @param WP_Comment[] $reviews Reviews to choose from.
	 * @return WP_Comment|null
	 */
	public static function pick_featured( $reviews ) {
		$best       = null;
		$best_score = -1;

		foreach ( (array) $reviews as $candidate ) {
			if ( ! $candidate instanceof WP_Comment ) {
				continue;
			}

			$score = ( tillapr_is_verified_review( $candidate ) ? 2 : 0 ) + ( tillapr_review_has_images( $candidate ) ? 1 : 0 );

			if ( $score > $best_score ) {
				$best       = $candidate;
				$best_score = $score;
			}
		}

		return $best;
	}

	/**
	 * Product categories that have reviews.
	 *
	 * Used for the category chips. One cached query, restricted by the same
	 * product filter as the list when one is set. The public (unscoped) scope
	 * joins wp_posts and keeps only published products, matching the list
	 * query's `post_status => publish`; otherwise a category whose only
	 * reviews sit on a draft or private product renders a chip that leads to
	 * an empty list. An explicit product_id is an intentional single-product
	 * view and is left unscoped by post status, as before.
	 *
	 * @param array $args Query arguments.
	 * @return array<int, array{term_id: int, name: string, slug: string, count: int}>
	 */
	public static function get_categories( $args = array() ) {
		global $wpdb;

		$args           = self::parse_args( $args );
		$post_ids       = self::resolve_post_ids( $args );
		$scoped         = is_array( $post_ids );
		$catalog_hidden = self::should_exclude_catalog_hidden( $args );
		$cache_key      = 'tillapr_categories_' . md5( wp_json_encode( $post_ids ) . '|' . self::comment_version() . '|' . self::term_version() . '|' . ( $catalog_hidden ? 'public' : 'all' ) );
		$cached         = self::cache_get_derived( $cache_key, $scoped );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		/*
		 * Every branch counts only approved reviews of published products, so
		 * a category count never reveals reviews on a draft, private or
		 * trashed product — including when the request names product IDs.
		 * Every value is bound: one placeholder per comment type and per
		 * product ID, built below, with the arguments in SQL order.
		 */
		$types    = array_merge( self::REVIEW_COMMENT_TYPES, array( '' ) );
		$type_ph  = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$bindings = $types;
		$restrict = '';

		if ( is_array( $post_ids ) ) {
			if ( ! $post_ids ) {
				return array();
			}

			$post_ids  = array_map( 'absint', $post_ids );
			$restrict .= ' AND c.comment_post_ID IN ( ' . implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) ) . ' )';
			$bindings  = array_merge( $bindings, $post_ids );
		}

		if ( $catalog_hidden ) {
			$restrict  .= ' AND NOT EXISTS ( SELECT 1 FROM ' . $wpdb->term_relationships . ' AS tillapr_vtr'
				. ' INNER JOIN ' . $wpdb->term_taxonomy . ' AS tillapr_vtt ON tillapr_vtt.term_taxonomy_id = tillapr_vtr.term_taxonomy_id AND tillapr_vtt.taxonomy = %s'
				. ' INNER JOIN ' . $wpdb->terms . ' AS tillapr_vt ON tillapr_vt.term_id = tillapr_vtt.term_id'
				. ' WHERE tillapr_vtr.object_id = c.comment_post_ID AND tillapr_vt.slug = %s )';
			$bindings[] = self::PRODUCT_VISIBILITY_TAXONOMY;
			$bindings[] = self::CATALOG_HIDDEN_TERM;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $type_ph and $restrict are runs of placeholders and literal SQL built above from this class's constants; every value is bound by prepare(). The result is cached below.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, COUNT( DISTINCT c.comment_ID ) AS review_count
				FROM {$wpdb->comments} AS c
				INNER JOIN {$wpdb->posts} AS p ON p.ID = c.comment_post_ID
				INNER JOIN {$wpdb->term_relationships} AS tr ON tr.object_id = c.comment_post_ID
				INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_cat'
				INNER JOIN {$wpdb->terms} AS t ON t.term_id = tt.term_id
				WHERE c.comment_approved = '1' AND c.comment_type IN ( {$type_ph} )
				AND p.post_type = 'product' AND p.post_status = 'publish'{$restrict}
				GROUP BY t.term_id, t.name, t.slug
				ORDER BY review_count DESC, t.name ASC",
				$bindings
			),
			ARRAY_A
		);
		// phpcs:enable

		$categories = array();

		foreach ( (array) $rows as $row ) {
			$categories[] = array(
				'term_id' => (int) $row['term_id'],
				'name'    => (string) $row['name'],
				'slug'    => (string) $row['slug'],
				'count'   => (int) $row['review_count'],
			);
		}

		self::cache_set_derived( $cache_key, $categories, $scoped );

		return $categories;
	}

	/**
	 * Review counts per status for the admin summary cards.
	 *
	 * With no arguments this is the store-wide total per status. The admin
	 * screen passes its active search and non-status filters so the cards
	 * answer "how many would this status tab show with the filters I have
	 * set?" instead of advertising six approved reviews above a search that
	 * matches none. The status dimension itself is overridden per count, so
	 * the tab you are on does not skew the other tabs.
	 *
	 * @param array $args Filter arguments to scope the counts to.
	 * @return array<string, int>
	 */
	public static function get_status_counts( $args = array() ) {
		$args           = self::parse_args( $args );
		$args['status'] = 'all';
		$scoped         = self::stats_is_scoped( $args );
		$cache_key      = 'tillapr_status_counts_' . md5( wp_json_encode( self::stats_cache_args( $args ) ) . '|' . self::comment_version() );
		$cached         = self::cache_get_derived( $cache_key, $scoped );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$counts = array();

		foreach ( self::REVIEW_STATUSES as $status ) {
			$status_args                = $args;
			$status_args['status']      = $status;
			$status_args['post_status'] = 'any';
			$status_args['per_page']    = 1;
			$query_args                 = self::build_query_args( $status_args );

			$query_args['count']                     = true;
			$query_args['no_found_rows']             = true;
			$query_args['update_comment_meta_cache'] = false;
			$query_args['update_comment_post_cache'] = false;

			$counts[ $status ] = (int) get_comments( $query_args );
		}

		self::cache_set_derived( $cache_key, $counts, $scoped );

		return $counts;
	}

	/**
	 * Resolve the product restriction for the current arguments.
	 *
	 * @param array $args Parsed arguments.
	 * @return int[]|null Null when no product restriction applies.
	 */
	private static function resolve_post_ids( array $args ) {
		return ! empty( $args['product_id'] ) ? $args['product_id'] : null;
	}

	/**
	 * Normalise a category argument into a term filter for the comment JOIN.
	 *
	 * @param string $category Comma separated slugs or IDs.
	 * @return array{field: string, terms: int[]|string[]}|null Null when no category applies.
	 */
	private static function category_filter_arg( $category ) {
		$terms = array_filter( array_map( 'trim', explode( ',', (string) $category ) ) );

		if ( ! $terms ) {
			return null;
		}

		$numeric_terms = true;

		foreach ( $terms as $term ) {
			if ( ! is_numeric( $term ) ) {
				$numeric_terms = false;
				break;
			}
		}

		if ( $numeric_terms ) {
			return array(
				'field' => 'term_id',
				'terms' => array_values( array_unique( array_map( 'intval', $terms ) ) ),
			);
		}

		return array(
			'field' => 'slug',
			'terms' => array_values( array_unique( array_map( 'sanitize_title', $terms ) ) ),
		);
	}

	/**
	 * Apply the plugin's category filter and seeded random order to a comment query.
	 *
	 * Hooked to `comments_clauses`. The category becomes an EXISTS subquery
	 * against the product_cat taxonomy, exactly as get_categories() does, so
	 * the query is paged by the database instead of pre-materialising every
	 * product ID in the category. The seeded random order is a rotation applied
	 * by get_reviews() as a primary-key OFFSET; the ORDER BY here is the
	 * primary key itself, so the plan stays index-ordered and never filesorts
	 * the comments table.
	 *
	 * @param string[]         $clauses Query clauses.
	 * @param WP_Comment_Query $query   Comment query instance.
	 * @return string[]
	 */
	public static function filter_comments_clauses( $clauses, $query ) {
		global $wpdb;

		if ( ! $query instanceof WP_Comment_Query ) {
			return $clauses;
		}

		if ( ! empty( $query->query_vars['tillapr_category_filter'] ) ) {
			$filter = $query->query_vars['tillapr_category_filter'];
			$field  = ( isset( $filter['field'] ) && 'term_id' === $filter['field'] ) ? 'term_id' : 'slug';
			$terms  = isset( $filter['terms'] ) ? (array) $filter['terms'] : array();

			$subquery = '';

			if ( $terms ) {
				// One placeholder per term, so every value is bound by prepare().
				$placeholder = ( 'term_id' === $field ) ? '%d' : '%s';
				$column      = ( 'term_id' === $field ) ? 'tillapr_tt.term_id' : 'tillapr_t.slug';
				$terms       = ( 'term_id' === $field ) ? array_map( 'absint', $terms ) : array_map( 'strval', $terms );
				$list        = implode( ', ', array_fill( 0, count( $terms ), $placeholder ) );

				/*
				 * An EXISTS semi-join avoids the row multiplication a plain
				 * JOIN would cause when a product sits in two matching
				 * categories, and it keeps COUNT(*) exact without a GROUP BY.
				 * $column is one of two literals above and $list is a run of
				 * placeholders; the taxonomy and every term are bound values.
				 */
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- See comment above.
				$subquery = $wpdb->prepare(
					"EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} AS tillapr_tr"
					. " INNER JOIN {$wpdb->term_taxonomy} AS tillapr_tt ON tillapr_tt.term_taxonomy_id = tillapr_tr.term_taxonomy_id AND tillapr_tt.taxonomy = %s"
					. " INNER JOIN {$wpdb->terms} AS tillapr_t ON tillapr_t.term_id = tillapr_tt.term_id"
					. " WHERE tillapr_tr.object_id = {$wpdb->comments}.comment_post_ID AND {$column} IN ( {$list} ) )",
					array_merge( array( 'product_cat' ), $terms )
				);
				// phpcs:enable
			}

			if ( '' !== $subquery ) {
				$existing_where   = isset( $clauses['where'] ) ? (string) $clauses['where'] : '';
				$clauses['where'] = ( '' !== $existing_where ) ? $existing_where . ' AND ' . $subquery : $subquery;
			}
		}

		if ( ! empty( $query->query_vars['tillapr_catalog_hidden'] ) ) {
			$visibility_where = self::catalog_hidden_where( $wpdb->comments . '.comment_post_ID' );

			if ( '' !== $visibility_where ) {
				$existing_where   = isset( $clauses['where'] ) ? (string) $clauses['where'] : '';
				$clauses['where'] = ( '' !== $existing_where ) ? $existing_where . ' AND ' . $visibility_where : $visibility_where;
			}
		}

		if ( ! empty( $query->query_vars['tillapr_random'] ) && empty( $query->query_vars['count'] ) ) {
			/*
			 * get_reviews() turns the seed into the LIMIT/OFFSET start of a
			 * rotation; the sort itself is the primary key, which the
			 * comments table has an index for. Ordering by a MOD() expression
			 * forced a filesort of every matching row.
			 */
			$clauses['orderby'] = $wpdb->comments . '.comment_ID ASC';
		}

		return $clauses;
	}
}
