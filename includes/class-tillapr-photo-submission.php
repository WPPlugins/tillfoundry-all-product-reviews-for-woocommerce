<?php
/**
 * Photo review submission block.
 *
 * This is the collection half of the plugin: a front-end form, shipped as the
 * `all-reviews/photo-submission` block, that a customer can use to leave a
 * rating, written review and photos. The review is created as a normal
 * WooCommerce review comment in the pending queue, and every uploaded image is
 * stored as a media library attachment and attached through the same
 * `reviews-images` comment meta the display templates already read, so a
 * submitted photo appears in the existing list, gallery and lightbox with no
 * second code path.
 *
 * Capture is free and on by default since 1.26.0: the plugin has no paid tier,
 * so `photo_review_submission` is open in `TILLAPR_Feature_Gate::capabilities()`
 * and this class registers its handler and renders its form on a stock install.
 * The capability still answers through the gate, so a site or extension that
 * deliberately opts out with the `tillapr_feature_can` filter turns collection
 * off, and when the gate is closed nothing is collected, nothing is uploaded
 * and no upload field is printed.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end photo review form and its submission handler.
 */
class TILLAPR_Photo_Submission {

	/**
	 * Admin-post action name.
	 *
	 * @var string
	 */
	const ACTION = 'tillapr_submit_photo_review';

	/**
	 * Nonce action, printed by the form and checked by the handler.
	 *
	 * @var string
	 */
	const NONCE = 'tillapr_submit_photo_review';

	/**
	 * Hidden field carrying the signed form policy.
	 *
	 * @var string
	 */
	const POLICY_FIELD = 'tillapr_policy';

	/**
	 * Query/field name carrying the one-time draft token.
	 *
	 * @var string
	 */
	const DRAFT_FIELD = 'tillapr_draft';

	/**
	 * How long a refused submission's typed fields are kept, in seconds.
	 *
	 * The visitor is redirected immediately, so this only has to cover the
	 * round trip and one correction. Keeping it short also keeps the name,
	 * email and review text in the database for the minimum time.
	 *
	 * @var int
	 */
	const DRAFT_LIFETIME = 10 * MINUTE_IN_SECONDS;

	/**
	 * AJAX action used to hand a back/forward-cached form a fresh token.
	 *
	 * @var string
	 */
	const TOKEN_ACTION = 'tillapr_form_token';

	/**
	 * Typed values kept for the next render after a refused submission.
	 *
	 * Set once at the start of handle(), read by redirect(), so every error
	 * exit preserves the visitor's text without threading the draft through
	 * every branch.
	 *
	 * @var array
	 */
	private static $pending_draft = array();

	/**
	 * Product whose short burst lock this request has already claimed.
	 *
	 * Set by acquire_submission_window() and cleared by redirect(), so a
	 * request that fails before its review row exists can release the lock it
	 * owns without ever touching a lock another visitor holds. Zero means this
	 * request owns no product lock.
	 *
	 * @var int
	 */
	private static $claimed_product_id = 0;

	/**
	 * Product the current submission names, carried into the redirect.
	 *
	 * The one-shot status is request-wide, so on a page with more than one
	 * Photo Submission block a refusal for product B used to print above
	 * product A's empty form. The redirect names the product and each render
	 * only shows a message that matches it.
	 *
	 * @var int
	 */
	private static $redirect_product_id = 0;

	/**
	 * Option key marking that the site has served at least one form.
	 *
	 * This is stored with `update_option()` and never expires. A transient of
	 * the same name is kept as a short-lived mirror for sites that upgrade
	 * from a release that only wrote the transient, but the option is the
	 * authority: once a form has been rendered, a missing or expired
	 * per-product record is a refusal rather than the legacy open default.
	 *
	 * @var string
	 */
	const POLICY_SEEN_KEY = 'tillapr_form_policy_seen';

	/**
	 * How long a rendered form policy is authoritative, in seconds.
	 *
	 * The signed token carries its issue time and is refused once this window
	 * has passed, matching the per-product policy transient. A token can
	 * therefore never outlive the record that bounds it: once the record is
	 * gone the token is equally stale, and the request fails closed instead of
	 * being judged against flags that predate the live configuration.
	 *
	 * @var int
	 */
	const POLICY_LIFETIME = DAY_IN_SECONDS;

	/**
	 * Style handle.
	 *
	 * @var string
	 */
	const STYLE = 'tillapr-photo-submission';

	/**
	 * Script handle.
	 *
	 * @var string
	 */
	const SCRIPT = 'tillapr-photo-submission';

	/**
	 * How long one visitor must wait between submissions, in seconds.
	 *
	 * @var int
	 */
	const VISITOR_WINDOW = MINUTE_IN_SECONDS;

	/**
	 * How long one product is closed to a second submission, in seconds.
	 *
	 * A rotating set of source addresses and guest identities must not be
	 * able to land a burst on one product. The window is deliberately short
	 * enough for a genuinely busy product and long enough to stop a scripted
	 * burst.
	 *
	 * @var int
	 */
	const PRODUCT_WINDOW = 5 * MINUTE_IN_SECONDS;

	/**
	 * How long one email address may submit again, in seconds.
	 *
	 * @var int
	 */
	const EMAIL_WINDOW = DAY_IN_SECONDS;

	/**
	 * Maximum accepted submissions across the site per UTC day.
	 *
	 * @var int
	 */
	const GLOBAL_DAILY_MAX = 200;

	/**
	 * Maximum accepted submissions for one product per UTC day.
	 *
	 * @var int
	 */
	const PRODUCT_DAILY_MAX = 25;

	/**
	 * Maximum number of uploaded photos across the site per UTC day.
	 *
	 * @var int
	 */
	const MEDIA_DAILY_MAX_FILES = 500;

	/**
	 * Maximum bytes of uploaded photos across the site per UTC day.
	 *
	 * @var int
	 */
	const MEDIA_DAILY_MAX_BYTES = 262144000; // 250 MB.

	/**
	 * Register hooks. Only the gate check is cheap enough to run always.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! self::is_enabled() ) {
			return;
		}

		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_' . self::TOKEN_ACTION, array( __CLASS__, 'ajax_form_token' ) );
		add_action( 'wp_ajax_nopriv_' . self::TOKEN_ACTION, array( __CLASS__, 'ajax_form_token' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_assets' ), 20 );
	}

	/**
	 * Whether collection is owned by this build.
	 *
	 * The capability is open in the free build, so the answer is true on a
	 * stock install and false only when a site or extension closes the gate
	 * through `tillapr_feature_can`. Every entry point asks this one question,
	 * so no path can collect a review while the gate is closed.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) TILLAPR_Feature_Gate::can( TILLAPR_Feature_Gate::PHOTO_REVIEW_SUBMISSION );
	}

	/**
	 * Register the submission assets so a form can enqueue them on demand.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style(
			self::STYLE,
			TILLAPR_URL . 'assets/css/photo-submission.css',
			array( 'tillapr-reviews' ),
			TILLAPR_Plugin::asset_version( 'assets/css/photo-submission.css' )
		);

		wp_register_script(
			self::SCRIPT,
			TILLAPR_URL . 'assets/js/photo-submission.js',
			array(),
			TILLAPR_Plugin::asset_version( 'assets/js/photo-submission.js' ),
			true
		);

		wp_localize_script(
			self::SCRIPT,
			'tillaprSubmission',
			array(
				'maxPhotos'   => self::max_photos(),
				'maxFileSize' => self::max_file_size(),
				'tokenUrl'    => admin_url( 'admin-ajax.php' ),
				'tokenAction' => self::TOKEN_ACTION,
				'tokenNonce'  => wp_create_nonce( self::TOKEN_ACTION ),
				'tokenField'  => self::POLICY_FIELD,
				'i18n'        => array(
					'tooMany'    => __( 'You can add fewer photos.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'tooBig'     => sprintf(
						/* translators: %s: maximum size of one photo, e.g. "5 MB". */
						__( 'One of those photos is larger than %s. Choose a smaller file.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
						size_format( self::max_file_size() )
					),
					'remove'     => __( 'Remove', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'submitting' => __( 'Submitting…', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					'kept'       => __( 'Your review has been kept below. Please submit it again, and choose your photos again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Enqueue assets in <head> when the current post contains the block.
	 *
	 * @return void
	 */
	public static function maybe_enqueue_assets() {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();

		if ( ! $post || ! function_exists( 'has_block' ) || ! has_block( 'all-reviews/photo-submission', $post ) ) {
			return;
		}

		self::enqueue_assets();
	}

	/**
	 * Enqueue both submission assets.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			self::register_assets();
		}

		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );
	}

	/**
	 * Maximum number of photos accepted from one review.
	 *
	 * @return int
	 */
	public static function max_photos() {
		/**
		 * Filters the maximum number of photos accepted per review.
		 *
		 * @param int $max Maximum.
		 */
		$max = (int) apply_filters( 'tillapr_submission_max_photos', 4 );

		return max( 1, min( 10, $max ) );
	}

	/**
	 * Maximum size, in bytes, of one uploaded photo.
	 *
	 * @return int
	 */
	public static function max_file_size() {
		/**
		 * Filters the maximum size of a submitted review photo, in bytes.
		 *
		 * @param int $bytes Maximum size.
		 */
		$bytes = (int) apply_filters( 'tillapr_submission_max_file_size', 5 * MB_IN_BYTES );

		return max( MB_IN_BYTES, $bytes );
	}

	/**
	 * Image types a review photo may be.
	 *
	 * @return array<string, string>
	 */
	public static function allowed_mimes() {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
		);
	}

	/**
	 * Render the submission form for the block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render( $attributes = array() ) {
		$attributes = (array) $attributes;

		/*
		 * Forms render more than once per page (the block can be placed for
		 * several products), and every field needs a document-unique id so a
		 * label or an aria-describedby never points into another form. The
		 * first form keeps the historical ids; later ones get a numeric suffix.
		 */
		static $instance = 0;
		++$instance;

		$id_suffix = $instance > 1 ? '-' . $instance : '';

		if ( ! self::is_enabled() ) {
			return self::closed_notice();
		}

		if ( ! TILLAPR_Plugin::is_woocommerce_active() ) {
			return '';
		}

		$product_id = self::resolve_product_id( $attributes );

		if ( $product_id <= 0 ) {
			return self::missing_product_notice();
		}

		$show_rating    = ! isset( $attributes['allowRating'] ) || ! empty( $attributes['allowRating'] );
		$require_photos = ! empty( $attributes['requirePhotos'] );
		$require_login  = ! empty( $attributes['requireLogin'] );

		/*
		 * Every front-end form carries a signed policy token, including the
		 * default optional-photo form. The token binds the post back to this
		 * product and this form instance, so handle() resolves the rendered
		 * policy from the token or the product-scoped server record instead of
		 * defaulting an unrendered request to an open form.
		 *
		 * A block-editor/REST preview is not a storefront render and must not
		 * write one: core's block-renderer endpoint invokes this callback with
		 * only `edit_posts`, so recording here would let a Contributor change
		 * the policy real visitors are served without editing the product.
		 */
		$policy_token = self::should_remember_form_policy( $attributes, $product_id )
			? self::remember_form_policy( $product_id, $require_login, $require_photos )
			: '';

		/*
		 * Consume the one-time draft before the message is chosen. The draft
		 * token stays in the URL after it has been read, so a reload of the
		 * prefilled page reaches this branch with no draft left; the message
		 * must then stop claiming the review is kept below a form that is
		 * actually empty.
		 */
		$draft = self::draft_from_request( $product_id );

		$args = array(
			'product_id'     => $product_id,
			'product_name'   => (string) get_the_title( $product_id ),
			'title'          => isset( $attributes['title'] ) ? (string) $attributes['title'] : '',
			'intro'          => isset( $attributes['intro'] ) ? (string) $attributes['intro'] : '',
			'submit_label'   => isset( $attributes['submitLabel'] ) ? (string) $attributes['submitLabel'] : '',
			'show_rating'    => $show_rating,
			'require_photos' => $require_photos,
			'max_photos'     => self::max_photos(),
			'require_login'  => $require_login,
			'logged_in'      => is_user_logged_in(),
			'message'        => self::current_message( $draft, $product_id ),
			'policy_token'   => $policy_token,
			'is_preview'     => self::is_preview_render(),
			'draft'          => $draft,
			'id_suffix'      => $id_suffix,
		);

		self::enqueue_assets();

		return TILLAPR_Template::get( 'photo-submission', $args );
	}

	/**
	 * Whether this render is allowed to record a storefront form policy.
	 *
	 * Core's `/wp/v2/block-renderer/all-reviews/photo-submission` endpoint
	 * calls the block render callback for an editor preview and requires only
	 * `edit_posts` when no post is supplied. A REST render therefore never
	 * writes a product-scoped policy: a Contributor previewing the block must
	 * not be able to change the login/photo rules a storefront form is
	 * serving, nor mark the site as having served a live form.
	 *
	 * A front-end preview is not a storefront render either. WordPress serves
	 * a draft's preview through the front end, so the REST guard does not see
	 * it; a Contributor previewing their own draft can otherwise pin any
	 * published product and write a protected policy for it. Preview renders
	 * therefore never record a policy, regardless of who is previewing.
	 *
	 * Outside the front end, an explicit `productId` additionally requires
	 * `edit_post` for that product, so an unrelated admin-side render cannot
	 * add a record either. A genuine front-end render is deliberately not
	 * capability-gated: a guest visiting a page whose block pins a product
	 * must still record the policy they were served, or the token-less
	 * fallback would judge their submission against a default.
	 *
	 * @param array $attributes Block attributes.
	 * @param int   $product_id Product the form belongs to.
	 * @return bool
	 */
	private static function should_remember_form_policy( array $attributes, $product_id ) {
		if ( self::is_preview_render() ) {
			return false;
		}

		if ( is_admin() && ! empty( $attributes['productId'] ) && ! current_user_can( 'edit_post', $product_id ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether this render is an editor preview rather than a storefront form.
	 *
	 * A REST block-renderer request, a front-end draft preview and the
	 * customizer preview all render the block through the same callback. None
	 * of them is a form a visitor can submit: they must not record a policy,
	 * and their submit control is disabled so the form cannot post with an
	 * empty policy token and fail with a "reload the page" message that a
	 * preview cannot satisfy.
	 *
	 * @return bool
	 */
	private static function is_preview_render() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		if ( function_exists( 'is_preview' ) && is_preview() ) {
			return true;
		}

		if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
			return true;
		}

		return false;
	}

	/**
	 * Resolve the product a form belongs to.
	 *
	 * An explicit attribute wins, then the product being viewed, so the block
	 * works both as a "review this product" form on a product page and as a
	 * form pinned to one product on any page.
	 *
	 * @param array $attributes Block attributes.
	 * @return int
	 */
	public static function resolve_product_id( array $attributes ) {
		$raw = isset( $attributes['productId'] ) ? $attributes['productId'] : '';

		if ( is_array( $raw ) ) {
			$raw = reset( $raw );
		}

		foreach ( preg_split( '/[\s,]+/', (string) $raw ) as $candidate ) {
			$candidate = absint( $candidate );

			if ( $candidate > 0 && 'product' === get_post_type( $candidate ) && 'publish' === get_post_status( $candidate ) ) {
				return $candidate;
			}
		}

		if ( function_exists( 'is_product' ) && is_product() ) {
			return (int) get_queried_object_id();
		}

		return 0;
	}

	/**
	 * A neutral note when collection has been switched off.
	 *
	 * Shown to editors only, so a visitor never sees an upload field and never
	 * sees an empty hole where one would be. It sells nothing: collection is a
	 * free capability this build owns, not a tier it dangles.
	 *
	 * @return string
	 */
	private static function closed_notice() {
		if ( ! current_user_can( TILLAPR_Admin::CAPABILITY ) ) {
			return '';
		}

		return '<p class="awr-submission__notice">' . esc_html__( 'Photo review submissions are not enabled on this site.', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</p>';
	}

	/**
	 * A note for editors when the block has no product to collect for.
	 *
	 * @return string
	 */
	private static function missing_product_notice() {
		if ( ! current_user_can( TILLAPR_Admin::CAPABILITY ) ) {
			return '';
		}

		return '<p class="awr-submission__notice">' . esc_html__( 'Choose a product for this review form in the block settings.', 'tillfoundry-all-product-reviews-for-woocommerce' ) . '</p>';
	}

	/**
	 * The one-shot status message for the current request, if any.
	 *
	 * The form redirects to the page it was submitted from with a short status
	 * code, so the message survives a refresh-free round trip without a
	 * transient and without storing anything about the visitor. Unknown codes
	 * produce no message.
	 *
	 * @param array|null $draft Draft consumed by the render, when one was
	 *                          available. Null keeps the redirect-only
	 *                          behaviour for callers that have not rendered.
	 * @param int        $product_id Product whose form is rendering, used to
	 *                               keep a request-wide status out of another
	 *                               product's form. Zero skips the check.
	 * @return array{type: string, text: string}|null
	 */
	public static function current_message( $draft = null, $product_id = 0 ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading a display-only status code, not acting on it.
		if ( ! isset( $_GET['tillapr_review'] ) ) {
			return null;
		}

		/*
		 * On a page with several submission forms the status belongs to one
		 * product. A redirect from this release names it; an older link without
		 * the argument keeps the historical render-everywhere behaviour rather
		 * than dropping the message.
		 */
		if ( $product_id > 0 && isset( $_GET['tillapr_product'] ) ) {
			$message_product = absint( wp_unslash( $_GET['tillapr_product'] ) );

			if ( $message_product > 0 && $message_product !== (int) $product_id ) {
				return null;
			}
		}

		$status = sanitize_key( wp_unslash( $_GET['tillapr_review'] ) );
		$reason = isset( $_GET['tillapr_reason'] ) ? sanitize_key( wp_unslash( $_GET['tillapr_reason'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'submitted' === $status ) {
			return array(
				'type'   => 'success',
				'status' => 'submitted',
				'text'   => __( 'Thank you. Your review was sent for moderation. You can close this page.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			);
		}

		if ( 'error' !== $status ) {
			return null;
		}

		$messages = array(
			'disabled'         => __( 'Review submissions are not enabled on this site.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'unavailable'      => __( 'Reviews could not be submitted right now. Please try again later.', 'tillfoundry-all-product-reviews-for-woocommerce' ),

			/*
			 * The expired family names what actually happened to the visitor's
			 * text. `expired` means the draft token was issued and the form
			 * rendered below is already prefilled from it, so resubmitting is
			 * the recovery; reloading would consume the one-time draft and
			 * empty the form. `expired_no_draft` means the draft-write lock
			 * (or a failed write) prevented that refund, and reloading cannot
			 * recover anything. `expired_reload` covers a refused nonce, which
			 * stores nothing by design: it says the text was not saved and a
			 * reload is needed for a fresh nonce.
			 */
			'expired'          => __( 'Your review has been kept below. Please submit it again, and choose your photos again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'expired_no_draft' => __( 'Your review could not be kept this time. Please write it again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'expired_reload'   => __( 'This review form was out of date, so your review was not sent and your text was not saved. Please reload the page and write it again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'invalid_product'  => __( 'That product is not available for review.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'content'          => __( 'Please write your review before submitting.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'author'           => __( 'Please add your name and a valid email address.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'photos'           => __( 'Please add at least one photo. Your review has been kept. Please add your photos again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'photo_type'       => __( 'Photos must be JPEG, PNG, GIF or WebP images. Your review has been kept. Please add your photos again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'photo_size'       => sprintf(
				/* translators: %s: maximum size of one photo, e.g. "5 MB". */
				__( 'One of your photos is larger than %s. Choose a smaller file. Your review has been kept. Please add your photos again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				size_format( self::max_file_size() )
			),
			'rate'             => __( 'Please wait a moment before submitting another review. Your review has been kept. Please add your photos again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'login'            => __( 'Please sign in to write a review.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			'failed'           => __( 'Your review could not be saved. Please try again. Your review has been kept. Please add your photos again.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
		);

		$text = isset( $messages[ $reason ] ) ? $messages[ $reason ] : __( 'Your review could not be submitted.', 'tillfoundry-all-product-reviews-for-woocommerce' );

		/*
		 * The redirect carries `expired` when a draft was written, and the
		 * draft token stays in the URL that page loaded from. Once the form
		 * has consumed that draft, a reload reaches here with nothing to
		 * prefill, so repeating "kept below" would describe a form that is
		 * empty. Say the review has to be written again instead, which is
		 * true of the page in front of the visitor and promises no reload.
		 */
		if ( 'expired' === $reason && is_array( $draft ) && ! self::draft_has_values( $draft ) ) {
			$text = __( 'Your review could not be kept this time. Please write it again.', 'tillfoundry-all-product-reviews-for-woocommerce' );
		}

		return array(
			'type'   => 'error',
			'status' => 'error',
			'text'   => $text,
		);
	}

	/**
	 * Handle a submitted form.
	 *
	 * Every exit is a redirect back to the page the form was on, so a failed
	 * submission never leaves the visitor on a bare admin-post screen.
	 *
	 * @return void
	 */
	public static function handle() {
		// Every request starts without owning any lock; redirect() consumes
		// this flag, and a handler reused in-process must not inherit it.
		self::$claimed_product_id  = 0;
		self::$redirect_product_id = 0;
		// A draft left by an earlier call must never ride out on a request
		// whose nonce is about to fail.
		self::$pending_draft = array();

		/*
		 * The nonce is the first and only field read before it is verified.
		 * A failed check stops here and stores nothing: no draft, lock or
		 * transient is written from a request whose origin was not proven. A
		 * refused form asks the visitor to reload it rather than persisting
		 * their text, and the redirect goes back to the referring page.
		 */
		$nonce = isset( $_POST['tillapr_nonce'] ) && is_string( $_POST['tillapr_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['tillapr_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			$referer = wp_get_referer();
			$return  = wp_validate_redirect( is_string( $referer ) ? $referer : '', home_url( '/' ) );
			$return  = remove_query_arg( array( 'tillapr_review', 'tillapr_reason', 'tillapr_product', self::DRAFT_FIELD ), $return );

			self::redirect( $return, 'error', 'expired_reload' );
		}

		// The nonce is verified: the remaining fields are read once, here, and
		// handed to the helpers as values. No helper reads the superglobals.
		$return_raw = isset( $_POST['tillapr_return'] ) && is_string( $_POST['tillapr_return'] ) ? esc_url_raw( wp_unslash( $_POST['tillapr_return'] ) ) : '';
		$product_id = isset( $_POST['tillapr_product_id'] ) && is_string( $_POST['tillapr_product_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['tillapr_product_id'] ) ) ) : 0;
		$token      = isset( $_POST[ self::POLICY_FIELD ] ) && is_string( $_POST[ self::POLICY_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::POLICY_FIELD ] ) ) : '';
		$honeypot   = isset( $_POST['tillapr_website'] ) && is_string( $_POST['tillapr_website'] ) ? sanitize_text_field( wp_unslash( $_POST['tillapr_website'] ) ) : '';
		$content    = isset( $_POST['tillapr_content'] ) && is_string( $_POST['tillapr_content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['tillapr_content'] ) ) : '';
		$rating_raw = isset( $_POST['tillapr_rating'] ) && is_string( $_POST['tillapr_rating'] ) ? sanitize_text_field( wp_unslash( $_POST['tillapr_rating'] ) ) : '';
		$author_raw = isset( $_POST['tillapr_author'] ) && is_string( $_POST['tillapr_author'] ) ? sanitize_text_field( wp_unslash( $_POST['tillapr_author'] ) ) : '';
		$email_raw  = isset( $_POST['tillapr_email'] ) && is_string( $_POST['tillapr_email'] ) ? sanitize_email( wp_unslash( $_POST['tillapr_email'] ) ) : '';
		$photos_req = isset( $_POST['tillapr_require_photos'] ) && is_string( $_POST['tillapr_require_photos'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['tillapr_require_photos'] ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each file's name and type are sanitised in upload_photos() (sanitize_file_name(), sanitize_mime_type()), error and size are cast to int, and media_handle_upload() checks is_uploaded_file(), the type and the size.
		$files = isset( $_FILES['tillapr_photos'] ) ? $_FILES['tillapr_photos'] : null;

		$return = wp_validate_redirect( $return_raw, home_url( '/' ) );

		/*
		 * The page a refused form was rendered on carries the previous status
		 * arguments, so they are dropped before the next result is added.
		 */
		$return = remove_query_arg( array( 'tillapr_review', 'tillapr_reason', 'tillapr_product', self::DRAFT_FIELD ), $return );

		// Remember which product this submission names so the one-shot status
		// renders only in that product's form when the page holds several.
		self::$redirect_product_id = $product_id;

		self::$pending_draft = self::normalize_draft(
			array(
				'product_id' => $product_id,
				'author'     => $author_raw,
				'email'      => $email_raw,
				'content'    => $content,
				'rating'     => '' === $rating_raw ? '' : absint( $rating_raw ),
			)
		);

		// A filled honeypot is a bot. Silently send it away with the success
		// message rather than teaching the bot which field it tripped.
		if ( '' !== trim( $honeypot ) ) {
			self::redirect( $return, 'submitted' );
		}

		if ( ! self::is_enabled() ) {
			self::redirect( $return, 'error', 'disabled' );
		}

		if ( ! TILLAPR_Plugin::is_woocommerce_active() ) {
			self::redirect( $return, 'error', 'unavailable' );
		}

		if ( $product_id <= 0 || 'product' !== get_post_type( $product_id ) || 'publish' !== get_post_status( $product_id ) ) {
			self::redirect( $return, 'error', 'invalid_product' );
		}

		/*
		 * The rendered form's policy is resolved from the server, never from
		 * the hidden `tillapr_require_photos` field alone: a signed token
		 * identifies the form that was rendered, the stored product record is
		 * OR-ed into it only to make the result stricter (including on a
		 * cached page that predates tokens), and the POST field may only ever
		 * tighten the photo rule (see resolve_form_policy()).
		 */
		$policy = self::resolve_form_policy( $product_id, $token, $photos_req );

		if ( is_wp_error( $policy ) ) {
			/*
			 * Every unresolvable policy is a stale rendered form: the signed
			 * token no longer matches the live record, the record aged out, or
			 * the page was cached before this release. "Try again" is wrong
			 * here because a retry re-posts the same token; only a fresh
			 * render can succeed, so the visitor is told to reload.
			 */
			$reason = in_array(
				$policy->get_error_code(),
				array( 'tillapr_policy', 'tillapr_policy_stale', 'tillapr_policy_missing', 'tillapr_policy_unreadable' ),
				true
			) ? 'expired' : 'unavailable';

			self::redirect( $return, 'error', $reason );
		}

		if ( $policy['require_login'] && ! is_user_logged_in() ) {
			self::redirect( $return, 'error', 'login' );
		}

		/*
		 * Cheap read of the visitor cooldown. This is only an early exit: the
		 * authoritative claim is atomic and happens before anything is
		 * written (see acquire_submission_window()).
		 */
		if ( self::is_rate_limited() ) {
			self::redirect( $return, 'error', 'rate' );
		}

		if ( '' === $content ) {
			self::redirect( $return, 'error', 'content' );
		}

		$rating = absint( $rating_raw );
		$rating = ( $rating >= 1 && $rating <= 5 ) ? $rating : 0;

		$author = '';
		$email  = '';

		if ( is_user_logged_in() ) {
			$user   = wp_get_current_user();
			$author = (string) $user->display_name;
			$email  = (string) $user->user_email;
		} else {
			$author = $author_raw;
			$email  = $email_raw;

			if ( '' === $author || ! is_email( $email ) ) {
				self::redirect( $return, 'error', 'author' );
			}
		}

		$uploads = self::upload_photos( $product_id, $email, $files );

		if ( is_wp_error( $uploads ) ) {
			self::redirect( $return, 'error', $uploads->get_error_code() );
		}

		if ( $policy['require_photos'] && ! $uploads ) {
			self::redirect( $return, 'error', 'photos' );
		}

		/*
		 * A text-only review does not pass through the upload loop, so claim
		 * the submission slots here. A review that did upload files has
		 * already claimed them atomically inside upload_photos(); when a file
		 * input held no actual file, nothing was claimed and this is the
		 * first and only claim for the request.
		 */
		if ( ! $uploads && ! self::acquire_submission_window( $product_id, $email, $files ) ) {
			self::redirect( $return, 'error', 'rate' );
		}

		$commentdata = array(
			'comment_post_ID'      => $product_id,
			'comment_author'       => $author,
			'comment_author_email' => $email,
			'comment_author_url'   => '',
			'comment_content'      => $content,
			'comment_type'         => 'review',
			'comment_parent'       => 0,
			'user_id'              => get_current_user_id(),
			'comment_author_IP'    => self::remote_address(),
			'comment_agent'        => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
		);

		$comment_id = wp_new_comment( wp_slash( $commentdata ), true );

		if ( is_wp_error( $comment_id ) ) {
			// The review row never existed, so nothing will own these files.
			self::delete_attachments( $uploads );
			self::redirect( $return, 'error', 'failed' );
		}

		$comment_id = (int) $comment_id;

		/*
		 * Force the review into the moderation queue. wp_new_comment() may have
		 * approved it (a known commenter, or a site that does not moderate);
		 * a collected review is never published without a human seeing it.
		 */
		wp_set_comment_status( $comment_id, 'hold' );

		if ( $rating > 0 ) {
			add_comment_meta( $comment_id, 'rating', $rating, true );
		}

		if ( $uploads ) {
			add_comment_meta( $comment_id, tillapr_get_review_images_meta_key(), array_map( 'absint', $uploads ), true );

			/*
			 * Record the owning review on each uploaded attachment. Permanent
			 * moderation deletion uses this to tell this review's photos apart
			 * from product imagery an imported meta value might name.
			 */
			foreach ( array_map( 'absint', (array) $uploads ) as $upload_id ) {
				update_post_meta( $upload_id, '_tillapr_review_id', $comment_id );
			}
		}

		if ( $email && function_exists( 'wc_customer_bought_product' ) && wc_customer_bought_product( $email, get_current_user_id(), $product_id ) ) {
			add_comment_meta( $comment_id, 'verified', 1, true );
		}

		/**
		 * Fires after a submitted photo review is stored.
		 *
		 * @param int   $comment_id Review comment ID.
		 * @param int   $product_id Product the review belongs to.
		 * @param int[] $uploads    Attachment IDs of the submitted photos.
		 */
		do_action( 'tillapr_photo_review_submitted', $comment_id, $product_id, array_map( 'absint', (array) $uploads ) );

		self::redirect( $return, 'submitted' );
	}

	/**
	 * Whether the visitor has submitted too recently.
	 *
	 * The visitor cooldown is a transient keyed by a hash of the remote
	 * address and user ID. It is written by claim_transient_lock(), under an
	 * atomic guard, so two concurrent requests from one visitor cannot both
	 * pass the check and then both write the lock. The address itself is
	 * never stored, only its hash.
	 *
	 * @return bool
	 */
	private static function is_rate_limited() {
		return (bool) get_transient( self::rate_limit_key() );
	}

	/**
	 * Claim every submission slot this request needs.
	 *
	 * The per-visitor lock is the primary anti-abuse control. Around it sit a
	 * short per-product lock, a per-email lock and daily counters, so rotating
	 * source addresses, rotating guest identities or replaying one address
	 * cannot land a burst on one product. A site-wide media cap keeps the
	 * upload budget bounded even if every one of those checks is evaded.
	 *
	 * Every lock is claimed atomically by claim_transient_lock() before the
	 * caller writes a file or a comment. A failed claim returns false, and the
	 * caller refuses the request. The per-visitor and per-email cooldowns are
	 * deliberately consumed by a refused attempt, but the product burst lock
	 * is released unless a review is actually stored: one failed upload must
	 * not close the product's form to every other visitor.
	 *
	 * @param int        $product_id Product the review belongs to.
	 * @param string     $email      Sanitised author email, may be empty only for
	 *                               a logged-in user whose account has no address.
	 * @param array|null $files Posted `tillapr_photos` file array, read once by handle().
	 * @return bool True when the request owns a slot, false when it is refused.
	 */
	private static function acquire_submission_window( $product_id, $email, $files = null ) {
		$product_id = absint( $product_id );
		$day_key    = gmdate( 'Ymd' );

		/*
		 * Read the global cap before claiming locks. This keeps a site that
		 * has already exhausted its day from writing lock rows for every
		 * further attempt; the reserve below is still the authoritative test.
		 */
		if ( (int) get_transient( 'tillapr_submit_global_' . $day_key ) >= self::GLOBAL_DAILY_MAX ) {
			return false;
		}

		if ( ! self::claim_transient_lock( self::product_lock_key( $product_id ), self::PRODUCT_WINDOW ) ) {
			return false;
		}

		/*
		 * From here on this request owns the product's short lock. Every
		 * refusal below releases it again: a lock claimed by a request that
		 * never writes a review must not close the product to every other
		 * visitor for five minutes.
		 */
		self::$claimed_product_id = $product_id;

		if ( '' !== $email && ! self::claim_transient_lock( self::email_lock_key( $email ), self::EMAIL_WINDOW ) ) {
			self::release_product_claim();

			return false;
		}

		if ( ! self::claim_transient_lock( self::rate_limit_key(), self::VISITOR_WINDOW ) ) {
			self::release_product_claim();

			return false;
		}

		if ( ! self::reserve_daily( 'tillapr_submit_global_' . $day_key, self::GLOBAL_DAILY_MAX ) ) {
			self::release_product_claim();

			return false;
		}

		if ( ! self::reserve_daily( self::product_daily_key( $product_id, $day_key ), self::PRODUCT_DAILY_MAX ) ) {
			self::release_product_claim();

			return false;
		}

		$media = self::posted_media_totals( $files );

		if ( $media['files'] > 0 ) {
			if ( ! self::reserve_daily( 'tillapr_submit_media_files_' . $day_key, self::MEDIA_DAILY_MAX_FILES, $media['files'] ) ) {
				self::release_product_claim();

				return false;
			}

			if ( ! self::reserve_daily( 'tillapr_submit_media_bytes_' . $day_key, self::MEDIA_DAILY_MAX_BYTES, $media['bytes'] ) ) {
				self::release_product_claim();

				return false;
			}
		}

		return true;
	}

	/**
	 * Release the product burst lock this request owns.
	 *
	 * The lock is replaced with a non-blocking marker rather than deleted.
	 * claim_transient_lock() reads the transient and then writes it, so a
	 * delete leaves a window in which a concurrent claimant can see no lock
	 * at all while this request still believes it owns one. The marker is
	 * falsy, so the next claimant is allowed through immediately, and it
	 * expires after a second so it leaves nothing meaningful behind.
	 *
	 * Only the request that set $claimed_product_id releases anything, so a
	 * refused or unrelated request can never free another visitor's lock.
	 *
	 * @return void
	 */
	private static function release_product_claim() {
		$product_id = (int) self::$claimed_product_id;

		self::$claimed_product_id = 0;

		if ( $product_id <= 0 ) {
			return;
		}

		set_transient( self::product_lock_key( $product_id ), array(), 1 );
	}

	/**
	 * Atomically claim a short-lived transient lock.
	 *
	 * WordPress' transient API has no add-if-absent operation, and a separate
	 * get_transient()/set_transient() pair lets two concurrent requests both
	 * observe an empty lock. The claim therefore uses an `INSERT IGNORE` on a
	 * tiny guard option as a mutex: exactly one request can insert the guard,
	 * it checks and writes the transient while holding it, then removes the
	 * guard. A competing request that cannot insert the guard fails closed
	 * rather than racing through the gap.
	 *
	 * A guard left behind by a fatal error is treated as stale after 30
	 * seconds and replaced, so one crashed process cannot lock a visitor out
	 * forever.
	 *
	 * @param string $key Transient key to claim.
	 * @param int    $ttl Lock lifetime in seconds.
	 * @return bool True when this request set the lock.
	 */
	private static function claim_transient_lock( $key, $ttl ) {
		$guard = $key . '_guard';
		$now   = time();

		if ( ! self::insert_guard_row( $guard, $now ) ) {
			/*
			 * The insert may have lost to a guard row this process has not
			 * seen because of a negative option cache. Drop that cache before
			 * deciding whether the row is stale.
			 */
			wp_cache_delete( $guard, 'options' );
			wp_cache_delete( 'notoptions', 'options' );

			$started = (int) get_option( $guard, 0 );

			if ( $started <= 0 || ( $started + 30 ) >= $now ) {
				return false;
			}

			delete_option( $guard );

			if ( ! self::insert_guard_row( $guard, $now ) ) {
				return false;
			}
		}

		$active = (bool) get_transient( $key );

		if ( ! $active && ! set_transient( $key, $now, max( 1, (int) $ttl ) ) ) {
			delete_option( $guard );

			return false;
		}

		delete_option( $guard );

		return ! $active;
	}

	/**
	 * Insert a guard option only when the name is still absent.
	 *
	 * `INSERT IGNORE` returns 1 only for a new row and 0 for a duplicate, so
	 * the return value is the atomic claim. WordPress' own add_option() is not
	 * sufficient here: on a duplicate it performs an ON DUPLICATE KEY UPDATE
	 * and still reports success.
	 *
	 * The method writes to the database, so PHPStan must not treat a repeated
	 * call as returning the same value: `claim_transient_lock()` deletes a
	 * stale row and calls this again, and that second insert can succeed.
	 *
	 * @phpstan-impure
	 *
	 * @param string $name  Option name.
	 * @param int    $value Claim timestamp.
	 * @return bool True when this call created the row.
	 */
	private static function insert_guard_row( $name, $value ) {
		global $wpdb;

		$inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic claim; there is no API for insert-if-absent.
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				$name,
				(string) $value
			)
		);

		if ( 1 !== (int) $inserted ) {
			return false;
		}

		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return true;
	}

	/**
	 * Increment a daily transient counter only while it stays under a limit.
	 *
	 * The counters are a defence-in-depth layer behind the atomic locks; the
	 * per-product and per-email locks are what make a single-product burst
	 * impossible. A transient expiry of one day matches the UTC date in the
	 * key, so yesterday's bucket ages out on its own.
	 *
	 * @param string $key    Transient key.
	 * @param int    $limit  Maximum value after the increment.
	 * @param int    $amount Amount to add.
	 * @return bool True when the counter was incremented.
	 */
	private static function reserve_daily( $key, $limit, $amount = 1 ) {
		$amount = max( 0, (int) $amount );

		if ( 0 === $amount ) {
			return true;
		}

		$current = (int) get_transient( $key );

		if ( ( $current + $amount ) > (int) $limit ) {
			return false;
		}

		return (bool) set_transient( $key, $current + $amount, DAY_IN_SECONDS );
	}

	/**
	 * Count the files and bytes a request is about to upload.
	 *
	 * Only the size and count are read, never the file contents, and every
	 * value is cast to an integer before it is used. The counts are reserved
	 * before the first byte is written and are not refunded when an upload
	 * later fails, which keeps the daily media budget conservative.
	 *
	 * @param array|null $files Posted `tillapr_photos` file array.
	 * @return array{files: int, bytes: int}
	 */
	private static function posted_media_totals( $files ) {
		$totals = array(
			'files' => 0,
			'bytes' => 0,
		);

		if ( ! is_array( $files ) || ! isset( $files['name'] ) || ! is_array( $files['name'] ) ) {
			return $totals;
		}

		foreach ( $files['name'] as $index => $name ) {
			$error = isset( $files['error'][ $index ] ) ? (int) $files['error'][ $index ] : UPLOAD_ERR_NO_FILE;

			if ( UPLOAD_ERR_NO_FILE === $error ) {
				continue;
			}

			$size = isset( $files['size'][ $index ] ) ? (int) $files['size'][ $index ] : 0;

			if ( $size <= 0 ) {
				continue;
			}

			++$totals['files'];
			$totals['bytes'] += $size;
		}

		return $totals;
	}

	/**
	 * Transient key identifying the current visitor for rate limiting.
	 *
	 * @return string
	 */
	private static function rate_limit_key() {
		return 'tillapr_submit_' . md5( self::visitor_fingerprint() );
	}

	/**
	 * Transient key for the per-product burst lock.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private static function product_lock_key( $product_id ) {
		return 'tillapr_submit_product_' . absint( $product_id );
	}

	/**
	 * Transient key for the per-email daily lock.
	 *
	 * @param string $email Sanitised email address.
	 * @return string
	 */
	private static function email_lock_key( $email ) {
		return 'tillapr_submit_email_' . md5( strtolower( trim( (string) $email ) ) );
	}

	/**
	 * Transient key for the per-product daily counter.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $day_key    UTC date, `Ymd`.
	 * @return string
	 */
	private static function product_daily_key( $product_id, $day_key ) {
		return 'tillapr_submit_product_day_' . absint( $product_id ) . '_' . $day_key;
	}

	/**
	 * A stable, non-reversible identity for the current visitor.
	 *
	 * The address and user ID are hashed by the caller; neither is stored or
	 * echoed. Used to scope the submission cooldown. Form policy is scoped to
	 * the product, not the visitor, because it describes the block.
	 *
	 * @return string
	 */
	private static function visitor_fingerprint() {
		return self::remote_address() . '|' . get_current_user_id();
	}

	/**
	 * The visitor's IP address, sanitised and validated, or an empty string.
	 *
	 * @return string
	 */
	private static function remote_address() {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return false !== filter_var( $address, FILTER_VALIDATE_IP ) ? $address : '';
	}

	/**
	 * Normalise a draft record to the five values the form can prefill.
	 *
	 * @param array $draft Raw draft.
	 * @return array{product_id: int, author: string, email: string, content: string, rating: int}
	 */
	private static function normalize_draft( $draft ) {
		$draft = is_array( $draft ) ? $draft : array();

		$clean = array(
			'product_id' => isset( $draft['product_id'] ) ? absint( $draft['product_id'] ) : 0,
			'author'     => isset( $draft['author'] ) ? self::truncate_text( sanitize_text_field( (string) $draft['author'] ), 200 ) : '',
			'email'      => isset( $draft['email'] ) ? self::truncate_text( sanitize_email( (string) $draft['email'] ), 254 ) : '',
			'content'    => isset( $draft['content'] ) ? self::truncate_text( sanitize_textarea_field( (string) $draft['content'] ), 10000 ) : '',
			'rating'     => isset( $draft['rating'] ) ? absint( $draft['rating'] ) : 0,
		);

		if ( $clean['rating'] < 1 || $clean['rating'] > 5 ) {
			$clean['rating'] = 0;
		}

		return $clean;
	}

	/**
	 * Bound a string for storage without splitting a multibyte character.
	 *
	 * @param string $text  Sanitised text.
	 * @param int    $limit Maximum characters.
	 * @return string
	 */
	private static function truncate_text( $text, $limit ) {
		$text = (string) $text;

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, (int) $limit );
		}

		return substr( $text, 0, (int) $limit );
	}

	/**
	 * Whether a draft contains anything worth carrying back.
	 *
	 * @param array $draft Normalised draft.
	 * @return bool
	 */
	private static function draft_has_values( array $draft ) {
		return '' !== ( $draft['author'] ?? '' ) || '' !== ( $draft['email'] ?? '' ) || '' !== ( $draft['content'] ?? '' ) || ( $draft['rating'] ?? 0 ) > 0;
	}

	/**
	 * Transient key for a draft token.
	 *
	 * @param string $token Lowercase random token.
	 * @return string
	 */
	private static function draft_key( $token ) {
		return 'tillapr_submission_draft_' . $token;
	}

	/**
	 * Transient key holding the one live draft token for this visitor.
	 *
	 * A visitor only needs the most recent refused form. Keeping a pointer
	 * means a request cannot leave an unbounded trail of draft transients:
	 * the old draft is replaced, not accumulated.
	 *
	 * @return string
	 */
	private static function draft_owner_key() {
		return 'tillapr_submission_draft_owner_' . md5( self::visitor_fingerprint() );
	}

	/**
	 * Store the typed fields behind a fresh one-time token.
	 *
	 * At most one draft is kept per visitor. A different draft replaces the
	 * previous one, so repeated refusals cannot grow the options table without
	 * bound; an identical draft reuses its token.
	 *
	 * @param array $draft Normalised draft.
	 * @return string The token, or '' when nothing was stored.
	 */
	private static function store_draft( array $draft ) {
		$draft = self::normalize_draft( $draft );

		if ( ! self::draft_has_values( $draft ) ) {
			return '';
		}

		$owner_key = self::draft_owner_key();
		$previous  = get_transient( $owner_key );

		if ( is_string( $previous ) && '' !== $previous ) {
			$previous_draft = get_transient( self::draft_key( $previous ) );

			if ( is_array( $previous_draft ) && $previous_draft === $draft ) {
				return $previous;
			}

			delete_transient( self::draft_key( $previous ) );
		}

		/*
		 * wp_generate_password() can return uppercase, and sanitize_key()
		 * lowercases it on the way back, so the token is lowercased before it
		 * is both stored and printed.
		 */
		$token = strtolower( wp_generate_password( 32, false, false ) );

		if ( ! set_transient( self::draft_key( $token ), $draft, self::DRAFT_LIFETIME ) ) {
			return '';
		}

		set_transient( $owner_key, $token, self::DRAFT_LIFETIME );

		return $token;
	}

	/**
	 * Read and consume the draft named by the current request.
	 *
	 * The transient is deleted only when it belongs to this product, so a page
	 * that holds forms for several products still gives the draft to the form
	 * it was written for. A mismatch, or no token, leaves it for that form.
	 *
	 * @param int $product_id Product the form being rendered belongs to.
	 * @return array Draft values, or an empty array.
	 */
	private static function draft_from_request( $product_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A display-only one-time token; the handler's nonce is the CSRF boundary.
		if ( ! isset( $_GET[ self::DRAFT_FIELD ] ) || ! is_string( $_GET[ self::DRAFT_FIELD ] ) ) {
			return array();
		}

		$token = sanitize_key( wp_unslash( $_GET[ self::DRAFT_FIELD ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $token ) {
			return array();
		}

		$key   = self::draft_key( $token );
		$draft = get_transient( $key );

		if ( false === $draft ) {
			return array();
		}

		if ( ! is_array( $draft ) ) {
			delete_transient( $key );
			self::forget_draft_owner( $token );

			return array();
		}

		$draft = self::normalize_draft( $draft );

		if ( (int) $draft['product_id'] !== (int) $product_id ) {
			return array();
		}

		delete_transient( $key );
		self::forget_draft_owner( $token );

		return $draft;
	}

	/**
	 * Drop this visitor's draft pointer when its token is consumed.
	 *
	 * @param string $token Draft token being consumed.
	 * @return void
	 */
	private static function forget_draft_owner( $token ) {
		$owner_key = self::draft_owner_key();

		if ( get_transient( $owner_key ) === $token ) {
			delete_transient( $owner_key );
		}
	}

	/**
	 * Hand a back/forward-cached form a freshly signed policy token.
	 *
	 * A page restored from the back/forward cache still carries the token it
	 * was frozen with. Re-posting it after the product's policy record has
	 * aged out fails as "expired", and reloading is the visitor's only escape.
	 * This endpoint signs a token for the live record instead, so a restored
	 * form posts something the handler can still verify.
	 *
	 * It is read-only: the token it returns is already printed in the page
	 * source, and it never writes a policy record. The form nonce is checked
	 * anyway, and a stale nonce simply makes the script fall back to a
	 * tokenless post, which resolve_form_policy() judges from the stored
	 * record.
	 *
	 * @return void
	 */
	public static function ajax_form_token() {
		check_ajax_referer( self::TOKEN_ACTION, 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;

		if ( ! self::is_enabled() || ! TILLAPR_Plugin::is_woocommerce_active() ) {
			wp_send_json_error( array( 'code' => 'disabled' ), 403 );
		}

		if ( $product_id <= 0 || 'product' !== get_post_type( $product_id ) || 'publish' !== get_post_status( $product_id ) ) {
			wp_send_json_error( array( 'code' => 'invalid_product' ), 400 );
		}

		$token = self::current_form_token( $product_id );

		if ( '' === $token ) {
			wp_send_json_error( array( 'code' => 'expired' ), 409 );
		}

		wp_send_json_success( array( 'token' => $token ) );
	}

	/**
	 * Sign a token for a form instance that is still recorded for a product.
	 *
	 * The live record is the authority, so only a form id that is present in
	 * it can be signed. When several forms target the product the first live
	 * record is used; resolve_form_policy() ORs the strictest flags from the
	 * whole record into whatever the token carries, so the choice cannot relax
	 * a login- or photo-required form.
	 *
	 * @param int $product_id Product the form belongs to.
	 * @return string Signed token, or '' when no live record exists.
	 */
	private static function current_form_token( $product_id ) {
		$records = get_transient( self::form_policy_key( $product_id ) );

		if ( ! is_array( $records ) ) {
			return '';
		}

		foreach ( $records as $record ) {
			if ( ! is_array( $record ) ) {
				continue;
			}

			$form_id = isset( $record['form_id'] ) ? sanitize_key( $record['form_id'] ) : '';

			if ( '' === $form_id ) {
				continue;
			}

			if ( isset( $record['product_id'] ) && (int) $record['product_id'] !== (int) $product_id ) {
				continue;
			}

			return self::sign_form_policy(
				array(
					'form_id'        => $form_id,
					'product_id'     => (int) $product_id,
					'require_login'  => ! empty( $record['require_login'] ),
					'require_photos' => ! empty( $record['require_photos'] ),
					'issued_at'      => time(),
				)
			);
		}

		return '';
	}

	/**
	 * Record the policy of a rendered form for its product and form instance.
	 *
	 * The record is keyed by product, never by visitor: a guest who obtains a
	 * nonce from an unrelated form must still be judged against the policy
	 * that was rendered for the product they post to. The signed token is the
	 * primary source; this record is the fallback for a cached page that
	 * predates the token. Both identify a form instance, so a form rendered
	 * elsewhere cannot overwrite the policy that protects this product.
	 *
	 * @param int  $product_id     Product the form belongs to.
	 * @param bool $require_login  Whether guests must sign in.
	 * @param bool $require_photos Whether at least one photo is required.
	 * @return string Signed policy token for the form.
	 */
	private static function remember_form_policy( $product_id, $require_login, $require_photos ) {
		/*
		 * The id is derived from the configuration, never random. A random id
		 * made every page view a new form instance, so every anonymous visit
		 * appended a record and rewrote the whole product transient — a write
		 * that grew without bound while the protected records were exempt
		 * from trimming. One product/policy pair is one form instance; the
		 * signed token still binds the post to that instance, so nothing is
		 * lost by making the id stable.
		 */
		$form_id = substr(
			md5( (int) $product_id . '|' . (int) $require_login . '|' . (int) $require_photos ),
			0,
			20
		);

		$policy = array(
			'form_id'        => $form_id,
			'product_id'     => (int) $product_id,
			'require_login'  => (bool) $require_login,
			'require_photos' => (bool) $require_photos,
		);

		self::store_form_policy( $policy );

		return self::sign_form_policy( $policy );
	}

	/**
	 * Store a form policy in the product's set of rendered form instances.
	 *
	 * Several forms can target one product, so the record is a map of form ID
	 * to policy rather than a single last-write winner. When a request carries
	 * no token the strictest recorded policy wins, which means rendering an
	 * open form cannot weaken a protected one that is still live. The set is
	 * capped so a page that renders the block in a loop cannot grow it without
	 * bound, and the protected records are capped too: keeping every protected
	 * record without a limit let a photo-required or login-required form grow
	 * the option without bound even while open records were trimmed.
	 *
	 * A record that already exists with the same policy is left untouched. The
	 * configuration fully determines the form id, so re-rendering the same
	 * block is not new information; skipping the write keeps a page view to a
	 * single transient read.
	 *
	 * @param array $policy Policy record.
	 * @return void
	 */
	private static function store_form_policy( array $policy ) {
		$key     = self::form_policy_key( $policy['product_id'] );
		$records = get_transient( $key );
		$records = is_array( $records ) ? $records : array();

		/*
		 * Mark that this site has served at least one form. This is the
		 * durable fact, stored as a non-expiring option so the distinction
		 * between "no form was ever rendered" and "the 24-hour per-product
		 * record expired" survives a cache TTL. The transient of the same
		 * name is a short-lived mirror kept for sites upgrading from a
		 * release that wrote only the transient; the option is authoritative.
		 *
		 * Both are refreshed on every render, before the early return for an
		 * unchanged record, so a page view after the mirror expired restores
		 * it without rewriting the product's policy transient.
		 */
		if ( ! get_option( self::POLICY_SEEN_KEY ) ) {
			update_option( self::POLICY_SEEN_KEY, 1, false );
		}

		if ( false === get_transient( self::POLICY_SEEN_KEY ) ) {
			set_transient( self::POLICY_SEEN_KEY, 1, self::POLICY_LIFETIME );
		}

		$form_id = (string) $policy['form_id'];

		if ( isset( $records[ $form_id ] ) && $records[ $form_id ] === $policy ) {
			return;
		}

		$records[ $form_id ] = $policy;

		if ( count( $records ) > 20 ) {
			/*
			 * Keep the most recent protected configurations first, then fill
			 * the remaining slots with open ones. Dropping the oldest records
			 * blindly would let a page that renders the open form repeatedly
			 * evict the protected record and then submit without a token,
			 * which is the bypass this record prevents. The protected set is
			 * bounded too, so no configuration can push the option past the
			 * cap however many distinct instances reach it.
			 */
			$protected = array();
			$open      = array();

			foreach ( $records as $record_id => $record ) {
				if ( ! is_array( $record ) ) {
					continue;
				}

				if ( ! empty( $record['require_login'] ) || ! empty( $record['require_photos'] ) ) {
					$protected[ $record_id ] = $record;
				} else {
					$open[ $record_id ] = $record;
				}
			}

			$protected = array_slice( $protected, -20, null, true );
			$slots     = max( 0, 20 - count( $protected ) );
			$open_tail = $slots > 0 ? array_slice( $open, -$slots, null, true ) : array();

			$records = $protected + $open_tail;
		}

		set_transient( $key, $records, self::POLICY_LIFETIME );
	}

	/**
	 * Transient key holding the form configurations rendered for a product.
	 *
	 * The key is product-scoped and contains no visitor identity, so it is
	 * shared by every visitor the way the block configuration is.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private static function form_policy_key( $product_id ) {
		return 'tillapr_form_policies_' . (int) $product_id;
	}

	/**
	 * Sign a form configuration with the site's nonce salt.
	 *
	 * The issue time is part of the signed payload, so a token is valid for
	 * exactly POLICY_LIFETIME from the render that produced it. Callers may
	 * pass `issued_at` explicitly (used by tests to exercise the expired
	 * branch); ordinary renders omit it and it defaults to the current time.
	 *
	 * @param array $policy Policy record.
	 * @return string `v1|product|login|photos|form_id|issued_at|signature`.
	 */
	private static function sign_form_policy( array $policy ) {
		$issued_at = isset( $policy['issued_at'] ) ? absint( $policy['issued_at'] ) : time();

		if ( $issued_at <= 0 ) {
			$issued_at = time();
		}

		$payload = implode(
			'|',
			array(
				'v1',
				(string) (int) $policy['product_id'],
				! empty( $policy['require_login'] ) ? '1' : '0',
				! empty( $policy['require_photos'] ) ? '1' : '0',
				(string) $policy['form_id'],
				(string) $issued_at,
			)
		);

		return $payload . '|' . wp_hash( $payload );
	}

	/**
	 * Verify a signed policy token and its age.
	 *
	 * A token without an issue time, or one older than POLICY_LIFETIME, is
	 * rejected outright. The age check is what stops a token captured while
	 * the form was open from being replayed after the product's policy record
	 * has expired and the owner has tightened the configuration.
	 *
	 * @param string $token Token from the form.
	 * @return array|false Policy flags, or false when invalid or expired.
	 */
	private static function parse_form_policy( $token ) {
		$parts = explode( '|', (string) $token );

		if ( 7 !== count( $parts ) || 'v1' !== $parts[0] ) {
			return false;
		}

		$payload   = implode( '|', array_slice( $parts, 0, 6 ) );
		$signature = (string) $parts[6];

		if ( ! hash_equals( wp_hash( $payload ), $signature ) ) {
			return false;
		}

		$form_id   = sanitize_key( $parts[4] );
		$issued_at = absint( $parts[5] );

		if ( '' === $form_id || $issued_at <= 0 ) {
			return false;
		}

		/*
		 * Reject a token issued in the future beyond a small clock-skew
		 * tolerance as well as one past the policy window. The signature
		 * already prevents forgery, but a backwards clock adjustment must not
		 * let an old token live indefinitely.
		 */
		$now = time();

		if ( $issued_at > $now + ( 5 * MINUTE_IN_SECONDS ) || ( $now - $issued_at ) > self::POLICY_LIFETIME ) {
			return false;
		}

		return array(
			'product_id'     => absint( $parts[1] ),
			'require_login'  => '1' === $parts[2],
			'require_photos' => '1' === $parts[3],
			'form_id'        => $form_id,
			'issued_at'      => $issued_at,
		);
	}

	/**
	 * Resolve the policy of the form that produced the request.
	 *
	 * The signed token identifies the product, the form instance that rendered
	 * it and the time it was issued, but it is never allowed to relax what the
	 * site has already recorded. A token is only honoured while its form
	 * instance is still present in the product's live record: the record is
	 * loaded first, a missing or unreadable record is refused, and a token
	 * whose form id is no longer recorded is refused too. This closes the
	 * stale-token bypass — a token rendered while a form was open cannot be
	 * replayed after the record expires and the owner turns on sign-in or a
	 * required photo, because the record that would have tightened it is also
	 * the record that must still vouch for the token.
	 *
	 * When the record is readable, its flags are OR-ed into the token's flags,
	 * so the strictest live form always wins: an open form rendered for a
	 * product that also has a login-required or photo-required form cannot be
	 * used to bypass it. When the token is absent — a page cached before
	 * tokens were issued — the same record is the only source, and it is
	 * enforced even though the request did not carry the token. That is what
	 * closes the shared-nonce bypass: a guest who never rendered the protected
	 * form still resolves the protected policy recorded for the product and is
	 * refused. A tokenless request is only treated as the block's default open
	 * configuration on a site that has never rendered a form at all.
	 *
	 * The hidden `tillapr_require_photos` field is never authoritative — it
	 * may only add a photo requirement, never remove one, so tampering cannot
	 * loosen the rendered configuration.
	 *
	 * @param int    $product_id       Product the request is for.
	 * @param string $token            Signed policy token posted with the form, read by handle().
	 * @param bool   $photos_requested Whether the hidden require-photos field was posted as 1.
	 * @return array{require_login: bool, require_photos: bool}|WP_Error
	 */
	private static function resolve_form_policy( $product_id, $token = '', $photos_requested = false ) {
		$policy = null;

		if ( '' !== $token ) {
			$policy = self::parse_form_policy( $token );

			if ( ! $policy || (int) $policy['product_id'] !== (int) $product_id ) {
				return new WP_Error( 'tillapr_policy' );
			}
		}

		$stored = self::stored_form_policy( $product_id );

		if ( is_wp_error( $stored ) ) {
			/*
			 * Never fall back to the token's flags when the record is missing
			 * or unreadable. The token is only evidence that a form was
			 * rendered; the live record is what bounds it. An expired record
			 * cannot vouch for the token, so the request fails closed rather
			 * than enforcing the older, possibly looser flags it carries.
			 */
			return $stored;
		}

		if ( $policy ) {
			/*
			 * The form instance named by the token must still be recorded for
			 * this product. If it was trimmed, replaced or expired, the token
			 * is stale and cannot speak for the current configuration.
			 */
			if ( ! self::form_policy_record_exists( $product_id, $policy['form_id'] ) ) {
				return new WP_Error( 'tillapr_policy_stale' );
			}

			/*
			 * A token may only be as strict as the live form. An open form's
			 * token cannot clear a protected record for the same product.
			 */
			$policy['require_login']  = ! empty( $policy['require_login'] ) || ! empty( $stored['require_login'] );
			$policy['require_photos'] = ! empty( $policy['require_photos'] ) || ! empty( $stored['require_photos'] );
		} else {
			$policy = $stored;
		}

		$require_login  = ! empty( $policy['require_login'] );
		$require_photos = ! empty( $policy['require_photos'] );

		// The client field may tighten the rule, never relax it.
		if ( $photos_requested ) {
			$require_photos = true;
		}

		return array(
			'require_login'  => $require_login,
			'require_photos' => $require_photos,
		);
	}

	/**
	 * Whether a product's live policy record still contains a form instance.
	 *
	 * A token whose form id is absent from the current record predates the
	 * configuration that is live now. Treating the token as authoritative in
	 * that state is exactly how an open form outlived the owner tightening the
	 * product, so the check is deliberately strict: the record must exist, be
	 * readable, and hold a record for this form id and product.
	 *
	 * @param int    $product_id Product the request is for.
	 * @param string $form_id    Form instance id from the signed token.
	 * @return bool
	 */
	private static function form_policy_record_exists( $product_id, $form_id ) {
		$form_id = sanitize_key( $form_id );

		if ( '' === $form_id ) {
			return false;
		}

		$records = get_transient( self::form_policy_key( $product_id ) );

		if ( ! is_array( $records ) || ! isset( $records[ $form_id ] ) || ! is_array( $records[ $form_id ] ) ) {
			return false;
		}

		$record = $records[ $form_id ];

		if ( isset( $record['product_id'] ) && (int) $record['product_id'] !== (int) $product_id ) {
			return false;
		}

		return true;
	}

	/**
	 * Resolve a product's recorded policy, with or without a token.
	 *
	 * When several forms have been rendered for one product the strictest
	 * flags are combined, so an open form on the same product cannot relax a
	 * login-required or photo-required one in the same window. A record that
	 * exists but cannot be read is refused, because that is an unresolvable
	 * policy rather than an absent one. With no record at all the request is
	 * refused too once the site has served any form; only a site that has
	 * never rendered the block falls back to its default open configuration,
	 * which is the legacy no-render compatibility path.
	 *
	 * @param int $product_id Product the request is for.
	 * @return array{require_login: bool, require_photos: bool}|WP_Error
	 */
	private static function stored_form_policy( $product_id ) {
		$key     = self::form_policy_key( $product_id );
		$records = get_transient( $key );

		if ( false === $records ) {
			/*
			 * No form has been recorded for this product. Before the site has
			 * ever rendered one, that is the block's default open form and
			 * the legacy no-render path. Once any form has been rendered, an
			 * unrecorded product is an unresolvable policy: refuse it instead
			 * of silently accepting a request that never carried a token.
			 *
			 * The "a form was rendered" fact is an option, not a 24-hour
			 * transient. If the per-product record expired while a cached
			 * page kept serving the protected form, the durable option still
			 * forces a refusal; the transient is only a mirror for sites
			 * upgrading from a release that wrote no option.
			 */
			if ( ! get_option( self::POLICY_SEEN_KEY ) && ! get_transient( self::POLICY_SEEN_KEY ) ) {
				return array(
					'require_login'  => false,
					'require_photos' => false,
				);
			}

			return new WP_Error( 'tillapr_policy_missing' );
		}

		if ( ! is_array( $records ) ) {
			return new WP_Error( 'tillapr_policy_unreadable' );
		}

		$require_login  = false;
		$require_photos = false;

		foreach ( $records as $record ) {
			if ( ! is_array( $record ) ) {
				return new WP_Error( 'tillapr_policy_unreadable' );
			}

			if ( isset( $record['product_id'] ) && (int) $record['product_id'] !== (int) $product_id ) {
				continue;
			}

			$require_login  = $require_login || ! empty( $record['require_login'] );
			$require_photos = $require_photos || ! empty( $record['require_photos'] );
		}

		return array(
			'require_login'  => $require_login,
			'require_photos' => $require_photos,
		);
	}

	/**
	 * Delete attachments created during the current request.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return void
	 */
	private static function delete_attachments( $ids ) {
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;

			if ( $id > 0 ) {
				wp_delete_attachment( $id, true );
			}
		}
	}

	/**
	 * Store the submitted photos and return their attachment IDs.
	 *
	 * @param int        $product_id Product the review belongs to.
	 * @param string     $email      Sanitised author email, used for the per-email lock.
	 * @param array|null $files  Posted `tillapr_photos` file array, read once by handle().
	 * @return int[]|WP_Error Attachment IDs, or a WP_Error whose code is one of
	 *                        the redirect reasons.
	 */
	private static function upload_photos( $product_id, $email, $files = null ) {
		if ( ! is_array( $files ) || empty( $files['name'] ) || ! is_array( $files['name'] ) ) {
			return array();
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$ids         = array();
		$count       = count( $files['name'] );
		$max         = self::max_photos();
		$lock_opened = false;

		for ( $index = 0; $index < $count && $index < $max; $index++ ) {
			$error = isset( $files['error'][ $index ] ) ? (int) $files['error'][ $index ] : UPLOAD_ERR_NO_FILE;

			if ( UPLOAD_ERR_NO_FILE === $error ) {
				continue;
			}

			if ( UPLOAD_ERR_OK !== $error ) {
				self::delete_attachments( $ids );

				return new WP_Error( 'photo_size' );
			}

			$size = isset( $files['size'][ $index ] ) ? (int) $files['size'][ $index ] : 0;

			if ( $size <= 0 || $size > self::max_file_size() ) {
				self::delete_attachments( $ids );

				return new WP_Error( 'photo_size' );
			}

			$single = array(
				'name'     => isset( $files['name'][ $index ] ) ? sanitize_file_name( (string) $files['name'][ $index ] ) : '',
				'type'     => isset( $files['type'][ $index ] ) ? sanitize_mime_type( (string) $files['type'][ $index ] ) : '',
				'tmp_name' => isset( $files['tmp_name'][ $index ] ) ? (string) $files['tmp_name'][ $index ] : '',
				'error'    => $error,
				'size'     => $size,
			);

			$check = wp_check_filetype_and_ext( $single['tmp_name'], $single['name'], self::allowed_mimes() );

			if ( empty( $check['type'] ) || ! in_array( $check['type'], self::allowed_mimes(), true ) ) {
				self::delete_attachments( $ids );

				return new WP_Error( 'photo_type' );
			}

			/*
			 * Claim the submission slots before the first byte is written.
			 * A request that reaches the media library and is then refused
			 * must not be immediately repeatable. The claim is atomic, so two
			 * concurrent requests cannot both pass the same empty lock. A
			 * request refused by the cheap checks above never starts it.
			 */
			if ( ! $lock_opened ) {
				if ( ! self::acquire_submission_window( $product_id, $email, $files ) ) {
					self::delete_attachments( $ids );

					return new WP_Error( 'rate' );
				}

				$lock_opened = true;
			}

			$_FILES['tillapr_photo_single'] = $single;

			$attachment_id = media_handle_upload(
				'tillapr_photo_single',
				$product_id,
				array( 'post_title' => sanitize_text_field( pathinfo( $single['name'], PATHINFO_FILENAME ) ) ),
				array(
					'test_form' => false,
					'mimes'     => self::allowed_mimes(),
				)
			);

			unset( $_FILES['tillapr_photo_single'] );

			if ( is_wp_error( $attachment_id ) ) {
				// A later file failed: remove everything this request stored.
				self::delete_attachments( $ids );

				return new WP_Error( 'photo_type' );
			}

			$attachment_id = (int) $attachment_id;

			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( get_the_title( $product_id ) ) );

			$ids[] = $attachment_id;
		}

		return $ids;
	}

	/**
	 * Redirect back to the form with a status code and stop.
	 *
	 * @param string $return_url Validated return URL.
	 * @param string $status   "submitted" or "error".
	 * @param string $reason   Optional error reason code.
	 * @return void
	 */
	private static function redirect( $return_url, $status, $reason = '' ) {
		$args = array( 'tillapr_review' => sanitize_key( $status ) );

		if ( self::$redirect_product_id > 0 ) {
			$args['tillapr_product'] = (int) self::$redirect_product_id;
		}

		/*
		 * A request that leaves through a refusal has written no review, so
		 * the product burst lock it may hold is released. A success keeps the
		 * lock for its full window, which is what bounds a burst of distinct
		 * guests on one product.
		 */
		if ( 'error' === $status ) {
			self::release_product_claim();
		} else {
			self::$claimed_product_id = 0;
		}

		/*
		 * A refused submission hands its typed values back through a one-time
		 * token. Only an error carries a draft: a success must not leave a
		 * filled form behind for the visitor to submit again.
		 */
		$draft_token = '';
		$had_draft   = false;

		if ( 'error' === $status && ! empty( self::$pending_draft ) ) {
			$had_draft           = self::draft_has_values( self::$pending_draft );
			$draft_token         = self::store_draft( self::$pending_draft );
			self::$pending_draft = array();
		}

		/*
		 * Drafts are stored only for refusals that come after a valid nonce
		 * (pending_draft is cleared at the top of handle() and filled after
		 * verification); a failed nonce stores nothing and gets the
		 * expired_reload reason.
		 *
		 * The expired reason is resolved by what the visitor actually got
		 * back, not by the branch that refused them. A stored draft means the
		 * page below is prefilled and resubmission is the recovery; a refusal
		 * that had values but could not store them must say so rather than
		 * promise a reload that cannot restore them; only a refusal with
		 * nothing typed keeps the reload instruction.
		 */
		if ( 'error' === $status && in_array( $reason, array( 'expired', 'expired_no_draft', 'expired_reload' ), true ) ) {
			if ( '' !== $draft_token ) {
				$reason = 'expired';
			} elseif ( $had_draft || 'expired_no_draft' === $reason ) {
				$reason = 'expired_no_draft';
			} else {
				$reason = 'expired_reload';
			}
		}

		if ( '' !== $reason ) {
			$args['tillapr_reason'] = sanitize_key( $reason );
		}

		if ( '' !== $draft_token ) {
			$args[ self::DRAFT_FIELD ] = $draft_token;
		}

		/*
		 * The stale-nonce path's draft-write claim is intentionally not
		 * released here. It bounds one recovered draft per source per
		 * VISITOR_WINDOW, and it uses its own key so it never becomes the
		 * visitor's submission cooldown or blocks the recovered form.
		 */

		wp_safe_redirect( add_query_arg( $args, $return_url ) );
		exit;
	}
}
