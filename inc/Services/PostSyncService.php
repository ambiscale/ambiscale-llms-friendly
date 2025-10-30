<?php
/**
 * PostSyncService.php
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

use Exception;
use WP_Post;
use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Ambiscale\LlmsFriendly\Services\DatabaseService;
use Ambiscale\LlmsFriendly\Services\MarkdownParser;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PostSyncService Class
 *
 * Handles synchronization of WordPress posts to the custom database tables.
 * This service provides efficient chunked processing for large sites and
 * manages post updates, deletions, and bulk operations.
 */
class PostSyncService {

	/**
	 * Default chunk size for processing posts
	 */
	public const DEFAULT_CHUNK_SIZE = 50;

	/**
	 * Maximum execution time per chunk (seconds)
	 */
	public const MAX_EXECUTION_TIME = 25;

	/**
	 * Option key for storing sync progress
	 */
	public const SYNC_PROGRESS_OPTION = 'ambiscale_llms_friendly_sync_progress';

	/**
	 * Option key for sync lock to prevent concurrent runs
	 */
	public const SYNC_LOCK_OPTION = 'ambiscale_llms_friendly_sync_lock';

	/**
	 * Sync all posts to the custom database table
	 *
	 * @return array Sync results
	 */
	public static function sync_all_posts(): array {
		// Check if sync is already running.
		if ( self::is_sync_running() ) {
			return [
				'success' => false,
				'message' => __( 'Sync is already running. Please wait for it to complete.', 'ambiscale-llms-friendly' ),
			];
		}

		// Check if there's existing progress (from a stopped sync).
		$existing_progress = self::get_sync_progress();
		$is_continuing     = ! empty( $existing_progress );

		// If not continuing, check if sync is actually needed.
		if ( ! $is_continuing ) {
			$stats = DatabaseService::get_statistics();
			
			// Only consider sync complete if:
			// 1. Database is not empty
			// 2. No posts need updates.
			// 3. Database has all the posts that should be there.
			if ( $stats['posts']['total'] > 0 && $stats['posts']['needs_update'] === 0 ) {
				// Get enabled post types and count total published posts.
				$post_types    = self::get_enabled_post_types();
				$total_on_site = self::get_total_posts_count( $post_types );
				
				// If database count matches site count, everything is truly up to date.
				if ( $stats['posts']['total'] === $total_on_site ) {
					return [
						'success'   => true,
						'completed' => true,
						'message'   => __( 'All posts are already up to date. No sync needed.', 'ambiscale-llms-friendly' ),
					];
				}
			}
		}

		// Set sync lock.
		self::set_sync_lock();

		try {
			$start_time = time();
			$result     = self::process_sync_batch( $start_time );
			
			// Clear lock if completed.
			if ( $result['completed'] ) {
				self::clear_sync_lock();
				self::clear_sync_progress();
			}

			// Adjust message for continuing sync.
			if ( $is_continuing && ! $result['completed'] ) {
				$result['message'] = sprintf( 
					/* translators: %1$d: number of posts already processed, %2$d: total number of posts to sync */
					__( 'Continuing sync...', 'ambiscale-llms-friendly' ),
					$result['processed'],
					$result['total']
				);
			}

			return $result;

		} catch ( Exception $e ) {
			self::clear_sync_lock();
			return [
				'success' => false,
				'message' => sprintf( 
					/* translators: %s: error message describing what went wrong during sync */
					__( 'Sync failed: %s', 'ambiscale-llms-friendly' ), 
					$e->getMessage() 
				),
			];
		}
	}

	/**
	 * Process a batch of posts during sync.
	 *
	 * @param int $start_time Start time of the sync process.
	 * @return array Batch processing results
	 */
	private static function process_sync_batch( int $start_time ): array {
		$progress  = self::get_sync_progress();
		$offset    = $progress['offset'] ?? 0;
		$processed = $progress['processed'] ?? 0;
		$errors    = $progress['errors'] ?? 0;

		// Get enabled post types.
		$post_types = self::get_enabled_post_types();
		
		if ( empty( $post_types ) ) {
			return [
				'success'   => false,
				'message'   => __( 'No post types are enabled for sync.', 'ambiscale-llms-friendly' ),
				'completed' => true,
			];
		}

		// Get total count and sync mode if not set.
		if ( ! isset( $progress['total'] ) ) {
			// Determine sync mode based on database state.
			$stats         = DatabaseService::get_statistics();
			$total_on_site = self::get_total_posts_count( $post_types );
			$posts_in_db   = $stats['posts']['total'];
			
			// If database is empty OR missing posts, treat as initial sync.
			$is_initial_sync = ( $posts_in_db === 0 ) || ( $posts_in_db < $total_on_site );
			
			// Store sync mode for persistence across chunks.
			$progress['is_initial_sync'] = $is_initial_sync;
			
			if ( $is_initial_sync ) {
				// Initial/mixed sync: count all published posts.
				$total = $total_on_site;
			} else {
				// Update sync: count only posts needing updates.
				$total = self::get_posts_needing_update_count( $post_types );
			}
			$progress['total'] = $total;
		} else {
			$total = $progress['total'];
		}

		// Get sync mode from stored progress.
		$is_initial_sync = $progress['is_initial_sync'] ?? false;

		// Get chunk size from settings with default fallback.
		$options    = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$chunk_size = intval( $options[ SettingsKeys::SYNC_CHUNK_SIZE ] ?? self::DEFAULT_CHUNK_SIZE );
		// Still allow filtering for developers.
		$chunk_size = apply_filters( 'ambiscale_llms_friendly_sync_chunk_size', $chunk_size );
		
		// Get posts to process based on sync mode.
		if ( $is_initial_sync ) {
			// Initial sync: get all published posts.
			$posts = get_posts([
				'post_type'              => $post_types,
				'post_status'            => [ 'publish' ],
				'posts_per_page'         => $chunk_size,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]);
		} else {
			// Update sync: only get posts needing updates.
			$posts = self::get_posts_needing_update( $post_types, $chunk_size, $offset );
		}

		$batch_processed = 0;
		$batch_errors    = 0;

		foreach ( $posts as $post ) {
			// Check execution time.
			if ( ( time() - $start_time ) >= self::MAX_EXECUTION_TIME ) {
				break;
			}

			try {
				self::sync_single_post( $post );
				++$batch_processed;
			} catch ( Exception $e ) {
				++$batch_errors;
			}
		}

		$processed += $batch_processed;
		$errors    += $batch_errors;
		$new_offset = $offset + count( $posts );

		// Check if we're done.
		$completed = empty( $posts ) || $new_offset >= $total;

		// Update progress.
		if ( ! $completed ) {
			self::update_sync_progress([
				'total'           => $total,
				'processed'       => $processed,
				'errors'          => $errors,
				'offset'          => $new_offset,
				'is_initial_sync' => $is_initial_sync,
				'last_update'     => current_time( 'mysql' ),
			]);
		}

		return [
			'success'   => true,
			'completed' => $completed,
			'processed' => $processed,
			'total'     => $total,
			'errors'    => $errors,
			'remaining' => max( 0, $total - $processed ),
			'message'   => $completed 
				? ( $errors > 0 
					/* translators: %1$d: number of posts processed, %2$d: number of errors encountered */
					? sprintf( __( 'Sync completed. Processed %1$d posts with %2$d errors.', 'ambiscale-llms-friendly' ), $processed, $errors )
					/* translators: %d: number of posts successfully processed */
					: sprintf( __( 'Sync completed. Processed %d posts.', 'ambiscale-llms-friendly' ), $processed )
				)
				: self::get_sync_progress_message( $is_initial_sync, $processed, $total ),
		];
	}

	/**
	 * Get appropriate sync progress message based on sync type and progress.
	 *
	 * @param bool $is_initial_sync Whether this is an initial sync.
	 * @param int  $processed      Number of posts processed so far.
	 * @param int  $total          Total number of posts to process.
	 * @return string The appropriate progress message.
	 */
	private static function get_sync_progress_message( bool $is_initial_sync, int $processed, int $total ): string {
		// For initial sync, show starting message if very few posts processed.
		if ( $is_initial_sync && $processed <= 50 ) {
			/* translators: %d: total number of posts to sync */
			return sprintf( __( 'Starting initial sync of %d posts. Converting content to markdown format...', 'ambiscale-llms-friendly' ), $total );
		}

		// For ongoing sync (initial or update), show progress.
		/* translators: %1$d: number of posts processed so far, %2$d: total number of posts to process */
		return sprintf( __( 'Processed %1$d of %2$d posts...', 'ambiscale-llms-friendly' ), $processed, $total );
	}

	/**
	 * Sync a single post to the database.
	 *
	 * @param WP_Post $post The post object.
	 * @return bool Success status.
	 */
	public static function sync_single_post( $post ): bool {
		global $wpdb;

		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		// Check if post is published.
		if ( $post->post_status !== 'publish' ) {
			// Remove non-published posts from our table.
			self::remove_post( $post->ID );
			return false;
		}

		// Check if post type is enabled.
		$enabled_types = self::get_enabled_post_types();
		if ( ! in_array( $post->post_type, $enabled_types, true ) ) {
			// Remove posts of disabled types from our table.
			self::remove_post( $post->ID );
			return false;
		}

		$table = DatabaseService::get_posts_table();
		
		// Get post content and create hash.
		$content      = self::get_post_content( $post );
		$content_hash = hash( 'sha256', wp_json_encode([
			'title'    => $post->post_title,
			'content'  => $content,
			'excerpt'  => $post->post_excerpt,
			'modified' => $post->post_modified,
		]));

		// Check if post exists in our table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for sync check
		$existing = $wpdb->get_row( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT id, content_hash, needs_update FROM $table WHERE post_id = %d",
			$post->ID
		) );

		// Determine if post needs update.
		if ( $existing && $existing->content_hash !== $content_hash ) {
			// Content changed, mark as needing update.
			$needs_update = 1;
		} else {
			// For existing posts with same content, or new posts, check if they need to be in files.
			$should_be_in_files = self::should_post_be_in_files( $post->ID );
			$needs_update       = $should_be_in_files ? 1 : 0;
		}

		$post_data = [
			'post_id'       => $post->ID,
			'post_type'     => $post->post_type,
			'post_title'    => $post->post_title,
			'post_content'  => $content,
			'post_excerpt'  => self::get_post_excerpt( $post ),
			'post_url'      => get_permalink( $post->ID ),
			'post_modified' => $post->post_modified,
			'content_hash'  => $content_hash,
			'file_path'     => self::get_post_file_path( $post ),
			'needs_update'  => $needs_update,
		];

		if ( $existing ) {
			// Update existing record.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update for sync
			$result = $wpdb->update(
				$table,
				$post_data,
				[ 'post_id' => $post->ID ],
				[
					'%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', 
					'%s', '%d', '%s',
				],
				[ '%d' ]
			);
		} else {
			// Insert new record.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table insert for sync
			$result = $wpdb->insert(
				$table,
				$post_data,
				[
					'%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', 
					'%s', '%d',
				]
			);
		}

		// If successful and this was a forced update, immediately clear the needs_update flag.
		if ( $result !== false && $needs_update === 1 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update for flag clearing
			$wpdb->update(
				$table,
				[ 'needs_update' => 0 ],
				[ 'post_id' => $post->ID ],
				[ '%d' ],
				[ '%d' ]
			);
		}

		return $result !== false;
	}

	/**
	 * Remove a post from the sync table.
	 *
	 * @param int $post_id Post ID to remove.
	 * @return bool Success status.
	 */
	public static function remove_post( int $post_id ): bool {
		global $wpdb;

		$table = DatabaseService::get_posts_table();
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table delete for post removal
		$result = $wpdb->delete(
			$table,
			[ 'post_id' => $post_id ],
			[ '%d' ]
		);

		return $result !== false;
	}

	/**
	 * Get post content for syncing in markdown format.
	 *
	 * This generates markdown content ready for individual .txt files,
	 * using the same approach as ContentBuilder::get_post_full_md().
	 *
	 * @param WP_Post $post The post object.
	 * @return string Post content in markdown format.
	 */
	private static function get_post_content( $post ): string {
		// Create HTML with content only (title will be added when generating files).
		$raw_html = apply_filters( 'the_content', $post->post_content );

		// Convert HTML to markdown.
		$parsed_md = MarkdownParser::parse_html( $raw_html );

		return trim( $parsed_md );
	}

	/**
	 * Get post excerpt for syncing.
	 *
	 * @param WP_Post $post The post object.
	 * @return string Post excerpt.
	 */
	private static function get_post_excerpt( $post ): string {
		// Check for custom excerpt from metabox.
		$custom_excerpt = get_post_meta( $post->ID, SettingsKeys::METABOX_CUSTOM_EXCERPT, true );
		
		if ( ! empty( $custom_excerpt ) ) {
			return trim( $custom_excerpt );
		}

		// Use post excerpt if available.
		if ( ! empty( $post->post_excerpt ) ) {
			return trim( $post->post_excerpt );
		}

		// Only generate automatic excerpt if setting is enabled.
		$options                  = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$generate_trimmed_excerpt = filter_var( $options[ SettingsKeys::GENERATE_TRIMMED_POSTS_EXCERPTS ], FILTER_VALIDATE_BOOLEAN );
		
		if ( $generate_trimmed_excerpt ) {
			// Trim the post content to 250 characters maximum.
			$content = self::get_post_content( $post );
			return self::truncate_to_characters( $content, 250 );
		}

		return '';
	}

	/**
	 * Truncate text to a maximum number of characters and add ellipsis if needed.
	 *
	 * @param string $text The text to truncate.
	 * @param int    $max_chars Maximum number of characters.
	 * @return string Truncated text with ellipsis if needed.
	 */
	private static function truncate_to_characters( string $text, int $max_chars ): string {
		$text = trim( $text );
		
		if ( mb_strlen( $text ) <= $max_chars ) {
			return $text;
		}
		
		$truncated = mb_substr( $text, 0, $max_chars );
		return $truncated . '...';
	}

	/**
	 * Get file path for individual post file.
	 *
	 * @param WP_Post $post The post object.
	 * @return string File path.
	 */
	private static function get_post_file_path( $post ): string {
		$sanitized_title = sanitize_file_name( $post->post_title );
		if ( empty( $sanitized_title ) ) {
			$sanitized_title = 'post-' . $post->ID;
		}
		
		return sprintf( '%s/%s-%d.txt', $post->post_type, $sanitized_title, $post->ID );
	}

	/**
	 * Get enabled post types from settings.
	 *
	 * @return array Enabled post types.
	 */
	public static function get_enabled_post_types(): array {
		$options    = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$post_types = [];

		$available_types = get_post_types( [ 'public' => true ], 'names' );
		
		foreach ( $available_types as $post_type ) {
			$enabled_key = sprintf( SettingsKeys::PT_ENABLED, $post_type );
			if ( ! empty( $options[ $enabled_key ] ) ) {
				$post_types[] = $post_type;
			}
		}

		return $post_types;
	}

	/**
	 * Get total count of posts to sync.
	 *
	 * @param array $post_types Post types to count.
	 * @return int Total posts count.
	 */
	public static function get_total_posts_count( array $post_types ): int {
		$query = new \WP_Query([
			'post_type'      => $post_types,
			'post_status'    => [ 'publish' ],
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => false,
		]);

		return $query->found_posts;
	}

	/**
	 * Check if database sync is complete and ready for file generation.
	 *
	 * @return array {
	 *     Array containing sync status information.
	 *     
	 *     @type bool   $is_complete Whether sync is complete.
	 *     @type string $message    Status message explaining the state.
	 *     @type int    $total_posts Total posts that should be synced.
	 *     @type int    $synced_posts Posts currently in database.
	 *     @type int    $needs_update Posts that need updating.
	 * }
	 */
	public static function is_sync_complete(): array {
		// Check if sync is currently running.
		if ( self::is_sync_running() ) {
			return [
				'is_complete'  => false,
				'message'      => __( 'Sync is currently running. Please wait for it to complete before generating files.', 'ambiscale-llms-friendly' ),
				'total_posts'  => 0,
				'synced_posts' => 0,
				'needs_update' => 0,
			];
		}

		// Get enabled post types.
		$enabled_post_types = self::get_enabled_post_types();
		
		if ( empty( $enabled_post_types ) ) {
			return [
				'is_complete'  => false,
				'message'      => __( 'No post types are enabled for sync. Please enable at least one post type in settings.', 'ambiscale-llms-friendly' ),
				'total_posts'  => 0,
				'synced_posts' => 0,
				'needs_update' => 0,
			];
		}

		// Get statistics.
		$stats                 = DatabaseService::get_statistics();
		$total_published_posts = self::get_total_posts_count( $enabled_post_types );
		$synced_posts          = $stats['posts']['total'];
		$needs_update          = $stats['posts']['needs_update'];

		// Check if database is empty.
		if ( $synced_posts === 0 ) {
			return [
				'is_complete'  => false,
				'message'      => __( 'Database is empty. Please run "Sync Posts to Database" first.', 'ambiscale-llms-friendly' ),
				'total_posts'  => $total_published_posts,
				'synced_posts' => $synced_posts,
				'needs_update' => $needs_update,
			];
		}

		// Check if there are posts that need updating.
		if ( $needs_update > 0 ) {
			return [
				'is_complete'  => false,
				'message'      => sprintf(
					/* translators: %d: number of posts that need updating */
					__( '%d posts need updating. Please run "Sync Posts to Database" to update them.', 'ambiscale-llms-friendly' ),
					$needs_update
				),
				'total_posts'  => $total_published_posts,
				'synced_posts' => $synced_posts,
				'needs_update' => $needs_update,
			];
		}

		// Check if database has all the posts that should be there.
		if ( $synced_posts < $total_published_posts ) {
			$missing_posts = $total_published_posts - $synced_posts;
			return [
				'is_complete'  => false,
				'message'      => sprintf(
					/* translators: %d: number of missing posts */
					__( '%d posts are missing from the database. Please run "Sync Posts to Database" to sync them.', 'ambiscale-llms-friendly' ),
					$missing_posts
				),
				'total_posts'  => $total_published_posts,
				'synced_posts' => $synced_posts,
				'needs_update' => $needs_update,
			];
		}

		// All checks passed - sync is complete.
		return [
			'is_complete'  => true,
			'message'      => __( 'Database sync is complete. Click "Regenerate export files" to start processing. Do not close this window during processing.', 'ambiscale-llms-friendly' ),
			'total_posts'  => $total_published_posts,
			'synced_posts' => $synced_posts,
			'needs_update' => $needs_update,
		];
	}

	/**
	 * Check if sync is currently running.
	 *
	 * @return bool Whether sync is running.
	 */
	public static function is_sync_running(): bool {
		$lock = get_option( self::SYNC_LOCK_OPTION );
		
		if ( ! $lock ) {
			return false;
		}

		// Check if lock is stale (older than 5 minutes).
		$lock_time = strtotime( $lock );
		if ( ( time() - $lock_time ) > 300 ) {
			self::clear_sync_lock();
			return false;
		}

		return true;
	}

	/**
	 * Set sync lock.
	 *
	 * @return void
	 */
	private static function set_sync_lock(): void {
		update_option( self::SYNC_LOCK_OPTION, current_time( 'mysql' ) );
	}

	/**
	 * Clear sync lock.
	 *
	 * @return void
	 */
	public static function clear_sync_lock(): void {
		delete_option( self::SYNC_LOCK_OPTION );
	}

	/**
	 * Get sync progress.
	 *
	 * @return array Sync progress data
	 */
	public static function get_sync_progress(): array {
		return get_option( self::SYNC_PROGRESS_OPTION, [] );
	}

	/**
	 * Update sync progress.
	 *
	 * @param array $progress Progress data.
	 * @return void
	 */
	private static function update_sync_progress( array $progress ): void {
		update_option( self::SYNC_PROGRESS_OPTION, $progress );
	}

	/**
	 * Clear sync progress.
	 *
	 * @return void
	 */
	public static function clear_sync_progress(): void {
		delete_option( self::SYNC_PROGRESS_OPTION );
	}

	/**
	 * Continue sync from where it left off.
	 *
	 * @return array Sync results
	 */
	public static function continue_sync(): array {
		if ( ! self::is_sync_running() ) {
			return [
				'success' => false,
				'message' => __( 'No sync in progress.', 'ambiscale-llms-friendly' ),
			];
		}

		$start_time = time();
		$result     = self::process_sync_batch( $start_time );
		
		// Clear lock if completed.
		if ( $result['completed'] ) {
			self::clear_sync_lock();
			self::clear_sync_progress();
			
			// Set success transient notice for page reload.
			set_transient( 'ambiscale_llms_friendly_sync_notice', [
				'type'    => 'success',
				'message' => $result['message'],
			], 30 );
		}

		return $result;
	}

	/**
	 * Clear needs_update flags for posts that were already processed in current session.
	 *
	 * @return void
	 */
	public static function clear_processed_update_flags(): void {
		global $wpdb;
		
		$progress = self::get_sync_progress();
		if ( empty( $progress ) || empty( $progress['processed'] ) ) {
			return;
		}

		$processed_count = (int) $progress['processed'];
		if ( $processed_count <= 0 ) {
			return;
		}

		// Get enabled post types (same logic as sync process).
		$post_types = self::get_enabled_post_types();
		if ( empty( $post_types ) ) {
			return;
		}

		// Get the same posts in the same order as they were processed.
		$processed_posts = get_posts([
			'post_type'              => $post_types,
			'post_status'            => [ 'publish' ],
			'posts_per_page'         => $processed_count,
			'offset'                 => 0,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		]);

		if ( empty( $processed_posts ) ) {
			return;
		}

		// Clear needs_update flag for these processed posts.
		$table = DatabaseService::get_posts_table();
		
		// Create placeholders for IN clause and prepare values array.
		$post_id_placeholders = implode( ', ', array_fill( 0, count( $processed_posts ), '%d' ) );
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table bulk update for processed posts.
		$wpdb->query( 
			$wpdb->prepare( 
				"UPDATE $table SET needs_update = 0 WHERE post_id IN ($post_id_placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic placeholders for IN clause.
				...$processed_posts 
			)
		);
	}

	/**
	 * Get count of posts that need updating.
	 *
	 * @param array $post_types Array of post types to count.
	 * @return int Count of posts needing update.
	 */
	private static function get_posts_needing_update_count( array $post_types ): int {
		global $wpdb;

		// Return 0 if no post types provided.
		if ( empty( $post_types ) ) {
			return 0;
		}

		$posts_table = DatabaseService::get_posts_table();
		
		// Create placeholders for IN clause.
		$post_types_placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table count for update status.
		$count = $wpdb->get_var( 
			$wpdb->prepare( 
				"SELECT COUNT(*) FROM $posts_table WHERE post_type IN ($post_types_placeholders) AND needs_update = 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic placeholders for IN clause.
				...$post_types 
			)
		);

		return (int) $count;
	}

	/**
	 * Get posts that need updating.
	 *
	 * @param array $post_types Array of post types to get.
	 * @param int   $limit      Number of posts to get.
	 * @param int   $offset     Offset for pagination.
	 * @return array Array of WP_Post objects.
	 */
	private static function get_posts_needing_update( array $post_types, int $limit, int $offset ): array {
		global $wpdb;

		// Return empty array if no post types provided.
		if ( empty( $post_types ) ) {
			return [];
		}

		$posts_table = DatabaseService::get_posts_table();
		
		// Create placeholders for IN clause and prepare values array.
		$post_types_placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
		$prepare_values          = array_merge( $post_types, [ $limit, $offset ] );

		// Get post IDs that need updating.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for posts needing update.
		$post_ids = $wpdb->get_col( 
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic placeholders for IN clause with LIMIT/OFFSET parameters.
			$wpdb->prepare( 
				"SELECT post_id FROM $posts_table WHERE post_type IN ($post_types_placeholders) AND needs_update = 1 ORDER BY post_id ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and dynamic placeholders.
				...$prepare_values 
			)
		);

		if ( empty( $post_ids ) ) {
			return [];
		}

		// Get the actual post objects.
		return get_posts([
			'post__in'               => array_map( 'intval', $post_ids ),
			'post_type'              => $post_types,
			'post_status'            => [ 'publish' ],
			'posts_per_page'         => count( $post_ids ),
			'orderby'                => 'post__in',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		]);
	}

	/**
	 * Check if a post should be in the generated files but isn't.
	 *
	 * @param int $post_id Post ID to check.
	 * @return bool True if post needs to be added to files.
	 */
	private static function should_post_be_in_files( int $post_id ): bool {
		// Check if post has position records in any file.
		global $wpdb;
		$positions_table = DatabaseService::get_positions_table();
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_positions = $wpdb->get_var( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(*) FROM $positions_table WHERE post_id = %d",
			$post_id
		) );

		// If post has no position records, it needs to be added to files.
		return $has_positions == 0;
	}
} 
