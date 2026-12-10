<?php
/**
 * Public helper functions and template tags.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Build the star rating markup for a rating value.
 *
 * Uses self-contained CSS stars so the markup renders correctly even when the
 * WooCommerce stylesheets are not loaded on the current page.
 *
 * @param float $rating Rating value (0-5). Decimals are supported.
 * @param int   $count  Optional number of ratings, used in the accessible label.
 * @return string
 */
function tillapr_get_star_html( $rating, $count = 0 ) {
	$rating = (float) $rating;

	if ( $rating <= 0 ) {
		return '';
	}

	$percent = max( 0, min( 100, ( $rating / 5 ) * 100 ) );
	$label   = sprintf(
		/* translators: %s: rating value. */
		__( 'Rated %s out of 5', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		number_format_i18n( $rating, 2 )
	);

	if ( $count ) {
		$label = sprintf(
			/* translators: 1: rating value, 2: number of ratings. */
			_n( 'Rated %1$s out of 5 based on %2$s rating', 'Rated %1$s out of 5 based on %2$s ratings', $count, 'tillfoundry-all-product-reviews-for-woocommerce' ),
			number_format_i18n( $rating, 2 ),
			number_format_i18n( $count )
		);
	}

	/*
	 * The rating label lives once, on the visual element's role="img". A second
	 * .screen-reader-text copy used to follow it, which made every star rating
	 * announce twice ("Rated 4.5 out of 5 ... Rated 4.5 out of 5") in NVDA and
	 * JAWS. role="img" with aria-label is the WordPress/WooCommerce pattern and
	 * is announced consistently, so the duplicate text node is not needed.
	 */
	$html  = '<span class="awr-stars" role="img" aria-label="' . esc_attr( $label ) . '">';
	$html .= '<span class="awr-stars__fill" style="width:' . esc_attr( (string) $percent ) . '%"></span>';
	$html .= '</span>';

	/**
	 * Filters the generated star markup.
	 *
	 * @param string $html   Star markup.
	 * @param float  $rating Rating value.
	 * @param int    $count  Number of ratings.
	 */
	$html = (string) apply_filters( 'tillapr_star_html', $html, $rating, $count );

	return wp_kses(
		$html,
		array(
			'span' => array(
				'class'      => true,
				'role'       => true,
				'aria-label' => true,
				'style'      => true,
			),
		),
		array( 'span' )
	);
}

/**
 * Avatar markup for a review.
 *
 * WordPress stopped adding a loading attribute to avatars, so a page of reviews
 * would request every gravatar eagerly. Reviews sit below the fold, so this
 * defaults to lazy loading and only opts into priority when asked.
 *
 * @param WP_Comment $comment  Review.
 * @param int        $size     Avatar size in pixels.
 * @param bool       $priority Whether the avatar is above the fold.
 * @return string Avatar HTML, or an empty string.
 */
function tillapr_get_review_avatar( $comment, $size = 96, $priority = false ) {
	$avatar = get_avatar(
		$comment,
		$size,
		'',
		'',
		array(
			'loading'       => $priority ? 'eager' : 'lazy',
			'decoding'      => 'async',
			'fetchpriority' => $priority ? 'high' : 'low',
			'extra_attr'    => 'class="awr-avatar"',
		)
	);

	if ( ! $avatar ) {
		return '';
	}

	// Older WordPress versions ignore the loading argument, so make sure the
	// attribute is present either way.
	if ( false === strpos( $avatar, 'loading=' ) ) {
		$inject = $priority
			? 'loading="eager" decoding="async" fetchpriority="high" '
			: 'loading="lazy" decoding="async" ';

		$avatar = str_replace( '<img ', '<img ' . $inject, $avatar );
	}

	$avatar_allowed_html = array(
		'img' => array(
			'alt'           => true,
			'src'           => true,
			'srcset'        => true,
			'class'         => true,
			'height'        => true,
			'width'         => true,
			'loading'       => true,
			'decoding'      => true,
			'fetchpriority' => true,
			'sizes'         => true,
		),
	);

	return wp_kses( $avatar, $avatar_allowed_html );
}

/**
 * Allowlist for the fixed inline SVG icons.
 *
 * @return array<string, array<string, bool>>
 */
function tillapr_svg_allowed_html() {
	return array(
		'svg'     => array(
			'xmlns'           => true,
			'viewBox'         => true,
			'viewbox'         => true,
			'width'           => true,
			'height'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'class'           => true,
			'aria-hidden'     => true,
			'focusable'       => true,
		),
		'path'    => array(
			'd'               => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'class'           => true,
		),
		'circle'  => array(
			'cx'           => true,
			'cy'           => true,
			'r'            => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
		),
		'rect'    => array(
			'x'      => true,
			'y'      => true,
			'width'  => true,
			'height' => true,
			'rx'     => true,
			'fill'   => true,
		),
		'line'    => array(
			'x1'             => true,
			'x2'             => true,
			'y1'             => true,
			'y2'             => true,
			'stroke'         => true,
			'stroke-width'   => true,
			'stroke-linecap' => true,
		),
		'polygon' => array(
			'points' => true,
			'fill'   => true,
		),
	);
}

/**
 * Allowlist for escaping rendered plugin markup at the point of output.
 *
 * The review templates escape every dynamic value where it is placed. Markup
 * built from several partials is sanitised once at the response boundary with
 * this list rather than per fragment: TILLAPR_Shortcode::output() for the
 * shortcode and blocks, and TILLAPR_Ajax::load_more() for an appended page.
 * Star rows and other small fragments that are echoed directly still pass
 * through wp_kses() with this list.
 *
 * `wp_kses_allowed_html( 'post' )` omits the form controls the filter bar and
 * the review form emit and knows nothing about the plugin's inline SVG icons,
 * so those are merged in. `onerror` is allowed on `<img>` because the templates
 * use a literal broken-image fallback; it is trusted, hard-coded markup, while
 * content arriving through a filter is still sanitized by the shortcode and
 * block allowlists, which do not allow event handlers.
 *
 * @return array<string, array<string, bool>>
 */
function tillapr_allowed_html() {
	/*
	 * The merged allowlist costs ~0.12-0.15 ms to rebuild, and a 200-review
	 * render asked for it more than a thousand times. Build it once per request:
	 * the merge is deterministic and the `tillapr_allowed_html` filter is
	 * documented as a filtering seam for the whole request, not a per-call
	 * switch.
	 */
	static $cached = null;

	if ( null !== $cached ) {
		return $cached;
	}

	$allowed = wp_kses_allowed_html( 'post' );

	foreach ( tillapr_svg_allowed_html() as $tag => $attributes ) {
		$allowed[ $tag ] = isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] )
			? array_merge( $allowed[ $tag ], $attributes )
			: $attributes;
	}

	$form_controls = array(
		'form'     => array(
			'action'         => true,
			'method'         => true,
			'enctype'        => true,
			'name'           => true,
			'target'         => true,
			'accept'         => true,
			'accept-charset' => true,
			'novalidate'     => true,
		),
		'input'    => array(
			'type'             => true,
			'name'             => true,
			'value'            => true,
			'accept'           => true,
			'multiple'         => true,
			'required'         => true,
			'placeholder'      => true,
			'autocomplete'     => true,
			'checked'          => true,
			'min'              => true,
			'max'              => true,
			'step'             => true,
			'size'             => true,
			'aria-describedby' => true,
		),
		'select'   => array(
			'name'     => true,
			'value'    => true,
			'multiple' => true,
		),
		'option'   => array(
			'value'    => true,
			'selected' => true,
			'label'    => true,
			'disabled' => true,
		),
		'optgroup' => array(
			'label' => true,
		),
		'textarea' => array(
			'name'        => true,
			'rows'        => true,
			'cols'        => true,
			'required'    => true,
			'placeholder' => true,
			'maxlength'   => true,
		),
		'label'    => array(
			'for' => true,
		),
		'button'   => array(
			'type'     => true,
			'name'     => true,
			'value'    => true,
			'disabled' => true,
		),
	);

	foreach ( $form_controls as $tag => $attributes ) {
		$allowed[ $tag ] = isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] )
			? array_merge( $allowed[ $tag ], $attributes )
			: $attributes;
	}

	$allowed['img']['loading']       = true;
	$allowed['img']['decoding']      = true;
	$allowed['img']['fetchpriority'] = true;
	$allowed['img']['srcset']        = true;
	$allowed['img']['sizes']         = true;
	$allowed['img']['onerror']       = true;

	/*
	 * kses supports `data-*` as a wildcard but not `aria-*`, so the accessible
	 * attributes the templates emit are listed explicitly for every tag. The
	 * presentation attributes are repeated here too, so the tags added above
	 * (SVG shapes, form controls) keep the same class, id, style and role
	 * support the core post allowlist gives its own tags.
	 */
	$global_attributes = array(
		'class'            => true,
		'id'               => true,
		'style'            => true,
		'role'             => true,
		'tabindex'         => true,
		'data-*'           => true,
		'aria-busy'        => true,
		'aria-controls'    => true,
		'aria-current'     => true,
		'aria-describedby' => true,
		'aria-disabled'    => true,
		'aria-expanded'    => true,
		'aria-haspopup'    => true,
		'aria-hidden'      => true,
		'aria-label'       => true,
		'aria-labelledby'  => true,
		'aria-live'        => true,
		'aria-modal'       => true,
		'aria-sort'        => true,
	);

	foreach ( $allowed as $tag => $attributes ) {
		$allowed[ $tag ] = array_merge( (array) $attributes, $global_attributes );
	}

	/**
	 * Filters the allowlist used to escape rendered template markup.
	 *
	 * @param array<string, array<string, bool>> $allowed Allowed tags and attributes.
	 */
	$cached = (array) apply_filters( 'tillapr_allowed_html', $allowed );

	return $cached;
}

/**
 * Build an attribute string from a map.
 *
 * @param array $attributes Attribute name to value.
 * @return string Escaped attributes, leading space included.
 */
function tillapr_attrs( array $attributes ) {
	$out = '';

	foreach ( $attributes as $name => $value ) {
		if ( null === $value || '' === $value || false === $value ) {
			continue;
		}

		if ( true === $value ) {
			$out .= ' ' . esc_attr( $name );
			continue;
		}

		$out .= ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
	}

	return $out;
}

/**
 * Loading attributes for a review photo.
 *
 * Above-the-fold images are fetched eagerly with a high priority; everything
 * else lazy loads and decodes off the main thread. Attachments also get a
 * srcset plus width and height, so the browser downloads a small file for a
 * small slot and reserves the right box before the bytes arrive.
 *
 * @param array  $item     Normalised media item.
 * @param string $size     Image size to use.
 * @param bool   $priority Whether this image is above the fold.
 * @param string $sizes    Sizes attribute for the srcset.
 * @return array
 */
function tillapr_review_image_attrs( $item, $size = 'thumbnail', $priority = false, $sizes = '(max-width: 600px) 22vw, 130px' ) {
	$attributes = array(
		'loading'  => $priority ? 'eager' : 'lazy',
		'decoding' => 'async',
	);

	if ( $priority ) {
		$attributes['fetchpriority'] = 'high';
	}

	$id = isset( $item['id'] ) ? (int) $item['id'] : 0;

	if ( $id <= 0 ) {
		return $attributes;
	}

	$srcset = wp_get_attachment_image_srcset( $id, $size );

	if ( $srcset ) {
		$attributes['srcset'] = $srcset;
		$attributes['sizes']  = $sizes;
	}

	$src = wp_get_attachment_image_src( $id, $size );

	if ( is_array( $src ) && ! empty( $src[1] ) && ! empty( $src[2] ) ) {
		$attributes['width']  = (int) $src[1];
		$attributes['height'] = (int) $src[2];
	}

	return $attributes;
}

/**
 * Split review text into a pull quote and the rest.
 *
 * Editorial designs pull the opening sentence out as a headline. This only does
 * that when the review has more than one sentence and the first one is a
 * sensible length, so nothing is ever truncated and no text is invented.
 *
 * @param string $text       Review text.
 * @param int    $max_length Longest acceptable pull quote.
 * @return array{0: string, 1: string} Pull quote and remaining text.
 */
function tillapr_split_review_lead( $text, $max_length = 110 ) {
	$text = trim( wp_strip_all_tags( (string) $text ) );

	if ( '' === $text ) {
		return array( '', '' );
	}

	$sentences = preg_split( '/(?<=[.!?])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );

	if ( ! is_array( $sentences ) || count( $sentences ) < 2 ) {
		return array( '', $text );
	}

	$lead = trim( $sentences[0] );

	if ( mb_strlen( $lead ) < 20 || mb_strlen( $lead ) > $max_length ) {
		return array( '', $text );
	}

	return array( $lead, trim( implode( ' ', array_slice( $sentences, 1 ) ) ) );
}

/**
 * Formatted price of a product, without markup.
 *
 * @param int $product_id Product ID.
 * @return string
 */
function tillapr_get_product_price_label( $product_id ) {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return '';
	}

	$product = wc_get_product( $product_id );

	if ( ! $product || '' === (string) $product->get_price() ) {
		return '';
	}

	/*
	 * wc_price() emits the currency symbol as an HTML entity (&#36;). The label
	 * is plain text printed with esc_html(), so the entity would be escaped a
	 * second time and the customer would read "&#36;19.99".
	 */
	return html_entity_decode( wp_strip_all_tags( wc_price( (float) $product->get_price() ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Inline outline icons used by the stat row and the closing quote.
 *
 * Drawn with SVG so the plugin never depends on an icon font being loaded.
 *
 * @param string $name Icon name.
 * @return string Inline SVG, or an empty string for an unknown name.
 */
function tillapr_get_icon( $name ) {
	$paths = array(
		'star'        => '<path d="M12 3l2.7 5.5 6.1.9-4.4 4.3 1 6-5.4-2.9-5.4 2.9 1-6L3.2 9.4l6.1-.9L12 3z"/>',
		'users'       => '<path d="M16 20v-1.5A3.5 3.5 0 0012.5 15h-5A3.5 3.5 0 004 18.5V20"/><circle cx="10" cy="8" r="3.2"/><path d="M20 20v-1.5a3.5 3.5 0 00-2.6-3.4M15.5 5.2a3.2 3.2 0 010 5.6"/>',
		'thumbs-up'   => '<path d="M7 10.5l3.6-6.4a2 2 0 013.6 1.5l-.7 3.4h4.6a2 2 0 011.9 2.6l-1.6 5.2A2.5 2.5 0 0115.9 19H7z"/><path d="M7 10.5H4.5V19H7z"/>',
		'badge-check' => '<path d="M12 3.5l2.2 1.6 2.7-.2.9 2.6 2.2 1.6-.9 2.6.9 2.6-2.2 1.6-.9 2.6-2.7-.2L12 20.5l-2.2-1.6-2.7.2-.9-2.6L4 14.9l.9-2.6L4 9.7l2.2-1.6.9-2.6 2.7.2z"/><path d="M9.2 12.2l2 2 3.6-3.9"/>',
		'quote'       => '<path d="M9.5 6.5C7 7.6 5.5 9.6 5.5 12.4V17h5v-5H8.2c0-1.9.7-3.2 2.3-4zM18.5 6.5C16 7.6 14.5 9.6 14.5 12.4V17h5v-5h-2.3c0-1.9.7-3.2 2.3-4z"/>',
		'search'      => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
	);

	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}

	return '<svg class="awr-icon awr-icon--' . esc_attr( $name ) . '" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * Get the rating stored for a review.
 *
 * @param WP_Comment|int $comment Review or review ID.
 * @return float Rating value, 0 when the review has no rating.
 */
function tillapr_get_review_rating( $comment ) {
	$comment = get_comment( $comment );

	if ( ! $comment ) {
		return 0;
	}

	return (float) get_comment_meta( $comment->comment_ID, 'rating', true );
}

/**
 * Whether a review was left by a verified owner.
 *
 * @param WP_Comment|int $comment Review or review ID.
 * @return bool
 */
function tillapr_is_verified_review( $comment ) {
	$comment = get_comment( $comment );

	if ( ! $comment ) {
		return false;
	}

	if ( function_exists( 'wc_review_is_from_verified_owner' ) ) {
		return (bool) wc_review_is_from_verified_owner( (int) $comment->comment_ID );
	}

	return (bool) get_comment_meta( $comment->comment_ID, 'verified', true );
}

/**
 * Human friendly review date: relative for recent reviews, absolute otherwise.
 *
 * @param WP_Comment|int $comment Review or review ID.
 * @return string
 */
function tillapr_get_review_date( $comment ) {
	$comment = get_comment( $comment );

	if ( ! $comment ) {
		return '';
	}

	$timestamp = (int) strtotime( $comment->comment_date_gmt . ' GMT' );
	$now       = (int) time(); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- comparing GMT timestamps.
	$diff      = $now - $timestamp;

	if ( $diff >= 0 && $diff < 30 * DAY_IN_SECONDS ) {
		/* translators: %s: human readable time difference, e.g. "3 days". */
		return sprintf( __( '%s ago', 'tillfoundry-all-product-reviews-for-woocommerce' ), human_time_diff( $timestamp, $now ) );
	}

	return date_i18n( (string) get_option( 'date_format' ), $timestamp + ( (int) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) );
}

/**
 * Render the review list for arbitrary query arguments.
 *
 * @param array $args    Query arguments, see TILLAPR_Reviews::default_args().
 * @param array $display Display options, see TILLAPR_Shortcode::display_defaults().
 * @return string
 */
function tillapr_get_reviews_html( $args = array(), $display = array() ) {
	if ( ! TILLAPR_Plugin::is_woocommerce_active() ) {
		return TILLAPR_Plugin::requirement_notice();
	}

	return TILLAPR_Shortcode::output( (array) $args, (array) $display );
}

/**
 * Template tag: print the review list.
 *
 * @param array $args    Query arguments.
 * @param array $display Display options.
 * @return void
 */
function tillapr_reviews( $args = array(), $display = array() ) {
	/*
	 * TILLAPR_Shortcode::output() escapes every value at its own sink and then
	 * runs the markup through its allowlist. wp_kses_post() knows nothing about
	 * forms, inputs or selects, so it used to strip the filter bar the shortcode
	 * had just escaped; the plugin's own allowlist keeps those controls.
	 */
	echo wp_kses( tillapr_get_reviews_html( $args, $display ), tillapr_allowed_html() );
}

/**
 * Fetch reviews matching the given arguments.
 *
 * @param array $args Query arguments.
 * @return array{reviews: WP_Comment[], total: int, pages: int, page: int, per_page: int, args: array}
 */
function tillapr_get_reviews( $args = array() ) {
	return TILLAPR_Reviews::get_reviews( $args );
}

/**
 * Fetch aggregate rating statistics for the given arguments.
 *
 * @param array $args Query arguments.
 * @return array
 */
function tillapr_get_review_stats( $args = array() ) {
	return TILLAPR_Reviews::get_stats( $args );
}
