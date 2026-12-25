<?php
/**
 * Blocks of the plugin (blocks/<name>/block.json, rendered by render.php): the sign-up form, the
 * member profile and the list of members. One editor script shows them with the server's output.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

use AthleticsClubManager\Contracts\Registrable;

defined( 'ABSPATH' ) || exit;

final class Blocks implements Registrable {

	public const EDITOR_HANDLE = 'athletics-membership-race-calendar-editor';
	public const STYLE_HANDLE  = 'athletics-membership-race-calendar';

	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	public function register_blocks(): void {
		$dir = plugin_dir_path( ATHCLUB_FILE );
		$url = plugin_dir_url( ATHCLUB_FILE );

		wp_register_script(
			self::EDITOR_HANDLE,
			$url . 'public/js/editor.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-server-side-render', 'wp-i18n' ),
			(string) filemtime( $dir . 'public/js/editor.js' ),
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::EDITOR_HANDLE, 'athletics-membership-race-calendar', $dir . 'languages' );
		wp_register_style( self::STYLE_HANDLE, $url . 'public/css/club-members.css', array(), (string) filemtime( $dir . 'public/css/club-members.css' ) );

		foreach ( glob( $dir . 'blocks/*/block.json' ) ?: array() as $file ) {
			register_block_type( dirname( $file ) );
		}
	}

	/**
	 * A form field: label, input, hint and error, with the BEM classes of c-form.
	 *
	 * @param string               $key    Field key (name="acm[key]").
	 * @param array<string, mixed> $field  Field definition (Fields::profile()).
	 * @param string               $value  Current value.
	 * @param string               $error  Error message, if any.
	 * @param string               $prefix id prefix, unique per form.
	 */
	public static function field( string $key, array $field, string $value, string $error, string $prefix ): string {
		$id       = $prefix . '-' . $key;
		$required = ! empty( $field['required'] );
		$aria     = $error ? sprintf( ' aria-invalid="true" aria-describedby="%s-error"', esc_attr( $id ) ) : '';
		$req      = $required ? ' required' : '';
		$auto     = isset( $field['autocomplete'] ) ? sprintf( ' autocomplete="%s"', esc_attr( $field['autocomplete'] ) ) : '';
		$name     = sprintf( 'acm[%s]', esc_attr( $key ) );
		$classes  = 'c-form__field c-form__field--' . sanitize_html_class( $field['type'] ) . ( $error ? ' has-error' : '' );

		if ( 'checkbox' === $field['type'] ) {
			$html = sprintf(
				'<label class="c-form__check" for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s%4$s> <span>%5$s</span></label>',
				esc_attr( $id ),
				$name,
				checked( '1', $value, false ),
				$aria . $req,
				wp_kses_post( $field['label'] )
			);
		} else {
			$label = sprintf( '<label class="c-form__label" for="%s">%s%s</label>', esc_attr( $id ), esc_html( $field['label'] ), $required ? ' <span class="c-form__required" aria-hidden="true">*</span>' : '' );
			if ( 'select' === $field['type'] ) {
				$options = '<option value="">' . esc_html__( '– choose –', 'athletics-membership-race-calendar' ) . '</option>';
				foreach ( (array) $field['options'] as $option => $text ) {
					$options .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $option ), selected( (string) $option, $value, false ), esc_html( (string) $text ) );
				}
				$input = sprintf( '<select class="c-form__input" id="%s" name="%s"%s>%s</select>', esc_attr( $id ), $name, $aria . $req, $options );
			} elseif ( 'textarea' === $field['type'] ) {
				$input = sprintf( '<textarea class="c-form__input" id="%s" name="%s" rows="4"%s>%s</textarea>', esc_attr( $id ), $name, $aria . $req, esc_textarea( $value ) );
			} else {
				$type  = array( 'oib' => 'text', 'tel' => 'tel', 'date' => 'date', 'email' => 'email' )[ $field['type'] ] ?? 'text';
				$extra = 'oib' === $field['type'] && Fields::croatian_id() ? ' inputmode="numeric" pattern="[0-9 ]{11,14}" maxlength="14"' : '';
				$input = sprintf( '<input class="c-form__input" type="%s" id="%s" name="%s" value="%s"%s>', $type, esc_attr( $id ), $name, esc_attr( $value ), $aria . $req . $auto . $extra );
			}
			$html = $label . $input;
		}
		if ( $error ) {
			$html .= sprintf( '<p class="c-form__error" id="%s-error">%s</p>', esc_attr( $id ), esc_html( $error ) );
		}
		return sprintf( '<div class="%s">%s</div>', esc_attr( $classes ), $html );
	}
}
