<?php
/**
 * Shared "reviewed product" line.
 *
 * @var array $args {
 *     @type WP_Comment $review  The review.
 *     @type array      $display Display options.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$review  = isset( $args['review'] ) ? $args['review'] : null;
$display = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();

if ( ! $review instanceof WP_Comment ) {
	return;
}

$product_id = (int) $review->comment_post_ID;

if ( 'yes' !== $display['show_product'] || ! $product_id ) {
	return;
}

$product_title = get_the_title( $product_id );
$thumbnail     = (string) get_the_post_thumbnail_url( $product_id, 'thumbnail' );

if ( '' === $thumbnail && function_exists( 'wc_placeholder_img_src' ) ) {
	$thumbnail = (string) wc_placeholder_img_src( 'thumbnail' );
}
?>
<div class="awr-review__product">
	<?php if ( '' !== $thumbnail ) : ?>
		<img class="awr-review__thumb" src="<?php echo esc_url( $thumbnail ); ?>" alt="" width="28" height="28" loading="lazy" decoding="async" />
	<?php endif; ?>

	<span class="awr-review__product-text">
		<?php esc_html_e( 'on', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
		<a href="<?php echo esc_url( (string) get_permalink( $product_id ) ); ?>"><?php echo esc_html( $product_title ? $product_title : '#' . $product_id ); ?></a>
	</span>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
