<?php
/**
 * Logger class for plugin activity
 *
 * @package    DuplicateJobPrevention
 * @subpackage DuplicateJobPrevention/includes/core
 */

namespace DuplicateJobPrevention\Core;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logger class.
 *
 * Handles all logging functionality for the plugin.
 */
class Logger {

	/**
	 * Maximum number of lines to keep in the log file.
	 *
	 * @since 8.0.0
	 * @var   int
	 */
	private const LOG_MAX_LINES = 100;

	/**
	 * Get the path to the log file.
	 *
	 * @since  8.0.0
	 * @return string The absolute path to the log file.
	 */
	public static function get_log_path() {
		$upload_dir = wp_upload_dir();
		return $upload_dir['basedir'] . '/adp-plugin-log.log';
	}

	/**
	 * Write a message to the log file.
	 *
	 * @since 8.0.0
	 * @param string $message The message to log.
	 */
	public static function log( $message ) {
		$log_file  = self::get_log_path();
		$max_lines = self::LOG_MAX_LINES;

		$log_dir = dirname( $log_file );

		// Create log directory if it doesn't exist.
		if ( ! is_dir( $log_dir ) && ! wp_mkdir_p( $log_dir ) ) {
			return; // Cannot create log directory.
		}

		// Check if directory is writable.
		if ( ! wp_is_writable( $log_dir ) ) {
			return; // Log directory not writable.
		}

		// Read existing log lines.
		$lines = array();
		if ( file_exists( $log_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$content = file_get_contents( $log_file );
			if ( false !== $content ) {
				$lines = explode( "\n", $content );
				$lines = array_filter( $lines ); // Remove empty lines.
			}
		}

		// Add new log entry with timestamp.
		$timestamp         = current_time( 'mysql' );
		$formatted_message = sprintf( '[%s] %s', $timestamp, $message );
		$lines[]           = $formatted_message;

		// Keep only the last N lines.
		if ( count( $lines ) > $max_lines ) {
			$lines = array_slice( $lines, - $max_lines );
		}

		// Write back to file.
		$content_to_write = implode( "\n", $lines ) . "\n";
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $log_file, $content_to_write, LOCK_EX );
	}

	/**
	 * Clear the log file.
	 *
	 * @since  8.0.0
	 * @return bool True on success, false on failure.
	 */
	public static function clear_log() {
		$log_file = self::get_log_path();

		if ( file_exists( $log_file ) && wp_is_writable( $log_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			return unlink( $log_file );
		}

		return false;
	}

	/**
	 * Get the contents of the log file.
	 *
	 * @since  8.0.0
	 * @return string The log file contents or empty string if file doesn't exist.
	 */
	public static function get_log_contents() {
		$log_file = self::get_log_path();

		if ( file_exists( $log_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$contents = file_get_contents( $log_file );
			return false !== $contents ? $contents : '';
		}

		return '';
	}
}
