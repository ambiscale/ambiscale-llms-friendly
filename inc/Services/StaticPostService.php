<?php
/**
 * StaticPostService Class
 *
 * Handles efficient generation of individual .txt files for posts using
 * database-driven chunked processing and incremental updates.
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * StaticPostService Class
 *
 * Generates individual post files efficiently using database-driven approach
 * with chunked processing and incremental updates.
 */
class StaticPostService {

	/**
	 * Generation lock option key to prevent concurrent runs
	 */
	private const GENERATION_LOCK_OPTION = 'ambiscale_llms_friendly_static_generation_lock';

	/**
	 * Progress tracking option key
	 */
	private const PROGRESS_OPTION = 'ambiscale_llms_friendly_static_generation_progress';

	/**
	 * Generate all individual post files from synced database.
	 *
	 * @return array {
	 *     Array containing generation results.
	 *     
	 *     @type bool   $success     Whether generation was successful.
	 *     @type string $message     Result message.
	 *     @type int    $total_files Total files generated.
	 *     @type array  $post_types  Per-post-type results.
	 * }
	 */
	public static function generate_all_static_files(): array {
		global $wpdb;

		// Check if generation is already running.
		if ( self::is_generation_running() ) {
			return [
				'success' => false,
				'message' => __( 'Static post generation is already in progress.', 'ambiscale-llms-friendly' ),
			];
		}

		// Set generation lock.
		set_transient( self::GENERATION_LOCK_OPTION, time(), 300 ); // 5 minute lock.

		try {
			$options                      = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
			$should_export_static_content = filter_var( $options[ SettingsKeys::EXPORT_STATIC_POST_CONTENT ] ?? false, FILTER_VALIDATE_BOOLEAN );

			if ( ! $should_export_static_content ) {
				self::stop_generation();
				return [
					'success' => true,
					'message' => __( 'Static post content export is disabled.', 'ambiscale-llms-friendly' ),
				];
			}

			// Clean up existing static files directory.
			self::cleanup_static_files_directory();

			$posts_table = DatabaseService::get_posts_table();
			$chunk_size  = intval( $options[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] ?? 500 );

			// Get enabled post types.
			$enabled_post_types = PostSyncService::get_enabled_post_types();

			$total_files       = 0;
			$post_type_results = [];
			$overall_success   = true;

			foreach ( $enabled_post_types as $post_type ) {
				$result                          = self::generate_static_files_for_post_type( $post_type, $chunk_size );
				$post_type_results[ $post_type ] = $result;

				if ( $result['success'] ) {
					$total_files += $result['files_generated'];
				} else {
					$overall_success = false;
				}
			}

			self::stop_generation();

			$message = sprintf(
				/* translators: %d: number of files generated */
				_n(
					'Successfully generated %d static post file.',
					'Successfully generated %d static post files.',
					$total_files,
					'ambiscale-llms-friendly'
				),
				$total_files
			);

			if ( ! $overall_success ) {
				$message .= ' ' . __( 'Some post types encountered errors.', 'ambiscale-llms-friendly' );
			}

			return [
				'success'     => $overall_success,
				'message'     => $message,
				'total_files' => $total_files,
				'post_types'  => $post_type_results,
			];

		} catch ( Exception $e ) {
			self::stop_generation();
			return [
				'success' => false,
				'message' => sprintf(
					/* translators: %s: error message */
					__( 'Error generating static files: %s', 'ambiscale-llms-friendly' ),
					$e->getMessage()
				),
			];
		}
	}

	/**
	 * Generate static files for a specific post type using chunked processing.
	 *
	 * @param string $post_type  Post type slug.
	 * @param int    $chunk_size Number of posts to process per chunk.
	 * @return array Generation result for this post type.
	 */
	private static function generate_static_files_for_post_type( string $post_type, int $chunk_size ): array {
		global $wpdb;

		$posts_table     = DatabaseService::get_posts_table();
		$offset          = 0;
		$files_generated = 0;

		// Check total posts for this type.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_posts = $wpdb->get_var( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(*) FROM $posts_table WHERE post_type = %s",
			$post_type
		) );

		if ( 0 === $total_posts ) {
			return [
				'success'         => true,
				'files_generated' => 0,
				'message'         => sprintf(
					/* translators: %s: post type name */
					__( 'No posts found for post type %s.', 'ambiscale-llms-friendly' ),
					$post_type
				),
			];
		}

		// Process posts in chunks.
		while ( true ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$posts_data = $wpdb->get_results( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT post_id, post_type, post_title, post_content, post_excerpt, post_url, file_path FROM $posts_table WHERE post_type = %s ORDER BY post_id ASC LIMIT %d OFFSET %d",
				$post_type,
				$chunk_size,
				$offset
			), ARRAY_A );

			if ( empty( $posts_data ) ) {
				break;
			}

			// Process each post in this chunk.
			foreach ( $posts_data as $post_data ) {
				$result = self::generate_individual_static_file( $post_data );
				if ( $result['success'] ) {
					++$files_generated;
				}
			}

			$offset += $chunk_size;

			// Safety checks to prevent infinite loops and memory issues.
			if ( $offset > 20000 ) { // Generous limit for very large sites.
				break;
			}

			// Check memory usage.
			if ( function_exists( 'memory_get_usage' ) ) {
				$memory_used  = memory_get_usage( true );
				$memory_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
				$threshold    = 0.7; // 70% threshold.
				if ( $memory_used > ( $memory_limit * $threshold ) ) {
					break;
				}
			}
		}

		return [
			'success'         => true,
			'files_generated' => $files_generated,
			'message'         => sprintf(
				/* translators: %1$s: post type name, %2$d: number of files */
				__( 'Generated %2$d files for post type %1$s.', 'ambiscale-llms-friendly' ),
				$post_type,
				$files_generated
			),
		];
	}

	/**
	 * Generate individual static file for a single post.
	 *
	 * @param array $post_data Post data from synced database.
	 * @return array Generation result.
	 */
	public static function generate_individual_static_file( array $post_data ): array {
		try {
			// Check if we should generate this file.
			if ( ! self::should_generate_static_file( $post_data ) ) {
				return [
					'success' => true,
					'message' => __( 'Static file generation skipped for this post.', 'ambiscale-llms-friendly' ),
				];
			}

			// Generate content for the file.
			$content = self::get_static_file_content( $post_data );

			// Get file path.
			$file_path = $post_data['file_path'];
			if ( empty( $file_path ) ) {
				return [
					'success' => false,
					'message' => __( 'File path not found for post.', 'ambiscale-llms-friendly' ),
				];
			}

			// Extract subdirectory and filename from file path.
			$path_parts   = explode( '/', $file_path );
			$filename     = array_pop( $path_parts );
			$subdirectory = implode( '/', $path_parts );

			// Write file using FilesystemService.
			$write_result = FilesystemService::write_file( $filename, $content, $subdirectory );

			if ( $write_result ) {
				return [
					'success' => true,
					'message' => sprintf(
						/* translators: %s: file path */
						__( 'Static file generated: %s', 'ambiscale-llms-friendly' ),
						$file_path
					),
				];
			} else {
				return [
					'success' => false,
					'message' => sprintf(
						/* translators: %s: file path */
						__( 'Failed to write static file: %s', 'ambiscale-llms-friendly' ),
						$file_path
					),
				];
			}
		} catch ( Exception $e ) {
			return [
				'success' => false,
				'message' => sprintf(
					/* translators: %s: error message */
					__( 'Error generating static file: %s', 'ambiscale-llms-friendly' ),
					$e->getMessage()
				),
			];
		}
	}

	/**
	 * Update static file for a specific post (used by incremental updates).
	 *
	 * @param int $post_id Post ID.
	 * @return array Update result.
	 */
	public static function update_static_file_for_post( int $post_id ): array {
		global $wpdb;

		$options                      = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$should_export_static_content = filter_var( $options[ SettingsKeys::EXPORT_STATIC_POST_CONTENT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		if ( ! $should_export_static_content ) {
			// If static export is disabled, remove the file if it exists.
			return self::remove_static_file_for_post( $post_id );
		}

		$posts_table = DatabaseService::get_posts_table();

		// Get post data from synced database.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_data = $wpdb->get_row( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT post_id, post_type, post_title, post_content, post_excerpt, post_url, file_path FROM $posts_table WHERE post_id = %d",
			$post_id
		), ARRAY_A );

		if ( ! $post_data ) {
			return [
				'success' => false,
				'message' => __( 'Post not found in synced database.', 'ambiscale-llms-friendly' ),
			];
		}

		return self::generate_individual_static_file( $post_data );
	}

	/**
	 * Remove static file for a specific post.
	 *
	 * @param int $post_id Post ID.
	 * @return array Removal result.
	 */
	public static function remove_static_file_for_post( int $post_id ): array {
		global $wpdb;

		$posts_table = DatabaseService::get_posts_table();

		// Get file path from database.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$file_path = $wpdb->get_var( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT file_path FROM $posts_table WHERE post_id = %d",
			$post_id
		) );

		if ( empty( $file_path ) ) {
			return [
				'success' => true,
				'message' => __( 'No static file found for this post.', 'ambiscale-llms-friendly' ),
			];
		}

		$full_path = FilesystemService::get_export_dir() . $file_path;

		if ( file_exists( $full_path ) ) {
			$deleted = wp_delete_file( $full_path );
			if ( $deleted ) {
				// Also try to remove empty parent directory.
				$dir_path = dirname( $full_path );
				if ( is_dir( $dir_path ) && self::is_directory_empty( $dir_path ) ) {
					// Use WordPress filesystem API for directory removal.
					FilesystemService::remove_directory( $dir_path );
				}
				return [
					'success' => true,
					'message' => sprintf(
						/* translators: %s: file path */
						__( 'Static file removed: %s', 'ambiscale-llms-friendly' ),
						$file_path
					),
				];
			} else {
				return [
					'success' => false,
					'message' => sprintf(
						/* translators: %s: file path */
						__( 'Failed to remove static file: %s', 'ambiscale-llms-friendly' ),
						$file_path
					),
				];
			}
		}

		return [
			'success' => true,
			'message' => __( 'Static file already removed or does not exist.', 'ambiscale-llms-friendly' ),
		];
	}

	/**
	 * Determine if we should generate a static file for this post.
	 *
	 * @param array $post_data Post data from synced database.
	 * @return bool True if file should be generated.
	 */
	private static function should_generate_static_file( array $post_data ): bool {
		$options                      = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$should_export_static_content = filter_var( $options[ SettingsKeys::EXPORT_STATIC_POST_CONTENT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		// Check global setting.
		if ( $should_export_static_content ) {
			return true;
		}

		// Check individual post setting.
		$individual_markdown = get_post_meta( 
			(int) $post_data['post_id'], 
			SettingsKeys::METABOX_INDIVIDUAL_MARKDOWN_FILE, 
			true 
		);

		return filter_var( $individual_markdown, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Generate content for individual static file.
	 *
	 * @param array $post_data Post data from synced database.
	 * @return string File content in markdown format.
	 */
	private static function get_static_file_content( array $post_data ): string {
		return ContentBuilder::get_post_full_md_from_data( $post_data, false );
	}

	/**
	 * Check if generation is currently running.
	 *
	 * @return bool True if generation is running.
	 */
	private static function is_generation_running(): bool {
		$lock_time = get_transient( self::GENERATION_LOCK_OPTION );
		return false !== $lock_time;
	}

	/**
	 * Stop generation and clean up.
	 *
	 * @return void
	 */
	private static function stop_generation(): void {
		delete_transient( self::GENERATION_LOCK_OPTION );
		delete_transient( self::PROGRESS_OPTION );
	}

	/**
	 * Clean up static files directory.
	 *
	 * @return void
	 */
	public static function cleanup_static_files_directory(): void {
		$export_dir = FilesystemService::get_export_dir();
		
		// Get enabled post types to know which subdirectories to clean.
		$enabled_post_types = PostSyncService::get_enabled_post_types();
		
		foreach ( $enabled_post_types as $post_type ) {
			$post_type_dir = $export_dir . $post_type;
			if ( is_dir( $post_type_dir ) ) {
				self::remove_directory_contents( $post_type_dir );
			}
		}
	}

	/**
	 * Remove all contents of a directory.
	 *
	 * @param string $dir Directory path.
	 * @return void
	 */
	private static function remove_directory_contents( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$files = glob( $dir . '/*' );
		foreach ( $files as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Check if directory is empty.
	 *
	 * @param string $dir Directory path.
	 * @return bool True if directory is empty.
	 */
	private static function is_directory_empty( string $dir ): bool {
		if ( ! is_dir( $dir ) ) {
			return true;
		}

		$files = scandir( $dir );
		return count( $files ) <= 2; // Only . and .. entries.
	}

	/**
	 * Cleanup static files when the export setting is disabled.
	 *
	 * @return array Cleanup result.
	 */
	public static function cleanup_all_static_files(): array {
		try {
			self::cleanup_static_files_directory();
			
			return [
				'success' => true,
				'message' => __( 'All static post files have been cleaned up.', 'ambiscale-llms-friendly' ),
			];
		} catch ( Exception $e ) {
						return [
							'success' => false,
							'message' => sprintf(
								/* translators: %s: error message */
								__( 'Error cleaning up static files: %s', 'ambiscale-llms-friendly' ),
								$e->getMessage()
							),
						];
		}
	}
}
