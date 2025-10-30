<?php
/**
 * Settings.php
 *
 * @package Ambiscale\LlmsFriendly\Admin
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Admin;

use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Ambiscale\LlmsFriendly\Core\Security;
use Ambiscale\LlmsFriendly\Admin\FieldFactory;
use Ambiscale\LlmsFriendly\Admin\SettingsPage;
use Ambiscale\LlmsFriendly\Services\FilesystemService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings Class
 *
 * Handles the settings fields for the plugin.
 */
class Settings {

	/**
	 * Registers plugin settings.
	 *
	 * Registers all settings and fields for the plugin in the WordPress Settings API.
	 *
	 * @return void
	 */
	public static function register_main_settings(): void {
		$options = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );

		register_setting(
			SettingsKeys::MAIN_SETTINGS_OPTIONS,
			SettingsKeys::MAIN_SETTINGS_OPTIONS,
			[
				'sanitize_callback' => [ __CLASS__, 'sanitize_main_settings' ],
			]
		);

		/**
		 * -----------------------------------------
		 *  Tab: GENERAL
		 * -----------------------------------------
		 */
		add_settings_section(
			SettingsKeys::CONTENT_SECTION,
			__( 'Data configuration', 'ambiscale-llms-friendly' ),
			function () {
				echo '<p>';
				esc_html_e( 'Provide your ambiscale-llms-friendly data below.', 'ambiscale-llms-friendly' );
				echo '</p>';
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_GENERAL
		);

		add_settings_field(
			SettingsKeys::SITE_NAME,
			__( 'Site Name', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_text_field(
					SettingsKeys::SITE_NAME,
					$options,
					__( 'Name of the site or company.', 'ambiscale-llms-friendly' ),
					'',
					get_bloginfo( 'name' )
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_GENERAL,
			SettingsKeys::CONTENT_SECTION
		);

		add_settings_field(
			SettingsKeys::SITE_SUMMARY,
			__( 'Site Summary', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_textarea_field(
					SettingsKeys::SITE_SUMMARY,
					$options,
					__( 'General summary of the site.', 'ambiscale-llms-friendly' ),
					__( 'A short description of the site or company. What does it do? What is it for? What is it about?', 'ambiscale-llms-friendly' ),
					get_bloginfo( 'description' )
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_GENERAL,
			SettingsKeys::CONTENT_SECTION
		);

		add_settings_field(
			SettingsKeys::SITE_DETAILS,
			__( 'Site Details', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_textarea_field(
					SettingsKeys::SITE_DETAILS,
					$options,
					__( 'More detailed information about the site.', 'ambiscale-llms-friendly' )
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_GENERAL,
			SettingsKeys::CONTENT_SECTION
		);

		/**
		 * Post Type Section
		 */
		add_settings_section(
			SettingsKeys::POST_TYPES_SECTION,
			__( 'Post Types', 'ambiscale-llms-friendly' ),
			function () {
				echo '<p>';
				esc_html_e( 'Select which post types you want to share with LLMs.', 'ambiscale-llms-friendly' );
				echo '</p>';
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_GENERAL
		);

		$post_types = get_post_types( [ 'public' => true ], 'objects' );
		foreach ( $post_types as $slug => $pt_object ) {
			$post_type_label       = $pt_object->labels->name;
			$enabled_key           = sprintf( SettingsKeys::PT_ENABLED, $slug );
			$alternative_title_key = sprintf( SettingsKeys::PT_ALTERNATIVE_TITLE, $slug );

			add_settings_field(
				$enabled_key,
				esc_html( $post_type_label ),
				function () use ( $options, $enabled_key, $alternative_title_key, $post_type_label ) {
					echo '<div class="post-type-row">';

					// Checkbox field - enable/disable post type.
					echo '<div class="field-with-description">';
					FieldFactory::add_checkbox_field(
						$enabled_key,
						$options,
						''
					);
					echo '</div>';

					// Text field - custom title for post type in llms.txt.
					echo '<div class="field-with-description">';
					FieldFactory::add_text_field(
						$alternative_title_key,
						$options,
						'',
						$post_type_label
					);
					echo '</div>';

					echo '</div>';
				},
				SettingsKeys::MAIN_SETTINGS_PAGE_GENERAL,
				SettingsKeys::POST_TYPES_SECTION
			);
		}



		/**
		 * -----------------------------------------
		 *  Tab: ADVANCED
		 * -----------------------------------------
		 */
		add_settings_section(
			SettingsKeys::FEATURES_SECTION,
			__( 'Features', 'ambiscale-llms-friendly' ),
			function () {
				echo '<p>';
				esc_html_e( 'Advanced settings and features.', 'ambiscale-llms-friendly' );
				echo '</p>';
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_ADVANCED
		);

		add_settings_field(
			SettingsKeys::EXPORT_DIRECTORY_PATH,
			__( 'Files export directory', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_radio_field(
					SettingsKeys::EXPORT_DIRECTORY_PATH,
					$options,
					[
						SettingsKeys::_EXPORT_DIRECTORY_PATH_UPLOADS    => __( 'wp-content/uploads', 'ambiscale-llms-friendly' ),
						SettingsKeys::_EXPORT_DIRECTORY_PATH_WP_CONTENT => __( 'wp-content', 'ambiscale-llms-friendly' ),
						SettingsKeys::_EXPORT_DIRECTORY_PATH_ROOT       => __( 'WP root', 'ambiscale-llms-friendly' ),
					]
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_ADVANCED,
			SettingsKeys::FEATURES_SECTION
		);

		add_settings_field(
			SettingsKeys::EXPORT_STATIC_POST_CONTENT,
			__( 'Export static post content', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_checkbox_field(
					SettingsKeys::EXPORT_STATIC_POST_CONTENT,
					$options,
					__( 'Warning: Changing this setting requires re-generating the files in the Status tab.', 'ambiscale-llms-friendly' ) . '<br>' . __( 'Export .txt files with the content of posts in markdown format. These files will be linked in llms-full.txt instead of the original posts. If you don\'t want to export all of them, you can choose to export individual posts on the edit page in sidebar.', 'ambiscale-llms-friendly' ),
					false
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_ADVANCED,
			SettingsKeys::FEATURES_SECTION
		);

		add_settings_field(
			SettingsKeys::GENERATE_LLMS_FULL_TXT,
			__( 'Generate llms-full.txt file', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_checkbox_field(
					SettingsKeys::GENERATE_LLMS_FULL_TXT,
					$options,
					__( 'Warning: Changing this setting requires re-generating the files in the Status tab.', 'ambiscale-llms-friendly' ) . '<br>' . __( 'Generate llms-full.txt file with extended content. This file includes full post content in markdown format within the file itself.', 'ambiscale-llms-friendly' ),
					false
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_ADVANCED,
			SettingsKeys::FEATURES_SECTION
		);

		add_settings_field(
			SettingsKeys::GENERATE_FILES_IN_ROOT,
			__( 'Place files in WordPress root', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_checkbox_field(
					SettingsKeys::GENERATE_FILES_IN_ROOT,
					$options,
					__( 'Warning: Changing this setting requires re-generating the files in the Status tab.', 'ambiscale-llms-friendly' ) . '<br>' . __( 'Place llms.txt and llms-full.txt files directly in the WordPress root directory instead of using URL rewriting. Warning: This requires write permissions to the WordPress root directory and may not work on all hosting environments. Files will be accessible directly without processing.', 'ambiscale-llms-friendly' ),
					false
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_ADVANCED,
			SettingsKeys::FEATURES_SECTION
		);

		add_settings_field(
			SettingsKeys::GENERATE_TRIMMED_POSTS_EXCERPTS,
			__( 'Generate trimmed posts excerpts', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_checkbox_field(
					SettingsKeys::GENERATE_TRIMMED_POSTS_EXCERPTS,
					$options,
					__( 'Warning: Changing this setting requires re-syncing the database and re-generating the files in the Status tab.', 'ambiscale-llms-friendly' ) . '<br>' . __( 'This option will generate an excerpt for each post in the llms.txt file if the post doesn\'t already have one. This way, every post will have a summary in llms.txt file. If you\'d like to write post excerpt for the llms.txt file, you can do that on the post editing page in the sidebar.', 'ambiscale-llms-friendly' ),
					false
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_ADVANCED,
			SettingsKeys::FEATURES_SECTION
		);

		add_settings_field(
			SettingsKeys::FILE_GENERATION_CHUNK_SIZE,
			__( 'File generation chunk size', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_number_field(
					SettingsKeys::FILE_GENERATION_CHUNK_SIZE,
					$options,
					__( 'Number of posts to process per chunk during file generation. Lower values use less memory but take longer. Higher values are faster but may cause memory issues on some servers.', 'ambiscale-llms-friendly' ),
					'',
					500,
					50,
					2000,
					50
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_ADVANCED,
			SettingsKeys::FEATURES_SECTION
		);

		add_settings_field(
			SettingsKeys::SYNC_CHUNK_SIZE,
			__( 'Database sync chunk size', 'ambiscale-llms-friendly' ),
			function () use ( $options ) {
				FieldFactory::add_number_field(
					SettingsKeys::SYNC_CHUNK_SIZE,
					$options,
					__( 'Number of posts to process per chunk during database synchronization. Lower values are safer for large sites with many posts. Higher values sync faster but may cause timeouts on some servers.', 'ambiscale-llms-friendly' ),
					'',
					50,
					10,
					500,
					10
				);
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_ADVANCED,
			SettingsKeys::FEATURES_SECTION
		);

		/**
		 * -----------------------------------------
		 *  Tab: STATUS
		 * -----------------------------------------
		 */
		// Database status section.
		add_settings_section(
			'database_status_section',
			__( 'Step 1: Database & Sync Status', 'ambiscale-llms-friendly' ),
			function () {
				StatusRenderer::render_database_status();
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_STATUS
		);

		add_settings_section(
			SettingsKeys::STATUS_SECTION,
			__( 'Step 2: File/Directory Status', 'ambiscale-llms-friendly' ),
			function () {
				StatusRenderer::render_file_directory_status();
			},
			SettingsKeys::MAIN_SETTINGS_PAGE_STATUS
		);
	}

	/**
	 * Checks admin referer (nonce) and sanitizes the main settings input.
	 *
	 * Checks if required fields are empty; if so, marks an error and reverts to old.
	 *
	 * @param array $new_values The inputs array to be sanitized.
	 *
	 * @return array The sanitized array (WP uses this as the new settings value).
	 */
	public static function sanitize_main_settings( array $new_values ): array {
		// Security checks.
		if ( ! Security::can_manage_settings() ) {
			Security::log_security_event( 'Unauthorized settings save attempt', [
				'action' => 'save_settings',
			] );
			return get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		}

		$old_values = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		
		// Sanitize each field using Security class methods.
		$sanitized_values = [];
		foreach ( $new_values as $key => $value ) {
			if ( is_string( $value ) ) {
				if ( strpos( $key, SettingsKeys::SITE_DETAILS ) !== false || strpos( $key, SettingsKeys::SITE_SUMMARY ) !== false ) {
					$sanitized_values[ $key ] = Security::sanitize_textarea( $value );
				} else {
					$sanitized_values[ $key ] = Security::sanitize_text( $value );
				}
			} elseif ( is_bool( $value ) || ( is_string( $value ) && in_array( $value, [ '0', '1', 'on', 'off' ], true ) ) ) {
				$sanitized_values[ $key ] = Security::sanitize_checkbox( $value );
			} else {
				$sanitized_values[ $key ] = $value;
			}
		}

		$merged_values = array_merge( $old_values, $sanitized_values );

		if ( empty( $merged_values[ SettingsKeys::SITE_NAME ] ) ) {
			add_settings_error(
				SettingsKeys::MAIN_SETTINGS_OPTIONS,
				'site_name_required',
				__( '"Site Name" is required and cannot be empty.', 'ambiscale-llms-friendly' ),
				'error'
			);

			$merged_values[ SettingsKeys::SITE_NAME ] = $old_values[ SettingsKeys::SITE_NAME ] ?? '';
		}

		// Validate file generation chunk size setting.
		$file_chunk_size = intval( $merged_values[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] ?? 500 );
		if ( $file_chunk_size < 50 || $file_chunk_size > 2000 ) {
			add_settings_error(
				SettingsKeys::MAIN_SETTINGS_OPTIONS,
				'file_chunk_size_invalid',
				__( 'File generation chunk size must be between 50 and 2000 posts.', 'ambiscale-llms-friendly' ),
				'error'
			);
			$merged_values[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] = $old_values[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] ?? 500;
		} else {
			$merged_values[ SettingsKeys::FILE_GENERATION_CHUNK_SIZE ] = $file_chunk_size;
		}

		// Validate sync chunk size setting.
		$sync_chunk_size = intval( $merged_values[ SettingsKeys::SYNC_CHUNK_SIZE ] ?? 50 );
		if ( $sync_chunk_size < 10 || $sync_chunk_size > 500 ) {
			add_settings_error(
				SettingsKeys::MAIN_SETTINGS_OPTIONS,
				'sync_chunk_size_invalid',
				__( 'Database sync chunk size must be between 10 and 500 posts.', 'ambiscale-llms-friendly' ),
				'error'
			);
			$merged_values[ SettingsKeys::SYNC_CHUNK_SIZE ] = $old_values[ SettingsKeys::SYNC_CHUNK_SIZE ] ?? 50;
		} else {
			$merged_values[ SettingsKeys::SYNC_CHUNK_SIZE ] = $sync_chunk_size;
		}

		// Validate root directory setting.
		$generate_in_root = filter_var( $merged_values[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );
		if ( $generate_in_root && ! FilesystemService::is_root_directory_writable() ) {
			add_settings_error(
				SettingsKeys::MAIN_SETTINGS_OPTIONS,
				'root_directory_not_writable',
				__( 'Warning: WordPress root directory is not writable. Files cannot be placed in root directory. Please check file permissions or use the default directory setting.', 'ambiscale-llms-friendly' ),
				'error'
			);
			// Revert to old value or disable.
			$merged_values[ SettingsKeys::GENERATE_FILES_IN_ROOT ] = $old_values[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false;
		}

		Security::log_security_event( 'Settings saved successfully', [
			'action' => 'save_settings',
		] );

		return $merged_values;
	}
}
