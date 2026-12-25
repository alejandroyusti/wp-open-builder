<?php
/**
 * A page with its own design, with or without the header and footer of the theme.
 *
 * @package WPOpenBuilder
 */

use WPOpenBuilder\Site\Templates;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput -- Everything was drawn and escaped by Element, Renderer or WordPress.
$drawn = Templates::$drawn;
if ( array_key_exists( 'header', $drawn ) && null === $drawn['header'] ) {
	// Themes open narrow boxes in their header.php. This frees the ones around the content, and not those that also hold the header.
	add_action(
		'wp_head',
		static fn() => print( '<style>body :has(#wob-main):not(:has(header:not(#wob-main header),[role=banner]:not(#wob-main *))){display:block!important;float:none!important;width:auto!important;max-width:none!important;margin:0!important;padding:0!important}</style>' ),
		100
	);
	get_header();
} else {
	Templates::open_page( static fn() => print( $drawn['header'] ?? '' ) );
}

echo '<main id="wob-main">' . $drawn['content'] . '</main>';

if ( array_key_exists( 'footer', $drawn ) && null === $drawn['footer'] ) {
	get_footer();
} else {
	echo $drawn['footer'] ?? '';
	wp_footer();
	echo '</body></html>';
}
