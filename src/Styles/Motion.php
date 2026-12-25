<?php
/**
 * Entrance animations and scroll effects, without JavaScript.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Styles;

/**
 * Uses scroll-driven animations. A browser without them shows the element still, which is a correct result.
 */
final class Motion {

	/** Starting point of each entrance. */
	public const ENTRANCES = array(
		'fade'       => 'opacity:0',
		'fade-up'    => 'opacity:0;translate:0 40px',
		'fade-down'  => 'opacity:0;translate:0 -40px',
		'fade-left'  => 'opacity:0;translate:-40px 0',
		'fade-right' => 'opacity:0;translate:40px 0',
		'zoom-in'    => 'opacity:0;scale:.85',
		'zoom-out'   => 'opacity:0;scale:1.15',
		'flip'       => 'opacity:0;transform:perspective(600px) rotateX(35deg)',
		'blur'       => 'opacity:0;filter:blur(12px)',
	);

	/**
	 * CSS of an element, or an empty string.
	 *
	 * @param string $selector Selector.
	 * @param array  $attrs    Attributes.
	 */
	public static function css( string $selector, array $attrs ): string {
		$names  = array();
		$ranges = array();
		$css    = '';
		// The name comes from the selector, so two documents on one page do not share keyframes.
		$key = (string) preg_replace( '/[^a-z0-9_-]/i', '', $selector );

		$entrance = $attrs['animation']['name'] ?? '';
		if ( isset( self::ENTRANCES[ $entrance ] ) ) {
			$css     .= "@keyframes {$key}-in{from{" . self::ENTRANCES[ $entrance ] . '}}';
			$names[]  = $key . '-in';
			$delay    = min( 60, max( 0, (int) ( $attrs['animation']['delay'] ?? 0 ) ) );
			$ranges[] = "entry {$delay}% cover " . min( 90, $delay + 30 ) . '%';
		}

		$effects = $attrs['effects'] ?? array();
		$from    = array();
		$to      = array();
		if ( ! empty( $effects['parallax'] ) ) {
			$move   = min( 400, max( -400, (int) $effects['parallax'] ) );
			$from[] = "translate:0 {$move}px";
			$to[]   = 'translate:0 ' . ( -$move ) . 'px';
		}
		if ( ! empty( $effects['rotate'] ) ) {
			$turn   = min( 360, max( -360, (int) $effects['rotate'] ) );
			$from[] = 'rotate:' . ( -$turn ) . 'deg';
			$to[]   = "rotate:{$turn}deg";
		}
		if ( ! empty( $effects['scale'] ) ) {
			$size   = min( 300, max( 10, (int) $effects['scale'] ) ) / 100;
			$from[] = "scale:$size";
			$to[]   = 'scale:1';
		}
		if ( ! empty( $effects['fade'] ) ) {
			$from[] = 'opacity:.1';
			$to[]   = 'opacity:1';
		}
		if ( $from ) {
			$css     .= "@keyframes {$key}-scroll{from{" . implode( ';', $from ) . '}to{' . implode( ';', $to ) . '}}';
			$names[]  = $key . '-scroll';
			$ranges[] = 'cover 0% cover 100%';
		}

		if ( ! $names ) {
			return '';
		}
		$each = static fn( string $value ): string => implode( ',', array_fill( 0, count( $names ), $value ) );
		return '@supports (animation-timeline:view()){' . $css . $selector
			. '{animation:' . implode( ',', array_map( static fn( string $name ): string => "$name linear both", $names ) )
			. ';animation-timeline:' . $each( 'view()' ) . ';animation-range:' . implode( ',', $ranges ) . '}}';
	}
}
