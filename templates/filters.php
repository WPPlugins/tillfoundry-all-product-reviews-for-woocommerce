<?php
/**
 * Front-end filter bar.
 *
 * @var array $args {
 *     @type array  $query     Current query arguments.
 *     @type array  $display   Display options.
 *     @type string $base_url  Current page URL without pagination.
 *     @type array  $preserved Request arguments that must survive the form.
 *     @type bool   $has_reviews Whether the rendered list has any reviews.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$query     = isset( $args['query'] ) ? $args['query'] : array();
$display   = isset( $args['display'] ) ? $args['display'] : array();
$base_url  = isset( $args['base_url'] ) ? $args['base_url'] : '';
$preserved = isset( $args['preserved'] ) ? $args['preserved'] : array();

/*
 * On a no-results screen the empty panel carries the only "Clear filters"
 * control. Rendering the filter bar's reset as well put two identical actions
 * a few pixels apart in different treatments; default true keeps a template
 * included directly on the documented behaviour.
 */
$has_reviews = isset( $args['has_reviews'] ) ? (bool) $args['has_reviews'] : true;

$sort = $query['orderby'] . '-' . strtolower( $query['order'] );

$sort_options = array(
	'date-desc'   => __( 'Newest first', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	'date-asc'    => __( 'Oldest first', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	'rating-desc' => __( 'Highest rated first', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	'rating-asc'  => __( 'Lowest rated first', 'tillfoundry-all-product-reviews-for-woocommerce' ),
	'random'      => __( 'Random', 'tillfoundry-all-product-reviews-for-woocommerce' ),
);

$has_filters = $query['rating'] || '' !== $query['verified'] || '' !== $query['search'] || 'yes' === $query['photos'] || 'date-desc' !== $sort;

if ( 'random' === $query['orderby'] ) {
	$sort = 'random';
}
$instance = isset( $args['instance'] ) ? (string) $args['instance'] : 'awr-filters';
?>
<?php if ( ! empty( $args['categories'] ) ) : ?>
	<?php
	echo wp_kses(
		TILLAPR_Template::get(
			'category-chips',
			array(
				'categories' => $args['categories'],
				'query'      => $query,
			)
		),
		tillapr_allowed_html()
	);
	?>
<?php endif; ?>

<form class="awr-filters" method="get" action="<?php echo esc_url( $base_url ); ?>" data-awr-filters="1">
	<?php foreach ( $preserved as $key => $value ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" />
	<?php endforeach; ?>

	<div class="awr-filters__field">
		<label class="awr-filters__label" for="<?php echo esc_attr( $instance . '-rating' ); ?>"><?php esc_html_e( 'Rating', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
		<select id="<?php echo esc_attr( $instance . '-rating' ); ?>" name="tillapr_rating" data-awr-autosubmit="1">
			<option value=""><?php esc_html_e( 'All ratings', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
			<?php for ( $star = 5; $star >= 1; $star-- ) : ?>
				<option value="<?php echo esc_attr( $star ); ?>" <?php selected( (int) $query['rating'], $star ); ?>>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: number of stars. */
							_n( '%s star', '%s stars', $star, 'tillfoundry-all-product-reviews-for-woocommerce' ),
							number_format_i18n( $star )
						)
					);
					?>
				</option>
			<?php endfor; ?>
		</select>
	</div>

	<div class="awr-filters__field">
		<label class="awr-filters__label" for="<?php echo esc_attr( $instance . '-sort' ); ?>"><?php esc_html_e( 'Sort', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
		<select id="<?php echo esc_attr( $instance . '-sort' ); ?>" name="tillapr_sort" data-awr-autosubmit="1">
			<?php foreach ( $sort_options as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $sort, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>

	<label class="awr-filters__field awr-filters__field--check">
		<input type="checkbox" name="tillapr_verified" value="yes" <?php checked( $query['verified'], 'yes' ); ?> data-awr-autosubmit="1" />
		<span class="awr-filters__label"><?php esc_html_e( 'Verified owners only', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
	</label>

	<?php if ( isset( $display['show_photo_filter'] ) && 'yes' === $display['show_photo_filter'] ) : ?>
		<label class="awr-filters__field awr-filters__field--check">
			<input type="checkbox" name="tillapr_photos" value="yes" <?php checked( $query['photos'], 'yes' ); ?> data-awr-autosubmit="1" />
			<span class="awr-filters__label"><?php esc_html_e( 'With photos only', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
		</label>
	<?php endif; ?>

	<?php if ( isset( $display['show_search'] ) && 'yes' === $display['show_search'] ) : ?>
		<div class="awr-filters__field awr-filters__field--search">
			<label class="awr-filters__label" for="<?php echo esc_attr( $instance . '-search' ); ?>"><?php esc_html_e( 'Search', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
			<input type="search" id="<?php echo esc_attr( $instance . '-search' ); ?>" name="tillapr_search" value="<?php echo esc_attr( $query['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search reviews…', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>" />
		</div>
	<?php endif; ?>

	<button type="submit" class="awr-filters__submit"><?php esc_html_e( 'Apply filters', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></button>

	<?php
	if ( $has_filters && $has_reviews ) :
		/*
		 * Carry the same non-filter request arguments the form already submits
		 * as hidden fields above. Href-ing the bare $base_url (the clean
		 * permalink) would drop them, unlike the empty-state "Clear filters"
		 * link in list.php, which preserves them too.
		 */
		$tillapr_reset_url = add_query_arg( $preserved, $base_url );
		?>
		<a class="awr-filters__reset" href="<?php echo esc_url( $tillapr_reset_url ); ?>"><?php esc_html_e( 'Clear filters', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
	<?php endif; ?>
</form>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
