<?php
/**
 * LOP gateway transport.
 *
 * @package Wareferry\JDL
 */

namespace Wareferry\JDL\Fulfiller\Lop;

use DateTimeImmutable;
use DateTimeZone;
use Wareferry\JDL\Core\Fulfilment\ApiException;
use Wareferry\JDL\Fulfiller\Auth\Credentials;
use Wareferry\JDL\Fulfiller\Auth\Signer;
use Wareferry\JDL\Core\Fulfilment\Dto\ApiError;
use Wareferry\JDL\Core\Http\HttpClientInterface;
use Wareferry\JDL\Core\Http\HttpResponse;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Sends one business call through JDL's open platform gateway and unwraps the answer.
 *
 * Request (per JDL's "Calling APIs without using SDK" guide):
 * - POST {base}{path}?LOP-DN=…&app_key=…&access_token=…&timestamp=…&v=2.0&sign=…&algorithm=…
 * - body: JSON array whose single element is the business request object;
 * - `timestamp` in GMT+8 (`yyyy-MM-dd HH:mm:ss`, at most 5 minutes off Beijing time), and the
 *   `lop-tz` header saying which offset it uses.
 *
 * Response, two shapes:
 * - gateway error: {"error_response": {"code": 29, "en_desc": "…", "zh_desc": "…"}};
 * - business result: {"code": 1000, "message": "…", "data": …, "requestId": "…"}, where 1000 is
 *   success, 2000 a parameter error, 3000 a business configuration error and 4000 a system
 *   error.
 */
final class LopTransport {

	/**
	 * Offset, in hours, of the timestamps we send (JDL's reference time zone).
	 */
	private const TZ_OFFSET = 8;

	private const MAX_ATTEMPTS = 3;
	private const TIMEOUT      = 20;

	/**
	 * Gateway error codes that mean the credentials are wrong, expired or not allowed.
	 * 137 (signature error) is almost always a wrong app secret.
	 */
	private const GATEWAY_AUTH_CODES = array( 19, 21, 29, 31, 137, 400, 403 );

	/**
	 * Gateway error codes that mean a failure on JDL's side.
	 */
	private const GATEWAY_SERVER_CODES = array( 43, 65, 66, 67, 90 );

	/**
	 * Gateway error codes about the timestamp (usually a wrong server clock).
	 */
	private const GATEWAY_CLOCK_CODES = array( 470, 471 );

	/**
	 * Credentials.
	 *
	 * @var Credentials
	 */
	private Credentials $credentials;

	/**
	 * HTTP client.
	 *
	 * @var HttpClientInterface
	 */
	private HttpClientInterface $http;

	/**
	 * Returns the current Unix time.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Waits between retries; receives the delay in milliseconds.
	 *
	 * @var callable(int): void
	 */
	private $sleeper;

	/**
	 * Constructor.
	 *
	 * @param Credentials                $credentials Credentials.
	 * @param HttpClientInterface        $http        HTTP client.
	 * @param (callable(): int)|null     $clock       Time source (tests pass their own).
	 * @param (callable(int): void)|null $sleeper     Waits between retries (tests pass their own).
	 */
	public function __construct( Credentials $credentials, HttpClientInterface $http, ?callable $clock = null, ?callable $sleeper = null ) {
		$this->credentials = $credentials;
		$this->http        = $http;
		$this->clock       = $clock ?? 'time';
		$this->sleeper     = $sleeper ?? static function ( int $milliseconds ): void {
			usleep( $milliseconds * 1000 );
		};
	}

	/**
	 * Calls an API and returns the `data` member of a successful answer.
	 *
	 * @param string               $path      API path (see Endpoints::PATH_*).
	 * @param array<string, mixed> $payload   Business request object.
	 * @param bool                 $retryable Whether repeating the call is harmless. Order creation is
	 *                                        not: a timeout may hide an order JDL did accept.
	 * @return mixed
	 * @throws ApiException When the call fails.
	 */
	public function call( string $path, array $payload, bool $retryable = true ) {
		$attempt = 0;

		while ( true ) {
			++$attempt;

			try {
				return $this->call_once( $path, $payload );
			} catch ( ApiException $e ) {
				if ( ! $retryable || $attempt >= self::MAX_ATTEMPTS || ! $e->get_error()->is_retryable() ) {
					throw $e;
				}

				( $this->sleeper )( 500 * ( 2 ** ( $attempt - 1 ) ) );
			}
		}
	}

	/**
	 * Builds the query string and body for a call (exposed for tests and the request log).
	 *
	 * @param string               $path    API path.
	 * @param array<string, mixed> $payload Business request object.
	 * @return array{url: string, body: string, headers: array<string, string>}
	 * @throws ApiException When the payload cannot be encoded.
	 */
	public function build_request( string $path, array $payload ): array {
		$body = wp_json_encode( array( $payload ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( ! is_string( $body ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, 'The request could not be encoded as JSON.' ) );
		}

		$timestamp = ( new DateTimeImmutable( '@' . (int) ( $this->clock )() ) )
			->setTimezone( new DateTimeZone( sprintf( '%+03d:00', self::TZ_OFFSET ) ) )
			->format( 'Y-m-d H:i:s' );

		$sign = Signer::sign(
			Signer::content(
				$this->credentials->get_app_secret(),
				$this->credentials->get_access_token(),
				$this->credentials->get_app_key(),
				$path,
				$body,
				$timestamp
			),
			$this->credentials->get_app_secret(),
			$this->credentials->get_algorithm()
		);

		$query = http_build_query(
			array(
				'LOP-DN'       => Endpoints::DOMAIN_FULFILLMENT_CENTER,
				'app_key'      => $this->credentials->get_app_key(),
				'access_token' => $this->credentials->get_access_token(),
				'timestamp'    => $timestamp,
				'v'            => Signer::VERSION,
				'sign'         => $sign,
				'algorithm'    => $this->credentials->get_algorithm(),
			)
		);

		return array(
			'url'     => Endpoints::base_url( $this->credentials->get_site(), $this->credentials->get_environment() ) . $path . '?' . $query,
			'body'    => $body,
			'headers' => array(
				'Content-Type' => 'application/json;charset=utf-8',
				'lop-tz'       => (string) self::TZ_OFFSET,
			),
		);
	}

	/**
	 * One attempt.
	 *
	 * @param string               $path    API path.
	 * @param array<string, mixed> $payload Business request object.
	 * @return mixed
	 * @throws ApiException When the call fails.
	 */
	private function call_once( string $path, array $payload ) {
		$request  = $this->build_request( $path, $payload );
		$response = $this->http->post( $request['url'], $request['headers'], $request['body'], self::TIMEOUT );

		return self::unwrap( $response );
	}

	/**
	 * Turns a raw response into the `data` member, or an exception.
	 *
	 * @param HttpResponse $response Raw response.
	 * @return mixed
	 * @throws ApiException When the response is an error or cannot be understood.
	 */
	public static function unwrap( HttpResponse $response ) {
		if ( $response->is_transport_failure() ) {
			throw new ApiException( new ApiError( ApiError::CODE_TRANSPORT, 'Could not reach JD Logistics: ' . $response->get_error() ) );
		}

		$status  = $response->get_status();
		$decoded = json_decode( $response->get_body(), true );

		if ( is_array( $decoded ) && isset( $decoded['error_response'] ) && is_array( $decoded['error_response'] ) ) {
			throw new ApiException( self::gateway_error( $decoded['error_response'], $status ) );
		}

		if ( is_array( $decoded ) && isset( $decoded['code'] ) ) {
			$code       = (int) $decoded['code'];
			$request_id = isset( $decoded['requestId'] ) ? (string) $decoded['requestId'] : '';

			if ( 1000 === $code ) {
				return $decoded['data'] ?? null;
			}

			$message = isset( $decoded['message'] ) ? (string) $decoded['message'] : 'JD Logistics rejected the request.';

			throw new ApiException( new ApiError( self::business_error_code( $code ), $message, $status, (string) $code, array(), $request_id ) );
		}

		if ( 429 === $status ) {
			throw new ApiException( new ApiError( ApiError::CODE_RATE_LIMITED, 'Too many requests to JD Logistics.', $status ) );
		}

		if ( $status >= 500 ) {
			throw new ApiException( new ApiError( ApiError::CODE_SERVER, 'JD Logistics returned a server error.', $status ) );
		}

		throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, 'Unexpected response from JD Logistics.', $status ) );
	}

	/**
	 * Maps a gateway error.
	 *
	 * @param array<string, mixed> $error  The error_response member.
	 * @param int                  $status HTTP status.
	 */
	private static function gateway_error( array $error, int $status ): ApiError {
		$code    = isset( $error['code'] ) ? (int) $error['code'] : 0;
		$message = isset( $error['en_desc'] ) && '' !== $error['en_desc'] ? (string) $error['en_desc'] : (string) ( $error['zh_desc'] ?? 'Gateway error.' );

		if ( in_array( $code, self::GATEWAY_AUTH_CODES, true ) ) {
			$normalised = ApiError::CODE_AUTHENTICATION;
		} elseif ( 2 === $code ) {
			$normalised = ApiError::CODE_RATE_LIMITED;
		} elseif ( in_array( $code, self::GATEWAY_SERVER_CODES, true ) ) {
			$normalised = ApiError::CODE_SERVER;
		} elseif ( in_array( $code, self::GATEWAY_CLOCK_CODES, true ) ) {
			$normalised = ApiError::CODE_CONFIGURATION;
			$message   .= ' (check the server clock)';
		} else {
			$normalised = ApiError::CODE_UNKNOWN;
		}

		return new ApiError( $normalised, $message, $status, 'gateway:' . $code );
	}

	/**
	 * Maps a business result code.
	 *
	 * @param int $code Result code (not 1000).
	 */
	private static function business_error_code( int $code ): string {
		switch ( $code ) {
			case 2000:
				return ApiError::CODE_VALIDATION;
			case 3000:
				return ApiError::CODE_CONFIGURATION;
			case 4000:
				return ApiError::CODE_SERVER;
			default:
				return ApiError::CODE_UNKNOWN;
		}
	}
}
