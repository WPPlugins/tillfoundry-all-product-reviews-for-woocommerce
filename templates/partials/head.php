<?php
/**
 * Shared review head: avatar, author, badges, stars and date.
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

$rating      = 'yes' === $display['show_rating'] ? tillapr_get_review_rating( $review ) : 0;
$verified    = 'yes' === $display['show_verified'] && tillapr_is_verified_review( $review );
$avatar      = 'yes' === $display['show_avatar'] ? tillapr_get_review_avatar( $review, 56 ) : '';
$hide_rating = ! empty( $args['hide_rating'] );

/*
 * comment_date_gmt is already UTC. mysql2date() applies the site timezone to
 * whatever it is given, which shifted this machine timestamp by the offset and
 * put a UTC comment in the wrong instant. Parse the stored GMT value and
 * format it as UTC instead.
 */
$tillapr_timestamp = strtotime( $review->comment_date_gmt . ' GMT' );
$tillapr_datetime  = ( false !== $tillapr_timestamp ) ? gmdate( 'c', $tillapr_timestamp ) : '';
?>
<div class="awr-review__head">
	<?php if ( $avatar ) : ?>
		<span class="awr-review__avatar"><?php echo wp_kses( $avatar, tillapr_allowed_html() ); ?></span>
	<?php endif; ?>

	<div class="awr-review__meta">
		<span class="awr-review__author"><?php echo esc_html( $review->comment_author ); ?></span>

		<?php if ( $verified ) : ?>
			<span class="awr-badge awr-badge--verified"><?php esc_html_e( 'Verified owner', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
		<?php endif; ?>

		<?php if ( $rating && ! $hide_rating ) : ?>
			<span class="awr-review__rating"><?php echo wp_kses( tillapr_get_star_html( $rating ), tillapr_allowed_html() ); ?></span>
		<?php endif; ?>

		<?php if ( 'yes' === $display['show_date'] ) : ?>
			<time class="awr-review__date" datetime="<?php echo esc_attr( $tillapr_datetime ); ?>"><?php echo esc_html( tillapr_get_review_date( $review ) ); ?></time>
		<?php endif; ?>
	</div>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
