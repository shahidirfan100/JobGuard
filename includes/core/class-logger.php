<?php
/**
 * Logger class for plugin activity.
 *
 * @package DuplicateJobPrevention
 */

namespace DuplicateJobPrevention\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Maintains a small, non-autoloaded activity log. */
class Logger {
	/** @var string */
	private const OPTION_LOG = 'djp_activity_log';

	/** @var int */
	private const LOG_MAX_LINES = 100;

	/**
	 * Add a message to the capped activity log.
	 *
	 * @since 8.0.0
	 * @param string $message Message to log.
	 */
	public static function log( $message ) {
		$lines = get_option( self::OPTION_LOG, array() );
		$lines = is_array( $lines ) ? $lines : array();
		$lines[] = sprintf( '[%1$s] %2$s', current_time( 'mysql' ), sanitize_text_field( (string) $message ) );

		if ( count( $lines ) > self::LOG_MAX_LINES ) {
			$lines = array_slice( $lines, -self::LOG_MAX_LINES );
		}

		update_option( self::OPTION_LOG, $lines, false );
	}

	/** @return bool Whether the log option was deleted. */
	public static function clear_log() {
		return delete_option( self::OPTION_LOG );
	}

	/** @return string Log entries separated by newlines. */
	public static function get_log_contents() {
		$lines = get_option( self::OPTION_LOG, array() );
		return is_array( $lines ) ? implode( "\n", $lines ) : '';
	}
}
