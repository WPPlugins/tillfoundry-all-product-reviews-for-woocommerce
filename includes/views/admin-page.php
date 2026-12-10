<?php
/**
 * Admin screen markup for the "All Reviews" page.
 *
 * @var array $view View data prepared by TILLAPR_Admin::render_page().
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This view is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$filters  = $view['filters'];
$result   = $view['result'];
$stats    = $view['stats'];
$products = $view['products'];
$statuses = isset( $stats['statuses'] ) ? $stats['statuses'] : array();

$categories       = isset( $view['categories'] ) ? $view['categories'] : array();
$current_category = (string) $filters['category'];
$category_in_list = ( '' !== $current_category && isset( $categories[ $current_category ] ) );

/*
 * A category can be linked to directly (e.g. from a bookmark) that is not in
 * the (capped) dropdown. Resolve its label so the select still reflects the
 * active filter instead of silently falling back to "All categories".
 */
$current_category_label = '';

if ( '' !== $current_category && ! $category_in_list ) {
	$current_term = get_term_by(
		ctype_digit( $current_category ) ? 'id' : 'slug',
		$current_category,
		'product_cat'
	);

	if ( $current_term ) {
		$current_category_label = $current_term->name;
	} else {
		$current_category_label = $current_category;
	}
}

$total_reviews = array_sum( array_map( 'intval', $statuses ) );

/*
 * A permanent-delete request renders a focused confirmation screen. Resolve
 * the wording once here so both the page heading and the confirmation section
 * describe the same action, and so the normal list controls can be withheld
 * while the user is confirming.
 */
$confirmation        = TILLAPR_Admin::pending_confirmation();
$confirmation_title  = $confirmation
	? ( $confirmation['single']
		? __( 'Delete review permanently', 'tillfoundry-all-product-reviews-for-woocommerce' )
		: __( 'Delete reviews permanently', 'tillfoundry-all-product-reviews-for-woocommerce' ) )
	: '';
$confirmation_notice = $confirmation
	? ( $confirmation['single']
		? __( 'Delete this review permanently? This cannot be undone. The customer photos attached to this review will also be deleted.', 'tillfoundry-all-product-reviews-for-woocommerce' )
		: __( 'Delete the selected reviews permanently? This cannot be undone. Customer photos attached to these reviews will also be deleted.', 'tillfoundry-all-product-reviews-for-woocommerce' ) )
	: '';

/*
 * Build the heading once. The version label belongs beside the normal title,
 * but not on the focused delete confirmation: at 380px it wrapped onto its own
 * line and made an irreversible action's heading read as unfinished. Keeping
 * the whole heading in one string preserves the exact `All Reviews <span>`
 * markup the screen's regression test checks, without conditional whitespace.
 */
$heading = esc_html( $confirmation ? $confirmation_title : __( 'All Reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ) );

if ( ! $confirmation ) {
	$heading .= ' <span class="description">' . esc_html( TILLAPR_Admin::version_label() ) . '</span>';
}

/*
 * The filter card collapses behind a disclosure on phones. Count the filters
 * that are actually narrowing the list so the summary can say so while the
 * form is closed; ordering and page size are display choices, not filters.
 */
$active_filter_count = 0;

foreach ( array( 'search', 'category', 'verified', 'photos' ) as $tillapr_filter_key ) {
	if ( '' !== (string) $filters[ $tillapr_filter_key ] ) {
		++$active_filter_count;
	}
}

if ( ! empty( $filters['product_id'] ) ) {
	++$active_filter_count;
}

if ( ! empty( $filters['rating'] ) ) {
	++$active_filter_count;
}

if ( isset( $filters['status'] ) && ! in_array( (string) $filters['status'], array( '', 'all' ), true ) ) {
	++$active_filter_count;
}

/*
 * A store that has no reviews at all is a different state from a filter that
 * matched nothing. The status counts are scoped to the non-status filters, so
 * a zero total with no active filter means the corpus itself is empty: the
 * first-time owner needs to be told the plugin is working and waiting for
 * reviews, not that their search excluded everything. Reset is pointless in
 * that state because there is nothing to clear.
 */
$empty_store = ( 0 === (int) $total_reviews && 0 === $active_filter_count );

/*
 * Offer only the bulk actions that apply to the reviews this status filter can
 * return, the way WordPress core scopes its comments list. A "Restore from
 * trash" action on the All statuses view would otherwise run against approved
 * reviews and (through wp_untrash_comment()'s missing-meta fallback) demote
 * them to Pending, which is exactly what moderate() now refuses as a no-op.
 */
$bulk_actions = TILLAPR_Admin::bulk_actions_for_status( (string) $filters['status'] );

/**
 * Build the pagination markup.
 *
 * The base URL is assembled by hand so the %#% placeholder reaches
 * paginate_links() untouched.
 *
 * @return string
 */
$render_pagination = static function () use ( $filters, $result ) {
	if ( $result['pages'] <= 1 ) {
		return '';
	}

	$base = remove_query_arg( 'paged', TILLAPR_Admin::page_url() );
	$base = $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . 'paged=%#%';

	$links = paginate_links(
		array(
			'base'      => $base,
			'format'    => '',
			'current'   => max( 1, (int) $filters['paged'] ),
			'total'     => (int) $result['pages'],

			/*
			 * The arrow alone is not a useful accessible name. Pair it with a
			 * translated screen-reader label; the visible arrow is unchanged
			 * and hidden from assistive technology so it is not read twice.
			 */
			'prev_text' => '<span class="screen-reader-text">' . esc_html__( 'Previous page', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</span><span aria-hidden="true">&lsaquo;</span>',
			'next_text' => '<span class="screen-reader-text">' . esc_html__( 'Next page', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</span><span aria-hidden="true">&rsaquo;</span>',
			'type'      => 'plain',
		)
	);

	if ( ! $links ) {
		return '';
	}

	return '<span class="displaying-num">' . esc_html( sprintf( /* translators: %s: number of reviews. */ _n( '%s review', '%s reviews', $result['total'], 'tillfoundry-all-product-reviews-for-woocommerce' ), number_format_i18n( $result['total'] ) ) ) . '</span>' . $links;
};

$cards = array(
	array(
		'key'   => 'all',
		'label' => __( 'All reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'value' => $total_reviews,
	),
	array(
		'key'   => 'approve',
		'label' => __( 'Approved', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'value' => isset( $statuses['approve'] ) ? (int) $statuses['approve'] : 0,
	),
	array(
		'key'   => 'hold',
		'label' => __( 'Pending', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'value' => isset( $statuses['hold'] ) ? (int) $statuses['hold'] : 0,
	),
	array(
		'key'   => 'spam',
		'label' => __( 'Spam', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'value' => isset( $statuses['spam'] ) ? (int) $statuses['spam'] : 0,
	),
	array(
		'key'   => 'trash',
		'label' => __( 'Trash', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		'value' => isset( $statuses['trash'] ) ? (int) $statuses['trash'] : 0,
	),
);
?>
<div class="wrap tillapr-admin">
	<?php
	/*
	 * The version the store is on, beside the title, from TILLAPR_Admin::version_label() — the same
	 * label the admin footer appends on this screen. Support asks for this number first, and the
	 * answer belongs on the page rather than in Plugins → Installed Plugins. `description` is core's
	 * small-print class (`span.description` is 13px in wp-admin/css/edit.css), so no plugin CSS is
	 * added for it. It sits inside the `h1` rather than after it so the heading stays the element
	 * immediately before the first `.page-title-action`: core's
	 * `.wrap .wp-heading-inline + .page-title-action { margin-left: 0 }` is what lines the buttons
	 * up with the title, and a sibling in between would silently drop that rule.
	 */
	?>
	<h1 class="wp-heading-inline"><?php echo wp_kses( $heading, array( 'span' => array( 'class' => true ) ) ); ?></h1>

	<?php if ( ! $confirmation ) : ?>
		<?php if ( $view['reviews_page'] && 'publish' === get_post_status( $view['reviews_page'] ) ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( (string) get_permalink( $view['reviews_page'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View reviews page', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
	<?php endif; ?>

		<?php
		/*
		* The export follows the active filters (args_from_filters()), so the
		* label must say so: a user who set filters and clicked a generic
		* "Export CSV" would silently receive a partial file.
		*/
		$export_label = ! empty( $view['export_filtered'] )
		? __( 'Export filtered reviews', 'tillfoundry-all-product-reviews-for-woocommerce' )
		: __( 'Export CSV', 'tillfoundry-all-product-reviews-for-woocommerce' );
		$export_title = ! empty( $view['export_filtered'] )
		? sprintf(
			/* translators: %s: number of reviews matching the current filters. */
			__( 'Export the %s reviews matching the current filters.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			number_format_i18n( (int) $result['total'] )
		)
		: __( 'Export every review as a CSV file.', 'tillfoundry-all-product-reviews-for-woocommerce' );
		?>
	<a class="page-title-action" href="<?php echo esc_url( $view['export_url'] ); ?>" title="<?php echo esc_attr( $export_title ); ?>"><?php echo esc_html( $export_label ); ?></a>

		<?php if ( ! empty( $view['settings_url'] ) ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( $view['settings_url'] ); ?>"><?php esc_html_e( 'Review Page settings', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
	<?php endif; ?>

	<hr class="wp-header-end" />

		<?php if ( ! TILLAPR_Plugin::is_woocommerce_active() ) : ?>
		<div class="notice notice-warning"><p><?php esc_html_e( 'WooCommerce is not active. Reviews are still listed below, but product links, product names and other product details may be incomplete until it is active.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></p></div>
	<?php endif; ?>
	<?php endif; ?>

	<?php
	/*
	 * Permanent deletion is a two-step, server-rendered journey: following the
	 * delete link or submitting a bulk delete lands here, and only the POST
	 * from this form calls wp_delete_comment(). With JavaScript disabled the
	 * first step still cannot delete anything, and the second step still shows
	 * exactly which reviews are about to go.
	 */
	?>

	<?php if ( $confirmation ) : ?>
		<?php
		$confirmation_reviews = array();

		foreach ( $confirmation['ids'] as $confirmation_id ) {
			$confirmation_review = get_comment( (int) $confirmation_id );

			if ( $confirmation_review ) {
				$confirmation_reviews[] = $confirmation_review;
			}
		}

		$confirmation_shown = array_slice( $confirmation_reviews, 0, 10 );
		?>
		<section class="awr-confirm" aria-labelledby="awr-confirm-title" aria-describedby="awr-confirm-notice">
			<h2 class="awr-confirm__title" id="awr-confirm-title"><?php echo esc_html( $confirmation_title ); ?></h2>
			<p class="awr-confirm__notice" id="awr-confirm-notice"><?php echo esc_html( $confirmation_notice ); ?></p>

			<?php if ( $confirmation_shown ) : ?>
				<ul class="awr-confirm__list">
					<?php foreach ( $confirmation_shown as $confirmation_review ) : ?>
						<li>
							<strong><?php echo esc_html( $confirmation_review->comment_author ); ?></strong>
							&mdash;
							<?php echo esc_html( wp_trim_words( $confirmation_review->comment_content, 20, '…' ) ); ?>
						</li>
					<?php endforeach; ?>
					<?php if ( count( $confirmation_reviews ) > count( $confirmation_shown ) ) : ?>
						<li>
							<?php
							printf(
								/* translators: %s: number of additional reviews. */
								esc_html__( 'and %s more', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								esc_html( number_format_i18n( count( $confirmation_reviews ) - count( $confirmation_shown ) ) )
							);
							?>
						</li>
					<?php endif; ?>
				</ul>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( TILLAPR_Admin::page_url() ); ?>">
				<?php wp_nonce_field( 'tillapr_confirm_delete', 'tillapr_confirm_nonce' ); ?>
				<input type="hidden" name="tillapr_confirm_delete" value="1" />

				<?php foreach ( $confirmation['ids'] as $confirmation_id ) : ?>
					<input type="hidden" name="reviews[]" value="<?php echo esc_attr( (string) $confirmation_id ); ?>" />
				<?php endforeach; ?>

				<p class="awr-confirm__actions">
					<?php
					/*
					 * Deletion is irreversible, so it gets the destructive red
					 * treatment rather than the primary blue it shared with
					 * Save. Cancel stays a neutral secondary control.
					 */
					?>
					<button type="submit" class="button awr-confirm__delete"><?php esc_html_e( 'Delete permanently', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></button>
					<a class="button" href="<?php echo esc_url( TILLAPR_Admin::page_url() ); ?>"><?php esc_html_e( 'Cancel', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
				</p>
			</form>
		</section>
	<?php endif; ?>

	<?php if ( ! $confirmation ) : ?>
	<div class="awr-cards">
		<?php foreach ( $cards as $card ) : ?>
			<?php $card_active = ( $card['key'] === $filters['status'] ); ?>
			<a class="awr-card<?php echo $card_active ? ' is-active' : ''; ?>"<?php echo $card_active ? ' aria-current="true"' : ''; ?> href="
			<?php
			echo esc_url(
				TILLAPR_Admin::page_url(
					array(
						'status' => $card['key'],
						'paged'  => null,
					)
				)
			);
			?>
								">
				<span class="awr-card__value"><?php echo esc_html( number_format_i18n( $card['value'] ) ); ?></span>
				<span class="awr-card__label"><?php echo esc_html( $card['label'] ); ?></span>
			</a>
		<?php endforeach; ?>

		<div class="awr-card awr-card--static">
			<?php
			/*
			 * An empty result set has no average at all. Printing "0.00" reads
			 * as a real zero-star average, so show an em dash and omit the star
			 * row until at least one matched review carries a rating.
			 */
			$has_average = ! empty( $view['average_rated'] );
			?>
			<span class="awr-card__value"><?php echo $has_average ? esc_html( number_format_i18n( $view['average'], 2 ) ) : esc_html( '—' ); ?></span>
			<span class="awr-card__label">
				<?php
				echo esc_html(
					! empty( $view['average_scoped'] )
						? __( 'Average rating (filtered)', 'tillfoundry-all-product-reviews-for-woocommerce' )
						: __( 'Average rating (approved)', 'tillfoundry-all-product-reviews-for-woocommerce' )
				);
				?>
			</span>
			<span class="awr-card__caption<?php echo esc_attr( ! empty( $view['average_scoped'] ) ? ' awr-card__caption--scoped' : '' ); ?>">
				<?php
				echo esc_html(
					! empty( $view['average_scoped'] )
						? __( 'Matches the current filters', 'tillfoundry-all-product-reviews-for-woocommerce' )
						: __( 'Storefront — not a filter', 'tillfoundry-all-product-reviews-for-woocommerce' )
				);
				?>
			</span>
			<?php if ( $has_average ) : ?>
				<?php echo wp_kses( tillapr_get_star_html( $view['average'], $view['average_rated'] ), tillapr_allowed_html() ); ?>
			<?php endif; ?>
		</div>
	</div>

	<div class="tillapr-admin__summary">
		<?php for ( $star = 5; $star >= 1; $star-- ) : ?>
			<?php
			$bar_active = ( (int) $filters['rating'] === $star );
			$bar_count  = isset( $stats['counts'][ $star ] ) ? (int) $stats['counts'][ $star ] : 0;
			?>
			<?php if ( 0 === $bar_count ) : ?>
				<?php // A zero count has no results to show, so it is not a control. ?>
				<span class="awr-bar awr-bar--empty<?php echo $bar_active ? ' is-active' : ''; ?>">
			<?php else : ?>
				<a class="awr-bar<?php echo $bar_active ? ' is-active' : ''; ?>"<?php echo $bar_active ? ' aria-current="true"' : ''; ?> href="
				<?php
				echo esc_url(
					TILLAPR_Admin::page_url(
						array(
							'rating' => $bar_active ? null : $star,
							'paged'  => null,
						)
					)
				);
				?>
									">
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
				<span class="awr-bar__track"><span class="awr-bar__fill" style="width:<?php echo esc_attr( $stats['percents'][ $star ] ); ?>%"></span></span>
				<span class="awr-bar__count"><?php echo esc_html( number_format_i18n( $bar_count ) ); ?></span>
			<?php if ( 0 === $bar_count ) : ?>
				</span>
			<?php else : ?>
				</a>
			<?php endif; ?>
		<?php endfor; ?>
		<?php if ( $filters['rating'] ) : ?>
			<a class="awr-bar__reset" href="<?php echo esc_url( TILLAPR_Admin::page_url( array( 'rating' => null ) ) ); ?>"><?php esc_html_e( 'Show all ratings', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
		<?php endif; ?>
	</div>

	<details class="tillapr-admin-filters__disclosure" data-awr-filters-disclosure data-awr-filters-active="<?php echo $active_filter_count ? '1' : '0'; ?>" open>
		<summary class="tillapr-admin-filters__summary">
			<span><?php esc_html_e( 'Filters', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
			<?php if ( $active_filter_count ) : ?>
				<span class="awr-filter-count">
					<?php
					printf(
						/* translators: %s: number of active filters. */
						esc_html( _n( '%s active filter', '%s active filters', $active_filter_count, 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
						esc_html( number_format_i18n( $active_filter_count ) )
					);
					?>
				</span>
			<?php endif; ?>
		</summary>

		<form class="tillapr-admin-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="<?php echo esc_attr( TILLAPR_Admin::PAGE_SLUG ); ?>" />

		<div class="tillapr-admin-filters__row">
			<span class="awr-field">
				<label class="awr-field__label" for="awr-search"><?php esc_html_e( 'Search reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<input type="search" id="awr-search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search reviews…', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>" />
			</span>

			<span class="awr-field">
				<label class="awr-field__label" for="awr-product-filter"><?php esc_html_e( 'Product', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select id="awr-product-filter" name="product_filter">
					<option value="0"><?php esc_html_e( 'All products', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<?php foreach ( $products as $product_id => $product ) : ?>
						<option value="<?php echo esc_attr( $product_id ); ?>" <?php selected( $filters['product_id'], $product_id ); ?>>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: product or category name, 2: number of reviews. */
									__( '%1$s (%2$s)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
									$product['title'] ? $product['title'] : '#' . $product_id,
									number_format_i18n( $product['count'] )
								)
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>
			</span>

			<span class="awr-field">
				<label class="awr-field__label" for="awr-category-filter"><?php esc_html_e( 'Product category', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select id="awr-category-filter" name="category">
					<option value=""><?php esc_html_e( 'All categories', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<?php foreach ( $categories as $category_slug => $category ) : ?>
						<option value="<?php echo esc_attr( $category_slug ); ?>" <?php selected( $filters['category'], $category_slug ); ?>>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: product or category name, 2: number of reviews. */
									__( '%1$s (%2$s)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
									$category['name'] ? $category['name'] : $category_slug,
									number_format_i18n( $category['count'] )
								)
							);
							?>
						</option>
					<?php endforeach; ?>
					<?php if ( '' !== $current_category && ! $category_in_list ) : ?>
						<option value="<?php echo esc_attr( $current_category ); ?>" selected="selected"><?php echo esc_html( $current_category_label ); ?></option>
					<?php endif; ?>
				</select>
			</span>

			<span class="awr-field">
				<label class="awr-field__label" for="awr-rating"><?php esc_html_e( 'Rating', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select id="awr-rating" name="rating">
					<option value="0"><?php esc_html_e( 'All ratings', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<?php for ( $star = 5; $star >= 1; $star-- ) : ?>
						<option value="<?php echo esc_attr( (string) $star ); ?>" <?php selected( $filters['rating'], $star ); ?>>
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
			</span>

			<span class="awr-field">
				<label class="awr-field__label" for="awr-status"><?php esc_html_e( 'Status', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select id="awr-status" name="status">
					<option value="all" <?php selected( $filters['status'], 'all' ); ?>><?php esc_html_e( 'All statuses', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="approve" <?php selected( $filters['status'], 'approve' ); ?>><?php esc_html_e( 'Approved', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="hold" <?php selected( $filters['status'], 'hold' ); ?>><?php esc_html_e( 'Pending', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="spam" <?php selected( $filters['status'], 'spam' ); ?>><?php esc_html_e( 'Spam', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="trash" <?php selected( $filters['status'], 'trash' ); ?>><?php esc_html_e( 'Trash', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
				</select>
			</span>

			<span class="awr-field">
				<label class="awr-field__label" for="awr-verified"><?php esc_html_e( 'Verified owners', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select id="awr-verified" name="verified">
					<option value="" <?php selected( $filters['verified'], '' ); ?>><?php esc_html_e( 'Verified owners: any', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="yes" <?php selected( $filters['verified'], 'yes' ); ?>><?php esc_html_e( 'Verified owners: only', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="no" <?php selected( $filters['verified'], 'no' ); ?>><?php esc_html_e( 'Verified owners: not verified', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
				</select>
			</span>

			<span class="awr-field">
				<label class="awr-field__label" for="awr-photos"><?php esc_html_e( 'Photos', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select id="awr-photos" name="photos">
					<option value="" <?php selected( $filters['photos'], '' ); ?>><?php esc_html_e( 'Any photos', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="yes" <?php selected( $filters['photos'], 'yes' ); ?>><?php esc_html_e( 'With photos', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="no" <?php selected( $filters['photos'], 'no' ); ?>><?php esc_html_e( 'Without photos', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
				</select>
			</span>

			<span class="awr-field">
				<label class="awr-field__label" for="awr-orderby"><?php esc_html_e( 'Order by', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select id="awr-orderby" name="orderby">
					<option value="date" <?php selected( $filters['orderby'], 'date' ); ?>><?php esc_html_e( 'Date', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="rating" <?php selected( $filters['orderby'], 'rating' ); ?>><?php esc_html_e( 'Rating', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
				</select>
			</span>

			<span class="awr-field">
				<label class="awr-field__label" for="awr-order"><?php esc_html_e( 'Order', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select id="awr-order" name="order">
					<option value="DESC" <?php selected( $filters['order'], 'DESC' ); ?>><?php esc_html_e( 'Descending', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<option value="ASC" <?php selected( $filters['order'], 'ASC' ); ?>><?php esc_html_e( 'Ascending', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
				</select>
			</span>

			<span class="awr-field">
				<label class="awr-field__label" for="awr-per-page"><?php esc_html_e( 'Reviews per page', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select id="awr-per-page" name="per_page">
					<?php foreach ( array( 10, 20, 50, 100, 200 ) as $tillapr_per_page ) : ?>
						<option value="<?php echo esc_attr( (string) $tillapr_per_page ); ?>" <?php selected( $filters['per_page'], $tillapr_per_page ); ?>>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: number of reviews per page. */
									__( '%s per page', 'tillfoundry-all-product-reviews-for-woocommerce' ),
									number_format_i18n( $tillapr_per_page )
								)
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>
			</span>

			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></button>
			<?php if ( ! $empty_store ) : ?>
				<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . TILLAPR_Admin::PAGE_SLUG ) ); ?>"><?php esc_html_e( 'Reset', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
			<?php endif; ?>

			<details class="awr-field--id"<?php echo $filters['product_id'] ? ' open' : ''; ?>>
				<summary class="awr-field__label"><?php esc_html_e( 'Filter by product ID', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></summary>
				<span class="awr-field">
					<label class="awr-field__label" for="awr-product-id"><?php esc_html_e( 'Product ID', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
					<input type="number" min="0" step="1" id="awr-product-id" name="product_id" value="<?php echo esc_attr( $filters['product_id'] ? $filters['product_id'] : '' ); ?>" placeholder="<?php esc_attr_e( 'Product ID', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>" class="small-text" />
				</span>
			</details>
		</div>

		<?php if ( count( $products ) >= 500 ) : ?>
			<p class="description"><?php esc_html_e( 'The product list shows the first 500 products that have reviews. Use the product ID field to filter others.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></p>
		<?php endif; ?>
		</form>
	</details>

		<?php if ( $view['product'] instanceof WC_Product ) : ?>
		<p class="tillapr-admin__product">
			<?php
			printf(
				/* translators: 1: product name, 2: review count, 3: average rating. */
				esc_html__( 'Showing reviews for %1$s — %2$s reviews, average rating %3$s.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'<a href="' . esc_url( (string) get_edit_post_link( $view['product']->get_id() ) ) . '">' . esc_html( $view['product']->get_name() ) . '</a>',
				esc_html( number_format_i18n( $view['product']->get_review_count() ) ),
				esc_html( number_format_i18n( (float) $view['product']->get_average_rating(), 2 ) )
			);
			?>
		</p>
	<?php endif; ?>

	<form id="awr-bulk-form" method="post" action="<?php echo esc_url( TILLAPR_Admin::page_url() ); ?>"
		data-awr-no-action="<?php esc_attr_e( 'Please select a bulk action first.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>"
		data-awr-no-selection="<?php esc_attr_e( 'Please select at least one review.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>"
		data-awr-confirm-delete="<?php esc_attr_e( 'Delete the selected reviews permanently? This cannot be undone. Customer photos attached to these reviews will also be deleted.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>"
		data-awr-server-confirm="1">
		<?php wp_nonce_field( 'tillapr_bulk_action', 'tillapr_bulk_nonce' ); ?>

		<div class="tablenav top">
			<div class="alignleft actions bulkactions">
				<label for="awr-bulk-action" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
				<select name="tillapr_bulk_action" id="awr-bulk-action">
					<option value="-1"><?php esc_html_e( 'Bulk actions', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
					<?php foreach ( $bulk_actions as $tillapr_bulk_key => $tillapr_bulk_label ) : ?>
						<option value="<?php echo esc_attr( $tillapr_bulk_key ); ?>"><?php echo esc_html( $tillapr_bulk_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button action"><?php esc_html_e( 'Apply', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></button>

				<?php
				/*
				 * The stacked phone layout hides the table header, and with it
				 * the only select-all checkbox. This compact duplicate is shown
				 * at <=600px only; admin.js keeps it, the header control and the
				 * row checkboxes in sync.
				 */
				?>
				<label class="awr-select-all-mobile" for="awr-select-all-mobile">
					<input id="awr-select-all-mobile" type="checkbox" data-awr-select-all="1" />
					<?php esc_html_e( 'Select all', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
				</label>
			</div>

			<div class="tablenav-pages">
				<?php echo wp_kses_post( $render_pagination() ); ?>
			</div>

			<br class="clear" />
		</div>

		<div class="awr-table-wrap" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Reviews table', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>" aria-describedby="awr-table-scroll-hint">
		<p id="awr-table-scroll-hint" class="awr-table-scroll-hint" role="note"><?php esc_html_e( 'Scroll sideways for Product, Status and Date.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></p>
		<table class="wp-list-table widefat fixed striped awr-table">
			<thead>
				<tr>
					<td id="cb" class="manage-column column-cb check-column">
						<label class="awr-check-target" for="awr-select-all">
							<span class="screen-reader-text"><?php esc_html_e( 'Select all reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
							<input id="awr-select-all" type="checkbox" data-awr-select-all="1" />
						</label>
					</td>
					<th scope="col" class="manage-column column-author"><?php esc_html_e( 'Author', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></th>
					<th scope="col" class="manage-column column-rating<?php echo ( 'rating' === $filters['orderby'] ) ? ' sorted' : ''; ?>"<?php echo ( 'rating' === $filters['orderby'] ) ? ' aria-sort="' . esc_attr( 'ASC' === $filters['order'] ? 'ascending' : 'descending' ) . '"' : ''; ?>>
						<a href="
						<?php
						echo esc_url(
							TILLAPR_Admin::page_url(
								array(
									'orderby' => 'rating',
									'order'   => ( 'rating' === $filters['orderby'] && 'ASC' === $filters['order'] ) ? 'DESC' : 'ASC',
									'paged'   => null,
								)
							)
						);
						?>
						">
							<span><?php esc_html_e( 'Rating', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
							<span class="sorting-indicator"></span>
						</a>
					</th>
					<th scope="col" class="manage-column column-review"><?php esc_html_e( 'Review', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></th>
					<th scope="col" class="manage-column column-product"><?php esc_html_e( 'Product', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></th>
					<th scope="col" class="manage-column column-status"><?php esc_html_e( 'Status', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></th>
					<th scope="col" class="manage-column column-date<?php echo ( 'date' === $filters['orderby'] ) ? ' sorted' : ''; ?>"<?php echo ( 'date' === $filters['orderby'] ) ? ' aria-sort="' . esc_attr( 'ASC' === $filters['order'] ? 'ascending' : 'descending' ) . '"' : ''; ?>>
						<a href="
						<?php
						echo esc_url(
							TILLAPR_Admin::page_url(
								array(
									'orderby' => 'date',
									'order'   => ( 'date' === $filters['orderby'] && 'ASC' === $filters['order'] ) ? 'DESC' : 'ASC',
									'paged'   => null,
								)
							)
						);
						?>
						">
							<span><?php esc_html_e( 'Date', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
							<span class="sorting-indicator"></span>
						</a>
					</th>
				</tr>
			</thead>

			<tbody id="the-comment-list" data-wp-lists="list:comment">
				<?php if ( empty( $result['reviews'] ) ) : ?>
					<tr class="no-items">
						<td colspan="7">
							<?php if ( $empty_store ) : ?>
								<?php esc_html_e( 'No reviews yet. Approved reviews your customers leave on products will appear here.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
							<?php else : ?>
								<?php esc_html_e( 'No reviews match the current filters.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $result['reviews'] as $review ) : ?>
						<?php
						$review_id      = (int) $review->comment_ID;
						$rating         = tillapr_get_review_rating( $review );
						$verified       = tillapr_is_verified_review( $review );
						$tillapr_status = wp_get_comment_status( $review );
						$product_id     = (int) $review->comment_post_ID;

						$actions = array();

						/*
						 * A trashed review offers only Restore, Delete permanently,
						 * Edit and View (DESIGN.md §3.1.2). Approve, Unapprove and
						 * Spam on a trashed row would silently pull it back out of
						 * the trash under another status, so suppress the three
						 * state-moderation links and leave the trash actions alone.
						 * A spam review keeps Approve as its one explicit rescue and
						 * Not spam; Unapprove is suppressed because it moves the
						 * review to Pending, which reads as rejecting the spam.
						 */
						$show_status_actions = ( 'trash' !== $tillapr_status );

						if ( $show_status_actions && 'approved' !== $tillapr_status ) {
							$actions['approve'] = array(
								'label' => __( 'Approve', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								'url'   => wp_nonce_url(
									TILLAPR_Admin::page_url(
										array(
											'tillapr_row_action' => 'approve',
											'review' => $review_id,
										)
									),
									'tillapr_row_' . $review_id
								),
							);
						}

						/*
						 * Approve and Unapprove are a mutually exclusive pair. Only an
						 * approved review can be unapproved; a pending or spam review
						 * gets Approve alone, so a spam row never shows Approve and
						 * Unapprove together.
						 */
						if ( $show_status_actions && 'approved' === $tillapr_status ) {
							$actions['unapprove'] = array(
								'label' => __( 'Unapprove', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								'url'   => wp_nonce_url(
									TILLAPR_Admin::page_url(
										array(
											'tillapr_row_action' => 'unapprove',
											'review' => $review_id,
										)
									),
									'tillapr_row_' . $review_id
								),
							);
						}

						if ( $show_status_actions && 'spam' !== $tillapr_status ) {
							$actions['spam'] = array(
								'label' => __( 'Spam', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								'url'   => wp_nonce_url(
									TILLAPR_Admin::page_url(
										array(
											'tillapr_row_action' => 'spam',
											'review' => $review_id,
										)
									),
									'tillapr_row_' . $review_id
								),
							);
						} elseif ( $show_status_actions ) {
							$actions['unspam'] = array(
								'label' => __( 'Not spam', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								'url'   => wp_nonce_url(
									TILLAPR_Admin::page_url(
										array(
											'tillapr_row_action' => 'unspam',
											'review' => $review_id,
										)
									),
									'tillapr_row_' . $review_id
								),
							);
						}

						if ( 'trash' === $tillapr_status ) {
							$actions['untrash'] = array(
								'label' => __( 'Restore', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								'url'   => wp_nonce_url(
									TILLAPR_Admin::page_url(
										array(
											'tillapr_row_action' => 'untrash',
											'review' => $review_id,
										)
									),
									'tillapr_row_' . $review_id
								),
							);
						} elseif ( ! TILLAPR_Admin::trash_disabled() ) {
							$actions['trash'] = array(
								'label' => __( 'Trash', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								'url'   => wp_nonce_url(
									TILLAPR_Admin::page_url(
										array(
											'tillapr_row_action' => 'trash',
											'review' => $review_id,
										)
									),
									'tillapr_row_' . $review_id
								),
							);
						}

						/*
						 * A trashed review and a spam review both offer the
						 * two-step permanent delete: WordPress's comments list
						 * hard-deletes spam rows too, and deletable_review_ids()
						 * and moderate() already accept 'spam'. With
						 * EMPTY_TRASH_DAYS = 0 core offers "Delete permanently"
						 * in place of "Trash" on every row, because
						 * wp_trash_comment() would delete the review anyway.
						 * The confirm text is the single-review copy from
						 * DESIGN.md §4.1.
						 */
						if ( 'trash' === $tillapr_status || 'spam' === $tillapr_status || TILLAPR_Admin::trash_disabled() ) {
							$actions['delete'] = array(
								'label'   => __( 'Delete permanently', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								'url'     => wp_nonce_url(
									TILLAPR_Admin::page_url(
										array(
											'tillapr_row_action' => 'delete',
											'review' => $review_id,
										)
									),
									'tillapr_row_' . $review_id
								),
								'confirm' => __( 'Delete this review permanently? This cannot be undone. The customer photos attached to this review will also be deleted.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
							);
						}

						$actions['edit'] = array(
							'label' => __( 'Edit', 'tillfoundry-all-product-reviews-for-woocommerce' ),
							'url'   => admin_url( 'comment.php?action=editcomment&c=' . $review_id ),
						);
						$actions['view'] = array(
							'label' => __( 'View', 'tillfoundry-all-product-reviews-for-woocommerce' ),
							'url'   => (string) get_comment_link( $review ),
						);
						?>
						<?php
						/*
						 * Core's admin common.css hides `.approve` by default and
						 * only reveals it under a bare status row class
						 * (`.unapproved .approve`, `.spam .approve`,
						 * `.trash .approve`). The prefixed `status-*` class alone
						 * leaves the Approve link at 0x0, so emit the core class
						 * as well as the prefixed one.
						 */
						?>
						<tr id="review-<?php echo esc_attr( (string) $review_id ); ?>" class="awr-row status-<?php echo esc_attr( (string) $tillapr_status ); ?> <?php echo esc_attr( (string) $tillapr_status ); ?>">
							<th scope="row" class="check-column">
								<label class="awr-check-target" for="awr-review-<?php echo esc_attr( (string) $review_id ); ?>">
									<span class="screen-reader-text">
										<?php
										printf(
											/* translators: %s: review author. */
											esc_html__( 'Select review from %s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
											esc_html( $review->comment_author )
										);
										?>
									</span>
									<input id="awr-review-<?php echo esc_attr( (string) $review_id ); ?>" type="checkbox" name="reviews[]" value="<?php echo esc_attr( (string) $review_id ); ?>" />
								</label>
							</th>

							<td class="column-author">
								<strong><?php echo esc_html( $review->comment_author ); ?></strong>
								<?php if ( $verified ) : ?>
									<span class="awr-badge awr-badge--verified"><?php esc_html_e( 'Verified owner', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
								<?php endif; ?>
								<div class="awr-table__email">
									<a href="<?php echo esc_url( 'mailto:' . $review->comment_author_email ); ?>"><?php echo esc_html( $review->comment_author_email ); ?></a>
								</div>
								<?php if ( $review->user_id ) : ?>
									<div class="awr-table__user">
										<?php
										printf(
											/* translators: %s: user login. */
											esc_html__( 'User: %s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
											esc_html( (string) get_the_author_meta( 'login', $review->user_id ) )
										);
										?>
									</div>
								<?php endif; ?>
							</td>

							<td class="column-rating">
								<?php if ( $rating ) : ?>
									<?php echo wp_kses( tillapr_get_star_html( $rating ), tillapr_allowed_html() ); ?>
									<span class="awr-table__rating-value"><?php echo esc_html( number_format_i18n( $rating ) ); ?></span>
								<?php else : ?>
									<span class="awr-table__muted">&mdash;</span>
								<?php endif; ?>
							</td>

							<td class="column-review">
								<div class="awr-table__excerpt"><?php echo esc_html( wp_trim_words( $review->comment_content, 40, '…' ) ); ?></div>

								<?php
								$media = tillapr_get_review_images( $review );

								if ( $media ) :
									$shown = array_slice( $media, 0, 3 );
									?>
									<div class="awr-table__photos">
										<?php foreach ( $shown as $item ) : ?>
											<?php if ( 'image' === $item['type'] && '' !== $item['thumb'] ) : ?>
												<?php
												$photo_label = ( '' !== trim( (string) $item['alt'] ) )
													? $item['alt']
													: __( 'Review photo', 'tillfoundry-all-product-reviews-for-woocommerce' );

												$photo_open_label = sprintf(
													/* translators: %s: photo description. */
													__( 'Open full size: %s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
													$photo_label
												);
												?>
												<a class="awr-table__photo-link" href="<?php echo esc_url( $item['full'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $photo_open_label ); ?>">
													<span class="awr-table__thumb" aria-hidden="true">
														<span class="awr-table__thumb-fallback dashicons dashicons-format-image"></span>
														<img src="<?php echo esc_url( $item['thumb'] ); ?>" alt="" loading="lazy" />
													</span>
												</a>
											<?php else : ?>
												<a class="awr-table__photo-file" href="<?php echo esc_url( $item['full'] ); ?>" target="_blank" rel="noopener noreferrer">
													<?php echo esc_html( 'video' === $item['type'] ? __( 'Video', 'tillfoundry-all-product-reviews-for-woocommerce' ) : __( 'Media', 'tillfoundry-all-product-reviews-for-woocommerce' ) ); ?>
												</a>
											<?php endif; ?>
										<?php endforeach; ?>
										<?php if ( count( $media ) > count( $shown ) ) : ?>
											<span class="awr-table__photo-more">
												<?php
												printf(
													/* translators: %s: number of additional photos. */
													esc_html__( '+%s more', 'tillfoundry-all-product-reviews-for-woocommerce' ),
													esc_html( number_format_i18n( count( $media ) - count( $shown ) ) )
												);
												?>
											</span>
										<?php endif; ?>
									</div>
								<?php endif; ?>

								<?php
								/*
								 * WordPress hides the row actions until the row is
								 * hovered, which leaves a store owner scanning the
								 * list with no visible way to moderate a review.
								 * This button is the persistent affordance: it opens
								 * the toolbar on click, and keeps the existing hover
								 * and focus reveals working. It is hidden where the
								 * actions are already permanently visible (touch and
								 * the phone/tablet layouts).
								 */
								?>
								<button type="button" class="awr-actions-toggle" data-awr-actions-toggle="1" aria-expanded="false" aria-controls="awr-review-actions-<?php echo esc_attr( (string) $review_id ); ?>">
									<?php esc_html_e( 'Actions', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
									<span class="screen-reader-text">
										<?php
										printf(
											/* translators: %s: review author. */
											esc_html__( ' for the review by %s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
											esc_html( $review->comment_author )
										);
										?>
									</span>
								</button>

								<div class="row-actions" id="awr-review-actions-<?php echo esc_attr( (string) $review_id ); ?>">
									<?php
									$action_links = array();
									$action_keys  = array_keys( $actions );
									$last_action  = end( $action_keys );

									foreach ( $actions as $key => $tillapr_action ) {
										$confirm = ! empty( $tillapr_action['confirm'] ) ? ' data-awr-confirm="' . esc_attr( $tillapr_action['confirm'] ) . '"' : '';

										/*
										 * A permanent-delete link opens the server-rendered
										 * confirmation screen, which is the confirmation. Mark it
										 * so admin.js does not ask the same question again before
										 * navigating; data-awr-confirm stays as the fallback for
										 * any action that has no server-side second step.
										 */
										$server_confirm = ( 'delete' === $key ) ? ' data-awr-server-confirm="1"' : '';

										/*
										 * Keep each action and the pipe that follows it in
										 * one non-wrapping inline block. A standalone
										 * separator span can otherwise begin a wrapped line
										 * ("| Edit | View"), which reads as a stray
										 * character rather than a divider. The separator
										 * stays a real element so the <=600px stacked
										 * toolbar can hide it and use flex gap instead.
										 */
										$separator = ( $key !== $last_action )
											? '<span class="awr-action-sep" aria-hidden="true"> | </span>'
											: '';
										$group     = ( 'view' === $key ) ? 'awr-action-group awr-action-group--view' : 'awr-action-group';

										$action_links[] = '<span class="' . esc_attr( $group ) . '"><span class="' . esc_attr( $key ) . '"><a href="' . esc_url( $tillapr_action['url'] ) . '"' . $confirm . $server_confirm . '>' . esc_html( $tillapr_action['label'] ) . '</a></span>' . $separator . '</span>';
									}

									echo wp_kses( implode( '', $action_links ), tillapr_allowed_html() );
									?>
								</div>
							</td>

							<td class="column-product">
								<?php if ( $product_id ) : ?>
									<a href="<?php echo esc_url( (string) get_permalink( $product_id ) ); ?>"><?php echo esc_html( get_the_title( $product_id ) ? get_the_title( $product_id ) : '#' . $product_id ); ?></a>
									<div class="awr-table__muted">
										<a href="<?php echo esc_url( (string) get_edit_post_link( $product_id ) ); ?>"><?php esc_html_e( 'Edit product', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
									</div>
								<?php else : ?>
									<span class="awr-table__muted">&mdash;</span>
								<?php endif; ?>
							</td>

							<td class="column-status">
								<span class="awr-status awr-status--<?php echo esc_attr( (string) $tillapr_status ); ?>"><?php echo esc_html( TILLAPR_Admin::status_label( $review ) ); ?></span>
							</td>

							<td class="column-date">
								<?php echo esc_html( get_comment_date( (string) get_option( 'date_format' ), $review ) ); ?>
								<div class="awr-table__muted"><?php echo esc_html( get_comment_time( (string) get_option( 'time_format' ), false, true, $review_id ) ); ?></div>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		</div>

		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php echo wp_kses_post( $render_pagination() ); ?>
			</div>
			<br class="clear" />
		</div>
	</form>
	<?php endif; ?>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
