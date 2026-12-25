<?php
/**
 * Products of WooCommerce.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

/**
 * The everyday part. Orders and reports come from the abilities of WooCommerce itself, see AI, Capabilities.
 */
final class Products {

	private const PROPS = array( 'name', 'status', 'description', 'short_description', 'regular_price', 'sale_price', 'sku', 'manage_stock', 'stock_quantity', 'stock_status', 'category_ids', 'image_id', 'gallery_image_ids' );

	/**
	 * Adds the operations.
	 */
	public static function register(): void {
		$text  = array( 'type' => 'string' );
		$int   = array( 'type' => 'integer' );
		$ids   = array(
			'type'  => 'array',
			'items' => $int,
		);
		$live  = static fn( array $input ): bool => 'publish' === get_post_status( (int) ( $input['id'] ?? 0 ) ) || 'publish' === ( $input['status'] ?? '' );
		Runner::add(
			'product-list',
			array(
				'label'       => __( 'Products', 'wp-open-builder' ),
				'description' => 'Products of the shop with their price and stock.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => array(
					'search' => $text,
					'page'   => $int,
				),
				'can'         => static fn(): bool => current_user_can( 'edit_products' ),
				'run'         => static function ( array $input ): array {
					$found = wc_get_products(
						array(
							's'        => $input['search'] ?? '',
							'limit'    => 50,
							'page'     => max( 1, $input['page'] ?? 1 ),
							'paginate' => true,
						)
					);
					return array(
						'products' => array_map( array( self::class, 'data' ), $found->products ),
						'total'    => $found->total,
					);
				},
			)
		);
		Runner::add(
			'product-save',
			array(
				'label'       => __( 'Write a product', 'wp-open-builder' ),
				'description' => 'Creates or changes a simple product: name, texts, prices, stock, categories (ids of product_cat) and images (ids of the media library). Without "id" it creates a draft.',
				'level'       => static fn( array $input ): string => $live( $input ) ? 'publish' : 'draft',
				'tool'        => true,
				'input'       => array(
					'id'                => $int,
					'name'              => $text,
					'status'            => array(
						'type' => 'string',
						'enum' => array( 'draft', 'publish' ),
					),
					'description'       => $text,
					'short_description' => $text,
					'regular_price'     => $text,
					'sale_price'        => $text,
					'sku'               => $text,
					'manage_stock'      => array( 'type' => 'boolean' ),
					'stock_quantity'    => $int,
					'stock_status'      => array(
						'type' => 'string',
						'enum' => array( 'instock', 'outofstock', 'onbackorder' ),
					),
					'category_ids'      => $ids,
					'image_id'          => $int,
					'gallery_image_ids' => $ids,
				),
				'can'         => static fn( array $input ): bool => ( empty( $input['id'] ) ? current_user_can( 'edit_products' ) : current_user_can( 'edit_product', (int) $input['id'] ) ) && ( ! $live( $input ) || current_user_can( 'publish_products' ) ),
				'run'         => array( self::class, 'save' ),
				/* translators: %s: name of a product. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Save the product "%s"', 'wp-open-builder' ), $input['name'] ?? get_the_title( (int) ( $input['id'] ?? 0 ) ) ),
			)
		);
	}

	/**
	 * Short view of a product.
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function data( $product ): array {
		return array(
			'id'            => $product->get_id(),
			'name'          => $product->get_name(),
			'type'          => $product->get_type(),
			'status'        => $product->get_status(),
			'price'         => $product->get_price(),
			'regular_price' => $product->get_regular_price(),
			'sale_price'    => $product->get_sale_price(),
			'sku'           => $product->get_sku(),
			'stock'         => $product->get_stock_quantity(),
			'stock_status'  => $product->get_stock_status(),
			'url'           => $product->get_permalink(),
		);
	}

	/**
	 * Creates or changes a product.
	 *
	 * @param array   $input   Input.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function save( array $input, Context $context ): array|\WP_Error {
		$product = empty( $input['id'] ) ? new \WC_Product_Simple() : wc_get_product( $input['id'] );
		if ( ! $product ) {
			return new \WP_Error( 'not_found', __( 'That product does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		if ( empty( $input['id'] ) ) {
			$input += array( 'status' => 'draft' );
		}
		$before = array();
		foreach ( self::PROPS as $prop ) {
			$before[ $prop ] = $product->{"get_$prop"}( 'edit' );
		}
		$error = self::apply( $product, $input );
		if ( $error ) {
			return $error;
		}
		if ( $context->dry_run ) {
			return array( 'product' => self::data( $product ) );
		}
		$id            = $product->save();
		$context->undo = empty( $input['id'] ) ? array(
			'kind' => 'created',
			'id'   => $id,
		) : array(
			'kind'  => 'product',
			'id'    => $id,
			'props' => $before,
		);
		return array( 'product' => self::data( $product ) );
	}

	/**
	 * Puts values in a product, without saving it.
	 *
	 * @param \WC_Product $product Product.
	 * @param array       $values  Values.
	 */
	public static function apply( $product, array $values ): ?\WP_Error {
		try {
			foreach ( self::PROPS as $prop ) {
				if ( array_key_exists( $prop, $values ) ) {
					$value = $values[ $prop ];
					$product->{"set_$prop"}( str_contains( $prop, 'description' ) ? wp_kses_post( $value ) : ( 'name' === $prop ? sanitize_text_field( $value ) : $value ) );
				}
			}
		} catch ( \WC_Data_Exception $problem ) {
			return new \WP_Error( 'product_data', $problem->getMessage(), array( 'status' => 400 ) );
		}
		return null;
	}
}
