<?php
/**
 * Admin screen: list, filter and moderate every product review.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * "All Reviews" admin screen.
 */
class TILLAPR_Admin {

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'awr-all-reviews';

	/**
	 * Review page settings screen slug.
	 *
	 * @var string
	 */
	const SETTINGS_SLUG = 'awr-review-page';

	/**
	 * Capability required to view and moderate reviews.
	 *
	 * @var string
	 */
	const CAPABILITY = 'moderate_comments';

	/**
	 * Capability required to change settings.
	 *
	 * @var string
	 */
	const SETTINGS_CAPABILITY = 'manage_options';

	/**
	 * Maximum number of reviews exported to CSV in one request.
	 *
	 * @var int
	 */
	const EXPORT_LIMIT = 20000;

	/**
	 * Bulk moderation actions accepted from the review list.
	 *
	 * Anything else (including the "-1" placeholder WordPress prints when the
	 * user has not chosen an action) is rejected up front with a dedicated
	 * notice rather than being fed to moderate(), which would return "skipped"
	 * and tell a fully privileged user they are not allowed to moderate.
	 *
	 * @var string[]
	 */
	const BULK_ACTIONS = array( 'approve', 'unapprove', 'spam', 'unspam', 'trash', 'untrash', 'delete' );

	/**
	 * A permanent deletion waiting for the second, explicit confirmation.
	 *
	 * The first delete request — a row link or a bulk submit — only records the
	 * selected reviews here. The screen then renders a server-side confirmation
	 * form whose POST is the only request that calls wp_delete_comment(). The
	 * JavaScript window.confirm() stays as an enhancement, but it is never the
	 * only guard: with JavaScript disabled the confirmation screen is still
	 * what the link and the bulk submit reach.
	 *
	 * @var array{ids: int[], single: bool}|null
	 */
	private static $confirmation = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'handle_requests' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'admin_footer_text' ) );
	}

	/**
	 * Register the plugin's own top-level admin menu and the screens under it.
	 *
	 * The plugin owns one top-level menu, "All Reviews", whose front door is the
	 * review list and whose child is the "Review Page" settings screen. Nothing
	 * is registered under WooCommerce or Comments: a plugin's screens belong to
	 * the plugin, and a store that runs the review list without WooCommerce
	 * would otherwise lose the menu entry entirely — the screens keep working
	 * without it (the list prints its own "WooCommerce is not active" warning,
	 * and the settings screen still saves the design), so the menu has to
	 * register unconditionally too.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page(
			__( 'All Reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			__( 'All Reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-star-filled',
			56.6
		);

		/*
		 * "Review Page" is a child of "All Reviews", not a sibling.
		 *
		 * It used to be registered on the shared parent instead, and that was
		 * right while 'awr-all-reviews' was itself only a submenu slug: a
		 * submenu page whose parent is another submenu slug is never rendered,
		 * because wp-admin/menu-header.php walks the top-level $menu and prints
		 * $submenu[ $item[2] ], so parenting "Review Page" to it hid the screen
		 * completely. 'awr-all-reviews' is now registered above as a real
		 * top-level menu, which makes it a valid parent and lets the two screens
		 * nest the way the sidebar reads: All Reviews -> Review Page. The rule
		 * the old arrangement worked around still holds, which is why this
		 * parent must stay a top-level slug (self::PAGE_SLUG) and never be
		 * pointed at another submenu slug.
		 */
		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Review Page', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			__( 'Review Page', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			self::SETTINGS_CAPABILITY,
			self::SETTINGS_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);

		/*
		 * add_menu_page() inserts a first submenu entry for the parent slug so
		 * the top-level item has a screen. Left in place beside "Review Page",
		 * the sidebar reads "All Reviews" twice: once as the parent and once as
		 * its own first child. Remove that generated entry; the parent still
		 * opens the same screen, and "Review Page" becomes the first child.
		 */
		remove_submenu_page( self::PAGE_SLUG, self::PAGE_SLUG );
	}

	/**
	 * Enqueue admin styles on the plugin screens.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by the admin_enqueue_scripts hook signature.
		if ( ! self::is_own_screen() ) {
			return;
		}

		wp_enqueue_style( 'tillapr-reviews', TILLAPR_URL . 'assets/css/reviews.css', array(), TILLAPR_Plugin::asset_version( 'assets/css/reviews.css' ) );
		wp_enqueue_style( 'tillapr-admin', TILLAPR_URL . 'assets/css/admin.css', array( 'tillapr-reviews' ), TILLAPR_Plugin::asset_version( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'tillapr-admin', TILLAPR_URL . 'assets/js/admin.js', array(), TILLAPR_Plugin::asset_version( 'assets/js/admin.js' ), true );

		/*
		 * The visible copy already travels in data-* attributes on the bulk
		 * form, but the script also needs a translated fallback for the rare
		 * case where an attribute is missing. Keep those strings here so no
		 * user-facing text is hard-coded in JavaScript.
		 */
		wp_localize_script(
			'tillapr-admin',
			'tillaprAdmin',
			array(
				'i18n' => array(
					'noAction'      => __( 'Please select a bulk action first.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'noSelection'   => __( 'Please select at least one review.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'confirmDelete' => __( 'Delete the selected reviews permanently? This cannot be undone. Customer photos attached to these reviews will also be deleted.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'confirm'       => __( 'Are you sure?', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'saving'        => __( 'Saving…', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'unsaved'       => __( 'You have unsaved changes on this page. If you leave now, your changes will be lost.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Whether the current admin request targets the plugin screen.
	 *
	 * @return bool
	 */
	public static function is_plugin_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the current screen only.
		return isset( $_GET['page'] ) && self::PAGE_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) );
	}

	/**
	 * Whether the current admin request targets the review page settings screen.
	 *
	 * @return bool
	 */
	public static function is_settings_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the current screen only.
		return isset( $_GET['page'] ) && self::SETTINGS_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) );
	}

	/**
	 * Whether the current admin request is one of the plugin's own screens.
	 *
	 * One combined answer for every caller that has to be scoped to these two screens — the asset
	 * enqueue, the missing-WooCommerce notice and the admin footer — so a screen added to the menu
	 * is picked up everywhere at once instead of by whichever check its author happened to read.
	 * The two halves are the detectors above, which stay the only place a slug is compared.
	 *
	 * @return bool
	 */
	public static function is_own_screen() {
		return self::is_plugin_page() || self::is_settings_page();
	}

	/**
	 * The version label the plugin prints on its own admin screens.
	 *
	 * One place builds it, from the constant the release pipeline keeps in step with the plugin
	 * header, so the footer and the review list's header can never disagree and a version bump
	 * cannot leave a stale number on show. `sprintf()` rather than concatenation because the
	 * position of the number is the translator's to choose.
	 *
	 * @return string
	 */
	public static function version_label() {
		return sprintf(
			/* translators: %s: plugin version. */
			__( 'Version %s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			TILLAPR_VERSION
		);
	}

	/**
	 * Append the plugin's name and version to the admin footer on its own screens.
	 *
	 * The first thing a support request asks is which version is running, and the answer belongs on
	 * the screen the operator is already looking at rather than one Plugins-screen visit away.
	 * Every other admin screen keeps the footer WordPress printed, so another plugin's page never
	 * shows this plugin's name.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public static function admin_footer_text( $text ) {
		if ( ! self::is_own_screen() ) {
			return $text;
		}

		return $text . ' · ' . __( 'All Product Reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ) . ' ' . self::version_label();
	}

	/**
	 * Show notices after a moderation action.
	 *
	 * @return void
	 */
	public static function notices() {
		if ( self::is_settings_page() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			$saved = isset( $_GET['tillapr_saved'] ) ? sanitize_key( wp_unslash( $_GET['tillapr_saved'] ) ) : '';

			if ( 'yes' === $saved ) {
				printf(
					'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
					esc_html__( 'Review page settings saved.', 'tillfoundry-all-product-reviews-for-woocommerce' )
				);
			}

			if ( 'clamped' === $saved ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
				$clamped = isset( $_GET['tillapr_clamped'] ) ? sanitize_text_field( wp_unslash( $_GET['tillapr_clamped'] ) ) : '';
				$values  = TILLAPR_Settings::all();
				$labels  = array(
					'layout'     => __( 'Design', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'columns'    => __( 'Columns', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'accent'     => __( 'Accent colour', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'per_page'   => __( 'Reviews per page', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'pagination' => __( 'Pagination', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				);
				$named   = array();

				foreach ( array_filter( array_map( 'sanitize_key', explode( ',', $clamped ) ) ) as $key ) {
					if ( isset( $labels[ $key ] ) ) {
						$named[] = sprintf(
							/* translators: 1: setting label, 2: value it was changed to. */
							__( '%1$s = %2$s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
							$labels[ $key ],
							(string) $values[ $key ]
						);
					}
				}

				if ( $named ) {
					printf(
						'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
						esc_html(
							sprintf(
								/* translators: %s: list of settings that were adjusted. */
								__( 'Settings saved, but some values were outside the allowed range and were adjusted: %s.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
								implode( ', ', $named )
							)
						)
					);
				}
			}

			return;
		}

		if ( ! self::is_plugin_page() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only, values sanitised below.
		$notice = isset( $_GET['tillapr_notice'] ) ? sanitize_key( wp_unslash( $_GET['tillapr_notice'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$count = isset( $_GET['tillapr_count'] ) ? absint( wp_unslash( $_GET['tillapr_count'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$unchanged = isset( $_GET['tillapr_unchanged'] ) ? absint( wp_unslash( $_GET['tillapr_unchanged'] ) ) : 0;

		$messages = self::notice_messages();
		$message  = '';

		if ( isset( $messages[ $notice ] ) ) {
			if ( 1 === $count ) {
				$message = $messages[ $notice ]['single'];
			} elseif ( $count > 0 ) {
				$message = sprintf( $messages[ $notice ]['plural'], number_format_i18n( $count ) );
			} else {
				$message = $messages[ $notice ]['single'];
			}
		} elseif ( 'export_empty' === $notice ) {
			$message = __( 'There was nothing to export with the current filters.', 'tillfoundry-all-product-reviews-for-woocommerce' );
		} elseif ( 'export_limit' === $notice ) {
			$message = sprintf(
				/* translators: %s: maximum number of rows in one export. */
				__( 'The current filters match more than %s reviews, so the export was not started. Narrow the filters and export again so the file is complete.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				number_format_i18n( self::EXPORT_LIMIT )
			);
		}

		if ( '' === $message ) {
			return;
		}

		/*
		 * A partial no-op carries a secondary count: some selected reviews
		 * changed and some were already in the requested state. Say so rather
		 * than letting the success line imply that every selected review moved.
		 */
		if ( $unchanged > 0 && 'no-op' !== $notice ) {
			$message .= ' ' . sprintf(
				/* translators: %s: number of selected reviews that were already in the requested state. */
				_n(
					'%s selected review was already in that state and was left unchanged.',
					'%s selected reviews were already in that state and were left unchanged.',
					$unchanged,
					'tillfoundry-all-product-reviews-for-woocommerce'
				),
				number_format_i18n( $unchanged )
			);
		}

		$class = in_array( $notice, array( 'skipped', 'export_empty', 'export_limit', 'no_bulk_action', 'no-op' ), true ) ? 'notice-warning' : 'notice-success';

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( $message )
		);
	}

	/**
	 * Notice message definitions.
	 *
	 * @return array<string, array{single: string, plural: string}>
	 */
	private static function notice_messages() {
		return array(
			'approved'       => array(
				'single' => __( '1 review approved.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				/* translators: %s: number of reviews. */
				'plural' => __( '%s reviews approved.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
			'unapproved'     => array(
				'single' => __( '1 review set to pending.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				/* translators: %s: number of reviews. */
				'plural' => __( '%s reviews set to pending.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
			'spammed'        => array(
				'single' => __( '1 review marked as spam.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				/* translators: %s: number of reviews. */
				'plural' => __( '%s reviews marked as spam.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
			'unspammed'      => array(
				'single' => __( '1 review removed from spam.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				/* translators: %s: number of reviews. */
				'plural' => __( '%s reviews removed from spam.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
			'trashed'        => array(
				'single' => __( '1 review moved to trash.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				/* translators: %s: number of reviews. */
				'plural' => __( '%s reviews moved to trash.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
			'untrashed'      => array(
				'single' => __( '1 review restored from the trash.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				/* translators: %s: number of reviews. */
				'plural' => __( '%s reviews restored from the trash.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
			'deleted'        => array(
				'single' => __( '1 review permanently deleted.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				/* translators: %s: number of reviews. */
				'plural' => __( '%s reviews permanently deleted.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
			'skipped'        => array(
				'single' => __( 'You are not allowed to moderate that review.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'plural' => __( 'Some reviews were skipped because you are not allowed to moderate them.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
			'no-op'          => array(
				'single' => __( 'Nothing changed: the selected review was already in that state.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				/* translators: %s: number of reviews. */
				'plural' => __( 'Nothing changed: %s selected reviews were already in that state.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
			'no_bulk_action' => array(
				'single' => __( 'Please select a bulk action first.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'plural' => __( 'Please select a bulk action first.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			),
		);
	}

	/**
	 * Handle row actions, bulk actions and CSV export.
	 *
	 * @return void
	 */
	public static function handle_requests() {
		self::$confirmation = null;

		if ( self::is_settings_page() ) {
			self::handle_settings_save();
			return;
		}

		if ( ! self::is_plugin_page() || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		/*
		 * The second, explicit step of a permanent deletion. Only this request
		 * reaches wp_delete_comment(); the row link and the bulk submit that
		 * precede it stop at the confirmation screen below. The nonce is new,
		 * so the first step's nonce cannot be replayed as a deletion.
		 */
		if ( isset( $_POST['tillapr_confirm_delete'] ) ) {
			check_admin_referer( 'tillapr_confirm_delete', 'tillapr_confirm_nonce' );

			$review_ids = isset( $_POST['reviews'] ) ? wp_parse_id_list( wp_unslash( $_POST['reviews'] ) ) : array();

			self::moderate_many( self::deletable_review_ids( $review_ids ), 'delete' );
		}

		// CSV export.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified on the next line.
		if ( isset( $_GET['tillapr_action'] ) && 'export' === sanitize_key( wp_unslash( $_GET['tillapr_action'] ) ) ) {
			check_admin_referer( 'tillapr_export' );
			self::export_csv();
		}

		// Single row action.
		if ( isset( $_GET['tillapr_row_action'], $_GET['review'] ) ) {
			$review_id = absint( wp_unslash( $_GET['review'] ) );
			$action    = sanitize_key( wp_unslash( $_GET['tillapr_row_action'] ) );

			check_admin_referer( 'tillapr_row_' . $review_id );

			/*
			 * A permanent delete is not carried out by following its own link:
			 * the link opens the confirmation screen, and only the review of
			 * that screen's second submit deletes anything.
			 */
			if ( 'delete' === $action ) {
				self::$confirmation = self::confirmation_for( array( $review_id ) );
				return;
			}

			$result = self::moderate( $review_id, $action );

			self::redirect( array( 'tillapr_notice' => $result ) );
		}

		// Bulk action.
		if ( isset( $_POST['tillapr_bulk_action'], $_POST['reviews'] ) ) {
			check_admin_referer( 'tillapr_bulk_action', 'tillapr_bulk_nonce' );

			$action     = sanitize_key( wp_unslash( $_POST['tillapr_bulk_action'] ) );
			$review_ids = wp_parse_id_list( wp_unslash( $_POST['reviews'] ) );

			/*
			 * The placeholder option ("Bulk actions", value "-1") is submitted
			 * by browsers with JavaScript disabled. Without this guard every
			 * moderate() call returns "skipped" and a capable user is told they
			 * are not allowed to moderate, which is false.
			 */
			if ( ! in_array( $action, self::BULK_ACTIONS, true ) ) {
				self::redirect( array( 'tillapr_notice' => 'no_bulk_action' ) );
			}

			// Permanent bulk deletion waits for the confirmation screen too.
			if ( 'delete' === $action ) {
				self::$confirmation = self::confirmation_for( $review_ids );
				return;
			}

			/*
			 * moderate() enforces current_user_can( 'edit_comment', $review_id ).
			 * WordPress deletes a comment through that capability; there is no
			 * separate `delete_comment` capability to check.
			 */
			self::moderate_many( $review_ids, $action );
		}
	}

	/**
	 * Build the confirmation state for a permanent deletion.
	 *
	 * Reviews the current user cannot moderate are dropped rather than shown
	 * on the confirmation screen. When nothing is left there is no deletion to
	 * confirm, so the request falls through to the usual "skipped" notice.
	 *
	 * @param int[] $review_ids Review (comment) IDs from the first request.
	 * @return array{ids: int[], single: bool}
	 */
	private static function confirmation_for( array $review_ids ) {
		$review_ids = self::deletable_review_ids( $review_ids );

		if ( ! $review_ids ) {
			self::redirect( array( 'tillapr_notice' => 'skipped' ) );
		}

		return array(
			'ids'    => $review_ids,
			'single' => ( 1 === count( $review_ids ) ),
		);
	}

	/**
	 * Filter a request's review IDs down to comments this user may delete.
	 *
	 * @param int[] $review_ids Review (comment) IDs.
	 * @return int[]
	 */
	private static function deletable_review_ids( array $review_ids ) {
		$valid = array();

		foreach ( $review_ids as $review_id ) {
			$review_id = (int) $review_id;
			$review    = $review_id > 0 ? get_comment( $review_id ) : false;

			if ( ! $review || ! current_user_can( 'edit_comment', $review_id ) ) {
				continue;
			}

			/*
			 * Mirror moderate()'s permanent-delete guard: outside a site with
			 * no trash, only a trashed or spammed review can be hard-deleted.
			 * A stale "delete" link on an approved review must not even reach
			 * a confirmation screen for a change that would then be refused.
			 */
			if ( ! self::trash_disabled() && ! in_array( wp_get_comment_status( $review ), array( 'trash', 'spam' ), true ) ) {
				continue;
			}

			$valid[] = $review_id;
		}

		return array_values( array_unique( $valid ) );
	}

	/**
	 * Apply one moderation action to many reviews and redirect with the tally.
	 *
	 * A selection can mix reviews that changed with reviews that were already in
	 * the requested state (approving a page that holds both approved and pending
	 * reviews). Report the real change when there was one, and carry the
	 * unchanged remainder as a secondary count so the notice does not overstate
	 * the result. When nothing changed at all the message is "no-op", never a
	 * success key.
	 *
	 * @param int[]  $review_ids Review (comment) IDs.
	 * @param string $action     One of approve, unapprove, spam, unspam, trash, untrash, delete.
	 * @return void
	 */
	private static function moderate_many( array $review_ids, $action ) {
		$results = array();

		foreach ( $review_ids as $review_id ) {
			// moderate() checks the per-review edit_comment capability itself.
			$result = self::moderate( $review_id, $action );

			if ( 'skipped' === $result ) {
				continue;
			}

			$results[ $result ] = isset( $results[ $result ] ) ? $results[ $result ] + 1 : 1;
		}

		$unchanged = isset( $results['no-op'] ) ? (int) $results['no-op'] : 0;
		unset( $results['no-op'] );

		if ( $results ) {
			$notice = (string) key( $results );
			$args   = array(
				'tillapr_notice' => $notice,
				'tillapr_count'  => (int) $results[ $notice ],
			);

			if ( $unchanged > 0 ) {
				$args['tillapr_unchanged'] = $unchanged;
			}

			self::redirect( $args );
		}

		if ( $unchanged > 0 ) {
			self::redirect(
				array(
					'tillapr_notice' => 'no-op',
					'tillapr_count'  => $unchanged,
				)
			);
		}

		self::redirect( array( 'tillapr_notice' => 'skipped' ) );
	}

	/**
	 * The deletion awaiting confirmation on this request, if any.
	 *
	 * @return array{ids: int[], single: bool}|null
	 */
	public static function pending_confirmation() {
		return self::$confirmation;
	}

	/**
	 * Whether the site has trashing disabled (EMPTY_TRASH_DAYS = 0).
	 *
	 * Core's WP_Comments_List_Table::get_bulk_actions() and
	 * handle_row_actions() both branch on this, and wp_trash_comment() calls
	 * wp_delete_comment() when it is set, so every caller that offers or
	 * applies a trash action has to branch on it too. Without this the screen
	 * advertises "Move to trash" while permanently deleting the review.
	 *
	 * @return bool
	 */
	public static function trash_disabled() {
		return defined( 'EMPTY_TRASH_DAYS' ) && 0 === (int) EMPTY_TRASH_DAYS;
	}

	/**
	 * Bulk actions that are valid for the reviews behind a status filter.
	 *
	 * Mirrors WordPress core's WP_Comments_List_Table::get_bulk_actions(): the
	 * dropdown only offers an action that can apply to every review the filter
	 * can return. "Restore from trash" is therefore offered on the Trash view
	 * only and "Remove from spam" on the Spam view only, instead of both being
	 * offered on every view and silently demoting approved reviews.
	 *
	 * @param string $status Current status filter (all, approve, hold, spam, trash).
	 * @return array<string, string> Action key => translated label.
	 */
	public static function bulk_actions_for_status( $status ) {
		$actions = array();

		if ( in_array( $status, array( 'all', 'approve' ), true ) ) {
			$actions['unapprove'] = __( 'Set to pending', 'tillfoundry-all-product-reviews-for-woocommerce' );
		}

		if ( in_array( $status, array( 'all', 'hold' ), true ) ) {
			$actions['approve'] = __( 'Approve', 'tillfoundry-all-product-reviews-for-woocommerce' );
		}

		if ( in_array( $status, array( 'all', 'approve', 'hold', 'trash' ), true ) ) {
			$actions['spam'] = __( 'Mark as spam', 'tillfoundry-all-product-reviews-for-woocommerce' );
		}

		if ( 'trash' === $status ) {
			$actions['untrash'] = __( 'Restore from trash', 'tillfoundry-all-product-reviews-for-woocommerce' );
		}

		if ( 'spam' === $status ) {
			$actions['unspam'] = __( 'Remove from spam', 'tillfoundry-all-product-reviews-for-woocommerce' );
		}

		if ( in_array( $status, array( 'trash', 'spam' ), true ) ) {
			$actions['delete'] = __( 'Delete permanently', 'tillfoundry-all-product-reviews-for-woocommerce' );
		} elseif ( self::trash_disabled() ) {
			/*
			 * With EMPTY_TRASH_DAYS = 0 there is no trash to move a review to.
			 * Mirror core: offer "Delete permanently" in place of "Move to
			 * trash", because wp_trash_comment() would delete the review while
			 * the notice claimed it had been trashed.
			 */
			$actions['delete'] = __( 'Delete permanently', 'tillfoundry-all-product-reviews-for-woocommerce' );
		} else {
			$actions['trash'] = __( 'Move to trash', 'tillfoundry-all-product-reviews-for-woocommerce' );
		}

		return $actions;
	}

	/**
	 * Apply a moderation action to a single review.
	 *
	 * @param int    $review_id Review (comment) ID.
	 * @param string $action    One of approve, unapprove, spam, unspam, trash, untrash, delete.
	 * @return string Result key used in notices: a success key, "no-op" when the
	 *                review was already in the requested state, or "skipped".
	 */
	public static function moderate( $review_id, $action ) {
		$review = get_comment( $review_id );

		if ( ! $review || ! current_user_can( 'edit_comment', $review_id ) ) {
			return 'skipped';
		}

		$before = wp_get_comment_status( $review );

		/*
		 * Un-spam and un-trash are only meaningful from the status they restore.
		 * Core's wp_unspam_comment() and wp_untrash_comment() read the stored
		 * `_wp_trash_meta_status` meta and fall back to "0" when it is absent,
		 * so calling either on a review that was never spammed or trashed sets
		 * an approved review to Pending. Refuse before touching the row: a
		 * stale form or a hand-crafted request must not silently demote a
		 * review while the notice claims it was restored.
		 */
		if ( 'unspam' === $action && 'spam' !== $before ) {
			return 'no-op';
		}

		if ( 'untrash' === $action && 'trash' !== $before ) {
			return 'no-op';
		}

		/*
		 * Permanent deletion is only offered from Trash and Spam, matching core
		 * and the row actions. Refuse it elsewhere rather than hard-deleting an
		 * approved review that a stale or crafted bulk form happened to name.
		 * When trashing is disabled there is no Trash view, so core offers the
		 * permanent delete from every status and this guard must not refuse it.
		 */
		if ( 'delete' === $action && ! self::trash_disabled() && ! in_array( $before, array( 'trash', 'spam' ), true ) ) {
			return 'no-op';
		}

		switch ( $action ) {
			case 'approve':
				wp_set_comment_status( $review_id, 'approve' );
				break;

			case 'unapprove':
				wp_set_comment_status( $review_id, 'hold' );
				break;

			case 'spam':
				wp_spam_comment( $review_id );
				break;

			case 'unspam':
				wp_unspam_comment( $review_id );
				break;

			case 'trash':
				if ( self::trash_disabled() ) {
					/*
					 * No trash exists: core's wp_trash_comment() would itself
					 * call wp_delete_comment(). Call it directly so a stale
					 * "trash" link cannot permanently delete a review while the
					 * result is reported as a move to trash. The review is gone
					 * for good either way, so the media it owns goes with it.
					 */
					self::delete_review_attachments( $review_id, $review );
					wp_delete_comment( $review_id, true );
				} else {
					wp_trash_comment( $review_id );
				}
				break;

			case 'untrash':
				wp_untrash_comment( $review_id );
				break;

			case 'delete':
				/*
				 * The confirmation screen promises "This cannot be undone".
				 * Deleting only the comment row would leave the customer's
				 * uploaded photos, their attachment metadata and their files
				 * in the media library, reachable by URL after the review is
				 * gone. Remove the media the review owns first, then let
				 * wp_delete_comment() remove the review itself.
				 */
				self::delete_review_attachments( $review_id, $review );
				wp_delete_comment( $review_id, true );
				break;

			default:
				return 'skipped';
		}

		return self::moderation_result( $review_id, $action, $before );
	}

	/**
	 * Delete the media library attachments a review owns.
	 *
	 * A photo review stores its attachments as IDs in the `reviews-images`
	 * comment meta. Deleting the comment alone leaves those attachment posts,
	 * their metadata and their files in the media library. The media is only
	 * removed for an attachment that belongs to this review: entries that are
	 * URLs (imported reviews), IDs that are not attachments, and attachments
	 * owned by another review, the product's featured image or its gallery are
	 * all skipped. A crafted meta value must not be able to delete the shop's
	 * product imagery.
	 *
	 * @param int        $review_id Review (comment) ID.
	 * @param WP_Comment $review    Review being deleted.
	 * @return void
	 */
	private static function delete_review_attachments( $review_id, $review ) {
		$attachment_ids = self::review_attachment_ids( (int) $review_id );

		if ( ! $attachment_ids ) {
			return;
		}

		$product_id = (int) $review->comment_post_ID > 0 ? (int) $review->comment_post_ID : 0;

		foreach ( $attachment_ids as $attachment_id ) {
			if ( ! self::attachment_is_owned_by_review( $attachment_id, (int) $review_id, $product_id ) ) {
				continue;
			}

			wp_delete_attachment( $attachment_id, true );
		}
	}

	/**
	 * Collect the attachment IDs stored in a review's media meta.
	 *
	 * The meta can also hold plain URLs, so only integer-shaped entries are
	 * returned. A malformed entry is ignored rather than cast to an ID.
	 *
	 * @param int $review_id Review (comment) ID.
	 * @return int[]
	 */
	private static function review_attachment_ids( $review_id ) {
		$raw = get_comment_meta( (int) $review_id, tillapr_get_review_images_meta_key(), true );

		if ( empty( $raw ) ) {
			return array();
		}

		$ids = array();

		foreach ( ( is_array( $raw ) ? $raw : array( $raw ) ) as $entry ) {
			if ( is_array( $entry ) || is_object( $entry ) ) {
				continue;
			}

			if ( is_int( $entry ) || ( is_string( $entry ) && preg_match( '/^\d+$/', trim( $entry ) ) ) ) {
				$id = absint( $entry );

				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Whether an attachment was created for, and still belongs to, a review.
	 *
	 * Submissions made by this plugin record the owning review in the
	 * `_tillapr_review_id` post meta, which is authoritative when present. For
	 * media written by a third-party photo review plugin (or by an older
	 * release) the fallback accepts only an unattached attachment, or one
	 * attached to the reviewed product that is not the product's featured
	 * image and not part of its gallery.
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @param int $review_id     Review (comment) ID.
	 * @param int $product_id    Product the review belongs to.
	 * @return bool
	 */
	private static function attachment_is_owned_by_review( $attachment_id, $review_id, $product_id ) {
		$attachment = get_post( (int) $attachment_id );

		if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type ) {
			return false;
		}

		$owner = (int) get_post_meta( (int) $attachment_id, '_tillapr_review_id', true );

		if ( $owner > 0 ) {
			return $owner === (int) $review_id;
		}

		$parent = (int) $attachment->post_parent;

		if ( 0 !== $parent && $parent !== (int) $review_id && $parent !== (int) $product_id ) {
			return false;
		}

		if ( $product_id > 0 ) {
			if ( (int) get_post_thumbnail_id( $product_id ) === (int) $attachment_id ) {
				return false;
			}

			$gallery = (string) get_post_meta( $product_id, '_product_image_gallery', true );

			if ( '' !== $gallery ) {
				$gallery_ids = array_map( 'absint', explode( ',', $gallery ) );

				if ( in_array( (int) $attachment_id, $gallery_ids, true ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Read a review's status back after a moderation call.
	 *
	 * The core functions return a boolean that only says the write was
	 * attempted, not that the review reached the requested state, and a
	 * transition that changed nothing would otherwise be reported as success
	 * ("N reviews approved" when they were already approved). Comparing the
	 * status before and after turns that into a distinct "no-op".
	 *
	 * @param int    $review_id Review (comment) ID.
	 * @param string $action    Action that was just applied.
	 * @param string $before    Comment status before the action.
	 * @return string Result key used in notices.
	 */
	private static function moderation_result( $review_id, $action, $before ) {
		$comment = get_comment( $review_id );

		/*
		 * A missing row means a permanent delete. That is the direct 'delete'
		 * action, but also a 'trash' request on a site with EMPTY_TRASH_DAYS = 0,
		 * where wp_trash_comment() deletes. Reporting "trashed" for a row that
		 * no longer exists tells the user the review is recoverable when its
		 * content is already gone.
		 */
		if ( ! $comment ) {
			return 'deleted';
		}

		if ( 'delete' === $action ) {
			return 'no-op';
		}

		$after = wp_get_comment_status( $comment );

		/*
		 * No movement means the review was already in the requested state (or
		 * core could not make the change). That is a no-op, not a success.
		 */
		if ( $after === $before ) {
			return 'no-op';
		}

		$success = array(
			'approve'   => 'approved',
			'unapprove' => 'unapproved',
			'spam'      => 'spammed',
			'trash'     => 'trashed',
			'unspam'    => 'unspammed',
			'untrash'   => 'untrashed',
		);

		return isset( $success[ $action ] ) ? $success[ $action ] : 'no-op';
	}

	/**
	 * Redirect back to the screen preserving the current filters.
	 *
	 * @param array $args Extra query arguments.
	 * @return void
	 */
	private static function redirect( array $args = array() ) {
		wp_safe_redirect( self::page_url( $args ) );
		exit;
	}

	/**
	 * Current screen URL, optionally preserving active filters.
	 *
	 * @param array $overrides    Extra query arguments. A null value removes the argument.
	 * @param bool  $keep_filters Whether to keep the active filters.
	 * @return string
	 */
	public static function page_url( array $overrides = array(), $keep_filters = true ) {
		$args = array( 'page' => self::PAGE_SLUG );

		if ( $keep_filters ) {
			foreach ( self::current_filters() as $key => $value ) {
				$is_default = ( '' === $value || 0 === $value || in_array( $value, array( 'all', 'date', 'DESC' ), true ) || 1 === $value );

				if ( $is_default && ! array_key_exists( $key, $overrides ) ) {
					continue;
				}

				/*
				 * The list form submits the search box as `s`, which is what
				 * current_filters() reads. The internal key is `search`; writing
				 * that key into the URL would be read back as an unknown
				 * argument and the search would silently disappear on the next
				 * request (a status card, pagination or the delete confirmation
				 * Cancel link).
				 */
				$arg_key          = ( 'search' === $key ) ? 's' : $key;
				$args[ $arg_key ] = $value;
			}
		}

		$args = array_merge( $args, $overrides );

		foreach ( $args as $key => $value ) {
			if ( null === $value || '' === $value || false === $value ) {
				unset( $args[ $key ] );
			}
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Sanitised filters from the current request.
	 *
	 * @return array
	 */
	public static function current_filters() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters, sanitised below.
		$request = wp_unslash( $_GET );

		$statuses = array( 'all', 'approve', 'hold', 'spam', 'trash' );

		// Every value below is guarded against array input before it is cast:
		// a query string such as `?category[]=x` must not reach a string cast
		// (which would emit "Array to string conversion" and store "Array").
		$status = isset( $request['status'] ) && ! is_array( $request['status'] ) ? sanitize_key( $request['status'] ) : 'all';

		if ( ! in_array( $status, $statuses, true ) ) {
			$status = 'all';
		}

		$verified = isset( $request['verified'] ) && ! is_array( $request['verified'] ) ? sanitize_key( $request['verified'] ) : '';

		if ( ! in_array( $verified, array( 'yes', 'no' ), true ) ) {
			$verified = '';
		}

		$orderby = isset( $request['orderby'] ) && ! is_array( $request['orderby'] ) ? sanitize_key( $request['orderby'] ) : 'date';
		$orderby = in_array( $orderby, array( 'date', 'rating' ), true ) ? $orderby : 'date';

		$photos = isset( $request['photos'] ) && ! is_array( $request['photos'] ) ? sanitize_key( $request['photos'] ) : '';

		if ( ! in_array( $photos, array( 'yes', 'no' ), true ) ) {
			$photos = '';
		}

		$order = isset( $request['order'] ) && ! is_array( $request['order'] ) && 'ASC' === strtoupper( (string) $request['order'] ) ? 'ASC' : 'DESC';

		$product_id = isset( $request['product_id'] ) && ! is_array( $request['product_id'] ) ? absint( $request['product_id'] ) : 0;

		if ( ! $product_id && isset( $request['product_filter'] ) && ! is_array( $request['product_filter'] ) ) {
			$product_id = absint( $request['product_filter'] );
		}

		return array(
			'product_id' => $product_id,
			'category'   => isset( $request['category'] ) && ! is_array( $request['category'] ) ? sanitize_text_field( $request['category'] ) : '',
			'rating'     => isset( $request['rating'] ) && ! is_array( $request['rating'] ) ? min( 5, max( 0, (int) $request['rating'] ) ) : 0,
			'status'     => $status,
			'verified'   => $verified,
			'photos'     => $photos,
			'search'     => isset( $request['s'] ) && ! is_array( $request['s'] ) ? sanitize_text_field( $request['s'] ) : '',
			'orderby'    => $orderby,
			'order'      => $order,
			'per_page'   => isset( $request['per_page'] ) && ! is_array( $request['per_page'] ) ? min( 200, max( 1, (int) $request['per_page'] ) ) : 20,
			'paged'      => isset( $request['paged'] ) && ! is_array( $request['paged'] ) ? max( 1, (int) $request['paged'] ) : 1,
		);
	}

	/**
	 * Whether a search or non-status filter narrows the review list.
	 *
	 * The status cards are themselves filters, but the read-only average tile
	 * deliberately keeps the storefront figure while only a status tab is
	 * selected; this is the scope that must move it with the list.
	 *
	 * @param array $filters Sanitised filters from current_filters().
	 * @return bool
	 */
	public static function has_scope_filters( array $filters ) {
		return (
			! empty( $filters['product_id'] )
			|| '' !== (string) $filters['category']
			|| ! empty( $filters['rating'] )
			|| '' !== (string) $filters['verified']
			|| '' !== (string) $filters['photos']
			|| '' !== (string) $filters['search']
		);
	}

	/**
	 * Whether any export-scoping filter differs from its default.
	 *
	 * Ordering and per-page controls are excluded on purpose: they do not
	 * change which reviews the CSV contains, and export_csv() overrides
	 * per_page anyway. Search/product/category/rating/status/verified/photos
	 * all narrow the exported set, so the button must say so.
	 *
	 * @param array $filters Sanitised filters from current_filters().
	 * @return bool
	 */
	public static function has_export_filters( array $filters ) {
		return (
			self::has_scope_filters( $filters )
			|| 'all' !== (string) $filters['status']
		);
	}

	/**
	 * Map filters to review query arguments.
	 *
	 * @param array $filters Sanitised filters.
	 * @return array
	 */
	public static function args_from_filters( array $filters ) {
		return array(
			'per_page'        => $filters['per_page'],
			'page'            => $filters['paged'],
			'product_id'      => $filters['product_id'] ? array( $filters['product_id'] ) : array(),
			'category'        => $filters['category'],
			'rating'          => $filters['rating'],
			'verified'        => $filters['verified'],
			'photos'          => $filters['photos'],
			'status'          => $filters['status'],
			'search'          => $filters['search'],
			'orderby'         => $filters['orderby'],
			'order'           => $filters['order'],
			'include_replies' => true,
			'post_status'     => 'any',
		);
	}

	/**
	 * Products that have at least one review, with their review counts.
	 *
	 * @param int $limit Maximum number of products.
	 * @return array<int, array{title: string, count: int}>
	 */
	public static function products_with_reviews( $limit = 500 ) {
		global $wpdb;

		$cache_key = 'tillapr_products_' . TILLAPR_Reviews::aggregate_version() . '_' . (int) $limit;
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return (array) $cached;
		}

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached a few lines below.
			$wpdb->prepare(
				"SELECT c.comment_post_ID AS product_id, COUNT(*) AS review_count, MAX(p.post_title) AS post_title
				FROM {$wpdb->comments} AS c
				INNER JOIN {$wpdb->posts} AS p ON p.ID = c.comment_post_ID
				WHERE p.post_type = 'product' AND c.comment_type IN ('review','comment','')
				GROUP BY c.comment_post_ID
				ORDER BY MAX(p.post_title) ASC
				LIMIT %d",
				(int) $limit
			),
			ARRAY_A
		);

		$products = array();

		foreach ( (array) $rows as $row ) {
			$products[ (int) $row['product_id'] ] = array(
				'title' => (string) $row['post_title'],
				'count' => (int) $row['review_count'],
			);
		}

		set_transient( $cache_key, $products, HOUR_IN_SECONDS );

		return $products;
	}

	/**
	 * Product categories that have at least one review, with review counts.
	 *
	 * Keyed by term slug so the value round-trips through the existing
	 * `category` filter, which accepts slugs (and IDs). Read with one direct
	 * query and cached against the coarse aggregate_version() key, exactly like
	 * products_with_reviews(). Safe when WooCommerce is inactive: the
	 * `product_cat` taxonomy simply has no terms, so the result is empty.
	 *
	 * @param int $limit Maximum number of categories.
	 * @return array<string, array{name: string, count: int}>
	 */
	public static function categories_with_reviews( $limit = 500 ) {
		global $wpdb;

		$cache_key = 'tillapr_categories_' . TILLAPR_Reviews::aggregate_version() . '_' . (int) $limit;
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return (array) $cached;
		}

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached a few lines below.
			$wpdb->prepare(
				"SELECT t.slug AS slug, t.name AS name, COUNT(DISTINCT c.comment_ID) AS review_count
				FROM {$wpdb->comments} AS c
				INNER JOIN {$wpdb->term_relationships} AS tr ON tr.object_id = c.comment_post_ID
				INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_cat'
				INNER JOIN {$wpdb->terms} AS t ON t.term_id = tt.term_id
				WHERE c.comment_type IN ('review','comment','')
				GROUP BY t.term_id, t.slug, t.name
				ORDER BY t.name ASC
				LIMIT %d",
				(int) $limit
			),
			ARRAY_A
		);

		$categories = array();

		foreach ( (array) $rows as $row ) {
			$slug = (string) $row['slug'];

			if ( '' === $slug || isset( $categories[ $slug ] ) ) {
				continue;
			}

			$categories[ $slug ] = array(
				'name'  => (string) $row['name'],
				'count' => (int) $row['review_count'],
			);
		}

		set_transient( $cache_key, $categories, HOUR_IN_SECONDS );

		return $categories;
	}

	/**
	 * Render the admin screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to moderate reviews.', 'tillfoundry-all-product-reviews-for-woocommerce' ) );
		}

		$filters = self::current_filters();
		$args    = self::args_from_filters( $filters );
		$result  = TILLAPR_Reviews::get_reviews( $args );

		// One cache prime for the thumbnails rendered in the table.
		tillapr_prime_review_image_caches( $result['reviews'] );

		// Summary of the current filter set, ignoring the star filter so the
		// distribution stays visible while a rating is selected.
		$stats = TILLAPR_Reviews::get_stats(
			array_merge(
				$args,
				array(
					'rating' => 0,
					'page'   => 1,
				)
			)
		);

		/*
		 * The status cards are admin-only, so they are not part of the shared
		 * front-end aggregate. Asking for them here keeps the four COUNT
		 * queries off every cold front-end summary request.
		 *
		 * Scope the counts to the active search and non-status filters: with
		 * "6 approved" above a search that matches nothing the cards read as
		 * result counts, not status filters, and contradicted the empty table.
		 */
		$card_args         = $args;
		$card_args['page'] = 1;
		$stats['statuses'] = TILLAPR_Reviews::get_status_counts( $card_args );

		/*
		 * With no filter applied the "Average rating" card is limited to
		 * approved reviews: it is the number customers see on the storefront.
		 * Once a search or non-status filter is active, a store-wide average sat
		 * above a filtered table and contradicted both the cards and the
		 * distribution beside it, so the tile follows the same review set as the
		 * list instead. A status tab alone keeps the storefront figure, which is
		 * what the card's "approved" label says it is.
		 * The rating distribution below deliberately ignores only the star
		 * filter (so it stays visible while a rating is selected); the tile must
		 * not, or picking "1 star" would leave the average unchanged.
		 */
		$storefront_stats = TILLAPR_Reviews::get_stats(
			array(
				'status'      => 'approve',
				'post_status' => 'publish',
				'per_page'    => 1,
			)
		);

		$has_scope_filters = self::has_scope_filters( $filters );

		if ( $has_scope_filters && ! empty( $filters['rating'] ) ) {
			// get_stats() ignores paging/ordering, so this is the tile's scope.
			$summary_stats = TILLAPR_Reviews::get_stats(
				array_merge(
					$args,
					array(
						'page' => 1,
					)
				)
			);
		} elseif ( $has_scope_filters ) {
			// $stats already has the star filter zeroed; the tile wants it.
			$summary_stats = $stats;
		} else {
			$summary_stats = $storefront_stats;
		}

		$view = array(
			'filters'         => $filters,
			'args'            => $args,
			'result'          => $result,
			'stats'           => $stats,
			'average'         => (float) $summary_stats['average'],
			'average_rated'   => (int) $summary_stats['rated_total'],
			'average_scoped'  => $has_scope_filters,
			'products'        => self::products_with_reviews(),
			'categories'      => self::categories_with_reviews(),
			'product'         => $filters['product_id'] && function_exists( 'wc_get_product' ) ? wc_get_product( $filters['product_id'] ) : null,
			'reviews_page'    => (int) get_option( 'tillapr_reviews_page_id' ),
			'export_url'      => wp_nonce_url( self::page_url( array( 'tillapr_action' => 'export' ) ), 'tillapr_export' ),
			'export_filtered' => self::has_export_filters( $filters ),
			// Secondary route to the settings screen, shown only to users who may change it.
			'settings_url'    => current_user_can( self::SETTINGS_CAPABILITY ) ? admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) : '',
		);

		require TILLAPR_PATH . 'includes/views/admin-page.php';
	}

	/**
	 * Human readable comment status.
	 *
	 * @param WP_Comment $review Review.
	 * @return string
	 */
	public static function status_label( $review ) {
		switch ( wp_get_comment_status( $review ) ) {
			case 'approved':
				return __( 'Approved', 'tillfoundry-all-product-reviews-for-woocommerce' );
			case 'unapproved':
				return __( 'Pending', 'tillfoundry-all-product-reviews-for-woocommerce' );
			case 'spam':
				return __( 'Spam', 'tillfoundry-all-product-reviews-for-woocommerce' );
			case 'trash':
				return __( 'Trash', 'tillfoundry-all-product-reviews-for-woocommerce' );
		}

		return __( 'Unknown', 'tillfoundry-all-product-reviews-for-woocommerce' );
	}

	/**
	 * Neutralise a spreadsheet formula in a CSV cell.
	 *
	 * A review author or review body beginning with =, +, -, @, a tab or a
	 * carriage return is executed as a formula by Excel, LibreOffice and Google
	 * Sheets. Prefixing a single quote keeps the value readable and stops the
	 * evaluation when the administrator opens the export.
	 *
	 * @param mixed $value Cell value.
	 * @return mixed
	 */
	private static function sanitize_csv_cell( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}

		return $value;
	}

	/**
	 * Save the review page settings.
	 *
	 * @return void
	 */
	private static function handle_settings_save() {
		if ( ! isset( $_POST['tillapr_settings_nonce'] ) ) {
			return;
		}

		if ( ! current_user_can( self::SETTINGS_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'tillfoundry-all-product-reviews-for-woocommerce' ) );
		}

		check_admin_referer( 'tillapr_save_settings', 'tillapr_settings_nonce' );

		/*
		 * Sanitised as it is read, and reduced to the fields the screen posts:
		 * every value is a scalar run through sanitize_text_field(), so nothing
		 * unrecognised or unsanitised reaches the sanitizer, the filter it runs,
		 * or the clamp report below. TILLAPR_Settings::sanitize() then validates
		 * each field against its allowed values.
		 */
		$raw   = isset( $_POST['tillapr_settings'] ) && is_array( $_POST['tillapr_settings'] )
			? TILLAPR_Settings::sanitize_input( map_deep( wp_unslash( $_POST['tillapr_settings'] ), 'sanitize_text_field' ) )
			: array();
		$clean = TILLAPR_Settings::save( $raw );

		/*
		 * A value the sanitizer silently rewrites is a value the screen reported
		 * as saved. Name the fields that were adjusted so the "saved" notice is
		 * not a lie.
		 */
		$clamped = self::clamped_fields( $raw, $clean );
		$args    = array(
			'page'          => self::SETTINGS_SLUG,
			'tillapr_saved' => $clamped ? 'clamped' : 'yes',
		);

		if ( $clamped ) {
			$args['tillapr_clamped'] = implode( ',', array_keys( $clamped ) );
		}

		wp_safe_redirect(
			add_query_arg(
				$args,
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Settings the sanitizer changed from the posted value.
	 *
	 * @param array $raw   Raw posted settings.
	 * @param array $clean Sanitised settings as stored.
	 * @return array<string, string> Field label with the value it was changed to.
	 */
	private static function clamped_fields( array $raw, array $clean ) {
		$labels = array(
			'layout'     => __( 'Design', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'columns'    => __( 'Columns', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'accent'     => __( 'Accent colour', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'per_page'   => __( 'Reviews per page', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'pagination' => __( 'Pagination', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		);

		$changed = array();

		foreach ( $labels as $key => $label ) {
			$raw_value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '';

			// The accent arrives from the paired hex text field when one was sent.
			if ( 'accent' === $key && isset( $raw['accent_hex'] ) && is_scalar( $raw['accent_hex'] ) ) {
				$raw_value = trim( (string) $raw['accent_hex'] );
			}

			if ( '' !== $raw_value && $raw_value !== (string) $clean[ $key ] ) {
				$changed[ $key ] = sprintf(
					/* translators: 1: setting label, 2: value it was changed to. */
					__( '%1$s = %2$s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					$label,
					(string) $clean[ $key ]
				);
			}
		}

		return $changed;
	}

	/**
	 * Render the review page settings screen.
	 *
	 * @return void
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( self::SETTINGS_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'tillfoundry-all-product-reviews-for-woocommerce' ) );
		}

		$view = array(
			'settings'     => TILLAPR_Settings::all(),
			'layouts'      => TILLAPR_Settings::layouts(),
			'reviews_url'  => admin_url( 'admin.php?page=' . self::PAGE_SLUG ),
			'reviews_page' => (int) get_option( 'tillapr_reviews_page_id' ),
		);

		require TILLAPR_PATH . 'includes/views/settings-page.php';
	}

	/**
	 * CSV export.
	 *
	 * @return void
	 */
	private static function export_csv() {
		$args             = self::args_from_filters( self::current_filters() );
		$args['per_page'] = 200;
		$args['page']     = 1;

		/*
		 * Once the CSV headers are sent the response cannot be resumed or
		 * redirected, so a filter set larger than EXPORT_LIMIT is refused up
		 * front with a warning instead of silently cutting the file off.
		 */
		$probe             = $args;
		$probe['per_page'] = 1;
		$probe['page']     = 1;
		$probe_result      = TILLAPR_Reviews::get_reviews( $probe );

		if ( (int) $probe_result['total'] > self::EXPORT_LIMIT ) {
			self::redirect( array( 'tillapr_notice' => 'export_limit' ) );
		}

		// Never send a header-only file for a filter set that matches nothing.
		if ( (int) $probe_result['total'] < 1 ) {
			self::redirect( array( 'tillapr_notice' => 'export_empty' ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=product-reviews-' . gmdate( 'Y-m-d' ) . '.csv' );

		$output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming a download.

		if ( ! $output ) {
			wp_die( esc_html__( 'The export could not be generated.', 'tillfoundry-all-product-reviews-for-woocommerce' ) );
		}

		fputcsv( $output, array( 'Review ID', 'Date', 'Status', 'Rating', 'Verified owner', 'Author', 'Email', 'Product ID', 'Product', 'Review', 'Images' ), ',', '"', '\\' );

		$exported = 0;

		do {
			$result = TILLAPR_Reviews::get_reviews( $args );

			tillapr_prime_review_image_caches( $result['reviews'] );

			foreach ( $result['reviews'] as $review ) {
				$image_urls = array();

				foreach ( tillapr_get_review_images( $review ) as $media ) {
					$image_urls[] = $media['full'];
				}

				fputcsv(
					$output,
					array_map(
						array( __CLASS__, 'sanitize_csv_cell' ),
						array(
							$review->comment_ID,
							$review->comment_date,
							self::status_label( $review ),
							tillapr_get_review_rating( $review ) ? tillapr_get_review_rating( $review ) : '',
							tillapr_is_verified_review( $review ) ? 'yes' : 'no',
							$review->comment_author,
							$review->comment_author_email,
							$review->comment_post_ID,
							get_the_title( (int) $review->comment_post_ID ),
							$review->comment_content,
							implode( ' ', $image_urls ),
						)
					),
					',',
					'"',
					'\\'
				);

				++$exported;
			}

			++$args['page'];
		} while ( $result['page'] < $result['pages'] && $exported < self::EXPORT_LIMIT );

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		exit;
	}
}
