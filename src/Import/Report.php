<?php
/**
 * What an import could not bring as it was.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

/**
 * Tells one by one what was lost, so nobody finds out on the published page.
 */
final class Report {

	/** Problems: code, what, where and times. */
	public array $items = array();

	/** Families of fonts that the pages use. */
	public array $fonts = array();

	/** How many elements were converted. */
	public int $converted = 0;

	/** Where the import is now, for the person. */
	public string $where = '';

	/**
	 * Notes a problem. The same problem in the same place is counted, not repeated.
	 *
	 * @param string $code What kind: lost, partial, style, dynamic, setup or image.
	 * @param string $what What it is about.
	 */
	public function add( string $code, string $what ): void {
		$key = $code . '|' . $what . '|' . $this->where;

		$this->items[ $key ] ??= array(
			'code'  => $code,
			'what'  => $what,
			'where' => $this->where,
			'times' => 0,
		);
		++$this->items[ $key ]['times'];
	}

	/**
	 * Notes a font.
	 *
	 * @param string $family Family.
	 */
	public function font( string $family ): void {
		$this->fonts[ $family ] = true;
	}

	/**
	 * The report, for people and for AI.
	 *
	 * @return array{converted: int, problems: array[], fonts: string[]}
	 */
	public function result(): array {
		$text = array(
			'lost'    => __( 'It has no equivalent here. An empty box marks its place.', 'wp-open-builder' ),
			'partial' => __( 'Only its texts, images and links were kept.', 'wp-open-builder' ),
			'style'   => __( 'This part of the design was not kept.', 'wp-open-builder' ),
			'dynamic' => __( 'It took its content from another place. Connect it again in the editor.', 'wp-open-builder' ),
			'setup'   => __( 'It needs you to finish its settings.', 'wp-open-builder' ),
			'image'   => __( 'The image could not be copied to this site.', 'wp-open-builder' ),
		);
		return array(
			'converted' => $this->converted,
			'problems'  => array_map( static fn( array $item ): array => $item + array( 'detail' => $text[ $item['code'] ] ?? '' ), array_values( $this->items ) ),
			'fonts'     => array_keys( $this->fonts ),
		);
	}
}
