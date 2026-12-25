<?php
/**
 * Comments.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$post_id = (int) get_the_ID();
if ( ! $post_id || post_password_required( $post_id ) || ( ! comments_open( $post_id ) && ! get_comments_number( $post_id ) ) ) {
	return;
}
$list = (string) wp_list_comments(
	array(
		'echo'  => false,
		'style' => 'ol',
	),
	get_comments(
		array(
			'post_id' => $post_id,
			'status'  => 'approve',
			'order'   => 'ASC',
			'number'  => 500,
		)
	)
);
ob_start();
comment_form( array(), $post_id );
$form = (string) ob_get_clean();
echo '<div' . $el->attrs() . '>' . ( '' === $list ? '' : '<ol>' . $list . '</ol>' ) . $form . '</div>';
