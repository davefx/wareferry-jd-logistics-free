<?php
/**
 * Tracking numbers of an order's shipment (plain-text emails).
 *
 * Override in yourtheme/wareferry-for-jd-logistics/order/wareferry-tracking-plain.php.
 *
 * @package Wareferry\JDL
 *
 * @var WC_Order                                                        $order
 * @var array<int, array{number: string, carrier: string, url: string}> $tracking
 * @var string                                                          $fulfiller_name
 */

defined( 'ABSPATH' ) || exit;

echo "\n" . esc_html( wc_strtoupper( __( 'Shipment tracking', 'wareferry-for-jd-logistics' ) ) ) . "\n\n";

foreach ( $tracking as $wfjdl_item ) {
	echo esc_html( $wfjdl_item['number'] );
	if ( '' !== $wfjdl_item['carrier'] ) {
		echo ' (' . esc_html( $wfjdl_item['carrier'] ) . ')';
	}
	if ( '' !== $wfjdl_item['url'] ) {
		echo ': ' . esc_url( $wfjdl_item['url'] );
	}
	echo "\n";
}

echo "\n";
