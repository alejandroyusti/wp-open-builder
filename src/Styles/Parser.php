<?php
/**
 * Reads a style sheet and says which rules reach each tag.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Styles;

use WPOpenBuilder\Settings;

/**
 * Covers the selectors that people and AI write in a page. What it does not understand is reported, never guessed.
 */
final class Parser {

	/**
	 * Rules in order. Each one has selector (parsed), state, bucket, weight and rules.
	 *
	 * @var array[]
	 */
	private array $rules = array();

	/**
	 * Custom properties declared on :root.
	 *
	 * @var array<string, string>
	 */
	private array $variables = array();

	/** Problems found. */
	public array $issues = array();

	/**
	 * Reads the CSS.
	 *
	 * @param string $css CSS.
	 */
	public function __construct( string $css ) {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$this->block( $css, 'base' );
		// Later rules win between equals, so the order is the last part of the weight.
		usort( $this->rules, static fn( array $a, array $b ): int => array( $a['weight'], $a['order'] ) <=> array( $b['weight'], $b['order'] ) );
	}

	/**
	 * Reads the rules of a block.
	 *
	 * @param string $css    CSS.
	 * @param string $bucket Where they apply: base, tablet, mobile, or min-<px>.
	 */
	private function block( string $css, string $bucket ): void {
		$at     = 0;
		$length = strlen( $css );
		while ( $at < $length ) {
			$open = strpos( $css, '{', $at );
			if ( false === $open ) {
				break;
			}
			$depth = 1;
			$close = $open + 1;
			while ( $close < $length && $depth ) {
				$depth += '{' === $css[ $close ] ? 1 : ( '}' === $css[ $close ] ? -1 : 0 );
				++$close;
			}
			// A statement such as @import has no block and ends with ";".
			$head = trim( substr( $css, $at, $open - $at ) );
			$body = substr( $css, $open + 1, $close - $open - 2 );
			$at   = $close;
			while ( preg_match( '/^@(import|charset|namespace|layer)[^;{]*;/i', $head, $statement ) ) {
				$this->issues[] = array(
					'code'   => 'css_not_supported',
					'detail' => $statement[0],
				);
				$head           = trim( substr( $head, strlen( $statement[0] ) ) );
			}
			if ( str_starts_with( $head, '@' ) ) {
				$this->at_rule( $head, $body );
				continue;
			}
			$this->rule( $head, $body, $bucket );
		}
	}

	/**
	 * Reads a rule that starts with "@".
	 *
	 * @param string $head Head.
	 * @param string $body Body.
	 */
	private function at_rule( string $head, string $body ): void {
		$points = Settings::get( 'breakpoints' );
		if ( preg_match( '/^@media/i', $head ) && ! preg_match( '/print|prefers|orientation|hover|pointer/i', $head ) && preg_match( '/(max|min)-width\s*:\s*([\d.]+)(px|em|rem)/i', $head, $found ) ) {
			$px = (float) $found[2] * ( 'px' === strtolower( $found[3] ) ? 1 : 16 );
			if ( 'min' === strtolower( $found[1] ) ) {
				// Written for phones first: small values also reach tablets, large ones only desktops.
				$this->block( $body, $px <= $points['mobile'] + 100 ? 'min-mobile' : 'min-tablet' );
			} else {
				$this->block( $body, $px <= $points['mobile'] + 60 ? 'mobile' : 'tablet' );
			}
			return;
		}
		if ( preg_match( '/^@(layer|supports|container)/i', $head ) ) {
			$this->block( $body, 'base' );
			return;
		}
		$this->issues[] = array(
			'code'   => 'css_not_supported',
			'detail' => substr( $head, 0, 100 ),
		);
	}

	/**
	 * Reads a normal rule.
	 *
	 * @param string $head   Selectors.
	 * @param string $body   Declarations.
	 * @param string $bucket Where it applies.
	 */
	private function rule( string $head, string $body, string $bucket ): void {
		$rules = self::declarations( $body );
		foreach ( self::split( $head, ',' ) as $selector ) {
			$selector = trim( $selector );
			if ( ':root' === $selector || 'html' === $selector ) {
				foreach ( $rules as $property => $value ) {
					if ( str_starts_with( $property, '--' ) ) {
						$this->variables[ $property ] = $value;
					}
				}
				continue;
			}
			$state = 'default';
			if ( preg_match( '/:(hover|focus|focus-visible|focus-within|active)$/', $selector, $found ) ) {
				$state    = str_starts_with( $found[1], 'focus' ) ? 'focus' : $found[1];
				$selector = substr( $selector, 0, -strlen( $found[0] ) );
			}
			$parsed = self::selector( $selector );
			if ( null === $parsed ) {
				$this->issues[] = array(
					'code'   => 'selector_not_supported',
					'detail' => substr( $selector, 0, 100 ),
				);
				continue;
			}
			$this->rules[] = array(
				'selector' => $parsed['parts'],
				'state'    => $state,
				'bucket'   => $bucket,
				'weight'   => $parsed['weight'],
				'order'    => count( $this->rules ),
				'rules'    => $rules,
			);
		}
	}

	/**
	 * Splits by a character, outside of parentheses, brackets and quotes.
	 *
	 * @param string $text Text.
	 * @param string $by   Character.
	 * @return string[]
	 */
	private static function split( string $text, string $by ): array {
		$out   = array( '' );
		$depth = 0;
		$quote = '';
		foreach ( str_split( $text ) as $char ) {
			if ( '' !== $quote ) {
				$quote = $char === $quote ? '' : $quote;
			} elseif ( '"' === $char || "'" === $char ) {
				$quote = $char;
			} elseif ( '(' === $char || '[' === $char ) {
				++$depth;
			} elseif ( ')' === $char || ']' === $char ) {
				--$depth;
			} elseif ( $char === $by && 0 === $depth ) {
				$out[] = '';
				continue;
			}
			$out[ count( $out ) - 1 ] .= $char;
		}
		return array_filter( $out, static fn( string $part ): bool => '' !== trim( $part ) );
	}

	/**
	 * Reads declarations, also those of a style attribute.
	 *
	 * @param string $body Declarations.
	 * @return array<string, string>
	 */
	public static function declarations( string $body ): array {
		$out = array();
		foreach ( self::split( $body, ';' ) as $declaration ) {
			[ $property, $value ] = array_pad( explode( ':', $declaration, 2 ), 2, '' );
			$property             = trim( $property );
			$property             = str_starts_with( $property, '--' ) ? $property : strtolower( $property );
			$value                = trim( (string) preg_replace( '/\s*!\s*important\s*$/i', '', trim( $value ) ) );
			if ( '' !== $property && '' !== $value ) {
				unset( $out[ $property ] );
				$out[ $property ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Reads a selector.
	 *
	 * @param string $selector Selector.
	 * @return array|null Parts from right to left, each with its link to the next one, and the weight.
	 */
	private static function selector( string $selector ): ?array {
		$selector = trim( (string) preg_replace( '/\s*([>+~])\s*/', '$1', (string) preg_replace( '/\s+/', ' ', $selector ) ) );
		if ( ! preg_match_all( '/([ >+~]?)((?:\*|[a-z][a-z0-9-]*)?(?:[.#][\w-]+|\[[\w-]+(?:[~|^$*]?=(?:"[^"]*"|\'[^\']*\'|[\w-]+))?\]|:(?:first-child|last-child|only-child|nth-child\([^)]*\)|first-of-type|last-of-type|not\([.#]?[\w-]+\)))*)/i', $selector, $found, PREG_SET_ORDER ) ) {
			return null;
		}
		$parts  = array();
		$read   = '';
		$weight = 0;
		foreach ( $found as $match ) {
			if ( '' === $match[0] ) {
				continue;
			}
			$read .= $match[0];
			if ( '' === $match[2] ) {
				return null;
			}
			preg_match_all( '/^(\*|[a-z][a-z0-9-]*)|\.([\w-]+)|#([\w-]+)|\[([\w-]+)(?:([~|^$*]?=)["\']?([^"\'\]]*)["\']?)?\]|:([\w-]+)(?:\(([^)]*)\))?/i', $match[2], $tests, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL );
			$weight += array_sum( array_map( static fn( array $test ): int => isset( $test[3] ) ? 100 : ( isset( $test[1] ) ? ( '*' === $test[1] ? 0 : 1 ) : 10 ), $tests ) );
			array_unshift(
				$parts,
				array(
					'link'  => '' === $match[1] ? ' ' : $match[1],
					'tests' => $tests,
				)
			);
		}
		return $read === $selector && $parts ? array(
			'parts'  => $parts,
			'weight' => $weight,
		) : null;
	}

	/**
	 * Styles that reach a tag, by device and state.
	 *
	 * @param array $tag Tag from Html::tree(), with its parent and siblings.
	 */
	public function styles_of( array $tag ): array {
		$found = array();
		foreach ( $this->rules as $rule ) {
			if ( self::matches( $rule['selector'], $tag ) ) {
				$found[ $rule['bucket'] ][ $rule['state'] ] = array_merge( $found[ $rule['bucket'] ][ $rule['state'] ] ?? array(), $rule['rules'] );
			}
		}
		foreach ( self::declarations( (string) ( $tag['attrs']['style'] ?? '' ) ) as $property => $value ) {
			$found['base']['default'][ $property ] = $value;
		}
		// Turns "from this size up" into "from this size down", which is how the builder stores it.
		foreach ( array(
			'min-mobile' => 'mobile',
			'min-tablet' => 'tablet',
		) as $bucket => $device ) {
			foreach ( $found[ $bucket ] ?? array() as $state => $rules ) {
				foreach ( $rules as $property => $value ) {
					$found[ $device ][ $state ][ $property ] ??= $found['base'][ $state ][ $property ] ?? 'unset';
					$found['base'][ $state ][ $property ]      = $value;
				}
			}
			unset( $found[ $bucket ] );
		}
		return map_deep( $found, fn( $value ) => $this->resolve( (string) $value ) );
	}

	/**
	 * Replaces the custom properties that this CSS declares.
	 *
	 * @param string $value Value.
	 * @param int    $depth How many replacements so far.
	 */
	private function resolve( string $value, int $depth = 0 ): string {
		if ( $depth > 8 || ! str_contains( $value, 'var(' ) ) {
			return $value;
		}
		$next = (string) preg_replace_callback(
			'/var\(\s*(--[\w-]+)\s*(?:,\s*([^()]*(?:\([^()]*\)[^()]*)*))?\)/',
			fn( array $found ): string => str_starts_with( $found[1], '--wob-' ) ? $found[0] : ( $this->variables[ $found[1] ] ?? ( $found[2] ?? $found[0] ) ),
			$value
		);
		return $next === $value ? $value : $this->resolve( $next, $depth + 1 );
	}

	/**
	 * Whether a selector reaches a tag.
	 *
	 * @param array $parts Parts, from right to left.
	 * @param array $tag   Tag.
	 */
	private static function matches( array $parts, array $tag ): bool {
		if ( ! self::passes( $parts[0]['tests'], $tag ) ) {
			return false;
		}
		$rest = array_slice( $parts, 1 );
		if ( ! $rest ) {
			return true;
		}
		$above = $tag['path'];
		switch ( $parts[0]['link'] ) {
			case '>':
				$parent = end( $above );
				return $parent && self::matches( $rest, $parent );
			case '+':
			case '~':
				$before = '+' === $parts[0]['link'] ? array_slice( $tag['before'], -1 ) : $tag['before'];
				foreach ( $before as $sibling ) {
					if ( self::matches( $rest, $sibling ) ) {
						return true;
					}
				}
				return false;
			default:
				foreach ( $above as $ancestor ) {
					if ( self::matches( $rest, $ancestor ) ) {
						return true;
					}
				}
				return false;
		}
	}

	/**
	 * Whether a tag passes the tests of one part.
	 *
	 * @param array $tests Tests.
	 * @param array $tag   Tag.
	 */
	private static function passes( array $tests, array $tag ): bool {
		foreach ( $tests as $test ) {
			if ( isset( $test[1] ) ) {
				$ok = '*' === $test[1] || strtolower( $test[1] ) === $tag['tag'];
			} elseif ( isset( $test[2] ) ) {
				$ok = in_array( $test[2], $tag['classes'], true );
			} elseif ( isset( $test[3] ) ) {
				$ok = ( $tag['attrs']['id'] ?? '' ) === $test[3];
			} elseif ( isset( $test[4] ) ) {
				$value = $tag['attrs'][ strtolower( $test[4] ) ] ?? null;
				$ok    = null !== $value && match ( $test[5] ?? '' ) {
					''      => true,
					'='     => $value === $test[6],
					'^='    => str_starts_with( (string) $value, (string) $test[6] ),
					'$='    => str_ends_with( (string) $value, (string) $test[6] ),
					'*='    => str_contains( (string) $value, (string) $test[6] ),
					default => in_array( $test[6], explode( ' ', (string) $value ), true ),
				};
			} else {
				$ok = self::position( (string) $test[7], (string) ( $test[8] ?? '' ), $tag );
			}
			if ( ! $ok ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Tests such as :first-child.
	 *
	 * @param string $name  Name.
	 * @param string $value What is between parentheses.
	 * @param array  $tag   Tag.
	 */
	private static function position( string $name, string $value, array $tag ): bool {
		$index = count( $tag['before'] ) + 1;
		$count = $tag['siblings'];
		switch ( strtolower( $name ) ) {
			case 'first-child':
			case 'first-of-type':
				return 1 === $index;
			case 'last-child':
			case 'last-of-type':
				return $index === $count;
			case 'only-child':
				return 1 === $count;
			case 'not':
				return ! ( '.' === $value[0] ? in_array( substr( $value, 1 ), $tag['classes'], true ) : ( '#' === $value[0] ? ( $tag['attrs']['id'] ?? '' ) === substr( $value, 1 ) : $tag['tag'] === $value ) );
			case 'nth-child':
				$value = str_replace( array( 'even', 'odd', ' ' ), array( '2n', '2n+1', '' ), strtolower( $value ) );
				if ( is_numeric( $value ) ) {
					return (int) $value === $index;
				}
				if ( ! preg_match( '/^([+-]?\d*)n([+-]\d+)?$/', $value, $found ) ) {
					return false;
				}
				$step  = in_array( $found[1], array( '', '+' ), true ) ? 1 : ( '-' === $found[1] ? -1 : (int) $found[1] );
				$start = (int) ( $found[2] ?? 0 );
				return 0 === $step ? $index === $start : 0 === ( $index - $start ) % $step && ( $index - $start ) / $step >= 0;
		}
		return false;
	}
}
