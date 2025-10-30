<?php
/**
 * Security.php
 *
 * @package Ambiscale\LlmsFriendly\Core
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Core;

use Ambiscale\LlmsFriendly\Config\SettingsKeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Security Class
 *
 * Handles security measures including headers, nonce verification, capability checks,
 * input validation, and output sanitization for the plugin.
 *
 * @package Ambiscale\LlmsFriendly\Core
 * @since   1.0.0
 */
class Security {

	/**
	 * Security nonce action name.
	 */
	public const NONCE_ACTION = 'ambiscale_llms_friendly_security';

	/**
	 * Security nonce field name.
	 */
	public const NONCE_FIELD = 'ambiscale_llms_friendly_nonce';

	/**
	 * Initialize security measures.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'add_security_headers' ] );
		add_action( 'admin_init', [ __CLASS__, 'add_admin_security_headers' ] );
		add_filter( 'wp_headers', [ __CLASS__, 'filter_wp_headers' ] );
	}

	/**
	 * Add security headers for frontend.
	 *
	 * @return void
	 */
	public static function add_security_headers(): void {
		if ( is_admin() ) {
			return;
		}

		// Content Security Policy for plugin-generated content.
		if ( self::is_plugin_content() ) {
			header( 'X-Content-Type-Options: nosniff' );
			header( 'X-Frame-Options: DENY' );
			header( 'X-XSS-Protection: 1; mode=block' );
			header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		}
	}

	/**
	 * Add security headers for admin area.
	 *
	 * @return void
	 */
	public static function add_admin_security_headers(): void {
		if ( ! is_admin() ) {
			return;
		}

		// Add security headers for admin pages.
		if ( self::is_plugin_admin_page() ) {
			header( 'X-Content-Type-Options: nosniff' );
			header( 'X-Frame-Options: SAMEORIGIN' );
			header( 'X-XSS-Protection: 1; mode=block' );
			header( 'Cache-Control: no-cache, no-store, must-revalidate' );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );
		}
	}

	/**
	 * Filter WordPress headers to add security headers.
	 *
	 * @param array $headers Existing headers.
	 * @return array Modified headers.
	 */
	public static function filter_wp_headers( array $headers ): array {
		if ( self::is_plugin_content() || self::is_plugin_admin_page() ) {
			$headers['X-Content-Type-Options'] = 'nosniff';
			$headers['X-XSS-Protection']       = '1; mode=block';
		}

		return $headers;
	}

	/**
	 * Check if current request is for plugin content.
	 *
	 * @return bool True if plugin content is being served.
	 */
	private static function is_plugin_content(): bool {
		global $wp;

		// Check for llms.txt or llms-full.txt requests.
		if ( isset( $wp->query_vars['ambiscale_llms_txt'] ) || isset( $wp->query_vars['ambiscale_llms_full_txt'] ) ) {
			return true;
		}

		// Check for format=md requests (public API parameter, read-only).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['format'] ) && 'md' === sanitize_text_field( wp_unslash( $_GET['format'] ) ) ) {
			return true;
		}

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

		// Check for post edit pages where metabox is shown.
		if ( 'post' === $current_screen->base && self::is_supported_post_type( $current_screen->post_type ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Check if post type is supported by the plugin.
	 *
	 * @param string $post_type Post type to check.
	 * @return bool True if supported.
	 */
	private static function is_supported_post_type( string $post_type ): bool {
		$options     = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$enabled_key = sprintf( SettingsKeys::PT_ENABLED, $post_type );
		
		return isset( $options[ $enabled_key ] ) && filter_var( $options[ $enabled_key ], FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Verify nonce for plugin actions.
	 *
	 * @param string $nonce_value Nonce value to verify.
	 * @param string $action Optional. Action name for verification.
	 * @return bool True if nonce is valid.
	 */
	public static function verify_nonce( string $nonce_value, string $action = self::NONCE_ACTION ): bool {
		return wp_verify_nonce( $nonce_value, $action ) !== false;
	}

	/**
	 * Create nonce for plugin actions.
	 *
	 * @param string $action Optional. Action name for nonce.
	 * @return string Nonce value.
	 */
	public static function create_nonce( string $action = self::NONCE_ACTION ): string {
		return wp_create_nonce( $action );
	}

	/**
	 * Get nonce field HTML.
	 *
	 * @param string $action Optional. Action name for nonce.
	 * @param string $name Optional. Field name for nonce.
	 * @param bool   $referer Optional. Whether to include referer field.
	 * @param bool   $should_echo Optional. Whether to echo or return.
	 * @return string Nonce field HTML.
	 */
	public static function get_nonce_field( string $action = self::NONCE_ACTION, string $name = self::NONCE_FIELD, bool $referer = true, bool $should_echo = true ): string {
		return wp_nonce_field( $action, $name, $referer, $should_echo );
	}

	/**
	 * Check if current user has required capability for plugin actions.
	 *
	 * @param string $capability Required capability.
	 * @return bool True if user has capability.
	 */
	public static function current_user_can( string $capability = 'manage_options' ): bool {
		return current_user_can( $capability );
	}

	/**
	 * Check if current user can manage plugin settings.
	 *
	 * @return bool True if user can manage settings.
	 */
	public static function can_manage_settings(): bool {
		return self::current_user_can( 'manage_options' );
	}

	/**
	 * Check if current user can edit posts (for metabox access).
	 *
	 * @param int|null $post_id Optional. Post ID to check.
	 * @return bool True if user can edit posts.
	 */
	public static function can_edit_posts( ?int $post_id = null ): bool {
		if ( $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		}

		return current_user_can( 'edit_posts' );
	}

	/**
	 * Sanitize text input.
	 *
	 * @param string $input Input text to sanitize.
	 * @return string Sanitized text.
	 */
	public static function sanitize_text( string $input ): string {
		return sanitize_text_field( trim( $input ) );
	}

	/**
	 * Sanitize textarea input.
	 *
	 * @param string $input Input text to sanitize.
	 * @return string Sanitized text.
	 */
	public static function sanitize_textarea( string $input ): string {
		return sanitize_textarea_field( trim( $input ) );
	}

	/**
	 * Sanitize HTML input with allowed tags.
	 *
	 * @param string $input Input HTML to sanitize.
	 * @return string Sanitized HTML.
	 */
	public static function sanitize_html( string $input ): string {
		$allowed_html = [
			'a'      => [
				'href'   => true,
				'title'  => true,
				'target' => true,
			],
			'br'     => [],
			'em'     => [],
			'strong' => [],
			'p'      => [],
			'ul'     => [],
			'ol'     => [],
			'li'     => [],
		];

		return wp_kses( $input, $allowed_html );
	}

	/**
	 * Validate and sanitize checkbox input.
	 *
	 * @param mixed $input Input value to validate.
	 * @return bool Sanitized boolean value.
	 */
	public static function sanitize_checkbox( $input ): bool {
		return filter_var( $input, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Validate and sanitize select option.
	 *
	 * @param string $input Input value to validate.
	 * @param array  $allowed_values Array of allowed values.
	 * @param string $fallback Default value if input is invalid.
	 * @return string Sanitized value.
	 */
	public static function sanitize_select( string $input, array $allowed_values, string $fallback = '' ): string {
		return in_array( $input, $allowed_values, true ) ? $input : $fallback;
	}

	/**
	 * Escape output for HTML context.
	 *
	 * @param string $text Text to escape.
	 * @return string Escaped text.
	 */
	public static function escape_html( string $text ): string {
		return esc_html( $text );
	}

	/**
	 * Escape output for HTML attribute context.
	 *
	 * @param string $text Text to escape.
	 * @return string Escaped text.
	 */
	public static function escape_attr( string $text ): string {
		return esc_attr( $text );
	}

	/**
	 * Escape output for URL context.
	 *
	 * @param string $url URL to escape.
	 * @return string Escaped URL.
	 */
	public static function escape_url( string $url ): string {
		return esc_url( $url );
	}

	/**
	 * Log security event.
	 *
	 * @param string $event Event description.
	 * @param array  $context Additional context data.
	 * @return void
	 */
	public static function log_security_event( string $event, array $context = [] ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$log_entry = [
				'timestamp' => current_time( 'mysql' ),
				'event'     => $event,
				'user_id'   => get_current_user_id(),
				'ip'        => self::get_client_ip(),
				'context'   => $context,
			];

			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'LLMS Friendly WP Security: ' . wp_json_encode( $log_entry ) );
		}
	}

	/**
	 * Get client IP address.
	 *
	 * @return string Client IP address.
	 */
	private static function get_client_ip(): string {
		$ip_headers = [
			'HTTP_CF_CONNECTING_IP',     // Cloudflare.
			'HTTP_CLIENT_IP',            // Proxy.
			'HTTP_X_FORWARDED_FOR',      // Load balancer/proxy.
			'HTTP_X_FORWARDED',          // Proxy.
			'HTTP_X_CLUSTER_CLIENT_IP',  // Cluster.
			'HTTP_FORWARDED_FOR',        // Proxy.
			'HTTP_FORWARDED',            // Proxy.
			'REMOTE_ADDR',               // Standard.
		];

		foreach ( $ip_headers as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
				// Handle comma-separated IPs (take first one).
				if ( strpos( $ip, ',' ) !== false ) {
					$ip = trim( explode( ',', $ip )[0] );
				}
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return $ip;
				}
			}
		}

		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
	}

	/**
	 * Rate limiting check for sensitive actions.
	 *
	 * @param string $action Action identifier.
	 * @param int    $limit Number of attempts allowed.
	 * @param int    $window Time window in seconds.
	 * @return bool True if action is allowed.
	 */
	public static function rate_limit_check( string $action, int $limit = 5, int $window = 300 ): bool {
		$transient_key = 'ambiscale_llms_friendly_rate_limit_' . md5( $action . self::get_client_ip() );
		$attempts      = get_transient( $transient_key );

		if ( false === $attempts ) {
			$attempts = 1;
		} else {
			++$attempts;
		}

		set_transient( $transient_key, $attempts, $window );

		if ( $attempts > $limit ) {
			self::log_security_event( 'Rate limit exceeded', [
				'action'   => $action,
				'attempts' => $attempts,
				'limit'    => $limit,
				'window'   => $window,
			] );
			return false;
		}

		return true;
	}
} 
