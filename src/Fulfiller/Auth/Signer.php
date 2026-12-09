<?php
/**
 * LOP gateway request signature.
 *
 * @package Wareferry\JDL
 */

namespace Wareferry\JDL\Fulfiller\Auth;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Signs requests to the JDL open platform gateway.
 *
 * Per JDL's "Calling APIs without using SDK" guide (iopen.jdl.com, doc 163116):
 *
 *     content = secret + "access_token" + token + "app_key" + key + "method" + path
 *             + "param_json" + body + "timestamp" + timestamp + "v" + "2.0" + secret
 *
 * where `path` is the API path and `body` the exact request body sent. The salted
 * algorithms (md5-salt) hash `content` and encode it as lowercase hex; the HMAC
 * algorithms key the HMAC with the app secret and encode it in Base64. sm3-salt is not
 * supported (PHP has no native SM3).
 */
final class Signer {

	public const ALGORITHM_MD5_SALT    = 'md5-salt';
	public const ALGORITHM_HMAC_MD5    = 'HMacMD5';
	public const ALGORITHM_HMAC_SHA1   = 'HMacSHA1';
	public const ALGORITHM_HMAC_SHA256 = 'HMacSHA256';
	public const ALGORITHM_HMAC_SHA512 = 'HMacSHA512';

	public const ALGORITHMS = array(
		self::ALGORITHM_MD5_SALT,
		self::ALGORITHM_HMAC_MD5,
		self::ALGORITHM_HMAC_SHA1,
		self::ALGORITHM_HMAC_SHA256,
		self::ALGORITHM_HMAC_SHA512,
	);

	/**
	 * Protocol version, fixed by JDL.
	 */
	public const VERSION = '2.0';

	private const HMAC_HASHES = array(
		self::ALGORITHM_HMAC_MD5    => 'md5',
		self::ALGORITHM_HMAC_SHA1   => 'sha1',
		self::ALGORITHM_HMAC_SHA256 => 'sha256',
		self::ALGORITHM_HMAC_SHA512 => 'sha512',
	);

	/**
	 * Builds the string to sign.
	 *
	 * @param string $app_secret   App secret.
	 * @param string $access_token Access token (empty for partner apps).
	 * @param string $app_key      App key.
	 * @param string $path         API path, e.g. /fop/open/servicebill/getorderstatus.
	 * @param string $body         Exact request body.
	 * @param string $timestamp    Timestamp exactly as sent, yyyy-MM-dd HH:mm:ss.
	 */
	public static function content( string $app_secret, string $access_token, string $app_key, string $path, string $body, string $timestamp ): string {
		return $app_secret
			. 'access_token' . $access_token
			. 'app_key' . $app_key
			. 'method' . $path
			. 'param_json' . $body
			. 'timestamp' . $timestamp
			. 'v' . self::VERSION
			. $app_secret;
	}

	/**
	 * Signs a string.
	 *
	 * @param string $content    String from content().
	 * @param string $app_secret App secret (the HMAC key).
	 * @param string $algorithm  One of the ALGORITHM_* constants.
	 * @throws InvalidArgumentException On an unsupported algorithm.
	 */
	public static function sign( string $content, string $app_secret, string $algorithm = self::ALGORITHM_MD5_SALT ): string {
		if ( self::ALGORITHM_MD5_SALT === $algorithm ) {
			return md5( $content );
		}

		if ( isset( self::HMAC_HASHES[ $algorithm ] ) ) {
			return base64_encode( hash_hmac( self::HMAC_HASHES[ $algorithm ], $content, $app_secret, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The gateway requires Base64 HMAC signatures.
		}

		throw new InvalidArgumentException( sprintf( 'Unsupported signature algorithm "%s".', $algorithm ) );
	}
}
