<?php
/**
 * Stories card: the warm cream review card.
 *
 * Avatar and author with a verified felt badge, stars and date, the review text,
 * the customer's photos, then a footer with the product thumbnail, its category
 * and a link to the review.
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

$display      = $item_args['display'];
$rating       = 'yes' === $display['show_rating'] ? tillapr_get_review_rating( $review ) : 0;
$verified     = 'yes' === $display['show_verified'] && tillapr_is_verified_review( $review );
$product_id   = (int) $review->comment_post_ID;
$avatar       = 'yes' === $display['show_avatar'] ? tillapr_get_review_avatar( $review, 96 ) : '';
$media        = tillapr_get_review_images( $review );
$terms        = ( 'yes' === $display['show_product'] && $product_id ) ? get_the_terms( $product_id, 'product_cat' ) : array();
$tillapr_term = ( is_array( $terms ) && $terms ) ? reset( $terms ) : null;
$thumbnail    = $product_id ? (string) get_the_post_thumbnail_url( $product_id, 'thumbnail' ) : '';
?>
<li class="awr-review">
	<article class="awr-story">
		<header class="awr-story__head">
			<div class="awr-story__who">
				<?php if ( $avatar ) : ?>
					<span class="awr-story__avatar"><?php echo wp_kses( $avatar, tillapr_allowed_html() ); ?></span>
				<?php endif; ?>

				<div class="awr-story__identity">
					<span class="awr-review__author awr-story__name"><?php echo esc_html( $review->comment_author ); ?></span>

					<?php if ( $tillapr_term ) : ?>
						<span class="awr-story__place">
							<span class="awr-story__place-mark" aria-hidden="true">&#9679;</span>
							<?php echo esc_html( $tillapr_term->name ); ?>
						</span>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $verified ) : ?>
				<span class="awr-badge awr-badge--verified awr-badge--felt">
					<span aria-hidden="true">&#10003;</span>
					<?php esc_html_e( 'Verified', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
				</span>
			<?php endif; ?>
		</header>

		<div class="awr-story__rating">
			<?php if ( $rating ) : ?>
				<span class="awr-story__stars"><?php echo wp_kses( tillapr_get_star_html( $rating ), tillapr_allowed_html() ); ?></span>
			<?php endif; ?>

			<?php if ( 'yes' === $display['show_date'] ) : ?>
				<span class="awr-review__date awr-story__date"><?php echo esc_html( tillapr_get_review_date( $review ) ); ?></span>
			<?php endif; ?>
		</div>

		<?php echo wp_kses( TILLAPR_Template::get( 'partials/content', $item_args ), tillapr_allowed_html() ); ?>

		<?php if ( $media ) : ?>
			<div class="awr-story__media">
				<?php echo wp_kses( TILLAPR_Template::get( 'partials/photos', $item_args ), tillapr_allowed_html() ); ?>
				<span class="awr-story__expand" aria-hidden="true"><span class="awr-story__expand-icon"></span><?php esc_html_e( 'Expand photo', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
			</div>
		<?php endif; ?>

		<?php if ( 'yes' === $display['show_product'] && $product_id ) : ?>
			<footer class="awr-story__foot">
				<span class="awr-story__product">
					<?php if ( '' !== $thumbnail ) : ?>
						<img class="awr-story__thumb" src="<?php echo esc_url( $thumbnail ); ?>" alt="" width="40" height="40" loading="lazy" decoding="async" />
					<?php elseif ( function_exists( 'wc_placeholder_img_src' ) ) : ?>
						<img class="awr-story__thumb" src="<?php echo esc_url( (string) wc_placeholder_img_src( 'thumbnail' ) ); ?>" alt="" width="40" height="40" loading="lazy" decoding="async" />
					<?php endif; ?>

					<a class="awr-story__product-name" href="<?php echo esc_url( (string) get_permalink( $product_id ) ); ?>"><?php echo esc_html( get_the_title( $product_id ) ); ?></a>
				</span>

				<?php echo wp_kses( TILLAPR_Template::get( 'partials/permalink', $item_args ), tillapr_allowed_html() ); ?>
			</footer>
		<?php endif; ?>
	</article>
</li>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
