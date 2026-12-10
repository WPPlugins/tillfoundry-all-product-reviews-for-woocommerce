<?php
/**
 * Customer Stories gallery: customer photos with a caption over each one.
 *
 * @var array $args {
 *     @type WP_Comment[] $reviews Reviews to collect photos from.
 *     @type string       $tillapr_title   Optional heading.
 *     @type string       $note    Optional note beside the heading.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$reviews       = isset( $args['reviews'] ) ? $args['reviews'] : array();
$tillapr_title = isset( $args['title'] ) ? (string) $args['title'] : '';
$note          = isset( $args['note'] ) ? (string) $args['note'] : '';

$photos = array();

foreach ( $reviews as $review ) {
	foreach ( tillapr_get_review_images( $review ) as $item ) {
		if ( 'image' !== $item['type'] || '' === $item['thumb'] ) {
			continue;
		}

		$photos[] = array(
			'type'    => $item['type'],
			'src'     => $item['full'],
			'thumb'   => $item['thumb'],
			'alt'     => $item['alt'],
			'caption' => $review->comment_author,
			'note'    => get_the_title( (int) $review->comment_post_ID ),
		);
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
<section class="awr-cust-gallery">
	<?php if ( '' !== $tillapr_title || '' !== $note ) : ?>
		<div class="awr-cust-gallery__head">
			<?php if ( '' !== $tillapr_title ) : ?>
				<h3 class="awr-cust-gallery__title"><?php echo esc_html( $tillapr_title ); ?></h3>
			<?php endif; ?>

			<?php if ( '' !== $note ) : ?>
				<p class="awr-cust-gallery__note"><?php echo esc_html( $note ); ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="awr-cust-gallery__grid" data-awr-gallery="<?php echo esc_attr( (string) wp_json_encode( $gallery ) ); ?>">
		<?php foreach ( $photos as $index => $photo ) : ?>
			<figure class="awr-cust-shot">
				<button type="button" class="awr-cust-shot__open" data-awr-photo="<?php echo esc_attr( (string) $index ); ?>">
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

				<figcaption class="awr-cust-shot__caption">
					<span class="awr-cust-shot__by"><?php echo esc_html( $photo['caption'] ); ?></span>
					<?php if ( '' !== $photo['note'] ) : ?>
						<span class="awr-cust-shot__product"><?php echo esc_html( $photo['note'] ); ?></span>
					<?php endif; ?>
				</figcaption>
			</figure>
		<?php endforeach; ?>
	</div>
</section>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
