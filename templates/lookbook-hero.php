<?php
/**
 * Lookbook hero: dark band with the community badge and the filter chips.
 *
 * @var array $args {
 *     @type array $display Display options.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$display = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();
?>
<section class="awr-lookbook-hero">
	<div class="awr-lookbook-hero__inner">
		<div class="awr-lookbook-hero__text">
			<?php if ( '' !== $display['eyebrow'] ) : ?>
				<p class="awr-lookbook-hero__badge">
					<span class="awr-lookbook-hero__badge-mark" aria-hidden="true"></span>
					<?php echo esc_html( $display['eyebrow'] ); ?>
				</p>
			<?php endif; ?>

			<?php if ( '' !== $display['title'] ) : ?>
				<h2 class="awr-lookbook-hero__title"><?php echo esc_html( $display['title'] ); ?></h2>
			<?php endif; ?>

			<?php if ( '' !== $display['intro'] ) : ?>
				<p class="awr-lookbook-hero__note"><?php echo esc_html( wp_strip_all_tags( $display['intro'] ) ); ?></p>
			<?php endif; ?>
		</div>
	</div>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
