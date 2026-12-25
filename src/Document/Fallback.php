<?php
/**
 * The plain HTML that stays readable without the plugin.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Document;

use WPOpenBuilder\Elements\Renderer;

/**
 * Draws an element with the same template as the site and keeps only the content.
 */
final class Fallback {

	private const SLOT = '%%wob-children%%';

	/**
	 * Fallback of one element around the content of its children.
	 *
	 * @param array  $node     Node.
	 * @param string $children Children, already written as blocks.
	 * @return string
	 */
	public static function wrap( array $node, string $children ): string {
		$html = Renderer::fallback( $node, '' === $children ? '' : self::SLOT );
		$html = self::clean( $html );
		if ( '' === $children ) {
			return $html;
		}
		if ( ! str_contains( $html, self::SLOT ) ) {
			return $html . $children;
		}
		// Some elements, such as tabs, draw their children one by one: all of them go where the first one was.
		list( $before, $after ) = explode( self::SLOT, $html, 2 );
		return $before . "\n" . $children . "\n" . ltrim( str_replace( self::SLOT, '', $after ) );
	}

	/**
	 * Keeps the tags that carry content and the attributes they need.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function clean( string $html ): string {
		$with = static fn( string $attrs ): array => array_fill_keys( explode( ' ', $attrs ), true );
		$tags = array(
			'a'      => $with( 'href target rel' ),
			'img'    => $with( 'src alt width height' ),
			'video'  => $with( 'src poster controls width height' ),
			'audio'  => $with( 'src controls' ),
			'source' => $with( 'src type' ),
			'ol'     => $with( 'start' ),
			'td'     => $with( 'colspan rowspan' ),
			'th'     => $with( 'colspan rowspan scope' ),
			'time'   => $with( 'datetime' ),
		);
		foreach ( explode( ' ', 'h1 h2 h3 h4 h5 h6 p div section article header footer main aside nav ul li dl dt dd blockquote figure figcaption cite details summary table thead tbody tfoot tr caption strong b em i u s small sub sup mark code pre br hr' ) as $tag ) {
			$tags[ $tag ] = array();
		}
		$html = wp_kses( $html, $tags );
		// A block comment written as text must never become a real one.
		return trim( (string) preg_replace( '/\s*\n\s*/', "\n", str_replace( '<!--', '&lt;!--', $html ) ) );
	}
}
