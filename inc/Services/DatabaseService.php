<?php
/**
 * DatabaseService.php
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DatabaseService Class
 *
 * Handles the creation and management of custom database tables for the Ambiscale LLMs Friendly plugin.
 * This class is responsible for creating, updating, and cleaning up database tables that store
 * post metadata, generation state, and file tracking information.
 */
class DatabaseService {

	/**
	 * Table names (without WordPress prefix)
	 */
	public const TABLE_POSTS          = 'ambiscale_llms_friendly_posts';
	public const TABLE_FILE_TRACKING  = 'ambiscale_llms_friendly_file_tracking';
	public const TABLE_POST_POSITIONS = 'ambiscale_llms_friendly_post_positions';

	/**
	 * Database version for migrations
	 */
	public const DB_VERSION        = '1.0.0';
	public const DB_VERSION_OPTION = 'ambiscale_llms_friendly_db_version';

	/**
	 * Create all custom tables on plugin activation
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		// Posts table - stores cached post data with metadata.
		$posts_table = $wpdb->prefix . self::TABLE_POSTS;
		$posts_sql   = "CREATE TABLE $posts_table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			post_type varchar(20) NOT NULL,
			post_title text NOT NULL,
			post_content longtext,
			post_excerpt text,
			post_url varchar(255) NOT NULL,
			post_modified datetime NOT NULL,
			content_hash varchar(64) NOT NULL,
			file_path varchar(255),
			needs_update tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY (id),
			UNIQUE KEY post_id_unique (post_id),
			KEY post_type_idx (post_type),
			KEY needs_update_idx (needs_update),
			KEY post_modified_idx (post_modified),
			KEY content_hash_idx (content_hash)
		) $charset_collate;";

		// File tracking table - tracks generated files and their status.
		$tracking_table = $wpdb->prefix . self::TABLE_FILE_TRACKING;
		$tracking_sql   = "CREATE TABLE $tracking_table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			file_type varchar(50) NOT NULL,
			file_path varchar(255) NOT NULL,
			file_size bigint(20) unsigned,
			last_generated datetime DEFAULT CURRENT_TIMESTAMP,
			generation_time float,
			status varchar(20) NOT NULL DEFAULT 'pending',
			checksum varchar(64),
			post_count int(11) DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY file_type_unique (file_type),
			KEY file_path_idx (file_path),
			KEY status_idx (status),
			KEY last_generated_idx (last_generated)
		) $charset_collate;";

		// Post positions table - tracks where each post appears in generated files.
		$positions_table = $wpdb->prefix . self::TABLE_POST_POSITIONS;
		$positions_sql   = "CREATE TABLE $positions_table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			file_type varchar(50) NOT NULL,
			content_type varchar(10) NOT NULL DEFAULT 'short',
			start_position bigint(20) unsigned NOT NULL,
			end_position bigint(20) unsigned NOT NULL,
			content_length int(11) NOT NULL,
			content_hash varchar(64) NOT NULL,
			last_updated datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY post_file_unique (post_id, file_type, content_type),
			KEY post_id_idx (post_id),
			KEY file_type_idx (file_type),
			KEY content_type_idx (content_type),
			KEY start_position_idx (start_position),
			KEY content_hash_idx (content_hash)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $posts_sql );
		dbDelta( $tracking_sql );
		dbDelta( $positions_sql );

		// Update database version.
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );

		// Initialize file tracking records.
		self::initialize_file_tracking();
	}

	/**
	 * Initialize file tracking records for main files.
	 *
	 * @return void
	 */
	private static function initialize_file_tracking(): void {
		global $wpdb;
		
		$table = $wpdb->prefix . self::TABLE_FILE_TRACKING;
		
		$file_types = [
			'llms_txt'      => 'llms.txt',
			'llms_full_txt' => 'llms-full.txt',
		];

		foreach ( $file_types as $type => $filename ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table initialization
			$wpdb->replace(
				$table,
				[
					'file_type'      => $type,
					'file_path'      => $filename,
					'status'         => 'pending',
					'last_generated' => current_time( 'mysql' ),
				]
			);
		}
	}

	/**
	 * Drop all custom tables on plugin uninstall.
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;

		$tables = [
			$wpdb->prefix . self::TABLE_POSTS,
			$wpdb->prefix . self::TABLE_FILE_TRACKING,
			$wpdb->prefix . self::TABLE_POST_POSITIONS,
		];

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( "DROP TABLE IF EXISTS $table" );
		}

		// Remove database version option.
		delete_option( self::DB_VERSION_OPTION );
	}

	/**
	 * Get the posts table name with WordPress prefix.
	 *
	 * @return string
	 */
	public static function get_posts_table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_POSTS;
	}

	/**
	 * Get the file tracking table name with WordPress prefix.
	 *
	 * @return string
	 */
	public static function get_tracking_table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_FILE_TRACKING;
	}

	/**
	 * Get the post positions table name with WordPress prefix.
	 *
	 * @return string
	 */
	public static function get_positions_table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_POST_POSITIONS;
	}

	/**
	 * Check if database tables exist and are up to date.
	 *
	 * @return bool
	 */
	public static function tables_exist(): bool {
		global $wpdb;

		$tables = [
			self::get_posts_table(),
			self::get_tracking_table(),
			self::get_positions_table(),
		];

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Check table existence
			$table_exists = $wpdb->get_var( 
				$wpdb->prepare( 
					'SHOW TABLES LIKE %s', 
					$table 
				) 
			);

			if ( $table_exists !== $table ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get database statistics
	 *
	 * @return array
	 */
	public static function get_statistics(): array {
		global $wpdb;

		$posts_table    = self::get_posts_table();
		$tracking_table = self::get_tracking_table();

		$stats = [];

		// Posts statistics.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table statistics
		$posts_total = $wpdb->get_var( "SELECT COUNT(*) FROM $posts_table" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table statistics
		$posts_needs_update = $wpdb->get_var( "SELECT COUNT(*) FROM $posts_table WHERE needs_update = 1" );
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table statistics
		$posts_by_type = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT post_type, COUNT(*) as count FROM $posts_table GROUP BY post_type",
			ARRAY_A
		);

		// Convert post type counts to integers.
		$post_types_with_counts = [];
		if ( ! empty( $posts_by_type ) ) {
			foreach ( $posts_by_type as $row ) {
				$post_types_with_counts[ $row['post_type'] ] = (int) $row['count'];
			}
		}

		$stats['posts'] = [
			'total'        => (int) $posts_total,
			'needs_update' => (int) $posts_needs_update,
			'by_type'      => $post_types_with_counts,
		];

		// File tracking statistics.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table statistics
		$files = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT file_type, status, last_generated, file_size, post_count FROM $tracking_table",
			ARRAY_A
		);

		$stats['files'] = $files;

		return $stats;
	}

	/**
	 * Clear all posts marked for update.
	 *
	 * @return int Number of rows affected.
	 */
	public static function clear_update_flags(): int {
		global $wpdb;
		
		$table = self::get_posts_table();
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update
		return $wpdb->update(
			$table,
			[ 'needs_update' => 0 ],
			[ 'needs_update' => 1 ],
			[ '%d' ],
			[ '%d' ]
		);
	}

	/**
	 * Get posts that need updates.
	 *
	 * @param int $limit Number of posts to retrieve.
	 * @param int $offset Offset for pagination.
	 * @return array
	 */
	public static function get_posts_needing_update( int $limit = 100, int $offset = 0 ): array {
		global $wpdb;
		
		$table = self::get_posts_table();
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for updates
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM $table WHERE needs_update = 1 ORDER BY post_modified DESC LIMIT %d OFFSET %d",
				$limit,
				$offset
			),
			ARRAY_A
		);
	}
}
