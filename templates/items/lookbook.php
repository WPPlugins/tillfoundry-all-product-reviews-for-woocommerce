<?php
/**
 * Lookbook tile: a customer photo with the product tagged on it.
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
$terms        = $product_id ? get_the_terms( $product_id, 'product_cat' ) : array();
$tillapr_term = ( is_array( $terms ) && $terms ) ? reset( $terms ) : null;
$price        = tillapr_get_product_price_label( $product_id );
$media        = tillapr_get_review_images( $review );
$photo        = '';

foreach ( $media as $item ) {
	if ( 'image' === $item['type'] && '' !== $item['thumb'] ) {
		$photo = $item['thumb'];
		break;
	}
}

if ( '' === $photo && $product_id ) {
	$photo = (string) get_the_post_thumbnail_url( $product_id, 'medium_large' );
}

if ( '' === $photo && function_exists( 'wc_placeholder_img_src' ) ) {
	$photo = (string) wc_placeholder_img_src( 'medium_large' );
}

$lead     = tillapr_split_review_lead( $review->comment_content, 70 );
$headline = '' !== $lead[0] ? $lead[0] : $review->comment_author;

// The tile opens the lightbox when the review has media, and the product otherwise.
$gallery = array();

foreach ( $media as $item ) {
	$gallery[] = array(
		'type' => $item['type'],
		'src'  => $item['full'],
		'alt'  => $item['alt'],
	);
}
?>
<li class="awr-review">
	<article class="awr-look-tile"<?php echo $gallery ? ' data-awr-gallery="' . esc_attr( (string) wp_json_encode( $gallery ) ) . '"' : ''; ?>>
		<?php if ( $gallery ) : ?>
			<button type="button" class="awr-look-tile__open" data-awr-photo="0">
				<img class="awr-look-tile__img" src="<?php echo esc_url( $photo ); ?>" alt="<?php echo esc_attr( $review->comment_author ); ?>" loading="lazy" decoding="async" onerror="this.onerror=null;this.parentNode.hidden=true;" />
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
			<img class="awr-look-tile__img" src="<?php echo esc_url( $photo ); ?>" alt="<?php echo esc_attr( $review->comment_author ); ?>" loading="lazy" decoding="async" />
		<?php endif; ?>

		<div class="awr-look-tile__shade" aria-hidden="true"></div>

		<?php if ( $tillapr_term ) : ?>
			<span class="awr-look-tile__tag">
				<span class="awr-look-tile__pin" aria-hidden="true"></span>
				<?php echo esc_html( $tillapr_term->name ); ?>
			</span>
		<?php endif; ?>

		<div class="awr-look-tile__info">
			<?php if ( $rating ) : ?>
				<span class="awr-look-tile__stars"><?php echo wp_kses( tillapr_get_star_html( $rating ), tillapr_allowed_html() ); ?></span>
			<?php endif; ?>

			<span class="awr-look-tile__headline"><?php echo esc_html( $headline ); ?></span>

			<span class="awr-look-tile__author">
				<a class="awr-review__author awr-review__permalink awr-look-tile__credit" href="<?php echo esc_url( (string) get_comment_link( $review ) ); ?>">
					<?php
					printf(
						/* translators: %s: customer name. */
						esc_html__( 'by %s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						esc_html( $review->comment_author )
					);
					?>
				</a>

				<?php if ( $verified ) : ?>
					<span class="awr-badge awr-badge--verified awr-look-tile__verified">
						<span aria-hidden="true">&#10003;</span>
						<span class="awr-look-tile__verified-text"><?php esc_html_e( 'Verified buyer', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
					</span>
				<?php endif; ?>

				<?php if ( 'yes' === $display['show_date'] ) : ?>
					<span class="awr-review__date awr-look-tile__date"><?php echo esc_html( tillapr_get_review_date( $review ) ); ?></span>
				<?php endif; ?>
			</span>

			<?php if ( 'yes' === $display['show_product'] && $product_id ) : ?>
				<span class="awr-look-tile__foot">
					<a class="awr-look-tile__product" href="<?php echo esc_url( (string) get_permalink( $product_id ) ); ?>"><?php echo esc_html( get_the_title( $product_id ) ); ?></a>

					<?php if ( '' !== $price ) : ?>
						<a class="awr-look-tile__shop" href="<?php echo esc_url( (string) get_permalink( $product_id ) ); ?>">
							<?php
							printf(
								/* translators: %s: product price. */
								esc_html__( 'Shop %s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								esc_html( $price )
							);
							?>
						</a>
					<?php endif; ?>
				</span>
			<?php endif; ?>
		</div>
	</article>
</li>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
