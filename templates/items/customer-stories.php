<?php
/**
 * Customer Stories card: stars, a serif quote, then who said it and about what.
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
$terms        = ( 'yes' === $display['show_product'] && $product_id ) ? get_the_terms( $product_id, 'product_cat' ) : array();
$tillapr_term = ( is_array( $terms ) && $terms ) ? reset( $terms ) : null;
?>
<li class="awr-review">
	<figure class="awr-cust-card">
		<?php if ( $rating ) : ?>
			<span class="awr-cust-stars"><?php echo wp_kses( tillapr_get_star_html( $rating ), tillapr_allowed_html() ); ?></span>
		<?php endif; ?>

		<blockquote class="awr-cust-card__quote awr-review__content">
			<?php echo wp_kses_post( wpautop( $review->comment_content ) ); ?>
		</blockquote>

		<?php echo wp_kses( TILLAPR_Template::get( 'partials/photos', $item_args ), tillapr_allowed_html() ); ?>

		<figcaption class="awr-cust-card__foot">
			<?php if ( $avatar ) : ?>
				<span class="awr-cust-card__avatar"><?php echo wp_kses( $avatar, tillapr_allowed_html() ); ?></span>
			<?php endif; ?>

			<span class="awr-cust-card__who">
				<span class="awr-review__author awr-cust-card__name"><?php echo esc_html( $review->comment_author ); ?></span>

				<?php echo wp_kses( TILLAPR_Template::get( 'partials/customer-meta', $item_args ), tillapr_allowed_html() ); ?>
			</span>

			<?php if ( 'yes' === $display['show_product'] && $product_id ) : ?>
				<a class="awr-cust-card__product" href="<?php echo esc_url( (string) get_permalink( $product_id ) ); ?>"><?php echo esc_html( get_the_title( $product_id ) ); ?></a>
			<?php endif; ?>

			<?php echo wp_kses( TILLAPR_Template::get( 'partials/permalink', $item_args ), tillapr_allowed_html() ); ?>
		</figcaption>
	</figure>
</li>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
