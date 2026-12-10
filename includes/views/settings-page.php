<?php
/**
 * Review page settings: layout picker and display defaults.
 *
 * @var array $view View data prepared by TILLAPR_Admin::render_settings_page().
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This view is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$settings = $view['settings'];
$layouts  = $view['layouts'];

/**
 * Renders the little wireframe used inside a layout option.
 *
 * @param string $layout Layout slug.
 * @return string
 */
$tillapr_preview = static function ( $layout ) {
	$blocks = '<i></i><i></i><i></i><i></i><i></i><i></i>';

	return '<span class="awr-preview awr-preview--' . esc_attr( $layout ) . '" aria-hidden="true">' . $blocks . '</span>';
};
?>
<div class="wrap tillapr-admin awr-settings">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Review Page', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( $view['reviews_url'] ); ?>"><?php esc_html_e( 'All Reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>

	<?php if ( $view['reviews_page'] && 'publish' === get_post_status( $view['reviews_page'] ) ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( (string) get_permalink( $view['reviews_page'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View reviews page', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></a>
	<?php endif; ?>

	<hr class="wp-header-end" />

	<p class="description awr-settings__intro">
		<?php esc_html_e( 'Choose how the review page looks and which parts it shows. These are the defaults for the [all_reviews] shortcode; any shortcode attribute still overrides them, so you can use a different design on individual pages.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . TILLAPR_Admin::SETTINGS_SLUG ) ); ?>" data-awr-save-form="1">
		<?php wp_nonce_field( 'tillapr_save_settings', 'tillapr_settings_nonce' ); ?>

		<?php
		/*
		 * The six design cards push the bottom submit far below the fold. Keep a
		 * second save control at the top (sticky, see admin.css) so a design
		 * chosen at the top of the page can be saved without scrolling; the
		 * bottom button remains for native form behaviour.
		 */
		?>
		<div class="awr-settings__actions">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></button>
			<span class="description"><?php esc_html_e( 'Saves every setting on this page.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
		</div>

		<h2><?php esc_html_e( 'Design', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></h2>

		<fieldset class="awr-layouts">
			<legend class="screen-reader-text"><?php esc_html_e( 'Review page design', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></legend>

			<?php foreach ( $layouts as $slug => $layout ) : ?>
				<label class="awr-layout<?php echo ( $settings['layout'] === $slug ) ? ' is-selected' : ''; ?>">
					<input type="radio" name="tillapr_settings[layout]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $settings['layout'], $slug ); ?> />
					<?php
					/*
					 * Selection must not be signalled by border colour alone. The
					 * badge is rendered for every card and revealed by the same
					 * .is-selected / :has(radio:checked) state as the highlight;
					 * the radio already exposes "checked", so the badge is
					 * decorative to assistive tech.
					 */
					?>
					<span class="awr-layout__badge" aria-hidden="true"><span class="awr-layout__badge-check">&#10003;</span><?php esc_html_e( 'Selected', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></span>
					<?php echo wp_kses( $tillapr_preview( $slug ), tillapr_allowed_html() ); ?>
					<span class="awr-layout__name"><?php echo esc_html( $layout['label'] ); ?></span>
					<span class="awr-layout__description"><?php echo esc_html( $layout['description'] ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>

		<table class="form-table">
			<tbody>
				<tr>
					<th scope="row">
						<label for="awr-columns"><?php esc_html_e( 'Columns', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
					</th>
					<td>
						<select id="awr-columns" name="tillapr_settings[columns]">
							<?php foreach ( array( 2, 3, 4 ) as $columns ) : ?>
								<option value="<?php echo esc_attr( (string) $columns ); ?>" <?php selected( (int) $settings['columns'], $columns ); ?>>
									<?php echo esc_html( number_format_i18n( $columns ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Sets how many review cards appear per row in the designs that use a grid. The List design always shows one review per row.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="awr-accent"><?php esc_html_e( 'Accent colour', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="color" id="awr-accent-picker" value="<?php echo esc_attr( $settings['accent'] ); ?>" data-awr-accent-picker="awr-accent" aria-label="<?php esc_attr_e( 'Pick the accent colour', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>" aria-describedby="awr-accent-description" />
						<?php
						/*
						 * Match the native `pattern` to sanitize_hex_color(): three
						 * or six hex digits, never four or five. The old {3,6} range
						 * let the browser accept #1234, which the sanitiser then
						 * rejected and silently replaced with the default colour.
						 */
						?>
						<input type="text" id="awr-accent" name="tillapr_settings[accent]" class="regular-text code" maxlength="7" pattern="#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})" value="<?php echo esc_attr( $settings['accent'] ); ?>" data-awr-accent-hex="awr-accent-picker" aria-describedby="awr-accent-description" />
						<p class="description" id="awr-accent-description"><?php esc_html_e( 'Used for links, focus rings and the selected rating bar inside the review list. Stars keep each design\'s own colour. Enter a hex value such as #2c6ecb, or use the swatch.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></p>
					</td>
				</tr>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Content', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></h2>

		<table class="form-table">
			<tbody>
				<tr>
					<th scope="row">
						<label for="awr-per-page"><?php esc_html_e( 'Reviews per page', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="number" min="1" max="200" step="1" class="small-text" id="awr-per-page" name="tillapr_settings[per_page]" value="<?php echo esc_attr( $settings['per_page'] ); ?>" />
						<p class="description"><?php esc_html_e( 'How many reviews appear on each numbered or Load more page. Values above 200 are reduced to 200.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="awr-pagination"><?php esc_html_e( 'Pagination', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
					</th>
					<td>
						<select id="awr-pagination" name="tillapr_settings[pagination]">
							<option value="numbers" <?php selected( $settings['pagination'], 'numbers' ); ?>><?php esc_html_e( 'Numbered pages', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
							<option value="loadmore" <?php selected( $settings['pagination'], 'loadmore' ); ?>><?php esc_html_e( 'Load more button', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
							<option value="none" <?php selected( $settings['pagination'], 'none' ); ?>><?php esc_html_e( 'Show every review on one page (up to 200)', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Choose how visitors move through the review list: numbered pages, a Load more button, or every review on one page. Shows up to 200 reviews on one page when that mode is selected; larger catalogues are linked to the numbered pages.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></p>
					</td>
				</tr>

				<?php
				$toggles = array(
					'show_summary'      => array(
						'label'       => __( 'Show the rating summary', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						'description' => __( 'The average score and the clickable 1-5 star distribution above the review list.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					),
					'show_filters'      => array(
						'label'       => __( 'Show the filter bar', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						'description' => __( 'Lets visitors narrow the list by rating, verified owners and reviews with photos.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					),
					'show_search'       => array(
						'label'       => __( 'Show the search box in the filter bar', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						'description' => __( 'A keyword search field inside the filter bar.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					),
					'show_photo_filter' => array(
						'label'       => __( 'Show the "With photos only" filter', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						'description' => __( 'A toggle that limits the list to reviews that have photos.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					),
					'show_product'      => array(
						'label'       => __( 'Show which product each review is for', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						'description' => __( 'Prints the product name, thumbnail and product-page link under each review, and the product panel on the Journal featured story. Turning it off also hides the "View on product page" link.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					),
					'show_avatar'       => array(
						'label'       => __( 'Show customer avatars', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						'description' => __( 'Shows the reviewer\'s WordPress avatar beside their name.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					),
					'show_date'         => array(
						'label'       => __( 'Show review dates', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						'description' => __( 'Shows the date each review was posted.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					),
				);

				$filter_dependent = array( 'show_search', 'show_photo_filter' );
				$filters_on       = ( 'yes' === $settings['show_filters'] );
				?>

				<?php
				/*
				 * The label lives once: in the row header, tied to the checkbox
				 * by `for`. Printing it inside the cell as well (the previous
				 * markup) read the same sentence twice on screen for each of the
				 * seven switches.
				 */
				foreach ( $toggles as $key => $toggle ) :
					$tillapr_toggle_id     = 'awr-' . str_replace( '_', '-', $key );
					$tillapr_needs_filters = in_array( $key, $filter_dependent, true );
					$tillapr_disabled      = ( $tillapr_needs_filters && ! $filters_on );
					$tillapr_hint_id       = 'awr-filter-hint-' . str_replace( '_', '-', $key );
					?>
					<tr>
						<th scope="row">
							<label for="<?php echo esc_attr( $tillapr_toggle_id ); ?>"><?php echo esc_html( $toggle['label'] ); ?></label>
						</th>
						<td>
							<input type="hidden" name="tillapr_settings[<?php echo esc_attr( $key ); ?>]" value="no" />
							<?php if ( $tillapr_needs_filters ) : ?>
								<?php
								/*
								 * While the filter bar is off the checkbox is disabled
								 * so its value cannot be changed; this hidden field keeps
								 * the stored choice. It is disabled (and therefore not
								 * submitted) whenever the checkbox itself is enabled, so
								 * unticking the checkbox still saves "no".
								 */
								?>
								<input type="hidden" name="tillapr_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>" data-awr-preserve="<?php echo esc_attr( $key ); ?>" <?php disabled( ! $tillapr_disabled ); ?> />
							<?php endif; ?>
							<label class="awr-switch-target">
								<input
									type="checkbox"
									id="<?php echo esc_attr( $tillapr_toggle_id ); ?>"
									name="tillapr_settings[<?php echo esc_attr( $key ); ?>]"
									value="yes"
									data-awr-field="<?php echo esc_attr( $key ); ?>"
									<?php if ( 'show_filters' === $key ) : ?>
										data-awr-filters-toggle="1"
									<?php endif; ?>
									<?php if ( $tillapr_needs_filters ) : ?>
										data-awr-depends="filters"
										<?php if ( $tillapr_disabled ) : ?>
											aria-describedby="<?php echo esc_attr( $tillapr_hint_id ); ?>"
										<?php endif; ?>
									<?php endif; ?>
									<?php checked( $settings[ $key ], 'yes' ); ?>
									<?php disabled( $tillapr_disabled ); ?>
								/>
							</label>
							<p class="description">
								<?php echo esc_html( $toggle['description'] ); ?>
								<?php if ( $tillapr_needs_filters ) : ?>
									<?php
									/*
									 * Render the hint for every filter-dependent switch and
									 * hide it while the switch is enabled. admin.js toggles
									 * this same node, so turning the filter bar on or off
									 * live adds or removes the explanation together with the
									 * disabled state instead of leaving a stale sentence.
									 */
									?>
									<span class="awr-filter-hint" id="<?php echo esc_attr( $tillapr_hint_id ); ?>" data-awr-filter-hint="1" data-awr-hint-for="<?php echo esc_attr( $key ); ?>"<?php echo $tillapr_disabled ? '' : ' hidden'; ?>><em><?php esc_html_e( 'Turn on the filter bar to change this.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></em></span>
								<?php endif; ?>
							</p>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( TILLAPR_Feature_Gate::can( TILLAPR_Feature_Gate::NATIVE_MEDIA_CAPTURE ) ) : ?>
			<p class="description awr-settings__media">
				<?php esc_html_e( 'Customers can attach photos and videos to a review, and the review page shows them as thumbnails that open in a lightbox.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
			</p>
		<?php else : ?>
			<p class="description awr-settings__media">
				<?php esc_html_e( 'Photos and videos attached to a review appear as thumbnails that open in a lightbox, and the included Photo Review Form block lets customers add their own.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
			</p>
		<?php endif; ?>

		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></button>
		</p>
	</form>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
