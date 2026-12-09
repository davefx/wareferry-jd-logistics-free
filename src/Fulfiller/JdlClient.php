<?php
/**
 * JD Logistics fulfilment API client.
 *
 * @package Wareferry\JDL
 */

namespace Wareferry\JDL\Fulfiller;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Wareferry\JDL\Core\Fulfilment\Dto\ApiError;
use Wareferry\JDL\Core\Fulfilment\Dto\CostEstimate;
use Wareferry\JDL\Core\Fulfilment\Dto\OrderLine;
use Wareferry\JDL\Core\Fulfilment\Dto\OrderStatus;
use Wareferry\JDL\Core\Fulfilment\Dto\OutboundOrderRequest;
use Wareferry\JDL\Core\Fulfilment\Dto\ProductRegistration;
use Wareferry\JDL\Core\Fulfilment\Dto\ShippedBatch;
use Wareferry\JDL\Core\Fulfilment\Dto\StockBatch;
use Wareferry\JDL\Core\Fulfilment\Dto\TrackingEvent;
use Wareferry\JDL\Core\Fulfilment\Dto\Warehouse;
use Wareferry\JDL\Core\Fulfilment\ApiException;
use Wareferry\JDL\Core\Fulfilment\CancelsOrdersInterface;
use Wareferry\JDL\Core\Fulfilment\EstimatesCostInterface;
use Wareferry\JDL\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\JDL\Core\Fulfilment\ListsServicesInterface;
use Wareferry\JDL\Core\Fulfilment\ListsWarehousesInterface;
use Wareferry\JDL\Core\Fulfilment\RegistersProductsInterface;
use Wareferry\JDL\Core\Fulfilment\ReportsBatchStockInterface;
use Wareferry\JDL\Core\Fulfilment\ReportsShippedBatchesInterface;
use Wareferry\JDL\Core\Fulfilment\TrackingStatusMap;
use Wareferry\JDL\Fulfiller\Lop\Endpoints;
use Wareferry\JDL\Fulfiller\Lop\LopTransport;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Talks to the "Fulfillment Center" APIs of JDL's international open platform.
 *
 * Field names and values follow JDL's API documentation (iopen.jdl.com, business unit 40):
 * create outbound order, get order status, cancel outbound order, query order trace and
 * query warehouse info. This class only maps between the plugin DTOs and those payloads;
 * signing and HTTP live in LopTransport.
 */
final class JdlClient implements FulfilmentClientInterface, CancelsOrdersInterface, ListsWarehousesInterface, ListsServicesInterface, ReportsBatchStockInterface, ReportsShippedBatchesInterface, EstimatesCostInterface, RegistersProductsInterface {

	/**
	 * Outbound order type for a sales order (21 would be a return to supplier).
	 */
	private const ORDER_TYPE_SALES = 20;

	/**
	 * Order type of a fulfilment-centre order in the cost estimate (10).
	 */
	private const ORDER_TYPE_FULFILMENT_CENTRE = 10;

	/**
	 * Cost estimate unit: 2 = goods list (1 would be packages).
	 */
	private const COST_UNIT_GOODS = 2;

	/**
	 * System type sent with stock queries: 10 = merchant system.
	 */
	private const SYSTEM_TYPE_MERCHANT = 10;

	/**
	 * Maximum SKUs per stock query, and pages JDL serves per query.
	 */
	private const STOCK_SKUS_PER_QUERY = 20;
	private const STOCK_MAX_PAGES      = 50;

	private const QUALITY_LEVELS = array(
		100 => StockBatch::QUALITY_GOOD,
		200 => StockBatch::QUALITY_DEFECTIVE,
		300 => StockBatch::QUALITY_DAMAGED,
		600 => StockBatch::QUALITY_PENDING,
	);

	private const SHELF_LIFE_STATES = array(
		10 => StockBatch::SHELF_LIFE_NORMAL,
		20 => StockBatch::SHELF_LIFE_WARNING,
		30 => StockBatch::SHELF_LIFE_DEADLINE,
		40 => StockBatch::SHELF_LIFE_EXPIRED,
	);

	private const ASYNC_STATES = array(
		0    => OrderStatus::STATE_PROCESSING,
		1000 => OrderStatus::STATE_ACCEPTED,
		2000 => OrderStatus::STATE_FAILED,
		4000 => OrderStatus::STATE_EXCEPTION,
	);

	/**
	 * Gateway transport.
	 *
	 * @var LopTransport
	 */
	private LopTransport $transport;

	/**
	 * Merchant account codes.
	 *
	 * @var FopAccount
	 */
	private FopAccount $account;

	/**
	 * Trace event code map.
	 *
	 * @var TrackingStatusMap
	 */
	private TrackingStatusMap $tracking_map;

	/**
	 * Constructor.
	 *
	 * @param LopTransport           $transport Gateway transport.
	 * @param FopAccount             $account      Merchant account codes.
	 * @param TrackingStatusMap|null $tracking_map Event code map; defaults to the known JDL codes.
	 */
	public function __construct( LopTransport $transport, FopAccount $account, ?TrackingStatusMap $tracking_map = null ) {
		$this->transport    = $transport;
		$this->account      = $account;
		$this->tracking_map = $tracking_map ?? TrackingCodes::map();
	}

	/**
	 * Lists the first page of warehouses: cheap, authenticated and checks the customer code.
	 *
	 * @throws ApiException When the connection, credentials or account codes fail.
	 */
	public function test_connection(): void {
		$this->query_warehouses( 1, 1 );
	}

	/**
	 * Every warehouse the merchant has a contract with.
	 *
	 * @return Warehouse[]
	 * @throws ApiException When the call fails.
	 */
	public function list_warehouses(): array {
		$warehouses = array();
		$page       = 1;

		do {
			$data  = $this->query_warehouses( $page, 100 );
			$rows  = isset( $data['rows'] ) && is_array( $data['rows'] ) ? $data['rows'] : array();
			$pages = isset( $data['pages'] ) ? (int) $data['pages'] : 1;

			foreach ( $rows as $row ) {
				if ( is_array( $row ) && isset( $row['warehouseCode'] ) ) {
					$warehouses[] = new Warehouse(
						(string) $row['warehouseCode'],
						(string) ( $row['warehouseName'] ?? $row['warehouseCode'] ),
						(string) ( $row['country'] ?? '' )
					);
				}
			}

			++$page;
		} while ( $page <= $pages && $page <= 50 );

		return $warehouses;
	}

	/**
	 * Service products the merchant has signed, code => name.
	 *
	 * @return array<string, string>
	 * @throws ApiException When the call fails.
	 */
	public function list_services(): array {
		$this->assert_account();

		$data     = $this->transport->call( Endpoints::PATH_SERVICES, $this->account->common_fields() );
		$services = array();

		foreach ( is_array( $data ) ? $data : array() as $row ) {
			if ( is_array( $row ) && isset( $row['serviceProductCode'] ) && is_scalar( $row['serviceProductCode'] ) ) {
				$code              = (string) $row['serviceProductCode'];
				$services[ $code ] = isset( $row['serviceProductName'] ) && is_scalar( $row['serviceProductName'] ) ? (string) $row['serviceProductName'] : $code;
			}
		}

		return $services;
	}

	/**
	 * Sends a sales outbound order. Not retried automatically: a lost response may hide an
	 * accepted order, and get_order_status() is the safe way to find out.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @throws ApiException When JDL rejects the request.
	 */
	public function create_outbound_order( OutboundOrderRequest $request ): void {
		$this->assert_account();
		$this->transport->call( Endpoints::PATH_CREATE_OUTBOUND, $this->outbound_payload( $request ), false );
	}

	/**
	 * Builds the create-outbound-order payload (public for tests and the request log).
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @return array<string, mixed>
	 */
	public function outbound_payload( OutboundOrderRequest $request ): array {
		$recipient = $request->get_recipient();
		$currency  = $request->get_currency();

		$consignee = array_filter(
			array(
				'name'            => self::ascii_name( '' !== $recipient->get_name() ? $recipient->get_name() : $recipient->get_company() ),
				'companyName'     => $recipient->get_company(),
				'countryOrRegion' => $recipient->get_country(),
				'state'           => '' !== $recipient->get_state() ? $recipient->get_state() : $recipient->get_city(),
				'city'            => $recipient->get_city(),
				'address1'        => $recipient->get_address_1(),
				'address2'        => $recipient->get_address_2(),
				'phone1'          => $recipient->get_phone(),
				'email'           => $recipient->get_email(),
				'zipCode'         => $recipient->get_postcode(),
			),
			static function ( string $value ): bool {
				return '' !== $value;
			}
		);

		$goods = array_map(
			static function ( OrderLine $line ) use ( $currency ): array {
				$item = array(
					'CustomerGoodsId' => $line->get_sku(),
					'quantity'        => $line->get_quantity(),
					'unit'            => $line->get_unit(),
				);

				if ( null !== $line->get_unit_price() ) {
					$item['price'] = number_format( $line->get_unit_price(), 2, '.', '' );
				}

				if ( '' !== $currency ) {
					$item['currency'] = $currency;
				}

				return $item;
			},
			$request->get_lines()
		);

		$payload = array(
			'customerCode'            => $this->account->get_customer_code(),
			'customerOrderNo'         => $request->get_reference(),
			'orderType'               => self::ORDER_TYPE_SALES,
			'cargoOwnerCode'          => $this->account->get_cargo_owner_code(),
			'warehouseCode'           => $request->get_warehouse_code(),
			'salesPlatformOrderNo'    => $request->get_reference(),
			'platformOrderCreateTime' => $request->get_ordered_at()->getTimestamp() * 1000,
			'consigneeInformation'    => $consignee,
			'serviceProductList'      => array( array( 'serviceProductCode' => $request->get_service_code() ) ),
			'goodsList'               => $goods,
			'systemCode'              => $this->account->get_system_code(),
			'operatorAccount'         => $this->account->get_operator_account(),
		);

		if ( '' !== $request->get_sales_channel() ) {
			$payload['salesPlatformCode'] = substr( $request->get_sales_channel(), 0, 50 );
		}

		if ( '' !== $currency ) {
			$payload['currency'] = $currency;
		}

		if ( '' !== $request->get_customer_note() ) {
			$payload['buyerRemark'] = mb_substr( $request->get_customer_note(), 0, 500 );
		}

		return array_merge( $payload, $request->get_extra() );
	}

	/**
	 * Cost estimate of an outbound order (estimateFulfillmentCost), for its service product.
	 *
	 * The request is the outbound order's recipient, warehouse, goods and service product,
	 * with orderType 10 (fulfilment centre) and unit 2 (goods list). JDL answers one group
	 * per service product (SPB); the one for the order's service is used, else the first.
	 *
	 * TODO: the docs type goodsList.customerGoodsId as Integer, unlike every other operation
	 * (String). It is sent as the SKU string; see docs/API-QUESTIONS.md.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @throws ApiException When the call fails or JDL returns no estimate.
	 */
	public function estimate_cost( OutboundOrderRequest $request ): CostEstimate {
		$this->assert_account();

		$order   = $this->outbound_payload( $request );
		$payload = array(
			'customerCode'         => $this->account->get_customer_code(),
			'customerOrderNo'      => $request->get_reference(),
			'orderType'            => self::ORDER_TYPE_FULFILMENT_CENTRE,
			'wareHouseCode'        => $request->get_warehouse_code(),
			'consigneeInformation' => $order['consigneeInformation'],
			'goodsList'            => array_map(
				static function ( OrderLine $line ): array {
					return array(
						'customerGoodsId' => $line->get_sku(),
						'quantity'        => $line->get_quantity(),
					);
				},
				$request->get_lines()
			),
			'unit'                 => self::COST_UNIT_GOODS,
			'serviceProductList'   => array( array( 'serviceProductCode' => $request->get_service_code() ) ),
			'operatorAccount'      => $this->account->get_operator_account(),
			'systemCode'           => $this->account->get_system_code(),
		);

		$data   = $this->transport->call( Endpoints::PATH_ESTIMATE_COST, $payload );
		$groups = array_values( array_filter( is_array( $data ) ? $data : array(), 'is_array' ) );
		$chosen = null;

		foreach ( $groups as $group ) {
			if ( (string) ( $group['serviceProductCode'] ?? '' ) === $request->get_service_code() ) {
				$chosen = $group;
				break;
			}
		}

		$chosen = $chosen ?? ( $groups[0] ?? null );

		if ( null === $chosen ) {
			throw new ApiException( new ApiError( ApiError::CODE_NOT_FOUND, 'JD Logistics returned no cost estimate for this order.' ) );
		}

		$charges = array();
		foreach ( (array) ( $chosen['amountList'] ?? array() ) as $charge ) {
			if ( is_array( $charge ) ) {
				$charges[] = array(
					'name'     => (string) ( $charge['chargeName'] ?? $charge['productName'] ?? '' ),
					'amount'   => (float) ( $charge['taxAmount'] ?? $charge['amount'] ?? 0 ),
					'currency' => (string) ( $charge['currency'] ?? $chosen['currency'] ?? '' ),
				);
			}
		}

		return new CostEstimate(
			(float) ( $chosen['taxAmount'] ?? 0 ),
			(float) ( $chosen['amount'] ?? 0 ),
			(float) ( $chosen['tax'] ?? 0 ),
			(string) ( $chosen['currency'] ?? '' ),
			$charges
		);
	}

	/**
	 * Registers a product (deliverygoodsV1). Returns JDL's goods id (e.g. FG000099923).
	 *
	 * Required by JDL and filled here: weight in kg and dimensions in cm, the flags (all 0
	 * except expiry management when the product has a shelf life), a Chinese name (the
	 * product's `name_cn` extra, else its name), the product link, a barcode list (the
	 * product's barcodes, else its SKU), the sales platform and the country of import (both
	 * from the settings).
	 *
	 * @param ProductRegistration $product The product.
	 * @throws ApiException When settings or product data are missing, or JDL rejects it.
	 */
	public function register_product( ProductRegistration $product ): string {
		$this->assert_account();

		$data = $product->to_array();

		if ( '' === $this->account->get_sales_platform_code() || '' === $this->account->get_import_country() ) {
			throw new ApiException( new ApiError( ApiError::CODE_CONFIGURATION, 'Set the sales platform code and the country of import in the settings to register products.' ) );
		}

		if ( array() !== $product->missing() ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, 'The product needs a SKU, a name, a weight and dimensions: ' . implode( ', ', $product->missing() ) . '.' ) );
		}

		$expiry  = $data['shelf_life_days'] > 0;
		$reg     = array_filter(
			array(
				'importCountry'  => $this->account->get_import_country(),
				'importHsCode'   => $data['hs_code'],
				'importPrice'    => $data['declared_value'],
				'importCurrency' => null !== $data['declared_value'] ? $data['currency'] : '',
			),
			static function ( $value ): bool {
				return null !== $value && '' !== $value;
			}
		);
		$payload = array(
			'cargoOwnerCode'         => $this->account->get_cargo_owner_code(),
			'customerGoodsId'        => $data['sku'],
			'goodsName'              => mb_substr( $data['name'], 0, 50 ),
			'originPackFlag'         => 0,
			'customerGrossWeight'    => round( $data['weight_kg'], 2 ),
			'customerWeightUnit'     => 'kg',
			'customerLength'         => round( $data['length_cm'], 2 ),
			'customerWidth'          => round( $data['width_cm'], 2 ),
			'customerHeight'         => round( $data['height_cm'], 2 ),
			'customerLengthUnit'     => 'cm',
			'serialFlag'             => 0,
			'batchFlag'              => $expiry ? 1 : 0,
			'isPackageBatchNbr'      => 0,
			'shelfLifeFlag'          => 0,
			'expirationDateFlag'     => $expiry ? 1 : 0,
			'instockBatchFlag'       => 0,
			'nameCn'                 => (string) ( '' !== (string) ( $data['extra']['name_cn'] ?? '' ) ? $data['extra']['name_cn'] : $data['name'] ),
			'goodsLink'              => $data['url'],
			'barcodeList'            => array() !== $data['barcodes'] ? $data['barcodes'] : array( $data['sku'] ),
			'salesPlatformGoodsList' => array(
				array(
					'salesPlatformCode' => $this->account->get_sales_platform_code(),
					'goodsCode'         => $data['sku'],
					'goodsName'         => mb_substr( $data['name'], 0, 200 ),
				),
			),
			'regInfoList'            => array( $reg ),
			'customerCode'           => $this->account->get_customer_code(),
			'operatorAccount'        => $this->account->get_operator_account(),
			'systemCode'             => $this->account->get_system_code(),
			'pin'                    => $this->account->get_operator_account(),
		);

		if ( $expiry ) {
			$payload['shelfLifeDays'] = $data['shelf_life_days'];
		}

		if ( '' !== $data['origin_country'] ) {
			$payload['originCountry'] = $data['origin_country'];
		}

		if ( array() !== $data['images'] ) {
			$payload['goodsImgList'] = array_slice( $data['images'], 0, 10 );
		}

		$result = $this->transport->call( Endpoints::PATH_REGISTER_GOODS, $payload, false );

		return is_scalar( $result ) ? (string) $result : '';
	}

	/**
	 * Processing state, JDL order number, waybills and carrier tracking numbers.
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the call fails.
	 */
	public function get_order_status( string $reference ): OrderStatus {
		$this->assert_account();

		$data = $this->transport->call( Endpoints::PATH_ORDER_STATUS, $this->order_payload( $reference ) );

		if ( ! is_array( $data ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_NOT_FOUND, 'JD Logistics has no status for this order.' ) );
		}

		$waybill = isset( $data['openAsyncOrderWaybillInfoResponse'] ) && is_array( $data['openAsyncOrderWaybillInfoResponse'] ) ? $data['openAsyncOrderWaybillInfoResponse'] : array();
		$code    = isset( $data['asyncOrderStatus'] ) ? (int) $data['asyncOrderStatus'] : -1;

		return new OrderStatus(
			(string) ( $data['customerOrderNo'] ?? $reference ),
			self::ASYNC_STATES[ $code ] ?? OrderStatus::STATE_UNKNOWN,
			(string) ( $data['jdOrderNo'] ?? '' ),
			self::string_list( $waybill, 'jdWaybillNoList', 'jdWaybillNo' ),
			self::string_list( $waybill, 'trackingNoList', 'trackingNo' ),
			(string) ( $data['reason'] ?? '' )
		);
	}

	/**
	 * Cancels an outbound order. JDL answers with the number of orders affected; zero means
	 * the order could not be cancelled (typically, it is already being picked).
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the order cannot be cancelled.
	 */
	public function cancel_outbound_order( string $reference ): void {
		$this->assert_account();

		$affected = $this->transport->call( Endpoints::PATH_CANCEL_OUTBOUND, $this->order_payload( $reference ), false );

		if ( is_numeric( $affected ) && (int) $affected < 1 ) {
			throw new ApiException( new ApiError( ApiError::CODE_NOT_CANCELLABLE, 'JD Logistics did not cancel the order; it may already be in progress.' ) );
		}
	}

	/**
	 * Parcel events for an order, oldest first.
	 *
	 * @param string $reference Merchant order reference.
	 * @return TrackingEvent[]
	 * @throws ApiException When the call fails.
	 */
	public function get_tracking( string $reference ): array {
		$this->assert_account();

		$data = $this->transport->call( Endpoints::PATH_TRACE, $this->order_payload( $reference ) );
		$info = is_array( $data ) && isset( $data['waybillTraceInfomation'] ) && is_array( $data['waybillTraceInfomation'] ) ? $data['waybillTraceInfomation'] : array();
		$map  = isset( $info['waybillPackTraceMap'] ) && is_array( $info['waybillPackTraceMap'] ) ? $info['waybillPackTraceMap'] : array();

		$events = array();

		foreach ( $map as $parcel_events ) {
			if ( ! is_array( $parcel_events ) ) {
				continue;
			}

			foreach ( $parcel_events as $raw ) {
				if ( is_array( $raw ) ) {
					$event = $this->tracking_event( $raw );
					if ( null !== $event ) {
						$events[] = $event;
					}
				}
			}
		}

		usort(
			$events,
			static function ( TrackingEvent $a, TrackingEvent $b ): int {
				return $a->get_occurred_at() <=> $b->get_occurred_at();
			}
		);

		return $events;
	}

	/**
	 * Stock per batch, with expiry dates, read across pages and in chunks of 20 SKUs.
	 *
	 * @param string   $warehouse_code Warehouse code.
	 * @param string[] $skus           Merchant SKUs; empty for every SKU.
	 * @return StockBatch[]
	 * @throws ApiException When the call fails.
	 */
	public function list_stock_batches( string $warehouse_code, array $skus = array() ): array {
		$this->assert_account();

		$chunks  = array() === $skus ? array( array() ) : array_chunk( array_values( array_unique( array_map( 'strval', $skus ) ) ), self::STOCK_SKUS_PER_QUERY );
		$batches = array();

		foreach ( $chunks as $chunk ) {
			$page = 1;

			do {
				$payload = array_merge(
					array(
						'page'           => $page,
						'pageSize'       => 100,
						'warehouseCode'  => $warehouse_code,
						'cargoOwnerCode' => $this->account->get_cargo_owner_code(),
						'showZeroStock'  => 0,
						'systemType'     => self::SYSTEM_TYPE_MERCHANT,
					),
					$this->account->common_fields()
				);

				if ( array() !== $chunk ) {
					$payload['customerGoodsIdList'] = $chunk;
				}

				$data  = $this->transport->call( Endpoints::PATH_STOCK_BATCHES, $payload );
				$rows  = self::stock_rows( $data );
				$pages = is_array( $data ) && isset( $data['pages'] ) ? (int) $data['pages'] : 1;

				foreach ( $rows as $row ) {
					if ( is_array( $row ) && $this->is_own_stock_row( $row ) ) {
						$batches[] = self::stock_batch( $row, $warehouse_code );
					}
				}

				++$page;
				if ( $page <= $pages && $page > self::STOCK_MAX_PAGES ) {
					// Stopping here would set the products on the unread pages to zero.
					throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, sprintf( 'The warehouse listed more stock than %d pages.', self::STOCK_MAX_PAGES ) ) );
				}
			} while ( $page <= $pages );
		}

		return $batches;
	}

	/**
	 * The rows of one stock page. A "successful" answer without them is treated as an error,
	 * never as an empty warehouse, so the stock sync cannot set every product to zero; only
	 * an explicit empty page (rows [] or total 0) means no stock.
	 *
	 * @param mixed $data The data of the answer.
	 * @return array<int, mixed>
	 * @throws ApiException When the rows are missing.
	 */
	private static function stock_rows( $data ): array {
		if ( is_array( $data ) && isset( $data['rows'] ) && is_array( $data['rows'] ) ) {
			return $data['rows'];
		}

		if ( is_array( $data ) && array_key_exists( 'total', $data ) && 0 === (int) $data['total'] ) {
			return array();
		}

		throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, 'The warehouse answered the stock query without its rows.' ) );
	}

	/**
	 * Whether a stock row is this account's. On a shared account the warehouse may list the
	 * same SKU code for other customers or cargo owners; a row without those codes is kept.
	 *
	 * @param array<string, mixed> $row Stock row.
	 */
	private function is_own_stock_row( array $row ): bool {
		$customer = (string) ( $row['customerCode'] ?? '' );
		$owner    = (string) ( $row['cargoOwnerCode'] ?? '' );

		if ( '' !== $customer && '' !== $this->account->get_customer_code() && $customer !== $this->account->get_customer_code() ) {
			return false;
		}

		return '' === $owner || '' === $this->account->get_cargo_owner_code() || $owner === $this->account->get_cargo_owner_code();
	}

	/**
	 * Batches an order was shipped from, from the outbound order detail (queryoutstocklist).
	 * Each goods line lists the batches it was picked from (batchAttrDtoList).
	 *
	 * @param string $reference      Merchant order reference (customerOrderNo).
	 * @param string $warehouse_code Warehouse the order was sent to.
	 * @return ShippedBatch[]
	 * @throws ApiException When the call fails.
	 */
	public function shipped_batches( string $reference, string $warehouse_code ): array {
		$this->assert_account();

		$data = $this->transport->call(
			Endpoints::PATH_OUTBOUND_DETAIL,
			array_merge(
				array(
					'pageNo'          => 1,
					'pageSize'        => 20,
					'warehouseCode'   => $warehouse_code,
					'customerOrderNo' => $reference,
				),
				$this->account->common_fields()
			)
		);

		$rows    = is_array( $data ) && isset( $data['rows'] ) && is_array( $data['rows'] ) ? $data['rows'] : array();
		$batches = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || (string) ( $row['customerOrderNo'] ?? '' ) !== $reference ) {
				continue;
			}

			foreach ( (array) ( $row['goodsDtoList'] ?? array() ) as $goods ) {
				if ( ! is_array( $goods ) ) {
					continue;
				}

				foreach ( (array) ( $goods['batchAttrDtoList'] ?? array() ) as $attr ) {
					if ( is_array( $attr ) ) {
						$batches[] = self::shipped_batch( (string) ( $goods['customerGoodsId'] ?? '' ), $attr );
					}
				}
			}
		}

		return $batches;
	}

	/**
	 * One shipped batch from a batchAttrDto.
	 *
	 * The batchAttrType field says what batchAttrValue holds: a date (ProductDate, InstockDate,
	 * ExpirationDate, ExpiryDate), a packaging lot (PackageBatchNum), or a date and a lot
	 * separated by a comma (e.g. ExpiryDate_PackageBatchNum). For ProductDate, expiryDate
	 * carries the expiry.
	 *
	 * @param string               $sku  Merchant SKU of the goods line.
	 * @param array<string, mixed> $attr batchAttrDto.
	 */
	private static function shipped_batch( string $sku, array $attr ): ShippedBatch {
		$type  = (string) ( $attr['batchAttrType'] ?? '' );
		$parts = array_map( 'trim', explode( ',', (string) ( $attr['batchAttrValue'] ?? '' ) ) );
		$lot   = '';

		if ( false !== strpos( $type, 'PackageBatchNum' ) ) {
			$lot = (string) end( $parts );
		}

		$expiry = 0 === strpos( $type, 'ExpirationDate' ) || 0 === strpos( $type, 'ExpiryDate' )
			? self::date_only( $parts[0] ?? '' )
			: self::date_only( $attr['expiryDate'] ?? null );

		$quantity = (int) ( $attr['realOutstockQuantity'] ?? 0 );

		return new ShippedBatch(
			$sku,
			(string) ( $attr['batchNo'] ?? '' ),
			$expiry,
			$lot,
			$quantity > 0 ? $quantity : (int) ( $attr['quantity'] ?? 0 )
		);
	}

	/**
	 * Builds a stock batch from one stock row.
	 *
	 * @param array<string, mixed> $row            Stock row.
	 * @param string               $warehouse_code Warehouse asked for.
	 */
	private static function stock_batch( array $row, string $warehouse_code ): StockBatch {
		$level = isset( $row['level'] ) ? (int) $row['level'] : 0;
		$state = isset( $row['shelfLifeState'] ) ? (int) $row['shelfLifeState'] : 0;
		$lock  = (int) ( $row['operatorLockQuantity'] ?? 0 ) + (int) ( $row['inventoryLockQuantity'] ?? 0 );

		return new StockBatch(
			(string) ( $row['customerGoodsId'] ?? '' ),
			(string) ( $row['warehouseCode'] ?? $warehouse_code ),
			(string) ( $row['batchNo'] ?? '' ),
			self::QUALITY_LEVELS[ $level ] ?? StockBatch::QUALITY_UNKNOWN,
			self::SHELF_LIFE_STATES[ $state ] ?? StockBatch::SHELF_LIFE_UNKNOWN,
			self::date_only( $row['expiryDate'] ?? $row['expirationDateValue'] ?? null ),
			self::date_only( $row['productDateValue'] ?? null ),
			(string) ( $row['packageBatchNumValue'] ?? '' ),
			(int) ( $row['stockQuantity'] ?? 0 ),
			(int) ( $row['totalQuantity'] ?? 0 ),
			(int) ( $row['preoccupiedQuantity'] ?? 0 ) + $lock
		);
	}

	/**
	 * Parses the yyyy-mm-dd part of a JDL date value, or null.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function date_only( $value ): ?DateTimeImmutable {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d{4}-\d{2}-\d{2})/', $value, $matches ) ) {
			return null;
		}

		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $matches[1], new DateTimeZone( 'UTC' ) );

		return false === $date ? null : $date;
	}

	/**
	 * One page of the warehouse list.
	 *
	 * @param int $page      Page number, from 1.
	 * @param int $page_size Rows per page, 1-100.
	 * @return array<string, mixed>
	 * @throws ApiException When the call fails.
	 */
	private function query_warehouses( int $page, int $page_size ): array {
		$data = $this->transport->call(
			Endpoints::PATH_WAREHOUSES,
			array_merge(
				array(
					'pageNo'   => $page,
					'pageSize' => $page_size,
				),
				$this->account->common_fields()
			)
		);

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Payload for calls that identify an order by its reference.
	 *
	 * @param string $reference Merchant order reference.
	 * @return array<string, string>
	 */
	private function order_payload( string $reference ): array {
		return array_merge( $this->account->common_fields(), array( 'customerOrderNo' => $reference ) );
	}

	/**
	 * Fails early when the account codes are missing.
	 *
	 * @throws ApiException When a code is missing.
	 */
	private function assert_account(): void {
		if ( ! $this->account->is_complete() ) {
			throw new ApiException( new ApiError( ApiError::CODE_CONFIGURATION, 'The JD Logistics customer code, cargo owner code, system code and operator account are all required.' ) );
		}
	}

	/**
	 * Builds a tracking event from one trace entry, or null when it has no usable time.
	 *
	 * @param array<string, mixed> $raw Trace entry.
	 */
	private function tracking_event( array $raw ): ?TrackingEvent {
		$time = (string) ( $raw['operateTime'] ?? '' );

		if ( '' === $time ) {
			return null;
		}

		$zone = (string) ( $raw['operateTimeZone'] ?? '' );

		try {
			$occurred_at = new DateTimeImmutable( $time, new DateTimeZone( 1 === preg_match( '/^[+-]\d{2}:\d{2}$/', $zone ) ? $zone : '+08:00' ) );
		} catch ( Exception $e ) {
			return null;
		}

		$code     = (string) ( $raw['eventCode'] ?? '' );
		$location = implode(
			', ',
			array_filter(
				array( (string) ( $raw['operateCity'] ?? '' ), (string) ( $raw['operateCountry'] ?? '' ) ),
				static function ( string $part ): bool {
					return '' !== $part;
				}
			)
		);

		return new TrackingEvent(
			$occurred_at->setTimezone( new DateTimeZone( 'UTC' ) ),
			$this->tracking_map->status_for( $code ),
			(string) ( $raw['eventDescription'] ?? $raw['eventName'] ?? '' ),
			$location,
			$code,
			(string) ( $raw['trackingNo'] ?? '' )
		);
	}

	/**
	 * Reads a list of strings that JDL may send as an array, a single value or both.
	 *
	 * @param array<string, mixed> $data   Source object.
	 * @param string               $list_key   Key of the list.
	 * @param string               $single_key Key of the single value.
	 * @return string[]
	 */
	private static function string_list( array $data, string $list_key, string $single_key ): array {
		$values = array();

		if ( isset( $data[ $list_key ] ) && is_array( $data[ $list_key ] ) ) {
			foreach ( $data[ $list_key ] as $value ) {
				if ( is_scalar( $value ) ) {
					$values[] = (string) $value;
				} elseif ( is_array( $value ) && isset( $value[ $single_key ] ) && is_scalar( $value[ $single_key ] ) ) {
					$values[] = (string) $value[ $single_key ];
				}
			}
		}

		if ( isset( $data[ $single_key ] ) && is_scalar( $data[ $single_key ] ) ) {
			$values[] = (string) $data[ $single_key ];
		}

		return $values;
	}

	/**
	 * Transliterates the recipient name to ASCII: carriers downstream of the warehouse have
	 * been seen to reject accented names. Filterable for warehouses that accept them.
	 *
	 * @param string $name Recipient name.
	 */
	private static function ascii_name( string $name ): string {
		/**
		 * Filters whether the recipient name is transliterated to ASCII.
		 *
		 * @since 0.1.0
		 *
		 * @param bool $ascii Whether to transliterate.
		 * @return bool Whether to transliterate.
		 */
		if ( ! apply_filters( 'wfjdl_ascii_recipient_name', true ) ) {
			return $name;
		}

		return mb_substr( remove_accents( $name ), 0, 100 );
	}
}
