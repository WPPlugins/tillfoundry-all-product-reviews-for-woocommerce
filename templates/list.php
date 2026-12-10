<?php
/**
 * The review list, its counter and its pagination.
 *
 * @var array $args {
 *     @type array  $result    Query result.
 *     @type array  $query     Current query arguments.
 *     @type array  $display   Display options.
 *     @type string $base_url  Current page URL without pagination.
 *     @type array  $preserved Request arguments that must survive pagination.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$result    = isset( $args['result'] ) ? $args['result'] : array();
$query     = isset( $args['query'] ) ? $args['query'] : array();
$display   = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();
$base_url  = isset( $args['base_url'] ) ? $args['base_url'] : '';
$preserved = isset( $args['preserved'] ) ? $args['preserved'] : array();

/*
 * Default true keeps a template included directly on the documented filter
 * behaviour. The renderer passes false when the filter is fixed by the
 * shortcode/block (or by the lookbook's photo requirement), where clearing the
 * URL cannot reach the unfiltered list and the link would do nothing.
 */
$filters_clearable = isset( $args['filters_clearable'] ) ? (bool) $args['filters_clearable'] : true;

$layout  = TILLAPR_Settings::sanitize_layout( isset( $display['layout'] ) ? $display['layout'] : 'list' );
$masonry = isset( $display['masonry'] ) ? $display['masonry'] : 'no';

/*
 * The empty-state hint may only name controls the visitor can actually see.
 * The search field renders only when both the filter bar and search are
 * enabled, and the rating control renders with the filter bar.
 */
$filters_visible = ( 'yes' === $display['show_filters'] );
$search_visible  = ( $filters_visible && 'yes' === $display['show_search'] );

$total            = (int) $result['total'];
$tillapr_page     = max( 1, (int) $result['page'] );
$tillapr_per_page = max( 1, (int) $result['per_page'] );
$tillapr_pages    = (int) $result['pages'];

$from = $total ? ( ( $tillapr_page - 1 ) * $tillapr_per_page ) + 1 : 0;
$to   = min( $total, $tillapr_page * $tillapr_per_page );

/*
 * The featured template is rendered only for the first item of page one, when
 * the design has one and the owner has left show_featured on. The wall needs
 * that fact as a class: without it the stylesheet would make the first card of
 * page two, or of a page with the featured story turned off, span every column
 * even though it is an ordinary card.
 */
$has_featured = (
	'yes' === $display['show_featured']
	&& 1 === $tillapr_page
	&& in_array( $layout, array( 'journal', 'customer-stories' ), true )
	&& ! empty( $result['reviews'] )
);

if ( $total < 1 ) {
	$count_text = __( 'No reviews found.', 'tillfoundry-all-product-reviews-for-woocommerce' );
} else {
	$count_text = sprintf(
		/* translators: 1: first review number, 2: last review number, 3: total number of reviews. */
		_n( 'Showing %1$s–%2$s of %3$s review', 'Showing %1$s–%2$s of %3$s reviews', $total, 'tillfoundry-all-product-reviews-for-woocommerce' ),
		number_format_i18n( $from ),
		number_format_i18n( $to ),
		number_format_i18n( $total )
	);
}

/*
 * Pagination "none" asks for every review at once, but the query layer caps a
 * single page at 200 (TILLAPR_Reviews::parse_args()). When a store has more than
 * that, say so and offer a working link into the paginated view instead of
 * silently dropping the tail.
 */
$tillapr_capped        = ( 'none' === $display['pagination'] && $total > $tillapr_per_page );
$tillapr_paginated_url = '';

if ( $tillapr_capped ) {
	$tillapr_paginated_url = TILLAPR_Shortcode::filter_url(
		TILLAPR_Reviews::parse_args( $query ),
		array( 'tillapr_pagination' => 'numbers' )
	);
}
?>
<div class="awr-list-wrap">
	<?php if ( ! empty( $result['reviews'] ) ) : ?>
		<?php if ( 'yes' === $display['show_grid_head'] && 'testimonials' === $layout && '' !== $display['grid_title'] ) : ?>
			<div class="awr-section-head">
				<p class="awr-eyebrow"><?php esc_html_e( 'What our customers say', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></p>
				<h3 class="awr-section-head__title"><?php echo esc_html( $display['grid_title'] ); ?></h3>
			</div>
		<?php endif; ?>

		<?php if ( 'yes' === $display['show_count'] ) : ?>
			<p class="awr-list-count" data-awr-count="1" data-total="<?php echo esc_attr( $total ); ?>" data-per-page="<?php echo esc_attr( $tillapr_per_page ); ?>" data-page="<?php echo esc_attr( $tillapr_page ); ?>">
				<?php echo esc_html( $count_text ); ?>
			</p>
		<?php endif; ?>

		<ul
			class="awr-list awr-list--<?php echo esc_attr( $layout ); ?><?php echo 'yes' === $masonry ? ' awr-list--masonry' : ''; ?><?php echo $has_featured ? ' awr-list--has-featured' : ''; ?>"
			data-awr-list="1"
			data-awr-layout="<?php echo esc_attr( $layout ); ?>"
			<?php if ( 'yes' === $masonry ) : ?>
				data-awr-masonry="1"
			<?php endif; ?>
		>
			<?php
			/*
			 * The items are escaped at their own sinks and sanitised once at
			 * TILLAPR_Shortcode::output(). A wp_kses() pass here re-parsed the
			 * whole list a second time.
			 */
			$tillapr_list_items = TILLAPR_Template::get(
				'list-items',
				array(
					'reviews'  => $result['reviews'],
					'query'    => $query,
					'display'  => $display,
					'featured' => $has_featured,
				)
			);

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitised once by TILLAPR_Shortcode::output().
			echo $tillapr_list_items;
			?>
		</ul>
	<?php else : ?>
		<?php
		$filtered = TILLAPR_Reviews::has_active_filters( $query );
		$defaults = TILLAPR_Reviews::display_defaults();
		$custom   = ( $display['empty_message'] !== $defaults['empty_message'] );

		/*
		 * The filter specific wording only stands in for the default message: a
		 * message the store owner wrote always wins. The lookbook always
		 * requires a photo, so when its photo requirement cannot be cleared the
		 * generic filter message would blame controls the visitor cannot see;
		 * explain the photo requirement instead and offer no dead link.
		 */
		if ( $custom ) {
			$message = $display['empty_message'];
		} elseif ( 'lookbook' === $layout && ! $filters_clearable ) {
			$message = __( 'No photo reviews yet.', 'tillfoundry-all-product-reviews-for-woocommerce' );
		} elseif ( $filtered ) {
			$message = __( 'No reviews match these filters.', 'tillfoundry-all-product-reviews-for-woocommerce' );
		} else {
			$message = $display['empty_message'];
		}

		// Clearing the filters keeps only the request arguments that are not
		// review filters: preserved_args() drops every `tillapr_*` control, so
		// add_query_arg() below cannot write an active filter straight back into
		// the "Clear filters" URL. The shuffle seed is deliberately dropped so
		// clearing the filters draws a fresh random order.
		$keep = TILLAPR_Shortcode::preserved_args();
		unset( $keep['tillapr_seed'] );

		$clear_url = add_query_arg(
			$keep,
			remove_query_arg(
				array( 'tillapr_rating', 'tillapr_verified', 'tillapr_photos', 'tillapr_search', 'tillapr_category', 'tillapr_product', 'tillapr_page', 'tillapr_sort', 'tillapr_orderby', 'tillapr_order', 'tillapr_seed' ),
				$base_url
			)
		);
		?>
		<div class="awr-empty">
			<span class="awr-empty__mark" aria-hidden="true"><?php echo wp_kses( tillapr_get_icon( 'search' ), tillapr_svg_allowed_html() ); ?></span>
			<p class="awr-empty__title"><?php echo esc_html( $message ); ?></p>

			<?php if ( 'lookbook' === $layout && ! $filters_clearable && ! $custom ) : ?>
				<p class="awr-empty__hint"><?php esc_html_e( 'Reviews with customer photos will appear here.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></p>
			<?php elseif ( $filtered && $filters_clearable ) : ?>
				<p class="awr-empty__hint">
					<?php if ( $search_visible ) : ?>
						<?php esc_html_e( 'Try another rating or search term, or clear the filters to see every review.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
					<?php elseif ( $filters_visible ) : ?>
						<?php esc_html_e( 'Try another rating, or clear the filters to see every review.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Clear the filters to see every review.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
					<?php endif; ?>
				</p>
				<a class="awr-empty__action" href="<?php echo esc_url( $clear_url ); ?>"><?php esc_html_e( 'Clear filters', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php
	$pagination = '';

	if ( $tillapr_pages > 1 && 'numbers' === $display['pagination'] ) {
		$base      = remove_query_arg( 'tillapr_page', $base_url );
		$base      = add_query_arg( $preserved, $base );
		$separator = ( false === strpos( $base, '?' ) ) ? '?' : '&';

		$pagination = paginate_links(
			array(
				'base'      => $base . $separator . 'tillapr_page=%#%',
				'format'    => '',
				'current'   => $tillapr_page,
				'total'     => $tillapr_pages,
				'mid_size'  => 2,

				/*
				 * paginate_links() gives the prev/next links only the arrow as
				 * their accessible name. Add a translated screen-reader label
				 * and hide the decorative arrow from assistive technology; the
				 * visible control is unchanged.
				 */
				'prev_text' => '<span class="screen-reader-text">' . esc_html__( 'Previous page', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</span><span aria-hidden="true">&lsaquo;</span>',
				'next_text' => '<span class="screen-reader-text">' . esc_html__( 'Next page', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</span><span aria-hidden="true">&rsaquo;</span>',
				'type'      => 'plain',
			)
		);
	}
	?>
	<p class="screen-reader-text" role="status" aria-live="polite" data-awr-status="1"></p>

	<?php if ( $tillapr_capped ) : ?>
		<p class="awr-list-notice" role="status">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of reviews shown, 2: total number of reviews. */
					__( 'Showing first %1$s of %2$s reviews. This list is set to show every review at once, so the rest are not shown on this page.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					number_format_i18n( $tillapr_per_page ),
					number_format_i18n( $total )
				)
			);
			?>
			<a class="awr-list-notice__action" href="<?php echo esc_url( $tillapr_paginated_url ); ?>"><?php esc_html_e( 'Switch to numbered pages', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
		</p>
	<?php endif; ?>

	<?php if ( $total > 0 ) : ?>
	<div class="awr-footer" data-awr-footer="1">
		<?php if ( $pagination ) : ?>
			<nav class="awr-pagination" aria-label="<?php esc_attr_e( 'Reviews pagination', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>"><?php echo wp_kses_post( $pagination ); ?></nav>
		<?php elseif ( $tillapr_page < $tillapr_pages && 'loadmore' === $display['pagination'] ) : ?>
			<?php
			/*
			 * Rendered as a link to the next page, not a button: with
			 * JavaScript off the visitor still pages through the list, and
			 * reviews.js upgrades the click to an AJAX append when it runs.
			 */
			$next_url = add_query_arg(
				array_merge( $preserved, array( 'tillapr_page' => $tillapr_page + 1 ) ),
				remove_query_arg( 'tillapr_page', $base_url )
			);
			?>
			<?php
			/*
			 * The AJAX endpoint caps a public page at the saved reviews-per-page
			 * setting, which can differ from this instance's per_page. reviews.js
			 * compares data-per-page with the response and falls back to this real
			 * link instead of appending a mismatched page that would repeat or skip
			 * reviews.
			 */
			?>
			<a
				class="awr-loadmore"
				href="<?php echo esc_url( $next_url ); ?>"
				data-awr-load-more="1"
				data-page="<?php echo esc_attr( $tillapr_page + 1 ); ?>"
				data-per-page="<?php echo esc_attr( $tillapr_per_page ); ?>"
				data-args="<?php echo esc_attr( (string) wp_json_encode( $query ) ); ?>"
				data-show-product="<?php echo esc_attr( $display['show_product'] ); ?>"
				data-show-avatar="<?php echo esc_attr( $display['show_avatar'] ); ?>"
				data-show-date="<?php echo esc_attr( $display['show_date'] ); ?>"
				data-show-rating="<?php echo esc_attr( $display['show_rating'] ); ?>"
				data-show-content="<?php echo esc_attr( $display['show_content'] ); ?>"
				data-show-photos="<?php echo esc_attr( $display['show_photos'] ); ?>"
				data-show-verified="<?php echo esc_attr( $display['show_verified'] ); ?>"
				data-show-permalink="<?php echo esc_attr( $display['show_permalink'] ); ?>"
				data-layout="<?php echo esc_attr( $layout ); ?>"
				data-columns="<?php echo esc_attr( (int) $display['columns'] ); ?>"
			><?php esc_html_e( 'Load more reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
			<span class="awr-loadmore__done" hidden><?php esc_html_e( 'No more reviews to load.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
