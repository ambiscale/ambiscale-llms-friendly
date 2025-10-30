<?php
/**
 * Plugin.php
 *
 * @package Ambiscale\LlmsFriendly\Core
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Post;
use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Ambiscale\LlmsFriendly\Core\RootFileRewrite;
use Ambiscale\LlmsFriendly\Core\Security;
use Ambiscale\LlmsFriendly\Admin\Metabox;
use Ambiscale\LlmsFriendly\Admin\SettingsPage;
use Ambiscale\LlmsFriendly\Services\FileContentManager;
use Ambiscale\LlmsFriendly\Services\FilesystemService;
use Ambiscale\LlmsFriendly\Services\YoastIntegration;
use Ambiscale\LlmsFriendly\Services\DatabaseService;
use Ambiscale\LlmsFriendly\Services\IncrementalUpdateService;
use Ambiscale\LlmsFriendly\Services\PostSyncService;
use Ambiscale\LlmsFriendly\Services\StaticPostService;

/**
 * Plugin Class
 *
 * This class serves as the core of the Ambiscale LLMS Friendly WP plugin. It is responsible for initializing
 * various components and services required by the plugin, such as the settings page, markdown format
 * service, and metaboxes on post edit pages. Additionally, it handles actions related to the regeneration
 * of exported files.
 */
class Plugin {

	/**
	 * Check if plugin is initialized
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Initialize the plugin
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$initialized ) {
			return;
		}

		self::$initialized = true;

		SettingsPage::init();
		Metabox::init();
		RootFileRewrite::init();
		Security::init();

		// Initialize SEO integrations.
		add_action( 'init', [ __CLASS__, 'seo_integrations' ], -1 );

		// Post sync actions - temporarily replacing file generation with database sync.
		add_action( 'admin_post_ambiscale_llms_friendly_sync_posts', [ __CLASS__, 'handle_sync_posts_action' ] );
		add_action( 'wp_ajax_ambiscale_llms_friendly_sync_posts', [ __CLASS__, 'handle_sync_posts_action' ] );
		add_action( 'admin_post_ambiscale_llms_friendly_continue_sync', [ __CLASS__, 'handle_continue_sync_action' ] );
		add_action( 'wp_ajax_ambiscale_llms_friendly_continue_sync', [ __CLASS__, 'handle_continue_sync_action' ] );
		add_action( 'wp_ajax_ambiscale_llms_friendly_stop_sync', [ __CLASS__, 'handle_stop_sync_action' ] );
		add_action( 'admin_post_ambiscale_llms_friendly_clear_sync_db', [ __CLASS__, 'handle_clear_sync_db_action' ] );
		
		// File generation AJAX actions.
		add_action( 'wp_ajax_ambiscale_llms_friendly_generate_files', [ __CLASS__, 'handle_generate_files_action' ] );
		add_action( 'wp_ajax_ambiscale_llms_friendly_continue_generation', [ __CLASS__, 'handle_continue_generation_action' ] );
		
		// Settings change hooks.
		add_action( 'update_option_' . SettingsKeys::MAIN_SETTINGS_OPTIONS, [ FileContentManager::class, 'remove_old_export_dir' ], 10, 2 );
		add_action( 'update_option_' . SettingsKeys::MAIN_SETTINGS_OPTIONS, [ FileContentManager::class, 'cleanup_files_on_location_change' ], 10, 2 );
		add_action( 'update_option_' . SettingsKeys::MAIN_SETTINGS_OPTIONS, [ __CLASS__, 'flush_rewrites_on_setting_change' ], 10, 2 );
		
		// Post save/update/delete hooks for individual post sync.
		add_action( 'save_post', [ __CLASS__, 'handle_post_save' ], 10, 2 );
		add_action( 'delete_post', [ __CLASS__, 'handle_post_delete' ] );
		add_action( 'wp_trash_post', [ __CLASS__, 'handle_post_delete' ] );
		add_action( 'untrash_post', [ __CLASS__, 'handle_post_untrash' ] );
		
		// Bulk edit hooks.
		add_action( 'bulk_edit_posts', [ __CLASS__, 'handle_bulk_edit_posts' ] );
		


		add_filter( 'plugin_action_links_' . SettingsKeys::PLUGIN_SLUG . '/' . SettingsKeys::PLUGIN_SLUG . '.php', [ __CLASS__, 'modify_plugin_action_links' ] );
	}

	/**
	 * Flush rewrite rules when the root file setting changes.
	 *
	 * @param array $old_options The old settings array (before update).
	 * @param array $new_options The new settings array (after update).
	 * @return void
	 */
	public static function flush_rewrites_on_setting_change( $old_options, $new_options ): void {
		if ( ! is_array( $old_options ) || ! is_array( $new_options ) ) {
			return;
		}

		$old_generate_in_root = filter_var( $old_options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );
		$new_generate_in_root = filter_var( $new_options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		// If the root file setting changed, flush rewrite rules.
		if ( $old_generate_in_root !== $new_generate_in_root ) {
			RootFileRewrite::flush_rewrites();
		}
	}

	/**
	 * Runs on plugin activation: sets default settings if not present and creates database tables.
	 */
	public static function activate_plugin(): void {
		$default_settings = [
			SettingsKeys::SITE_NAME                       => get_bloginfo( 'name' ),
			SettingsKeys::SITE_SUMMARY                    => get_bloginfo( 'description' ),
			SettingsKeys::SITE_DETAILS                    => '',
			SettingsKeys::EXPORT_STATIC_POST_CONTENT      => '0',
			SettingsKeys::GENERATE_LLMS_FULL_TXT          => '0',
			SettingsKeys::GENERATE_FILES_IN_ROOT          => '0',
			SettingsKeys::GENERATE_TRIMMED_POSTS_EXCERPTS => '0',
			SettingsKeys::EXPORT_DIRECTORY_PATH           => SettingsKeys::_EXPORT_DIRECTORY_PATH_UPLOADS,
			sprintf( SettingsKeys::PT_ENABLED, 'page' )   => true,
			sprintf( SettingsKeys::PT_ENABLED, 'post' )   => true,
		];

		if ( false === get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, false ) ) {
			add_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, $default_settings );
		}

		// Create database tables.
		DatabaseService::create_tables();

		RootFileRewrite::flush_rewrites();
	}

	/**
	 * Init Yoast SEO plugin integration
	 */
	public static function seo_integrations(): void {
		if ( defined( 'WPSEO_VERSION' ) && class_exists( 'WPSEO_Sitemaps' ) ) {
			YoastIntegration::hooks();
		}
	}

	/**
	 * Adds a link to the plugin's settings page to the links shown on the Plugins page.
	 *
	 * @param string[] $links The links shown on the Plugins page.
	 *
	 * @return string[] The links with the settings link added at the beginning.
	 */
	public static function modify_plugin_action_links( array $links ): array {
		$settings_url = add_query_arg(
			[
				'page' => SettingsKeys::MAIN_SETTINGS_PAGE_SLUG,
			],
			admin_url( 'admin.php' )
		);

		$settings_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( $settings_url ),
			__( 'Settings', 'ambiscale-llms-friendly' )
		);

		array_push( $links, $settings_link );

		return $links;
	}

	/**
	 * Runs automatically when the user uninstalls the plugin.
	 * Cleans up generated files, database tables, and options.
	 *
	 * @return void
	 */
	public static function uninstall_plugin(): void {
		// Remove current export directory.
		$options               = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$export_directory_slug = $options[ SettingsKeys::EXPORT_DIRECTORY_PATH ];
		$export_directory_path = FilesystemService::get_export_dir( $export_directory_slug );
		FilesystemService::remove_directory( $export_directory_path );

		// Remove LLMS files from root directory if they exist.
		$llms_files = [ 'llms.txt', 'llms-full.txt' ];
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();

		// Use the same root directory logic as the existing "WP root" export directory option.
		$root_dir = FilesystemService::get_domain_dir();

		foreach ( $llms_files as $filename ) {
			$file_path = rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . $filename;
			if ( $wp_filesystem->exists( $file_path ) ) {
				$wp_filesystem->delete( $file_path );
			}
		}

		// Drop database tables.
		DatabaseService::drop_tables();

		// Remove all plugin options from DB.
		delete_option( SettingsKeys::MAIN_SETTINGS_OPTIONS );
		delete_option( PostSyncService::SYNC_PROGRESS_OPTION );
		delete_option( PostSyncService::SYNC_LOCK_OPTION );
	}



	/**
	 * Handle sync posts action.
	 *
	 * @return void
	 */
	public static function handle_sync_posts_action(): void {
		// Verify nonce.
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'sync_posts' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'ambiscale-llms-friendly' ) );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'ambiscale-llms-friendly' ) );
		}

		// Start sync.
		$result = PostSyncService::sync_all_posts();

		// Return JSON response for AJAX.
		if ( wp_doing_ajax() ) {
			wp_send_json( $result );
		}

		// Determine the message type and content.
		$message_type    = 'info';
		$message_content = $result['message'];
		
		if ( $result['success'] ) {
			if ( $result['completed'] ) {
				$message_type = 'success';
			} else {
				$message_type = 'info';
				// Use the custom message from sync service (may indicate continuing).
				$message_content = $result['message'];
			}
		} else {
			$message_type = 'error';
		}

		// Store result in transient for one-time display.
		set_transient( 'ambiscale_llms_friendly_sync_notice', [
			'type'    => $message_type,
			'message' => $message_content,
		], 30 );

		// Redirect back without URL parameters.
		$redirect_url = add_query_arg([
			'page' => SettingsKeys::MAIN_SETTINGS_PAGE_SLUG,
			'tab'  => 'status',
		], admin_url( 'admin.php' ));

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle continue sync action.
	 *
	 * @return void
	 */
	public static function handle_continue_sync_action(): void {
		// Verify nonce.
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'continue_sync' ) ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( 'Security check failed.' );
			}
			wp_die( esc_html__( 'Security check failed.', 'ambiscale-llms-friendly' ) );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( 'Permission denied.' );
			}
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'ambiscale-llms-friendly' ) );
		}

		// Continue sync.
		$result = PostSyncService::continue_sync();
		
		if ( wp_doing_ajax() ) {
			wp_send_json( $result );
		}

		// Store result in transient for one-time display for non-AJAX requests.
		set_transient( 'ambiscale_llms_friendly_sync_notice', [
			'type'    => $result['success'] ? 'success' : 'error',
			'message' => $result['message'],
		], 30 );

		// Redirect back without URL parameters.
		$redirect_url = add_query_arg([
			'page' => SettingsKeys::MAIN_SETTINGS_PAGE_SLUG,
			'tab'  => 'status',
		], admin_url( 'admin.php' ));

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle post save for individual post sync.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public static function handle_post_save( int $post_id, WP_Post $post ): void {
		// Skip auto-saves and revisions.
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Skip if post is not published.
		if ( $post->post_status !== 'publish' ) {
			// If post is not published, remove it from our sync table.
			PostSyncService::remove_post( $post_id );
			return;
		}

		// Skip if post type is not enabled.
		$enabled_types = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$enabled_key   = sprintf( SettingsKeys::PT_ENABLED, $post->post_type );
		if ( empty( $enabled_types[ $enabled_key ] ) ) {
			return;
		}

		// Sync single post.
		PostSyncService::sync_single_post( $post );
		
		// Trigger incremental update for this post if files exist and incremental updates are viable.
		self::handle_incremental_update_for_post( $post_id );
		
		// Update static file for this post if static export is enabled.
		self::handle_static_file_update_for_post( $post_id );
	}

	/**
	 * Handle incremental update for a specific post.
	 * 
	 * This method checks if incremental updates are feasible and triggers them
	 * for the specified post. If incremental updates fail or aren't viable,
	 * it falls back to marking the files for full regeneration.
	 *
	 * @param int $post_id Post ID to update.
	 * @return void
	 */
	private static function handle_incremental_update_for_post( int $post_id ): void {
		// Don't run during bulk operations to avoid performance issues.
		if ( defined( 'DOING_BULK_EDIT' ) && DOING_BULK_EDIT ) {
			return;
		}

		// Check if sync is complete - incremental updates require a synced database.
		$sync_status = PostSyncService::is_sync_complete();
		if ( ! $sync_status['is_complete'] ) {
			return;
		}

		// Perform the incremental update immediately.
		self::perform_incremental_update( $post_id );
	}

	
	/**
	 * Perform the actual incremental update logic.
	 *
	 * @param int $post_id Post ID to update.
	 * @return void
	 */
	private static function perform_incremental_update( int $post_id ): void {
		// Get options to check which files are enabled.
		$options                   = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$should_generate_llms_full = filter_var( $options[ SettingsKeys::GENERATE_LLMS_FULL_TXT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		$files_to_update = [ 'llms_txt' ];
		if ( $should_generate_llms_full ) {
			$files_to_update[] = 'llms_full_txt';
		}

		$incremental_success = true;

		// Try incremental updates for each file type.
		foreach ( $files_to_update as $file_type ) {
			if ( IncrementalUpdateService::can_use_incremental_updates( $file_type ) ) {
				$result = IncrementalUpdateService::process_incremental_updates( [ $post_id ] );
				
				if ( ! $result['success'] || ! empty( $result['fallback_files'] ) ) {
					$incremental_success = false;
					break;
				}
			} else {
				$incremental_success = false;
				break;
			}
		}

		// If incremental updates failed or aren't viable, fall back to manual regeneration notice.
		if ( ! $incremental_success ) {
			// Set a transient to suggest manual regeneration for admin users.
			set_transient( 'ambiscale_llms_friendly_incremental_fallback_' . get_current_user_id(), [
				'message' => sprintf(
					/* translators: %d: post ID */
					__( 'Post %d updated. Please regenerate files manually to ensure it appears in the correct location.', 'ambiscale-llms-friendly' ),
					$post_id
				),
			], 300 ); // 5 minutes
		}
	}

	/**
	 * Handle post deletion.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function handle_post_delete( int $post_id ): void {
		// First, remove post content from files before removing database records.
		self::remove_post_from_files( $post_id );
		
		// Remove static file for this post (before removing from database).
		self::handle_static_file_removal_for_post( $post_id );
		
		// Then remove from sync database.
		PostSyncService::remove_post( $post_id );
		
		// Finally, clean up position data.
		self::remove_post_positions( $post_id );
	}
	
	/**
	 * Remove post content from generated files.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private static function remove_post_from_files( int $post_id ): void {
		// Check if sync is complete before attempting incremental deletion.
		$sync_status = PostSyncService::is_sync_complete();
		if ( ! $sync_status['is_complete'] ) {
			return;
		}

		// Get options to check which files are enabled.
		$options                   = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$should_generate_llms_full = filter_var( $options[ SettingsKeys::GENERATE_LLMS_FULL_TXT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		$files_to_update = [ 'llms_txt' ];
		if ( $should_generate_llms_full ) {
			$files_to_update[] = 'llms_full_txt';
		}

		// Try to remove post from each file type incrementally.
		foreach ( $files_to_update as $file_type ) {
			if ( IncrementalUpdateService::can_use_incremental_updates( $file_type ) ) {
				IncrementalUpdateService::remove_post_from_file( $post_id, $file_type );
			}
		}
	}
	
	/**
	 * Remove position data for a deleted post.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private static function remove_post_positions( int $post_id ): void {
		global $wpdb;
		
		$positions_table = DatabaseService::get_positions_table();
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( 
			$positions_table,
			[ 'post_id' => $post_id ],
			[ '%d' ]
		);
	}

	/**
	 * Handle post untrash - re-sync the post.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function handle_post_untrash( int $post_id ): void {
		$post = get_post( $post_id );
		if ( $post instanceof \WP_Post ) {
			PostSyncService::sync_single_post( $post );
		}
	}

	/**
	 * Handle bulk edit posts.
	 *
	 * @param array $post_ids Array of post IDs.
	 * @return void
	 */
	public static function handle_bulk_edit_posts( array $post_ids ): void {
		// Sync all posts first.
		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post ) {
				PostSyncService::sync_single_post( $post );
			}
		}

		// Trigger batch incremental updates for better performance.
		if ( ! empty( $post_ids ) ) {
			$sync_status = PostSyncService::is_sync_complete();
			if ( $sync_status['is_complete'] ) {
				IncrementalUpdateService::process_incremental_updates( $post_ids );
			}
		}
	}

	/**
	 * Handle clear sync database action.
	 *
	 * @return void
	 */
	public static function handle_clear_sync_db_action(): void {
		// Verify nonce.
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'clear_sync_db' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'ambiscale-llms-friendly' ) );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'ambiscale-llms-friendly' ) );
		}

		// Clear sync progress and lock.
		PostSyncService::clear_sync_lock();
		PostSyncService::clear_sync_progress();

		// Clear database tables (recreate them).
		DatabaseService::drop_tables();
		DatabaseService::create_tables();

		// Store success message in transient for one-time display.
		set_transient( 'ambiscale_llms_friendly_sync_notice', [
			'type'    => 'success',
			'message' => __( 'Sync database cleared successfully. You can now sync your posts again.', 'ambiscale-llms-friendly' ),
		], 30 );

		// Redirect back without URL parameters.
		$redirect_url = add_query_arg([
			'page' => SettingsKeys::MAIN_SETTINGS_PAGE_SLUG,
			'tab'  => 'status',
		], admin_url( 'admin.php' ));

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle stop sync action.
	 *
	 * @return void
	 */
	public static function handle_stop_sync_action(): void {
		// Verify nonce.
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'stop_sync' ) ) {
			wp_send_json_error( 'Security check failed.' );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Permission denied.' );
		}

		// Only clear sync lock, keep progress so we can continue later.
		PostSyncService::clear_sync_lock();
		
		// Clear needs_update flags for posts that were already processed.
		PostSyncService::clear_processed_update_flags();

		wp_send_json_success( [
			'message' => __( 'Sync stopped successfully. You can continue where you left off.', 'ambiscale-llms-friendly' ),
		] );
	}

	/**
	 * Handle generate files action via AJAX.
	 *
	 * @return void
	 */
	public static function handle_generate_files_action(): void {
		// Verify nonce.
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'generate_files' ) ) {
			wp_send_json_error( 'Security check failed.' );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Permission denied.' );
		}

		// Check if sync is complete before generating files.
		$sync_status = PostSyncService::is_sync_complete();
		
		if ( ! $sync_status['is_complete'] ) {
			wp_send_json_error( $sync_status['message'] );
		}

		// Start file generation.
		$result = FileContentManager::start_chunked_generation();

		// Store success message in transient if generation completed.
		if ( isset( $result['success'], $result['completed'] ) && $result['success'] && $result['completed'] ) {
			set_transient( 'ambiscale_llms_friendly_sync_notice', [
				'type'    => 'success',
				'message' => $result['message'] ?? __( 'Files generated successfully.', 'ambiscale-llms-friendly' ),
			], 30 );
		}

		wp_send_json( $result );
	}

	/**
	 * Handle continue generation action via AJAX.
	 *
	 * @return void
	 */
	public static function handle_continue_generation_action(): void {
		// Verify nonce.
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'continue_generation' ) ) {
			wp_send_json_error( 'Security check failed.' );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Permission denied.' );
		}

		// Continue file generation.
		$result = FileContentManager::continue_chunked_generation();

		// Store success message in transient if generation completed.
		if ( isset( $result['success'], $result['completed'] ) && $result['success'] && $result['completed'] ) {
			set_transient( 'ambiscale_llms_friendly_sync_notice', [
				'type'    => 'success',
				'message' => $result['message'] ?? __( 'Files generated successfully.', 'ambiscale-llms-friendly' ),
			], 30 );
		}

		wp_send_json( $result );
	}

	/**
	 * Handle static file update for a specific post.
	 * 
	 * This method updates the individual static file for a post when it's saved or modified.
	 * It runs immediately as part of the post save process.
	 *
	 * @param int $post_id Post ID to update static file for.
	 * @return void
	 */
	private static function handle_static_file_update_for_post( int $post_id ): void {
		// Update static file immediately.
		StaticPostService::update_static_file_for_post( $post_id );
	}

	/**
	 * Handle static file removal for a specific post.
	 * 
	 * This method removes the individual static file for a post when it's deleted.
	 *
	 * @param int $post_id Post ID to remove static file for.
	 * @return void
	 */
	private static function handle_static_file_removal_for_post( int $post_id ): void {
		// Remove static file immediately during deletion.
		StaticPostService::remove_static_file_for_post( $post_id );
	}
}
