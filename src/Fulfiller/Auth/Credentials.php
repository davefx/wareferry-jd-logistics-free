<?php
/**
 * API credentials.
 *
 * @package Wareferry\JDL
 */

namespace Wareferry\JDL\Fulfiller\Auth;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * The merchant's own credentials for the JDL open platform (LOP gateway).
 *
 * - App key and app secret: from the JDL console, per application.
 * - Access token: from the OAuth 2.0 authorisation of the merchant's FOP account; valid one
 *   year in production, three days in the pre-production environment. Partner applications
 *   send an empty token.
 * - Site: JDL runs separate gateways for its US and EU sites.
 *
 * Secrets are masked in var_dump/print_r output so they do not leak into logs by accident.
 */
final class Credentials {

	public const ENV_SANDBOX    = 'sandbox';
	public const ENV_PRODUCTION = 'production';

	public const SITE_US = 'us';
	public const SITE_EU = 'eu';

	/**
	 * Target environment.
	 *
	 * @var string
	 */
	private string $environment;

	/**
	 * Application key.
	 *
	 * @var string
	 */
	private string $app_key;

	/**
	 * Application secret.
	 *
	 * @var string
	 */
	private string $app_secret;

	/**
	 * OAuth access token (empty for partner applications).
	 *
	 * @var string
	 */
	private string $access_token;

	/**
	 * JDL site, one of the SITE_* constants.
	 *
	 * @var string
	 */
	private string $site;

	/**
	 * Signature algorithm, one of the Signer::ALGORITHM_* constants.
	 *
	 * @var string
	 */
	private string $algorithm;

	/**
	 * Constructor.
	 *
	 * @param string $environment  One of the ENV_* constants.
	 * @param string $app_key      Application key.
	 * @param string $app_secret   Application secret.
	 * @param string $access_token OAuth access token, or empty for partner applications.
	 * @param string $site         One of the SITE_* constants.
	 * @param string $algorithm    One of the Signer::ALGORITHM_* constants.
	 * @throws InvalidArgumentException On an unknown environment, site or algorithm.
	 */
	public function __construct( string $environment, string $app_key, string $app_secret, string $access_token = '', string $site = self::SITE_US, string $algorithm = Signer::ALGORITHM_MD5_SALT ) {
		if ( ! in_array( $environment, array( self::ENV_SANDBOX, self::ENV_PRODUCTION ), true ) ) {
			throw new InvalidArgumentException( sprintf( 'Unknown environment "%s".', $environment ) );
		}

		if ( ! in_array( $site, array( self::SITE_US, self::SITE_EU ), true ) ) {
			throw new InvalidArgumentException( sprintf( 'Unknown JDL site "%s".', $site ) );
		}

		if ( ! in_array( $algorithm, Signer::ALGORITHMS, true ) ) {
			throw new InvalidArgumentException( sprintf( 'Unsupported signature algorithm "%s".', $algorithm ) );
		}

		$this->environment  = $environment;
		$this->app_key      = $app_key;
		$this->app_secret   = $app_secret;
		$this->access_token = $access_token;
		$this->site         = $site;
		$this->algorithm    = $algorithm;
	}

	/**
	 * Target environment.
	 */
	public function get_environment(): string {
		return $this->environment;
	}

	/**
	 * Whether this targets the pre-production (sandbox) environment.
	 */
	public function is_sandbox(): bool {
		return self::ENV_SANDBOX === $this->environment;
	}

	/**
	 * Application key.
	 */
	public function get_app_key(): string {
		return $this->app_key;
	}

	/**
	 * Application secret.
	 */
	public function get_app_secret(): string {
		return $this->app_secret;
	}

	/**
	 * OAuth access token.
	 */
	public function get_access_token(): string {
		return $this->access_token;
	}

	/**
	 * JDL site.
	 */
	public function get_site(): string {
		return $this->site;
	}

	/**
	 * Signature algorithm.
	 */
	public function get_algorithm(): string {
		return $this->algorithm;
	}

	/**
	 * Whether the minimum credentials are present (the token is optional for partner apps).
	 */
	public function is_complete(): bool {
		return '' !== $this->app_key && '' !== $this->app_secret;
	}

	/**
	 * Masks a secret for display: keeps the last four characters at most.
	 *
	 * @param string $secret Secret to mask.
	 */
	public static function mask( string $secret ): string {
		$length = strlen( $secret );

		if ( 0 === $length ) {
			return '';
		}

		if ( $length <= 8 ) {
			return str_repeat( '•', $length );
		}

		return str_repeat( '•', $length - 4 ) . substr( $secret, -4 );
	}

	/**
	 * Debug representation with every secret masked.
	 *
	 * @return array<string, string>
	 */
	public function __debugInfo(): array {
		return array(
			'environment'  => $this->environment,
			'site'         => $this->site,
			'algorithm'    => $this->algorithm,
			'app_key'      => $this->app_key,
			'app_secret'   => self::mask( $this->app_secret ),
			'access_token' => self::mask( $this->access_token ),
		);
	}
}
