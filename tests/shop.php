<?php
/**
 * Leaves a shop ready for tests/browser/shop.spec.ts: wp eval-file tests/shop.php
 *
 * @package WPOpenBuilder
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- A script for tests.

update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
update_option( 'woocommerce_task_list_hidden', 'yes' );
update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes' ) + (array) get_option( 'woocommerce_cod_settings', array() ) );
delete_transient( '_wc_activation_redirect' );

if ( ! wc_get_product_id_by_sku( 'wob-shirt' ) ) {
	$size = new WC_Product_Attribute();
	$size->set_name( 'Size' );
	$size->set_options( array( 'Small', 'Large' ) );
	$size->set_visible( true );
	$size->set_variation( true );
	$shirt = new WC_Product_Variable();
	$shirt->set_name( 'Test shirt' );
	$shirt->set_sku( 'wob-shirt' );
	$shirt->set_status( 'publish' );
	$shirt->set_short_description( 'A shirt with two sizes.' );
	$shirt->set_attributes( array( $size ) );
	$parent = $shirt->save();
	foreach ( array(
		'Small' => '20',
		'Large' => '25',
	) as $option => $price ) {
		$one = new WC_Product_Variation();
		$one->set_parent_id( $parent );
		$one->set_attributes( array( 'size' => $option ) );
		$one->set_regular_price( $price );
		$one->save();
	}
}
echo "Ready.\n";
