<?php
/**
 * Featured review block: one customer story shown large.
 *
 * Photo on the left, a big serif quote on the right with a quote mark above it,
 * then the customer and the product they are talking about.
 *
 * @var array $args {
 *     @type WP_Comment $review  The review.
 *     @type array      $display Display options.
 *     @type string     $image   Image override URL.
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
$override     = isset( $args['image'] ) ? (string) $args['image'] : '';
$product_id   = (int) $review->comment_post_ID;
$rating       = 'yes' === $display['show_rating'] ? tillapr_get_review_rating( $review ) : 0;
$terms        = ( 'yes' === $display['show_product'] && $product_id ) ? get_the_terms( $product_id, 'product_cat' ) : array();
$tillapr_term = ( is_array( $terms ) && $terms ) ? reset( $terms ) : null;
$media        = tillapr_get_review_images( $review );
$photo        = '';
$gallery      = array();

foreach ( $media as $item ) {
	$gallery[] = array(
		'type' => $item['type'],
		'src'  => $item['full'],
		'alt'  => $item['alt'],
	);

	if ( '' === $photo && 'image' === $item['type'] && '' !== $item['full'] ) {
		$photo = $item['full'];
	}
}

if ( '' !== $override ) {
	$photo = $override;
} elseif ( '' === $photo && $product_id ) {
	$photo = (string) get_the_post_thumbnail_url( $product_id, 'large' );
}

$meta = array();

if ( 'yes' === $display['show_date'] ) {
	$meta[] = tillapr_get_review_date( $review );
}

if ( $tillapr_term ) {
	$meta[] = $tillapr_term->name;
}
?>
<section class="awr-featured">
	<?php if ( '' !== $photo ) : ?>
		<figure class="awr-featured__media"<?php echo $gallery && '' === $override ? ' data-awr-gallery="' . esc_attr( (string) wp_json_encode( $gallery ) ) . '"' : ''; ?>>
			<?php if ( $gallery && '' === $override ) : ?>
				<button type="button" class="awr-featured__open" data-awr-photo="0">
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
		</figure>
	<?php endif; ?>

	<div class="awr-featured__body">
		<?php if ( 'yes' === $display['show_quote_mark'] ) : ?>
			<span class="awr-featured__mark" aria-hidden="true">&rdquo;</span>
		<?php endif; ?>

		<blockquote class="awr-featured__quote">
			<?php echo wp_kses_post( wpautop( $review->comment_content ) ); ?>
		</blockquote>

		<footer class="awr-featured__foot">
			<span class="awr-featured__who">
				<span class="awr-review__author awr-featured__name"><?php echo esc_html( $review->comment_author ); ?></span>

				<?php if ( $meta ) : ?>
					<span class="awr-review__date awr-featured__meta"><?php echo esc_html( implode( ' · ', $meta ) ); ?></span>
				<?php endif; ?>
			</span>

			<?php if ( ( $rating || ( 'yes' === $display['show_product'] && $product_id ) ) ) : ?>
				<span class="awr-featured__aside">
					<?php if ( $rating ) : ?>
						<span class="awr-featured__stars"><?php echo wp_kses( tillapr_get_star_html( $rating ), tillapr_allowed_html() ); ?></span>
					<?php endif; ?>

					<?php if ( 'yes' === $display['show_product'] && $product_id ) : ?>
						<a class="awr-featured__product" href="<?php echo esc_url( (string) get_permalink( $product_id ) ); ?>"><?php echo esc_html( get_the_title( $product_id ) ); ?></a>
					<?php endif; ?>
				</span>
			<?php endif; ?>
		</footer>
	</div>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
