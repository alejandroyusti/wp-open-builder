<?php
/**
 * A/B tests.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Site;

use WPOpenBuilder\Document\Store;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Element;
use WPOpenBuilder\Install;

/**
 * The page has every version and the browser chooses, so a cache does not matter. Only totals are stored.
 */
final class Tests {

	/** Chooses before the visitor sees anything. The original is always there for whoever has no scripts. */
	private const CHOOSE = '(e=>{let k="wob-test-"+e.dataset.test,n=[...e.children],v;try{v=localStorage[k]}catch{}let i=n.findIndex(c=>c.dataset.version===v);if(i<0){i=Math.floor(Math.random()*n.length);try{localStorage[k]=n[i].dataset.version}catch{}}e.dataset.shown=n[i].dataset.version;if(i){n[0].replaceWith(n[i].content)}n.forEach((c,j)=>j&&c.remove())})(document.currentScript.previousElementSibling)';

	/**
	 * Connects the route that counts.
	 */
	public static function boot(): void {
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					'wob/v1',
					'/test',
					array(
						'methods'             => 'POST',
						'callback'            => array( self::class, 'count' ),
						// Any visitor can be counted.
						'permission_callback' => '__return_true',
						'args'                => array(
							'test'    => array(
								'type'     => 'string',
								'pattern'  => '^[0-9]+:[a-z0-9_-]{1,40}$',
								'required' => true,
							),
							'version' => array(
								'type'     => 'string',
								'required' => true,
							),
							'event'   => array(
								'type'     => 'string',
								'enum'     => array( 'views', 'goals' ),
								'required' => true,
							),
						),
					)
				);
			}
		);
	}

	/**
	 * Draws a test.
	 *
	 * @param Element $el Element.
	 */
	public static function draw( Element $el ): string {
		$running = $el->attrs['running'] && count( $el->nodes ) > 1;
		if ( $el->editing() || ! $running ) {
			return '<div' . $el->attrs() . '>' . ( $el->editing() ? $el->children() : $el->draw( array_slice( $el->nodes, 0, 1 ) ) ) . '</div>';
		}
		$html = '';
		foreach ( $el->nodes as $i => $node ) {
			$tag   = $i ? 'template' : 'div';
			$html .= "<$tag data-version=\"" . esc_attr( $node['id'] ) . '">' . $el->draw( array( $node ) ) . "</$tag>";
		}
		$el->script( 'test' );
		return '<div' . $el->attrs(
			array(
				'data-test' => $el->context( 'document' ) . ':' . $el->id,
				'data-goal' => $el->attrs['goal'],
				'data-page' => 'page' === $el->attrs['goal'] ? $el->attrs['page'] : null,
				'data-url'  => rest_url( 'wob/v1/test' ),
			)
		) . '>' . $html . '</div>' . wp_get_inline_script_tag( self::CHOOSE );
	}

	/**
	 * Adds one to a total.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function count( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		[ $document, $id ] = explode( ':', $request['test'] );
		$node              = 'publish' === get_post_status( (int) $document ) ? Tree::find( Store::load( (int) $document )['nodes'], $id ) : null;
		$known             = $node && 'wob/test' === $node['type'] && in_array( $request['version'], array_column( $node['children'], 'id' ), true );
		if ( $known && Forms::allowed( 'test', 60 ) ) {
			$views = 'views' === $request['event'] ? 1 : 0;
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					'INSERT INTO %i (test_id, variant, day, views, goals) VALUES (%s, %s, %s, %d, %d) ON DUPLICATE KEY UPDATE views = views + VALUES(views), goals = goals + VALUES(goals)',
					Install::table( 'ab' ),
					$request['test'],
					$request['version'],
					current_time( 'Y-m-d' ),
					$views,
					1 - $views
				)
			);
		}
		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * Results of a test, with the chance that each version is really better than the original.
	 *
	 * @param string $test Document and element.
	 */
	public static function results( string $test ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT variant, SUM(views) AS views, SUM(goals) AS goals FROM %i WHERE test_id = %s GROUP BY variant', Install::table( 'ab' ), $test ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$sums = array_column( (array) $rows, null, 'variant' );

		[ $document, $id ] = explode( ':', $test );
		$node              = Tree::find( Store::load( (int) $document )['nodes'], $id );
		$out               = array();
		foreach ( $node['children'] ?? array() as $i => $version ) {
			$views = (int) ( $sums[ $version['id'] ]['views'] ?? 0 );
			$goals = min( $views, (int) ( $sums[ $version['id'] ]['goals'] ?? 0 ) );
			$row   = array(
				'id'    => $version['id'],
				'label' => $version['attrs']['label'] ?? chr( 65 + min( 25, $i ) ),
				'views' => $views,
				'goals' => $goals,
				'rate'  => $views ? round( 100 * $goals / $views, 2 ) : 0,
			);
			if ( $i && $views && $out[0]['views'] ) {
				$row['confidence'] = self::confidence( $out[0]['goals'], $out[0]['views'], $goals, $views );
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Chance, in percentage, that B is better than A. Normal approximation of two proportions.
	 *
	 * @param int $goals_a Goals of A.
	 * @param int $views_a Views of A.
	 * @param int $goals_b Goals of B.
	 * @param int $views_b Views of B.
	 */
	public static function confidence( int $goals_a, int $views_a, int $goals_b, int $views_b ): float {
		$a     = $goals_a / $views_a;
		$b     = $goals_b / $views_b;
		$error = sqrt( $a * ( 1 - $a ) / $views_a + $b * ( 1 - $b ) / $views_b );
		if ( ! $error ) {
			return 50.0;
		}
		$z = ( $b - $a ) / $error;
		// Zelen and Severo, enough for a percentage.
		$t    = 1 / ( 1 + 0.2316419 * abs( $z ) );
		$tail = exp( -$z * $z / 2 ) / sqrt( 2 * M_PI ) * $t * ( 0.31938153 + $t * ( -0.356563782 + $t * ( 1.781477937 + $t * ( -1.821255978 + $t * 1.330274429 ) ) ) );
		return round( 100 * ( $z > 0 ? 1 - $tail : $tail ), 1 );
	}

	/**
	 * Every test of the site, with its results.
	 */
	public static function all(): array {
		$out = array();
		foreach ( \WPOpenBuilder\Document\Usage::documents( 'element', 'wob/test' ) as $document ) {
			foreach ( Tree::index( Store::load( $document )['nodes'] ) as $id => $item ) {
				if ( 'wob/test' === $item['node']['type'] ) {
					$out[] = array(
						'id'       => $document . ':' . $id,
						'name'     => $item['node']['attrs']['name'] ?? '',
						'page'     => get_the_title( $document ),
						'document' => $document,
						'running'  => $item['node']['attrs']['running'] ?? true,
						'versions' => self::results( $document . ':' . $id ),
					);
				}
			}
		}
		return $out;
	}
}
