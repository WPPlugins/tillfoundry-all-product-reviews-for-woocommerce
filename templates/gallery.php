<?php
/**
 * Customer photo gallery.
 *
 * Every photo attached to the reviews on this page, in one wall. The images open
 * in the same lightbox as the review cards.
 *
 * @var array $args {
 *     @type WP_Comment[] $reviews Reviews to collect photos from.
 *     @type string       $tillapr_title   Optional heading.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$reviews       = isset( $args['reviews'] ) ? $args['reviews'] : array();
$tillapr_title = isset( $args['title'] ) ? (string) $args['title'] : '';

$photos = array();

foreach ( $reviews as $review ) {
	foreach ( tillapr_get_review_images( $review ) as $item ) {
		if ( 'image' === $item['type'] && '' !== $item['thumb'] ) {
			$photos[] = array(
				'type'  => $item['type'],
				'src'   => $item['full'],
				'thumb' => $item['thumb'],
				'alt'   => $item['alt'],
			);
		}
	}
}

if ( count( $photos ) < 2 ) {
	return;
}

$gallery = array();

foreach ( $photos as $photo ) {
	$gallery[] = array(
		'type' => $photo['type'],
		'src'  => $photo['src'],
		'alt'  => $photo['alt'],
	);
}
?>
<section class="awr-gallery">
	<?php if ( '' !== $tillapr_title ) : ?>
		<h3 class="awr-gallery__title"><?php echo esc_html( $tillapr_title ); ?></h3>
	<?php endif; ?>

	<div class="awr-gallery__grid" data-awr-gallery="<?php echo esc_attr( (string) wp_json_encode( $gallery ) ); ?>">
		<?php foreach ( $photos as $index => $photo ) : ?>
			<button type="button" class="awr-gallery__item" data-awr-photo="<?php echo esc_attr( (string) $index ); ?>">
				<img src="<?php echo esc_url( $photo['thumb'] ); ?>" alt="<?php echo esc_attr( $photo['alt'] ); ?>" loading="lazy" decoding="async" onerror="this.onerror=null;this.parentNode.hidden=true;" />
				<span class="screen-reader-text">
					<?php
					printf(
						/* translators: 1: photo number, 2: total number of photos. */
						esc_html__( 'Open photo %1$s of %2$s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						esc_html( number_format_i18n( $index + 1 ) ),
						esc_html( number_format_i18n( count( $photos ) ) )
					);
					?>
				</span>
			</button>
		<?php endforeach; ?>
	</div>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
