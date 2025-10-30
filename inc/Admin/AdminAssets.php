<?php
/**
 * AdminAssets.php
 *
 * @package Ambiscale\LlmsFriendly\Admin
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Admin;

use Ambiscale\LlmsFriendly\Config\SettingsKeys;

/**
 * AdminAssets Class
 *
 * Handles enqueuing of CSS and JavaScript files for the admin interface.
 */
class AdminAssets {

	/**
	 * Cached filesystem instance
	 *
	 * @var \WP_Filesystem_Base|null
	 */
	private static $wp_filesystem = null;

	/**
	 * Cached manifest data
	 *
	 * @var array|null
	 */
	private static $manifest = null;

	/**
	 * Cached SVG contents
	 *
	 * @var array
	 */
	private static $svg_cache = [];

	/**
	 * Initialize the admin assets.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_settings_assets' ] );
		add_action( 'enqueue_block_editor_assets', [ __CLASS__, 'enqueue_editor_assets' ] );
	}

	/**
	 * Enqueues the necessary styles and scripts for the settings page.
	 *
	 * @param string $hook The current admin page hook.
	 *
	 * @return void
	 */
	public static function enqueue_settings_assets( string $hook ): void {
		if ( 'settings_page_' . SettingsKeys::MAIN_SETTINGS_PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'ambiscale-llms-friendly-admin',
			AMBISCALE_LLMS_FRIENDLY_URL . '/dist/css/admin.css',
			[],
			self::get_asset_version( '/dist/css/admin.css' )
		);

		wp_enqueue_script(
			'ambiscale-llms-friendly-sync',
			AMBISCALE_LLMS_FRIENDLY_URL . '/dist/js/sync.js',
			[],
			self::get_asset_version( '/dist/js/sync.js' ),
			true
		);

		wp_enqueue_script(
			'ambiscale-llms-friendly-generation',
			AMBISCALE_LLMS_FRIENDLY_URL . '/dist/js/generation.js',
			[],
			self::get_asset_version( '/dist/js/generation.js' ),
			true
		);

		// Localize script for sync functionality.
		wp_localize_script(
			'ambiscale-llms-friendly-sync',
			'ambiscaleLlmsFriendlySync',
			[
				'syncInProgress'      => __( 'Sync in progress: ', 'ambiscale-llms-friendly' ),
				'of'                  => __( ' of ', 'ambiscale-llms-friendly' ),
				'postsProcessed'      => __( ' posts processed (', 'ambiscale-llms-friendly' ),
				'processing'          => __( 'Processing...', 'ambiscale-llms-friendly' ),
				'syncCompleted'       => __( 'Sync Completed', 'ambiscale-llms-friendly' ),
				'continueSync'        => __( 'Continue Sync', 'ambiscale-llms-friendly' ),
				'syncFailed'          => __( 'Sync failed. Please try again.', 'ambiscale-llms-friendly' ),
				'requestFailed'       => __( 'Request failed. Please try again.', 'ambiscale-llms-friendly' ),
				'invalidJsonError'    => __( 'Invalid JSON response', 'ambiscale-llms-friendly' ),
				'requestFailedStatus' => __( 'Request failed with status', 'ambiscale-llms-friendly' ),
				'networkError'        => __( 'Network error', 'ambiscale-llms-friendly' ),
				'stopping'            => __( 'Stopping...', 'ambiscale-llms-friendly' ),
				'stopSync'            => __( 'Stop Sync', 'ambiscale-llms-friendly' ),
				'failedToStop'        => __( 'Failed to stop sync. Please try again.', 'ambiscale-llms-friendly' ),
				'continueNonce'       => wp_create_nonce( 'continue_sync' ),
				'stopNonce'           => wp_create_nonce( 'stop_sync' ),
			]
		);

		// Localize script for file generation functionality.
		wp_localize_script(
			'ambiscale-llms-friendly-generation',
			'ambiscaleLlmsFriendlyGeneration',
			[
				'generationInProgress' => __( 'Processing regeneration - DO NOT CLOSE WINDOW: ', 'ambiscale-llms-friendly' ),
				'of'                   => __( ' of ', 'ambiscale-llms-friendly' ),
				'filesProcessed'       => __( ' files processed (', 'ambiscale-llms-friendly' ),
				'currentFile'          => __( 'Current file: ', 'ambiscale-llms-friendly' ),
				'processing'           => __( 'Processing...', 'ambiscale-llms-friendly' ),
				'processingWarning'    => __( 'Do not close or refresh this window during processing.', 'ambiscale-llms-friendly' ),
				'generationCompleted'  => __( 'Generation Completed', 'ambiscale-llms-friendly' ),
				'generateFiles'        => __( 'Regenerate export files', 'ambiscale-llms-friendly' ),
				'generationFailed'     => __( 'File generation failed. Please try again.', 'ambiscale-llms-friendly' ),
				'requestFailed'        => __( 'Request failed. Please try again.', 'ambiscale-llms-friendly' ),
				'timeoutHelpText'      => __( 'Try reducing the amount of content or contact your hosting provider about increasing PHP limits.', 'ambiscale-llms-friendly' ),
				'invalidResponseError' => __( 'Server returned an invalid response. This might be due to memory or time limits. Check your server error logs.', 'ambiscale-llms-friendly' ),
				'invalidJsonPrefix'    => __( 'Invalid JSON response:', 'ambiscale-llms-friendly' ),
				'httpErrorPrefix'      => __( 'HTTP error', 'ambiscale-llms-friendly' ),
				'networkError'         => __( 'Network error', 'ambiscale-llms-friendly' ),
				'requestTimedOut'      => __( 'Request timed out', 'ambiscale-llms-friendly' ),
				'generationStarting'   => __( 'Processing regeneration... Please do not close this window until completion.', 'ambiscale-llms-friendly' ),
				'generateNonce'        => wp_create_nonce( 'generate_files' ),
				'continueNonce'        => wp_create_nonce( 'continue_generation' ),
			]
		);
	}

	/**
	 * Enqueues the necessary styles for the block editor within the LLMS Friendly WP plugin.
	 *
	 * This function hooks into the 'enqueue_block_editor_assets' action to ensure that
	 * the custom styles for the block editor are loaded when the editor is initialized.
	 *
	 * @return void
	 */
	public static function enqueue_editor_assets(): void {
		wp_enqueue_style(
			'ambiscale-llms-friendly-editor',
			AMBISCALE_LLMS_FRIENDLY_URL . '/dist/css/editor.css',
			[],
			self::get_asset_version( '/dist/css/editor.css' )
		);
	}

	/**
	 * Initialize WordPress filesystem if not already done.
	 *
	 * @return \WP_Filesystem_Base|false The filesystem instance or false on failure.
	 */
	private static function get_filesystem() {
		if ( null === self::$wp_filesystem ) {
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			
			if ( WP_Filesystem() ) {
				global $wp_filesystem;
				self::$wp_filesystem = $wp_filesystem;
			} else {
				self::$wp_filesystem = false;
			}
		}
		
		return self::$wp_filesystem;
	}

	/**
	 * Get asset version for cache-busting.
	 *
	 * Uses file modification time if available, falls back to plugin version.
	 * This ensures proper cache-busting when assets are updated.
	 *
	 * @param string $asset_path Relative path to the asset file from plugin directory.
	 * @return string Version string for the asset.
	 */
	private static function get_asset_version( string $asset_path ): string {
		// Try to get version from asset manifest first.
		$manifest_version = self::get_manifest_version( $asset_path );
		if ( $manifest_version ) {
			return $manifest_version;
		}

		// Use filesystem for file operations.
		$filesystem = self::get_filesystem();
		if ( ! $filesystem ) {
			return AMBISCALE_LLMS_FRIENDLY_VERSION;
		}

		$file_path = AMBISCALE_LLMS_FRIENDLY_DIR . ltrim( $asset_path, '/' );
		if ( $filesystem->exists( $file_path ) ) {
			$file_time = $filesystem->mtime( $file_path );
			if ( $file_time ) {
				return AMBISCALE_LLMS_FRIENDLY_VERSION . '.' . $file_time;
			}
		}

		// Fallback to plugin version.
		return AMBISCALE_LLMS_FRIENDLY_VERSION;
	}

	/**
	 * Get asset version from manifest file.
	 *
	 * Reads the asset-manifest.json file generated by webpack to get
	 * the correct versioned asset filename.
	 *
	 * @param string $asset_path Relative path to the asset file from plugin directory.
	 * @return string|false The versioned asset filename or false if not found.
	 */
	private static function get_manifest_version( string $asset_path ) {
		// Load manifest once and cache it.
		if ( null === self::$manifest ) {
			self::$manifest = self::load_manifest();
		}

		// Clean the asset path for manifest lookup.
		$clean_path = ltrim( $asset_path, '/' );
		
		// Check if we have this asset in the manifest.
		if ( isset( self::$manifest[ $clean_path ] ) ) {
			// Extract a hash or timestamp from the filename for versioning.
			$versioned_file = self::$manifest[ $clean_path ];
			$hash           = self::extract_hash_from_filename( $versioned_file );
			return $hash ? AMBISCALE_LLMS_FRIENDLY_VERSION . '.' . $hash : AMBISCALE_LLMS_FRIENDLY_VERSION;
		}

		return false;
	}

	/**
	 * Load the asset manifest file.
	 *
	 * @return array The manifest data or empty array if not found.
	 */
	private static function load_manifest(): array {
		$filesystem = self::get_filesystem();
		if ( ! $filesystem ) {
			return [];
		}

		$manifest_path = AMBISCALE_LLMS_FRIENDLY_DIR . 'dist/asset-manifest.json';
		if ( $filesystem->exists( $manifest_path ) ) {
			$manifest_content = $filesystem->get_contents( $manifest_path );
			$manifest_data    = json_decode( $manifest_content, true );
			return is_array( $manifest_data ) ? $manifest_data : [];
		}

		return [];
	}

	/**
	 * Extract hash from filename for versioning.
	 *
	 * @param string $filename The filename to extract hash from.
	 * @return string|false The extracted hash or false if none found.
	 */
	private static function extract_hash_from_filename( string $filename ) {
		// Look for hash patterns in filename (8+ characters of hex).
		if ( preg_match( '/\.([a-f0-9]{8,})\./i', $filename, $matches ) ) {
			return $matches[1];
		}

		// Fallback to file modification time of the versioned file.
		$filesystem = self::get_filesystem();
		if ( ! $filesystem ) {
			return false;
		}

		$file_path = AMBISCALE_LLMS_FRIENDLY_DIR . 'dist/' . $filename;
		if ( $filesystem->exists( $file_path ) ) {
			$file_time = $filesystem->mtime( $file_path );
			return $file_time ? (string) $file_time : false;
		}

		return false;
	}

	/**
	 * Get the current build hash.
	 *
	 * This can be used for cache-busting in other contexts.
	 *
	 * @return string The build hash or plugin version.
	 */
	public static function get_build_hash(): string {
		static $build_hash = null;

		if ( null === $build_hash ) {
			$filesystem = self::get_filesystem();
			if ( ! $filesystem ) {
				$build_hash = AMBISCALE_LLMS_FRIENDLY_VERSION;
				return $build_hash;
			}

			$manifest_path = AMBISCALE_LLMS_FRIENDLY_DIR . 'dist/asset-manifest.json';
			if ( $filesystem->exists( $manifest_path ) ) {
				$file_time  = $filesystem->mtime( $manifest_path );
				$build_hash = $file_time ? AMBISCALE_LLMS_FRIENDLY_VERSION . '.' . $file_time : AMBISCALE_LLMS_FRIENDLY_VERSION;
			} else {
				$build_hash = AMBISCALE_LLMS_FRIENDLY_VERSION;
			}
		}

		return $build_hash;
	}

	/**
	 * Enqueue a script with proper versioning.
	 *
	 * Helper method for future JavaScript file enqueuing with cache-busting.
	 *
	 * @param string $handle The script handle.
	 * @param string $asset_path Relative path to the JavaScript file from plugin directory.
	 * @param array  $dependencies Array of script dependencies.
	 * @param bool   $in_footer Whether to enqueue the script in the footer.
	 */
	public static function enqueue_script( string $handle, string $asset_path, array $dependencies = [], bool $in_footer = true ): void {
		wp_enqueue_script(
			$handle,
			AMBISCALE_LLMS_FRIENDLY_URL . '/' . ltrim( $asset_path, '/' ),
			$dependencies,
			self::get_asset_version( $asset_path ),
			$in_footer
		);
	}

	/**
	 * Enqueue a stylesheet with proper versioning.
	 *
	 * Helper method for future CSS file enqueuing with cache-busting.
	 *
	 * @param string $handle The stylesheet handle.
	 * @param string $asset_path Relative path to the CSS file from plugin directory.
	 * @param array  $dependencies Array of stylesheet dependencies.
	 * @param string $media The media for which this stylesheet is defined.
	 */
	public static function enqueue_style( string $handle, string $asset_path, array $dependencies = [], string $media = 'all' ): void {
		wp_enqueue_style(
			$handle,
			AMBISCALE_LLMS_FRIENDLY_URL . '/' . ltrim( $asset_path, '/' ),
			$dependencies,
			self::get_asset_version( $asset_path ),
			$media
		);
	}

	/**
	 * Reads the contents of the SVG file from the assets/img directory.
	 *
	 * @param string $name The name of the SVG file without the extension.
	 *
	 * @return string The contents of the SVG file.
	 */
	public static function get_svg( string $name ): string {
		// Check cache first.
		if ( isset( self::$svg_cache[ $name ] ) ) {
			return self::$svg_cache[ $name ];
		}

		$filesystem = self::get_filesystem();
		if ( ! $filesystem ) {
			self::$svg_cache[ $name ] = _x( 'Ambiscale', 'company name fallback', 'ambiscale-llms-friendly' );
			return self::$svg_cache[ $name ];
		}
		
		$filename = trailingslashit( AMBISCALE_LLMS_FRIENDLY_DIR ) . 'assets/img/' . sanitize_file_name( $name ) . '.svg';
		if ( $filesystem->exists( $filename ) ) {
			$svg_args = [
				'svg'    => [
					'xmlns'       => true,
					'width'       => true,
					'height'      => true,
					'viewbox'     => true,
					'viewBox'     => true, // SVG is case-sensitive.
					'class'       => true,
					'id'          => true,
					'aria-hidden' => true,
				],
				'path'   => [
					'fill'      => true,
					'd'         => true,
					'class'     => true,
					'id'        => true,
					'stroke'    => true,
					'transform' => true,
				],
				'g'      => [
					'fill'      => true,
					'class'     => true,
					'id'        => true,
					'transform' => true,
				],
				'circle' => [
					'cx'    => true,
					'cy'    => true,
					'r'     => true,
					'fill'  => true,
					'class' => true,
				],
				'rect'   => [
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'fill'   => true,
					'class'  => true,
				],
			];

			$svg_content = $filesystem->get_contents( $filename );
			$result      = wp_kses( $svg_content, $svg_args );

			// Cache the result.
			self::$svg_cache[ $name ] = $result;
			return $result;
		}

		// Cache the fallback too.
		self::$svg_cache[ $name ] = _x( 'Ambiscale', 'company name fallback', 'ambiscale-llms-friendly' );
		return self::$svg_cache[ $name ];
	}
}
