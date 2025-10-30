<?php
/**
 * FileContentManager.php
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

use Exception;
use Ambiscale\LlmsFriendly\Services\FilesystemService;
use Ambiscale\LlmsFriendly\Services\ContentBuilder;
use Ambiscale\LlmsFriendly\Services\PostSyncService;
use Ambiscale\LlmsFriendly\Services\DatabaseService;
use Ambiscale\LlmsFriendly\Services\IncrementalUpdateService;
use Ambiscale\LlmsFriendly\Services\StaticPostService;
use Ambiscale\LlmsFriendly\Admin\Notice;
use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Ambiscale\LlmsFriendly\Core\RootFileRewrite;

/**
 * FileContentManager Class
 *
 * This class is responsible for managing the content of the `llms.txt` and `llms-full.txt` files.
 *
 * It provides methods to generate various text files, such as `llms.txt` and `llms-full.txt`,
 * which contain information about posts in a Markdown format. The class utilizes the WordPress
 * filesystem API to write content to files and ensures proper encoding with UTF-8 BOM.
 */
class FileContentManager {


	/**
	 * Generate files using database-driven approach with incremental processing.
	 *
	 * This method generates LLMs related files using data from the synced database
	 * instead of querying WordPress posts directly. It respects user settings
	 * for which files to generate and processes them efficiently.
	 *
	 * @return array {
	 *     Array containing generation results.
	 *     
	 *     @type bool   $success Whether all enabled files were generated successfully.
	 *     @type string $message Result message with details.
	 *     @type array  $results Individual file generation results.
	 * }
	 */
	public static function save_all_files_from_database(): array {
		$options                      = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$generate_in_root             = filter_var( $options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );
		$should_generate_llms_full    = filter_var( $options[ SettingsKeys::GENERATE_LLMS_FULL_TXT ] ?? false, FILTER_VALIDATE_BOOLEAN );
		$should_export_static_content = filter_var( $options[ SettingsKeys::EXPORT_STATIC_POST_CONTENT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		$results         = [];
		$overall_success = true;

		// Clean up old export directory BEFORE generation if not using root mode and not exporting static content.
		// Only clean up if we're NOT generating in root AND NOT exporting static content.
		if ( ! $generate_in_root && ! $should_export_static_content ) {
			$export_dir = FilesystemService::get_export_dir();
			// Only remove if directory exists and is not root directory (safety check).
			if ( ! function_exists( 'get_home_path' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$home_path = get_home_path();
			if ( is_dir( $export_dir ) && $export_dir !== $home_path && $export_dir !== '/' ) {
				FilesystemService::remove_directory( $export_dir );
			}
		}

		// Always generate llms.txt.
		$llms_result         = self::save_llms_txt_from_database();
		$results['llms_txt'] = $llms_result;
		if ( ! $llms_result['success'] ) {
			$overall_success = false;
		}

		// Generate llms-full.txt only if enabled.
		if ( $should_generate_llms_full ) {
			$llms_full_result         = self::save_llms_full_txt_from_database();
			$results['llms_full_txt'] = $llms_full_result;
			if ( ! $llms_full_result['success'] ) {
				$overall_success = false;
			}
		}

		// Generate individual post files only if enabled.
		if ( $should_export_static_content ) {
			$posts_result     = self::save_llms_posts_from_database();
			$results['posts'] = $posts_result;
			if ( ! $posts_result['success'] ) {
				$overall_success = false;
			}
		}

		// Generate summary message.
		$generated_files = array_filter( $results, function ( $result ) {
			return $result['success'];
		} );

		$message = sprintf(
			/* translators: %d: number of files generated */
			_n(
				'Successfully generated %d file.',
				'Successfully generated %d files.',
				count( $generated_files ),
				'ambiscale-llms-friendly'
			),
			count( $generated_files )
		);

		if ( ! $overall_success ) {
			$failed_count = count( $results ) - count( $generated_files );
			$message     .= ' ' . sprintf(
				/* translators: %d: number of files that failed */
				_n(
					'%d file failed to generate.',
					'%d files failed to generate.',
					$failed_count,
					'ambiscale-llms-friendly'
				),
				$failed_count
			);
		}

		return [
			'success' => $overall_success,
			'message' => $message,
			'results' => $results,
		];
	}

	/**
	 * Clean up old LLMS files when the file location setting changes.
	 * This removes files from both root and export directory to prevent conflicts.
	 *
	 * @param array $old_options The old settings array (before update).
	 * @param array $new_options The new settings array (after update).
	 * @return void
	 */
	public static function cleanup_files_on_location_change( $old_options, $new_options ): void {
		// Ensure we're dealing with arrays and the keys we need actually exist.
		if ( ! is_array( $old_options ) || ! is_array( $new_options ) ) {
			return;
		}

		$old_generate_in_root = filter_var( $old_options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );
		$new_generate_in_root = filter_var( $new_options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		// If the setting changed, clean up files from the old location.
		if ( $old_generate_in_root !== $new_generate_in_root ) {
			global $wp_filesystem;
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			WP_Filesystem();

			$llms_files = [ 'llms.txt', 'llms-full.txt' ];

			if ( $old_generate_in_root ) {
				// Files were in root, remove them from root.
				$root_dir = FilesystemService::get_domain_dir();

				foreach ( $llms_files as $filename ) {
					$file_path = rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . $filename;
					if ( $wp_filesystem->exists( $file_path ) ) {
						$wp_filesystem->delete( $file_path );
					}
				}
			} else {
				// Files were in export directory, remove them from export directory.
				foreach ( $llms_files as $filename ) {
					$file_path = FilesystemService::get_export_dir() . $filename;
					if ( $wp_filesystem->exists( $file_path ) ) {
						$wp_filesystem->delete( $file_path );
					}
				}
			}

			// Flush rewrite rules when changing between root and rewrite mode.
			RootFileRewrite::flush_rewrites();
		}
	}

	/**
	 * Save the content of llms.txt using database-driven approach.
	 *
	 * @return array {
	 *     @type bool   $success Whether the file was saved successfully.
	 *     @type string $message Result message.
	 * }
	 */
	public static function save_llms_txt_from_database(): array {
		$file_name  = 'llms.txt';
		$start_time = time();
		
		try {
			// Track file generation in tracking table.
			self::update_file_tracking( 'llms_txt', 'generating', 0, 0 );
			
			// Initialize file with header.
			$header_content = ContentBuilder::get_header();
			$status         = self::write_file_content( $file_name, $header_content, false );
			if ( ! $status ) {
				self::update_file_tracking( 'llms_txt', 'failed', 0, 0 );
				return [
					'success' => false,
					'message' => __( 'Failed to write file header.', 'ambiscale-llms-friendly' ),
				];
			}
			
			// Process each post type in chunks.
			$enabled_post_types = PostSyncService::get_enabled_post_types();
			$total_posts        = 0;
			
			foreach ( $enabled_post_types as $post_type_slug ) {
				$type_result = self::append_post_type_content_with_positions( $file_name, $post_type_slug, 'short' );
				if ( ! $type_result['success'] ) {
					self::update_file_tracking( 'llms_txt', 'failed', 0, 0 );
					return $type_result;
				}
				$total_posts += $type_result['posts_count'];
				
				// Check execution time.
				if ( ( time() - $start_time ) >= 25 ) {
					break;
				}
			}
			
			// Add footer.
			$footer_content = ContentBuilder::get_footer();
			$status         = self::write_file_content( $file_name, $footer_content, true );
			if ( ! $status ) {
				self::update_file_tracking( 'llms_txt', 'failed', 0, 0 );
				return [
					'success' => false,
					'message' => __( 'Failed to write file footer.', 'ambiscale-llms-friendly' ),
				];
			}
			
			// Calculate final file size.
			$file_path = FilesystemService::get_llms_file_path( $file_name );
			$file_size = file_exists( $file_path ) ? filesize( $file_path ) : 0;
			
			// Update tracking with success.
			$generation_time = time() - $start_time;
			self::update_file_tracking( 'llms_txt', 'completed', $file_size, $total_posts, $generation_time );
			
			return [
				'success' => true,
				'message' => sprintf( 
					/* translators: %1$s: filename, %2$d: number of posts processed */
					__( '%1$s file generated successfully with %2$d posts.', 'ambiscale-llms-friendly' ), 
					$file_name,
					$total_posts
				),
			];
			
		} catch ( Exception $e ) {
			self::update_file_tracking( 'llms_txt', 'failed', 0, 0 );
			return [
				'success' => false,
				'message' => sprintf( 
					/* translators: %1$s: filename, %2$s: error message */
					__( 'Failed to generate %1$s file: %2$s', 'ambiscale-llms-friendly' ), 
					$file_name,
					$e->getMessage()
				),
			];
		}
	}



	/**
	 * Save the content of llms-full.txt using database-driven approach.
	 *
	 * @return array {
	 *     @type bool   $success Whether the file was saved successfully.
	 *     @type string $message Result message.
	 * }
	 */
	public static function save_llms_full_txt_from_database(): array {
		$file_name  = 'llms-full.txt';
		$start_time = time();

		try {
			// Track file generation in tracking table.
			self::update_file_tracking( 'llms_full_txt', 'generating', 0, 0 );
			
			// Initialize file with header.
			$header_content = ContentBuilder::get_header();
			$status         = self::write_file_content( $file_name, $header_content, false );
			if ( ! $status ) {
				self::update_file_tracking( 'llms_full_txt', 'failed', 0, 0 );
				return [
					'success' => false,
					'message' => __( 'Failed to write file header.', 'ambiscale-llms-friendly' ),
				];
			}
			
			// Process each post type in chunks with full content.
			$enabled_post_types = PostSyncService::get_enabled_post_types();
			$total_posts        = 0;
			
			foreach ( $enabled_post_types as $post_type_slug ) {
				$type_result = self::append_post_type_content_with_positions( $file_name, $post_type_slug, 'full' );
				if ( ! $type_result['success'] ) {
					self::update_file_tracking( 'llms_full_txt', 'failed', 0, 0 );
					return $type_result;
				}
				$total_posts += $type_result['posts_count'];
				
				// Check execution time (longer limit for full content generation).
				if ( ( time() - $start_time ) >= 45 ) {
					break;
				}
			}
			
			// Add footer.
			$footer_content = ContentBuilder::get_footer();
			$status         = self::write_file_content( $file_name, $footer_content, true );
			if ( ! $status ) {
				self::update_file_tracking( 'llms_full_txt', 'failed', 0, 0 );
				return [
					'success' => false,
					'message' => __( 'Failed to write file footer.', 'ambiscale-llms-friendly' ),
				];
			}
			
			// Calculate final file size.
			$file_path = FilesystemService::get_llms_file_path( $file_name );
			$file_size = file_exists( $file_path ) ? filesize( $file_path ) : 0;
			
			// Update tracking with success.
			$generation_time = time() - $start_time;
			self::update_file_tracking( 'llms_full_txt', 'completed', $file_size, $total_posts, $generation_time );
			
			return [
				'success' => true,
				'message' => sprintf( 
					/* translators: %1$s: filename, %2$d: number of posts processed */
					__( '%1$s file generated successfully with %2$d posts.', 'ambiscale-llms-friendly' ), 
					$file_name,
					$total_posts
				),
			];
			
		} catch ( Exception $e ) {
			self::update_file_tracking( 'llms_full_txt', 'failed', 0, 0 );
			return [
				'success' => false,
				'message' => sprintf( 
					/* translators: %1$s: filename, %2$s: error message */
					__( 'Failed to generate %1$s file: %2$s', 'ambiscale-llms-friendly' ), 
					$file_name,
					$e->getMessage()
				),
			];
		}
	}

	/**
	 * Save individual post files using database-driven approach.
	 * 
	 * This is a stub implementation for now. Individual post file generation
	 * will be implemented in a future step when static file export is enabled.
	 *
	 * @return array {
	 *     @type bool   $success Whether the files were saved successfully.
	 *     @type string $message Result message.
	 * }
	 */
	public static function save_llms_posts_from_database(): array {
		return StaticPostService::generate_all_static_files();
	}





	/**
	 * Print a notice whether a file was saved successfully or not.
	 *
	 * @param bool   $status   Whether the file was saved successfully.
	 * @param string $file_name The name of the file that was saved.
	 *
	 * @return void
	 */
	private static function set_saving_alert( bool $status, string $file_name ): void {
		if ( ! $status ) {
			Notice::add_error(
				sprintf(
					/* translators: %s: File name. */
					__( 'Failed to save %s file.', 'ambiscale-llms-friendly' ),
					$file_name
				)
			);
			return;
		}

		Notice::add_success(
			sprintf(
					/* translators: %s: File name. */
				__( '%s file saved successfully.', 'ambiscale-llms-friendly' ),
				$file_name
			)
		);
	}

	/**
	 * Remove previously generated files and old export directory when the export
	 * directory setting changes.
	 *
	 * @param array $old_options The old settings array (before update).
	 * @param array $new_options The new settings array (after update).
	 *
	 * @return void
	 */
	public static function remove_old_export_dir( $old_options, $new_options ): void {
		// Ensure we're dealing with arrays and the keys we need actually exist.
		if ( ! is_array( $old_options )
		|| ! is_array( $new_options )
		|| ! isset( $old_options[ SettingsKeys::EXPORT_DIRECTORY_PATH ], $new_options[ SettingsKeys::EXPORT_DIRECTORY_PATH ] )
		) {
			return;
		}

		$old_dir = $old_options[ SettingsKeys::EXPORT_DIRECTORY_PATH ];
		$new_dir = $new_options[ SettingsKeys::EXPORT_DIRECTORY_PATH ];

		// If old_dir is empty or hasn't changed, do nothing.
		if ( empty( $old_dir ) || $old_dir === $new_dir ) {
			return;
		}

		// Remove old export directory.
		$old_directory_path = FilesystemService::get_export_dir( $old_dir );
		FilesystemService::remove_directory( $old_directory_path );

		// If desired, create the new export directory, if it doesn't exist.
		$new_export_dir_path = FilesystemService::get_export_dir( $new_dir );
		if ( ! is_dir( $new_export_dir_path ) ) {
			wp_mkdir_p( $new_export_dir_path );
		}
	}

	/**
	 * Append post type content to file in chunks.
	 *
	 * @param string $file_name File name to append to.
	 * @param string $post_type_slug Post type slug to process.
	 * @param string $content_type Either 'short' or 'full'.
	 * @return array Result array with success status, message, and posts count.
	 */
	private static function append_post_type_content_chunked( string $file_name, string $post_type_slug, string $content_type ): array {
		global $wpdb;
		
		$posts_table = DatabaseService::get_posts_table();
		// Get chunk size from settings with default fallback.
		$options         = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$chunk_size      = intval( $options[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] ?? 500 );
		$offset          = 0;
		$posts_processed = 0;
		$content_written = false;
		
		// Get post type heading.
		$options               = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$alternative_title_key = sprintf( SettingsKeys::PT_ALTERNATIVE_TITLE, $post_type_slug );
		// Use custom heading if set, otherwise use simple capitalized slug to avoid WordPress post type loading.
		$custom_heading = ! empty( $options[ $alternative_title_key ] )
			? $options[ $alternative_title_key ]
			: ucfirst( str_replace( '_', ' ', $post_type_slug ) );
		
		// Check if this post type has any posts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for performance
		$total_posts = $wpdb->get_var( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(*) FROM $posts_table WHERE post_type = %s",
			$post_type_slug
		) );
		
		if ( $total_posts == 0 ) {
			return [ 'success' => true, 'message' => 'No posts found for post type.', 'posts_count' => 0 ];
		}
		
		// Process posts in chunks.
		while ( true ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for chunked processing
			$posts_data = $wpdb->get_results( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT post_id, post_type, post_title, post_content, post_excerpt, post_url, file_path FROM $posts_table WHERE post_type = %s ORDER BY post_id ASC LIMIT %d OFFSET %d",
				$post_type_slug,
				$chunk_size,
				$offset
			), ARRAY_A );
			
			if ( empty( $posts_data ) ) {
				break;
			}
			
			// Write heading for first chunk of this post type.
			if ( ! $content_written ) {
				$heading_content = sprintf( "## %s\n\n", esc_html( $custom_heading ) );
				$status          = self::write_file_content( $file_name, $heading_content, true );
				if ( ! $status ) {
					return [ 'success' => false, 'message' => 'Failed to write post type heading.' ];
				}
				$content_written = true;
			}
			
			// Process posts in this chunk.
			$chunk_content = '';
			foreach ( $posts_data as $post_data ) {
				if ( 'short' === $content_type ) {
					$chunk_content .= ContentBuilder::get_post_short_md_from_data( $post_data ) . "\n";
				} else {
					$chunk_content .= ContentBuilder::get_post_full_md_from_data( $post_data, true ) . "\n\n";
				}
				++$posts_processed;
			}
			
			// Write chunk content to file.
			$status = self::write_file_content( $file_name, $chunk_content, true );
			if ( ! $status ) {
				return [ 'success' => false, 'message' => 'Failed to write chunk content.' ];
			}
			
			// Clear chunk content from memory.
			unset( $chunk_content );
			
			$offset += $chunk_size;
			
			// Safety checks to prevent infinite loops and memory issues.
			if ( $offset > 10000 ) {
				break;
			}
			
			// Check memory usage with conservative threshold for bulletproof reliability.
			if ( function_exists( 'memory_get_usage' ) ) {
				$memory_used  = memory_get_usage( true );
				$memory_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
				$threshold    = 0.6; // Conservative 60% threshold for maximum reliability.
				if ( $memory_used > ( $memory_limit * $threshold ) ) {
					break;
				}
			}
		}
		
		// Add spacing after post type.
		if ( $content_written ) {
			$status = self::write_file_content( $file_name, "\n", true );
			if ( ! $status ) {
				return [ 'success' => false, 'message' => 'Failed to write post type footer.' ];
			}
		}
		
		return [ 
			'success'     => true, 
			'message'     => 'Post type content written successfully.', 
			'posts_count' => $posts_processed,
		];
	}

	/**
	 * Append post type content to file with position tracking for incremental updates.
	 *
	 * @param string $file_name File name to append to.
	 * @param string $post_type_slug Post type slug to process.
	 * @param string $content_type Either 'short' or 'full'.
	 * @return array Result array with success status, message, and posts count.
	 */
	private static function append_post_type_content_with_positions( string $file_name, string $post_type_slug, string $content_type ): array {
		global $wpdb;
		
		$posts_table = DatabaseService::get_posts_table();
		$file_type   = ( 'llms-full.txt' === $file_name ) ? 'llms_full_txt' : 'llms_txt';
		
		// Clear existing positions for this file type to start fresh.
		IncrementalUpdateService::clear_file_positions( $file_type );
		
		// Get chunk size from settings with default fallback.
		$options         = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$chunk_size      = intval( $options[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] ?? 500 );
		$offset          = 0;
		$posts_processed = 0;
		$content_written = false;
		
		// Get current file size to track positions.
		$file_path        = FilesystemService::get_llms_file_path( $file_name );
		$current_position = file_exists( $file_path ) ? filesize( $file_path ) : 0;
		
		// Get post type heading.
		$options               = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$alternative_title_key = sprintf( SettingsKeys::PT_ALTERNATIVE_TITLE, $post_type_slug );
		// Use custom heading if set, otherwise use simple capitalized slug to avoid WordPress post type loading.
		$custom_heading = ! empty( $options[ $alternative_title_key ] )
			? $options[ $alternative_title_key ]
			: ucfirst( str_replace( '_', ' ', $post_type_slug ) );
		
		// Check if this post type has any posts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for performance
		$total_posts = $wpdb->get_var( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(*) FROM $posts_table WHERE post_type = %s",
			$post_type_slug
		) );
		
		if ( $total_posts == 0 ) {
			return [ 'success' => true, 'message' => 'No posts found for post type.', 'posts_count' => 0 ];
		}
		
		// Process posts in chunks.
		while ( true ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for chunked processing
			$posts_data = $wpdb->get_results( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT post_id, post_type, post_title, post_content, post_excerpt, post_url, file_path, content_hash FROM $posts_table WHERE post_type = %s ORDER BY post_id ASC LIMIT %d OFFSET %d",
				$post_type_slug,
				$chunk_size,
				$offset
			), ARRAY_A );
			
			if ( empty( $posts_data ) ) {
				break;
			}
			
			// Write heading for first chunk of this post type.
			if ( ! $content_written ) {
				$heading_content = sprintf( "## %s\n\n", esc_html( $custom_heading ) );
				$status          = self::write_file_content( $file_name, $heading_content, true );
				if ( ! $status ) {
					return [ 'success' => false, 'message' => 'Failed to write post type heading.' ];
				}
				$current_position += strlen( $heading_content );
				$content_written   = true;
			}
			
			// Process posts in this chunk, tracking positions for each post.
			foreach ( $posts_data as $post_data ) {
				$post_start_position = $current_position;
				
				// Generate content for this post.
				if ( 'short' === $content_type ) {
					$post_content = ContentBuilder::get_post_short_md_from_data( $post_data ) . "\n";
				} else {
					$post_content = ContentBuilder::get_post_full_md_from_data( $post_data, true ) . "\n\n";
				}
				
				// Write individual post content to file.
				$status = self::write_file_content( $file_name, $post_content, true );
				if ( ! $status ) {
					return [ 'success' => false, 'message' => 'Failed to write post content.' ];
				}
				
				$post_end_position = $current_position + strlen( $post_content );
				
				// Record position for this post.
				self::record_post_position( 
					(int) $post_data['post_id'], 
					$file_type, 
					$content_type, 
					$post_start_position, 
					$post_end_position, 
					strlen( $post_content ),
					$post_data['content_hash']
				);
				
				$current_position = $post_end_position;
				++$posts_processed;
			}
			
			$offset += $chunk_size;
			
			// Safety checks to prevent infinite loops and memory issues.
			if ( $offset > 10000 ) {
				break;
			}
			
			// Check memory usage with conservative threshold for bulletproof reliability.
			if ( function_exists( 'memory_get_usage' ) ) {
				$memory_used  = memory_get_usage( true );
				$memory_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
				$threshold    = 0.6; // Conservative 60% threshold for maximum reliability.
				if ( $memory_used > ( $memory_limit * $threshold ) ) {
					break;
				}
			}
		}
		
		// Add spacing after post type.
		if ( $content_written ) {
			$spacing = "\n";
			$status  = self::write_file_content( $file_name, $spacing, true );
			if ( ! $status ) {
				return [ 'success' => false, 'message' => 'Failed to write post type footer.' ];
			}
		}
		
		return [ 
			'success'     => true, 
			'message'     => 'Post type content written successfully with position tracking.', 
			'posts_count' => $posts_processed,
		];
	}

	/**
	 * Record post position in the positions table.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $file_type File type.
	 * @param string $content_type Content type.
	 * @param int    $start_position Start position.
	 * @param int    $end_position End position.
	 * @param int    $content_length Content length.
	 * @param string $content_hash Content hash.
	 * @return void
	 */
	private static function record_post_position( int $post_id, string $file_type, string $content_type, int $start_position, int $end_position, int $content_length, string $content_hash ): void {
		global $wpdb;
		
		$positions_table = DatabaseService::get_positions_table();
		
		$data = [
			'post_id'        => $post_id,
			'file_type'      => $file_type,
			'content_type'   => $content_type,
			'start_position' => $start_position,
			'end_position'   => $end_position,
			'content_length' => $content_length,
			'content_hash'   => $content_hash,
			'last_updated'   => current_time( 'mysql' ),
		];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table insert for position tracking
		$wpdb->replace( $positions_table, $data );
	}



	/**
	 * Write content to LLMS file with optional append mode.
	 * Uses efficient file operations that don't load entire file into memory.
	 *
	 * @param string $file_name File name to write to.
	 * @param string $content Content to write.
	 * @param bool   $append Whether to append to existing file.
	 * @return bool Success status.
	 */
	private static function write_file_content( string $file_name, string $content, bool $append = false ): bool {
		$options          = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$generate_in_root = filter_var( $options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		if ( $generate_in_root ) {
			$root_dir  = FilesystemService::get_domain_dir();
			$file_path = rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . $file_name;
		} else {
			$export_dir = FilesystemService::get_export_dir();
			// Always ensure the export directory exists before writing.
			if ( ! is_dir( $export_dir ) ) {
				wp_mkdir_p( $export_dir );
			}
			// Double-check directory was created successfully.
			if ( ! is_dir( $export_dir ) ) {
				return false; // Cannot create directory.
			}
			$file_path = $export_dir . $file_name;
		}

		// Convert encoding to UTF-8.
		$content = mb_convert_encoding( $content, 'UTF-8', 'auto' );

		if ( $append && file_exists( $file_path ) ) {
			// True append mode using file_put_contents with FILE_APPEND - no memory loading of existing file.
			$result = file_put_contents( $file_path, $content, FILE_APPEND | LOCK_EX );
		} else {
			// Create new file or overwrite: add UTF-8 BOM.
			$content_with_bom = "\xEF\xBB\xBF" . $content;
			$result           = file_put_contents( $file_path, $content_with_bom, LOCK_EX );
		}

		// Set proper file permissions using WordPress filesystem API.
		if ( $result !== false ) {
			global $wp_filesystem;
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			WP_Filesystem();
			// Only set permissions if filesystem is available.
			if ( $wp_filesystem && method_exists( $wp_filesystem, 'chmod' ) ) {
				$wp_filesystem->chmod( $file_path, FS_CHMOD_FILE );
			}
		}

		return $result !== false;
	}

	/**
	 * Update file tracking record.
	 *
	 * @param string $file_type File type identifier.
	 * @param string $status Status of the file generation.
	 * @param int    $file_size File size in bytes.
	 * @param int    $post_count Number of posts in the file.
	 * @param float  $generation_time Generation time in seconds.
	 * @return void
	 */
	private static function update_file_tracking( string $file_type, string $status, int $file_size = 0, int $post_count = 0, float $generation_time = 0.0 ): void {
		global $wpdb;
		
		$table = DatabaseService::get_tracking_table();
		
		$update_data = [
			'status'         => $status,
			'last_generated' => current_time( 'mysql' ),
		];
		
		if ( $file_size > 0 ) {
			$update_data['file_size'] = $file_size;
		}
		
		if ( $post_count > 0 ) {
			$update_data['post_count'] = $post_count;
		}
		
		if ( $generation_time > 0 ) {
			$update_data['generation_time'] = $generation_time;
		}
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update for tracking
		$wpdb->update(
			$table,
			$update_data,
			[ 'file_type' => $file_type ],
			array_fill( 0, count( $update_data ), '%s' ),
			[ '%s' ]
		);
	}

	/**
	 * Progress tracking constants
	 */
	public const GENERATION_PROGRESS_OPTION = 'ambiscale_llms_friendly_generation_progress';
	public const GENERATION_LOCK_OPTION     = 'ambiscale_llms_friendly_generation_lock';

	/**
	 * Clean up existing files before regeneration.
	 * Always removes both llms.txt and llms-full.txt regardless of current settings
	 * to ensure clean slate when user changes generation preferences.
	 *
	 * @return void
	 */
	private static function cleanup_existing_files(): void {
		// Initialize WordPress filesystem.
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		
		$all_possible_files = [ 'llms.txt', 'llms-full.txt' ];
		
		foreach ( $all_possible_files as $file_name ) {
			$file_path = FilesystemService::get_llms_file_path( $file_name );
			
			if ( $wp_filesystem->exists( $file_path ) ) {
				// Attempt to delete the file using WordPress filesystem API.
				if ( $wp_filesystem->delete( $file_path ) ) {
					// File deleted successfully, update tracking to mark as removed.
					$file_type = ( 'llms-full.txt' === $file_name ) ? 'llms_full_txt' : 'llms_txt';
					self::update_file_tracking( $file_type, 'removed', 0, 0 );
				}
				// If deletion fails, the new file will overwrite it anyway.
			}
		}
	}

	/**
	 * Start incremental file generation process
	 *
	 * @return array Result with success status and progress information
	 */
	public static function start_chunked_generation(): array {
		// Check if generation is already running.
		if ( self::is_generation_running() ) {
			// Check if it's a stale lock (older than 10 minutes) and clear it.
			$lock_time = get_transient( self::GENERATION_LOCK_OPTION );
			if ( $lock_time && ( time() - $lock_time ) > 600 ) {
				self::stop_chunked_generation();
				// Continue with fresh start below.
			} else {
				return [
					'success'   => true,
					'completed' => false,
					'message'   => __( 'File generation is already in progress.', 'ambiscale-llms-friendly' ),
				];
			}
		}

		// Set generation lock.
		set_transient( self::GENERATION_LOCK_OPTION, time(), 300 ); // 5 minute lock.

		// Check options.
		$options                      = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$should_generate_llms_full    = filter_var( $options[ SettingsKeys::GENERATE_LLMS_FULL_TXT ] ?? false, FILTER_VALIDATE_BOOLEAN );
		$should_export_static_content = filter_var( $options[ SettingsKeys::EXPORT_STATIC_POST_CONTENT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		$files_to_generate = [ 'llms.txt' ];
		if ( $should_generate_llms_full ) {
			$files_to_generate[] = 'llms-full.txt';
		}
		if ( $should_export_static_content ) {
			$files_to_generate[] = 'static_files';
		}

		// Clean up existing files before regeneration (both files regardless of settings).
		self::cleanup_existing_files();

		// Clear position data for fresh position tracking.
		if ( class_exists( 'Ambiscale\LlmsFriendly\Services\IncrementalUpdateService' ) ) {
			try {
				foreach ( $files_to_generate as $file_name ) {
					$file_type = ( 'llms-full.txt' === $file_name ) ? 'llms_full_txt' : 'llms_txt';
					IncrementalUpdateService::clear_file_positions( $file_type );
				}
			} catch ( Exception $e ) {
				// Continue generation even if position clearing fails.
				unset( $e );
			}
		}

		// Initialize progress for incremental generation.
		$enabled_post_types = PostSyncService::get_enabled_post_types();
		$progress           = [
			'files_to_generate'        => $files_to_generate,
			'current_file_index'       => 0,
			'current_file'             => $files_to_generate[0],
			'enabled_post_types'       => $enabled_post_types,
			'current_post_type_index'  => 0,
			'current_post_type_offset' => 0,
			'posts_processed'          => 0,
			'static_files_offset'      => 0,
			'static_files_processed'   => 0,
			'step'                     => 'header',
			'started_time'             => time(),
		];
		update_option( self::GENERATION_PROGRESS_OPTION, $progress );

		// Start with header of first file.
		return self::continue_chunked_generation();
	}

	/**
	 * Save LLMS file using unified approach (same for both llms.txt and llms-full.txt)
	 *
	 * @param string $file_name File name (llms.txt or llms-full.txt).
	 * @param string $content_type Content type ('short' or 'full').
	 * @return array Result with success status and message.
	 */
	private static function save_llms_file_unified( string $file_name, string $content_type ): array {
		$start_time = time();
		$file_type  = ( 'llms-full.txt' === $file_name ) ? 'llms_full_txt' : 'llms_txt';

		try {
			// Track file generation in tracking table.
			self::update_file_tracking( $file_type, 'generating', 0, 0 );

			// Initialize file with header.
			$header_content = ContentBuilder::get_header();
			$status         = self::write_file_content( $file_name, $header_content, false );
			if ( ! $status ) {
				self::update_file_tracking( $file_type, 'failed', 0, 0 );
				return [
					'success' => false,
					'message' => __( 'Failed to write file header.', 'ambiscale-llms-friendly' ),
				];
			}
			
			// Process each post type in chunks.
			$enabled_post_types = PostSyncService::get_enabled_post_types();
			$total_posts        = 0;
			
			foreach ( $enabled_post_types as $post_type_slug ) {
				$type_result = self::append_post_type_content_with_positions( $file_name, $post_type_slug, $content_type );
				if ( ! $type_result['success'] ) {
					self::update_file_tracking( $file_type, 'failed', 0, 0 );
					return $type_result;
				}
				$total_posts += $type_result['posts_count'];
				
				// Check execution time (more generous for full content).
				$time_limit = ( 'full' === $content_type ) ? 50 : 25;
				if ( ( time() - $start_time ) >= $time_limit ) {
					break;
				}
			}
			
			// Add footer.
			$footer_content = ContentBuilder::get_footer();
			$status         = self::write_file_content( $file_name, $footer_content, true );
			if ( ! $status ) {
				self::update_file_tracking( $file_type, 'failed', 0, 0 );
				return [
					'success' => false,
					'message' => __( 'Failed to write file footer.', 'ambiscale-llms-friendly' ),
				];
			}
			
			// Calculate final file size.
			$file_path = FilesystemService::get_llms_file_path( $file_name );
			$file_size = file_exists( $file_path ) ? filesize( $file_path ) : 0;
			
			// Update tracking with success.
			$generation_time = time() - $start_time;
			self::update_file_tracking( $file_type, 'completed', $file_size, $total_posts, $generation_time );
			
			return [
				'success' => true,
				'message' => sprintf( 
					/* translators: %1$s: filename, %2$d: number of posts processed */
					__( '%1$s file generated successfully with %2$d posts.', 'ambiscale-llms-friendly' ), 
					$file_name,
					$total_posts
				),
			];
			
		} catch ( Exception $e ) {
			self::update_file_tracking( $file_type, 'failed', 0, 0 );
			return [
				'success' => false,
				'message' => sprintf( 
					/* translators: %1$s: filename, %2$s: error message */
					__( 'Failed to generate %1$s file: %2$s', 'ambiscale-llms-friendly' ), 
					$file_name,
					$e->getMessage()
				),
			];
		}
	}

	/**
	 * Continue incremental file generation process
	 *
	 * @return array Result with success status and progress information
	 */
	public static function continue_chunked_generation(): array {
		// Check if generation is running.
		if ( ! self::is_generation_running() ) {
			return [
				'success'   => false,
				'completed' => true,
				'message'   => __( 'No file generation in progress.', 'ambiscale-llms-friendly' ),
			];
		}

		$progress = get_option( self::GENERATION_PROGRESS_OPTION, [] );
		
		if ( empty( $progress ) ) {
			return [
				'success'   => false,
				'completed' => true,
				'message'   => __( 'Generation progress not found.', 'ambiscale-llms-friendly' ),
			];
		}

		// Refresh lock and perform maintenance to prevent accumulation issues.
		set_transient( self::GENERATION_LOCK_OPTION, time(), 300 );
		
		// Force database reconnection to prevent timeout issues over long processing.
		global $wpdb;
		$wpdb->close();
		$wpdb->db_connect();
		
		// Clear WordPress object cache to prevent memory accumulation.
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
		
		// Check total processing time to prevent hosting timeout issues.
		$started_time          = $progress['started_time'] ?? time();
		$total_processing_time = time() - $started_time;
		
		// If processing for more than 10 minutes, introduce longer delays to reduce server load.
		$is_long_running = $total_processing_time > 600;
		
		// Safety timeout: stop if processing for more than 30 minutes to prevent runaway processes.
		if ( $total_processing_time > 1800 ) {
			self::stop_chunked_generation();
			return [
				'success'   => false,
				'completed' => true,
				'message'   => __( 'Generation timed out after 30 minutes. Please try again or contact support if you have a very large site.', 'ambiscale-llms-friendly' ),
			];
		}

		$files_to_generate        = $progress['files_to_generate'] ?? [];
		$current_file_index       = $progress['current_file_index'] ?? 0;
		$current_file             = $progress['current_file'] ?? '';
		$enabled_post_types       = $progress['enabled_post_types'] ?? [];
		$current_post_type_index  = $progress['current_post_type_index'] ?? 0;
		$current_post_type_offset = $progress['current_post_type_offset'] ?? 0;
		$posts_processed          = $progress['posts_processed'] ?? 0;
		$step                     = $progress['step'] ?? 'header';

		$content_type = ( 'llms-full.txt' === $current_file ) ? 'full' : 'short';
		$file_type    = ( 'llms-full.txt' === $current_file ) ? 'llms_full_txt' : 'llms_txt';
		
		// Special handling for static files generation.
		$is_static_files = ( 'static_files' === $current_file );

		try {
			switch ( $step ) {
				case 'header':
					if ( $is_static_files ) {
						// For static files, skip header and go directly to generation.
						$progress['step'] = 'static_generation';
						update_option( self::GENERATION_PROGRESS_OPTION, $progress );
						
						return [
							'success'     => true,
							'completed'   => false,
							'files_done'  => $current_file_index,
							'files_total' => count( $files_to_generate ),
							'message'     => __( 'Starting static post files generation...', 'ambiscale-llms-friendly' ),
						];
					}
					
					// Write file header for llms files.
					self::update_file_tracking( $file_type, 'generating', 0, 0 );
					
					$header_content = ContentBuilder::get_header();
					$status         = self::write_file_content( $current_file, $header_content, false );
					if ( ! $status ) {
						self::stop_chunked_generation();
						return [ 'success' => false, 'completed' => true, 'message' => __( 'Failed to write file header.', 'ambiscale-llms-friendly' ) ];
					}
					
					// Move to processing post types.
					$progress['step'] = 'post_types';
					update_option( self::GENERATION_PROGRESS_OPTION, $progress );
					
					return [
						'success'     => true,
						'completed'   => false,
						'files_done'  => $current_file_index,
						'files_total' => count( $files_to_generate ),
						'message'     => sprintf( 
							/* translators: %s: file name */
							__( 'Starting %s...', 'ambiscale-llms-friendly' ), 
							$current_file 
						),
					];
					
				case 'post_types':
					if ( $is_static_files ) {
						// Static files don't use post_types step, go directly to static_generation.
						$progress['step'] = 'static_generation';
						update_option( self::GENERATION_PROGRESS_OPTION, $progress );
						return self::continue_chunked_generation();
					}
					
					// Check if we've processed all post types for current file.
					if ( $current_post_type_index >= count( $enabled_post_types ) ) {
						// Move to footer.
						$progress['step'] = 'footer';
						update_option( self::GENERATION_PROGRESS_OPTION, $progress );
						return self::continue_chunked_generation();
					}
					
					// Process chunk of current post type.
					$post_type_slug = $enabled_post_types[ $current_post_type_index ];
					$chunk_result   = self::process_post_type_chunk( $current_file, $post_type_slug, $content_type, $current_post_type_offset );
					
					if ( ! $chunk_result['success'] ) {
						self::stop_chunked_generation();
						return [ 'success' => false, 'completed' => true, 'message' => $chunk_result['message'] ];
					}
					
					// Update progress.
					$posts_processed            += $chunk_result['posts_count'];
					$progress['posts_processed'] = $posts_processed;
					
					if ( $chunk_result['post_type_complete'] ) {
						// Move to next post type.
						$progress['current_post_type_index']  = $current_post_type_index + 1;
						$progress['current_post_type_offset'] = 0;
						$message                              = sprintf(
							/* translators: %1$s: file name, %2$d: number of posts */
							__( 'Processing %1$s... (%2$d posts)', 'ambiscale-llms-friendly' ), 
							$current_file, 
							$posts_processed 
						);
					} else {
						// Continue with same post type.
						$progress['current_post_type_offset'] = $current_post_type_offset + $chunk_result['posts_count'];
						$message                              = sprintf( 
							/* translators: %1$s: file name, %2$d: number of posts */
							__( 'Processing %1$s... (%2$d posts)', 'ambiscale-llms-friendly' ), 
							$current_file, 
							$posts_processed 
						);
					}

					update_option( self::GENERATION_PROGRESS_OPTION, $progress );

					return [
						'success'      => true,
						'completed'    => false,
						'files_done'   => $current_file_index,
						'files_total'  => count( $files_to_generate ),
						'message'      => $message,
						'long_running' => $is_long_running,
					];
					
				case 'footer':
					if ( $is_static_files ) {
						// Static files don't use footer step, go directly to static_generation.
						$progress['step'] = 'static_generation';
						update_option( self::GENERATION_PROGRESS_OPTION, $progress );
						return self::continue_chunked_generation();
					}
					
					// Write file footer.
					$footer_content = ContentBuilder::get_footer();
					$status         = self::write_file_content( $current_file, $footer_content, true );
					if ( ! $status ) {
						self::stop_chunked_generation();
						return [ 'success' => false, 'completed' => true, 'message' => __( 'Failed to write file footer.', 'ambiscale-llms-friendly' ) ];
					}
					
					// Update file tracking.
					$file_path       = FilesystemService::get_llms_file_path( $current_file );
					$file_size       = file_exists( $file_path ) ? filesize( $file_path ) : 0;
					$generation_time = time() - ( $progress['started_time'] ?? time() );
					self::update_file_tracking( $file_type, 'completed', $file_size, $posts_processed, $generation_time );
					
					// Check if we have more files to generate.
					$next_file_index = $current_file_index + 1;
					if ( $next_file_index >= count( $files_to_generate ) ) {
						// All files complete.
						self::stop_chunked_generation();
						
						// Update last generation time.
						$options                                       = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
						$options[ SettingsKeys::LAST_GENERATION_TIME ] = time();
						update_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, $options );
						
						return [
							'success'     => true,
							'completed'   => true,
							'files_done'  => count( $files_to_generate ),
							'files_total' => count( $files_to_generate ),
							'message'     => sprintf( 
								/* translators: %d: number of files generated */
								__( 'Successfully generated %d file(s).', 'ambiscale-llms-friendly' ), 
								count( $files_to_generate ) 
							),
						];
					}
					
					// Move to next file.
					$progress['current_file_index']       = $next_file_index;
					$progress['current_file']             = $files_to_generate[ $next_file_index ];
					$progress['current_post_type_index']  = 0;
					$progress['current_post_type_offset'] = 0;
					$progress['posts_processed']          = 0;
					$progress['step']                     = 'header';
					update_option( self::GENERATION_PROGRESS_OPTION, $progress );
					
					return [
						'success'     => true,
						'completed'   => false,
						'files_done'  => $next_file_index,
						'files_total' => count( $files_to_generate ),
						'message'     => sprintf( 
							/* translators: %s: file name */
							__( 'Completed %s. Starting next file...', 'ambiscale-llms-friendly' ), 
							$current_file 
						),
					];
					
				case 'static_generation':
					// Clean up static files directory on first run.
					if ( $progress['static_files_offset'] === 0 ) {
						StaticPostService::cleanup_static_files_directory();
					}
					
					// Process chunk of static files.
					$static_files_offset    = $progress['static_files_offset'] ?? 0;
					$static_files_processed = $progress['static_files_processed'] ?? 0;
					
					$chunk_result = self::process_static_files_chunk( $static_files_offset );
					
					if ( ! $chunk_result['success'] ) {
						self::stop_chunked_generation();
						return [
							'success'   => false,
							'completed' => true,
							'message'   => sprintf( 
								/* translators: %s: error message */
								__( 'Failed to generate static files: %s', 'ambiscale-llms-friendly' ), 
								$chunk_result['message'] 
							),
						];
					}
					
					// Update progress.
					$static_files_processed            += $chunk_result['files_processed'];
					$progress['static_files_processed'] = $static_files_processed;
					
					if ( $chunk_result['generation_complete'] ) {
						// Static files complete - move to next file or finish.
						$next_file_index = $current_file_index + 1;
						if ( $next_file_index >= count( $files_to_generate ) ) {
							// All files complete.
							self::stop_chunked_generation();
							
							// Update last generation time.
							$options                                       = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
							$options[ SettingsKeys::LAST_GENERATION_TIME ] = time();
							update_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, $options );
							
							$total_files_message = count( $files_to_generate ) > 1 ? 
								sprintf( 
									/* translators: %1$d: number of files, %2$d: number of static files */
									__( 'Successfully generated %1$d file(s) and %2$d static post files.', 'ambiscale-llms-friendly' ), 
									count( $files_to_generate ) - 1, // Subtract 1 for static_files entry.
									$static_files_processed
								) :
								sprintf( 
									/* translators: %d: number of static files */
									__( 'Successfully generated %d static post files.', 'ambiscale-llms-friendly' ), 
									$static_files_processed
								);
							
							return [
								'success'     => true,
								'completed'   => true,
								'files_done'  => count( $files_to_generate ),
								'files_total' => count( $files_to_generate ),
								'message'     => $total_files_message,
							];
						}
						
						// This shouldn't happen since static files should be last, but handle gracefully.
						$progress['current_file_index']       = $next_file_index;
						$progress['current_file']             = $files_to_generate[ $next_file_index ];
						$progress['current_post_type_index']  = 0;
						$progress['current_post_type_offset'] = 0;
						$progress['posts_processed']          = 0;
						$progress['step']                     = 'header';
						update_option( self::GENERATION_PROGRESS_OPTION, $progress );
						
						return [
							'success'     => true,
							'completed'   => false,
							'files_done'  => $next_file_index,
							'files_total' => count( $files_to_generate ),
							'message'     => __( 'Completed static files. Continuing...', 'ambiscale-llms-friendly' ),
						];
					} else {
						// Continue with static files generation.
						$options                         = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
						$chunk_size                      = intval( $options[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] ?? 500 );
						$progress['static_files_offset'] = $static_files_offset + $chunk_size;
						
						$message = sprintf( 
							/* translators: %d: number of static files processed */
							__( 'Generating static post files... (%d processed)', 'ambiscale-llms-friendly' ), 
							$static_files_processed 
						);
					}

					update_option( self::GENERATION_PROGRESS_OPTION, $progress );

					return [
						'success'      => true,
						'completed'    => false,
						'files_done'   => $current_file_index,
						'files_total'  => count( $files_to_generate ),
						'message'      => $message,
						'long_running' => $is_long_running,
					];
			}
		} catch ( Exception $e ) {
			self::stop_chunked_generation();
			self::update_file_tracking( $file_type, 'failed', 0, 0 );
			return [
				'success'   => false,
				'completed' => true,
				'message'   => sprintf( 
					/* translators: %s: error message */
					__( 'Error generating files: %s', 'ambiscale-llms-friendly' ), 
					$e->getMessage() 
				),
			];
		}
		
		return [
			'success'   => false,
			'completed' => true,
			'message'   => __( 'Unknown generation step.', 'ambiscale-llms-friendly' ),
		];
	}

	/**
	 * Process a small chunk of a post type for incremental generation
	 *
	 * @param string $file_name File name to write to.
	 * @param string $post_type_slug Post type slug.
	 * @param string $content_type Content type ('short' or 'full').
	 * @param int    $offset Current offset within this post type.
	 * @return array Result with success, posts_count, and post_type_complete.
	 */
	private static function process_post_type_chunk( string $file_name, string $post_type_slug, string $content_type, int $offset ): array {
		global $wpdb;
		
		$posts_table = DatabaseService::get_posts_table();
		$file_type   = ( 'llms-full.txt' === $file_name ) ? 'llms_full_txt' : 'llms_txt';
		
		// Get chunk size from settings with default fallback.
		$options    = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$chunk_size = intval( $options[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] ?? 500 );
		
		// Get current file size to track positions.
		$file_path        = FilesystemService::get_llms_file_path( $file_name );
		$current_position = 0;
		if ( file_exists( $file_path ) ) {
			$size             = filesize( $file_path );
			$current_position = $size !== false ? $size : 0;
		}
		
		// Get post type heading (only on first chunk - offset 0).
		if ( $offset === 0 ) {
			$options               = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
			$alternative_title_key = sprintf( SettingsKeys::PT_ALTERNATIVE_TITLE, $post_type_slug );
			// Use custom heading if set, otherwise use simple capitalized slug to avoid WordPress post type loading.
			$custom_heading = ! empty( $options[ $alternative_title_key ] )
				? $options[ $alternative_title_key ]
				: ucfirst( str_replace( '_', ' ', $post_type_slug ) );
			
			$heading_content = sprintf( "## %s\n\n", esc_html( $custom_heading ) );
			$status          = self::write_file_content( $file_name, $heading_content, true );
			if ( ! $status ) {
				return [ 'success' => false, 'message' => 'Failed to write post type heading.', 'posts_count' => 0, 'post_type_complete' => false ];
			}
			$current_position += strlen( $heading_content );
		}
		
		// Get posts for this chunk with content_hash for position tracking.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for chunked generation
		$posts_data = $wpdb->get_results( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT post_id, post_type, post_title, post_content, post_excerpt, post_url, file_path, content_hash FROM $posts_table WHERE post_type = %s ORDER BY post_id ASC LIMIT %d OFFSET %d",
			$post_type_slug,
			$chunk_size,
			$offset
		), ARRAY_A );
		
		if ( empty( $posts_data ) ) {
			// No more posts for this post type, add spacing.
			$spacing = "\n";
			$status  = self::write_file_content( $file_name, $spacing, true );
			return [ 
				'success'            => true, 
				'message'            => 'Post type complete.', 
				'posts_count'        => 0,
				'post_type_complete' => true,
			];
		}
		
		// Process posts in this chunk with position tracking.
		$posts_processed = 0;
		
		foreach ( $posts_data as $post_data ) {
			$post_start_position = $current_position;
			
			// Generate content for this post.
			if ( 'short' === $content_type ) {
				$post_content = ContentBuilder::get_post_short_md_from_data( $post_data ) . "\n";
			} else {
				$post_content = ContentBuilder::get_post_full_md_from_data( $post_data, true ) . "\n\n";
			}
			
			// Write individual post content to file.
			$status = self::write_file_content( $file_name, $post_content, true );
			if ( ! $status ) {
				return [ 'success' => false, 'message' => 'Failed to write post content.', 'posts_count' => $posts_processed, 'post_type_complete' => false ];
			}
			
			$post_end_position = $current_position + strlen( $post_content );
			
			// Record position for this post with robust error handling.
			try {
				$positions_table = DatabaseService::get_positions_table();
				if ( ! empty( $positions_table ) && ! empty( $post_data['post_id'] ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table for position tracking, no WordPress equivalent for REPLACE operation
					$wpdb->replace(
						$positions_table,
						[
							'post_id'        => intval( $post_data['post_id'] ),
							'file_type'      => sanitize_text_field( $file_type ),
							'content_type'   => sanitize_text_field( $content_type ),
							'start_position' => intval( $post_start_position ),
							'end_position'   => intval( $post_end_position ),
							'content_length' => strlen( $post_content ),
							'content_hash'   => sanitize_text_field( $post_data['content_hash'] ?? '' ),
							'last_updated'   => current_time( 'mysql' ),
						]
					);
				}
			} catch ( Exception $e ) {
				// Silently continue - position tracking is optional.
				// Incremental updates will fall back to full regeneration if needed.
				unset( $e );
			}
			
			$current_position = $post_end_position;
			++$posts_processed;
		}
		
		// Aggressive memory cleanup to prevent accumulation over time.
		unset( $posts_data );
		
		// Force garbage collection to free memory.
		if ( function_exists( 'gc_collect_cycles' ) ) {
			gc_collect_cycles();
		}
		
		// Check if this post type is complete.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for post type completion check
		$total_posts = $wpdb->get_var( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(*) FROM $posts_table WHERE post_type = %s",
			$post_type_slug
		) );
		
		$is_complete = ( $offset + $posts_processed ) >= $total_posts;
		
		// Add spacing after post type if complete.
		if ( $is_complete ) {
			$status = self::write_file_content( $file_name, "\n", true );
			if ( ! $status ) {
				return [ 'success' => false, 'message' => 'Failed to write post type footer.', 'posts_count' => $posts_processed, 'post_type_complete' => false ];
			}
		}
		
		return [ 
			'success'            => true, 
			'message'            => 'Chunk processed successfully.', 
			'posts_count'        => $posts_processed,
			'post_type_complete' => $is_complete,
		];
	}

	/**
	 * Process a chunk of static files generation.
	 *
	 * @param int $offset Offset for database query.
	 * @return array Result array with success status, message, and processing info.
	 */
	private static function process_static_files_chunk( int $offset ): array {
		global $wpdb;
		
		$posts_table = DatabaseService::get_posts_table();
		
		// Get chunk size from settings with default fallback.
		$options    = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$chunk_size = intval( $options[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] ?? 500 );
		
		// Get posts for this chunk.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for chunked generation
		$posts_data = $wpdb->get_results( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT post_id, post_type, post_title, post_content, post_excerpt, post_url, file_path FROM $posts_table ORDER BY post_id ASC LIMIT %d OFFSET %d",
			$chunk_size,
			$offset
		), ARRAY_A );
		
		if ( empty( $posts_data ) ) {
			// No more posts to process.
			return [ 
				'success'             => true, 
				'message'             => 'Static files generation complete.', 
				'files_processed'     => 0,
				'generation_complete' => true,
			];
		}
		
		// Process static files in this chunk.
		$files_processed = 0;
		$failed_files    = 0;
		
		foreach ( $posts_data as $post_data ) {
			$result = StaticPostService::generate_individual_static_file( $post_data );
			if ( $result['success'] ) {
				++$files_processed;
			} else {
				++$failed_files;
				// Continue processing other files even if one fails.
			}
		}
		
		return [ 
			'success'             => true, 
			'message'             => sprintf( 
				/* translators: %1$d: files processed, %2$d: failed files */
				__( 'Processed %1$d static files (%2$d failed).', 'ambiscale-llms-friendly' ), 
				$files_processed, 
				$failed_files 
			), 
			'files_processed'     => $files_processed,
			'generation_complete' => false,
		];
	}

	/**
	 * Stop chunked file generation process
	 *
	 * @return void
	 */
	public static function stop_chunked_generation(): void {
		delete_transient( self::GENERATION_LOCK_OPTION );
		delete_option( self::GENERATION_PROGRESS_OPTION );
	}

	/**
	 * Check if file generation is currently running
	 *
	 * @return bool True if generation is running
	 */
	public static function is_generation_running(): bool {
		return false !== get_transient( self::GENERATION_LOCK_OPTION );
	}

	/**
	 * Get current generation progress
	 *
	 * @return array|false Progress data or false if no generation running
	 */
	public static function get_generation_progress() {
		if ( ! self::is_generation_running() ) {
			return false;
		}

		return get_option( self::GENERATION_PROGRESS_OPTION, [] );
	}

	/**
	 * Clear stuck generation locks and progress (recovery function)
	 *
	 * @return void
	 */
	public static function clear_stuck_generation(): void {
		delete_transient( self::GENERATION_LOCK_OPTION );
		delete_option( self::GENERATION_PROGRESS_OPTION );
	}
}
