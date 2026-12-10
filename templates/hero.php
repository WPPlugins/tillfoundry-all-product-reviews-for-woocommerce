<?php
/**
 * Testimonials hero: eyebrow, headline, intro and an optional photo.
 *
 * @var array $args {
 *     @type array $display Display options.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$display = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();

if ( '' === $display['title'] && '' === $display['eyebrow'] && '' === $display['intro'] ) {
	return;
}

$has_image = '' !== $display['hero_image'];
?>
<section class="awr-hero<?php echo $has_image ? ' awr-hero--image' : ''; ?>">
	<?php if ( $has_image ) : ?>
		<img
			class="awr-hero__image"
			src="<?php echo esc_url( $display['hero_image'] ); ?>"
			alt=""
			loading="eager"
			decoding="async"
			fetchpriority="high"
		/>
	<?php endif; ?>

	<div class="awr-hero__content">
		<?php if ( '' !== $display['eyebrow'] ) : ?>
			<p class="awr-eyebrow"><?php echo esc_html( $display['eyebrow'] ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $display['title'] ) : ?>
			<h2 class="awr-hero__title"><?php echo esc_html( $display['title'] ); ?></h2>
		<?php endif; ?>

		<?php if ( '' !== $display['intro'] ) : ?>
			<div class="awr-hero__intro"><?php echo wp_kses_post( wpautop( $display['intro'] ) ); ?></div>
		<?php endif; ?>
	</div>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
