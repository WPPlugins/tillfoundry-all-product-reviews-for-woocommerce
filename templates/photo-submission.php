<?php
/**
 * Photo review submission template.
 *
 * Rendered by TILLAPR_Photo_Submission::render(). Every value is escaped at the
 * point of output; the form posts multipart data to admin-post.php and carries
 * the handler nonce.
 *
 * @package All_Product_Reviews
 *
 * @var array $args {
 *     @type int         $tillapr_product_id     Product the review belongs to.
 *     @type string      $tillapr_product_name   Product title.
 *     @type string      $title          Optional form heading.
 *     @type string      $tillapr_intro          Optional intro copy.
 *     @type string      $tillapr_submit_label   Optional submit button label.
 *     @type bool        $tillapr_show_rating    Whether the star field is shown.
 *     @type bool        $tillapr_require_photos Whether at least one photo is required.
 *     @type int         $tillapr_max_photos     Maximum photos accepted.
 *     @type bool        $tillapr_require_login  Whether guests must sign in.
 *     @type bool        $tillapr_logged_in      Whether the visitor is signed in.
 *     @type array|null  $tillapr_message        Success or error message.
 *     @type string      $tillapr_policy_token   Signed server-side form policy, if any.
 *     @type bool        $tillapr_is_preview     Whether this is an editor preview render.
 *     @type array       $tillapr_draft          Typed values kept after a refusal.
 *     @type string      $tillapr_id_suffix      Per-instance suffix for field ids, e.g. "-2".
 * }
 */

defined( 'ABSPATH' ) || exit;

$tillapr_args = isset( $args ) && is_array( $args ) ? $args : array();

$tillapr_product_id     = isset( $tillapr_args['product_id'] ) ? (int) $tillapr_args['product_id'] : 0;
$tillapr_product_name   = isset( $tillapr_args['product_name'] ) ? (string) $tillapr_args['product_name'] : '';
$tillapr_form_title     = isset( $tillapr_args['title'] ) && '' !== $tillapr_args['title'] ? (string) $tillapr_args['title'] : __( 'Write a review', 'tillfoundry-all-product-reviews-for-woocommerce' );
$tillapr_intro          = isset( $tillapr_args['intro'] ) ? (string) $tillapr_args['intro'] : '';
$tillapr_submit_label   = isset( $tillapr_args['submit_label'] ) && '' !== $tillapr_args['submit_label'] ? (string) $tillapr_args['submit_label'] : __( 'Submit review', 'tillfoundry-all-product-reviews-for-woocommerce' );
$tillapr_show_rating    = ! empty( $tillapr_args['show_rating'] );
$tillapr_require_photos = ! empty( $tillapr_args['require_photos'] );
$tillapr_max_photos     = isset( $tillapr_args['max_photos'] ) ? max( 1, (int) $tillapr_args['max_photos'] ) : 4;
$tillapr_require_login  = ! empty( $tillapr_args['require_login'] );
$tillapr_logged_in      = ! empty( $tillapr_args['logged_in'] );
$tillapr_message        = isset( $tillapr_args['message'] ) && is_array( $tillapr_args['message'] ) ? $tillapr_args['message'] : null;
$tillapr_policy_token   = isset( $tillapr_args['policy_token'] ) ? (string) $tillapr_args['policy_token'] : '';
$tillapr_is_preview     = ! empty( $tillapr_args['is_preview'] );
$tillapr_id_suffix      = isset( $tillapr_args['id_suffix'] ) ? (string) $tillapr_args['id_suffix'] : '';
$tillapr_draft          = isset( $tillapr_args['draft'] ) && is_array( $tillapr_args['draft'] ) ? $tillapr_args['draft'] : array();
$tillapr_draft_author   = isset( $tillapr_draft['author'] ) ? (string) $tillapr_draft['author'] : '';
$tillapr_draft_email    = isset( $tillapr_draft['email'] ) ? (string) $tillapr_draft['email'] : '';
$tillapr_draft_content  = isset( $tillapr_draft['content'] ) ? (string) $tillapr_draft['content'] : '';
$tillapr_draft_rating   = isset( $tillapr_draft['rating'] ) ? (int) $tillapr_draft['rating'] : 0;
$tillapr_is_submitted   = $tillapr_message && isset( $tillapr_message['status'] ) && 'submitted' === $tillapr_message['status'];

/*
 * A preview is rendered for an editor but is not a form a visitor can submit:
 * no policy was recorded for it, so leaving the submit enabled would only lead
 * to the handler's "reload the page" refusal, which a preview cannot satisfy.
 * Explain that to editors and disable the control.
 */
$tillapr_show_preview_notice = $tillapr_is_preview && current_user_can( 'edit_posts' );

/*
 * Two forms can share one page, so every id is suffixed per instance and every
 * label/aria-describedby reference uses the same suffix. The first form keeps
 * the plain ids so existing themes and tests are unaffected.
 */
$tillapr_field_id = static function ( $base ) use ( $tillapr_id_suffix ) {
	return $base . $tillapr_id_suffix;
};

if ( $tillapr_require_login && ! $tillapr_logged_in ) :
	?>
	<div class="awr-submission awr-submission--login">
		<p class="awr-submission__notice">
			<?php
			printf(
				/* translators: %s: login URL. */
				wp_kses_post( __( 'Please <a href="%s">sign in</a> to write a review.', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				esc_url( wp_login_url( TILLAPR_Shortcode::current_url() ) )
			);
			?>
		</p>
	</div>
	<?php
	return;
endif;
?>
<div class="awr-submission" data-awr-submission-product="<?php echo esc_attr( (string) $tillapr_product_id ); ?>">
	<?php if ( $tillapr_show_preview_notice ) : ?>
		<p class="awr-submission__notice awr-submission__notice--preview" role="note">
			<?php esc_html_e( 'Preview — form submissions are disabled in this preview.', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?>
		</p>
	<?php endif; ?>

	<?php if ( $tillapr_message ) : ?>
		<p class="awr-submission__message awr-submission__message--<?php echo esc_attr( 'success' === $tillapr_message['type'] ? 'success' : 'error' ); ?>" role="<?php echo esc_attr( 'success' === $tillapr_message['type'] ? 'status' : 'alert' ); ?>">
			<?php echo esc_html( (string) $tillapr_message['text'] ); ?>
		</p>
	<?php endif; ?>

	<?php
	/*
	 * The confirmation is the single role="status" message above, which already
	 * says the review was received and that the page can be closed. Printing a
	 * second notice-coloured paragraph here repeated the same fact and read as
	 * two separate events.
	 */
	?>
	<?php if ( ! $tillapr_is_submitted ) : ?>
	<form class="awr-submission__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="<?php echo esc_attr( TILLAPR_Photo_Submission::ACTION ); ?>" />
		<input type="hidden" name="tillapr_product_id" value="<?php echo esc_attr( (string) $tillapr_product_id ); ?>" />
		<input type="hidden" name="tillapr_return" value="<?php echo esc_url( TILLAPR_Shortcode::current_url() ); ?>" />
		<input type="hidden" name="tillapr_require_photos" value="<?php echo esc_attr( $tillapr_require_photos ? '1' : '' ); ?>" />
		<?php if ( '' !== $tillapr_policy_token ) : ?>
			<input type="hidden" name="<?php echo esc_attr( TILLAPR_Photo_Submission::POLICY_FIELD ); ?>" value="<?php echo esc_attr( $tillapr_policy_token ); ?>" />
		<?php endif; ?>
		<?php wp_nonce_field( TILLAPR_Photo_Submission::NONCE, 'tillapr_nonce' ); ?>

		<p class="awr-submission__hp" aria-hidden="true">
			<label for="<?php echo esc_attr( $tillapr_field_id( 'tillapr-website' ) ); ?>"><?php esc_html_e( 'Website', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $tillapr_field_id( 'tillapr-website' ) ); ?>" name="tillapr_website" value="" tabindex="-1" autocomplete="off" />
		</p>

		<h3 class="awr-submission__title"><?php echo esc_html( $tillapr_form_title ); ?></h3>

		<?php if ( '' !== $tillapr_intro ) : ?>
			<p class="awr-submission__intro"><?php echo wp_kses_post( $tillapr_intro ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $tillapr_product_name ) : ?>
			<p class="awr-submission__product">
				<?php
				printf(
					/* translators: %s: product name. */
					esc_html__( 'Reviewing: %s', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					esc_html( $tillapr_product_name )
				);
				?>
			</p>
		<?php endif; ?>

		<?php if ( ! $tillapr_logged_in ) : ?>
			<p class="awr-submission__field">
				<label for="<?php echo esc_attr( $tillapr_field_id( 'tillapr-author' ) ); ?>"><?php esc_html_e( 'Your name', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?> <span class="required">*</span></label>
				<input type="text" id="<?php echo esc_attr( $tillapr_field_id( 'tillapr-author' ) ); ?>" name="tillapr_author" value="<?php echo esc_attr( $tillapr_draft_author ); ?>" required="required" autocomplete="name" />
			</p>
			<p class="awr-submission__field">
				<label for="<?php echo esc_attr( $tillapr_field_id( 'tillapr-email' ) ); ?>"><?php esc_html_e( 'Your email', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?> <span class="required">*</span></label>
				<input type="email" id="<?php echo esc_attr( $tillapr_field_id( 'tillapr-email' ) ); ?>" name="tillapr_email" value="<?php echo esc_attr( $tillapr_draft_email ); ?>" required="required" autocomplete="email" />
			</p>
		<?php endif; ?>

		<?php if ( $tillapr_show_rating ) : ?>
			<fieldset class="awr-submission__rating">
				<legend><?php esc_html_e( 'Your rating', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?></legend>
				<?php for ( $tillapr_star = 5; $tillapr_star >= 1; $tillapr_star-- ) : ?>
					<label class="awr-submission__star">
						<input type="radio" name="tillapr_rating" value="<?php echo esc_attr( (string) $tillapr_star ); ?>" <?php checked( $tillapr_draft_rating, $tillapr_star ); ?> />
						<span><?php echo esc_html( sprintf( /* translators: %d: number of stars. */ _n( '%d star', '%d stars', $tillapr_star, 'tillfoundry-all-product-reviews-for-woocommerce' ), $tillapr_star ) ); ?></span>
					</label>
				<?php endfor; ?>
			</fieldset>
		<?php endif; ?>

		<p class="awr-submission__field">
			<label for="<?php echo esc_attr( $tillapr_field_id( 'tillapr-content' ) ); ?>"><?php esc_html_e( 'Your review', 'tillfoundry-all-product-reviews-for-woocommerce' ); ?> <span class="required">*</span></label>
			<textarea id="<?php echo esc_attr( $tillapr_field_id( 'tillapr-content' ) ); ?>" name="tillapr_content" rows="6" required="required"><?php echo esc_textarea( $tillapr_draft_content ); ?></textarea>
		</p>

		<p class="awr-submission__field">
			<label for="<?php echo esc_attr( $tillapr_field_id( 'tillapr-photos' ) ); ?>">
				<?php
				if ( $tillapr_require_photos ) {
					esc_html_e( 'Photos', 'tillfoundry-all-product-reviews-for-woocommerce' );
					echo ' <span class="required">*</span>';
				} else {
					esc_html_e( 'Photos (optional)', 'tillfoundry-all-product-reviews-for-woocommerce' );
				}
				?>
			</label>
			<input
				type="file"
				id="<?php echo esc_attr( $tillapr_field_id( 'tillapr-photos' ) ); ?>"
				name="tillapr_photos[]"
				accept="image/jpeg,image/png,image/gif,image/webp"
				multiple="multiple"
				data-max="<?php echo esc_attr( (string) $tillapr_max_photos ); ?>"
				data-max-size="<?php echo esc_attr( (string) TILLAPR_Photo_Submission::max_file_size() ); ?>"
				aria-describedby="<?php echo esc_attr( $tillapr_field_id( 'tillapr-photos-hint' ) . ' ' . $tillapr_field_id( 'tillapr-photos-files' ) ); ?>"
				<?php if ( $tillapr_require_photos ) : ?>
					required="required" aria-required="true"
				<?php endif; ?>
			/>
			<span class="awr-submission__hint" id="<?php echo esc_attr( $tillapr_field_id( 'tillapr-photos-hint' ) ); ?>">
				<?php
				printf(
					/* translators: 1: maximum number of photos, 2: maximum size of one photo, e.g. "5 MB". */
					esc_html__( 'Up to %1$d photos, JPEG, PNG, GIF or WebP, up to %2$s each.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					(int) $tillapr_max_photos,
					esc_html( size_format( TILLAPR_Photo_Submission::max_file_size() ) )
				);

				if ( $tillapr_require_photos ) {
					echo ' ';
					esc_html_e( 'At least one photo is required.', 'tillfoundry-all-product-reviews-for-woocommerce' );
				}
				?>
			</span>
			<span class="awr-submission__files" id="<?php echo esc_attr( $tillapr_field_id( 'tillapr-photos-files' ) ); ?>" aria-live="polite"></span>
		</p>

		<p class="awr-submission__actions">
			<button
				type="submit"
				class="<?php echo esc_attr( $tillapr_is_preview ? 'awr-submission__submit awr-submission__submit--preview' : 'awr-submission__submit' ); ?>"
				<?php if ( $tillapr_is_preview ) : ?>
					disabled="disabled" aria-disabled="true"
				<?php endif; ?>
			><?php echo esc_html( $tillapr_submit_label ); ?></button>
		</p>
	</form>
	<?php endif; ?>
</div>
