<?php
/**
 * YoastIntegration.php
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

use Ambiscale\LlmsFriendly\Services\FilesystemService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yoast SEO Integration Class
 *
 *  This class handles integration with Yoast SEO plugin sitemap.
 */
class YoastIntegration {

	/**
	 * LLMS default file name
	 *
	 * @var string
	 */
	private static $llms_filename = 'llms.txt';

	/**
	 * LLMS extended file name
	 *
	 * @var string
	 */
	private static $llms_full_filename = 'llms-full.txt';

	/**
	 * Initialize all needed hooks to handle Yoast SEO sitemap.
	 *
	 * @return void
	 */
	public static function hooks(): void {

		add_action( 'init', [ __CLASS__, 'sitemap_rewrite_rules' ], 5 );
		add_filter( 'wpseo_sitemap_index', [ __CLASS__, 'sitemap_index' ] );
		add_action( 'template_redirect', [ __CLASS__, 'sitemap_template_generator' ] );
		add_filter( 'wpseo_sitemap_llms_content', [ __CLASS__, 'sitemap_generator' ] );
		add_action( 'ambiscale_llms_friendly_clear_seo_caches', [ __CLASS__, 'sitemap_clear_cache' ] );
		add_filter( 'query_vars', [ __CLASS__, 'sitemap_query_vars' ] );
	}

	/**
	 * Declare LLMS rewrite rules for Yoast SEO sitemap.
	 *
	 * @return void
	 */
	public static function sitemap_rewrite_rules(): void {
		global $wp_rewrite;
		$existing_rules = $wp_rewrite->wp_rewrite_rules();
		if ( ! isset( $existing_rules['^llms-sitemap\.xml$'] ) ) {
			add_rewrite_rule( '^llms-sitemap\.xml$', 'index.php?sitemap=ambiscale_llms', 'top' );
		}
	}

	/**
	 * Add LLMS sitemap index to Yoast SEO sitemap main index if main LLMS txt file exists.
	 *
	 * @param string $sitemap The current sitemap content.
	 * @return string Modified sitemap content with LLMS entries added if applicable.
	 */
	public static function sitemap_index( $sitemap ): string {

		$llms_filepath = FilesystemService::get_llms_file_path( self::$llms_filename );
		if ( file_exists( $llms_filepath ) ) {
			$index_entry  = "\n<sitemap>";
			$index_entry .= "\n\t<loc>" . esc_url( home_url( 'llms-sitemap.xml' ) ) . '</loc>';
			$index_entry .= "\n\t<lastmod>" . esc_xml( gmdate( 'c', filemtime( $llms_filepath ) ) ) . '</lastmod>';
			$index_entry .= "\n</sitemap>\n";

			$sitemap = $sitemap . $index_entry;
		}
		return $sitemap;
	}

	/**
	 * Generate sitemap for LLMS if requested.
	 *
	 * @return void
	 */
	public static function sitemap_template_generator() {
		$sitemap = get_query_var( 'sitemap' );
		if ( $sitemap === 'ambiscale_llms' ) {
			status_header( 200 );
			header( 'Content-Type: application/xml; charset=utf-8' );
			// XML content is properly escaped within sitemap_generator() method using esc_url() and esc_xml().
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML content pre-escaped with esc_url() and esc_xml()
			echo self::sitemap_generator();
			exit;
		}
	}

	/**
	 * Generate Yoast SEO sitemap entries for the LLMS files.
	 *
	 * @return string
	 */
	public static function sitemap_generator(): string {

		$xsl_url = esc_url( home_url( 'main-sitemap.xsl' ) );

		$llms_filepath = FilesystemService::get_llms_file_path( self::$llms_filename );
		if ( file_exists( $llms_filepath ) ) {
			$llms_url        = esc_url( home_url( self::$llms_filename ) );
			$llms_lastmod    = esc_xml( gmdate( 'c', filemtime( $llms_filepath ) ) );
			$llms_changefreq = esc_xml( 'daily' );
			$llms_priority   = esc_xml( '0.8' );
			$llms_xml_entry  = "
		<url>
			<loc>{$llms_url}</loc>
			<lastmod>{$llms_lastmod}</lastmod>
			<changefreq>{$llms_changefreq}</changefreq>
			<priority>{$llms_priority}</priority>
		</url>
			";
		} else {
			$llms_xml_entry = '';
		}

		$llms_full_filepath = FilesystemService::get_llms_file_path( self::$llms_full_filename );
		if ( file_exists( $llms_full_filepath ) ) {

			$llms_full_url        = esc_url( home_url( self::$llms_full_filename ) );
			$llms_full_lastmod    = esc_xml( gmdate( 'c', filemtime( $llms_full_filepath ) ) );
			$llms_full_changefreq = esc_xml( 'daily' );
			$llms_full_priority   = esc_xml( '0.8' );
			$llms_full_entry      = "
		<url>
			<loc>{$llms_full_url}</loc>
			<lastmod>{$llms_full_lastmod}</lastmod>
			<changefreq>{$llms_full_changefreq}</changefreq>
			<priority>{$llms_full_priority}</priority>
		</url>
			";
		} else {
			$llms_full_entry = '';
		}

		$xml_content  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml_content .= '<?xml-stylesheet type="text/xsl" href="' . $xsl_url . '"?>' . "\n";
		$xml_content .= '<urlset xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd">' . "\n";
		$xml_content .= "\t" . $llms_xml_entry . "\n";
		$xml_content .= "\t" . $llms_full_entry . "\n";
		$xml_content .= '</urlset>';

		return $xml_content;
	}

	/**
	 * Clear Yoast SEO sitemap cache.
	 * 
	 * Note: 'wpseo_cache_clear_sitemap' is a Yoast SEO plugin hook, not our plugin's hook.
	 * This is the correct way to integrate with and trigger Yoast SEO functionality.
	 *
	 * @return void
	 */
	public static function sitemap_clear_cache(): void {
		do_action( 'wpseo_cache_clear_sitemap' );
	}

	/**
	 * Add Yoast SEO sitemap to query vars.
	 *
	 * @param array $vars Query variables array.
	 * @return array
	 */
	public static function sitemap_query_vars( $vars ): array {
		$vars[] = 'sitemap';
		return $vars;
	}
}
