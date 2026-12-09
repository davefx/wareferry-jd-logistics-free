<?php
/**
 * Tracking numbers of an order's shipment (HTML emails, My Account).
 *
 * Override in yourtheme/wareferry-for-jd-logistics/order/wareferry-tracking.php.
 *
 * @package Wareferry\JDL
 *
 * @var WC_Order                                                        $order
 * @var array<int, array{number: string, carrier: string, url: string}> $tracking
 * @var string                                                          $fulfiller_name
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="wareferry-tracking" style="margin-bottom: 24px;">
	<h2><?php esc_html_e( 'Shipment tracking', 'wareferry-for-jd-logistics' ); ?></h2>
	<ul>
		<?php foreach ( $tracking as $wfjdl_item ) : ?>
			<li>
				<?php if ( '' !== $wfjdl_item['url'] ) : ?>
					<a href="<?php echo esc_url( $wfjdl_item['url'] ); ?>"><?php echo esc_html( $wfjdl_item['number'] ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $wfjdl_item['number'] ); ?>
				<?php endif; ?>
				<?php if ( '' !== $wfjdl_item['carrier'] ) : ?>
					(<?php echo esc_html( $wfjdl_item['carrier'] ); ?>)
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
