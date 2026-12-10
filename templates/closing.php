<?php
/**
 * Closing quote band.
 *
 * Shows the closing quote when one is set, otherwise a plain statement built
 * from the real rating numbers.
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

$quote = $display['closing_quote'];

if ( '' === $quote ) {
	$average = isset( $highlights['average'] ) ? (float) $highlights['average'] : 0;
	$total   = isset( $highlights['total'] ) ? (int) $highlights['total'] : 0;

	if ( $average <= 0 || $total < 1 ) {
		return;
	}

	$quote = sprintf(
		/* translators: 1: average rating, 2: number of reviews. */
		_n( 'Rated %1$s out of 5 by %2$s customer.', 'Rated %1$s out of 5 by %2$s customers.', $total, 'tillfoundry-all-product-reviews-for-woocommerce' ),
		number_format_i18n( $average, 1 ),
		number_format_i18n( $total )
	);
}
?>
<section class="awr-closing">
	<span class="awr-closing__mark" aria-hidden="true"><?php echo wp_kses( tillapr_get_icon( 'quote' ), tillapr_svg_allowed_html() ); ?></span>
	<blockquote class="awr-closing__quote"><?php echo esc_html( $quote ); ?></blockquote>

	<?php if ( '' !== $display['closing_byline'] ) : ?>
		<p class="awr-closing__byline"><?php echo esc_html( $display['closing_byline'] ); ?></p>
	<?php endif; ?>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
