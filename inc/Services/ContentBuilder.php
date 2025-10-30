<?php
/**
 * ContentBuilder Class
 *
 * Content Builder allows you to generate the content for the llms.txt and other
 * text files valuable for LLMs using only synced database data.
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Ambiscale\LlmsFriendly\Services\FilesystemService;
use Ambiscale\LlmsFriendly\Services\DatabaseService;

/**
 * ContentBuilder Class
 *
 * Content Builder generates content for LLM files using only synced database data
 * for optimal performance and memory efficiency.
 */
class ContentBuilder {

	/**
	 * Cache for post data to avoid repeated database queries.
	 *
	 * @var array
	 */
	private static $post_data_cache = [];

	/**
	 * Generates the header section for the LLMS text file.
	 *
	 * This method generates a string containing the name, description and optional details of the site.
	 *
	 * @return string The generated header section.
	 *
	 * @see https://llmstxt.org/#format
	 */
	public static function get_header(): string {
		$options = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );

		$content = sprintf( "# %s\n\n", esc_html( $options[ SettingsKeys::SITE_NAME ] ?? get_bloginfo( 'name' ) ) );

		if ( ! empty( $options[ SettingsKeys::SITE_SUMMARY ] ) ) {
			$content .= sprintf( "> %s\n\n", esc_html( $options[ SettingsKeys::SITE_SUMMARY ] ) );
		}

		if ( ! empty( $options[ SettingsKeys::SITE_DETAILS ] ) ) {
			$content .= sprintf( "%s\n\n", esc_html( $options[ SettingsKeys::SITE_DETAILS ] ) );
		}

		$content .= "---\n\n";

		return $content;
	}

	/**
	 * Generate footer section.
	 *
	 * Currently empty, but could hold references or disclaimers in the future.
	 *
	 * @return string
	 */
	public static function get_footer(): string {
		return '';
	}

	/**
	 * Get post data from synced database by post ID.
	 * This is the central method for fetching post data with caching.
	 *
	 * @param int $post_id The post ID to fetch data for.
	 * @return array|null Post data array or null if not found.
	 */
	public static function get_post_data( int $post_id ): ?array {
		// Check cache first.
		if ( isset( self::$post_data_cache[ $post_id ] ) ) {
			return self::$post_data_cache[ $post_id ];
		}

		global $wpdb;
		$posts_table = DatabaseService::get_posts_table();
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query with internal caching
		$post_data = $wpdb->get_row( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT post_id, post_type, post_title, post_content, post_excerpt, post_url, file_path FROM $posts_table WHERE post_id = %d",
			$post_id
		), ARRAY_A );

		// Cache the result (even if null).
		self::$post_data_cache[ $post_id ] = $post_data ? $post_data : null;

		return self::$post_data_cache[ $post_id ];
	}

	/**
	 * Get multiple posts data from synced database by post IDs.
	 * Efficient batch processing for multiple posts.
	 *
	 * @param array $post_ids Array of post IDs to fetch data for.
	 * @return array Array of post data indexed by post_id.
	 */
	public static function get_posts_data( array $post_ids ): array {
		if ( empty( $post_ids ) ) {
			return [];
		}

		// Check which IDs we already have cached.
		$uncached_ids = [];
		$results      = [];

		foreach ( $post_ids as $post_id ) {
			if ( isset( self::$post_data_cache[ $post_id ] ) ) {
				if ( self::$post_data_cache[ $post_id ] !== null ) {
					$results[ $post_id ] = self::$post_data_cache[ $post_id ];
				}
			} else {
				$uncached_ids[] = (int) $post_id;
			}
		}

		// Fetch uncached IDs in batch.
		if ( ! empty( $uncached_ids ) ) {
			global $wpdb;
			$posts_table     = DatabaseService::get_posts_table();
			$ids_placeholder = implode( ',', $uncached_ids );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch query with internal caching
			$batch_data = $wpdb->get_results( 
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT post_id, post_type, post_title, post_content, post_excerpt, post_url, file_path FROM $posts_table WHERE post_id IN ($ids_placeholder)",
				ARRAY_A 
			);

			// Cache and organize results.
			$fetched_ids = [];
			if ( $batch_data ) {
				foreach ( $batch_data as $post_data ) {
					$post_id                           = (int) $post_data['post_id'];
					self::$post_data_cache[ $post_id ] = $post_data;
					$results[ $post_id ]               = $post_data;
					$fetched_ids[]                     = $post_id;
				}
			}

			// Cache null results for IDs that weren't found.
			foreach ( $uncached_ids as $post_id ) {
				if ( ! in_array( $post_id, $fetched_ids ) ) {
					self::$post_data_cache[ $post_id ] = null;
				}
			}
		}

		return $results;
	}



	/**
	 * Builds a short Markdown list item for a post from synced database data.
	 * Used by the AJAX chunked file generation system.
	 *
	 * @param array $post_data The post data array from synced database.
	 *
	 * @return string The generated short Markdown representation of the post.
	 */
	public static function get_post_short_md_from_data( array $post_data ): string {
		$post_title = $post_data['post_title'];
		$post_url   = $post_data['post_url'];
		
		$options             = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$is_markdown_enabled = filter_var( $options[ SettingsKeys::EXPORT_STATIC_POST_CONTENT ], FILTER_VALIDATE_BOOLEAN );
		
		// Use markdown file URL only if global static export is enabled.
		if ( $is_markdown_enabled && ! empty( $post_data['file_path'] ) ) {
			$post_link_url = FilesystemService::get_export_url() . $post_data['file_path'];
		} else {
			$post_link_url = $post_url;
		}

		$content = sprintf(
			'- [%s](%s)',
			esc_html( $post_title ),
			esc_url( $post_link_url )
		);

		$post_description = trim( $post_data['post_excerpt'] ?? '' );
		if ( ! empty( $post_description ) ) {
			$content .= sprintf( ': %s', esc_html( $post_description ) );
		}

		$content .= "\n";

		return $content;
	}

	/**
	 * Generate a full Markdown representation of a post from synced database data.
	 * Used by the AJAX chunked file generation system.
	 *
	 * @param array $post_data The post data array from synced database.
	 * @param bool  $lower_headings Whether to lower the level of headings in the content.
	 * @return string The generated full Markdown representation of the post.
	 */
	public static function get_post_full_md_from_data( array $post_data, bool $lower_headings = false ): string {
		$post_title   = $post_data['post_title'];
		$post_content = $post_data['post_content'];
		
		// Add title to synced content.
		$parsed_md  = sprintf( "# %s\n\n%s", $post_title, $post_content );
		$parsed_md .= "\n\n";

		if ( $lower_headings ) {
			$parsed_md = self::lower_markdown_headings( $parsed_md );
		}

		return $parsed_md;
	}

	/**
	 * Generate a full Markdown representation of a post by post ID.
	 *
	 * @param int  $post_id The post ID.
	 * @param bool $lower_headings Whether to lower the level of headings in the content.
	 * @return string The generated full Markdown representation or empty string if not found.
	 */
	public static function get_post_full_md_by_id( int $post_id, bool $lower_headings = false ): string {
		$post_data = self::get_post_data( $post_id );
		if ( ! $post_data ) {
			return '';
		}

		return self::get_post_full_md_from_data( $post_data, $lower_headings );
	}

	/**
	 * Adjusts the level of Markdown headings in the provided content.
	 *
	 * This function increases the level of each Markdown heading in the content
	 * by 2, ensuring that the heading level does not exceed 6. It uses a regular
	 * expression to identify headings and modifies their level accordingly.
	 *
	 * @param string $content The Markdown content containing headings to adjust.
	 * @return string The content with modified heading levels.
	 */
	private static function lower_markdown_headings( string $content ): string {
		return preg_replace_callback(
			'/^(#{1,6})\s/m',
			function ( $matches ) {
				$current_level = strlen( $matches[1] );
				$new_level     = min( 6, $current_level + 2 );
				return str_repeat( '#', $new_level ) . ' ';
			},
			$content
		);
	}
}
