<?php
/**
 * JD Logistics fulfiller adapter.
 *
 * @package Wareferry\JDL
 */

namespace Wareferry\JDL\Fulfiller;

use Wareferry\JDL\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\JDL\Core\Fulfiller\FulfillerInterface;
use Wareferry\JDL\Core\Http\LoggingHttpClient;
use Wareferry\JDL\Core\Http\WpHttpClient;
use Wareferry\JDL\Core\Support\Logger;
use Wareferry\JDL\Fulfiller\Auth\Credentials;
use Wareferry\JDL\Fulfiller\Auth\Signer;
use Wareferry\JDL\Fulfiller\Lop\LopTransport;

defined( 'ABSPATH' ) || exit;

/**
 * Plugs JD Logistics' Fulfillment Center API into the shared core.
 */
final class JdlFulfiller implements FulfillerInterface {

	/**
	 * Fulfiller id.
	 */
	public function id(): string {
		return 'jdl';
	}

	/**
	 * Fulfiller brand name.
	 */
	public function name(): string {
		return 'JD Logistics';
	}

	/**
	 * Plugin name.
	 */
	public function plugin_name(): string {
		return 'Wareferry for JD Logistics';
	}

	/**
	 * JDL's customerOrderNo takes up to 50 characters.
	 */
	public function reference_max_length(): int {
		return 50;
	}

	/**
	 * Credentials and FOP account fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function settings_fields(): array {
		return array(
			'jdl_title'           => array(
				'title'       => __( 'JD Logistics account', 'wareferry-for-jd-logistics' ),
				'type'        => 'title',
				'description' => __( 'Create an application on JDL\'s open platform (open.cloud.jdl.com), subscribe it to the Fulfillment Center solution and authorise it with your JD FOP account. The account codes come from your JDL account manager.', 'wareferry-for-jd-logistics' ),
			),
			'environment'         => array(
				'title'   => __( 'Environment', 'wareferry-for-jd-logistics' ),
				'type'    => 'select',
				'default' => Credentials::ENV_SANDBOX,
				'options' => array(
					Credentials::ENV_SANDBOX    => __( 'Pre-production (testing)', 'wareferry-for-jd-logistics' ),
					Credentials::ENV_PRODUCTION => __( 'Production', 'wareferry-for-jd-logistics' ),
				),
			),
			'site'                => array(
				'title'       => __( 'JDL site', 'wareferry-for-jd-logistics' ),
				'type'        => 'select',
				'default'     => Credentials::SITE_US,
				'options'     => array(
					Credentials::SITE_US => __( 'US site', 'wareferry-for-jd-logistics' ),
					Credentials::SITE_EU => __( 'EU site', 'wareferry-for-jd-logistics' ),
				),
				'description' => __( 'The site your JDL open platform account belongs to.', 'wareferry-for-jd-logistics' ),
			),
			'app_key'             => array(
				'title' => __( 'App Key', 'wareferry-for-jd-logistics' ),
				'type'  => 'text',
			),
			'app_secret'          => array(
				'title' => __( 'App Secret', 'wareferry-for-jd-logistics' ),
				'type'  => 'password',
			),
			'access_token'        => array(
				'title'       => __( 'Access token', 'wareferry-for-jd-logistics' ),
				'type'        => 'password',
				'description' => __( 'From authorising the application with your JD FOP account. It lasts one year in production and three days in pre-production. Leave empty for partner applications.', 'wareferry-for-jd-logistics' ),
			),
			'customer_code'       => array(
				'title' => __( 'Customer code', 'wareferry-for-jd-logistics' ),
				'type'  => 'text',
			),
			'cargo_owner_code'    => array(
				'title' => __( 'Cargo owner code', 'wareferry-for-jd-logistics' ),
				'type'  => 'text',
			),
			'system_code'         => array(
				'title' => __( 'System code', 'wareferry-for-jd-logistics' ),
				'type'  => 'text',
			),
			'operator_account'    => array(
				'title'       => __( 'Operator account', 'wareferry-for-jd-logistics' ),
				'type'        => 'text',
				'description' => __( 'Recorded by JDL with each operation.', 'wareferry-for-jd-logistics' ),
			),
			'sales_platform_code' => array(
				'title'       => __( 'Sales platform code', 'wareferry-for-jd-logistics' ),
				'type'        => 'text',
				'description' => __( 'Only to register products at JDL from the store: the sales platform set up in your JDL customer account.', 'wareferry-for-jd-logistics' ),
			),
			'import_country'      => array(
				'title'       => __( 'Country of import', 'wareferry-for-jd-logistics' ),
				'type'        => 'text',
				'description' => __( 'Only to register products: two-letter code of the country your JDL warehouse imports into (e.g. US, NL).', 'wareferry-for-jd-logistics' ),
			),
		);
	}

	/**
	 * Secret keys.
	 *
	 * @return string[]
	 */
	public function secret_fields(): array {
		return array( 'app_secret', 'access_token' );
	}

	/**
	 * Builds the real client from the stored settings.
	 *
	 * @param array<string, string> $settings Stored settings and secrets.
	 * @param Logger                $logger   Logger for API traffic.
	 */
	public function create_client( array $settings, Logger $logger ): FulfilmentClientInterface {
		$environment = Credentials::ENV_PRODUCTION === ( $settings['environment'] ?? '' ) ? Credentials::ENV_PRODUCTION : Credentials::ENV_SANDBOX;
		$site        = Credentials::SITE_EU === ( $settings['site'] ?? '' ) ? Credentials::SITE_EU : Credentials::SITE_US;

		$credentials = new Credentials(
			$environment,
			$settings['app_key'] ?? '',
			$settings['app_secret'] ?? '',
			$settings['access_token'] ?? '',
			$site,
			Signer::ALGORITHM_MD5_SALT
		);

		$account = new FopAccount(
			$settings['customer_code'] ?? '',
			$settings['cargo_owner_code'] ?? '',
			$settings['system_code'] ?? '',
			$settings['operator_account'] ?? '',
			$settings['sales_platform_code'] ?? '',
			$settings['import_country'] ?? ''
		);

		// JDL's own SDKs identify themselves as lop-http/<language>.
		$http = new LoggingHttpClient( new WpHttpClient( 'lop-http/php wareferry-for-jd-logistics/' . WFJDL_VERSION ), $logger );

		return new JdlClient( new LopTransport( $credentials, $http ), $account );
	}

	/**
	 * Words that identify a JDL connector in a REST key description.
	 *
	 * @return string[]
	 */
	public function pull_connector_hints(): array {
		return array( 'jdl', 'jd logistics', 'jingdong', 'ifop', 'fop' );
	}

	/**
	 * Privacy destination.
	 */
	public function privacy_destination(): string {
		return __( 'JD Logistics\' open platform gateway for your account\'s site (United States or European Union)', 'wareferry-for-jd-logistics' );
	}
}
