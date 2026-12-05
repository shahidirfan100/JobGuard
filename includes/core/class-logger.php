<?php
/**
 * Logger class for plugin activity.
 *
 * @package JobGuard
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

	/**
	 * Import the last entries from the old, file-based activity log once.
	 * Keep the original file for rollback; never load an unbounded log.
	 */
	public static function migrate_legacy_log() {
		if ( get_option( 'djp_legacy_log_migrated' ) ) {
			return;
		}

		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['basedir'] ) ) {
			return;
		}

		$path = $uploads['basedir'] . '/adp-plugin-log.log';
		if ( ! is_link( $path ) && is_file( $path ) ) {
			if ( ! is_readable( $path ) ) {
				return;
			}
			$size = filesize( $path );
			if ( false === $size ) {
				return;
			}
			$offset = max( 0, $size - 65536 );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the bounded tail of a local legacy log.
			$raw = file_get_contents( $path, false, null, $offset, 65536 );
			if ( false === $raw ) {
				return;
			}
			if ( $offset > 0 ) {
				$newline = strpos( $raw, "\n" );
				$raw = false === $newline ? '' : substr( $raw, $newline + 1 );
			}
			$old     = array_filter( array_map( 'sanitize_text_field', explode( "\n", $raw ) ) );
			$current = get_option( self::OPTION_LOG, array() );
			$current = is_array( $current ) ? $current : array();
			$merged  = array_slice( array_merge( $old, $current ), -self::LOG_MAX_LINES );
			if ( $merged !== $current && ! update_option( self::OPTION_LOG, $merged, false ) ) {
				return;
			}
		}

		add_option( 'djp_legacy_log_migrated', 1, '', false );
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
