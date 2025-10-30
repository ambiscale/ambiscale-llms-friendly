<?php
/**
 * PostCollector.php
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

use Ambiscale\LlmsFriendly\Config\SettingsKeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post Collector Class
 *
 * Helpers for getting posts and post types.
 */
class PostCollector {

	/**
	 * Gets all public post types.
	 *
	 * @return array List of post type objects.
	 */
	public static function get_all_post_types(): array {
		return get_post_types( [ 'public' => true ], 'objects' );
	}

	/**
	 * Retrieve all enabled post types slugs from the settings.
	 *
	 * @return array List of enabled post type slugs. No objects.
	 */
	public static function get_enabled_post_types(): array {
		$options            = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$post_types         = self::get_all_post_types();
		$enabled_post_types = [];

		foreach ( $post_types as $slug => $post_type_object ) {
			$option_key = sprintf( SettingsKeys::PT_ENABLED, $slug );
			if ( ! empty( $options[ $option_key ] ) ) {
				$enabled_post_types[] = $slug;
			}
		}

		return $enabled_post_types;
	}



	/**
	 * Retrieve posts list of given args.
	 *
	 * @param array<string> $args Optional. Additional arguments to pass to WP_Query.
	 * @return array<string> Array of post objects.
	 */
	public static function get_posts( array $args = [] ): array {
		$defaults = [
			'post_status'    => 'publish',
			'posts_per_page' => -1,
		];

		$query_args = wp_parse_args( $args, $defaults );

		$query = new \WP_Query( $query_args );

		return $query->posts;
	}
}
