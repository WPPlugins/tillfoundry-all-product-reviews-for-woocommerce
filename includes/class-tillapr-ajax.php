<?php
/**
 * AJAX endpoints.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles the "load more" request used by the front-end list.
 */
class TILLAPR_Ajax {

	/**
	 * AJAX action name.
	 *
	 * @var string
	 */
	const ACTION = 'tillapr_load_more';

	/**
	 * Nonce action name.
	 *
	 * @var string
	 */
	const NONCE = 'tillapr_load_more';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'load_more' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'load_more' ) );
	}

	/**
	 * Return the next page of reviews as markup.
	 *
	 * @return void
	 */
	public static function load_more() {
		check_ajax_referer( self::NONCE, 'nonce' );

		// The nonce is verified above; the fields are read here, once, and passed
		// to the helpers as values so no helper touches the superglobals.
		$raw_args = isset( $_POST['args'] ) && is_string( $_POST['args'] ) ? sanitize_textarea_field( wp_unslash( $_POST['args'] ) ) : '';
		$page     = isset( $_POST['page'] ) && is_string( $_POST['page'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['page'] ) ) : 1;
		$posted   = array();

		foreach ( array( 'show_product', 'show_avatar', 'show_date', 'show_rating', 'show_content', 'show_photos', 'show_verified', 'show_permalink', 'layout' ) as $field ) {
			if ( isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ) {
				$posted[ $field ] = sanitize_key( wp_unslash( $_POST[ $field ] ) );
			}
		}

		if ( isset( $_POST['columns'] ) && is_string( $_POST['columns'] ) ) {
			$posted['columns'] = sanitize_text_field( wp_unslash( $_POST['columns'] ) );
		}

		$args    = self::prepare_args( $raw_args, $page );
		$display = self::prepare_display( $posted );
		$result  = TILLAPR_Reviews::get_reviews( $args );

		$html = TILLAPR_Template::get(
			'list-items',
			array(
				'reviews' => $result['reviews'],
				'query'   => $args,
				'display' => $display,
			)
		);

		/*
		 * This response is its own output boundary: the item templates escape
		 * each dynamic value at its sink and list-items.php no longer sanitises
		 * per fragment, so one allowlist pass here covers the page being
		 * appended. The shortcode path gets the same single pass in
		 * TILLAPR_Shortcode::output().
		 */
		$html = wp_kses( $html, tillapr_allowed_html() );

		wp_send_json_success(
			array(
				'html'     => $html,
				'page'     => (int) $result['page'],
				'total'    => (int) $result['total'],
				'per_page' => (int) $result['per_page'],
				'has_more' => $result['page'] < $result['pages'],
			)
		);
	}

	/**
	 * Sanitise the posted query arguments.
	 *
	 * Visitors may only ever see approved reviews of published products, so the
	 * status and product status are forced here no matter what the request asks
	 * for.
	 *
	 * @param string $raw  The posted args JSON, already unslashed and sanitised by the caller.
	 * @param int    $page Requested page number.
	 * @return array
	 */
	public static function prepare_args( $raw = '', $page = 1 ) {
		/*
		 * The args blob is JSON the page printed. It is sanitised as a string
		 * when the handler reads it, capped in size before it is decoded, and every
		 * decoded value is sanitised again — json_decode() only parses, it
		 * cleans nothing — before parse_args() validates each field against
		 * its allowed values.
		 */
		$raw = is_string( $raw ) ? $raw : '';

		if ( strlen( $raw ) > 20000 ) {
			$raw = '';
		}

		$args = '' !== $raw ? json_decode( $raw, true ) : array();
		$args = is_array( $args ) ? map_deep( $args, array( __CLASS__, 'sanitize_arg' ) ) : array();

		$args         = TILLAPR_Reviews::parse_args( $args );
		$args['page'] = min( 10000, max( 1, (int) $page ) );

		/*
		 * The posted args blob is attacker-controlled even though the request
		 * is nonce-checked: the nonce is printed into every page that renders
		 * the shortcode, so any logged-out visitor holds one. Cap the page
		 * size at the site's configured value for callers who cannot moderate
		 * comments, so a forged per_page cannot turn a single public request
		 * into a 200-row query with media priming.
		 */
		if ( ! current_user_can( TILLAPR_Admin::CAPABILITY ) ) {
			$args['per_page'] = min( (int) $args['per_page'], TILLAPR_Reviews::public_per_page_limit() );
		}

		/*
		 * Bound the other request-sized inputs too. per_page was capped but
		 * product_id, category and search reached the query unchanged: a
		 * forged 1 MB args blob could ask for a 100,000-element IN list, and
		 * page=1000000000 asked MySQL for a huge OFFSET. These limits keep a
		 * single public request's query work proportional to a normal page.
		 * They truncate rather than reject so a legitimate client with an
		 * unusually long filter still gets a usable page.
		 */
		$args['product_id'] = array_slice( array_values( (array) $args['product_id'] ), 0, 200 );

		if ( '' !== (string) $args['category'] ) {
			$categories = array_filter(
				array_map( 'trim', explode( ',', (string) $args['category'] ) ),
				static function ( $category ) {
					return '' !== $category;
				}
			);

			$args['category'] = implode( ',', array_slice( array_values( $categories ), 0, 50 ) );
		}

		if ( '' !== (string) $args['search'] ) {
			$args['search'] = function_exists( 'mb_substr' )
				? mb_substr( (string) $args['search'], 0, 200 )
				: substr( (string) $args['search'], 0, 200 );
		}

		$args['status']      = 'approve';
		$args['post_status'] = 'publish';

		// Never repeat a page: an out of range page simply returns no markup.
		$args['clamp_page'] = false;

		return $args;
	}

	/**
	 * Sanitise one decoded value of the args blob.
	 *
	 * Scalars only: integers and booleans keep their type for parse_args(),
	 * strings go through sanitize_text_field(), anything else is dropped.
	 *
	 * @param mixed $value Decoded value.
	 * @return int|float|bool|string
	 */
	public static function sanitize_arg( $value ) {
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
			return $value;
		}

		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	/**
	 * Sanitise the posted display options.
	 *
	 * @param array $posted Display fields the handler read after the nonce check,
	 *                      each already passed through sanitize_key() or
	 *                      sanitize_text_field().
	 * @return array
	 */
	public static function prepare_display( $posted = array() ) {
		$display = TILLAPR_Reviews::display_defaults();
		$posted  = is_array( $posted ) ? $posted : array();

		// Every per-review display flag the initial render honours must survive
		// "load more"; otherwise a shortcode that hides a part renders it again
		// on the appended page. List/detail flags are whitelisted to yes/no.
		foreach ( array( 'show_product', 'show_avatar', 'show_date', 'show_rating', 'show_content', 'show_photos', 'show_verified', 'show_permalink' ) as $option ) {
			if ( isset( $posted[ $option ] ) && is_string( $posted[ $option ] ) ) {
				$display[ $option ] = 'yes' === sanitize_key( $posted[ $option ] ) ? 'yes' : 'no';
			}
		}

		// The appended items must use the same design as the initial render.
		if ( isset( $posted['layout'] ) && is_string( $posted['layout'] ) ) {
			$display['layout'] = sanitize_key( $posted['layout'] );
		}

		if ( isset( $posted['columns'] ) ) {
			$display['columns'] = (int) $posted['columns'];
		}

		return TILLAPR_Reviews::parse_display_args( $display );
	}
}
