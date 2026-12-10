<?php
/**
 * Compact average rating line.
 *
 * @var array $args {
 *     @type array $stats   Rating statistics.
 *     @type array $query   Current query arguments.
 *     @type array $display Display options.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$stats   = isset( $args['stats'] ) ? $args['stats'] : array();
$display = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();

if ( empty( $stats ) ) {
	return;
}

$average = (float) $stats['average'];
$count   = (int) $stats['rated_total'];
?>
<div class="awr-rating-block">
	<?php if ( '' !== $display['label'] ) : ?>
		<span class="awr-rating-block__label"><?php echo esc_html( $display['label'] ); ?></span>
	<?php endif; ?>

	<?php if ( $average > 0 && 'yes' === $display['show_rating'] ) : ?>
		<span class="awr-rating-block__score"><?php echo esc_html( number_format_i18n( $average, 1 ) ); ?></span>
		<?php echo wp_kses( tillapr_get_star_html( $average, $count ), tillapr_allowed_html() ); ?>
	<?php elseif ( 'yes' === $display['show_rating'] ) : ?>
		<span class="awr-rating-block__empty"><?php esc_html_e( 'No ratings yet', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
	<?php endif; ?>

	<?php if ( 'yes' === $display['show_count'] && $count > 0 ) : ?>
		<span class="awr-rating-block__count">
			<?php
			printf(
				/* translators: %s: number of reviews. */
				esc_html( _n( 'based on %s review', 'based on %s reviews', $count, 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				esc_html( number_format_i18n( $count ) )
			);
			?>
		</span>
	<?php endif; ?>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
