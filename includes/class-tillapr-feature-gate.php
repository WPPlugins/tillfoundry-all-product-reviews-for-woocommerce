<?php
/**
 * Feature policy for All Product Reviews.
 *
 * The free build is the whole plugin: every design, block, filter, the photo
 * lightbox, the admin moderation screen and native review-photo submission
 * work without a licence key, so there is no paid capability to unlock. Photo
 * collection through the `all-reviews/photo-submission` block is enabled by
 * default in the free build. This class records that policy in one place that
 * code and tests can query.
 *
 * Two questions are deliberately separate. `can()` answers availability: the
 * free build enables photo collection itself, and a site or extension may
 * still turn a capability on or off through the `tillapr_feature_can` filter.
 * `is_for_sale()` answers whether THIS build offers a capability as a paid
 * tier, and only that question may back a paywall or upgrade prompt. Photo
 * submission is free here and never for sale, so the two answers stay
 * independent by design.
 *
 * @package All_Product_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Answers whether this build owns a named capability.
 */
final class TILLAPR_Feature_Gate {

	/**
	 * Native photo and video capture capability.
	 *
	 * Native capture stays unavailable: the free build collects photos through
	 * the separate `photo_review_submission` capability and the Photo Review Form
	 * block, while this key covers a product-page capture integration. A
	 * compatible extension can still enable it through `tillapr_feature_can`;
	 * this product does not sell or unlock that capability. Display-only
	 * integrations continue to render media attached through the `reviews-images`
	 * comment meta.
	 *
	 * Returning false by default is an availability policy, not a licence check;
	 * no upgrade prompt is shown because the plugin is not withholding a feature
	 * for sale.
	 *
	 * @var string
	 */
	const NATIVE_MEDIA_CAPTURE = 'native_media_capture';

	/**
	 * Photo review collection, shipped as the `all-reviews/photo-submission`
	 * block in 1.25.0 and enabled for free in 1.26.0.
	 *
	 * The block, its upload handler and its storage code exist in this build and
	 * collect reviews out of the box: there is no paid tier, so the capability
	 * is open by default. It is still answered through `can()`, so a site or
	 * extension can close collection with the documented `tillapr_feature_can`
	 * filter. The capability is never offered for sale.
	 *
	 * @var string
	 */
	const PHOTO_REVIEW_SUBMISSION = 'photo_review_submission';

	/**
	 * Capabilities owned by this build, and whether each is available.
	 *
	 * A capability must be registered here and its availability must come from
	 * the gate. Photo-review collection is a free, default-on capability, so it
	 * is enabled here; native capture stays off unless an extension turns it on.
	 *
	 * @return array<string, bool>
	 */
	public static function capabilities() {
		return array(
			self::NATIVE_MEDIA_CAPTURE    => false,
			self::PHOTO_REVIEW_SUBMISSION => true,
		);
	}

	/**
	 * Capabilities this build never offers for sale, whatever else happens.
	 *
	 * Both native media capture and photo-review submission are excluded. Photo
	 * submission is free and on by default, and a site may still toggle it
	 * through `tillapr_feature_can`, but availability is not permission for this
	 * product to sell that capability. This denylist is authoritative even if a
	 * sale-registration filter changes.
	 *
	 * @return string[]
	 */
	public static function excluded_from_sale() {
		return array( self::NATIVE_MEDIA_CAPTURE, self::PHOTO_REVIEW_SUBMISSION );
	}

	/**
	 * Capabilities this build is allowed to sell as a paid tier.
	 *
	 * Empty by product decision. This product sells no paid capabilities and
	 * does not sell or unlock native photo submission. Anything that is later
	 * sold must appear here and be gated through `can()`; today nothing is.
	 *
	 * The list is filterable so a compatible extension can register a capability
	 * it genuinely sells, but `native_media_capture` is removed unconditionally
	 * after the filter runs. Native photo submission is not exposed as a paid
	 * capability by this product.
	 *
	 * @return string[]
	 */
	public static function sold_capabilities() {
		/**
		 * Filters the capability keys this build is allowed to sell.
		 *
		 * @param string[] $sold Sold capability keys. Default empty.
		 */
		$sold = apply_filters( 'tillapr_sold_capabilities', array() );
		$sold = is_array( $sold ) ? array_map( 'sanitize_key', $sold ) : array();

		// Native media capture and review-photo submission are never paid
		// capabilities in this product, even if a filter tries to register them.
		return array_values( array_diff( $sold, self::excluded_from_sale() ) );
	}

	/**
	 * Whether a named capability is offered for sale by this build.
	 *
	 * This is the single question a paywall, trial or upgrade screen should ask
	 * before it offers anything: a feature that is not in `sold_capabilities()`
	 * must never be dangled, because the plugin is not withholding it for sale.
	 * `native_media_capture` and `photo_review_submission` are therefore always
	 * false, including after the `tillapr_sold_capabilities` filter has run.
	 *
	 * @param string $feature Capability key.
	 * @return bool
	 */
	public static function is_for_sale( $feature ) {
		$feature = is_string( $feature ) ? sanitize_key( $feature ) : '';

		return in_array( $feature, self::sold_capabilities(), true );
	}

	/**
	 * Whether a named capability is available.
	 *
	 * Unknown capabilities default to false, so a typo can never accidentally
	 * turn one on.
	 *
	 * @param string $feature Capability key.
	 * @return bool
	 */
	public static function can( $feature ) {
		$feature = is_string( $feature ) ? sanitize_key( $feature ) : '';
		$caps    = self::capabilities();

		$can = array_key_exists( $feature, $caps ) ? (bool) $caps[ $feature ] : false;

		/**
		 * Filters whether the plugin owns a capability.
		 *
		 * A collection add-on may turn on a capability it implements, but this
		 * plugin never grants one by default.
		 *
		 * @param bool   $can     Whether the capability is available.
		 * @param string $feature Capability key.
		 */
		return (bool) apply_filters( 'tillapr_feature_can', $can, $feature );
	}
}
