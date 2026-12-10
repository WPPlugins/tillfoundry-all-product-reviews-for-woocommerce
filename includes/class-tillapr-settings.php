<?php
/**
 * Plugin settings: the default review page design and layout.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and stores the review page settings.
 *
 * Settings provide the defaults for every shortcode attribute, so a store owner
 * can pick a design once and keep using plain `[all_reviews]`, while individual
 * shortcodes can still override anything.
 */
class TILLAPR_Settings {

	/**
	 * Option name holding every setting.
	 *
	 * @var string
	 */
	const OPTION = 'tillapr_settings';

	/**
	 * Available review page layouts.
	 *
	 * The list is ordered the way it appears in the admin picker.
	 *
	 * @return array<string, array{label: string, description: string, columns: bool}>
	 */
	public static function layouts() {
		return array(
			'testimonials'     => array(
				'label'       => __( 'Testimonials', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'description' => __( 'A full testimonials page: a hero with the section intro, a row of highlight stats, review cards in a grid with avatars, stars, the customer name and the product, and a closing quote band.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'columns'     => true,
			),
			'customer-stories' => array(
				'label'       => __( 'Customer Stories', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'description' => __( 'Warm paper design: a two column hero with a photo and a floating quote, a dark band of real numbers, one featured story, quote first cards and a gallery of customer photos with captions.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'columns'     => true,
			),
			'journal'          => array(
				'label'       => __( 'Journal', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'description' => __( 'Long form magazine layout: a dispatcher masthead, one featured story with a drop cap, a wax seal and a pull quote, then a grid of editorial notes. Best when your reviews are long and worth reading.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'columns'     => true,
			),
			'lookbook'         => array(
				'label'       => __( 'Lookbook', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'description' => __( 'A dark visual wall of customer photos, each tagged with the product and a Shop button. Best when most of your reviews come with pictures.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'columns'     => true,
			),
			'stories'          => array(
				'label'       => __( 'Stories', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'description' => __( 'Warm editorial design: a serif hero with a badge and a stat strip, a sticky bar of product category chips, cream review cards with customer photos, a photo gallery of customer images and a dark closing band.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'columns'     => true,
			),
			'list'             => array(
				'label'       => __( 'List', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'description' => __( 'Classic single column list with the largest amount of detail per review. The safest choice for any number of reviews.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'columns'     => false,
			),
		);
	}

	/**
	 * Layout slugs.
	 *
	 * @return string[]
	 */
	public static function layout_slugs() {
		return array_keys( self::layouts() );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'layout'            => 'list',
			'columns'           => 3,
			'accent'            => '#2c6ecb',
			'per_page'          => 10,
			'pagination'        => 'numbers',
			'show_summary'      => 'yes',
			'show_filters'      => 'yes',
			'show_search'       => 'no',
			'show_photo_filter' => 'no',
			'show_product'      => 'yes',
			'show_avatar'       => 'yes',
			'show_date'         => 'yes',
		);
	}

	/**
	 * Every setting, with defaults filled in.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		/**
		 * Filters the plugin settings.
		 *
		 * @param array $settings Settings with defaults applied.
		 */
		return (array) apply_filters( 'tillapr_settings', wp_parse_args( $saved, self::defaults() ) );
	}

	/**
	 * A single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Value when the key is unknown.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$settings = self::all();

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Validate a layout slug.
	 *
	 * @param mixed $layout Raw layout.
	 * @return string A known layout slug, defaulting to "list".
	 */
	public static function sanitize_layout( $layout ) {
		$layout = is_string( $layout ) ? sanitize_key( $layout ) : '';

		return in_array( $layout, self::layout_slugs(), true ) ? $layout : 'list';
	}

	/**
	 * Reduce posted input to the known settings fields, each a sanitised string.
	 *
	 * Unknown keys are dropped and nested arrays are refused, so neither the
	 * sanitizer nor the `tillapr_sanitize_settings` filter ever sees a field
	 * this screen does not post. `accent_hex` is the text box paired with the
	 * colour picker.
	 *
	 * @param mixed $input Posted input, already unslashed.
	 * @return array<string, string>
	 */
	public static function sanitize_input( $input ) {
		$input = is_array( $input ) ? $input : array();
		$known = array_merge( array_keys( self::defaults() ), array( 'accent_hex' ) );
		$clean = array();

		foreach ( $known as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			// A field that was posted but is not a scalar is kept as present and
			// empty, so a flag sent as an array reads as "off", not as absent.
			$clean[ $key ] = is_scalar( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
		}

		return $clean;
	}

	/**
	 * Validate a full settings array, as posted from the settings screen.
	 *
	 * @param mixed $input Raw input.
	 * @return array Complete, sanitised settings.
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = self::sanitize_input( $input );
		$clean    = array();

		$clean['layout']  = self::sanitize_layout( isset( $input['layout'] ) ? $input['layout'] : '' );
		$clean['columns'] = min( 4, max( 2, isset( $input['columns'] ) ? (int) $input['columns'] : $defaults['columns'] ) );
		$clean['accent']  = self::sanitize_color( isset( $input['accent'] ) ? $input['accent'] : '' );

		$clean['per_page'] = min( 200, max( 1, isset( $input['per_page'] ) ? (int) $input['per_page'] : $defaults['per_page'] ) );

		$pagination          = isset( $input['pagination'] ) ? sanitize_key( $input['pagination'] ) : '';
		$clean['pagination'] = in_array( $pagination, array( 'numbers', 'loadmore', 'none' ), true ) ? $pagination : $defaults['pagination'];

		$flags = array( 'show_summary', 'show_filters', 'show_search', 'show_photo_filter', 'show_product', 'show_avatar', 'show_date' );

		foreach ( $flags as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$clean[ $flag ] = ( ! empty( $input[ $flag ] ) && 'yes' === $input[ $flag ] ) ? 'yes' : 'no';
			} else {
				// An absent flag is not an explicit "off": keep the documented default.
				$clean[ $flag ] = isset( $defaults[ $flag ] ) ? $defaults[ $flag ] : 'no';
			}
		}

		/**
		 * Filters the sanitised settings before they are saved.
		 *
		 * @param array $clean Sanitised settings.
		 * @param array $input Posted input, reduced to the known fields and sanitised.
		 */
		return (array) apply_filters( 'tillapr_sanitize_settings', $clean, $input );
	}

	/**
	 * Validate a hex colour.
	 *
	 * @param mixed $color Raw colour.
	 * @return string Hex colour, or the default when invalid.
	 */
	public static function sanitize_color( $color ) {
		$color = is_string( $color ) ? trim( $color ) : '';
		$hex   = sanitize_hex_color( $color );

		return $hex ? $hex : self::defaults()['accent'];
	}

	/**
	 * Persist settings.
	 *
	 * @param array $input Raw settings.
	 * @return array The stored settings.
	 */
	public static function save( array $input ) {
		$clean = self::sanitize( $input );
		update_option( self::OPTION, $clean, false );

		return $clean;
	}
}
