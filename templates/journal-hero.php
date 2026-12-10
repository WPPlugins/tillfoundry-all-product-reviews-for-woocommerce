<?php
/**
 * Journal hero: a dispatcher masthead with a stat pair.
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
		'value' => number_format_i18n( (int) $highlights['total'] ),
		'label' => __( 'Journal entries', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	);
	$stats[] = array(
		'value' => $highlights['rated_total'] ? number_format_i18n( (float) $highlights['average'], 1 ) . ' / 5.0' : '—',
		'label' => __( 'Artisan rating', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	);
}

/**
 * Filters the journal masthead stats.
 *
 * @param array $stats      Stat items.
 * @param array $highlights Highlight values.
 */
$stats = (array) apply_filters( 'tillapr_journal_stats', $stats, $highlights );
?>
<section class="awr-journal-hero">
	<div class="awr-journal-hero__inner">
		<?php if ( '' !== $display['eyebrow'] ) : ?>
			<p class="awr-journal-hero__badge">
				<span class="awr-journal-hero__badge-mark" aria-hidden="true"></span>
				<?php echo esc_html( $display['eyebrow'] ); ?>
			</p>
		<?php endif; ?>

		<?php if ( '' !== $display['title'] ) : ?>
			<h2 class="awr-journal-hero__title"><?php echo esc_html( $display['title'] ); ?></h2>
		<?php endif; ?>

		<?php if ( '' !== $display['intro'] ) : ?>
			<p class="awr-journal-hero__standfirst"><?php echo esc_html( wp_strip_all_tags( $display['intro'] ) ); ?></p>
		<?php endif; ?>

		<?php if ( $stats && 'yes' === $display['show_stats'] ) : ?>
			<div class="awr-journal-stats">
				<?php foreach ( $stats as $stat ) : ?>
					<div class="awr-journal-stat">
						<span class="awr-journal-stat__value"><?php echo esc_html( $stat['value'] ); ?></span>
						<span class="awr-journal-stat__label"><?php echo esc_html( $stat['label'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
