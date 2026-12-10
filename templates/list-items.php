<?php
/**
 * The list items. Shared by the initial render and the AJAX "load more".
 *
 * Each design has its own item template in `templates/items/` so the shared head,
 * photo strip and content block stay consistent.
 *
 * @var array $args {
 *     @type WP_Comment[] $reviews Reviews to render.
 *     @type array        $query   Current query arguments.
 *     @type array        $display  Display options.
 *     @type bool         $featured Whether the first item is the featured story.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$reviews = isset( $args['reviews'] ) ? $args['reviews'] : array();
$query   = isset( $args['query'] ) ? $args['query'] : array();
$display = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();

$layout = TILLAPR_Settings::sanitize_layout( isset( $display['layout'] ) ? $display['layout'] : 'list' );

// One cache prime for every attachment on the page instead of one per review.
tillapr_prime_review_image_caches( $reviews );

$featured = ! empty( $args['featured'] );
$reviews  = array_values( $reviews );

/*
 * The journal opens with one featured story. Pick the strongest real candidate:
 * a verified purchase that also has a photo, then a verified one, then the
 * newest.
 */
if ( $featured && in_array( $layout, array( 'journal', 'customer-stories' ), true ) && count( $reviews ) > 1 ) {
	$hero_index = 0;
	$best_score = -1;

	foreach ( $reviews as $index => $candidate ) {
		$score = ( tillapr_is_verified_review( $candidate ) ? 2 : 0 ) + ( tillapr_review_has_images( $candidate ) ? 1 : 0 );

		if ( $score > $best_score ) {
			$best_score = $score;
			$hero_index = $index;
		}
	}

	if ( $hero_index > 0 ) {
		$hero = $reviews[ $hero_index ];

		unset( $reviews[ $hero_index ] );
		array_unshift( $reviews, $hero );
		$reviews = array_values( $reviews );
	}
}

$tillapr_items = '';

foreach ( $reviews as $index => $review ) {
	// The journal opens with one featured story.
	$item_layout = $layout;
	$featured    = $featured && 'yes' === $display['show_featured'];

	if ( $featured && 0 === $index ) {
		if ( 'journal' === $layout ) {
			$item_layout = 'journal-featured';
		} elseif ( 'customer-stories' === $layout ) {
			$item_layout = 'customer-featured';
		}
	}

	$tillapr_items .= TILLAPR_Template::get_review(
		$item_layout,
		array(
			'review'  => $review,
			'query'   => $query,
			'display' => $display,
			'index'   => $index,
		)
	);
}

/*
 * The items are sanitised once by the caller that owns the response boundary:
 * TILLAPR_Ajax::load_more() for a load-more fragment and
 * TILLAPR_Shortcode::output() for the full shortcode/block document. Keeping a
 * wp_kses() pass here as well made the list parse its own markup twice.
 */
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitised once at the shortcode/AJAX output boundary.
echo $tillapr_items;

// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
