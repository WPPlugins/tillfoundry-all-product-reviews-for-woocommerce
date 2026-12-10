<?php
/**
 * Journal featured story: the split editorial card.
 *
 * The pull quote is the opening sentence of the review and the drop cap body is
 * the rest of it, so the copy is entirely the customer's own words.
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
$show_product = ( 'yes' === $display['show_product'] && $product_id );
$avatar       = 'yes' === $display['show_avatar'] ? tillapr_get_review_avatar( $review, 96 ) : '';
$rating       = 'yes' === $display['show_rating'] ? tillapr_get_review_rating( $review ) : 0;
$verified     = 'yes' === $display['show_verified'] && tillapr_is_verified_review( $review );
$terms        = $show_product ? get_the_terms( $product_id, 'product_cat' ) : array();
$tillapr_term = ( is_array( $terms ) && $terms ) ? reset( $terms ) : null;

/*
 * The eyebrow is the product category, so it is product attribution too. With
 * show_product=no there is no category to print; falling back to the review
 * date repeated the byline date at the top of the same card, so the eyebrow is
 * omitted entirely and the byline remains the one place the date appears.
 */
$tillapr_eyebrow = $tillapr_term ? $tillapr_term->name : '';
$price           = $show_product ? tillapr_get_product_price_label( $product_id ) : '';

/*
 * The media panel is part of the product attribution: its caption names the
 * featured piece. A product thumbnail must therefore obey show_product too,
 * or a review with no customer photo still shows the product image and an
 * otherwise-empty panel when the owner asked to hide product attribution.
 * Customer photos are read from `$media` below and stay unaffected.
 */
$image = ( $show_product && $product_id ) ? (string) get_the_post_thumbnail_url( $product_id, 'large' ) : '';
$lead  = tillapr_split_review_lead( $review->comment_content );
$media = tillapr_get_review_images( $review );
$photo = '';

foreach ( $media as $item ) {
	if ( 'image' === $item['type'] && '' !== $item['full'] ) {
		$photo = $item['full'];
		break;
	}
}
?>
<li class="awr-review">
	<article class="awr-journal-feature">
		<div class="awr-journal-feature__body">
			<div class="awr-journal-feature__meta">
				<span class="awr-journal-pill"><?php esc_html_e( 'Featured story', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>

				<?php if ( '' !== $tillapr_eyebrow ) : ?>
					<span class="awr-journal-mono"><?php echo esc_html( $tillapr_eyebrow ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( '' !== $lead[0] ) : ?>
				<h3 class="awr-journal-feature__quote">&ldquo;<?php echo esc_html( $lead[0] ); ?>&rdquo;</h3>
			<?php endif; ?>

			<?php
			echo wp_kses(
				TILLAPR_Template::get(
					'partials/content',
					array_merge(
						$item_args,
						array(
							'text'        => '' !== $lead[1] ? $lead[1] : ( '' === $lead[0] ? $review->comment_content : '' ),
							'extra_class' => 'awr-journal-feature__text',
						)
					)
				),
				tillapr_allowed_html()
			);
			?>

			<?php if ( $media ) : ?>
				<div class="awr-journal-photos">
					<span class="awr-journal-photos__label">
						<?php
						printf(
							/* translators: %s: customer name. */
							esc_html__( 'Photos uploaded by %s (click to enlarge)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
							esc_html( $review->comment_author )
						);
						?>
					</span>
					<?php echo wp_kses( TILLAPR_Template::get( 'partials/photos', $item_args ), tillapr_allowed_html() ); ?>
				</div>
			<?php endif; ?>

			<footer class="awr-journal-feature__foot">
				<span class="awr-journal-byline">
					<?php if ( $avatar ) : ?>
						<span class="awr-journal-seal">
							<?php echo wp_kses( $avatar, tillapr_allowed_html() ); ?>
						</span>
					<?php endif; ?>

					<span class="awr-journal-byline__text">
						<span class="awr-review__author awr-journal-byline__name"><?php echo esc_html( $review->comment_author ); ?></span>
						<span class="awr-review__date awr-journal-byline__meta">
							<?php if ( $verified ) : ?>
								<span class="awr-badge awr-badge--verified"><?php esc_html_e( 'Verified owner', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
								<?php echo 'yes' === $display['show_date'] ? ' &bull; ' : ''; ?>
							<?php endif; ?>

							<?php
							if ( 'yes' === $display['show_date'] ) {
								echo esc_html( tillapr_get_review_date( $review ) );
							}
							?>
						</span>
					</span>
				</span>

				<?php echo wp_kses( TILLAPR_Template::get( 'partials/permalink', $item_args ), tillapr_allowed_html() ); ?>
			</footer>
		</div>

		<?php
		/*
		 * The product panel belongs to the story, not the photograph: a
		 * reviewer without media still gets the product caption. But when the
		 * store owner asked to hide product attribution, an empty dark panel
		 * with only "Piece featured" in it is worse than no panel at all, so
		 * the panel is omitted when there is neither an image nor a caption.
		 */
		$has_media  = ( $image || $photo );
		$show_panel = ( $has_media || $show_product );
		?>
		<?php if ( $show_panel ) : ?>
			<div class="awr-journal-feature__media<?php echo $has_media ? '' : ' awr-journal-feature__media--text'; ?>">
				<?php if ( $has_media ) : ?>
					<img src="<?php echo esc_url( '' !== $photo ? $photo : $image ); ?>" alt="" loading="lazy" decoding="async" />
				<?php endif; ?>

				<?php if ( $show_product ) : ?>
					<div class="awr-journal-feature__caption">
						<span class="awr-journal-mono awr-journal-mono--light"><?php esc_html_e( 'Piece featured', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>

						<span class="awr-journal-feature__product"><a href="<?php echo esc_url( (string) get_permalink( $product_id ) ); ?>"><?php echo esc_html( get_the_title( $product_id ) ); ?></a></span>

						<?php if ( '' !== $price ) : ?>
							<span class="awr-journal-mono awr-journal-mono--light"><?php echo esc_html( $price ); ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</article>
</li>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
