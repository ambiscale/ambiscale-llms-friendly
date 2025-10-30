<?php
/**
 * MdFormatService.php
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

use WP_Post;
use Ambiscale\LlmsFriendly\Services\PostCollector;
use Ambiscale\LlmsFriendly\Services\MarkdownParser;
use Ambiscale\LlmsFriendly\Services\DatabaseService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MdFormatService Class
 *
 * This class handles serving raw HTML content for ?format=md requests and blocking known search engine bots.
 */
class MdFormatService {

	/**
	 * Initialize the service by hooking into template_redirect
	 */
	public static function init(): void {
		add_action( 'template_redirect', [ __CLASS__, 'serve_md_content' ] );
	}

	/**
	 * Check if ?format=md is requested and serve raw HTML if conditions are met.
	 */
	public static function serve_md_content(): void {
		global $post;
		$enabled_post_types = PostCollector::get_enabled_post_types();

		// Return if it's no post.
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		// Only proceed on enabled post types.
		if ( ! is_singular() || ! in_array( get_post_type( $post ), $enabled_post_types, true ) ) {
			return;
		}

		// If no `format=md` query param, do nothing (public API parameter, read-only).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['format'] ) || 'md' !== sanitize_key( $_GET['format'] ) ) {
			return;
		}

		// Detect and block known search engine bots.
		if ( self::is_search_engine_bot() ) {
			wp_die(
				esc_html__( 'This content is not available for search engine bots.', 'ambiscale-llms-friendly' ),
				esc_html__( 'Access Denied', 'ambiscale-llms-friendly' ),
				[ 'response' => 403 ]
			);
		}

		// First try to get pre-computed markdown content from synced database.
		$markdown = self::get_synced_markdown_content( $post->ID );
		
		if ( empty( $markdown ) ) {
			// Fallback to generating markdown on-the-fly if not found in database.
			$content  = sprintf( '<h1>%s</h1>', esc_html( get_the_title( $post->ID ) ) );
			$content .= $post->post_content;
			$markdown = MarkdownParser::parse_html( $content );
		} else {
			// Add title to synced content (title is not stored in database).
			// Title is sanitized for markdown text output (plain text context).
			$sanitized_title = sanitize_text_field( get_the_title( $post->ID ) );
			$markdown = sprintf( "# %s\n\n%s", $sanitized_title, $markdown );
		}

		// Set appropriate headers for markdown text response.
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		nocache_headers();

		// Serve the Markdown content as plain text response - no HTML escaping needed for text/plain.
		// Content is pre-sanitized by MarkdownParser::parse_html() and database storage.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text API response with text/plain Content-Type
		echo $markdown;
		exit;
	}

	/**
	 * Retrieve pre-computed markdown content from synced database.
	 *
	 * @param int $post_id The ID of the post.
	 * @return string The synced markdown content or empty string if not found.
	 */
	private static function get_synced_markdown_content( int $post_id ): string {
		global $wpdb;

		$table = DatabaseService::get_posts_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for synced content
		$synced_content = $wpdb->get_var( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT post_content FROM $table WHERE post_id = %d",
			$post_id
		) );

		return ! empty( $synced_content ) ? trim( $synced_content ) : '';
	}

	/**
	 * Basic user-agent check for known search engine bots.
	 * Adapt or extend the list to suit your needs.
	 *
	 * @return bool True if we detect a known search-engine bot, else false
	 */
	private static function is_search_engine_bot(): bool {
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return false;
		}

		$user_agent      = filter_input( INPUT_SERVER, 'HTTP_USER_AGENT', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$possible_agents = [
			'googlebot',
			'google-structured-data-testing-tool',
			'adsbot-google',
			'mediapartners-google',
			'bingbot',
			'msnbot',
			'slurp',
			'yandex',
			'baiduspider',
			'duckduckbot',
			'facebookexternalhit',
			'facebot',
			'applebot',
			'linkedinbot',
			'embedly',
			'rogerbot',
			'blexbot',
		];

		foreach ( $possible_agents as $agent ) {
			if ( strpos( $user_agent, $agent ) !== false ) {
				return true;
			}
		}
		return false;
	}
}
