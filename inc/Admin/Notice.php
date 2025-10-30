<?php
/**
 * Notice.php
 *
 * @package Ambiscale\LlmsFriendly\Admin
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Admin;

use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Ambiscale\LlmsFriendly\Services\PostSyncService;
use Ambiscale\LlmsFriendly\Services\FilesystemService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notice Class
 *
 * Helpers for displaying notices in the admin interface.
 */
class Notice {
	/**
	 * Displays any collected error messages and success messages in admin_notices.
	 *
	 * This method hooks into admin_notices and allows to display any collected error messages and
	 * success messages.
	 */
	public static function init(): void {
		add_action( 'admin_notices', [ __CLASS__, 'display_collected_errors' ] );
		add_action( 'admin_notices', [ __CLASS__, 'display_collected_successes' ] );
		add_action( 'admin_notices', [ __CLASS__, 'display_global_status_notice' ] );
	}

	/**
	 * Adds an error message to a stored list of errors, to be displayed once in admin_notices.
	 *
	 * @param string $message The error message to store.
	 */
	public static function add_error( string $message ): void {
		$errors   = get_option( SettingsKeys::ERRORS, [] );
		$errors[] = $message;
		update_option( SettingsKeys::ERRORS, $errors );
	}

	/**
	 * Outputs any collected error messages as admin_notices. If there are error messages,
	 * they are displayed once and then deleted. Additionally, checks if the error messages
	 * are unique before displaying them.
	 */
	public static function display_collected_errors(): void {
		$errors = get_option( SettingsKeys::ERRORS, [] );
		if ( ! empty( $errors ) ) {
			$errors_unique = array_unique( $errors );
			foreach ( $errors_unique as $error_message ) {
				echo '<div class="notice notice-error is-dismissible">';
				echo '<p>' . esc_html( $error_message ) . '</p>';
				echo '</div>';
			}

			delete_option( SettingsKeys::ERRORS );
		}
	}

	/**
	 * Adds a success message to a stored list of successes, to be displayed once in admin_notices.
	 *
	 * @param string $message The success message to store.
	 */
	public static function add_success( string $message ): void {
		$successes   = get_option( SettingsKeys::SUCCESSES, [] );
		$successes[] = $message;
		update_option( SettingsKeys::SUCCESSES, $successes );
	}

	/**
	 * Outputs any collected success messages as admin_notices. If there are success messages,
	 * they are displayed once and then deleted. Additionally, checks if the success messages
	 * are unique before displaying them.
	 */
	public static function display_collected_successes(): void {
		$successes = get_option( SettingsKeys::SUCCESSES, [] );
		if ( ! empty( $successes ) ) {
			$successes_unique = array_unique( $successes );
			foreach ( $successes_unique as $success_message ) {
				echo '<div class="notice notice-success is-dismissible">';
				echo '<p>' . esc_html( $success_message ) . '</p>';
				echo '</div>';
			}

			delete_option( SettingsKeys::SUCCESSES );
		}
	}

	/**
	 * Displays a global admin notice when database is not synced or llms.txt file doesn't exist.
	 * This notice appears across all admin pages for users who can manage options.
	 *
	 * @return void
	 */
	public static function display_global_status_notice(): void {
		// Only show to users who can manage the plugin.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Don't show on the plugin's own pages to avoid notice duplication.
		if ( self::is_plugin_admin_page() ) {
			return;
		}

		// Check if notice should be displayed.
		if ( ! self::should_show_global_notice() ) {
			return;
		}

		// Build the notice message and URL.
		$status_url = add_query_arg(
			[
				'page' => SettingsKeys::MAIN_SETTINGS_PAGE_SLUG,
				'tab'  => 'status',
			],
			admin_url( 'options-general.php' )
		);

		$sync_status = PostSyncService::is_sync_complete();
		$message     = $sync_status['is_complete'] 
			? __( 'Ambiscale LLMs Friendly: Your llms.txt file needs to be generated.', 'ambiscale-llms-friendly' )
			: __( 'Ambiscale LLMs Friendly: Your database needs to be synced and files generated.', 'ambiscale-llms-friendly' );

		echo '<div class="notice notice-warning">';
		echo '<p class="ambiscale-llms-friendly-global-notice">';
		echo '<strong>' . esc_html( $message ) . '</strong>';
		printf(
			' <a href="%s">%s</a>',
			esc_url( $status_url ),
			esc_html__( 'Go to Status Page', 'ambiscale-llms-friendly' )
		);
		echo '</p>';
		echo '</div>';
	}

	/**
	 * Checks if the global status notice should be displayed.
	 *
	 * @return bool True if notice should be shown.
	 */
	private static function should_show_global_notice(): bool {
		// Check if database is synced.
		$sync_status = PostSyncService::is_sync_complete();
		
		// If database is not synced, show notice.
		if ( ! $sync_status['is_complete'] ) {
			return true;
		}

		// Check if llms.txt file exists.
		global $wp_filesystem;
		
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		
		WP_Filesystem();

		$llms_file_path = FilesystemService::get_llms_file_path( 'llms.txt' );
		$file_exists    = $wp_filesystem->exists( $llms_file_path );

		// If llms.txt doesn't exist, show notice.
		if ( ! $file_exists ) {
			return true;
		}

		// All conditions met, don't show notice.
		return false;
	}

	/**
	 * Check if current page is a plugin admin page.
	 *
	 * @return bool True if on plugin admin page.
	 */
	private static function is_plugin_admin_page(): bool {
		if ( ! is_admin() ) {
			return false;
		}

		$current_screen = get_current_screen();
		if ( ! $current_screen ) {
			return false;
		}

		// Check for plugin settings page.
		if ( 'settings_page_' . SettingsKeys::MAIN_SETTINGS_PAGE_SLUG === $current_screen->id ) {
			return true;
		}

		return false;
	}
}
