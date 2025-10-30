<?php
/**
 * FieldFactory.php
 *
 * @package Ambiscale\LlmsFriendly\Admin
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly\Admin;

use Ambiscale\LlmsFriendly\Config\SettingsKeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FieldFactory Class
 *
 * Provides static methods to render various fields in a settings form.
 */
class FieldFactory {

	/**
	 * Renders a text field.
	 *
	 * @param string $key         The option key.
	 * @param array  $options     The array of current option values.
	 * @param string $description Optional description displayed below the field.
	 * @param string $placeholder Optional placeholder text for the field.
	 * @param string $initial_value Optional initial value.
	 * @param bool   $required    Optional flag indicating if the field is required.
	 */
	public static function add_text_field(
		string $key,
		array $options,
		string $description = '',
		string $placeholder = '',
		string $initial_value = '',
		bool $required = false
	): void {
		$value            = $options[ $key ] ?? $initial_value;
		$name             = esc_attr( SettingsKeys::MAIN_SETTINGS_OPTIONS ) . '[' . esc_attr( $key ) . ']';
		$placeholder_attr = ! empty( $placeholder ) ? 'placeholder="' . esc_attr( $placeholder ) . '"' : '';
		$required_attr    = true === $required ? 'required' : '';
		printf(
			'<input type="text" name="%s" value="%s" %s %s>',
			esc_attr( $name ),
			esc_attr( $value ),
			$placeholder_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped in construction
			$required_attr // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string 'required' or empty
		);
		if ( $description ) {
			echo '<p class="description">' . wp_kses_post( $description ) . '</p>';
		}
	}

	/**
	 * Renders a number field.
	 *
	 * @param string $key           The option key.
	 * @param array  $options       The array of current option values.
	 * @param string $description   Optional description displayed below the field.
	 * @param string $placeholder   Optional placeholder text for the field.
	 * @param int    $initial_value Optional initial value.
	 * @param int    $min           Optional minimum value.
	 * @param int    $max           Optional maximum value.
	 * @param int    $step          Optional step value.
	 * @param bool   $required      Optional flag indicating if the field is required.
	 */
	public static function add_number_field(
		string $key,
		array $options,
		string $description = '',
		string $placeholder = '',
		int $initial_value = 0,
		int $min = 1,
		int $max = 9999,
		int $step = 1,
		bool $required = false
	): void {
		$value            = $options[ $key ] ?? $initial_value;
		$name             = esc_attr( SettingsKeys::MAIN_SETTINGS_OPTIONS ) . '[' . esc_attr( $key ) . ']';
		$placeholder_attr = ! empty( $placeholder ) ? 'placeholder="' . esc_attr( $placeholder ) . '"' : '';
		$required_attr    = true === $required ? 'required' : '';
		printf(
			'<input type="number" name="%s" value="%s" min="%s" max="%s" step="%s" %s %s>',
			esc_attr( $name ),
			esc_attr( $value ),
			esc_attr( $min ),
			esc_attr( $max ),
			esc_attr( $step ),
			$placeholder_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped in construction
			$required_attr // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string 'required' or empty
		);
		if ( $description ) {
			echo '<p class="description">' . wp_kses_post( $description ) . '</p>';
		}
	}

	/**
	 * Renders a radio field with multiple choices.
	 *
	 * @param string $key         The option key.
	 * @param array  $options     The array of current option values.
	 * @param array  $choices     An array of 'value' => 'display' pairs.
	 * @param string $description Optional description displayed below the field.
	 * @param bool   $required    Optional flag indicating if the field is required.
	 */
	public static function add_radio_field(
		string $key,
		array $options,
		array $choices,
		string $description = '',
		bool $required = false
	): void {
		$selected_val  = $options[ $key ] ?? array_key_first( $choices );
		$last_key      = array_key_last( $choices );
		$name          = esc_attr( SettingsKeys::MAIN_SETTINGS_OPTIONS ) . '[' . esc_attr( $key ) . ']';
		$required_attr = true === $required ? 'required' : '';

		foreach ( $choices as $value => $display ) {
			printf(
				'<label class="label-radio">
					<input type="radio" name="%s" value="%s" %s %s> %s
				</label>',
				esc_attr( $name ),
				esc_attr( $value ),
				checked( $selected_val, $value, false ),
				esc_attr( $required_attr ),
				esc_html( $display )
			);
			if ( $value !== $last_key ) {
				echo '<br>';
			}
		}
		if ( $description ) {
			echo '<p class="description">' . wp_kses_post( $description ) . '</p>';
		}
	}

	/**
	 * Renders a textarea field.
	 *
	 * @param string $key         The option key.
	 * @param array  $options     The array of current option values.
	 * @param string $description Optional description displayed below the field.
	 * @param string $placeholder Optional placeholder text for the field.
	 * @param string $initial_value Optional initial value.
	 * @param bool   $required    Optional flag indicating if the field is required.
	 */
	public static function add_textarea_field(
		string $key,
		array $options,
		string $description = '',
		string $placeholder = '',
		string $initial_value = '',
		bool $required = false
	): void {

		$name             = esc_attr( SettingsKeys::MAIN_SETTINGS_OPTIONS ) . '[' . esc_attr( $key ) . ']';
		$value            = $options[ $key ] ?? $initial_value;
		$placeholder_attr = ! empty( $placeholder ) ? 'placeholder="' . esc_attr( $placeholder ) . '"' : '';
		$required_attr    = true === $required ? 'required' : '';
		printf(
			'<textarea name="%s" rows="5" cols="50" %s %s >%s</textarea>',
			esc_attr( $name ),
			$placeholder_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped in construction
			$required_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static string 'required' or empty
			esc_textarea( $value ),
		);
		if ( $description ) {
			echo '<p class="description">' . wp_kses_post( $description ) . '</p>';
		}
	}

	/**
	 * Renders a checkbox field.
	 *
	 * @param string $key           The option key.
	 * @param array  $options       The array of current option values.
	 * @param string $description   Optional description displayed below the field.
	 * @param bool   $initial_value Optional initial value.
	 */
	public static function add_checkbox_field(
		string $key,
		array $options,
		string $description = '',
		bool $initial_value = false
	): void {
		$is_checked = isset( $options[ $key ] ) ? ! empty( $options[ $key ] ) : $initial_value;
		?>
		<input type="hidden" name=<?php echo '"' . esc_attr( SettingsKeys::MAIN_SETTINGS_OPTIONS ) . '[' . esc_attr( $key ) . ']"'; ?> value="0" />
		<label>
			<input type="checkbox"
				name=<?php echo '"' . esc_attr( SettingsKeys::MAIN_SETTINGS_OPTIONS ) . '[' . esc_attr( $key ) . ']"'; ?>
				value="1"
				<?php checked( $is_checked, true ); ?> />
		</label>
		<?php
		if ( $description ) {
			echo '<p class="description">' . wp_kses_post( $description ) . '</p>';
		}
	}

	/**
	 * Renders a select (dropdown) field.
	 *
	 * @param string $key           The option key.
	 * @param array  $options       The array of current option values.
	 * @param array  $choices       An array of 'value' => 'label' pairs for the dropdown.
	 * @param string $description   Optional description displayed below the field.
	 * @param bool   $multiple      Optional flag to allow multiple selections.
	 * @param bool   $required      Optional flag indicating if the field is required.
	 * @param string $initial_value Optional initial value (or comma-separated values if multiple).
	 */
	public static function add_select_field(
		string $key,
		array $options,
		array $choices,
		string $description = '',
		bool $multiple = false,
		bool $required = false,
		string $initial_value = ''
	): void {
		$value = $options[ $key ] ?? $initial_value;

		// Handle multiple selections.
		$name_attr     = esc_attr( SettingsKeys::MAIN_SETTINGS_OPTIONS ) . '[' . esc_attr( $key ) . ']';
		$multiple_attr = '';
		if ( $multiple ) {
			$name_attr    .= '[]';
			$multiple_attr = ' multiple';
			// If $value is a string (from $initial_value), convert it to an array by comma separation.
			if ( is_string( $value ) ) {
				$value = array_filter( array_map( 'trim', explode( ',', $value ) ) );
			}
		}
		?>
		<select
			name="<?php echo esc_attr( $name_attr ); ?>"
			id="<?php echo esc_attr( $key ); ?>"
			<?php echo esc_attr( $multiple_attr ); ?>
			<?php echo $required ? ' required' : ''; ?>
		>
			<?php
			foreach ( $choices as $choice_value => $choice_label ) {
				$is_selected = $multiple
					? ( is_array( $value ) && in_array( $choice_value, $value, true ) )
					: ( (string) $value === (string) $choice_value );
				?>
				<option value="<?php echo esc_attr( $choice_value ); ?>"
					<?php selected( $is_selected, true ); ?>
				>
					<?php echo esc_html( $choice_label ); ?>
				</option>
				<?php
			}
			?>
		</select>
		<?php
		if ( $description ) {
			echo '<p class="description">' . wp_kses_post( $description ) . '</p>';
		}
	}
}
