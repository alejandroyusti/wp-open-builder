<?php
/**
 * Video.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$url   = $a['url'];
$embed = '';
if ( preg_match( '#(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([\w-]{6,20})#', $url, $found ) ) {
	$embed = 'https://www.youtube-nocookie.com/embed/' . $found[1] . '?autoplay=1&rel=0';
} elseif ( preg_match( '#vimeo\.com/(?:video/)?(\d+)(?:/([a-f0-9]+))?#', $url, $found ) ) {
	$embed = 'https://player.vimeo.com/video/' . $found[1] . '?autoplay=1&dnt=1' . ( empty( $found[2] ) ? '' : '&h=' . $found[2] );
}
if ( '' === $url ) {
	return;
}
if ( '' === $embed ) {
	echo '<video' . $el->attrs(
		array(
			'src'         => $url,
			'poster'      => $a['poster']['url'] ?? null,
			'controls'    => $a['controls'],
			'autoplay'    => $a['autoplay'] && ! $el->editing(),
			'muted'       => $a['autoplay'],
			'loop'        => $a['loop'],
			'playsinline' => true,
			'preload'     => 'metadata',
			'aria-label'  => '' === $a['title'] ? null : $a['title'],
		)
	) . '></video>';
	return;
}
$el->script( 'embed' );
echo '<a' . $el->attrs(
	array(
		'href'           => $url,
		'data-wob-embed' => $embed,
		'aria-label'     => '' === $a['title'] ? __( 'Play the video', 'wp-open-builder' ) : $a['title'],
	)
) . '>' . $el->image( $a['poster'] ?? array(), array( 'alt' => '' ) ) . '<span class="wob-play">' . $el->icon( 'play' ) . '</span></a>';
