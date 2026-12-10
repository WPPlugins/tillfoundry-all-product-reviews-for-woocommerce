<?php
/**
 * Shared review photos strip (opens in the lightbox).
 *
 * @var array $args {
 *     @type WP_Comment $review The review.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$review  = isset( $args['review'] ) ? $args['review'] : null;
$display = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();

if ( ! $review instanceof WP_Comment || 'yes' !== $display['show_photos'] ) {
	return;
}

$media = tillapr_get_review_images( $review );

if ( ! $media ) {
	return;
}

$gallery = array();

foreach ( $media as $item ) {
	$gallery[] = array(
		'type' => $item['type'],
		'src'  => $item['full'],
		'alt'  => $item['alt'],
	);
}
?>
<div class="awr-review__photos" data-awr-gallery="<?php echo esc_attr( (string) wp_json_encode( $gallery ) ); ?>">
	<?php foreach ( $media as $media_index => $item ) : ?>
		<button type="button" class="awr-photo awr-photo--<?php echo esc_attr( $item['type'] ); ?>" data-awr-photo="<?php echo esc_attr( (string) $media_index ); ?>">
			<?php if ( 'image' === $item['type'] && '' !== $item['thumb'] ) : ?>
				<?php
				/*
				 * A stored URL can fail to resolve: an imported review whose
				 * media was never copied, or an attachment removed from the
				 * uploads directory. Without a fallback the tile shows the
				 * browser's broken-image glyph plus the alt text. On error the
				 * whole tile is hidden; it stays in the DOM (only `display`
				 * changes) so the lightbox index of every other tile is
				 * unchanged, and the onerror guard stops a repeat error loop.
				 */
				?>
				<?php
				/*
				 * Build the tag as a string and escape it on output. The
				 * attributes from tillapr_attrs() are already escaped
				 * individually, but WordPress review wants the escaping to
				 * happen where the markup is echoed.
				 */
				$tillapr_img = '<img src="' . esc_url( $item['thumb'] ) . '" alt="' . esc_attr( $item['alt'] ) . '" onerror="this.onerror=null;this.parentNode.hidden=true;"' . tillapr_attrs( tillapr_review_image_attrs( $item, 'thumbnail' ) ) . ' />';

				echo wp_kses( $tillapr_img, tillapr_allowed_html() );
				?>
			<?php else : ?>
				<span class="awr-photo__play" aria-hidden="true"></span>
			<?php endif; ?>
			<span class="screen-reader-text">
				<?php
				printf(
					/* translators: 1: photo number, 2: total number of photos. */
					esc_html__( 'Open photo %1$s of %2$s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					esc_html( number_format_i18n( $media_index + 1 ) ),
					esc_html( number_format_i18n( count( $media ) ) )
				);
				?>
			</span>
		</button>
	<?php endforeach; ?>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
