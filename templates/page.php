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
