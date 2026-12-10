<?php
/**
 * Testimonials card.
 *
 * Avatar and stars on top, the quote, then the customer, and a product footer
 * with the product thumbnail and the verified badge.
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

$display    = $item_args['display'];
$rating     = 'yes' === $display['show_rating'] ? tillapr_get_review_rating( $review ) : 0;
$verified   = 'yes' === $display['show_verified'] && tillapr_is_verified_review( $review );
$product_id = (int) $review->comment_post_ID;
$avatar     = 'yes' === $display['show_avatar'] ? tillapr_get_review_avatar( $review, 96 ) : '';
$thumbnail  = '';

if ( $product_id ) {
	$thumbnail = (string) get_the_post_thumbnail_url( $product_id, 'thumbnail' );
}
?>
<li class="awr-review">
	<article class="awr-testimonial">
		<header class="awr-testimonial__top">
			<?php if ( $avatar ) : ?>
				<span class="awr-testimonial__avatar"><?php echo wp_kses( $avatar, tillapr_allowed_html() ); ?></span>
			<?php endif; ?>

			<?php if ( $rating ) : ?>
				<span class="awr-testimonial__stars"><?php echo wp_kses( tillapr_get_star_html( $rating ), tillapr_allowed_html() ); ?></span>
			<?php endif; ?>
		</header>

		<?php echo wp_kses( TILLAPR_Template::get( 'partials/content', $item_args ), tillapr_allowed_html() ); ?>

		<?php echo wp_kses( TILLAPR_Template::get( 'partials/photos', $item_args ), tillapr_allowed_html() ); ?>

		<div class="awr-testimonial__person">
			<span class="awr-review__author awr-testimonial__name"><?php echo esc_html( $review->comment_author ); ?></span>

			<?php if ( $verified ) : ?>
				<span class="awr-badge awr-badge--verified">
					<span class="awr-badge__check" aria-hidden="true">&#10003;</span>
					<?php esc_html_e( 'Verified buyer', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
				</span>
			<?php endif; ?>

			<?php if ( 'yes' === $display['show_date'] ) : ?>
				<span class="awr-review__date awr-testimonial__meta"><?php echo esc_html( tillapr_get_review_date( $review ) ); ?></span>
			<?php endif; ?>
		</div>

		<?php if ( 'yes' === $display['show_product'] && $product_id ) : ?>
			<footer class="awr-testimonial__product">
				<span class="awr-testimonial__thumb">
					<?php if ( '' !== $thumbnail ) : ?>
						<img src="<?php echo esc_url( $thumbnail ); ?>" alt="" width="40" height="40" loading="lazy" decoding="async" />
					<?php elseif ( function_exists( 'wc_placeholder_img_src' ) ) : ?>
						<img src="<?php echo esc_url( (string) wc_placeholder_img_src( 'thumbnail' ) ); ?>" alt="" width="40" height="40" loading="lazy" decoding="async" />
					<?php endif; ?>
				</span>

				<span class="awr-testimonial__product-name">
					<a href="<?php echo esc_url( (string) get_permalink( $product_id ) ); ?>"><?php echo esc_html( get_the_title( $product_id ) ); ?></a>
				</span>

				<?php echo wp_kses( TILLAPR_Template::get( 'partials/permalink', $item_args ), tillapr_allowed_html() ); ?>
			</footer>
		<?php endif; ?>
	</article>
</li>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
