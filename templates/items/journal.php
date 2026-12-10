<?php
/**
 * Journal article card.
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
$rating       = 'yes' === $display['show_rating'] ? tillapr_get_review_rating( $review ) : 0;
$verified     = 'yes' === $display['show_verified'] && tillapr_is_verified_review( $review );
$terms        = $show_product ? get_the_terms( $product_id, 'product_cat' ) : array();
$tillapr_term = ( is_array( $terms ) && $terms ) ? reset( $terms ) : null;
$lead         = tillapr_split_review_lead( $review->comment_content );
$body         = '' !== $lead[1] ? $lead[1] : '';
?>
<li class="awr-review">
	<article class="awr-journal-note">
		<div class="awr-journal-note__meta awr-journal-mono">
			<span>
				<?php
				if ( 'yes' === $display['show_date'] ) {
					echo esc_html( tillapr_get_review_date( $review ) );
				} else {
					esc_html_e( 'Field note', 'tillfoundry-all-product-reviews-for-woocommerce' );
				}
				?>
			</span>

			<?php if ( $tillapr_term ) : ?>
				<span><?php echo esc_html( $tillapr_term->name ); ?></span>
			<?php endif; ?>
		</div>

		<?php if ( '' !== $lead[0] ) : ?>
			<h4 class="awr-journal-note__quote">&ldquo;<?php echo esc_html( $lead[0] ); ?>&rdquo;</h4>
		<?php endif; ?>

		<?php
		echo wp_kses(
			TILLAPR_Template::get(
				'partials/content',
				array_merge(
					$item_args,
					array(
						'text'        => $body,
						'extra_class' => 'awr-journal-note__text',
					)
				)
			),
			tillapr_allowed_html()
		);
		?>

		<?php if ( tillapr_review_has_images( $review ) ) : ?>
			<div class="awr-journal-note__media">
				<?php echo wp_kses( TILLAPR_Template::get( 'partials/photos', $item_args ), tillapr_allowed_html() ); ?>
				<span class="awr-journal-note__expand" aria-hidden="true"><?php esc_html_e( 'View full photo', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
			</div>
		<?php endif; ?>

		<?php
		/*
		 * The verified badge follows show_verified alone. The product line and
		 * the product-page permalink both apply their own display gates, so
		 * show_product=no removes both while a Journal note still reads as a
		 * verified customer quote.
		 */
		?>
		<div class="awr-journal-note__proof">
			<?php if ( $verified ) : ?>
				<span class="awr-badge awr-badge--verified"><?php esc_html_e( 'Verified owner', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
			<?php endif; ?>

			<?php echo wp_kses( TILLAPR_Template::get( 'partials/product', $item_args ), tillapr_allowed_html() ); ?>
			<?php echo wp_kses( TILLAPR_Template::get( 'partials/permalink', $item_args ), tillapr_allowed_html() ); ?>
		</div>

		<footer class="awr-journal-note__foot">
			<span class="awr-review__author awr-journal-note__author"><?php echo esc_html( $review->comment_author ); ?></span>

			<?php if ( $rating ) : ?>
				<span class="awr-journal-note__rating">
					<?php echo wp_kses( tillapr_get_star_html( $rating ), tillapr_allowed_html() ); ?>
					<span class="awr-journal-mono"><?php echo esc_html( number_format_i18n( $rating, 1 ) ); ?></span>
				</span>
			<?php endif; ?>
		</footer>
	</article>
</li>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
