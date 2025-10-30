<?php
/**
 * Metabox.php
 *
 * @package Ambiscale\LlmsFriendly\Admin
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Admin;

use WP_Post;
use Ambiscale\LlmsFriendly\Config\SettingsKeys;
use Ambiscale\LlmsFriendly\Core\Security;
use Ambiscale\LlmsFriendly\Services\PostCollector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Metabox Class
 *
 * Metabox for Overriding LLMS Description
 *
 * This class is responsible for managing a custom metabox that allows users to override the
 * default LLMS description with a custom excerpt. It registers the metabox for supported post types,
 * renders the input field, and handles saving the custom description to the post meta.
 *
 * The metabox is displayed in the "side" context of the post edit screen and provides an interface
 * for entering a short description that will replace the excerpt in LLMS.txt.
 */
class Metabox {
	/**
	 * Registers metabox and saves data to the post meta.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', [ __CLASS__, 'register' ] );
		add_action( 'save_post', [ __CLASS__, 'save_data' ] );
	}

	/**
	 * Registers metabox for all supported post types.
	 *
	 * You can define supported post types in the `$post_types` variable.
	 * The metabox is registered with high priority, so it should be displayed
	 * as the first field in the "normal" context.
	 *
	 * @see https://developer.wordpress.org/reference/functions/add_meta_box/
	 * @return void
	 */
	public static function register(): void {
		$post_types = PostCollector::get_enabled_post_types();

		foreach ( $post_types as $pt ) {
			add_meta_box(
				SettingsKeys::METABOX_ID,
				SettingsKeys::PLUGIN_NAME,
				[ __CLASS__, 'render' ],
				$pt,
				'side',
				'high',
			);
		}
	}

	/**
	 * Render the metabox field.
	 *
	 * @param \WP_Post $post Post object.
	 * @return void
	 */
	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'ambiscale_llms_friendly_nonce_metabox', 'ambiscale_llms_friendly_nonce_metabox_field' );

		$options                  = get_option( SettingsKeys::MAIN_SETTINGS_OPTIONS, [] );
		$custom_excerpt           = get_post_meta( $post->ID, SettingsKeys::METABOX_CUSTOM_EXCERPT, true );
		$individual_markdown_file = get_post_meta( $post->ID, SettingsKeys::METABOX_INDIVIDUAL_MARKDOWN_FILE, true );
		?>
		<div class="ambiscale-llms-friendly-metabox">
			<div class="ambiscale-llms-friendly-metabox__group">
				<label for="<?php echo esc_attr( SettingsKeys::METABOX_CUSTOM_EXCERPT ); ?>">
					<?php esc_html_e( 'LLMs post excerpt', 'ambiscale-llms-friendly' ); ?>
				</label>
				<p class="ambiscale-llms-friendly-metabox__description">
					<?php esc_html_e( 'Replaces default post excerpt in llms.txt file. Leave it empty to use default excerpt.', 'ambiscale-llms-friendly' ); ?>
				</p>
				<textarea
					id="<?php echo esc_attr( SettingsKeys::METABOX_CUSTOM_EXCERPT ); ?>"
					name="<?php echo esc_attr( SettingsKeys::METABOX_CUSTOM_EXCERPT ); ?>"
					style="width: 100%; height: 100px;"
				><?php echo esc_textarea( $custom_excerpt ); ?></textarea>
			</div>

			<div class="ambiscale-llms-friendly-metabox__group">
				<input type="hidden" name="<?php echo esc_attr( SettingsKeys::METABOX_INDIVIDUAL_MARKDOWN_FILE ); ?>" value="0">
				<label for="<?php echo esc_attr( SettingsKeys::METABOX_INDIVIDUAL_MARKDOWN_FILE ); ?>">
					<input
						type="checkbox"
						id="<?php echo esc_attr( SettingsKeys::METABOX_INDIVIDUAL_MARKDOWN_FILE ); ?>"
						name="<?php echo esc_attr( SettingsKeys::METABOX_INDIVIDUAL_MARKDOWN_FILE ); ?>"
						value="1"
						<?php checked( $individual_markdown_file ); ?>
					>
					<?php esc_html_e( 'Individual markdown file', 'ambiscale-llms-friendly' ); ?>
				</label>
				<p class="ambiscale-llms-friendly-metabox__description">
					<?php esc_html_e( 'If you have static markdown files generation turned off, but want to use a markdown file for this page individually.', 'ambiscale-llms-friendly' ); ?>
				</p>
				<?php
				if ( ! empty( $options[ SettingsKeys::EXPORT_STATIC_POST_CONTENT ] ) ) {
					?>
					<div class="components-notice is-notice is-warning">
						<p><?php esc_html_e( 'Turn off static markdown file generation in plugin settings for this feature to work.', 'ambiscale-llms-friendly' ); ?></p>
					</div>
					<?php
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Save post settings.
	 *
	 * This function checks security nonce and user permissions to edit the post,
	 * and saves post settings placed in metabox.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function save_data( int $post_id ): void {
		// Check if this is an autosave or if the function is called incorrectly.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Additional security checks.
		if ( ! Security::can_edit_posts( $post_id ) ) {
			Security::log_security_event( 'Unauthorized metabox save attempt', [
				'action'  => 'save_metabox',
				'post_id' => $post_id,
			] );
			return;
		}

		// Verify nonce for security (only if nonce field is present).
		$nonce = filter_input( INPUT_POST, 'ambiscale_llms_friendly_nonce_metabox_field', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		
		// If nonce field is not present, this is likely a REST API save (Gutenberg), so skip metabox processing.
		if ( ! isset( $_POST['ambiscale_llms_friendly_nonce_metabox_field'] ) ) {
			return;
		}
		
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'ambiscale_llms_friendly_nonce_metabox' ) ) {
			Security::log_security_event( 'Invalid nonce in metabox save', [
				'action'  => 'save_metabox',
				'post_id' => $post_id,
			] );
			return;
		}

		// Save data if available.
		$custom_description = filter_input( INPUT_POST, SettingsKeys::METABOX_CUSTOM_EXCERPT, FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$value              = Security::sanitize_textarea( $custom_description ? $custom_description : '' );
		update_post_meta( $post_id, SettingsKeys::METABOX_CUSTOM_EXCERPT, $value );

		$individual_markdown_file = filter_input( INPUT_POST, SettingsKeys::METABOX_INDIVIDUAL_MARKDOWN_FILE, FILTER_VALIDATE_BOOLEAN );
		$individual_markdown_file = Security::sanitize_checkbox( $individual_markdown_file );
		update_post_meta( $post_id, SettingsKeys::METABOX_INDIVIDUAL_MARKDOWN_FILE, $individual_markdown_file );

		Security::log_security_event( 'Metabox data saved successfully', [
			'action'  => 'save_metabox',
			'post_id' => $post_id,
		] );
	}
}
