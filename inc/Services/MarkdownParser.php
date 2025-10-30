<?php
/**
 * MarkdownParser.php
 *
 * @package Ambiscale\LlmsFriendly\Services
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use League\HTMLToMarkdown\HtmlConverter;

/**
 * Markdown Parser Class
 *
 * Class for parsing HTML to Markdown
 */
class MarkdownParser {

	/**
	 * Parse HTML to Markdown
	 *
	 * @param string $html post content or HTML sample.
	 * @return string
	 */
	public static function parse_html( string $html ): string {

		$to_replace = [ '<br>', '<br />', '<br/>', '\r\n', '\r', '\n' ];
		$html       = str_replace( $to_replace, ' ', $html );

		$converter = new HtmlConverter(
			[
				'header_style' => 'atx',
				'strip_tags'   => true,
			]
		);
		$markdown  = $converter->convert( $html );

		return $markdown;
	}
}
