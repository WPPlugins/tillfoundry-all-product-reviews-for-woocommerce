<?php
/**
 * Customer Stories featured story: a wide card with the customer photo.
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
$product_id   = (int) $review->comment_post_ID;
$rating       = 'yes' === $display['show_rating'] ? tillapr_get_review_rating( $review ) : 0;
$verified     = 'yes' === $display['show_verified'] && tillapr_is_verified_review( $review );
$avatar       = 'yes' === $display['show_avatar'] ? tillapr_get_review_avatar( $review, 96 ) : '';
$terms        = $product_id ? get_the_terms( $product_id, 'product_cat' ) : array();
$tillapr_term = ( is_array( $terms ) && $terms ) ? reset( $terms ) : null;
$media        = tillapr_get_review_images( $review );
$photo        = '';

foreach ( $media as $item ) {
	if ( 'image' === $item['type'] && '' !== $item['full'] ) {
		$photo = $item['full'];
		break;
	}
}

if ( '' === $photo && $product_id ) {
	$photo = (string) get_the_post_thumbnail_url( $product_id, 'large' );
}
?>
<li class="awr-review">
	<article class="awr-cust-feature">
		<?php if ( '' !== $photo ) : ?>
			<div class="awr-cust-feature__media"
			<?php
			echo $media ? ' data-awr-gallery="' . esc_attr(
				(string) wp_json_encode(
					array_map(
						static function ( $item ) {
							return array(
								'type' => $item['type'],
								'src'  => $item['full'],
								'alt'  => $item['alt'],
							);
						},
						$media
					)
				)
			) . '"' : '';
			?>
												>
				<?php if ( $media ) : ?>
					<button type="button" class="awr-cust-feature__open" data-awr-photo="0">
						<img src="<?php echo esc_url( $photo ); ?>" alt="<?php echo esc_attr( $review->comment_author ); ?>" loading="lazy" decoding="async" onerror="this.onerror=null;this.parentNode.hidden=true;" />
						<span class="screen-reader-text">
							<?php
							printf(
								/* translators: %s: customer name. */
								esc_html__( 'Open the photo from %s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								esc_html( $review->comment_author )
							);
							?>
						</span>
					</button>
				<?php else : ?>
					<img src="<?php echo esc_url( $photo ); ?>" alt="" loading="lazy" decoding="async" />
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="awr-cust-feature__body">
			<?php if ( 'yes' === $display['show_product'] && $product_id ) : ?>
				<p class="awr-cust-feature__eyebrow"><?php echo esc_html( get_the_title( $product_id ) ); ?></p>
			<?php endif; ?>

			<div class="awr-cust-feature__text awr-review__content">
				<?php echo wp_kses_post( wpautop( $review->comment_content ) ); ?>
			</div>

			<div class="awr-cust-feature__foot">
				<?php if ( $avatar ) : ?>
					<span class="awr-cust-card__avatar"><?php echo wp_kses( $avatar, tillapr_allowed_html() ); ?></span>
				<?php endif; ?>

				<span class="awr-cust-card__who">
					<span class="awr-review__author awr-cust-card__name"><?php echo esc_html( $review->comment_author ); ?></span>
				<?php echo wp_kses( TILLAPR_Template::get( 'partials/customer-meta', $item_args ), tillapr_allowed_html() ); ?>
				</span>

				<?php if ( $rating ) : ?>
					<span class="awr-cust-feature__rating">
						<span class="awr-cust-stars"><?php echo wp_kses( tillapr_get_star_html( $rating ), tillapr_allowed_html() ); ?></span>
						<span class="awr-cust-feature__score"><?php echo esc_html( number_format_i18n( $rating, 1 ) ); ?></span>
					</span>
				<?php endif; ?>
			</div>
		</div>
	</article>
</li>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
