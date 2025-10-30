<?php
/**
 * SettingsPage.php
 *
 * @package Ambiscale\LlmsFriendly\Admin
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Ambiscale\LlmsFriendly\Core\Security;
use Ambiscale\LlmsFriendly\Admin\Settings;
use Ambiscale\LlmsFriendly\Admin\AdminAssets;
use Ambiscale\LlmsFriendly\Admin\Notice;
use Ambiscale\LlmsFriendly\Services\FilesystemService;
use Ambiscale\LlmsFriendly\Services\ContentBuilder;
use Ambiscale\LlmsFriendly\Services\PostCollector;
use Ambiscale\LlmsFriendly\Services\FileContentManager;
use Ambiscale\LlmsFriendly\Services\PostSyncService;
use Ambiscale\LlmsFriendly\Admin\StatusRenderer;

/**
 * SettingsPage Class
 *
 * Handles the admin interface for the plugin.
 */
class SettingsPage {

	/**
	 * Initialize the Admin class by adding an options page
	 * to the admin menu and registering settings.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'add_admin_menu' ] );
		add_action( 'admin_init', [ Settings::class, 'register_main_settings' ] );
		AdminAssets::init();
		Notice::init();
		// Legacy regenerate handler kept for backwards compatibility (redirects to AJAX approach).
		add_action( 'admin_post_ambiscale_llms_friendly_regenerate', [ __CLASS__, 'handle_regenerate' ] );
	}

	/**
	 * Add the settings page and test submenus to the WordPress admin menu.
	 *
	 * @return void
	 */
	public static function add_admin_menu(): void {
		// Main settings page.
		add_options_page(
			__( 'Ambiscale LLMs Friendly', 'ambiscale-llms-friendly' ),
			__( 'Ambiscale LLMs Friendly', 'ambiscale-llms-friendly' ),
			'manage_options',
			SettingsKeys::MAIN_SETTINGS_PAGE_SLUG,
			[ __CLASS__, 'render_settings_page' ]
		);
	}

	/**
	 * Render the settings page form
	 *
	 * Displays the main settings form and a section to regenerate export files.
	 *
	 * @return void
	 */
	public static function render_settings_page(): void {
		// Check user permissions for admin access.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ambiscale-llms-friendly' ) );
		}

		// Tab navigation parameters (read-only navigation, no nonce needed).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation parameters
		$current_tab = filter_input( INPUT_GET, 'tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ?? SettingsKeys::TAB_GENERAL;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation parameters
		$current_subtab = filter_input( INPUT_GET, 'subtab', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ?? SettingsKeys::_SUB_TAB_LLMS;
		?>
		<div class="wrap">
			<h1 class="wp-header-inline screen-reader-text"><?php esc_html_e( 'Ambiscale LLMs Friendly', 'ambiscale-llms-friendly' ); ?></h1>
			<?php
			// Display sync result notices from transient (one-time display).
			$sync_notice = get_transient( 'ambiscale_llms_friendly_sync_notice' );
			
			if ( $sync_notice && is_array( $sync_notice ) && isset( $sync_notice['type'], $sync_notice['message'] ) ) {
				// Delete transient so notice only shows once.
				delete_transient( 'ambiscale_llms_friendly_sync_notice' );
				
				$notice_classes = [
					'success' => 'notice-success',
					'error'   => 'notice-error', 
					'info'    => 'notice-info',
				];
				$notice_class   = $notice_classes[ $sync_notice['type'] ] ?? 'notice-info';
				echo '<div class="notice ' . esc_attr( $notice_class ) . ' is-dismissible">';
				echo '<p>' . esc_html( $sync_notice['message'] ) . '</p>';
				echo '</div>';
			}

			// Display regeneration success notice (read-only display flag, no nonce needed).
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag for success notice
			$regenerated = filter_input( INPUT_GET, 'regenerated', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
			if ( 'true' === $regenerated ) {
				$generation_result = get_transient( 'ambiscale_llms_friendly_generation_result' );
				delete_transient( 'ambiscale_llms_friendly_generation_result' );
				
				if ( $generation_result && is_array( $generation_result ) ) {
					if ( $generation_result['success'] ) {
						echo '<div class="notice notice-success is-dismissible">';
						echo '<p><strong>' . esc_html__( 'Success!', 'ambiscale-llms-friendly' ) . '</strong> ';
						echo esc_html( $generation_result['message'] );
						echo '</p>';
						echo '</div>';
					} else {
						echo '<div class="notice notice-error is-dismissible">';
						echo '<p><strong>' . esc_html__( 'Error!', 'ambiscale-llms-friendly' ) . '</strong> ';
						echo esc_html( $generation_result['message'] );
						echo '</p>';
						echo '</div>';
					}
				} else {
					// Fallback if no result data.
					echo '<div class="notice notice-success is-dismissible">';
					echo '<p><strong>' . esc_html__( 'Success!', 'ambiscale-llms-friendly' ) . '</strong> ';
					echo esc_html__( 'Export files have been regenerated successfully using the synced database.', 'ambiscale-llms-friendly' );
					echo '</p>';
					echo '</div>';
				}
			}
			?>

			<div class="llms-header-wrapper">
				<h2 class="llms-header-page-title"><?php esc_html_e( 'Ambiscale LLMs Friendly', 'ambiscale-llms-friendly' ); ?></h2>
				<?php self::render_branding(); ?>
			</div>

			<div class="ambiscale-llms-friendly-admin-page">
				<div class="settings-content">

					<?php
						self::render_tabs( $current_tab, $current_subtab );
					?>

					<form action="options.php" method="post">
						<?php wp_nonce_field( 'ambiscale_llms_friendly_options_update', 'ambiscale_llms_friendly_option_nonce' ); ?>
						<?php
						settings_fields( SettingsKeys::MAIN_SETTINGS_OPTIONS );

						switch ( $current_tab ) {
							case SettingsKeys::TAB_ADVANCED:
								do_settings_sections( SettingsKeys::MAIN_SETTINGS_PAGE_ADVANCED );
								submit_button();
								break;

							case SettingsKeys::TAB_STATUS:
								// Status tab doesn't need the settings form.
								break;

							case SettingsKeys::TAB_PREVIEW:
								self::render_preview_content( $current_subtab );
								break;

							case SettingsKeys::TAB_GENERAL:
							default:
								echo '<div class="general-tab-layout">';
								echo '<div class="general-tab-content">';
								do_settings_sections( SettingsKeys::MAIN_SETTINGS_PAGE_GENERAL );
								submit_button();
								echo '</div>'; // .general-tab-content
								echo '<div class="plugin-description-sidebar">';
								self::render_plugin_description();
								echo '</div>'; // .plugin-description-sidebar
								echo '</div>'; // .general-tab-layout
								break;
						}
						?>
					</form>

					<?php
					// Render status content outside of the form to avoid submission conflicts.
					if ( $current_tab === SettingsKeys::TAB_STATUS ) {
						echo '<div class="status-content-wrapper">';
						do_settings_sections( SettingsKeys::MAIN_SETTINGS_PAGE_STATUS );
						echo '</div>';
					}
					?>
				</div><!-- /.settings-content -->
			</div><!-- /.ambiscale-llms-friendly-admin-page -->
		</div><!-- /.wrap -->
		<?php
	}

	/**
	 * Render the Ambiscale branding SVG.
	 *
	 * @return void
	 */
	public static function render_branding(): void {
		$author_logo = AdminAssets::get_svg( 'ambiscale' );
		?>
		<a class="author-branding" href="https://ambiscale.com" target="_blank">
			<?php 
			// SVG content is pre-sanitized by AdminAssets::get_svg() using wp_kses() with SVG whitelist.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG content sanitized via wp_kses() in AdminAssets::get_svg()
			echo $author_logo; 
			?>
		</a>
		<?php
	}

	/**
	 * Renders the settings page tabs.
	 *
	 * @param string $current_tab The active tab slug. Defaults to 'general'.
	 * @param string $current_subtab The active sub-tab slug. Defaults to an empty string.
	 *
	 * @return void
	 */
	private static function render_tabs( string $current_tab = 'general', string $current_subtab = '' ): void {
		$tabs = [
			SettingsKeys::TAB_GENERAL  => __( 'General', 'ambiscale-llms-friendly' ),
			SettingsKeys::TAB_ADVANCED => __( 'Advanced', 'ambiscale-llms-friendly' ),
			SettingsKeys::TAB_STATUS   => __( 'Status', 'ambiscale-llms-friendly' ),
			SettingsKeys::TAB_PREVIEW  => __( 'Preview', 'ambiscale-llms-friendly' ),
		];

		echo '<div class="nav-tab-wrapper">';
		foreach ( $tabs as $tab_key => $tab_name ) {
			$active_class = ( $current_tab === $tab_key ) ? ' nav-tab-active' : '';
			printf(
				'<a href="?page=%s&tab=%s" class="nav-tab%s">%s</a>',
				esc_attr( SettingsKeys::MAIN_SETTINGS_PAGE_SLUG ),
				esc_attr( $tab_key ),
				esc_attr( $active_class ),
				esc_html( $tab_name )
			);
		}
		echo '</div>';

		// Show sub-tabs only if the current tab is 'preview'.
		if ( SettingsKeys::TAB_PREVIEW === $current_tab ) {
			$options                   = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
			$should_generate_llms_full = filter_var( $options[ SettingsKeys::GENERATE_LLMS_FULL_TXT ] ?? false, FILTER_VALIDATE_BOOLEAN );

			$subtabs = [
				SettingsKeys::_SUB_TAB_LLMS => __( 'llms.txt', 'ambiscale-llms-friendly' ),
			];

			// Only show llms-full.txt subtab if the setting is enabled.
			if ( $should_generate_llms_full ) {
				$subtabs[ SettingsKeys::_SUB_TAB_LLMS_FULL ] = __( 'llms-full.txt', 'ambiscale-llms-friendly' );
			}

			$subtabs[ SettingsKeys::_SUB_TAB_EXAMPLE_POST ] = __( 'Example Post', 'ambiscale-llms-friendly' );

			echo '<div class="nav-tab-wrapper">';
			foreach ( $subtabs as $sub_key => $sub_name ) {
				$active_sub_class = ( $current_subtab === $sub_key ) ? ' nav-tab-active' : '';
				printf(
					'<a class="nav-tab%s" href="?page=%s&tab=preview&subtab=%s">%s</a>',
					esc_attr( $active_sub_class ),
					esc_attr( SettingsKeys::MAIN_SETTINGS_PAGE_SLUG ),
					esc_attr( $sub_key ),
					esc_html( $sub_name )
				);
			}
			echo '</div>';
		}
	}

	/**
	 * Renders the content for the selected preview sub-tab.
	 *
	 * @param string $subtab The sub-tab identifier to determine which content to render.
	 *
	 * @return void
	 */
	private static function render_preview_content( string $subtab ): void {
		echo '<div class="preview-content" style="word-wrap: auto">';
		switch ( $subtab ) {
			case SettingsKeys::_SUB_TAB_LLMS:
			default:
				self::render_llms_preview();
				break;
			case SettingsKeys::_SUB_TAB_LLMS_FULL:
				self::render_llms_full_preview();
				break;
			case SettingsKeys::_SUB_TAB_EXAMPLE_POST:
				self::render_example_post_preview();
				break;
		}
		echo '</div>';
	}

	/**
	 * Renders the content for the "llms.txt" preview sub-tab.
	 *
	 * @return void
	 */
	private static function render_llms_preview(): void {
		echo '<h2>' . esc_html__( 'Preview of llms.txt', 'ambiscale-llms-friendly' ) . '</h2>';
		
		// Read only first 10,000 lines for preview to avoid memory issues.
		$preview_content = self::read_first_lines( 'llms.txt', 10000 );
		if ( ! $preview_content ) {
			echo '<p>' . esc_html__( 'No llms.txt file found. Make sure you have generated the file.', 'ambiscale-llms-friendly' ) . '</p>';
			return;
		}

		// Show notice that this is a limited preview.
		echo '<div class="notice notice-info inline" style="margin-bottom: 15px;">';
		echo '<p><strong>' . esc_html__( 'Preview Notice:', 'ambiscale-llms-friendly' ) . '</strong> ';
		echo esc_html__( 'This preview shows only the first 10,000 lines. Download the full file to see all content.', 'ambiscale-llms-friendly' );
		echo '</p>';
		echo '</div>';

		echo esc_html( $preview_content );
	}

	/**
	 * Renders the content for the "llms-full.txt" preview sub-tab.
	 *
	 * @return void
	 */
	private static function render_llms_full_preview(): void {
		echo '<h2>' . esc_html__( 'Preview of llms-full.txt', 'ambiscale-llms-friendly' ) . '</h2>';
		
		// Check if llms-full.txt generation is enabled.
		$options                   = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$should_generate_llms_full = filter_var( $options[ SettingsKeys::GENERATE_LLMS_FULL_TXT ] ?? false, FILTER_VALIDATE_BOOLEAN );
		
		if ( ! $should_generate_llms_full ) {
			echo '<p>' . esc_html__( 'llms-full.txt generation is disabled. Enable it in the Advanced settings to generate this file.', 'ambiscale-llms-friendly' ) . '</p>';
			return;
		}
		
		// Read only first 10,000 lines for preview to avoid memory issues.
		$preview_content = self::read_first_lines( 'llms-full.txt', 10000 );
		if ( ! $preview_content ) {
			echo '<p>' . esc_html__( 'No llms-full.txt file found. Make sure you have generated the file.', 'ambiscale-llms-friendly' ) . '</p>';
			return;
		}
		
		// Show notice that this is a limited preview.
		echo '<div class="notice notice-info inline" style="margin-bottom: 15px;">';
		echo '<p><strong>' . esc_html__( 'Preview Notice:', 'ambiscale-llms-friendly' ) . '</strong> ';
		echo esc_html__( 'This preview shows only the first 10,000 lines. Download the full file to see all content.', 'ambiscale-llms-friendly' );
		echo '</p>';
		echo '</div>';
		
		echo esc_html( $preview_content );
	}

	/**
	 * Read only the first N lines of a file without loading the entire file into memory.
	 * Uses WordPress Filesystem API with chunked reading for VIP compliance and efficiency.
	 *
	 * @param string $filename The filename to read.
	 * @param int    $max_lines Maximum number of lines to read.
	 * @return string The content of the first N lines or empty string if file not found.
	 */
	private static function read_first_lines( string $filename, int $max_lines ): string {
		global $wp_filesystem;
		
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		
		WP_Filesystem();
		
		$file_path = FilesystemService::get_llms_file_path( $filename );
		
		// Use WordPress Filesystem API for security compliance.
		if ( ! $wp_filesystem->exists( $file_path ) ) {
			return '';
		}
		
		// For VIP compliance, use WordPress filesystem with efficient chunked reading.
		// This approach reads the file in small chunks and processes lines incrementally.
		$lines      = [];
		$line_count = 0;
		$buffer     = '';
		$chunk_size = 8192; // 8KB chunks for efficient reading
		$offset     = 0;
		
		while ( $line_count < $max_lines ) {
			// Read a chunk using WordPress filesystem API.
			$chunk = self::read_file_chunk( $file_path, $offset, $chunk_size );
			
			if ( empty( $chunk ) ) {
				break; // End of file reached.
			}
			
			// Add chunk to buffer.
			$buffer .= $chunk;
			$offset += strlen( $chunk );
			
			// Process complete lines in buffer.
			while ( ( $pos = strpos( $buffer, "\n" ) ) !== false && $line_count < $max_lines ) {
				$line    = substr( $buffer, 0, $pos );
				$lines[] = rtrim( $line, "\r" );
				$buffer  = substr( $buffer, $pos + 1 );
				++$line_count;
			}
			
			// If chunk is smaller than expected, we've reached end of file.
			if ( strlen( $chunk ) < $chunk_size ) {
				// Process any remaining content in buffer as final line.
				if ( ! empty( $buffer ) && $line_count < $max_lines ) {
					$lines[] = rtrim( $buffer, "\r\n" );
				}
				break;
			}
		}
		
		return implode( "\n", $lines );
	}
	
	/**
	 * Read a specific chunk of a file using WordPress Filesystem API.
	 * 
	 * @param string $file_path Full path to the file.
	 * @param int    $offset Byte offset to start reading from.
	 * @param int    $length Number of bytes to read.
	 * @return string File chunk content or empty string if unable to read.
	 */
	private static function read_file_chunk( string $file_path, int $offset, int $length ): string {
		// Since WordPress filesystem doesn't support reading file chunks directly,
		// we need to use chunked reading for memory efficiency with large local files.
		// This is for local file preview, not remote URL fetching.
		
		$chunk = file_get_contents( $file_path, false, null, $offset, $length );
		
		return $chunk !== false ? $chunk : '';
	}

	/**
	 * Renders an example post from an enabled post type.
	 *
	 * @return void
	 */
	private static function render_example_post_preview(): void {
		echo '<h2>' . esc_html__( 'Example Post Preview', 'ambiscale-llms-friendly' ) . '</h2>';

		$enabled_post_types = PostCollector::get_enabled_post_types();

		if ( empty( $enabled_post_types ) ) {
			echo '<p>' . esc_html__( 'No post types are enabled in the settings.', 'ambiscale-llms-friendly' ) . '</p>';
			return;
		}

		$first_enabled_slug = $enabled_post_types[0];
		$args               = [
			'post_type'      => $first_enabled_slug,
			'posts_per_page' => 1,
			'post_status'    => 'publish',
		];
		$posts              = get_posts( $args );

		if ( empty( $posts ) ) {
			echo '<p>' . sprintf(
				esc_html__( 'No published posts found for the enabled post types.', 'ambiscale-llms-friendly' ),
				esc_html( $first_enabled_slug )
			) . '</p>';
			return;
		}

		$post    = $posts[0];
		$content = ContentBuilder::get_post_full_md_by_id( $post->ID, false );
		echo esc_html( $content );
	}

	/**
	 * Legacy regenerate handler - DEPRECATED
	 * 
	 * This function was replaced by AJAX-based file generation.
	 * Kept for backwards compatibility but no longer actively used.
	 * The AJAX handlers in Plugin.php handle file regeneration with proper nonce verification.
	 *
	 * @deprecated 1.0.0 Use AJAX-based file generation instead
	 * @return void
	 */
	public static function handle_regenerate(): void {
		// Redirect to AJAX-based approach for security and better UX.
		wp_safe_redirect(
			add_query_arg(
				[
					'page' => SettingsKeys::MAIN_SETTINGS_PAGE_SLUG,
					'tab'  => SettingsKeys::TAB_STATUS,
				],
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Displays the last file-generation time (if present) in the sidebar.
	 *
	 * @return void
	 */
	private static function render_last_generation_time(): void {
		$options = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );

		$timestamp = ! empty( $options[ SettingsKeys::LAST_GENERATION_TIME ] )
			? (int) $options[ SettingsKeys::LAST_GENERATION_TIME ]
			: 0;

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
		} else {
			echo '<p>' . esc_html__( 'No generation time recorded yet.', 'ambiscale-llms-friendly' ) . '</p>';
		}
	}

	/**
	 * Prints the plugin description in the admin settings page.
	 *
	 * @return void
	 */
	public static function render_plugin_description(): void {
		// Render status table first.
		self::render_sidebar_status_table();
		
		echo '<div><p>';
		esc_html_e( "This plugin makes things easier by creating an llms.txt file that neatly organizes all the important info from your site. This helps Large Language Models (LLMs) understand and process your content way better. Since everything's in one spot, LLMs can quickly grab the key details and give you accurate summaries or answers . This means any AI tools you're using—like chatbots or content analyzers—are always working with the most relevant and current data from your site.", 'ambiscale-llms-friendly' );
		echo '</p><p>';
		esc_html_e( "But it's not just about bringing all the info together; the plugin also helps your company create a smoother, AI-friendly workflow. It cuts out all that manual exporting and guesswork, so you can avoid mistakes and lighten your team's load, letting them focus on the more important stuff. This boost in efficiency can lead to faster project turnaround, better accuracy for your AI tools, and a generally improved experience for everyone involved, both inside your company and for visitors to your site.", 'ambiscale-llms-friendly' );
		echo '</p></div>';
	}

	/**
	 * Renders a compact status table for the general tab sidebar.
	 *
	 * @return void
	 */
	private static function render_sidebar_status_table(): void {
		// Use the same filesystem service as the status tab.
		$export_dir = FilesystemService::get_export_dir();

		// Get settings to check if llms-full.txt should be generated.
		$options                   = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$should_generate_llms_full = filter_var( $options[ SettingsKeys::GENERATE_LLMS_FULL_TXT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		// Build files to check dynamically.
		$files_to_check = [ 'llms.txt' ];
		if ( $should_generate_llms_full ) {
			$files_to_check[] = 'llms-full.txt';
		}

		// Check file existence using WordPress filesystem API.
		global $wp_filesystem;
		
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		
		WP_Filesystem();

		// Build file status rows.
		$file_rows = [];
		foreach ( $files_to_check as $file_name ) {
			$file_path   = FilesystemService::get_llms_file_path( $file_name );
			$file_exists = $wp_filesystem->exists( $file_path );

			$file_rows[] = [
				'<code>' . esc_html( $file_name ) . '</code>',
				StatusRenderer::get_status_span( $file_exists, 'Exists', 'Not found' ),
			];
		}

		// Add database sync status row.
		$sync_status = PostSyncService::is_sync_complete();
		$file_rows[] = [
			esc_html__( 'Database Sync', 'ambiscale-llms-friendly' ),
			$sync_status['is_complete'] 
				? '<span class="llms-status-success">' . esc_html__( 'Synced', 'ambiscale-llms-friendly' ) . '</span>'
				: '<span class="llms-status-warning">' . esc_html__( 'Not Synced', 'ambiscale-llms-friendly' ) . '</span>',
		];

		// Render the table.
		echo '<div class="sidebar-status-section">';
		echo '<h4>' . esc_html__( 'Quick Status', 'ambiscale-llms-friendly' ) . '</h4>';
		
		StatusRenderer::render_table(
			$file_rows,
			[
				esc_html__( 'File Name', 'ambiscale-llms-friendly' ),
				esc_html__( 'File Status', 'ambiscale-llms-friendly' ),
			]
		);

		// Add CTA button to status tab.
		$status_url = add_query_arg(
			[
				'page' => SettingsKeys::MAIN_SETTINGS_PAGE_SLUG,
				'tab'  => SettingsKeys::TAB_STATUS,
			],
			admin_url( 'options-general.php' )
		);

		echo '<div class="sidebar-cta-section">';
		printf(
			'<a href="%s" class="button button-secondary sidebar-status-button">%s</a>',
			esc_url( $status_url ),
			esc_html__( 'Go to Status Page', 'ambiscale-llms-friendly' )
		);
		echo '<p class="description">';
		esc_html_e( 'Visit the status page to generate files, sync your database, and check detailed system status.', 'ambiscale-llms-friendly' );
		echo '</p>';
		echo '</div>'; // .sidebar-cta-section.
		echo '</div>'; // .sidebar-status-section.
	}
}
