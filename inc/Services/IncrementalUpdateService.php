<?php
/**
 * IncrementalUpdateService.php
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.1.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

use Exception;
use Ambiscale\LlmsFriendly\Services\DatabaseService;
use Ambiscale\LlmsFriendly\Services\ContentBuilder;
use Ambiscale\LlmsFriendly\Services\FilesystemService;
use Ambiscale\LlmsFriendly\Config\SettingsKeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * IncrementalUpdateService Class
 *
 * Handles incremental updates to generated files by updating only specific
 * post entries without regenerating entire files. This provides better
 * performance for sites with frequent content updates.
 */
class IncrementalUpdateService {

	/**
	 * Maximum file size for incremental updates (50MB)
	 * Files larger than this will use full regeneration
	 */
	private const MAX_INCREMENTAL_FILE_SIZE = 52428800;

	/**
	 * Buffer size for file streaming operations (1MB)
	 */
	private const STREAM_BUFFER_SIZE = 1048576;

	/**
	 * Process incremental updates for posts that have changed.
	 *
	 * @param array $post_ids Array of post IDs to update (optional, if empty updates all pending posts).
	 * @return array Result with success status and details.
	 */
	public static function process_incremental_updates( array $post_ids = [] ): array {
		$results = [
			'success'        => true,
			'updated_posts'  => 0,
			'updated_files'  => [],
			'fallback_files' => [],
			'errors'         => [],
		];

		try {
			// SECURITY FIX: Validate and sanitize post IDs.
			if ( ! empty( $post_ids ) ) {
				$post_ids = array_map( 'absint', $post_ids );
				$post_ids = array_filter( $post_ids );
				
				// Limit to reasonable number to prevent DoS.
				if ( count( $post_ids ) > 1000 ) {
					return [
						'success' => false,
						'message' => __( 'Too many post IDs provided. Maximum 1000 allowed.', 'ambiscale-llms-friendly' ),
					];
				}
			}
			
			// Get posts that need updates.
			$posts_to_update = self::get_posts_needing_updates( $post_ids );
			
			if ( empty( $posts_to_update ) ) {
				return array_merge( $results, [
					'message' => __( 'No posts require incremental updates.', 'ambiscale-llms-friendly' ),
				] );
			}

			// Group posts by file type for batch processing.
			$files_to_update = self::group_posts_by_file_type( $posts_to_update );

			foreach ( $files_to_update as $file_type => $posts ) {
				$file_result = self::update_file_incrementally( $file_type, $posts );

				if ( $file_result['success'] ) {
					$results['updated_files'][] = $file_type;
					$results['updated_posts']  += count( $posts );
				} elseif ( $file_result['fallback_used'] ) {
					$results['fallback_files'][] = $file_type;
					$results['updated_posts']   += count( $posts );
				} else {
					$results['success']  = false;
					$results['errors'][] = $file_result['message'];
				}
			}

			// Clear needs_update flags for successfully updated posts.
			if ( $results['updated_posts'] > 0 ) {
				self::clear_update_flags( $post_ids );
			}

			$message = sprintf(
				/* translators: %1$d: number of posts updated, %2$d: number of files updated incrementally, %3$d: number of files regenerated */
				__( 'Updated %1$d posts. %2$d files updated incrementally, %3$d files regenerated.', 'ambiscale-llms-friendly' ),
				$results['updated_posts'],
				count( $results['updated_files'] ),
				count( $results['fallback_files'] )
			);

			return array_merge( $results, [ 'message' => $message ] );

		} catch ( Exception $e ) {
			return [
				'success' => false,
				'message' => sprintf( 
					/* translators: %s: error message */
					__( 'Incremental update failed: %s', 'ambiscale-llms-friendly' ), 
					$e->getMessage() 
				),
			];
		}
	}

	/**
	 * Update a specific file incrementally with changed posts.
	 *
	 * @param string $file_type File type (llms_txt or llms_full_txt).
	 * @param array  $posts Array of post data.
	 * @return array Result with success status.
	 */
	private static function update_file_incrementally( string $file_type, array $posts ): array {
		$file_name = ( 'llms_full_txt' === $file_type ) ? 'llms-full.txt' : 'llms.txt';
		$file_path = FilesystemService::get_llms_file_path( $file_name );

		// Check if file exists and is suitable for incremental updates.
		if ( ! file_exists( $file_path ) ) {
			return [
				'success'       => false,
				'fallback_used' => true,
				'message'       => sprintf( 
					/* translators: %s: file name */
					__( 'File %s does not exist, falling back to full regeneration.', 'ambiscale-llms-friendly' ), 
					$file_name 
				),
			];
		}

		$file_size = filesize( $file_path );

		try {
			// Get current positions for posts in this file.
			$positions = self::get_post_positions( array_column( $posts, 'post_id' ), $file_type );
			
			// Separate posts into those with existing positions and new posts.
			$posts_with_positions = [];
			$new_posts            = [];
			
			foreach ( $posts as $post ) {
				$post_id = $post['post_id'];
				if ( isset( $positions[ $post_id ] ) ) {
					$posts_with_positions[ $post_id ] = $post;
				} else {
					$new_posts[] = $post;
				}
			}

			// Update existing posts in place.
			if ( ! empty( $posts_with_positions ) ) {
				$update_result = self::update_existing_posts_in_file( $file_path, $file_type, $posts_with_positions, $positions );
				if ( ! $update_result['success'] ) {
					return $update_result;
				}
			}

			// For new posts, insert them in the correct post type section.
			if ( ! empty( $new_posts ) ) {
				$insert_result = self::insert_new_posts_in_post_type_section( $file_path, $file_type, $new_posts );
				if ( ! $insert_result['success'] ) {
					// If insertion fails, fallback to full regeneration.
					return [
						'success'       => false,
						'fallback_used' => true,
						'message'       => sprintf(
							/* translators: %s: error message */
							__( 'Failed to insert new posts in correct post type section: %s. Full regeneration may be needed.', 'ambiscale-llms-friendly' ),
							$insert_result['message'] ?? __( 'Unknown error', 'ambiscale-llms-friendly' )
						),
					];
				}
			}

			return [
				'success' => true,
				'message' => sprintf( 
					/* translators: %1$s: file name, %2$d: number of posts updated */
					__( 'Successfully updated %2$d posts in %1$s incrementally.', 'ambiscale-llms-friendly' ), 
					$file_name,
					count( $posts )
				),
			];

		} catch ( Exception $e ) {
			return [
				'success'       => false,
				'fallback_used' => true,
				'message'       => sprintf( 
					/* translators: %1$s: file name, %2$s: error message */
					__( 'Incremental update failed for %1$s: %2$s. Falling back to full regeneration.', 'ambiscale-llms-friendly' ), 
					$file_name,
					$e->getMessage()
				),
			];
		}
	}

	/**
	 * Update existing posts in file by replacing their content in place.
	 *
	 * @param string $file_path Path to the file.
	 * @param string $file_type File type identifier.
	 * @param array  $posts Array of post data indexed by post_id.
	 * @param array  $positions Array of position data indexed by post_id.
	 * @return array Result with success status.
	 */
	private static function update_existing_posts_in_file( string $file_path, string $file_type, array $posts, array $positions ): array {
		// Sort posts by position (descending) to avoid position shifts when updating.
		uasort( $positions, function ( $a, $b ) {
			return $b['start_position'] <=> $a['start_position'];
		} );

		$content_type = ( 'llms_full_txt' === $file_type ) ? 'full' : 'short';

		foreach ( $positions as $post_id => $position ) {
			if ( ! isset( $posts[ $post_id ] ) ) {
				continue;
			}

			$post = $posts[ $post_id ];
			
			// Generate new content for this post.
			if ( 'full' === $content_type ) {
				$new_content = ContentBuilder::get_post_full_md_from_data( $post, true );
			} else {
				$new_content = ContentBuilder::get_post_short_md_from_data( $post );
			}
			$new_content .= "\n";

			// Calculate size difference.
			$old_size  = (int) $position['end_position'] - (int) $position['start_position'];
			$new_size  = strlen( $new_content );
			$size_diff = $new_size - $old_size;

			// Update the file content (cast positions to integers).
			$update_result = self::replace_file_section( 
				$file_path, 
				(int) $position['start_position'], 
				(int) $position['end_position'], 
				$new_content 
			);

			if ( ! $update_result['success'] ) {
				return $update_result;
			}

			// Update position record.
			self::update_post_position( 
				$post_id, 
				$file_type, 
				$content_type, 
				(int) $position['start_position'], 
				(int) $position['start_position'] + $new_size, 
				$new_size,
				$post['content_hash']
			);

			// Adjust positions of subsequent posts if size changed.
			if ( $size_diff !== 0 ) {
				self::adjust_subsequent_positions( $file_type, $content_type, (int) $position['start_position'], $size_diff );
			}
		}

		return [ 'success' => true ];
	}

	/**
	 * Append new posts to the end of a file.
	 *
	 * @param string $file_path Path to the file.
	 * @param string $file_type File type identifier.
	 * @param array  $posts Array of new post data.
	 * @return array Result with success status.
	 */
	private static function append_new_posts_to_file( string $file_path, string $file_type, array $posts ): array {
		$content_type = ( 'llms_full_txt' === $file_type ) ? 'full' : 'short';
		$file_size    = filesize( $file_path );

		foreach ( $posts as $post ) {
			// Generate content for this post.
			if ( 'full' === $content_type ) {
				$new_content = ContentBuilder::get_post_full_md_from_data( $post, true ) . "\n\n";
			} else {
				$new_content = ContentBuilder::get_post_short_md_from_data( $post ) . "\n";
			}

			// Append to file.
			$append_result = file_put_contents( $file_path, $new_content, FILE_APPEND | LOCK_EX );
			if ( $append_result === false ) {
				return [
					'success' => false,
					'message' => sprintf( 
						/* translators: %d: post ID */
						__( 'Failed to append post %d to file.', 'ambiscale-llms-friendly' ), 
						$post['post_id'] 
					),
				];
			}

			// Record position.
			$content_length = strlen( $new_content );
			self::update_post_position( 
				$post['post_id'], 
				$file_type, 
				$content_type, 
				$file_size, 
				$file_size + $content_length, 
				$content_length,
				$post['content_hash']
			);

			$file_size += $content_length;
		}

		return [ 'success' => true ];
	}

	/**
	 * Insert new posts at the correct position within their post type section.
	 *
	 * @param string $file_path Full path to the file.
	 * @param string $file_type File type identifier (llms_txt or llms_full_txt).
	 * @param array  $posts Array of posts to insert.
	 * @return array Result with success status and details.
	 */
	private static function insert_new_posts_in_post_type_section( string $file_path, string $file_type, array $posts ): array {
		$content_type = ( 'llms_full_txt' === $file_type ) ? 'full' : 'short';
		
		// Group posts by post type for organized insertion.
		$posts_by_type = [];
		foreach ( $posts as $post ) {
			$posts_by_type[ $post['post_type'] ][] = $post;
		}
		
		$total_size_change    = 0;
		$processed_post_types = [];
		
		foreach ( $posts_by_type as $post_type => $type_posts ) {
			// Find the insertion point for this post type.
			$insertion_result = self::find_post_type_insertion_point( $file_path, $file_type, $post_type );
			
			if ( ! $insertion_result['success'] ) {
				return $insertion_result;
			}
			
			// Generate content for all posts of this type.
			$new_content = '';
			foreach ( $type_posts as $post ) {
				if ( 'full' === $content_type ) {
					$new_content .= ContentBuilder::get_post_full_md_from_data( $post, true ) . "\n\n";
				} else {
					$new_content .= ContentBuilder::get_post_short_md_from_data( $post ) . "\n";
				}
			}
			
			// Insert content at the correct position.
			$insertion_position = $insertion_result['insertion_position'];
			$insert_result      = self::insert_content_at_position( $file_path, $insertion_position, $new_content );
			
			if ( ! $insert_result['success'] ) {
				return $insert_result;
			}
			
			$content_length     = strlen( $new_content );
			$total_size_change += $content_length;
			
			// Record positions for the inserted posts.
			$current_position = $insertion_position;
			foreach ( $type_posts as $post ) {
				$post_content_length = 0;
				if ( 'full' === $content_type ) {
					$post_content_length = strlen( ContentBuilder::get_post_full_md_from_data( $post, true ) . "\n\n" );
				} else {
					$post_content_length = strlen( ContentBuilder::get_post_short_md_from_data( $post ) . "\n" );
				}
				
				self::update_post_position( 
					(int) $post['post_id'], 
					$file_type, 
					$content_type, 
					$current_position, 
					$current_position + $post_content_length, 
					$post_content_length,
					$post['content_hash']
				);
				
				$current_position += $post_content_length;
			}
			
			// Adjust positions of posts that come after the insertion point.
			// Only adjust positions that haven't been processed yet in this operation.
			$positions_to_adjust = $insertion_position + $content_length;
			if ( ! in_array( $post_type, $processed_post_types ) ) {
				self::adjust_subsequent_positions( $file_type, $content_type, $insertion_position, $content_length );
			}
			
			$processed_post_types[] = $post_type;
		}
		
		return [ 'success' => true ];
	}
	
	/**
	 * Find the correct insertion point for a post type (after the last post of that type).
	 *
	 * @param string $file_path Full path to the file.
	 * @param string $file_type File type identifier.
	 * @param string $post_type Post type to find insertion point for.
	 * @return array Result with insertion_position or error.
	 */
	private static function find_post_type_insertion_point( string $file_path, string $file_type, string $post_type ): array {
		global $wpdb;
		$positions_table = DatabaseService::get_positions_table();
		$content_type    = ( 'llms_full_txt' === $file_type ) ? 'full' : 'short';
		
		// Find the last post of this post type in the file.
		$posts_table = DatabaseService::get_posts_table();
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for post positioning.
		$last_post_position = $wpdb->get_row( 
			$wpdb->prepare( 
				"SELECT pp.end_position FROM $positions_table pp INNER JOIN $posts_table p ON pp.post_id = p.post_id WHERE pp.file_type = %s AND pp.content_type = %s AND p.post_type = %s ORDER BY pp.end_position DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$file_type, 
				$content_type, 
				$post_type 
			),
			ARRAY_A
		);
		
		if ( $last_post_position ) {
			// Insert after the last post of this type.
			return [
				'success'            => true,
				'insertion_position' => (int) $last_post_position['end_position'],
			];
		}
		
		// No posts of this type exist yet - need to find where to create the section.
		// This is a complex case that might require full regeneration.
		return [
			'success' => false,
			'message' => sprintf(
				/* translators: %s: post type */
				__( 'No existing posts found for post type %s. Full regeneration may be needed to create the section.', 'ambiscale-llms-friendly' ),
				$post_type
			),
		];
	}
	
	/**
	 * Insert content at a specific position in a file.
	 *
	 * @param string $file_path Full path to the file.
	 * @param int    $position Position to insert at.
	 * @param string $content Content to insert.
	 * @return array Result with success status.
	 * @throws Exception When file operations fail.
	 */
	private static function insert_content_at_position( string $file_path, int $position, string $content ): array {
		try {
			// Read the file in two parts: before and after the insertion point.
			$file_size = filesize( $file_path );
			
			if ( $position > $file_size ) {
				return [
					'success' => false,
					'message' => __( 'Invalid insertion position: beyond file end.', 'ambiscale-llms-friendly' ),
				];
			}
			
			// For small files, use memory-based approach.
			if ( $file_size < self::MAX_INCREMENTAL_FILE_SIZE ) {
				return self::insert_content_at_position_memory( $file_path, $position, $content );
			} else {
				return self::insert_content_at_position_streaming( $file_path, $position, $content );
			}
		} catch ( Exception $e ) {
			return [
				'success' => false,
				'message' => sprintf(
					/* translators: %s: error message */
					__( 'Failed to insert content: %s', 'ambiscale-llms-friendly' ),
					$e->getMessage()
				),
			];
		}
	}
	
	/**
	 * Insert content at position using memory-based approach (for smaller files).
	 *
	 * @param string $file_path Full path to the file.
	 * @param int    $position Position to insert at.
	 * @param string $content Content to insert.
	 * @return array Result with success status.
	 * @throws Exception When file operations fail.
	 */
	private static function insert_content_at_position_memory( string $file_path, int $position, string $content ): array {
		$file_content = file_get_contents( $file_path );
		if ( $file_content === false ) {
			return [
				'success' => false,
				'message' => __( 'Failed to read file for insertion.', 'ambiscale-llms-friendly' ),
			];
		}
		
		// Split content and insert new content.
		$before      = substr( $file_content, 0, $position );
		$after       = substr( $file_content, $position );
		$new_content = $before . $content . $after;
		
		// Write back to file.
		$write_result = file_put_contents( $file_path, $new_content, LOCK_EX );
		if ( $write_result === false ) {
			return [
				'success' => false,
				'message' => __( 'Failed to write file after insertion.', 'ambiscale-llms-friendly' ),
			];
		}
		
		return [ 'success' => true ];
	}
	
	/**
	 * Insert content at position using streaming approach (for larger files).
	 *
	 * @param string $file_path Full path to the file.
	 * @param int    $position Position to insert at.
	 * @param string $content Content to insert.
	 * @return array Result with success status.
	 * @throws Exception When file operations fail.
	 */
	private static function insert_content_at_position_streaming( string $file_path, int $position, string $content ): array {
		// SECURITY FIX: Generate secure temporary file name to prevent conflicts.
		$temp_file = $file_path . '.tmp.' . wp_generate_password( 10, false );
		
		// SECURITY FIX: Add file locking to prevent race conditions.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming operations require direct file handles
		$source_handle = fopen( $file_path, 'rb' );
		if ( $source_handle ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock -- File locking required for concurrent access
			if ( ! flock( $source_handle, LOCK_SH ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
				fclose( $source_handle );
				return [
					'success' => false,
					'message' => __( 'Failed to acquire read lock on source file.', 'ambiscale-llms-friendly' ),
				];
			}
		}
		
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming operations require direct file handles
		$temp_handle = fopen( $temp_file, 'wb' );
		
		if ( ! $source_handle || ! $temp_handle ) {
			if ( $source_handle ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock -- Release lock before closing
				flock( $source_handle, LOCK_UN );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
				fclose( $source_handle );
			}
			if ( $temp_handle ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
				fclose( $temp_handle );
			}
			// SECURITY FIX: Ensure temp file cleanup.
			if ( file_exists( $temp_file ) ) {
				wp_delete_file( $temp_file );
			}
			return [
				'success' => false,
				'message' => __( 'Failed to open files for streaming insertion.', 'ambiscale-llms-friendly' ),
			];
		}
		
		try {
			// Copy content before insertion point.
			$bytes_copied = 0;
			while ( $bytes_copied < $position && ! feof( $source_handle ) ) {
				$chunk_size = min( self::STREAM_BUFFER_SIZE, $position - $bytes_copied );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Streaming operations require chunked reading
				$chunk = fread( $source_handle, $chunk_size );
				if ( $chunk === false ) {
					throw new Exception( __( 'Failed to read source file during streaming insertion.', 'ambiscale-llms-friendly' ) );
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming operations require chunked writing
				if ( fwrite( $temp_handle, $chunk ) === false ) {
					throw new Exception( __( 'Failed to write to temp file during streaming insertion.', 'ambiscale-llms-friendly' ) );
				}
				$bytes_copied += strlen( $chunk );
			}
			
			// Insert new content.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming operations require direct file writing
			if ( fwrite( $temp_handle, $content ) === false ) {
				throw new Exception( __( 'Failed to write new content during streaming insertion.', 'ambiscale-llms-friendly' ) );
			}
			
			// Copy remaining content after insertion point.
			while ( ! feof( $source_handle ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Streaming operations require chunked reading
				$chunk = fread( $source_handle, self::STREAM_BUFFER_SIZE );
				if ( $chunk === false ) {
					throw new Exception( __( 'Failed to read remaining content during streaming insertion.', 'ambiscale-llms-friendly' ) );
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming operations require chunked writing
				if ( fwrite( $temp_handle, $chunk ) === false ) {
					throw new Exception( __( 'Failed to write remaining content during streaming insertion.', 'ambiscale-llms-friendly' ) );
				}
			}       
		} catch ( Exception $e ) {
			// SECURITY FIX: Proper cleanup with lock release.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock -- Release lock before closing
			flock( $source_handle, LOCK_UN );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
			fclose( $source_handle );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
			fclose( $temp_handle );
			wp_delete_file( $temp_file );
			return [
				'success' => false,
				'message' => $e->getMessage(),
			];
		}
		
		// SECURITY FIX: Proper cleanup with lock release.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_flock -- Release lock before closing
		flock( $source_handle, LOCK_UN );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
		fclose( $source_handle );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
		fclose( $temp_handle );
		
		// Replace original file with temp file.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic file replacement required for streaming operations
		if ( ! rename( $temp_file, $file_path ) ) {
			wp_delete_file( $temp_file );
			return [
				'success' => false,
				'message' => __( 'Failed to replace original file after streaming insertion.', 'ambiscale-llms-friendly' ),
			];
		}
		
		return [ 'success' => true ];
	}



	/**
	 * Replace a specific section of a file with new content.
	 *
	 * @param string $file_path Path to the file.
	 * @param int    $start_pos Start position.
	 * @param int    $end_pos End position.
	 * @param string $new_content New content to insert.
	 * @return array Result with success status.
	 */
	private static function replace_file_section( string $file_path, int $start_pos, int $end_pos, string $new_content ): array {
		// For smaller files, read entirely into memory for simplicity.
		$file_size = filesize( $file_path );
		
		if ( $file_size < self::STREAM_BUFFER_SIZE ) {
			return self::replace_file_section_memory( $file_path, $start_pos, $end_pos, $new_content );
		} else {
			return self::replace_file_section_streaming( $file_path, $start_pos, $end_pos, $new_content );
		}
	}

	/**
	 * Replace file section using in-memory operations (for smaller files).
	 *
	 * @param string $file_path Path to the file.
	 * @param int    $start_pos Start position.
	 * @param int    $end_pos End position.
	 * @param string $new_content New content to insert.
	 * @return array Result with success status.
	 */
	private static function replace_file_section_memory( string $file_path, int $start_pos, int $end_pos, string $new_content ): array {
		$original_content = file_get_contents( $file_path );
		if ( $original_content === false ) {
			return [
				'success' => false,
				'message' => __( 'Failed to read file for update.', 'ambiscale-llms-friendly' ),
			];
		}

		$before          = substr( $original_content, 0, $start_pos );
		$after           = substr( $original_content, $end_pos );
		$updated_content = $before . $new_content . $after;

		$result = file_put_contents( $file_path, $updated_content, LOCK_EX );
		if ( $result === false ) {
			return [
				'success' => false,
				'message' => __( 'Failed to write updated file content.', 'ambiscale-llms-friendly' ),
			];
		}

		return [ 'success' => true ];
	}

	/**
	 * Replace file section using streaming operations (for larger files).
	 *
	 * @param string $file_path Path to the file.
	 * @param int    $start_pos Start position.
	 * @param int    $end_pos End position.
	 * @param string $new_content New content to insert.
	 * @return array Result with success status.
	 * @throws Exception When file operations fail.
	 */
	private static function replace_file_section_streaming( string $file_path, int $start_pos, int $end_pos, string $new_content ): array {
		$temp_file = $file_path . '.tmp';
		
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming operations require direct file handles
		$source_handle = fopen( $file_path, 'rb' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming operations require direct file handles
		$temp_handle = fopen( $temp_file, 'wb' );

		if ( ! $source_handle || ! $temp_handle ) {
			if ( $source_handle ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
				fclose( $source_handle );
			}
			if ( $temp_handle ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
				fclose( $temp_handle );
			}
			return [
				'success' => false,
				'message' => __( 'Failed to open files for streaming update.', 'ambiscale-llms-friendly' ),
			];
		}

		try {
			// Copy content before the replacement section.
			$bytes_copied = stream_copy_to_stream( $source_handle, $temp_handle, $start_pos );
			if ( $bytes_copied !== $start_pos ) {
				throw new Exception( 'Failed to copy content before replacement section.' );
			}

			// Write new content.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming operations require direct file writing
			$bytes_written = fwrite( $temp_handle, $new_content );
			if ( $bytes_written !== strlen( $new_content ) ) {
				throw new Exception( 'Failed to write new content.' );
			}

			// Skip the old content section.
			fseek( $source_handle, $end_pos );

			// Copy remaining content.
			stream_copy_to_stream( $source_handle, $temp_handle );

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
			fclose( $source_handle );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
			fclose( $temp_handle );

			// Replace original file with updated version.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic file replacement required for streaming operations
			if ( ! rename( $temp_file, $file_path ) ) {
				throw new Exception( 'Failed to replace original file with updated version.' );
			}

			return [ 'success' => true ];

		} catch ( Exception $e ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
			fclose( $source_handle );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming operations require direct file handles
			fclose( $temp_handle );
			if ( file_exists( $temp_file ) ) {
				wp_delete_file( $temp_file );
			}
			return [
				'success' => false,
				'message' => sprintf( 
					/* translators: %s: error message */
					__( 'Streaming file update failed: %s', 'ambiscale-llms-friendly' ), 
					$e->getMessage() 
				),
			];
		}
	}

	/**
	 * Get posts that need incremental updates.
	 *
	 * @param array $post_ids Specific post IDs to check (optional).
	 * @return array Array of post data that needs updates.
	 */
	private static function get_posts_needing_updates( array $post_ids = [] ): array {
		global $wpdb;
		
		$posts_table = DatabaseService::get_posts_table();
		
		if ( ! empty( $post_ids ) ) {
			// SECURITY FIX: Use proper prepared statements instead of string interpolation.
			$post_ids = array_map( 'absint', $post_ids ); // Use absint for better validation.
			$post_ids = array_filter( $post_ids ); // Remove any zero/invalid IDs.
			
			if ( empty( $post_ids ) ) {
				return [];
			}
			
			$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sql = "SELECT * FROM $posts_table WHERE post_id IN ($placeholders)";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$query = $wpdb->prepare( $sql, ...$post_ids );
		} else {
			$query = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM $posts_table WHERE needs_update = %d ORDER BY post_id ASC",
				1
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$results = $wpdb->get_results( $query, ARRAY_A );
		return $results ? $results : [];
	}

	/**
	 * Group posts by file type for batch processing.
	 *
	 * @param array $posts Array of post data.
	 * @return array Posts grouped by file type.
	 */
	private static function group_posts_by_file_type( array $posts ): array {
		$options                   = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$should_generate_llms_full = filter_var( $options[ SettingsKeys::GENERATE_LLMS_FULL_TXT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		$grouped = [
			'llms_txt' => $posts, // Always update llms.txt.
		];

		if ( $should_generate_llms_full ) {
			$grouped['llms_full_txt'] = $posts;
		}

		return $grouped;
	}

	/**
	 * Get post positions in files.
	 *
	 * @param array  $post_ids Array of post IDs.
	 * @param string $file_type File type.
	 * @return array Position data indexed by post_id.
	 */
	private static function get_post_positions( array $post_ids, string $file_type ): array {
		if ( empty( $post_ids ) ) {
			return [];
		}

		global $wpdb;
		$positions_table = DatabaseService::get_positions_table();
		$content_type    = ( 'llms_full_txt' === $file_type ) ? 'full' : 'short';
		
		$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT post_id, file_type, content_type, start_position, end_position, content_length, content_hash 
			FROM $positions_table 
			WHERE post_id IN ($placeholders) AND file_type = %s AND content_type = %s";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$query = $wpdb->prepare( $sql, array_merge( $post_ids, [ $file_type, $content_type ] ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$results = $wpdb->get_results( $query, ARRAY_A );
		
		$positions = [];
		foreach ( $results as $row ) {
			$positions[ $row['post_id'] ] = $row;
		}

		return $positions;
	}

	/**
	 * Update or insert post position record.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $file_type File type.
	 * @param string $content_type Content type.
	 * @param int    $start_position Start position.
	 * @param int    $end_position End position.
	 * @param int    $content_length Content length.
	 * @param string $content_hash Content hash.
	 * @return bool Success status.
	 */
	private static function update_post_position( int $post_id, string $file_type, string $content_type, int $start_position, int $end_position, int $content_length, string $content_hash ): bool {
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

		// Use REPLACE to handle both insert and update.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->replace( $positions_table, $data );
		
		return $result !== false;
	}

	/**
	 * Adjust positions of posts that come after a modified section.
	 *
	 * @param string $file_type File type.
	 * @param string $content_type Content type.
	 * @param int    $modified_position Position where modification occurred.
	 * @param int    $size_difference Size difference (positive for growth, negative for shrinkage).
	 * @return bool Success status.
	 */
	private static function adjust_subsequent_positions( string $file_type, string $content_type, int $modified_position, int $size_difference ): bool {
		if ( $size_difference === 0 ) {
			return true;
		}

		global $wpdb;
		$positions_table = DatabaseService::get_positions_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"UPDATE $positions_table 
			SET start_position = start_position + %d, 
				end_position = end_position + %d,
				last_updated = %s
			WHERE file_type = %s 
			AND content_type = %s 
			AND start_position > %d",
			$size_difference,
			$size_difference,
			current_time( 'mysql' ),
			$file_type,
			$content_type,
			$modified_position
		) );

		return $result !== false;
	}

	/**
	 * Clear needs_update flags for processed posts.
	 *
	 * @param array $post_ids Array of post IDs (optional, clears all if empty).
	 * @return bool Success status.
	 */
	private static function clear_update_flags( array $post_ids = [] ): bool {
		global $wpdb;
		$posts_table = DatabaseService::get_posts_table();

		if ( ! empty( $post_ids ) ) {
			// SECURITY FIX: Use proper prepared statements instead of string interpolation.
			$post_ids = array_map( 'absint', $post_ids ); // Use absint for better validation.
			$post_ids = array_filter( $post_ids ); // Remove any zero/invalid IDs.
			
			if ( empty( $post_ids ) ) {
				return true;
			}
			
			$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
			$sql          = "UPDATE $posts_table SET needs_update = 0 WHERE post_id IN ($placeholders)";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$query = $wpdb->prepare( $sql, ...$post_ids );
		} else {
			$query = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"UPDATE $posts_table SET needs_update = 0 WHERE needs_update = %d",
				1
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->query( $query ) !== false;
	}

	/**
	 * Clear all position data for a specific file type.
	 * Used when regenerating files completely.
	 *
	 * @param string $file_type File type to clear positions for.
	 * @return bool Success status.
	 */
	public static function clear_file_positions( string $file_type ): bool {
		global $wpdb;
		$positions_table = DatabaseService::get_positions_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->delete( 
			$positions_table,
			[ 'file_type' => $file_type ],
			[ '%s' ]
		);

		return $result !== false;
	}

	/**
	 * Check if incremental updates are feasible for a file.
	 *
	 * @param string $file_type File type to check.
	 * @return bool True if incremental updates can be used.
	 */
	public static function can_use_incremental_updates( string $file_type ): bool {
		$file_name = ( 'llms_full_txt' === $file_type ) ? 'llms-full.txt' : 'llms.txt';
		$file_path = FilesystemService::get_llms_file_path( $file_name );

		if ( ! file_exists( $file_path ) ) {
			return false;
		}

		$file_size = filesize( $file_path );

		// Check if we have position data for this file.
		global $wpdb;
		$positions_table = DatabaseService::get_positions_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_positions = $wpdb->get_var( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(*) FROM $positions_table WHERE file_type = %s",
			$file_type
		) );

		return $has_positions > 0;
	}

	/**
	 * Remove a specific post from a file.
	 *
	 * @param int    $post_id   Post ID to remove.
	 * @param string $file_type File type ('llms_txt' or 'llms_full_txt').
	 * @return bool Success status.
	 */
	public static function remove_post_from_file( int $post_id, string $file_type ): bool {
		// Get position data for this post.
		$positions = self::get_post_positions( [ $post_id ], $file_type );
		
		if ( empty( $positions ) ) {
			// Post not found in position data, nothing to remove.
			return true;
		}

		$position  = $positions[ $post_id ];
		$file_name = ( 'llms_full_txt' === $file_type ) ? 'llms-full.txt' : 'llms.txt';
		$file_path = FilesystemService::get_llms_file_path( $file_name );

		if ( ! file_exists( $file_path ) ) {
			// File doesn't exist, consider it successful.
			return true;
		}

		// Remove the post content from file.
		$start_pos    = (int) $position['start_position'];
		$end_pos      = (int) $position['end_position'];
		$removed_size = $end_pos - $start_pos;

		try {
			// Replace the post content with empty string.
			$result = self::replace_file_section( $file_path, $start_pos, $end_pos, '' );
			
			if ( $result['success'] ) {
				// Adjust positions of subsequent posts.
				self::adjust_subsequent_positions( $file_type, $position['content_type'], $start_pos, -$removed_size );
				
				// Remove position record for deleted post.
				global $wpdb;
				$positions_table = DatabaseService::get_positions_table();
				
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->delete( 
					$positions_table,
					[ 
						'post_id'      => $post_id,
						'file_type'    => $file_type,
						'content_type' => $position['content_type'],
					],
					[ '%d', '%s', '%s' ]
				);
			}
			
			return $result['success'];

		} catch ( Exception $e ) {
			// If incremental removal fails, the position data will remain.
			// Next full regeneration will clean it up.
			return false;
		}
	}
}
