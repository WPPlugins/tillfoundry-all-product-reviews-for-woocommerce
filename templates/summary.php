<?php
/**
 * Rating summary with clickable distribution bars.
 *
 * @var array $args {
 *     @type array $stats Rating statistics.
 *     @type array $query Current query arguments.
 *     @type array $links Summary links keyed by star, plus "all".
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$stats = isset( $args['stats'] ) ? $args['stats'] : array();
$query = isset( $args['query'] ) ? $args['query'] : array();
$links = isset( $args['links'] ) ? $args['links'] : array();

if ( empty( $stats ) ) {
	return;
}

$current_rating = isset( $query['rating'] ) ? (int) $query['rating'] : 0;
$display        = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();
$filtered       = ! empty( $args['filtered'] );

// A summary with neither the score nor the bars has nothing to say, and the
// clear link only makes sense beside the bars.
if ( 'yes' !== $display['show_score'] && 'yes' !== $display['show_bars'] ) {
	return;
}
?>
<div class="awr-summary">
	<?php if ( 'yes' === $display['show_score'] ) : ?>
	<div class="awr-summary__score">
		<span class="awr-summary__average"><?php echo esc_html( number_format_i18n( (float) $stats['average'], 1 ) ); ?></span>
		<?php echo wp_kses( tillapr_get_star_html( (float) $stats['average'], (int) $stats['rated_total'] ), tillapr_allowed_html() ); ?>
		<?php if ( 'yes' === $display['show_count'] ) : ?>
			<span class="awr-summary__total">
				<?php
				if ( $filtered ) {
					/*
					 * The summary is intentionally store-scoped (or
					 * product/category-scoped by the shortcode), not scoped by
					 * the visitor's star/search/verified/photo filter. Say that
					 * out loud: an empty filtered result beside "Based on 13
					 * reviews" otherwise reads as a contradiction.
					 */
					printf(
						/* translators: %s: number of reviews the summary covers. */
						esc_html( _n( 'Across all %s review', 'Across all %s reviews', (int) $stats['total'], 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
						esc_html( number_format_i18n( (int) $stats['total'] ) )
					);
				} else {
					printf(
						/* translators: %s: number of rated reviews. */
						esc_html( _n( 'Based on %s review', 'Based on %s reviews', (int) $stats['rated_total'], 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
						esc_html( number_format_i18n( (int) $stats['rated_total'] ) )
					);
				}
				?>
			</span>
		<?php endif; ?>
		<?php if ( $filtered && 'yes' !== $display['show_count'] ) : ?>
			<span class="awr-summary__scope"><?php esc_html_e( 'Across all reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
		<?php endif; ?>
		<?php if ( ! empty( $stats['unrated'] ) ) : ?>
			<span class="awr-summary__unrated">
				<?php
				printf(
					/* translators: %s: number of reviews without a star rating. */
					esc_html( _n( '%s review without a rating', '%s reviews without a rating', (int) $stats['unrated'], 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
					esc_html( number_format_i18n( (int) $stats['unrated'] ) )
				);
				?>
			</span>
		<?php endif; ?>
	</div>

	<?php endif; ?>

	<?php if ( 'yes' === $display['show_bars'] ) : ?>
	<div class="awr-summary__bars">
		<?php for ( $star = 5; $star >= 1; $star-- ) : ?>
			<?php
			$count   = isset( $stats['counts'][ $star ] ) ? (int) $stats['counts'][ $star ] : 0;
			$percent = isset( $stats['percents'][ $star ] ) ? (float) $stats['percents'][ $star ] : 0;
			$url     = isset( $links[ $star ] ) ? $links[ $star ] : '';
			$active  = ( $current_rating === $star );
			?>
			<?php if ( 0 === $count ) : ?>
				<?php
				/*
				 * A zero count has nowhere useful to go: the link would open an
				 * empty result set. It is not a control, so render it as plain
				 * markup. `aria-disabled` with a live `href` was contradictory —
				 * keyboard users skipped it (tabindex="-1") while a mouse could
				 * still follow it.
				 */
				?>
				<span class="awr-bar awr-bar--empty<?php echo $active ? ' is-active' : ''; ?>">
			<?php else : ?>
				<a class="awr-bar<?php echo $active ? ' is-active' : ''; ?>"<?php echo $active ? ' aria-current="true"' : ''; ?> href="<?php echo esc_url( $url ); ?>">
			<?php endif; ?>
				<span class="awr-bar__label">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: number of stars. */
							_n( '%s star', '%s stars', $star, 'tillfoundry-all-product-reviews-for-woocommerce' ),
							number_format_i18n( $star )
						)
					);
					?>
				</span>
				<span class="awr-bar__track">
					<span class="awr-bar__fill" style="width:<?php echo esc_attr( $percent ); ?>%"></span>
				</span>
				<span class="awr-bar__count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
			<?php if ( 0 === $count ) : ?>
				</span>
			<?php else : ?>
				</a>
			<?php endif; ?>
		<?php endfor; ?>

		<?php if ( $current_rating && 'yes' === $display['show_reset'] ) : ?>
			<a class="awr-summary__reset" href="<?php echo esc_url( isset( $links['all'] ) ? $links['all'] : '' ); ?>"><?php esc_html_e( 'Show all ratings', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
