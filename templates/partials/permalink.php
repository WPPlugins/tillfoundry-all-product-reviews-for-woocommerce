<?php
/**
 * Shared link to the review on the product page.
 *
 * @var array $args {
 *     @type WP_Comment $review The review.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$review  = isset( $args['review'] ) ? $args['review'] : null;
$display = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();

/*
 * The link reads "View on product page", so it is product attribution as much
 * as a review permalink. Hiding the product must hide it too; otherwise
 * show_product=no still leaves a prominent product-page call to action on
 * every design, and show_permalink has no control on the Review Page screen.
 */
$show_permalink = isset( $display['show_permalink'] ) ? $display['show_permalink'] : 'yes';
$show_product   = isset( $display['show_product'] ) ? $display['show_product'] : 'yes';

if ( ! $review instanceof WP_Comment || 'yes' !== $show_permalink || 'yes' !== $show_product ) {
	return;
}

$permalink = get_comment_link( $review );

if ( ! $permalink ) {
	return;
}
?>
<a class="awr-review__permalink" href="<?php echo esc_url( (string) $permalink ); ?>"><?php esc_html_e( 'View on product page', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
