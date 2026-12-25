<?php
/**
 * Countdown.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$end = '' === $a['date'] ? false : date_create_immutable( $a['date'], wp_timezone() );
if ( ! $end ) {
	return;
}
$left  = max( 0, $end->getTimestamp() - time() );
$units = array(
	array( intdiv( $left, DAY_IN_SECONDS ), __( 'days', 'wp-open-builder' ) ),
	array( intdiv( $left % DAY_IN_SECONDS, HOUR_IN_SECONDS ), __( 'hours', 'wp-open-builder' ) ),
	array( intdiv( $left % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ), __( 'minutes', 'wp-open-builder' ) ),
	array( $left % MINUTE_IN_SECONDS, __( 'seconds', 'wp-open-builder' ) ),
);
echo '<div' . $el->attrs(
	array(
		'role'      => 'timer',
		'data-end'  => (string) $end->getTimestamp(),
		'data-done' => $a['done'],
	)
) . '>';
if ( 0 === $left && '' !== $a['done'] ) {
	echo $el->text( 'done' );
} else {
	foreach ( $units as $unit ) {
		echo '<span class="wob-unit"><b>' . esc_html( str_pad( (string) $unit[0], 2, '0', STR_PAD_LEFT ) ) . '</b>' . esc_html( $unit[1] ) . '</span>';
	}
}
echo '</div>';
