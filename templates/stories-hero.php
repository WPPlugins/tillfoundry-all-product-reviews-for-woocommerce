<?php
/**
 * Stories hero: badge, serif heading, intro and an inline stat strip.
 *
 * @var array $args {
 *     @type array $display    Display options.
 *     @type array $highlights Highlight values.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$display    = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();
$highlights = isset( $args['highlights'] ) ? $args['highlights'] : array();

$stats = array();

if ( ! empty( $highlights['total'] ) ) {
	$stats[] = array(
		'value' => ( $highlights['rated_total'] ? number_format_i18n( (float) $highlights['average'], 1 ) : '—' ) . '/5',
		'label' => __( 'Average rating', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	);
	$stats[] = array(
		'value' => number_format_i18n( (int) $highlights['total'] ),
		'label' => __( 'Customer stories', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	);
	$stats[] = array(
		'value' => (int) $highlights['positive_share'] . '%',
		'label' => __( 'Rated 4 or 5 stars', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	);
	$stats[] = array(
		'value' => (int) $highlights['verified_share'] . '%',
		'label' => __( 'Verified buyers', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	);
}

/**
 * Filters the hero stat strip.
 *
 * @param array $stats      Stat items with a value and a label.
 * @param array $highlights Highlight values.
 */
$stats = (array) apply_filters( 'tillapr_stories_stats', $stats, $highlights );

/*
 * A bare [all_reviews] page has no title/eyebrow attributes, but DESIGN.md
 * §3.3 still promises the Stories first paint a serif heading and a badge.
 * Fall back to the page title and a rating-derived badge instead of rendering
 * only the stat strip.
 */
$hero_title = (string) $display['title'];
$hero_badge = (string) $display['eyebrow'];

if ( '' === $hero_title && is_singular() ) {
	$hero_title = (string) get_the_title( get_queried_object_id() );
}

if ( '' === $hero_badge ) {
	$hero_total = isset( $highlights['total'] ) ? (int) $highlights['total'] : 0;

	if ( $hero_total > 0 && ! empty( $highlights['rated_total'] ) ) {
		$hero_badge = sprintf(
			/* translators: 1: average rating, 2: number of reviews. */
			_n( '%1$s out of 5 from %2$s review', '%1$s out of 5 from %2$s reviews', $hero_total, 'tillfoundry-all-product-reviews-for-woocommerce' ),
			number_format_i18n( (float) $highlights['average'], 1 ),
			number_format_i18n( $hero_total )
		);
	} else {
		$hero_badge = __( 'Customer reviews', 'tillfoundry-all-product-reviews-for-woocommerce' );
	}
}
?>
<section class="awr-stories-hero">
	<div class="awr-stories-hero__inner">
		<?php if ( '' !== $hero_badge ) : ?>
			<p class="awr-stories-hero__badge"><?php echo esc_html( $hero_badge ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $hero_title ) : ?>
			<h2 class="awr-stories-hero__title"><?php echo esc_html( $hero_title ); ?></h2>
		<?php endif; ?>

		<?php if ( '' !== $display['intro'] ) : ?>
			<div class="awr-hero__intro"><?php echo wp_kses_post( wpautop( $display['intro'] ) ); ?></div>
		<?php endif; ?>

		<?php if ( $stats && 'yes' === $display['show_stats'] ) : ?>
			<div class="awr-stats">
				<?php foreach ( $stats as $stat ) : ?>
					<div class="awr-stat">
						<span class="awr-stat__value"><?php echo esc_html( $stat['value'] ); ?></span>
						<span class="awr-stat__label"><?php echo esc_html( $stat['label'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
