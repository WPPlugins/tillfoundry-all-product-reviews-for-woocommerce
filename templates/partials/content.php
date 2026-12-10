<?php
/**
 * Shared review text.
 *
 * @var array $args {
 *     @type WP_Comment $review      The review.
 *     @type string     $text        Explicit text to render instead.
 *     @type string     $extra_class Extra class for the wrapper.
 *     @type bool       $excerpt     Whether to trim the text.
 *     @type int        $words       Word count when trimming.
 * }
 * @package All_Product_Reviews
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included inside a method, so its variables are method-scoped, not globals; the sniff cannot see the include.

defined( 'ABSPATH' ) || exit;

$review  = isset( $args['review'] ) ? $args['review'] : null;
$excerpt = ! empty( $args['excerpt'] );
$words   = isset( $args['words'] ) ? (int) $args['words'] : 30;
$display = isset( $args['display'] ) ? $args['display'] : TILLAPR_Reviews::display_defaults();

if ( ! $review instanceof WP_Comment || 'yes' !== $display['show_content'] ) {
	return;
}

$text        = isset( $args['text'] ) ? (string) $args['text'] : '';
$extra_class = isset( $args['extra_class'] ) ? (string) $args['extra_class'] : '';
$source      = '' !== $text ? $text : $review->comment_content;
$content     = $excerpt ? wp_trim_words( $source, $words, '…' ) : $source;

if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
	return;
}
?>
<div class="awr-review__content<?php echo '' !== $extra_class ? ' ' . esc_attr( $extra_class ) : ''; ?>">
	<?php echo wp_kses( wpautop( wp_kses_post( $content ) ), tillapr_allowed_html() ); ?>
</div>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
