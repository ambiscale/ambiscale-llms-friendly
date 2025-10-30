<?php
/**
 * FilesystemService.php
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use WP_Post;

/**
 * FilesystemService Class
 *
 * Allows you to write a file to the filesystem
 * and get the absolute path or public URL to the export directory.
 */
class FilesystemService {

	/**
	 * Validate filename to prevent directory traversal and other security issues.
	 *
	 * @param string $filename The filename to validate.
	 * @return string|false Sanitized filename or false if invalid.
	 */
	private static function validate_filename( string $filename ): string|false {
		// Remove any path traversal attempts.
		$filename = basename( $filename );
		
		// Check for empty filename after sanitization.
		if ( empty( $filename ) ) {
			return false;
		}
		
		// Check for dangerous characters or patterns.
		if ( preg_match( '/[\/\\\\:*?"<>|]/', $filename ) ) {
			return false;
		}
		
		// Prevent hidden files and system files.
		if ( strpos( $filename, '.' ) === 0 ) {
			return false;
		}
		
		// Additional WordPress sanitization.
		$sanitized = sanitize_file_name( $filename );
		
		// Ensure sanitization didn't remove everything.
		if ( empty( $sanitized ) ) {
			return false;
		}
		
		return $sanitized;
	}

	/**
	 * Validate subdirectory path to prevent directory traversal attacks.
	 *
	 * @param string $subdirectory The subdirectory path to validate.
	 * @return string|false Sanitized subdirectory or false if invalid.
	 */
	private static function validate_subdirectory( string $subdirectory ): string|false {
		if ( empty( $subdirectory ) ) {
			return '';
		}
		
		// Remove any path traversal attempts.
		$subdirectory = str_replace( [ '../', '..\\', './', '.\\' ], '', $subdirectory );
		
		// Remove leading/trailing slashes.
		$subdirectory = trim( $subdirectory, '/\\' );
		
		// Check for absolute paths.
		if ( strpos( $subdirectory, ':' ) !== false || strpos( $subdirectory, DIRECTORY_SEPARATOR ) === 0 ) {
			return false;
		}
		
		// Split path and validate each part.
		$parts = explode( '/', $subdirectory );
		foreach ( $parts as $part ) {
			if ( empty( $part ) || $part === '.' || $part === '..' ) {
				return false;
			}
			// Additional character validation.
			if ( preg_match( '/[*?"<>|]/', $part ) ) {
				return false;
			}
		}
		
		return $subdirectory;
	}

	/**
	 * Write a file to the filesystem in the export directory configured by the user.
	 *
	 * @param string $filename The filename, e.g. 'llms.txt'.
	 * @param string $content  The content to be written.
	 * @param string $subdirectory The subdirectory, e.g. 'posts'.
	 * @return bool True on success or false on failure.
	 */
	public static function write_file( string $filename, string $content, string $subdirectory = '' ): bool {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		// SECURITY FIX: Validate filename and subdirectory to prevent directory traversal.
		$validated_filename = self::validate_filename( $filename );
		if ( $validated_filename === false ) {
			return false;
		}
		
		$validated_subdirectory = self::validate_subdirectory( $subdirectory );
		if ( $validated_subdirectory === false ) {
			return false;
		}

		// Ensure UTF-8 BOM at the start and convert encoding to UTF-8.
		$content = "\xEF\xBB\xBF" . $content;
		$content = mb_convert_encoding( $content, 'UTF-8', 'auto' );

		$export_dir  = self::get_export_dir();
		$export_path = rtrim( $export_dir, '/\\' ) . DIRECTORY_SEPARATOR;

		if ( ! empty( $validated_subdirectory ) ) {
			$export_path .= $validated_subdirectory . DIRECTORY_SEPARATOR;
		}

		if ( ! is_dir( $export_path ) ) {
			wp_mkdir_p( $export_path );
		}

		$export_path .= $validated_filename;

		$status = $wp_filesystem->put_contents( $export_path, $content, FS_CHMOD_FILE );

		return (bool) $status;
	}

	/**
	 * Write an LLMS file (llms.txt or llms-full.txt) to the appropriate location
	 * based on the GENERATE_FILES_IN_ROOT setting.
	 *
	 * @param string $filename The filename, e.g. 'llms.txt' or 'llms-full.txt'.
	 * @param string $content  The content to be written.
	 * @return bool True on success or false on failure.
	 */
	public static function write_llms_file( string $filename, string $content ): bool {
		$options          = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$generate_in_root = filter_var( $options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		if ( $generate_in_root ) {
			return self::write_file_to_root( $filename, $content );
		} else {
			return self::write_file( $filename, $content );
		}
	}

	/**
	 * Write a file directly to the WordPress root directory.
	 *
	 * @param string $filename The filename, e.g. 'llms.txt'.
	 * @param string $content  The content to be written.
	 * @return bool True on success or false on failure.
	 */
	public static function write_file_to_root( string $filename, string $content ): bool {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		// SECURITY FIX: Validate filename to prevent directory traversal.
		$validated_filename = self::validate_filename( $filename );
		if ( $validated_filename === false ) {
			return false;
		}

		// Check if root directory is writable.
		if ( ! self::is_root_directory_writable() ) {
			return false;
		}

		// Ensure UTF-8 BOM at the start and convert encoding to UTF-8.
		$content = "\xEF\xBB\xBF" . $content;
		$content = mb_convert_encoding( $content, 'UTF-8', 'auto' );

		$root_dir  = self::get_domain_dir();
		$file_path = rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . $validated_filename;

		$status = $wp_filesystem->put_contents( $file_path, $content, FS_CHMOD_FILE );

		return (bool) $status;
	}

	/**
	 * Read an LLMS file from the appropriate location based on settings.
	 *
	 * @param string $filename The filename to read.
	 * @return string The contents of the file or an empty string on failure.
	 */
	public static function read_llms_file( string $filename ): string {
		$options          = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$generate_in_root = filter_var( $options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		if ( $generate_in_root ) {
			return self::read_file_from_root( $filename );
		} else {
			return self::read_file( $filename );
		}
	}

	/**
	 * Read a file from the WordPress root directory.
	 *
	 * @param string $filename The filename to read.
	 * @return string The contents of the file or an empty string on failure.
	 */
	public static function read_file_from_root( string $filename ): string {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		// SECURITY FIX: Validate filename to prevent directory traversal.
		$validated_filename = self::validate_filename( $filename );
		if ( $validated_filename === false ) {
			return '';
		}

		// Use the same root directory logic as the existing "WP root" export directory option.
		$root_dir  = self::get_domain_dir();
		$file_path = rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . $validated_filename;

		if ( ! $wp_filesystem->exists( $file_path ) ) {
			return '';
		}

		$content = $wp_filesystem->get_contents( $file_path );

		return is_string( $content ) ? $content : '';
	}

	/**
	 * Get the full path to an LLMS file based on current settings.
	 *
	 * @param string $filename The filename to get the path for.
	 * @return string The full path to the file.
	 */
	public static function get_llms_file_path( string $filename ): string {
		$options          = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$generate_in_root = filter_var( $options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		if ( $generate_in_root ) {
			// Use the same root directory logic as the existing "WP root" export directory option.
			$root_dir = self::get_domain_dir();
			return rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . $filename;
		} else {
			return self::get_export_dir() . $filename;
		}
	}

	/**
	 * Check if the WordPress root directory is writable using WordPress filesystem API.
	 * This method is safe for all hosting environments including VIP.
	 *
	 * @return bool True if writable, false otherwise.
	 */
	public static function is_root_directory_writable(): bool {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// Initialize WordPress filesystem.
		$filesystem_available = WP_Filesystem();
		
		if ( ! $filesystem_available || ! $wp_filesystem ) {
			// If WordPress filesystem isn't available, we can't safely check.
			return false;
		}

		$root_dir = self::get_domain_dir();
		
		// If we can't determine the root directory, we can't write to it.
		if ( empty( $root_dir ) ) {
			return false;
		}

		// Use WordPress filesystem API to check writability.
		// This is safe on all hosting platforms including VIP.
		return $wp_filesystem->is_writable( $root_dir );
	}

	/**
	 * Check if the root file placement feature should be available to users.
	 * This helps the admin interface decide whether to show the root placement option.
	 *
	 * @return bool True if root file placement is available, false otherwise.
	 */
	public static function is_root_file_placement_available(): bool {
		// Check if we can determine a root directory.
		$root_dir = self::get_domain_dir();
		if ( empty( $root_dir ) ) {
			return false;
		}

		// Check if WordPress filesystem is available.
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$filesystem_available = WP_Filesystem();
		if ( ! $filesystem_available || ! $wp_filesystem ) {
			return false;
		}

		// The feature is available if the root directory exists.
		// We don't check writability here because that can change.
		return $wp_filesystem->is_dir( $root_dir );
	}

	/**
	 * Get diagnostic information about the current environment and file placement settings.
	 * This helps identify potential edge cases and environment issues.
	 *
	 * @return array Array of diagnostic information.
	 */
	public static function get_diagnostic_info(): array {
		$options          = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$generate_in_root = filter_var( $options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );
		
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();

		$diagnostics = [
			'wp_version'                => get_bloginfo( 'version' ),
			'php_version'               => PHP_VERSION,
			'is_multisite'              => is_multisite(),
			'wp_root_path'              => get_home_path(),
			'wp_content_path'           => WP_CONTENT_DIR, // Keep for backwards compatibility in diagnostics.
			'wp_content_url'            => content_url(),
			'home_url'                  => home_url(),
			'site_url'                  => site_url(),
			'generate_in_root_setting'  => $generate_in_root,
			'root_directory_writable'   => self::is_root_directory_writable(),
			'export_directory_path'     => self::get_export_dir(),
			'export_directory_writable' => $wp_filesystem->is_writable( self::get_export_dir() ),
			'export_directory_exists'   => $wp_filesystem->is_dir( self::get_export_dir() ),
		];

		// Check for common edge cases.
		$diagnostics['edge_cases'] = [];

		// Check if WordPress is in a subdirectory.
		$wp_in_subdir = ( rtrim( wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) !== '' );
		if ( $wp_in_subdir ) {
			$diagnostics['edge_cases'][] = 'WordPress installed in subdirectory';
		}

		// Check for multisite subdirectory installation.
		if ( is_multisite() && ! is_subdomain_install() ) {
			$diagnostics['edge_cases'][] = 'Multisite with subdirectory setup';
		}

		// Check if files already exist in root.
		$llms_files = [ 'llms.txt', 'llms-full.txt' ];
		foreach ( $llms_files as $filename ) {
			$root_dir  = self::get_domain_dir();
			$file_path = rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . $filename;
			if ( file_exists( $file_path ) ) {
				$diagnostics['edge_cases'][] = "File $filename already exists in root";
			}
		}

		// Check if other plugins/systems might conflict.
		$root_dir = self::get_domain_dir();
		if ( file_exists( rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . 'robots.txt' ) ) {
			$diagnostics['has_robots_txt'] = true;
		}
		if ( file_exists( rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . 'sitemap.xml' ) ) {
			$diagnostics['has_sitemap_xml'] = true;
		}

		// Check server software.
		$server_software                = sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown' ) );
		$diagnostics['server_software'] = $server_software;

		// Check if mod_rewrite is available (approximate check).
		$diagnostics['permalink_structure'] = get_option( 'permalink_structure' );
		$diagnostics['rewrite_rules_array'] = get_option( 'rewrite_rules' ) ? 'present' : 'empty';

		return $diagnostics;
	}

	/**
	 * Remove LLMS files from their current location (root or export directory).
	 *
	 * @param array $filenames Array of filenames to remove.
	 * @return bool True if all files were removed successfully, false otherwise.
	 */
	public static function remove_llms_files( array $filenames ): bool {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		$all_removed      = true;
		$options          = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$generate_in_root = filter_var( $options[ SettingsKeys::GENERATE_FILES_IN_ROOT ] ?? false, FILTER_VALIDATE_BOOLEAN );

		foreach ( $filenames as $filename ) {
			if ( $generate_in_root ) {
				// Use the same root directory logic as the existing "WP root" export directory option.
				$root_dir  = self::get_domain_dir();
				$file_path = rtrim( $root_dir, '/\\' ) . DIRECTORY_SEPARATOR . $filename;
			} else {
				$file_path = self::get_export_dir() . $filename;
			}
			
			if ( $wp_filesystem->exists( $file_path ) ) {
				if ( ! $wp_filesystem->delete( $file_path ) ) {
					$all_removed = false;
				}
			}
		}

		return $all_removed;
	}

	/**
	 * Reads a file from the filesystem in the export directory configured by the user.
	 *
	 * @param string $filename The filename to read.
	 * @param string $subdirectory The subdirectory, e.g. 'posts'.
	 * @return string The contents of the file or an empty string on failure.
	 */
	public static function read_file( string $filename, string $subdirectory = '' ): string {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		// SECURITY FIX: Validate filename and subdirectory to prevent directory traversal.
		$validated_filename = self::validate_filename( $filename );
		if ( $validated_filename === false ) {
			return '';
		}
		
		$validated_subdirectory = self::validate_subdirectory( $subdirectory );
		if ( $validated_subdirectory === false ) {
			return '';
		}

		$export_dir = self::get_export_dir();
		$file_path  = rtrim( $export_dir, '/\\' ) . DIRECTORY_SEPARATOR;

		if ( ! empty( $validated_subdirectory ) ) {
			$file_path .= $validated_subdirectory . DIRECTORY_SEPARATOR;
		}

		$file_path .= $validated_filename;

		$content = $wp_filesystem->get_contents( $file_path );

		return is_string( $content ) ? $content : '';
	}

	/**
	 * Gets the absolute path to the folder where we store exported files,
	 * based on the user's chosen settings.
	 *
	 * @param string|null $export_dir_option_slug The slug of the export directory option
	 * to use instead of the one stored in the database.
	 * @return string The system (absolute) path to the configured export directory.
	 */
	public static function get_export_dir( ?string $export_dir_option_slug = null ): string {
		$options          = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$chosen_base_slug = $export_dir_option_slug ?? $options[ SettingsKeys::EXPORT_DIRECTORY_PATH ];
		$export_dir_path  = '';

		switch ( $chosen_base_slug ) {
			case SettingsKeys::_EXPORT_DIRECTORY_PATH_UPLOADS:
			default:
				$upload_info     = wp_upload_dir();
				$export_dir_path = $upload_info['basedir'];
				break;

			case SettingsKeys::_EXPORT_DIRECTORY_PATH_WP_CONTENT:
				if ( ! function_exists( 'get_home_path' ) ) {
					require_once ABSPATH . 'wp-admin/includes/file.php';
				}
				$content_dir = get_home_path() . 'wp-content';
				// Fallback to WP_CONTENT_DIR if the directory doesn't exist.
				if ( ! is_dir( $content_dir ) && defined( 'WP_CONTENT_DIR' ) ) {
					$content_dir = WP_CONTENT_DIR;
				}
				$export_dir_path = rtrim( $content_dir, '/' );
				break;

			case SettingsKeys::_EXPORT_DIRECTORY_PATH_ROOT:
				$root_dir = self::get_domain_dir();
				// Fallback to uploads if root directory is not available.
				if ( empty( $root_dir ) ) {
					$upload_info     = wp_upload_dir();
					$export_dir_path = $upload_info['basedir'];
				} else {
					$export_dir_path = $root_dir;
				}
				break;
		}

		$export_dir_path = rtrim( $export_dir_path, '/\\' ) . DIRECTORY_SEPARATOR . SettingsKeys::DEFAULT_EXPORT_DIRECTORY_NAME;

		return $export_dir_path . DIRECTORY_SEPARATOR;
	}

	/**
	 * Gets a public URL to the export directory (useful if the folder is in uploads or content dir).
	 *
	 * @return string The public URL.
	 */
	public static function get_export_url(): string {
		$options          = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$chosen_base_slug = $options[ SettingsKeys::EXPORT_DIRECTORY_PATH ];

		switch ( $chosen_base_slug ) {
			case SettingsKeys::_EXPORT_DIRECTORY_PATH_UPLOADS:
			default:
				$upload_info    = wp_upload_dir();
				$export_dir_url = $upload_info['baseurl'];
				break;

			case SettingsKeys::_EXPORT_DIRECTORY_PATH_WP_CONTENT:
				$export_dir_url = content_url();
				break;

			case SettingsKeys::_EXPORT_DIRECTORY_PATH_ROOT:
				$export_dir_url = home_url();
				break;

		}

		$export_dir_url = trailingslashit( $export_dir_url ) . trailingslashit( SettingsKeys::DEFAULT_EXPORT_DIRECTORY_NAME );

		return $export_dir_url;
	}

	/**
	 * Get the domain directory path for file operations.
	 * Uses WordPress-standard methods and gracefully handles different environments.
	 *
	 * @return string The domain directory path, or empty string if unavailable.
	 */
	public static function get_domain_dir(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$home_path = get_home_path();
		
		// Handle Bedrock WordPress setups where get_home_path() might return "/" or incorrect paths.
		// In Bedrock, ABSPATH points to /web/wp/ but we need /web/ (the public root).
		if ( empty( $home_path ) || $home_path === '/' ) {
			// Try to get the correct path from ABSPATH for Bedrock environments.
			$bedrock_public_path = dirname( ABSPATH );
			if ( is_dir( $bedrock_public_path ) ) {
				$home_path = $bedrock_public_path;
			} else {
				// Fallback: use uploads directory's parent structure to find public root.
				$upload_info = wp_upload_dir();
				if ( ! empty( $upload_info['basedir'] ) ) {
					// In Bedrock: /path/to/web/app/uploads -> /path/to/web.
					$uploads_base = dirname( dirname( $upload_info['basedir'] ) );
					if ( is_dir( $uploads_base ) ) {
						$home_path = $uploads_base;
					}
				}
			}
		}
		
		$home_path = rtrim( $home_path, '/\\' );

		return $home_path;
	}

	/**
	 * Recursively remove a directory and all its contents.
	 *
	 * @param string $directory_path Absolute or relative path to the directory.
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function remove_directory( string $directory_path ): bool {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		if ( ! $wp_filesystem->is_dir( $directory_path ) ) {
			return false;
		}

		// Use WordPress filesystem API to delete directory and its contents.
		return $wp_filesystem->delete( $directory_path, true );
	}

	/**
	 * Returns the URL to the markdown file for a post.
	 *
	 * @param WP_Post $post The post object.
	 *
	 * @return string The URL to the markdown file.
	 */
	public static function get_post_file_url( WP_Post $post ): string {
		$post_type  = sanitize_title( $post->post_type );
		$post_title = sanitize_title( $post->post_title );
		$md_url     = self::get_export_url() . $post_type . '/' . $post_title . '.txt';

		return $md_url;
	}
}
