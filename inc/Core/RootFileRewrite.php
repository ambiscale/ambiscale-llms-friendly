<?php
/**
 * RootFileRewrite.php
 *
 * @package Ambiscale\LlmsFriendly\Core
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Core;

use Ambiscale\LlmsFriendly\Core\Security;
use Ambiscale\LlmsFriendly\Services\FilesystemService;

/**
 * RootFileRewrite Class
 *
 * Enables serving llms.txt and llms-full.txt from the root URL.
 */
class RootFileRewrite {

	/**
	 * Initialize the rewrite rules, query vars, and serve logic.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'add_rewrite_rules' ], 11 );
		add_filter( 'query_vars', [ __CLASS__, 'register_query_vars' ] );
		add_action( 'parse_request', [ __CLASS__, 'serve_llms_files' ] );
		
		// Try multiple hooks to ensure we catch the request.
		add_action( 'wp', [ __CLASS__, 'handle_llms_request' ], 1 );
		add_action( 'template_redirect', [ __CLASS__, 'handle_llms_request' ], 1 );
	}

	/**
	 * Adds rewrite rules for /llms.txt and /llms-full.txt
	 */
	public static function add_rewrite_rules(): void {
		add_rewrite_rule( '^llms\.txt$', 'index.php?llms_txt=1', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?llms_full_txt=1', 'top' );
	}

	/**
	 * Handle llms.txt and llms-full.txt requests using multiple WordPress hooks.
	 * This approach tries to catch requests as early as possible.
	 */
	public static function handle_llms_request(): void {
		// Prevent multiple executions.
		static $executed = false;
		if ( $executed ) {
			return;
		}
		
		// Get the request URI and sanitize it.
		$request_uri  = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		
		// Simple check: if URL contains our target files.
		if ( strpos( $request_path, 'llms.txt' ) !== false || strpos( $request_path, 'llms-full.txt' ) !== false ) {
			$executed = true;
			
			// Determine which file was requested.
			if ( strpos( $request_path, 'llms-full.txt' ) !== false ) {
				self::serve_file( 'llms-full.txt' );
			} else {
				self::serve_file( 'llms.txt' );
			}
		}
	}

	/**
	 * Ensure rewrite rules are properly registered, especially for Bedrock environments.
	 */
	public static function ensure_rewrite_rules(): void {
		global $wp_rewrite;
		
		// Check if our rules exist.
		$rules              = get_option( 'rewrite_rules' );
		$has_llms_rule      = isset( $rules['llms\.txt$'] );
		$has_llms_full_rule = isset( $rules['llms-full\.txt$'] );
		
		// If rules are missing, add them and flush.
		if ( ! $has_llms_rule || ! $has_llms_full_rule ) {
			self::add_rewrite_rules();
			self::flush_rewrites();
		}
	}

	/**
	 * Allow WordPress to recognize our custom query vars 'ambiscale_llms_txt' and 'ambiscale_llms_full_txt'.
	 *
	 * @param array $query_vars Existing query vars.
	 * @return array
	 */
	public static function register_query_vars( array $query_vars ): array {
		$query_vars[] = 'llms_txt';
		$query_vars[] = 'llms_full_txt';
		return $query_vars;
	}

	/**
	 * Intercept requests to ?llms_txt or ?llms_full_txt,
	 * and serve the respective file if it exists.
	 *
	 * @param \WP $wp The WP object, which contains query_vars for the current request.
	 */
	public static function serve_llms_files( \WP $wp ): void {
		if ( isset( $wp->query_vars['llms_txt'] ) ) {
			self::serve_file( 'llms.txt' );
		} elseif ( isset( $wp->query_vars['llms_full_txt'] ) ) {
			self::serve_file( 'llms-full.txt' );
		}
	}

	/**
	 * Serve the content of a given file from the plugin's export directory,
	 * or display a 404 if it's not found.
	 *
	 * @param string $filename For example 'llms.txt' or 'llms-full.txt'.
	 */
	public static function serve_file( string $filename ): void {
		// Rate limiting to prevent abuse.
		if ( ! Security::rate_limit_check( 'file_access_' . $filename, 60, 300 ) ) {
			status_header( 429 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'Too many requests. Please try again later.';
			exit;
		}

		$filepath = FilesystemService::get_llms_file_path( $filename );

		if ( file_exists( $filepath ) ) {
			Security::log_security_event( 'File served successfully', [
				'filename'  => $filename,
				'action'    => 'file_access_success',
				'file_size' => filesize( $filepath ),
			] );

			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Content-Length: ' . filesize( $filepath ) );
			
			// Stream the file in chunks to avoid memory exhaustion with large files.
			self::stream_file_output( $filepath );
		} else {
			Security::log_security_event( 'File not found', [
				'filename' => $filename,
				'action'   => 'file_access_404',
			] );

			status_header( 404 );
			nocache_headers();

			if ( function_exists( 'get_404_template' ) ) {
				include get_404_template();
			}
		}
		exit;
	}

	/**
	 * Flush WordPress rewrite rules—called on activation & deactivation hooks.
	 *
	 * @return void
	 */
	public static function flush_rewrites(): void {
		// Plugin activation/deactivation is an acceptable time to flush rewrite rules.
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.flush_rewrite_rules_flush_rewrite_rules
		flush_rewrite_rules();
	}

	/**
	 * Streams a file in chunks to avoid memory exhaustion.
	 *
	 * @param string $filepath The full path to the file to stream.
	 */
	private static function stream_file_output( string $filepath ): void {
		$chunk_size = 1024 * 1024; // 1MB chunks.
		
		// Direct file operations required for streaming - WP_Filesystem->get_contents() 
		// would load entire file into memory, defeating the purpose of chunked streaming.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = fopen( $filepath, 'rb' );

		if ( $handle ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_feof
			while ( ! feof( $handle ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				$buffer = fread( $handle, $chunk_size );
				if ( $buffer === false ) {
					break;
				}
				// Output plain text file content - no escaping needed for Content-Type: text/plain.
				// Content is pre-sanitized during file generation via MarkdownParser and other plugin methods.
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text file streaming with text/plain Content-Type
				echo $buffer;
				flush(); // Flush output buffer to ensure data is sent.
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $handle );
		}
	}
}
