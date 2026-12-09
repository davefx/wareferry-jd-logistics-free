<?php
/**
 * JDL trace event codes.
 *
 * @package Wareferry\JDL
 */

namespace Wareferry\JDL\Fulfiller;

use Wareferry\JDL\Core\Fulfilment\Dto\TrackingEvent;
use Wareferry\JDL\Core\Fulfilment\TrackingStatusMap;

defined( 'ABSPATH' ) || exit;

/**
 * The JDL trace event codes the plugin knows how to read.
 *
 * JDL's documentation does not publish the list yet (see docs/API-QUESTIONS.md). Only the
 * codes seen in the official examples are here.
 */
final class TrackingCodes {

	/**
	 * Code => status. COSH, "Parcel Data Received", appears in the trace API example.
	 */
	public const KNOWN = array(
		'COSH' => TrackingEvent::STATUS_CREATED,
	);

	/**
	 * A status map seeded with the known codes.
	 */
	public static function map(): TrackingStatusMap {
		return new TrackingStatusMap( self::KNOWN );
	}
}
