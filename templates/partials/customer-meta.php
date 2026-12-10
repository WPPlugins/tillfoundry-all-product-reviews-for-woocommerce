<?php
/**
 * Customer Stories meta line: date, product category and the verified state.
 *
 * @var array $args {
 *     @type WP_Comment $review  The review.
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

$display      = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();
$product_id   = (int) $review->comment_post_ID;
$terms        = $product_id ? get_the_terms( $product_id, 'product_cat' ) : array();
$tillapr_term = ( is_array( $terms ) && $terms ) ? reset( $terms ) : null;

$parts = array();

if ( 'yes' === $display['show_date'] ) {
	$parts[] = '<span class="awr-cust-meta__part">' . esc_html( tillapr_get_review_date( $review ) ) . '</span>';
}

if ( $tillapr_term ) {
	$parts[] = '<span class="awr-cust-meta__part">' . esc_html( (string) $tillapr_term->name ) . '</span>';
}

if ( 'yes' === $display['show_verified'] && tillapr_is_verified_review( $review ) ) {
	$parts[] = '<span class="awr-badge awr-badge--verified awr-cust-meta__part">' . esc_html__( 'Verified buyer', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</span>';
}
?>
<span class="awr-review__date awr-cust-card__meta">
	<?php
	echo wp_kses( implode( ' <span aria-hidden="true">·</span> ', $parts ), tillapr_allowed_html() );
	?>
</span>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
