<?php
/**
 * SettingsKeys.php
 *
 * @package Ambiscale\LlmsFriendly\Config
 * @since   1.0.0
 */

namespace Ambiscale\LlmsFriendly\Config;

/**
 * SettingsKeys Class
 *
 * All settings keys used in the plugin.
 */
class SettingsKeys {
	public const PLUGIN_NAME = 'Ambiscale LLMs Friendly';
	public const PLUGIN_SLUG = 'ambiscale-llms-friendly';

	/**
	 * Plugin Prefix
	 */
	public const PLUGIN_PREFIX            = 'ambiscale_llms_friendly_';
	public const MAIN_SETTINGS_TAB_PREFIX = self::PLUGIN_PREFIX . 'settings_';

	/**
	 * Tabs Slugs
	 */
	public const TAB_GENERAL           = 'general';
	public const TAB_ADVANCED          = 'advanced';
	public const TAB_STATUS            = 'status';
	public const TAB_PREVIEW           = 'preview';
	public const _SUB_TAB_LLMS         = 'llms';
	public const _SUB_TAB_LLMS_FULL    = 'llms_full';
	public const _SUB_TAB_EXAMPLE_POST = 'example_post';

	/**
	 * Plugin Pages Slugs
	 */
	public const MAIN_SETTINGS_PAGE_SLUG     = 'ambiscale-llms-friendly';
	public const MAIN_SETTINGS_PAGE_GENERAL  = self::MAIN_SETTINGS_TAB_PREFIX . self::TAB_GENERAL;
	public const MAIN_SETTINGS_PAGE_ADVANCED = self::MAIN_SETTINGS_TAB_PREFIX . self::TAB_ADVANCED;
	public const MAIN_SETTINGS_PAGE_STATUS   = self::MAIN_SETTINGS_TAB_PREFIX . self::TAB_STATUS;
	public const MAIN_SETTINGS_PAGE_PREVIEW  = self::MAIN_SETTINGS_TAB_PREFIX . self::TAB_PREVIEW;

	/**
	 * Option Array Keys
	 */
	public const MAIN_SETTINGS_OPTIONS = self::PLUGIN_PREFIX . 'options';

	/**
	 * Global Option Fields
	 */
	public const LAST_GENERATION_TIME = 'last_generation_time';

	/**
	 * Setting Sections
	 */
	public const CONTENT_SECTION    = 'content_section';
	public const POST_TYPES_SECTION = 'post_types_section';
	public const FEATURES_SECTION   = 'features_section';
	public const STATUS_SECTION     = 'status_section';
	public const PREVIEW_SECTION    = 'file_status_section';

	/**
	 * MAIN_SETTINGS_OPTIONS > CONTENT_SECTION
	 *
	 * Option Fields
	 */
	public const SITE_NAME    = 'site_name';
	public const SITE_SUMMARY = 'site_summary';
	public const SITE_DETAILS = 'site_details';

	/**
	 * MAIN_SETTINGS_OPTIONS > POST_TYPES_SECTION
	 *
	 * Option Fields
	 */
	public const PT_ENABLED           = 'post_type_enabled_%s';
	public const PT_ALTERNATIVE_TITLE = 'post_type_alternative_title_%s';

	/**
	 * MAIN_SETTINGS_OPTIONS > FEATURES_SECTION
	 *
	 * Option Fields
	 */
	public const EXPORT_DIRECTORY_PATH             = 'export_directory_path';
	public const _EXPORT_DIRECTORY_PATH_UPLOADS    = 'uploads';
	public const _EXPORT_DIRECTORY_PATH_WP_CONTENT = 'wp-content';
	public const _EXPORT_DIRECTORY_PATH_ROOT       = 'root';
	public const EXPORT_STATIC_POST_CONTENT        = 'export_static_post_content'; // Markdown.
	public const GENERATE_LLMS_FULL_TXT            = 'generate_llms_full_txt'; // Control llms-full.txt generation.
	public const GENERATE_FILES_IN_ROOT            = 'generate_files_in_root'; // Place files in WordPress root directory.
	public const GENERATE_TRIMMED_POSTS_EXCERPTS   = 'generate_trimmed_posts_excerpts';
	public const FILE_GENERATION_CHUNK_SIZE        = 'file_generation_chunk_size'; // Posts per chunk during file generation.
	public const SYNC_CHUNK_SIZE                   = 'sync_chunk_size'; // Posts per chunk during database sync.

	/**
	 * Default Values
	 */
	public const DEFAULT_EXPORT_DIRECTORY_NAME = 'ambiscale-llms-friendly';

	/**
	 * Notice Array Keys
	 */
	public const ERRORS    = self::PLUGIN_PREFIX . 'errors';
	public const SUCCESSES = self::PLUGIN_PREFIX . 'successes';

	/**
	 * Metabox keys
	 */
	public const METABOX_ID = self::PLUGIN_PREFIX . '_metabox';
	// Private post meta with '_'.
	public const METABOX_CUSTOM_EXCERPT           = '_' . self::METABOX_ID . '_custom_excerpt';
	public const METABOX_INDIVIDUAL_MARKDOWN_FILE = '_' . self::METABOX_ID . '_individual_markdown_file';
}
