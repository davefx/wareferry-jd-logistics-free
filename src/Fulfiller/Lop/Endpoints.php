<?php
/**
 * LOP gateway hosts and API paths.
 *
 * @package Wareferry\JDL
 */

namespace Wareferry\JDL\Fulfiller\Lop;

use Wareferry\JDL\Fulfiller\Auth\Credentials;

defined( 'ABSPATH' ) || exit;

/**
 * Where to send each request.
 *
 * Hosts and paths come from JDL's international open platform documentation for the
 * "Fulfillment Center" integration scheme (iopen.jdl.com, business unit 40).
 */
final class Endpoints {

	/**
	 * Integration scheme code (LOP-DN) of the Fulfillment Center solution.
	 */
	public const DOMAIN_FULFILLMENT_CENTER = 'JD_FOP_FULFILLMENT_CENTE';

	public const PATH_CREATE_OUTBOUND = '/fop/open/servicebilldeliveryprovider/deliveryoutstock';
	public const PATH_ORDER_STATUS    = '/fop/open/servicebill/getorderstatus';
	public const PATH_CANCEL_OUTBOUND = '/fop/open/servicebillprovider/canceloutstockservicebill';
	public const PATH_TRACE           = '/fop/open/waybill/queryservicebilltrace';
	public const PATH_WAREHOUSES      = '/fop/open/querywarehouseinfoprovider/querywarehouseinfo';
	public const PATH_STOCK_BATCHES   = '/fop/open/stockprovider/querystockbatchwarehouselistbypage';
	public const PATH_SERVICES        = '/fopopenmetaproductprovider/querysigned';
	public const PATH_OUTBOUND_DETAIL = '/fop/open/outstockprovider/queryoutstocklist';
	public const PATH_ESTIMATE_COST   = '/fop/open/estimateFulfillmentCost';
	public const PATH_REGISTER_GOODS  = '/fop/open/querygoodsprovider/deliverygoodsV1';

	private const HOSTS = array(
		Credentials::SITE_US => array(
			Credentials::ENV_PRODUCTION => 'https://intl-api.jdl.com',
			Credentials::ENV_SANDBOX    => 'https://uat-intl-api.jdl.com',
		),
		Credentials::SITE_EU => array(
			Credentials::ENV_PRODUCTION => 'https://intl-holland-api.jingdonglogistics.com',
			Credentials::ENV_SANDBOX    => 'https://uat-intl-holland-api.jingdonglogistics.com',
		),
	);

	/**
	 * Gateway base URL for a site and environment.
	 *
	 * @param string $site        One of the Credentials::SITE_* constants.
	 * @param string $environment One of the Credentials::ENV_* constants.
	 */
	public static function base_url( string $site, string $environment ): string {
		return self::HOSTS[ $site ][ $environment ] ?? self::HOSTS[ Credentials::SITE_US ][ Credentials::ENV_SANDBOX ];
	}
}
