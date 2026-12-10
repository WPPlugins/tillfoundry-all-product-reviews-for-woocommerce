<?php
/**
 * Highlight stat row.
 *
 * Every number is derived from the reviews being displayed, so nothing here is
 * an unverifiable marketing claim. The labels can be renamed with the
 * `tillapr_highlights_items` filter.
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

$average  = (float) $highlights['average'];
$rated    = (int) $highlights['rated_total'];
$total    = (int) $highlights['total'];
$positive = (int) $highlights['positive_share'];
$verified = (int) $highlights['verified_share'];

$items = array(
	array(
		'icon'  => 'star',
		'value' => $rated ? number_format_i18n( $average, 1 ) . '/5' : '—',
		'label' => __( 'Average rating', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'note'  => $rated
			/* translators: %s: number of rated reviews. */
			? sprintf( _n( 'from %s review', 'from %s reviews', $rated, 'tillfoundry-all-product-reviews-for-woocommerce' ), number_format_i18n( $rated ) )
			: __( 'no ratings yet', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	),
	array(
		'icon'  => 'users',
		'value' => number_format_i18n( $total ),
		'label' => __( 'Happy customers', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'note'  => __( 'reviews from real buyers', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	),
	array(
		'icon'  => 'thumbs-up',
		'value' => $positive . '%',
		'label' => __( 'Would recommend', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'note'  => __( 'rated 4 or 5 stars', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	),
	array(
		'icon'  => 'badge-check',
		'value' => $verified . '%',
		'label' => __( 'Verified buyers', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'note'  => __( 'purchased the product', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	),
);

/**
 * Filters the stat row.
 *
 * @param array $items      Stat items.
 * @param array $highlights Highlight values.
 */
$items = (array) apply_filters( 'tillapr_highlights_items', $items, $highlights );
?>
<div class="awr-highlights">
	<?php foreach ( $items as $item ) : ?>
		<div class="awr-highlight">
			<span class="awr-highlight__icon" aria-hidden="true"><?php echo wp_kses( tillapr_get_icon( $item['icon'] ), tillapr_svg_allowed_html() ); ?></span>
			<span class="awr-highlight__body">
				<span class="awr-highlight__value"><?php echo esc_html( $item['value'] ); ?></span>
				<span class="awr-highlight__label"><?php echo esc_html( $item['label'] ); ?></span>
				<?php if ( ! empty( $item['note'] ) ) : ?>
					<span class="awr-highlight__note"><?php echo esc_html( $item['note'] ); ?></span>
				<?php endif; ?>
			</span>
		</div>
	<?php endforeach; ?>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
