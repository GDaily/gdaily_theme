<?php
/**
 * If the current post is protected by a password and
 * the visitor has not yet entered the password we will
 * return early without loading the comments.
 */
if ( post_password_required() ) {
	return;
}
$gdaily_native_comments = function_exists('GDaily\Comments\render_comment');
?>

<div id="comments" class="comments-area my-8<?php echo $gdaily_native_comments ? ' gdaily-comments' : ''; ?>">

	<?php
	if ($gdaily_native_comments) {
		comment_form([
			'title_reply' => '',
			'title_reply_to' => '回覆 %s',
			'cancel_reply_link' => '取消回覆',
			'label_submit' => '送出留言',
		]);
	} else {
		comment_form([
			'class_submit'  => 'bg-primary text-white cursor-pointer rounded font-bold py-2 px-4',
			'comment_field' => '<textarea id="comment" name="comment" class="bg-gray-200 w-full py-2 px-3" aria-required="true"></textarea>',
		]);
	}
	?>


	<?php if ( have_comments() ) : ?>


		<ol class="comment-list">
			<?php
				$args = [
					'style'       => 'ol',
					'short_ping'  => true,
					'avatar_size' => 56,
				];
				if ($gdaily_native_comments) {
					$args['format'] = 'html5';
					$args['callback'] = 'GDaily\Comments\render_comment';
				}
				wp_list_comments($args);
			?>
		</ol>

	<?php endif; ?>

	<?php if ( get_comment_pages_count() > 1 && get_option( 'page_comments' ) ) : ?>

		<nav class="comment-navigation" id="comment-nav-above">

			<h1 class="screen-reader-text"><?php esc_html_e( 'Comment navigation', 'tailpress' ); ?></h1>

			<?php if ( get_previous_comments_link() ) { ?>
					<div class="nav-previous">
						<?php previous_comments_link( __( '&larr; Older Comments', 'tailpress' ) ); ?>
					</div>
			<?php } ?>

			<?php if ( get_next_comments_link() ) { ?>
				<div class="nav-next">
					<?php next_comments_link( __( 'Newer Comments &rarr;', 'tailpress' ) ); ?>
				</div>
			<?php } ?>

		</nav><!-- #comment-nav-above -->

	<?php endif; ?>

	<?php if ( ! comments_open() && get_comments_number() && post_type_supports( get_post_type(), 'comments' ) ) : ?>
		<p class="no-comments"><?php esc_html_e( 'Comments are closed.', 'tailpress' ); ?></p>
	<?php endif; ?>


</div>
