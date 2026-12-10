<?php
/**
 * Customer Stories stats band: the dark strip of real numbers.
 *
 * @var array $args {
 *     @type array $highlights Highlight values.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$highlights = isset( $args['highlights'] ) ? $args['highlights'] : array();

if ( empty( $highlights['total'] ) ) {
	return;
}

$rated = (int) $highlights['rated_total'];
$total = (int) $highlights['total'];

$stats = array(
	array(
		'value' => $rated ? number_format_i18n( (float) $highlights['average'], 1 ) : '—',
		'label' => __( 'Average rating', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'note'  => sprintf(
			/* translators: %s: number of rated reviews. */
			_n( 'across %s review', 'across %s reviews', $rated, 'tillfoundry-all-product-reviews-for-woocommerce' ),
			number_format_i18n( $rated )
		),
	),
	array(
		'value' => number_format_i18n( $total ),
		'label' => __( 'Customer stories', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'note'  => __( 'and counting', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	),
	array(
		'value' => (int) $highlights['positive_share'] . '%',
		'label' => __( 'Rated 4 or 5 stars', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'note'  => __( 'would recommend us', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	),
	array(
		'value' => (int) $highlights['verified_share'] . '%',
		'label' => __( 'Verified buyers', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'note'  => __( 'bought the piece they reviewed', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	),
);

/**
 * Filters the Customer Stories stats band.
 *
 * @param array $stats      Stat items.
 * @param array $highlights Highlight values.
 */
$stats = (array) apply_filters( 'tillapr_customer_stats', $stats, $highlights );
?>
<section class="awr-cust-stats">
	<div class="awr-cust-stats__grid">
		<?php foreach ( $stats as $stat ) : ?>
			<div class="awr-cust-stat">
				<span class="awr-cust-stat__value"><?php echo esc_html( $stat['value'] ); ?></span>
				<span class="awr-cust-stat__label"><?php echo esc_html( $stat['label'] ); ?></span>
				<?php if ( ! empty( $stat['note'] ) ) : ?>
					<span class="awr-cust-stat__note"><?php echo esc_html( $stat['note'] ); ?></span>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
