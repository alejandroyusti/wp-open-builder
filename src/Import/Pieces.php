<?php
/**
 * Pieces that several builders have ready made and here are built with simple elements.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

use WPOpenBuilder\Ai\Translator;
use WPOpenBuilder\Elements\Icons;

/**
 * Creates nodes. The Sanitizer checks them later, like everything that comes from outside.
 */
final class Pieces {

	/** Colors of the social networks. */
	private const BRANDS = array(
		'brand-facebook'  => '#1877f2',
		'brand-instagram' => '#262626',
		'brand-x'         => '#000000',
		'brand-youtube'   => '#cd201f',
		'brand-linkedin'  => '#0a66c2',
		'brand-whatsapp'  => '#1fa855',
		'brand-telegram'  => '#2486b8',
		'brand-pinterest' => '#bd081c',
		'brand-tiktok'    => '#010101',
	);

	/**
	 * One element.
	 *
	 * @param string    $type     Element without "wob/".
	 * @param array     $attrs    Attributes.
	 * @param array     $children Children.
	 * @param Look|null $look     Styles.
	 * @param Look[]    $parts    Styles of its parts.
	 */
	public static function node( string $type, array $attrs = array(), array $children = array(), ?Look $look = null, array $parts = array() ): array {
		$styles = $look?->all();
		$parts  = array_filter( array_map( static fn( Look $part ): array => $part->all(), $parts ) );
		if ( $styles ) {
			$attrs['styles'] = $styles;
		}
		if ( $parts ) {
			$attrs['parts'] = $parts;
		}
		return array(
			'type'     => 'wob/' . $type,
			'id'       => '',
			'attrs'    => array_filter( $attrs, static fn( $value ): bool => null !== $value && '' !== $value && array() !== $value ),
			'children' => array_values( array_filter( $children ) ),
		);
	}

	/**
	 * A link, or null when there is none.
	 *
	 * @param string $url      Address.
	 * @param bool   $new_tab  Whether it opens a new tab.
	 * @param bool   $nofollow Whether search engines ignore it.
	 */
	public static function link( string $url, bool $new_tab = false, bool $nofollow = false ): ?array {
		return '' === trim( $url ) ? null : array_filter(
			array(
				'url'      => $url,
				'newTab'   => $new_tab,
				'nofollow' => $nofollow,
			)
		);
	}

	/**
	 * A title. Empty ones are not created.
	 *
	 * @param string     $text  Text.
	 * @param string|int $level h1 to h6, or a number. Anything else is a text with the look of a title.
	 * @param Look|null  $look  Styles.
	 * @param array      $attrs Other attributes.
	 */
	public static function heading( string $text, string|int $level = 3, ?Look $look = null, array $attrs = array() ): ?array {
		if ( '' === trim( wp_strip_all_tags( $text ) ) && empty( $attrs['dynamic'] ) ) {
			return null;
		}
		$number = (int) preg_replace( '/\D/', '', (string) $level );
		return self::node( 'heading', array( 'text' => $text, 'level' => $number >= 1 && $number <= 6 ? $number : 7 ) + $attrs, array(), $look );
	}

	/**
	 * Written content: texts, lists, images and whatever its HTML has.
	 *
	 * @param string    $html Content.
	 * @param Look|null $look Styles.
	 * @return array[] Nodes.
	 */
	public static function html( string $html, ?Look $look = null ): array {
		$html = trim( $html );
		if ( '' === $html ) {
			return array();
		}
		// WordPress adds the paragraphs when it shows the page, so they are not saved.
		$nodes = Translator::translate( preg_match( '#<(p|div|ul|ol|h[1-6]|table|blockquote|figure)\b#i', $html ) ? $html : wpautop( $html ) );
		if ( ! $look || ! $look->all() ) {
			return $nodes;
		}
		if ( 1 === count( $nodes ) && 'wob/text' === $nodes[0]['type'] ) {
			$own                         = new Look();
			$own->styles                 = $nodes[0]['attrs']['styles'] ?? array();
			$nodes[0]['attrs']['styles'] = $own->under( $look )->all();
			return $nodes;
		}
		return $nodes ? array( self::node( 'container', array(), $nodes, $look->under( new Look( array( 'gap' => 'var(--wob-space-s)' ) ) ) ) ) : array();
	}

	/**
	 * An icon known by the name or the code of another library.
	 *
	 * @param string    $name   Name.
	 * @param Report    $report Report.
	 * @param Look|null $look   Styles.
	 * @param array     $attrs  Other attributes.
	 */
	public static function icon( string $name, Report $report, ?Look $look = null, array $attrs = array() ): ?array {
		if ( '' === $name ) {
			return null;
		}
		$own = Icons::closest( $name );
		if ( '' === $own ) {
			/* translators: %s: name of an icon. */
			$report->add( 'style', sprintf( __( 'Icon %s', 'wp-open-builder' ), $name ) );
			$own = 'circle';
		}
		return self::node( 'icon', array( 'icon' => $own ) + $attrs, array(), $look );
	}

	/**
	 * A box with an image or an icon, a title, a text and a button, in that order.
	 *
	 * @param array $a Parts: media, title, level, text, button, extra (nodes); and looks: box, title_look, text_look; beside.
	 */
	public static function card( array $a ): array {
		$inside = array_merge(
			array( self::heading( (string) ( $a['title'] ?? '' ), $a['level'] ?? 3, $a['title_look'] ?? null, array_filter( array( 'link' => $a['link'] ?? null ) ) ) ),
			self::html( (string) ( $a['text'] ?? '' ), $a['text_look'] ?? null ),
			$a['extra'] ?? array(),
			array( $a['button'] ?? null )
		);
		$box    = $a['box'] ?? new Look();
		$media  = $a['media'] ?? null;
		if ( $media && ! empty( $a['beside'] ) ) {
			$box->under( new Look( array( 'flex-direction' => 'right' === $a['beside'] ? 'row-reverse' : 'row', 'gap' => '15px', 'align-items' => 'flex-start' ) ) );
			$body = self::node( 'container', array(), $inside, new Look( array( 'flex' => '1', 'gap' => '10px' ) ) );
			return self::node( 'container', array( 'label' => $a['label'] ?? '' ), array( $media, $body ), $box );
		}
		$align = $box->get( 'text-align' );
		$box->under( new Look( array( 'gap' => '12px', 'align-items' => 'center' === $align ? 'center' : ( in_array( $align, array( 'right', 'end' ), true ) ? 'flex-end' : 'stretch' ) ) ) );
		if ( $media && in_array( $align, array( 'center', 'right', 'end' ), true ) ) {
			$media['attrs']['styles']['base']['default']['align-self'] ??= 'center' === $align ? 'center' : 'flex-end';
		}
		return self::node( 'container', array( 'label' => $a['label'] ?? '' ), array_merge( array( $media ), $inside ), $box );
	}

	/**
	 * What someone says, with the name and the photo.
	 *
	 * @param array $a Parts: text, name, job, image (node); and looks: box, text_look, name_look, job_look.
	 */
	public static function quote( array $a ): array {
		$who = self::node(
			'container',
			array(),
			array(
				$a['image'] ?? null,
				self::node(
					'container',
					array(),
					array(
						'' === ( $a['name'] ?? '' ) ? null : self::node( 'text', array( 'text' => '<p><strong>' . $a['name'] . '</strong></p>' ), array(), $a['name_look'] ?? null ),
						'' === ( $a['job'] ?? '' ) ? null : self::node( 'text', array( 'text' => '<p>' . $a['job'] . '</p>' ), array(), $a['job_look'] ?? null ),
					),
					new Look( array( 'gap' => '2px' ) )
				),
			),
			new Look( array( 'flex-direction' => 'row', 'align-items' => 'center', 'gap' => '14px', 'justify-content' => in_array( ( $a['box'] ?? new Look() )->get( 'text-align' ), array( '', 'center' ), true ) ? 'center' : 'flex-start' ) )
		);
		return self::node( 'container', array( 'tag' => 'figure' ), array_merge( self::html( (string) ( $a['text'] ?? '' ), $a['text_look'] ?? null ), $a['extra'] ?? array(), array( $who ) ), $a['box'] ?? null );
	}

	/**
	 * Links to social networks.
	 *
	 * @param array[]   $links Each one with icon, url, new_tab and label.
	 * @param Report    $report Report.
	 * @param Look|null $box   Styles of the row.
	 * @param Look|null $each  Styles of each icon.
	 */
	public static function social( array $links, Report $report, ?Look $box = null, ?Look $each = null ): array {
		$icons = array();
		foreach ( $links as $link ) {
			$icons[] = self::icon(
				$link['icon'],
				$report,
				( $each ? clone $each : new Look() )->under( new Look( '#ffffff' === $each?->get( 'color' ) ? array( 'background-color' => self::BRANDS[ Icons::closest( $link['icon'] ) ] ?? '#333333' ) : array() ) ),
				array(
					'label' => $link['label'] ?? '',
					'link'  => self::link( $link['url'], ! empty( $link['new_tab'] ) ),
				)
			);
		}
		$box ??= new Look();
		return self::node( 'container', array( 'label' => __( 'Social networks', 'wp-open-builder' ) ), $icons, $box->under( new Look( array( 'flex-direction' => 'row', 'flex-wrap' => 'wrap', 'gap' => '12px' ) ) ) );
	}

	/**
	 * A plan with its price.
	 *
	 * @param array $a Parts: title, subtitle, currency, price, period, items (texts), button, note; and looks: box, title_look, price_look, list_look.
	 */
	public static function plan( array $a ): array {
		$period = '' === ( $a['period'] ?? '' ) ? '' : ' <small>' . $a['period'] . '</small>';
		$items  = array_map( static fn( string $text ): array => array( 'text' => $text ), array_values( array_filter( array_map( 'trim', $a['items'] ?? array() ) ) ) );
		if ( isset( $a['button'] ) && 'center' === ( $a['box'] ?? new Look() )->get( 'text-align' ) ) {
			$a['button']['attrs']['styles']['base']['default']['align-self'] = 'center';
		}
		return self::node(
			'container',
			array( 'label' => wp_strip_all_tags( (string) ( $a['title'] ?? '' ) ) ),
			array(
				self::heading( (string) ( $a['title'] ?? '' ), $a['level'] ?? 3, $a['title_look'] ?? null ),
				'' === ( $a['subtitle'] ?? '' ) ? null : self::node( 'text', array( 'text' => '<p>' . $a['subtitle'] . '</p>' ) ),
				self::node( 'text', array( 'text' => '<p><strong>' . ( $a['currency'] ?? '' ) . ( $a['price'] ?? '' ) . '</strong>' . $period . '</p>' ), array(), ( $a['price_look'] ?? new Look() )->under( new Look( array( 'font-size' => '2.5rem', 'line-height' => '1.1' ) ) ) ),
				$items ? self::node( 'list', array( 'items' => $items, 'icon' => 'check' ), array(), $a['list_look'] ?? null ) : null,
				$a['button'] ?? null,
				empty( $a['note'] ) ? null : self::node( 'text', array( 'text' => '<p><small>' . $a['note'] . '</small></p>' ) ),
			),
			( $a['box'] ?? new Look() )->under( new Look( array( 'gap' => '16px' ) ) )
		);
	}

	/**
	 * A list of entries, with an image, a title and a text for each one.
	 *
	 * @param array     $query  Which ones.
	 * @param int       $across How many in a row.
	 * @param array     $show   What to show: image, title, text, date, button (its text).
	 * @param Look|null $title  Styles of the titles.
	 * @param string    $pages  Pages: none, numbers or more.
	 */
	public static function entries( array $query, int $across, array $show, ?Look $title = null, string $pages = 'none' ): array {
		$from = static fn( string $attr, string $source ): array => array(
			'dynamic' => array(
				$attr  => array( 'source' => $source ),
				'link' => array( 'source' => 'post.url' ),
			),
		);
		$item = self::node(
			'container',
			array( 'tag' => 'article' ),
			array(
				empty( $show['image'] ) ? null : self::node( 'image', $from( 'image', 'post.image' ), array(), null, array( 'image' => new Look( array( 'aspect-ratio' => '16 / 10', 'object-fit' => 'cover', 'width' => '100%' ) ) ) ),
				empty( $show['title'] ) ? null : self::heading( '', 3, $title, $from( 'text', 'post.title' ) ),
				empty( $show['date'] ) ? null : self::node( 'text', array( 'dynamic' => array( 'text' => array( 'source' => 'post.date' ) ) ) ),
				empty( $show['text'] ) ? null : self::node( 'text', array( 'dynamic' => array( 'text' => array( 'source' => 'post.excerpt' ) ) ) ),
				empty( $show['button'] ) ? null : self::node( 'button', array( 'text' => $show['button'], 'plain' => true, 'dynamic' => array( 'link' => array( 'source' => 'post.url' ) ) ) ),
			),
			new Look( array( 'gap' => '10px' ) )
		);
		$grid = new Look( array( 'grid-template-columns' => 'repeat(' . min( 6, max( 1, $across ) ) . ', minmax(0, 1fr))' ) );
		$grid->set( 'grid-template-columns', 'repeat(2, minmax(0, 1fr))', 'tablet' )->set( 'grid-template-columns', 'minmax(0, 1fr)', 'mobile' );
		return self::node( 'listing', compact( 'query', 'pages' ), array( $item ), null, array( 'grid' => $grid ) );
	}

	/**
	 * The place of something that could not be converted.
	 *
	 * @param string  $name   Name for people.
	 * @param Report  $report Report.
	 * @param array[] $rest   What could be saved from it.
	 */
	public static function missing( string $name, Report $report, array $rest = array() ): array {
		$report->add( $rest ? 'partial' : 'lost', $name );
		/* translators: %s: name of an element of another builder. */
		return self::node( 'container', array( 'label' => sprintf( __( 'Not converted: %s', 'wp-open-builder' ), $name ) ), $rest );
	}
}
