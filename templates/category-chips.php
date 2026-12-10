<?php
/**
 * Category chips for the Stories design.
 *
 * Real product categories taken from the reviews being shown. Each chip is a
 * link, so filtering works without JavaScript, and the active chip is marked
 * with aria-current.
 *
 * @var array $args {
 *     @type array $categories Categories with name, slug and count.
 *     @type array $query      Current query arguments.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$categories = isset( $args['categories'] ) ? $args['categories'] : array();
$query      = isset( $args['query'] ) ? $args['query'] : array();

if ( ! $categories ) {
	return;
}

$current = isset( $query['category'] ) ? (string) $query['category'] : '';

/**
 * Build the URL for one chip.
 *
 * The current query is the state to keep; the chip only changes the category.
 * Building from the bare permalink would drop the rating, search, product scope
 * and sort the customer already chose.
 *
 * @param string $slug Category slug, or an empty string for "all".
 * @return string
 */
$chip_url = static function ( $slug ) use ( $query ) {
	return TILLAPR_Shortcode::filter_url(
		$query,
		array( 'tillapr_category' => '' === $slug ? null : $slug )
	);
};
?>
<nav class="awr-chips" aria-label="<?php esc_attr_e( 'Filter stories by category', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>">
	<a class="awr-chip<?php echo '' === $current ? ' is-active' : ''; ?>" href="<?php echo esc_url( $chip_url( '' ) ); ?>"<?php echo '' === $current ? ' aria-current="true"' : ''; ?>>
		<?php esc_html_e( 'All stories', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
	</a>

	<?php foreach ( $categories as $category ) : ?>
		<?php $is_active = ( $current === $category['slug'] ); ?>
		<a class="awr-chip<?php echo $is_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $chip_url( $category['slug'] ) ); ?>"<?php echo $is_active ? ' aria-current="true"' : ''; ?>>
			<?php echo esc_html( $category['name'] ); ?>
			<span class="awr-chip__count"><?php echo esc_html( number_format_i18n( $category['count'] ) ); ?></span>
		</a>
	<?php endforeach; ?>
</nav>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
