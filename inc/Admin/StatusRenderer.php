<?php
/**
 * StatusRenderer.php
 *
 * @package Ambiscale\LlmsFriendly\Admin
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Admin;

use Ambiscale\LlmsFriendly\Services\FilesystemService;
use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Ambiscale\LlmsFriendly\Services\DatabaseService;
use Ambiscale\LlmsFriendly\Services\PostSyncService;
use Ambiscale\LlmsFriendly\Services\FileContentManager;

/**
 * StatusRenderer Class
 *
 * Responsible for rendering the file/directory status table
 * in the Ambiscale LLMs Friendly plugin settings.
 */
class StatusRenderer {

	/**
	 * Renders the regeneration controls section.
	 *
	 * @return void
	 */
	public static function render_regeneration_controls(): void {
		echo '<h4>' . esc_html__( 'LLMs data and files regeneration', 'ambiscale-llms-friendly' ) . '</h4>';

		// Check if file generation is running.
		$is_generation_running = FileContentManager::is_generation_running();
		$generation_progress   = FileContentManager::get_generation_progress();

		if ( $is_generation_running ) {
			echo '<div class="notice notice-info inline" id="generation-progress-notice">';
			if ( ! empty( $generation_progress ) ) {
				$files_to_generate  = $generation_progress['files_to_generate'] ?? [];
				$current_file_index = $generation_progress['current_file_index'] ?? 0;
				$current_file       = $generation_progress['current_file'] ?? '';
				$posts_processed    = $generation_progress['posts_processed'] ?? 0;
				$step               = $generation_progress['step'] ?? 'header';
				
				$files_total = count( $files_to_generate );
				$files_done  = $current_file_index;
				
				// Calculate rough percentage.
				if ( $files_total > 0 ) {
					$base_percentage = ( $files_done / $files_total ) * 100;
					// Add some progress within current file based on posts processed.
					$within_file_progress = $posts_processed > 0 ? min( 20, $posts_processed / 50 ) : 0;
					$percentage           = min( 100, round( $base_percentage + $within_file_progress, 1 ) );
				} else {
					$percentage = 0;
				}
				
				echo '<p id="generation-progress-text">';
				if ( $posts_processed > 0 ) {
					printf( 
						/* translators: %1$s: file name, %2$d: number of posts */
						esc_html__( 'Processing %1$s... (%2$d posts)', 'ambiscale-llms-friendly' ),
						esc_html( $current_file ),
						(int) $posts_processed
					);
				} else {
					printf( 
						// translators: %1$s is current file.
						esc_html__( 'Starting %1$s...', 'ambiscale-llms-friendly' ),
						esc_html( $current_file )
					);
				}
				echo '</p>';
				
				echo '<div class="llms-progress-bar">';
				echo '<div class="llms-progress-fill" style="width: ' . esc_attr( $percentage ) . '%"></div>';
				echo '</div>';
			} else {
				echo '<p>' . esc_html__( 'File generation is running... Please do not close this window until completion.', 'ambiscale-llms-friendly' ) . '</p>';
			}
			echo '</div>';
		}

		// Check sync status before showing regeneration controls.
		$sync_status = PostSyncService::is_sync_complete();
		
		if ( ! $sync_status['is_complete'] ) {
			// Show warning if sync is not complete.
			echo '<div class="notice notice-warning inline">';
			echo '<p><strong>' . esc_html__( 'Sync Required', 'ambiscale-llms-friendly' ) . ':</strong> ' . esc_html( $sync_status['message'] ) . '</p>';
			echo '</div>';
			echo '<p>' . esc_html__( 'File generation requires a complete database sync. Please complete the sync process before regenerating files.', 'ambiscale-llms-friendly' ) . '</p>';
		} else {
			// Show success message if sync is complete.
			echo '<div class="notice notice-success inline">';
			echo '<p><strong>' . esc_html__( 'Ready', 'ambiscale-llms-friendly' ) . ':</strong> ' . esc_html( $sync_status['message'] ) . '</p>';
			echo '</div>';
			echo '<p>' . esc_html__( 'Click the button to regenerate all the export files using the synced database content.', 'ambiscale-llms-friendly' ) . '</p>';
		}
		
		echo '<div class="llms-sync-controls">';
		
		if ( $is_generation_running ) {
			echo '<button type="button" id="generate-files-btn" class="button button-secondary" disabled>';
			echo esc_html__( 'Processing...', 'ambiscale-llms-friendly' );
			echo '</button>';
		} else {
			// Disable button if sync is not complete.
			$button_disabled = ! $sync_status['is_complete'] ? ' disabled' : '';
			$button_class    = $sync_status['is_complete'] ? 'button-primary' : 'button-secondary';
			
			echo '<button type="button" id="generate-files-btn" class="button ' . esc_attr( $button_class ) . '"' . esc_attr( $button_disabled ) . '>';
			echo esc_html__( 'Regenerate export files', 'ambiscale-llms-friendly' );
			echo '</button>';
		}
		
		echo '</div>';
		
		// Show last generation time.
		$options   = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$timestamp = ! empty( $options[ SettingsKeys::LAST_GENERATION_TIME ] ) ? (int) $options[ SettingsKeys::LAST_GENERATION_TIME ] : 0;
		
		if ( $timestamp > 0 ) {
			$datetime_formatted = wp_date(
				get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
				$timestamp
			);
			
			printf(
				'<p>%s <strong>%s</strong></p>',
				esc_html__( 'Last generation:', 'ambiscale-llms-friendly' ),
				esc_html( $datetime_formatted )
			);
		}
	}

	/**
	 * Renders the status of the export directory and its files.
	 *
	 * @return void
	 */
	public static function render_file_directory_status(): void {
		// Render regeneration controls first.
		self::render_regeneration_controls();
		// Use your FilesystemService to get the export directory & URL.
		$export_dir = FilesystemService::get_export_dir();
		$export_url = FilesystemService::get_export_url();

		// Get settings to check if llms-full.txt should be generated.
		$options                   = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$should_generate_llms_full = filter_var( $options[ SettingsKeys::GENERATE_LLMS_FULL_TXT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		// Build files to check dynamically.
		$files_to_check = [ 'llms.txt' ];
		if ( $should_generate_llms_full ) {
			$files_to_check[] = 'llms-full.txt';
		}

		echo '<p>' . esc_html__( 'Below is the status of your export directory and generated files:', 'ambiscale-llms-friendly' ) . '</p>';

		// Check directory existence and writability using WordPress filesystem API.
		global $wp_filesystem;
		
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		
		WP_Filesystem();
		
		$dir_exists   = $wp_filesystem->is_dir( $export_dir );
		$dir_writable = $wp_filesystem->is_writable( $export_dir );

		// Check if files are generated in root.
		$generate_in_root = filter_var( $options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );
		$root_writable    = FilesystemService::is_root_directory_writable();

		// Render a directory information table.
		$directory_rows = [
			[
				esc_html__( 'Export Directory Path', 'ambiscale-llms-friendly' ),
				'<code>' . esc_html( $export_dir ) . '</code>',
			],
			[
				esc_html__( 'Directory Exists', 'ambiscale-llms-friendly' ),
				self::get_status_span( $dir_exists, 'Yes', 'No' ),
			],
			[
				esc_html__( 'Directory Writable', 'ambiscale-llms-friendly' ),
				self::get_status_span( $dir_writable, 'Yes', 'No' ),
			],
			[
				esc_html__( 'File Location Mode', 'ambiscale-llms-friendly' ),
				$generate_in_root ? 
					'<span class="llms-status-info">' . esc_html__( 'WordPress Root Directory', 'ambiscale-llms-friendly' ) . '</span>' :
					'<span class="llms-status-info">' . esc_html__( 'Export Directory with URL Rewriting', 'ambiscale-llms-friendly' ) . '</span>',
			],
		];

		// Add root directory writability if files are set to be in root.
		if ( $generate_in_root ) {
			$directory_rows[] = [
				esc_html__( 'Root Directory Writable', 'ambiscale-llms-friendly' ),
				self::get_status_span( $root_writable, 'Yes', 'No' ),
			];
		}

		self::render_table(
			$directory_rows,
			[
				esc_html__( 'Directory Property', 'ambiscale-llms-friendly' ),
				esc_html__( 'Status', 'ambiscale-llms-friendly' ),
			]
		);

		// Render a files table.
		$file_rows = [];
		foreach ( $files_to_check as $file_name ) {
			$file_path   = FilesystemService::get_llms_file_path( $file_name );
			$file_exists = $wp_filesystem->exists( $file_path );
			
			// For files in root, link directly to the file. For files in export directory, use export URL.
			if ( $should_generate_llms_full || $file_name === 'llms.txt' ) {
				if ( ! function_exists( 'get_home_path' ) ) {
					require_once ABSPATH . 'wp-admin/includes/file.php';
				}
				$home_path = get_home_path();
				if ( strpos( $file_path, $home_path ) === 0 ) {
					// File is in root directory.
					$file_link = home_url( $file_name );
				} else {
					// File is in export directory.
					$file_link = ( '#' !== $export_url ) ? trailingslashit( $export_url ) . $file_name : '#';
				}
			} else {
				$file_link = '#';
			}

			$file_rows[] = [
				'<code>' . esc_html( $file_name ) . '</code>',
				self::get_status_span( $file_exists, 'Exists', 'Not found' ),
				$file_exists && '#' !== $file_link
					? '<a class="llms-file-link" href="' . esc_url( $file_link ) . '" target="_blank">'
						. esc_html__( 'Open file', 'ambiscale-llms-friendly' )
						. '</a>'
					: '-',
			];
		}

		self::render_table(
			$file_rows,
			[
				esc_html__( 'File Name', 'ambiscale-llms-friendly' ),
				esc_html__( 'File Status', 'ambiscale-llms-friendly' ),
				esc_html__( 'Action', 'ambiscale-llms-friendly' ),
			]
		);
	}

	/**
	 * Renders a simple HTML table with the given rows and headers,
	 * allowing safe HTML in table cells.
	 *
	 * @param array $rows    Table rows, each sub-array is a row of cell contents (some may contain HTML).
	 * @param array $headers Table headers, an array of plain-text strings.
	 *
	 * @return void
	 */
	public static function render_table( array $rows, array $headers ): void {
		echo '<table class="llms-fancy-table">';
		echo '<thead><tr>';

		// Headers are typically plain text, so we escape with esc_html().
		foreach ( $headers as $header ) {
			echo '<th>' . esc_html( $header ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		// Cells may contain safe HTML, so use wp_kses_post() to allow limited HTML.
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td>' . wp_kses_post( $cell ) . '</td>';
			}
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Generate a span element for a status message.
	 *
	 * @param bool   $condition  The condition to check.
	 * @param string $true_text  The text to display when condition is true.
	 * @param string $false_text The text to display when condition is false.
	 *
	 * @return string The HTML span element, escaped for safety.
	 */
	public static function get_status_span( bool $condition, string $true_text, string $false_text ): string {
		$status_class = $condition ? 'llms-status-exists' : 'llms-status-not-exists';
		$status_text  = $condition ? $true_text : $false_text;

		return sprintf(
			'<span class="%s">%s</span>',
			esc_attr( $status_class ),
			esc_html( $status_text )
		);
	}

	/**
	 * Renders the database status and sync controls
	 *
	 * @return void
	 */
	public static function render_database_status(): void {
		// Sync controls first.
		self::render_sync_controls();
		
		echo '<h3>' . esc_html__( 'Database Status', 'ambiscale-llms-friendly' ) . '</h3>';
		
		// Check if tables exist.
		$tables_exist = DatabaseService::tables_exist();
		
		if ( ! $tables_exist ) {
			echo '<div class="notice notice-error inline">';
			echo '<p>' . esc_html__( 'Database tables are missing. Please deactivate and reactivate the plugin.', 'ambiscale-llms-friendly' ) . '</p>';
			echo '</div>';
			return;
		}

		// Get database statistics.
		$stats = DatabaseService::get_statistics();

		// Get total published posts that should be in database.
		$enabled_post_types    = PostSyncService::get_enabled_post_types();
		$total_published_posts = 0;
		if ( ! empty( $enabled_post_types ) ) {
			$total_published_posts = PostSyncService::get_total_posts_count( $enabled_post_types );
		}

		// Database table status.
		$db_rows = [
			[
				esc_html__( 'Ambiscale LLMs Friendly Database Tables', 'ambiscale-llms-friendly' ),
				self::get_status_span( $tables_exist, 'Installed', 'Missing' ),
			],
			[
				esc_html__( 'Total Published Posts &amp; Pages', 'ambiscale-llms-friendly' ),
				'<span class="llms-status-info">' . number_format( $total_published_posts ) . '</span>',
			],
			[
				esc_html__( 'Synced Posts in Ambiscale LLMs Friendly Database', 'ambiscale-llms-friendly' ),
				'<span class="llms-status-info">' . number_format( $stats['posts']['total'] ) . '</span>',
			],
			[
				esc_html__( 'Synced Posts Needing Update', 'ambiscale-llms-friendly' ),
				self::get_sync_status_display( $stats['posts']['total'], $stats['posts']['needs_update'] ),
			],
		];

		// Add post type breakdown.
		if ( ! empty( $stats['posts']['by_type'] ) ) {
			$type_breakdown = [];
			foreach ( $stats['posts']['by_type'] as $type => $count ) {
				$type_breakdown[] = sprintf( '%s: %s', $type, number_format( $count ) );
			}
			$db_rows[] = [
				esc_html__( 'Synced Posts by Type', 'ambiscale-llms-friendly' ),
				'<span class="llms-status-info">' . implode( ', ', $type_breakdown ) . '</span>',
			];
		}

		self::render_table(
			$db_rows,
			[
				esc_html__( 'Database Property', 'ambiscale-llms-friendly' ),
				esc_html__( 'Status', 'ambiscale-llms-friendly' ),
			]
		);
	}

	/**
	 * Renders the sync controls section.
	 *
	 * @return void
	 */
	public static function render_sync_controls(): void {
		echo '<h3>' . esc_html__( 'Post Synchronization', 'ambiscale-llms-friendly' ) . '</h3>';

		// Check if sync is running.
		$is_sync_running = PostSyncService::is_sync_running();
		$sync_progress   = PostSyncService::get_sync_progress();

		if ( $is_sync_running ) {
			echo '<div class="notice notice-info inline" id="sync-progress-notice">';
			if ( ! empty( $sync_progress ) ) {
				$processed  = $sync_progress['processed'] ?? 0;
				$total      = $sync_progress['total'] ?? 0;
				$percentage = $total > 0 ? round( ( $processed / $total ) * 100, 1 ) : 0;
				
				echo '<p id="sync-progress-text">';
				printf( 
					// translators: %1$d is processed posts, %2$d is total posts, %3$s is percentage.
					esc_html__( 'Sync in progress: %1$d of %2$d posts processed (%3$s%%)', 'ambiscale-llms-friendly' ),
					(int) $processed,
					(int) $total,
					esc_html( $percentage )
				);
				echo '</p>';
				
				echo '<div class="llms-progress-bar">';
				echo '<div class="llms-progress-fill" style="width: ' . esc_attr( $percentage ) . '%"></div>';
				echo '</div>';
			} else {
				echo '<p>' . esc_html__( 'Sync is running...', 'ambiscale-llms-friendly' ) . '</p>';
			}
			echo '</div>';
		}

		echo '<div class="llms-sync-controls">';
		
		// Sync posts button.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display: inline-block; margin-right: 10px;">';
		wp_nonce_field( 'sync_posts', '_wpnonce' );
		echo '<input type="hidden" name="action" value="ambiscale_llms_friendly_sync_posts">';
		
		if ( $is_sync_running ) {
			echo '<button type="button" id="continue-sync-btn" class="button button-secondary" disabled>';
			echo esc_html__( 'Processing...', 'ambiscale-llms-friendly' );
			echo '</button>';
			echo ' ';
			echo '<button type="button" id="stop-sync-btn" class="button button-secondary">';
			echo esc_html__( 'Stop Sync', 'ambiscale-llms-friendly' );
			echo '</button>';
		} else {
			echo '<button type="submit" class="button button-secondary">';
			echo esc_html__( 'Sync Posts to Database', 'ambiscale-llms-friendly' );
			echo '</button>';
		}
		echo '</form>';

		// Clear database button.
		if ( ! $is_sync_running ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display: inline-block;" ';
			echo 'onsubmit="return confirm(\'' . esc_js( __( 'Are you sure you want to clear the sync database? This will remove all cached post data and you will need to sync again.', 'ambiscale-llms-friendly' ) ) . '\');">';
			wp_nonce_field( 'clear_sync_db', '_wpnonce' );
			echo '<input type="hidden" name="action" value="ambiscale_llms_friendly_clear_sync_db">';
			echo '<button type="submit" class="button button-secondary">';
			echo esc_html__( 'Clear Sync Database', 'ambiscale-llms-friendly' );
			echo '</button>';
			echo '</form>';
		}

		echo '</div>';


		echo '<p class="description">';
		esc_html_e( 'Sync posts to the database for efficient processing. Large sites will sync automatically in batches. Use the Stop button to halt the process at any time.', 'ambiscale-llms-friendly' );
		echo '</p>';
	}

	/**
	 * Get sync status display based on total posts and posts needing update
	 *
	 * @param int $total_posts Total posts in database.
	 * @param int $posts_needing_update Posts that need updating.
	 * @return string HTML for sync status display
	 */
	private static function get_sync_status_display( int $total_posts, int $posts_needing_update ): string {
		if ( $total_posts === 0 ) {
			// No posts in database - needs initial sync.
			return '<span class="llms-status-warning">' . esc_html__( 'Database empty - Run initial sync', 'ambiscale-llms-friendly' ) . '</span>';
		} elseif ( $posts_needing_update > 0 ) {
			// Some posts need updating.
			return '<span class="llms-status-warning">' . number_format( $posts_needing_update ) . '</span>';
		} else {
			// All posts are up to date.
			return '<span class="llms-status-success">' . esc_html__( 'All up to date', 'ambiscale-llms-friendly' ) . '</span>';
		}
	}
}
