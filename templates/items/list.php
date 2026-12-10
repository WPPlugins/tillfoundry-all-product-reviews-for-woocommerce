<?php
/**
 * List layout: a classic single column review.
 *
 * Preserves the original 1.x markup so existing theme overrides and styles keep
 * working. Themes can override it at:
 * `your-theme/all-product-reviews/items/list.php`
 * or with the legacy `your-theme/all-product-reviews/review.php`.
 *
 * @var array $args {
 *     @type WP_Comment $review  The review.
 *     @type array      $query   Current query arguments.
 *     @type array      $display Display options.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$review = isset( $args['review'] ) ? $args['review'] : null;

if ( ! $review instanceof WP_Comment ) {
	return;
}

$item_args = array(
	'review'  => $review,
	'query'   => isset( $args['query'] ) ? $args['query'] : array(),
	'display' => isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults(),
);
?>
<li class="awr-review">
	<?php
	/*
	 * Every dynamic value in these partials is escaped at its own sink
	 * (esc_html(), esc_url(), esc_attr(), and the review body through
	 * wp_kses_post()). Sanitising each fragment here as well cost five
	 * wp_kses() passes per review, which was the dominant cost of a large list.
	 * The rendered item is sanitised once at the list output boundary instead:
	 * TILLAPR_Ajax::load_more() for a load-more response and
	 * TILLAPR_Shortcode::output() for the shortcode and the Reviews block.
	 */

	/*
	 * Build the fragment first and echo it in one statement. The escaping
	 * audit has to see the echo it is being asked about: a phpcs:ignore on a
	 * multi-line echo only covers the first line, which left every
	 * continuation line reported as unescaped.
	 */
	$tillapr_item = TILLAPR_Template::get( 'partials/head', $item_args )
		. TILLAPR_Template::get( 'partials/product', $item_args )
		. TILLAPR_Template::get( 'partials/content', $item_args )
		. TILLAPR_Template::get( 'partials/photos', $item_args )
		. TILLAPR_Template::get( 'partials/permalink', $item_args );

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped at each sink; sanitised once at the list output boundary.
	echo $tillapr_item;
	?>
</li>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
