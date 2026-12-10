<?php
/**
 * Front-end shortcode.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the `[all_reviews]` shortcode.
 */
class TILLAPR_Shortcode {

	/**
	 * Primary shortcode tag.
	 *
	 * @var string
	 */
	const TAG = 'all_reviews';

	/**
	 * Shortcode tags handled by the plugin.
	 *
	 * @var string[]
	 */
	const TAGS = array( 'all_reviews', 'tillapr_reviews' );

	/**
	 * Rendered instance counter, used for unique element IDs.
	 *
	 * @var int
	 */
	private static $instance_count = 0;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( self::TAGS as $tag ) {
			add_shortcode( $tag, array( __CLASS__, 'render' ) );
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_assets' ), 20 );
	}

	/**
	 * Register assets so they can be enqueued on demand.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( 'tillapr-reviews', TILLAPR_URL . 'assets/css/reviews.css', array(), TILLAPR_Plugin::asset_version( 'assets/css/reviews.css' ) );
		wp_register_script( 'tillapr-reviews', TILLAPR_URL . 'assets/js/reviews.js', array(), TILLAPR_Plugin::asset_version( 'assets/js/reviews.js' ), true );

		wp_localize_script(
			'tillapr-reviews',
			'tillaprData',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'action'        => TILLAPR_Ajax::ACTION,
				'nonce'         => wp_create_nonce( TILLAPR_Ajax::NONCE ),
				/* translators: 1: first review number, 2: last review number, 3: total number of reviews. */
				'countTemplate' => __( 'Showing %1$s–%2$s of %3$s reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				'i18n'          => array(
					'loading'    => __( 'Loading…', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'loadMore'   => __( 'Load more reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'noMore'     => __( 'No more reviews to load.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'loaded'     => __( 'More reviews loaded.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'error'      => __( 'Reviews could not be loaded. Please try again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'close'      => __( 'Close', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'gallery'    => __( 'Customer photos', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'previous'   => __( 'Previous photo', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'next'       => __( 'Next photo', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					/* translators: 1: photo number, 2: total number of photos. */
					'photoOf'    => __( 'Photo %1$s of %2$s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'mediaError' => __( 'This photo or video could not be loaded.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Enqueue assets early when the current post contains the shortcode.
	 *
	 * The plugin's blocks are checked too: a block render callback runs during
	 * `the_content`, so an enqueue made there would print the stylesheet from the
	 * footer and the design would flash unstyled. Detecting the block here puts
	 * the stylesheet in <head> where it belongs.
	 *
	 * @return void
	 */
	public static function maybe_enqueue_assets() {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();

		if ( ! $post ) {
			return;
		}

		foreach ( self::TAGS as $tag ) {
			if ( has_shortcode( $post->post_content, $tag ) ) {
				self::enqueue_assets();
				return;
			}
		}

		/*
		 * has_block() re-parses the full post content on every call, so probing
		 * the five plugin blocks would cost five passes over the post on every
		 * singular front-end request, including pages that contain none of
		 * them. Parse the content once and look the names up instead.
		 */
		$block_names = self::post_block_names( $post->post_content );

		/*
		 * Only the Reviews and Featured blocks ship script (load more, filters,
		 * the photo lightbox). The Hero, Summary and Rating blocks are static, so
		 * they take the stylesheet alone and the page stays lighter.
		 */
		foreach ( array( 'all-reviews/reviews', 'all-reviews/featured' ) as $block ) {
			if ( isset( $block_names[ $block ] ) ) {
				self::enqueue_assets();
				return;
			}
		}

		foreach ( array( 'all-reviews/hero', 'all-reviews/summary', 'all-reviews/rating' ) as $block ) {
			if ( isset( $block_names[ $block ] ) ) {
				self::enqueue_style();
				return;
			}
		}
	}

	/**
	 * Collect the block names used in a post, including nested blocks.
	 *
	 * @param string $content Post content.
	 * @return array<string, bool> Block names as keys.
	 */
	private static function post_block_names( $content ) {
		$names = array();

		if ( '' === (string) $content || ! function_exists( 'parse_blocks' ) ) {
			return $names;
		}

		$walk = static function ( $blocks ) use ( &$walk, &$names ) {
			foreach ( (array) $blocks as $block ) {
				if ( ! empty( $block['blockName'] ) ) {
					$names[ $block['blockName'] ] = true;
				}

				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};

		$walk( parse_blocks( (string) $content ) );

		return $names;
	}

	/**
	 * Enqueue only the front-end stylesheet.
	 *
	 * Used by the blocks that render a design but no interactive control, so
	 * they never pull in the reviews script they cannot use.
	 *
	 * @return void
	 */
	public static function enqueue_style() {
		if ( ! wp_style_is( 'tillapr-reviews', 'registered' ) ) {
			self::register_assets();
		}

		wp_enqueue_style( 'tillapr-reviews' );
	}

	/**
	 * Enqueue the front-end assets (also called late, during rendering).
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		wp_enqueue_style( 'tillapr-reviews' );
		wp_enqueue_script( 'tillapr-reviews' );

		/*
		 * Design fonts are never loaded from a third party. Every design names
		 * its preferred families with a system fallback, so a theme that already
		 * ships those webfonts gets them and every other site renders with the
		 * bundled stack. This keeps the plugin self-contained and makes no
		 * outbound request at runtime.
		 */
	}

	/**
	 * Default shortcode attributes.
	 *
	 * @return array
	 */
	public static function defaults() {
		$settings = TILLAPR_Settings::all();
		$display  = TILLAPR_Reviews::display_defaults();

		return array_merge(
			$display,
			array(
				'per_page'        => $settings['per_page'],
				'product_id'      => '',
				'category'        => '',
				'rating'          => '',
				'verified'        => '',
				'photos'          => '',
				'status'          => 'approve',
				'search'          => '',
				'orderby'         => 'date',
				'order'           => 'DESC',
				'include_replies' => 'no',
			)
		);
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts    Shortcode attributes.
	 * @param string|null  $content Enclosed content (unused).
	 * @param string       $tag     Shortcode tag.
	 * @return string
	 */
	public static function render( $atts = array(), $content = null, $tag = '' ) {
		if ( ! TILLAPR_Plugin::is_woocommerce_active() ) {
			return TILLAPR_Plugin::requirement_notice();
		}

		$tag  = $tag ? $tag : self::TAG;
		$atts = shortcode_atts( self::defaults(), $atts, $tag );

		return self::output( self::args_from_atts( $atts ), self::display_from_atts( $atts ) );
	}

	/**
	 * Render the review list.
	 *
	 * @param array $args    Query arguments.
	 * @param array $display Display options.
	 * @return string
	 */
	public static function output( $args = array(), $display = array() ) {
		$display = TILLAPR_Reviews::parse_display_args( $display );

		/*
		 * A read-only URL switch between pagination modes. It exists so the
		 * "showing first 200" notice rendered by templates/list.php on an
		 * unpaginated page can hand the shopper a link that actually reaches
		 * the rest of the list. The value is whitelisted exactly like the
		 * shortcode attribute; nothing else can be changed through it.
		 */
		$display['pagination'] = self::request_pagination( $display['pagination'] );

		/*
		 * Keep the configured (shortcode/block) arguments before the URL
		 * filters are merged. The empty panel may only offer "Clear filters"
		 * when clearing the URL reaches the unfiltered list: a rating fixed in
		 * the shortcode, or the photo requirement the lookbook adds below,
		 * cannot be removed by navigating, so that link would reload the same
		 * empty view.
		 */
		$configured_args = TILLAPR_Reviews::parse_args( $args );

		$args = self::enforce_public_scope( self::apply_request_filters( $configured_args ) );

		/*
		 * The summary deliberately ignores the visitor's narrowing filters
		 * (rating, search, verified, photos), so when one of them is active its
		 * totals describe the whole set, not the rows below. Tell the template,
		 * which labels the count "Across all …" instead of "Based on …" so an
		 * empty filtered list cannot read as if the summary had failed.
		 */
		$summary_filtered = (
			! empty( $args['rating'] )
			|| '' !== (string) $args['search']
			|| '' !== (string) $args['verified']
			|| '' !== (string) $args['photos']
		);

		/*
		 * A random order needs one seed for the whole render, so page two is
		 * the next slice of the same shuffle rather than a new one.
		 */
		if ( 'random' === $args['orderby'] ) {
			$args['seed'] = TILLAPR_Reviews::random_seed( $args['seed'] );
		}

		// The lookbook is a photo wall, so it only lists reviews that have photos.
		if ( 'lookbook' === $display['layout'] && '' === $args['photos'] ) {
			$args['photos'] = 'yes';

			// Mirror the design requirement onto the configured baseline so the
			// empty panel knows clearing the URL cannot remove it.
			$configured_args['photos'] = 'yes';
		}

		/*
		 * A shrinking filter that only the URL supplies can be removed by
		 * navigating; one the configured args already pin (or the lookbook's
		 * forced photos) cannot. Offer the empty panel's link only in the first
		 * case, so it never reloads the same empty view.
		 */
		$filters_clearable = false;

		foreach ( array( 'rating', 'verified', 'photos', 'search', 'category', 'product_id' ) as $filter_key ) {
			if ( $configured_args[ $filter_key ] !== $args[ $filter_key ] ) {
				$filters_clearable = true;
				break;
			}
		}

		// Asking for rows sets the page size from the grid.
		if ( $display['rows'] > 0 ) {
			$args['per_page'] = min( 200, max( 1, (int) $display['rows'] * (int) $display['columns'] ) );
		}

		/*
		 * "Show every review on one page" is the whole point of pagination
		 * 'none', and templates/list.php renders no control to reach page two,
		 * so raise the page size to the parse_args() ceiling. This branch only
		 * runs for 'none', leaving the explicit per_page / rows size for
		 * numbered and load-more pagination exactly as the caller set it.
		 */
		if ( 'none' === $display['pagination'] ) {
			$args['per_page'] = 200;
		}

		++self::$instance_count;
		$instance = 'awr-instance-' . self::$instance_count;

		self::enqueue_assets();

		$result = TILLAPR_Reviews::get_reviews( $args );

		$stats = array();

		/*
		 * The summary and the stat rows describe the whole set, so they ignore
		 * the filters a shopper narrows with (a star, a search, verified only).
		 * Otherwise a search with no matches would report "0.0 from 0 reviews"
		 * instead of the store's real rating. The product and category scope
		 * still applies.
		 */
		$page_args = array_merge(
			$args,
			array(
				'rating'   => 0,
				'search'   => '',
				'verified' => '',
				'photos'   => '',
				'page'     => 1,
				'seed'     => 0,
			)
		);

		if ( 'yes' === $display['show_summary'] || in_array( $display['layout'], array( 'testimonials', 'stories', 'journal', 'lookbook', 'customer-stories' ), true ) ) {
			$stats = TILLAPR_Reviews::get_stats( $page_args );
		}

		$is_testimonials = ( 'testimonials' === $display['layout'] );
		$is_stories      = ( 'stories' === $display['layout'] );
		$is_journal      = ( 'journal' === $display['layout'] );
		$is_lookbook     = ( 'lookbook' === $display['layout'] );
		$is_customer     = ( 'customer-stories' === $display['layout'] );
		$is_page_design  = ( $is_testimonials || $is_stories || $is_journal || $is_lookbook || $is_customer );
		$highlights      = $is_page_design ? TILLAPR_Reviews::get_highlights( $page_args ) : array();

		$classes   = array( 'awr-wrapper' );
		$classes[] = 'awr-layout-' . sanitize_html_class( $display['layout'] );

		foreach ( preg_split( '/\s+/', (string) $display['class'], -1, PREG_SPLIT_NO_EMPTY ) as $class ) {
			$classes[] = 'awr-' . sanitize_html_class( $class );
		}

		// Per instance design tokens used by the layout CSS.
		$style = TILLAPR_Reviews::style_variables( $display );

		$html = '<div id="' . esc_attr( $instance ) . '" class="' . esc_attr( implode( ' ', $classes ) ) . '" style="' . esc_attr( $style ) . '" data-awr-root="1" data-awr-mode="' . esc_attr( $display['pagination'] ) . '" data-awr-layout="' . esc_attr( $display['layout'] ) . '">';

		if ( $is_customer && 'yes' === $display['show_hero'] ) {
			$featured_review = null;
			$featured_score  = -1;

			foreach ( $result['reviews'] as $candidate ) {
				$score = ( tillapr_is_verified_review( $candidate ) ? 2 : 0 ) + ( tillapr_review_has_images( $candidate ) ? 1 : 0 );

				if ( $score > $featured_score ) {
					$featured_review = $candidate;
					$featured_score  = $score;
				}
			}

			$html .= TILLAPR_Template::get(
				'customer-hero',
				array(
					'display'    => $display,
					'highlights' => $highlights,
					'featured'   => $featured_review,
					'product_id' => $args['product_id'],
				)
			);
			if ( 'yes' === $display['show_stats'] ) {
				$html .= TILLAPR_Template::get( 'customer-stats', array( 'highlights' => $highlights ) );
			}
		} elseif ( $is_stories && 'yes' === $display['show_hero'] ) {
			$html .= TILLAPR_Template::get(
				'stories-hero',
				array(
					'display'    => $display,
					'highlights' => $highlights,
				)
			);
		} elseif ( $is_journal && 'yes' === $display['show_hero'] ) {
			$html .= TILLAPR_Template::get(
				'journal-hero',
				array(
					'display'    => $display,
					'highlights' => $highlights,
				)
			);
		} elseif ( $is_lookbook && 'yes' === $display['show_hero'] ) {
			$html .= TILLAPR_Template::get( 'lookbook-hero', array( 'display' => $display ) );
		} elseif ( $is_testimonials && 'yes' === $display['show_hero'] ) {
			$html .= TILLAPR_Template::get(
				'hero',
				array(
					'display' => $display,
					'stats'   => $stats,
				)
			);

			if ( 'yes' === $display['show_stats'] ) {
				$html .= TILLAPR_Template::get( 'highlights', array( 'highlights' => $highlights ) );
			}
		} elseif ( 'yes' === $display['show_hero'] && ( '' !== $display['title'] || '' !== $display['eyebrow'] || '' !== $display['intro'] ) ) {
			$html .= '<header class="awr-header">';

			if ( '' !== $display['eyebrow'] ) {
				$html .= '<p class="awr-eyebrow">' . esc_html( $display['eyebrow'] ) . '</p>';
			}

			if ( '' !== $display['title'] ) {
				$html .= '<h2 class="awr-title">' . esc_html( $display['title'] ) . '</h2>';
			}

			if ( '' !== $display['intro'] ) {
				$html .= '<div class="awr-header__intro">' . wp_kses_post( wpautop( $display['intro'] ) ) . '</div>';
			}

			$html .= '</header>';
		}

		if ( 'yes' === $display['show_summary'] ) {
			$html .= TILLAPR_Template::get(
				'summary',
				array(
					'stats'    => $stats,
					'query'    => $args,
					'links'    => self::summary_links( $args ),
					'display'  => $display,
					'filtered' => $summary_filtered,
				)
			);
		}

		if ( 'yes' === $display['show_filters'] ) {
			$categories = ( 'yes' === $display['show_categories'] ) ? TILLAPR_Reviews::get_categories( $args ) : array();

			$html .= TILLAPR_Template::get(
				'filters',
				array(
					'query'       => $args,
					'display'     => $display,
					'base_url'    => self::current_url(),
					'preserved'   => self::preserved_args(),
					'instance'    => $instance,
					'categories'  => $categories,
					'has_reviews' => ! empty( $result['reviews'] ),
				)
			);
		}

		if ( 'yes' === $display['show_grid_head'] && ( $is_journal || $is_lookbook || $is_customer ) && '' !== $display['grid_title'] ) {
			$html .= '<div class="awr-section-head awr-section-head--' . esc_attr( $display['layout'] ) . '">';

			if ( $is_customer ) {
				$html .= '<p class="awr-eyebrow">' . esc_html__( 'Customer stories', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</p>';
			}

			$html .= '<h3 class="awr-section-head__title">' . esc_html( $display['grid_title'] ) . '</h3>';
			$html .= '</div>';
		}

		/*
		 * Paging has to carry the active filters and the shuffle seed: the
		 * permalink the base URL starts from has no query string, so a page
		 * built from the bare URL would silently paginate the unfiltered list.
		 */
		$preserved = self::pagination_args( $args );

		$html .= TILLAPR_Template::get(
			'list',
			array(
				'result'            => $result,
				'query'             => $args,
				'display'           => $display,
				'base_url'          => self::current_url(),
				'preserved'         => $preserved,
				'filters_clearable' => $filters_clearable,
			)
		);

		if ( $is_customer && 'yes' === $display['show_gallery'] ) {
			$html .= TILLAPR_Template::get(
				'customer-gallery',
				array(
					'reviews' => $result['reviews'],
					'title'   => $display['gallery_title'],
					'note'    => $display['gallery_note'],
				)
			);

		} elseif ( $is_stories && 'yes' === $display['show_gallery'] ) {
			$html .= TILLAPR_Template::get(
				'gallery',
				array(
					'reviews' => $result['reviews'],
					'title'   => $display['gallery_title'],
				)
			);
		}

		/*
		 * Testimonials end on the closing band. Stories end on the gallery
		 * first and then the band, as DESIGN.md §3.3 describes: the dark band
		 * is the page's closing beat, not an alternative to the photo wall.
		 */
		if ( $is_testimonials || $is_stories ) {
			$html .= TILLAPR_Template::get(
				'closing',
				array(
					'display'    => $display,
					'highlights' => $highlights,
				)
			);
		}

		$html .= '</div>';

		/**
		 * Filters the rendered shortcode output.
		 *
		 * @param string $html    Rendered markup.
		 * @param array  $result  Query result.
		 * @param array  $args    Query arguments.
		 * @param array  $display Display options.
		 */
		$html = (string) apply_filters( 'tillapr_shortcode_output', $html, $result, $args, $display );

		return self::sanitize_output( $html );
	}

	/**
	 * Sanitise rendered markup at the shortcode's single output boundary.
	 *
	 * The review item templates escape every dynamic value at its own sink and
	 * no longer run wp_kses() per fragment. One allowlist pass here covers the
	 * whole document, including markup added by the
	 * `tillapr_shortcode_output` filter. The block renderer trusts this output
	 * instead of sanitising it again.
	 *
	 * @param string $html Rendered markup.
	 * @return string
	 */
	public static function sanitize_output( $html ) {
		return wp_kses( (string) $html, self::shortcode_allowed_html() );
	}

	/**
	 * Allowlist markup emitted by the shortcode and accepted from its output filter.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function shortcode_allowed_html() {
		$allowed = wp_kses_allowed_html( 'post' );

		/*
		 * The templates emit the plugin's inline SVG icons (the empty-state
		 * search mark, the highlight stats and the closing quote). The core
		 * post allowlist knows nothing about SVG, so without this merge the
		 * final wp_kses() strips every icon and leaves an empty <span>.
		 */
		foreach ( tillapr_svg_allowed_html() as $tag => $attributes ) {
			$allowed[ $tag ] = isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] )
				? array_merge( $allowed[ $tag ], $attributes )
				: $attributes;
		}

		$allowed['div']['id']                     = true;
		$allowed['div']['class']                  = true;
		$allowed['div']['style']                  = true;
		$allowed['div']['data-awr-root']          = true;
		$allowed['div']['data-awr-mode']          = true;
		$allowed['div']['data-awr-layout']        = true;
		$allowed['div']['data-awr-filters']       = true;
		$allowed['div']['data-awr-gallery']       = true;
		$allowed['div']['data-awr-footer']        = true;
		$allowed['ul']['class']                   = true;
		$allowed['ul']['data-awr-list']           = true;
		$allowed['ul']['data-awr-layout']         = true;
		$allowed['ul']['data-awr-masonry']        = true;
		$allowed['ul']['aria-busy']               = true;
		$allowed['li']['class']                   = true;
		$allowed['p']['data-awr-status']          = true;
		$allowed['p']['data-awr-count']           = true;
		$allowed['p']['data-total']               = true;
		$allowed['p']['data-per-page']            = true;
		$allowed['p']['data-page']                = true;
		$allowed['p']['role']                     = true;
		$allowed['p']['aria-live']                = true;
		$allowed['button']['data-awr-photo']      = true;
		$allowed['button']['data-awr-step']       = true;
		$allowed['button']['data-awr-close']      = true;
		$allowed['figure']['data-awr-gallery']    = true;
		$allowed['article']['data-awr-gallery']   = true;
		$allowed['form']['data-awr-filters']      = true;
		$allowed['form']['data-awr-autosubmit']   = true;
		$allowed['select']['data-awr-autosubmit'] = true;
		$allowed['input']['data-awr-autosubmit']  = true;
		$allowed['li']['data-awr-photo']          = true;
		$allowed['span']['data-awr-photo']        = true;
		$allowed['button']['class']               = true;
		$allowed['button']['type']                = true;
		$allowed['button']['aria-label']          = true;
		$allowed['button']['data-awr-load-more']  = true;
		$allowed['button']['data-awr-page']       = true;
		$allowed['button']['data-page']           = true;
		$allowed['button']['data-args']           = true;
		$allowed['button']['data-layout']         = true;
		$allowed['button']['data-show-product']   = true;
		$allowed['button']['data-show-avatar']    = true;
		$allowed['button']['data-show-date']      = true;
		$allowed['button']['data-show-rating']    = true;
		$allowed['button']['data-show-content']   = true;
		$allowed['button']['data-show-photos']    = true;
		$allowed['button']['data-show-verified']  = true;
		$allowed['button']['data-show-permalink'] = true;
		$allowed['button']['aria-disabled']       = true;
		$allowed['button']['aria-busy']           = true;
		$allowed['figure']['class']               = true;
		$allowed['article']['class']              = true;
		$allowed['form']['class']                 = true;
		$allowed['form']['method']                = true;
		$allowed['form']['action']                = true;
		$allowed['form']['aria-busy']             = true;
		$allowed['select']['class']               = true;
		$allowed['select']['id']                  = true;
		$allowed['select']['name']                = true;
		$allowed['input']['class']                = true;
		$allowed['input']['type']                 = true;
		$allowed['input']['name']                 = true;
		$allowed['input']['value']                = true;
		$allowed['input']['checked']              = true;
		$allowed['img']['loading']                = true;
		$allowed['img']['decoding']               = true;
		$allowed['img']['fetchpriority']          = true;
		$allowed['img']['srcset']                 = true;
		$allowed['img']['sizes']                  = true;
		$allowed['option']                        = array(
			'value'    => true,
			'selected' => true,
			'label'    => true,
			'disabled' => true,
			'class'    => true,
		);
		$allowed['optgroup']                      = array(
			'label' => true,
			'class' => true,
		);

		return $allowed;
	}

	/**
	 * Design token wrapper used by the standalone rating and summary blocks.
	 *
	 * @param array  $display     Display options.
	 * @param string $extra_class Extra class name.
	 * @return string
	 */
	private static function design_wrapper_open( array $display, $extra_class = '' ) {
		$classes = array( 'awr-wrapper' );

		if ( '' !== $extra_class ) {
			$classes[] = $extra_class;
		}

		foreach ( preg_split( '/\s+/', (string) $display['class'], -1, PREG_SPLIT_NO_EMPTY ) as $class ) {
			$classes[] = 'awr-' . sanitize_html_class( $class );
		}

		$style = TILLAPR_Reviews::style_variables( $display );

		return '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" style="' . esc_attr( $style ) . '" data-awr-root="1" data-awr-mode="none">';
	}

	/**
	 * Render only the rating summary.
	 *
	 * @param array $args    Query arguments.
	 * @param array $display Display options.
	 * @return string
	 */
	public static function summary_output( $args = array(), $display = array() ) {
		$display = TILLAPR_Reviews::parse_display_args( $display );
		$args    = self::enforce_public_scope( self::apply_request_filters( TILLAPR_Reviews::parse_args( $args ) ) );

		$summary_filtered = (
			! empty( $args['rating'] )
			|| '' !== (string) $args['search']
			|| '' !== (string) $args['verified']
			|| '' !== (string) $args['photos']
		);

		self::enqueue_assets();

		$stats = TILLAPR_Reviews::get_stats(
			array_merge(
				$args,
				array(
					'rating' => 0,
					'page'   => 1,
				)
			)
		);

		return self::sanitize_output(
			self::design_wrapper_open( $display, 'awr-summary-only' )
			. TILLAPR_Template::get(
				'summary',
				array(
					'stats'    => $stats,
					'query'    => $args,
					'links'    => self::summary_links( $args ),
					'display'  => $display,
					'filtered' => $summary_filtered,
				)
			)
			. '</div>'
		);
	}

	/**
	 * Render a compact average rating line.
	 *
	 * @param array $args    Query arguments.
	 * @param array $display Display options.
	 * @return string
	 */
	public static function rating_output( $args = array(), $display = array() ) {
		$display = TILLAPR_Reviews::parse_display_args( $display );
		$args    = self::enforce_public_scope( self::apply_request_filters( TILLAPR_Reviews::parse_args( $args ) ) );

		self::enqueue_assets();

		$stats = TILLAPR_Reviews::get_stats(
			array_merge(
				$args,
				array(
					'rating' => 0,
					'page'   => 1,
				)
			)
		);

		return self::sanitize_output(
			self::design_wrapper_open( $display, 'awr-rating-only' )
			. TILLAPR_Template::get(
				'rating',
				array(
					'stats'   => $stats,
					'query'   => $args,
					'display' => $display,
				)
			)
			. '</div>'
		);
	}

	/**
	 * Map shortcode attributes to query arguments.
	 *
	 * @param array $atts Sanitised shortcode attributes.
	 * @return array
	 */
	private static function args_from_atts( array $atts ) {
		return array(
			'per_page'        => $atts['per_page'],
			'product_id'      => self::resolve_product_id( $atts['product_id'] ),
			'category'        => $atts['category'],
			'rating'          => $atts['rating'],
			'verified'        => $atts['verified'],
			'photos'          => $atts['photos'],
			'status'          => $atts['status'],
			'search'          => $atts['search'],
			'orderby'         => $atts['orderby'],
			'order'           => $atts['order'],
			'include_replies' => in_array( strtolower( (string) $atts['include_replies'] ), array( 'yes', 'true', '1' ), true ),
		);
	}

	/**
	 * Map shortcode attributes to display options.
	 *
	 * @param array $atts Sanitised shortcode attributes.
	 * @return array
	 */
	private static function display_from_atts( array $atts ) {
		return array(
			'layout'            => $atts['layout'],
			'columns'           => $atts['columns'],
			'rows'              => $atts['rows'],
			'masonry'           => $atts['masonry'],
			'accent'            => $atts['accent'],
			'accent_color'      => $atts['accent_color'],
			'bg_color'          => $atts['bg_color'],
			'surface_color'     => $atts['surface_color'],
			'text_color'        => $atts['text_color'],
			'heading_color'     => $atts['heading_color'],
			'line_color'        => $atts['line_color'],
			'star_color'        => $atts['star_color'],
			'muted_color'       => $atts['muted_color'],
			'button_color'      => $atts['button_color'],
			'button_text_color' => $atts['button_text_color'],
			'badge_color'       => $atts['badge_color'],
			'badge_text_color'  => $atts['badge_text_color'],
			'chip_color'        => $atts['chip_color'],
			'chip_text_color'   => $atts['chip_text_color'],
			'overlay_color'     => $atts['overlay_color'],
			'text_size'         => $atts['text_size'],
			'spacing'           => $atts['spacing'],
			'radius'            => $atts['radius'],
			'photo_size'        => $atts['photo_size'],
			'photo_height'      => $atts['photo_height'],
			'avatar_size'       => $atts['avatar_size'],
			'show_summary'      => $atts['show_summary'],
			'show_filters'      => $atts['show_filters'],
			'show_search'       => $atts['show_search'],
			'show_photo_filter' => $atts['show_photo_filter'],
			'show_product'      => $atts['show_product'],
			'show_avatar'       => $atts['show_avatar'],
			'show_date'         => $atts['show_date'],
			'show_count'        => $atts['show_count'],
			'pagination'        => in_array( $atts['pagination'], array( 'numbers', 'loadmore', 'none' ), true ) ? $atts['pagination'] : 'numbers',
			'title'             => $atts['title'],
			'eyebrow'           => $atts['eyebrow'],
			'intro'             => $atts['intro'],
			'hero_image'        => $atts['hero_image'],
			'grid_title'        => $atts['grid_title'],
			'gallery_title'     => $atts['gallery_title'],
			'gallery_note'      => $atts['gallery_note'],
			'cta_label'         => $atts['cta_label'],
			'cta_url'           => $atts['cta_url'],
			'closing_quote'     => $atts['closing_quote'],
			'closing_byline'    => $atts['closing_byline'],
			'show_categories'   => $atts['show_categories'],
			'show_hero'         => $atts['show_hero'],
			'show_stats'        => $atts['show_stats'],
			'show_grid_head'    => $atts['show_grid_head'],
			'show_featured'     => $atts['show_featured'],
			'show_gallery'      => $atts['show_gallery'],
			'show_score'        => $atts['show_score'],
			'show_bars'         => $atts['show_bars'],
			'show_reset'        => $atts['show_reset'],
			'show_rating'       => $atts['show_rating'],
			'show_content'      => $atts['show_content'],
			'show_photos'       => $atts['show_photos'],
			'show_verified'     => $atts['show_verified'],
			'show_permalink'    => $atts['show_permalink'],
			'class'             => $atts['class'],
			'empty_message'     => $atts['empty_message'],
		);
	}

	/**
	 * Resolve the product_id attribute. Accepts IDs, comma separated IDs or "current".
	 *
	 * @param string|int $product_id Raw attribute value.
	 * @return int[]
	 */
	private static function resolve_product_id( $product_id ) {
		if ( is_string( $product_id ) && 'current' === strtolower( trim( $product_id ) ) ) {
			$current = get_queried_object_id();

			return ( $current && 'product' === get_post_type( $current ) ) ? array( (int) $current ) : array();
		}

		return wp_parse_id_list( $product_id );
	}

	/**
	 * Pin a front-end query to publicly visible reviews.
	 *
	 * The `status` and `post_status` query arguments are moderation
	 * dimensions, not display options. A Contributor (or any role that can
	 * author post content) can embed `[all_reviews status="hold"]` in a post
	 * and have pending, spam or trashed reviews rendered to visitors, so those
	 * dimensions are removed from the shortcode attributes of anyone who
	 * cannot moderate comments. This mirrors the override TILLAPR_Ajax::
	 * prepare_args() already performs for the public load-more endpoint and
	 * leaves the readme's "set by the site owner only" promise intact.
	 *
	 * @param array $args Parsed query arguments.
	 * @return array
	 */
	private static function enforce_public_scope( array $args ) {
		if ( ! current_user_can( TILLAPR_Admin::CAPABILITY ) ) {
			$args['status']      = 'approve';
			$args['post_status'] = 'publish';
		}

		return $args;
	}

	/**
	 * Apply read-only display filters coming from the URL.
	 *
	 * Only presentation filters are accepted here. Moderation related arguments
	 * such as `status` can never be changed from the URL, so pending or spam
	 * reviews cannot be exposed to visitors.
	 *
	 * @param array $args Parsed query arguments.
	 * @return array
	 */
	private static function apply_request_filters( array $args ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display filters, sanitised below.
		$request = wp_unslash( $_GET );

		$map = array(
			'tillapr_rating'   => 'rating',
			'tillapr_product'  => 'product_id',
			'tillapr_orderby'  => 'orderby',
			'tillapr_order'    => 'order',
			'tillapr_verified' => 'verified',
			'tillapr_photos'   => 'photos',
			'tillapr_category' => 'category',
			'tillapr_search'   => 'search',
			'tillapr_seed'     => 'seed',
			'tillapr_page'     => 'page',
		);

		foreach ( $map as $param => $key ) {
			if ( isset( $request[ $param ] ) && ! is_array( $request[ $param ] ) && '' !== $request[ $param ] ) {
				$args[ $key ] = $request[ $param ];
			}
		}

		if ( isset( $request['tillapr_sort'] ) && ! is_array( $request['tillapr_sort'] ) ) {
			$sort = sanitize_key( $request['tillapr_sort'] );

			$sort_map = array(
				'date-desc'   => array( 'date', 'DESC' ),
				'date-asc'    => array( 'date', 'ASC' ),
				'rating-desc' => array( 'rating', 'DESC' ),
				'rating-asc'  => array( 'rating', 'ASC' ),
				'random'      => array( 'random', 'DESC' ),
			);

			if ( isset( $sort_map[ $sort ] ) ) {
				$args['orderby'] = $sort_map[ $sort ][0];
				$args['order']   = $sort_map[ $sort ][1];
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Re-sanitise everything that may have come from the request.
		return TILLAPR_Reviews::parse_args( $args );
	}

	/**
	 * Read an optional pagination mode from the URL.
	 *
	 * Read-only presentation only: the value is reduced to the same three
	 * whitelisted modes the shortcode attribute accepts, so it can never widen
	 * the query or expose unpublished reviews.
	 *
	 * @param string $current Mode passed by the shortcode / settings.
	 * @return string
	 */
	private static function request_pagination( $current ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display preference, whitelisted below.
		if ( ! isset( $_GET['tillapr_pagination'] ) || is_array( $_GET['tillapr_pagination'] ) ) {
			return $current;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display preference, whitelisted below.
		$mode = sanitize_key( wp_unslash( (string) $_GET['tillapr_pagination'] ) );

		return in_array( $mode, array( 'numbers', 'loadmore', 'none' ), true ) ? $mode : $current;
	}

	/**
	 * Current page URL, without the plugin's pagination argument.
	 *
	 * @param array $query_args Optional extra query arguments.
	 * @return string
	 */
	public static function current_url( array $query_args = array() ) {
		global $wp;

		if ( is_singular() && get_queried_object_id() ) {
			$base = (string) get_permalink( get_queried_object_id() );
		} else {
			$base = home_url( '/' . ltrim( (string) $wp->request, '/' ) );
		}

		$base = remove_query_arg( array( 'tillapr_page' ), $base );

		if ( $query_args ) {
			$base = add_query_arg( $query_args, $base );
		}

		/**
		 * Filters the URL used for filters and pagination links.
		 *
		 * @param string $base       URL.
		 * @param array  $query_args Extra query arguments.
		 */
		return (string) apply_filters( 'tillapr_current_url', $base, $query_args );
	}

	/**
	 * Query arguments from the current request that must survive filters/pagination.
	 *
	 * This deliberately excludes the plugin's own `tillapr_*` filter arguments:
	 * the filter form submits those as its visible controls, so carrying them
	 * here as hidden fields would post each filter twice. Paging uses
	 * pagination_args() instead.
	 *
	 * @return array<string, string>
	 */
	public static function preserved_args() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only values, sanitised below.
		$request   = wp_unslash( $_GET );
		$preserved = array();

		foreach ( (array) $request as $key => $value ) {
			if ( is_array( $value ) ) {
				continue;
			}

			$key = sanitize_key( $key );

			// The random order seed is not a filter: it has to survive paging.
			if ( 'tillapr_seed' === $key ) {
				$preserved[ $key ] = absint( $value );
				continue;
			}

			// A URL switch into paginated mode has to survive its own pages too.
			if ( 'tillapr_pagination' === $key ) {
				$mode = sanitize_key( (string) $value );

				if ( in_array( $mode, array( 'numbers', 'loadmore', 'none' ), true ) ) {
					$preserved[ $key ] = $mode;
				}

				continue;
			}

			if ( '' === $key || 0 === strpos( $key, 'tillapr_' ) || 'paged' === $key ) {
				continue;
			}

			$preserved[ $key ] = sanitize_text_field( (string) $value );
		}

		return $preserved;
	}

	/**
	 * Request arguments that page and load-more links must carry.
	 *
	 * The current_url() helper starts from the clean permalink, so every active
	 * filter has to be written back into the paging base. Without them page two
	 * silently falls back to the unfiltered list.
	 *
	 * @param array $args Parsed query arguments.
	 * @return array<string, string>
	 */
	public static function pagination_args( array $args ) {
		$preserved = self::preserved_args();

		$filters = array(
			'tillapr_rating'   => ! empty( $args['rating'] ) ? (string) (int) $args['rating'] : '',
			'tillapr_product'  => ! empty( $args['product_id'] ) ? implode( ',', array_map( 'absint', (array) $args['product_id'] ) ) : '',
			'tillapr_category' => isset( $args['category'] ) && is_scalar( $args['category'] ) ? (string) $args['category'] : '',
			'tillapr_verified' => isset( $args['verified'] ) ? (string) $args['verified'] : '',
			'tillapr_photos'   => isset( $args['photos'] ) ? (string) $args['photos'] : '',
			'tillapr_search'   => isset( $args['search'] ) && is_scalar( $args['search'] ) ? (string) $args['search'] : '',
		);

		foreach ( $filters as $key => $value ) {
			if ( '' !== $value ) {
				$preserved[ $key ] = $value;
			} else {
				unset( $preserved[ $key ] );
			}
		}

		// Match filter_url(): the default sort is omitted, "random" is verbatim.
		$sort = ( 'random' === $args['orderby'] )
			? 'random'
			: $args['orderby'] . '-' . strtolower( (string) $args['order'] );

		if ( 'date-desc' !== $sort ) {
			$preserved['tillapr_sort'] = $sort;
		} else {
			unset( $preserved['tillapr_sort'] );
		}

		if ( 'random' === $args['orderby'] && ! empty( $args['seed'] ) ) {
			$preserved['tillapr_seed'] = (string) (int) $args['seed'];
		}

		return $preserved;
	}

	/**
	 * Links used by the summary bars.
	 *
	 * @param array $args Current query arguments.
	 * @return array<string, string>
	 */
	private static function summary_links( array $args ) {
		$links = array();

		for ( $star = 5; $star >= 1; $star-- ) {
			$links[ $star ] = (int) $args['rating'] === $star
				? self::filter_url( $args, array( 'tillapr_rating' => null ) )
				: self::filter_url( $args, array( 'tillapr_rating' => $star ) );
		}

		$links['all'] = self::filter_url( $args, array( 'tillapr_rating' => null ) );

		return $links;
	}

	/**
	 * Build a filter URL for the current request.
	 *
	 * @param array $args        Current query arguments.
	 * @param array $overrides   Filter query arguments. A null value removes the argument.
	 * @return string
	 */
	public static function filter_url( array $args, array $overrides = array() ) {
		$query = array(
			'tillapr_rating'   => $args['rating'] ? $args['rating'] : null,
			'tillapr_product'  => ! empty( $args['product_id'] ) ? implode( ',', $args['product_id'] ) : null,

			/*
			 * Category is a scope like product: a rating link or a paging link
			 * built while a category chip is active must keep that category, or
			 * the customer loses the filter they just chose.
			 */
			'tillapr_category' => ! empty( $args['category'] ) ? (string) $args['category'] : null,
			'tillapr_verified' => $args['verified'] ? $args['verified'] : null,
			'tillapr_photos'   => 'yes' === $args['photos'] ? 'yes' : null,
			'tillapr_search'   => $args['search'] ? $args['search'] : null,
			// Keep the same shuffle when a rating link is followed.
			'tillapr_seed'     => $args['seed'] ? $args['seed'] : null,
		);

		/*
		 * A random sort has no direction, so it is written as "random". The
		 * "random-desc" form would not match the sort control and would quietly
		 * fall back to the default order.
		 */
		$sort = ( 'random' === $args['orderby'] )
			? 'random'
			: $args['orderby'] . '-' . strtolower( $args['order'] );

		if ( 'date-desc' !== $sort ) {
			$query['tillapr_sort'] = $sort;
		}

		$query = array_merge( $query, $overrides );

		$url = self::current_url( self::preserved_args() );

		foreach ( $query as $key => $value ) {
			$url = ( null === $value || '' === $value || false === $value )
				? remove_query_arg( $key, $url )
				: add_query_arg( $key, $value, $url );
		}

		return remove_query_arg( 'tillapr_page', $url );
	}
}
