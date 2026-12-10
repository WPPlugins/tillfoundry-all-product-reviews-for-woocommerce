<?php
/**
 * Gutenberg blocks.
 *
 * Six dynamic blocks are registered from `block.json` metadata so the editor
 * and the PHP renderer share one attribute schema:
 *
 * - `all-reviews/reviews`  – the full review list (the shortcode as a block).
 * - `all-reviews/summary`  – just the average score and star distribution.
 * - `all-reviews/rating`   – a compact average rating line.
 * - `all-reviews/hero`     – a testimonial hero with a photo and a floating quote.
 * - `all-reviews/featured` – one customer story shown large.
 * - `all-reviews/photo-submission` – the front-end photo review form.
 *
 * The editor script is a plain (unbuilt) script with explicit dependencies, so
 * the plugin keeps working without a JavaScript build step.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Block registration and server side rendering.
 */
class TILLAPR_Blocks {

	/**
	 * Editor script handle.
	 *
	 * @var string
	 */
	const SCRIPT = 'tillapr-blocks';

	/**
	 * Editor style handle.
	 *
	 * @var string
	 */
	const STYLE = 'tillapr-blocks-editor';

	/**
	 * Block directories, keyed by block name.
	 *
	 * @var array<string, string>
	 */
	const BLOCKS = array(
		'all-reviews/reviews'          => 'reviews',
		'all-reviews/summary'          => 'summary',
		'all-reviews/rating'           => 'rating',
		'all-reviews/hero'             => 'hero',
		'all-reviews/featured'         => 'featured',
		'all-reviews/photo-submission' => 'photosubmission',
	);

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
	}

	/**
	 * Register the blocks and their editor assets.
	 *
	 * @return void
	 */
	public static function register() {
		static $registered = false;

		if ( $registered || ! function_exists( 'register_block_type' ) ) {
			return;
		}

		$registered = true;

		wp_register_script(
			self::SCRIPT,
			TILLAPR_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n', 'wp-server-side-render' ),
			TILLAPR_Plugin::asset_version( 'assets/js/blocks.js' ),
			true
		);

		/*
		 * assets/js/blocks.js calls __() for every panel label, control label
		 * and placeholder. Without this call WordPress never loads a translation
		 * file for the handle, so those strings stay English even when the PHP
		 * side of the same text domain is translated.
		 */
		wp_set_script_translations( self::SCRIPT, 'tillfoundry-all-product-reviews-for-woocommerce', TILLAPR_PATH . 'languages' );

		wp_register_style(
			self::STYLE,
			TILLAPR_URL . 'assets/css/blocks-editor.css',
			array( 'tillapr-admin' ),
			TILLAPR_Plugin::asset_version( 'assets/css/blocks-editor.css' )
		);

		$localized = array();

		foreach ( self::BLOCKS as $block_name => $folder ) {
			$directory = TILLAPR_PATH . 'blocks/' . $folder;
			$metadata  = self::metadata( $directory );

			if ( ! $metadata ) {
				continue;
			}

			/*
			 * The static flag above already covers a repeated `init`. Guard the
			 * registry too so a block registered by any other path does not
			 * trigger WordPress's `_doing_it_wrong( 'Block type ... is already
			 * registered' )` notice.
			 */
			if ( class_exists( 'WP_Block_Type_Registry' ) && WP_Block_Type_Registry::get_instance()->is_registered( $block_name ) ) {
				continue;
			}

			register_block_type(
				$directory,
				array(
					'editor_script'   => self::SCRIPT,
					'editor_style'    => self::STYLE,
					'render_callback' => array( __CLASS__, 'render_' . $folder ),
				)
			);

			/*
			 * The client registration needs the same attribute schema. Pass the
			 * metadata read from block.json instead of duplicating it in JS.
			 */
			$localized[ $block_name ] = array(
				'title'       => isset( $metadata['title'] ) ? $metadata['title'] : $block_name,
				'description' => isset( $metadata['description'] ) ? $metadata['description'] : '',
				'icon'        => isset( $metadata['icon'] ) ? $metadata['icon'] : 'star-filled',
				'keywords'    => isset( $metadata['keywords'] ) ? $metadata['keywords'] : array(),
				'attributes'  => isset( $metadata['attributes'] ) ? $metadata['attributes'] : array(),
			);
		}

		$settings = TILLAPR_Settings::all();

		wp_localize_script(
			self::SCRIPT,
			'tillaprBlocks',
			array(
				'types'    => $localized,
				'layouts'  => self::localized_layouts(),
				'settings' => array(
					'layout'     => $settings['layout'],
					'columns'    => (int) $settings['columns'],
					'accent'     => $settings['accent'],
					'perPage'    => (int) $settings['per_page'],
					'pagination' => $settings['pagination'],
				),
			)
		);
	}

	/**
	 * Layout choices for the editor design picker.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function localized_layouts() {
		$layouts = array();

		foreach ( TILLAPR_Settings::layouts() as $slug => $layout ) {
			$layouts[] = array(
				'slug'        => $slug,
				'label'       => $layout['label'],
				'description' => $layout['description'],
				'columns'     => $layout['columns'] ? 'yes' : 'no',
			);
		}

		return $layouts;
	}

	/**
	 * Read a block.json file.
	 *
	 * @param string $directory Block directory.
	 * @return array|null
	 */
	private static function metadata( $directory ) {
		$file = trailingslashit( $directory ) . 'block.json';

		if ( ! file_exists( $file ) ) {
			return null;
		}

		$metadata = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.

		return is_array( $metadata ) ? $metadata : null;
	}

	/**
	 * Render the hero block.
	 *
	 * The rating line and the floating quote come from real reviews; the block
	 * only supplies the copy and the photo.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_hero( $attributes = array() ) {
		$attributes = (array) $attributes;

		if ( ! TILLAPR_Plugin::is_woocommerce_active() ) {
			return '';
		}

		$args     = self::query_args( $attributes );
		$reviews  = TILLAPR_Reviews::get_reviews( array_merge( $args, array( 'per_page' => 10 ) ) );
		$featured = TILLAPR_Reviews::pick_featured( ! empty( $reviews['reviews'] ) ? $reviews['reviews'] : array() );

		$image = self::image_url( $attributes );

		// Fall back to the customer's own photo, then the product image, so the
		// block looks complete without anyone picking an image first.
		if ( '' === $image && $featured ) {
			foreach ( tillapr_get_review_images( $featured ) as $item ) {
				if ( 'image' === $item['type'] && '' !== $item['full'] ) {
					$image = (string) $item['full'];
					break;
				}
			}

			if ( '' === $image ) {
				$image = (string) get_the_post_thumbnail_url( (int) $featured->comment_post_ID, 'large' );
			}
		}

		$display = array(
			'title'        => isset( $attributes['title'] ) ? (string) $attributes['title'] : '',
			'intro'        => isset( $attributes['intro'] ) ? (string) $attributes['intro'] : '',
			'rating_label' => isset( $attributes['ratingLabel'] ) ? (string) $attributes['ratingLabel'] : '',
			'cta_label'    => isset( $attributes['buttonLabel'] ) ? (string) $attributes['buttonLabel'] : '',
			'cta_url'      => isset( $attributes['buttonUrl'] ) ? (string) $attributes['buttonUrl'] : '',
			'link_label'   => isset( $attributes['linkLabel'] ) ? (string) $attributes['linkLabel'] : '',
			'link_url'     => isset( $attributes['linkUrl'] ) ? (string) $attributes['linkUrl'] : '',
			'quote_text'   => isset( $attributes['quoteText'] ) ? (string) $attributes['quoteText'] : '',
			'quote_author' => isset( $attributes['quoteAuthor'] ) ? (string) $attributes['quoteAuthor'] : '',
			'show_quote'   => empty( $attributes['showQuote'] ) ? 'no' : 'yes',
			'show_rating'  => empty( $attributes['showRating'] ) ? 'no' : 'yes',
			'hero_image'   => $image,
		);

		$highlights = TILLAPR_Reviews::get_highlights( array_merge( $args, array( 'per_page' => 10 ) ) );

		// The Hero block renders a design but no interactive control, so it needs
		// the stylesheet only. Without this the block is served unstyled when the
		// page contains no shortcode or Reviews block to enqueue it.
		TILLAPR_Shortcode::enqueue_style();

		return self::wrap(
			TILLAPR_Template::get(
				'customer-hero',
				array(
					'display'    => $display,
					'highlights' => $highlights,
					'featured'   => $featured,
					'product_id' => isset( $args['product_id'] ) ? $args['product_id'] : 0,
				)
			),
			'tillapr-block-hero'
		);
	}

	/**
	 * Render the featured review block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_featured( $attributes = array() ) {
		$attributes = (array) $attributes;

		if ( ! TILLAPR_Plugin::is_woocommerce_active() ) {
			return '';
		}

		$args    = self::query_args( $attributes );
		$reviews = TILLAPR_Reviews::get_reviews( array_merge( $args, array( 'per_page' => 10 ) ) );
		$review  = TILLAPR_Reviews::pick_featured( ! empty( $reviews['reviews'] ) ? $reviews['reviews'] : array() );

		if ( ! $review ) {
			return '';
		}

		$display = array(
			'show_quote_mark' => empty( $attributes['showQuoteMark'] ) ? 'no' : 'yes',
			'show_rating'     => empty( $attributes['showRating'] ) ? 'no' : 'yes',
			'show_product'    => empty( $attributes['showProduct'] ) ? 'no' : 'yes',
			'show_date'       => empty( $attributes['showDate'] ) ? 'no' : 'yes',
		);

		/*
		 * The Featured block renders the photo as a lightbox trigger, so it needs
		 * the reviews stylesheet and script. Its wrapper carries data-awr-root so
		 * the delegated lightbox listener finds the button: without it the
		 * trigger is inert even when the script is present.
		 */
		TILLAPR_Shortcode::enqueue_assets();

		return self::wrap(
			TILLAPR_Template::get(
				'featured',
				array(
					'review'  => $review,
					'display' => $display,
					'image'   => self::image_url( $attributes ),
				)
			),
			'tillapr-block-featured',
			array( 'data-awr-root' => '1' )
		);
	}

	/**
	 * The chosen image URL for a block, from the media library or a pasted URL.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private static function image_url( array $attributes ) {
		$id  = isset( $attributes['imageId'] ) ? (int) $attributes['imageId'] : 0;
		$url = isset( $attributes['imageUrl'] ) ? (string) $attributes['imageUrl'] : '';

		if ( $id > 0 ) {
			$src = wp_get_attachment_image_url( $id, 'large' );

			if ( $src ) {
				return (string) $src;
			}
		}

		return '' !== $url ? (string) esc_url_raw( $url ) : '';
	}

	/**
	 * Wrap rendered output in the standard block wrapper.
	 *
	 * Using get_block_wrapper_attributes() keeps alignment, custom class names,
	 * anchors and spacing support working without any extra code.
	 *
	 * @param string $html        Rendered inner markup.
	 * @param string $extra_class Extra CSS class for the wrapper.
	 * @param array  $extra_attributes Extra wrapper attributes, keyed by name.
	 * @param bool   $trusted     True when the markup already passed the
	 *                            shortcode's own wp_kses() boundary.
	 * @return string
	 */
	private static function wrap( $html, $extra_class = '', array $extra_attributes = array(), $trusted = false ) {
		if ( '' === trim( (string) $html ) ) {
			return '';
		}

		$attributes = $extra_attributes;

		if ( '' !== $extra_class ) {
			$attributes['class'] = $extra_class;
		}

		if ( isset( $attributes['class'] ) ) {
			$attributes['class'] = implode(
				' ',
				array_map(
					'sanitize_html_class',
					preg_split( '/\\s+/', (string) $attributes['class'], -1, PREG_SPLIT_NO_EMPTY )
				)
			);
		}

		/*
		 * Design blocks built by TILLAPR_Shortcode::output(), summary_output()
		 * and rating_output() have already passed the shortcode's full-document
		 * wp_kses() boundary. Re-sanitising a 100 KB list here parsed it a
		 * second time for no security gain; the templates that are not produced
		 * by the shortcode still take the allowlist path below.
		 */
		$block_html = $trusted ? (string) $html : wp_kses( (string) $html, self::block_content_allowed_html() );
		$wrapper    = get_block_wrapper_attributes( $attributes );

		if ( false === strpos( $block_html, 'data-awr-root=' ) ) {
			$block_html = '<div class="awr-wrapper" data-awr-root="1" data-awr-mode="none">' . $block_html . '</div>';
		}

		return '<div ' . $wrapper . '>' . $block_html . '</div>';
	}

	/**
	 * Allow the shortcode-like content emitted by design blocks, including its
	 * internal data attributes, while still removing executable markup.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function block_content_allowed_html() {
		$allowed = wp_kses_allowed_html( 'post' );

		foreach ( array( 'div', 'ul', 'li', 'p', 'button', 'form', 'select', 'input', 'figure', 'article', 'span' ) as $tag ) {
			$allowed[ $tag ]['class'] = true;
			$allowed[ $tag ]['style'] = true;
		}

		$attributes = array(
			'data-awr-root',
			'data-awr-mode',
			'data-awr-layout',
			'data-awr-filters',
			'data-awr-gallery',
			'data-awr-footer',
			'data-awr-list',
			'data-awr-masonry',
			'data-awr-status',
			'data-awr-count',
			'data-awr-photo',
			'data-awr-step',
			'data-awr-close',
			'data-awr-autosubmit',
			'data-awr-load-more',
			'data-awr-page',
			'data-page',
			'data-total',
			'data-per-page',
			'data-args',
			'data-layout',
			'data-columns',
			'data-show-product',
			'data-show-avatar',
			'data-show-date',
			'data-show-rating',
			'data-show-content',
			'data-show-photos',
			'data-show-verified',
			'data-show-permalink',
		);

		foreach ( $allowed as &$tag_attributes ) {
			foreach ( $attributes as $attribute ) {
				$tag_attributes[ $attribute ] = true;
			}

			$tag_attributes['id']            = true;
			$tag_attributes['role']          = true;
			$tag_attributes['aria-label']    = true;
			$tag_attributes['aria-live']     = true;
			$tag_attributes['aria-current']  = true;
			$tag_attributes['aria-busy']     = true;
			$tag_attributes['aria-disabled'] = true;
		}
		unset( $tag_attributes );

		/*
		 * `wp_kses_allowed_html( 'post' )` does not contain `<form>` (removed
		 * in WordPress 5.0.1), `<input>`, `<select>` or `<option>`, and the
		 * form tags it does keep carry only a short attribute list. The tags
		 * are recreated above with class/style via autovivification, so merge
		 * back the form-control attributes the rendered design templates
		 * actually emit. Without them the block wrapper prints a form with no
		 * action, method or enctype and inputs with no name or type, so the
		 * browser submits nothing even though the raw template is correct.
		 */
		$form_controls = array(
			'form'     => array(
				'action'         => true,
				'method'         => true,
				'enctype'        => true,
				'name'           => true,
				'target'         => true,
				'accept'         => true,
				'accept-charset' => true,
				'novalidate'     => true,
			),
			'input'    => array(
				'type'             => true,
				'name'             => true,
				'value'            => true,
				'accept'           => true,
				'multiple'         => true,
				'required'         => true,
				'placeholder'      => true,
				'autocomplete'     => true,
				'checked'          => true,
				'min'              => true,
				'max'              => true,
				'step'             => true,
				'size'             => true,
				'aria-describedby' => true,
				'data-max'         => true,
				'data-max-size'    => true,
			),
			'textarea' => array(
				'name'        => true,
				'rows'        => true,
				'cols'        => true,
				'required'    => true,
				'placeholder' => true,
				'maxlength'   => true,
			),
			'button'   => array(
				'type'     => true,
				'name'     => true,
				'value'    => true,
				'disabled' => true,
			),
			'select'   => array(
				'name'     => true,
				'value'    => true,
				'multiple' => true,
			),
			'option'   => array(
				'value'    => true,
				'selected' => true,
			),
			'label'    => array(
				'for' => true,
			),
		);

		foreach ( $form_controls as $tag => $tag_attributes ) {
			if ( ! isset( $allowed[ $tag ] ) || ! is_array( $allowed[ $tag ] ) ) {
				$allowed[ $tag ] = array();
			}

			$allowed[ $tag ] = array_merge( $allowed[ $tag ], $tag_attributes );
		}

		$allowed['img']['loading']       = true;
		$allowed['img']['decoding']      = true;
		$allowed['img']['fetchpriority'] = true;
		$allowed['img']['srcset']        = true;
		$allowed['img']['sizes']         = true;

		return $allowed;
	}

	/**
	 * Build query arguments from block attributes.
	 *
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	private static function query_args( array $attributes ) {
		$args = array(
			'orderby' => isset( $attributes['orderby'] ) ? $attributes['orderby'] : 'date',
			'order'   => isset( $attributes['order'] ) ? $attributes['order'] : 'DESC',
		);

		// Empty values mean "use the site default" rather than "no value".
		$pairs = array(
			'perPage'   => 'per_page',
			'productId' => 'product_id',
			'category'  => 'category',
			'rating'    => 'rating',
			'verified'  => 'verified',
			'photos'    => 'photos',
			'search'    => 'search',
		);

		foreach ( $pairs as $attribute => $argument ) {
			if ( ! isset( $attributes[ $attribute ] ) ) {
				continue;
			}

			$value = $attributes[ $attribute ];

			if ( '' === $value || 0 === $value || '0' === $value ) {
				continue;
			}

			$args[ $argument ] = $value;
		}

		return $args;
	}

	/**
	 * Build display options from block attributes.
	 *
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	private static function display_args( array $attributes ) {
		$display = array();

		$pairs = array(
			'layout'     => 'layout',
			'accent'     => 'accent',
			'pagination' => 'pagination',
		);

		foreach ( $pairs as $attribute => $option ) {
			if ( isset( $attributes[ $attribute ] ) && '' !== $attributes[ $attribute ] ) {
				$display[ $option ] = $attributes[ $attribute ];
			}
		}

		if ( isset( $attributes['columns'] ) && (int) $attributes['columns'] > 0 ) {
			$display['columns'] = (int) $attributes['columns'];
		}

		$toggles = array(
			'showSummary'     => 'show_summary',
			'showFilters'     => 'show_filters',
			'showSearch'      => 'show_search',
			'showPhotoFilter' => 'show_photo_filter',
			'showProduct'     => 'show_product',
			'showAvatar'      => 'show_avatar',
			'showDate'        => 'show_date',
			'showHero'        => 'show_hero',
			'showStats'       => 'show_stats',
			'showGridHead'    => 'show_grid_head',
			'showFeatured'    => 'show_featured',
			'showGallery'     => 'show_gallery',
			'showRating'      => 'show_rating',
			'showContent'     => 'show_content',
			'showPhotos'      => 'show_photos',
			'showVerified'    => 'show_verified',
			'showPermalink'   => 'show_permalink',
		);

		foreach ( $toggles as $attribute => $option ) {
			if ( isset( $attributes[ $attribute ] ) ) {
				$display[ $option ] = $attributes[ $attribute ] ? 'yes' : 'no';
			}
		}

		if ( isset( $attributes['title'] ) ) {
			$display['title'] = (string) $attributes['title'];
		}

		if ( isset( $attributes['eyebrow'] ) ) {
			$display['eyebrow'] = (string) $attributes['eyebrow'];
		}

		$style_options = array(
			'accentColor'     => 'accent_color',
			'bgColor'         => 'bg_color',
			'surfaceColor'    => 'surface_color',
			'textColor'       => 'text_color',
			'headingColor'    => 'heading_color',
			'lineColor'       => 'line_color',
			'starColor'       => 'star_color',
			'mutedColor'      => 'muted_color',
			'buttonColor'     => 'button_color',
			'buttonTextColor' => 'button_text_color',
			'badgeColor'      => 'badge_color',
			'badgeTextColor'  => 'badge_text_color',
			'chipColor'       => 'chip_color',
			'chipTextColor'   => 'chip_text_color',
			'overlayColor'    => 'overlay_color',
			'textSize'        => 'text_size',
			'spacing'         => 'spacing',
			'rows'            => 'rows',
			'masonry'         => 'masonry',
		);

		foreach ( $style_options as $attribute => $key ) {
			if ( isset( $attributes[ $attribute ] ) && '' !== $attributes[ $attribute ] && 0 !== $attributes[ $attribute ] ) {
				$display[ $key ] = $attributes[ $attribute ];
			}
		}

		foreach ( array(
			'radius'      => 'radius',
			'photoSize'   => 'photo_size',
			'photoHeight' => 'photo_height',
			'avatarSize'  => 'avatar_size',
		) as $attribute => $key ) {
			if ( ! empty( $attributes[ $attribute ] ) ) {
				$display[ $key ] = $attributes[ $attribute ];
			}
		}

		$text_options = array(
			'intro'         => 'intro',
			'heroImage'     => 'hero_image',
			'gridTitle'     => 'grid_title',
			'galleryTitle'  => 'gallery_title',
			'galleryNote'   => 'gallery_note',
			'closingQuote'  => 'closing_quote',
			'closingByline' => 'closing_byline',
			'ctaLabel'      => 'cta_label',
			'ctaUrl'        => 'cta_url',
		);

		foreach ( $text_options as $attribute => $option ) {
			if ( isset( $attributes[ $attribute ] ) && '' !== $attributes[ $attribute ] ) {
				$display[ $option ] = (string) $attributes[ $attribute ];
			}
		}

		if ( isset( $attributes['label'] ) ) {
			$display['label'] = (string) $attributes['label'];
		}

		if ( isset( $attributes['showCount'] ) ) {
			$display['show_count'] = $attributes['showCount'] ? 'yes' : 'no';
		}

		foreach ( array(
			'showScore'  => 'show_score',
			'showBars'   => 'show_bars',
			'showReset'  => 'show_reset',
			'showRating' => 'show_rating',
		) as $attribute => $option ) {
			if ( isset( $attributes[ $attribute ] ) ) {
				$display[ $option ] = $attributes[ $attribute ] ? 'yes' : 'no';
			}
		}

		/*
		 * Only an explicit "off" is passed on: leaving the toggle on keeps the
		 * design default, so the shortcode and the block behave the same.
		 */
		if ( isset( $attributes['showCategories'] ) && ! $attributes['showCategories'] ) {
			$display['show_categories'] = 'no';
		}

		return $display;
	}

	/**
	 * Render the review list block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_reviews( $attributes = array() ) {
		$attributes = (array) $attributes;

		if ( ! TILLAPR_Plugin::is_woocommerce_active() ) {
			return '';
		}

		return self::wrap( TILLAPR_Shortcode::output( self::query_args( $attributes ), self::display_args( $attributes ) ), '', array(), true );
	}

	/**
	 * Render the rating summary block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_summary( $attributes = array() ) {
		$attributes = (array) $attributes;

		if ( ! TILLAPR_Plugin::is_woocommerce_active() ) {
			return '';
		}

		return self::wrap( TILLAPR_Shortcode::summary_output( self::query_args( $attributes ), self::display_args( $attributes ) ), '', array(), true );
	}

	/**
	 * Render the compact rating block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_rating( $attributes = array() ) {
		$attributes = (array) $attributes;

		if ( ! TILLAPR_Plugin::is_woocommerce_active() ) {
			return '';
		}

		return self::wrap( TILLAPR_Shortcode::rating_output( self::query_args( $attributes ), self::display_args( $attributes ) ), '', array(), true );
	}

	/**
	 * Render the photo review submission form block.
	 *
	 * The form itself is owned by TILLAPR_Photo_Submission, which answers the
	 * feature gate: when collection is not enabled the render returns an empty
	 * string for visitors and a neutral note for editors, so the wrapper
	 * collapses cleanly and no upload field is ever printed.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_photosubmission( $attributes = array() ) {
		$attributes = (array) $attributes;

		return self::wrap(
			TILLAPR_Photo_Submission::render( $attributes ),
			'tillapr-block-photo-submission'
		);
	}
}
