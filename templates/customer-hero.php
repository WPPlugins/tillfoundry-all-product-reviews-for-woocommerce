<?php
/**
 * Customer Stories hero: rating line, headline, intro, buttons and a photo with
 * a floating quote from the strongest review.
 *
 * @var array $args {
 *     @type array $display    Display options.
 *     @type array $highlights Highlight values.
 *     @type array $featured   Featured review, when there is one.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$display    = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();
$highlights = isset( $args['highlights'] ) ? $args['highlights'] : array();
$featured   = isset( $args['featured'] ) && $args['featured'] instanceof WP_Comment ? $args['featured'] : null;

$rated   = isset( $highlights['rated_total'] ) ? (int) $highlights['rated_total'] : 0;
$total   = isset( $highlights['total'] ) ? (int) $highlights['total'] : 0;
$average = isset( $highlights['average'] ) ? (float) $highlights['average'] : 0;

$primary_url   = '' !== $display['cta_url'] ? $display['cta_url'] : '';
$primary_label = '' !== $display['cta_label'] ? $display['cta_label'] : __( 'Read the stories', 'tillfoundry-all-product-reviews-for-woocommerce' );
$link_url      = isset( $display['link_url'] ) ? (string) $display['link_url'] : '';
$link_label    = isset( $display['link_label'] ) ? (string) $display['link_label'] : '';
$rating_label  = isset( $display['rating_label'] ) ? (string) $display['rating_label'] : '';

$quote    = '';
$quote_by = '';

if ( $featured ) {
	$lead     = tillapr_split_review_lead( $featured->comment_content, 70 );
	$quote    = '' !== $lead[0] ? $lead[0] : wp_trim_words( $featured->comment_content, 8, '…' );
	$quote_by = $featured->comment_author;
}

// A block can write its own quote instead of quoting the newest review.
if ( '' !== ( isset( $display['quote_text'] ) ? $display['quote_text'] : '' ) ) {
	$quote = (string) $display['quote_text'];
}

if ( '' !== ( isset( $display['quote_author'] ) ? $display['quote_author'] : '' ) ) {
	$quote_by = (string) $display['quote_author'];
}

if ( 'no' === ( isset( $display['show_quote'] ) ? $display['show_quote'] : 'yes' ) ) {
	$quote = '';
}
?>
<section class="awr-cust-hero">
	<div class="awr-cust-hero__grid">
		<div class="awr-cust-hero__text">
			<?php if ( $rated && 'yes' === $display['show_rating'] ) : ?>
				<p class="awr-cust-hero__rating">
					<span class="awr-cust-stars"><?php echo wp_kses( tillapr_get_star_html( round( $average ) ), tillapr_allowed_html() ); ?></span>
					<span class="awr-cust-hero__rating-text">
						<?php
						if ( '' !== $rating_label ) {
							printf(
								/* translators: 1: average rating, 2: number of reviews, 3: who the customers are. */
								esc_html__( '%1$s from %2$s %3$s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								esc_html( number_format_i18n( $average, 1 ) ),
								esc_html( number_format_i18n( $total ) ),
								esc_html( $rating_label )
							);
						} else {
							printf(
								/* translators: 1: average rating, 2: number of reviews. */
								esc_html__( '%1$s from %2$s reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								esc_html( number_format_i18n( $average, 1 ) ),
								esc_html( number_format_i18n( $total ) )
							);
						}
						?>
					</span>
				</p>
			<?php endif; ?>

			<?php if ( '' !== $display['title'] ) : ?>
				<h2 class="awr-cust-hero__title"><?php echo esc_html( $display['title'] ); ?></h2>
			<?php endif; ?>

			<?php if ( '' !== $display['intro'] ) : ?>
				<div class="awr-cust-hero__intro"><?php echo wp_kses_post( wpautop( $display['intro'] ) ); ?></div>
			<?php endif; ?>

			<div class="awr-cust-hero__actions">
				<?php if ( '' !== $primary_url ) : ?>
					<a class="awr-cust-button" href="<?php echo esc_url( $primary_url ); ?>"><?php echo esc_html( $primary_label ); ?></a>
				<?php endif; ?>

				<?php if ( '' !== $link_url && '' !== $link_label ) : ?>
					<a class="awr-cust-link" href="<?php echo esc_url( $link_url ); ?>"><?php echo esc_html( $link_label ); ?></a>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( '' !== $display['hero_image'] || $quote ) : ?>
			<div class="awr-cust-hero__media">
				<?php if ( '' !== $display['hero_image'] ) : ?>
					<div class="awr-cust-hero__photo">
						<img class="awr-cust-hero__image" src="<?php echo esc_url( $display['hero_image'] ); ?>" alt="" loading="eager" decoding="async" fetchpriority="high" />
					</div>
				<?php endif; ?>

				<?php if ( '' !== $quote ) : ?>
					<div class="awr-cust-hero__quote">
						<?php if ( 'yes' === $display['show_rating'] ) : ?>
							<?php $tillapr_featured_rating = (int) tillapr_get_review_rating( $featured ); ?>
							<span class="awr-cust-stars"><?php echo wp_kses( tillapr_get_star_html( $tillapr_featured_rating > 0 ? $tillapr_featured_rating : 5 ), tillapr_allowed_html() ); ?></span>
						<?php endif; ?>
						<p class="awr-cust-hero__quote-text">&ldquo;<?php echo esc_html( $quote ); ?>&rdquo;</p>
						<p class="awr-cust-hero__quote-by"><?php echo esc_html( $quote_by ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
