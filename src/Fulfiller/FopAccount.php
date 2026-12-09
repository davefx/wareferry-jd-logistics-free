<?php
/**
 * Merchant account codes inside JDL's fulfilment platform (FOP).
 *
 * @package Wareferry\JDL
 */

namespace Wareferry\JDL\Fulfiller;

defined( 'ABSPATH' ) || exit;

/**
 * Business identifiers sent inside every request body.
 *
 * They are not secrets: JDL's account manager gives them to the merchant when the FOP
 * account is set up, and they identify whose stock and orders a request is about.
 */
final class FopAccount {

	/**
	 * Customer code (FOP customer, e.g. "KH…").
	 *
	 * @var string
	 */
	private string $customer_code;

	/**
	 * Cargo owner code (whose stock is shipped).
	 *
	 * @var string
	 */
	private string $cargo_owner_code;

	/**
	 * System code: identifies the calling system to JDL.
	 *
	 * @var string
	 */
	private string $system_code;

	/**
	 * Operator account recorded by JDL with each operation.
	 *
	 * @var string
	 */
	private string $operator_account;

	/**
	 * Sales platform code configured in the JDL customer (product registration).
	 *
	 * @var string
	 */
	private string $sales_platform_code;

	/**
	 * Country/region of import for registered products (product registration).
	 *
	 * @var string
	 */
	private string $import_country;

	/**
	 * Constructor.
	 *
	 * @param string $customer_code    Customer code.
	 * @param string $cargo_owner_code Cargo owner code.
	 * @param string $system_code      System code.
	 * @param string $operator_account    Operator account.
	 * @param string $sales_platform_code Sales platform code (product registration).
	 * @param string $import_country      Country of import (product registration).
	 */
	public function __construct( string $customer_code, string $cargo_owner_code, string $system_code, string $operator_account, string $sales_platform_code = '', string $import_country = '' ) {
		$this->sales_platform_code = trim( $sales_platform_code );
		$this->import_country      = strtoupper( trim( $import_country ) );
		$this->customer_code       = $customer_code;
		$this->cargo_owner_code    = $cargo_owner_code;
		$this->system_code         = $system_code;
		$this->operator_account    = $operator_account;
	}

	/**
	 * Customer code.
	 */
	public function get_customer_code(): string {
		return $this->customer_code;
	}

	/**
	 * Cargo owner code.
	 */
	public function get_cargo_owner_code(): string {
		return $this->cargo_owner_code;
	}

	/**
	 * System code.
	 */
	public function get_system_code(): string {
		return $this->system_code;
	}

	/**
	 * Operator account.
	 */
	public function get_operator_account(): string {
		return $this->operator_account;
	}

	/**
	 * Sales platform code for product registration.
	 */
	public function get_sales_platform_code(): string {
		return $this->sales_platform_code;
	}

	/**
	 * Country of import for product registration.
	 */
	public function get_import_country(): string {
		return $this->import_country;
	}

	/**
	 * Whether every code needed for order operations is present.
	 */
	public function is_complete(): bool {
		return '' !== $this->customer_code && '' !== $this->cargo_owner_code && '' !== $this->system_code && '' !== $this->operator_account;
	}

	/**
	 * The fields every FOP request repeats.
	 *
	 * @return array<string, string>
	 */
	public function common_fields(): array {
		return array(
			'customerCode'    => $this->customer_code,
			'operatorAccount' => $this->operator_account,
			'systemCode'      => $this->system_code,
		);
	}
}
