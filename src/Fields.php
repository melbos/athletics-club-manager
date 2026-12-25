<?php
/**
 * The member's data: which fields there are, how they are cleaned and checked. One list serves the
 * sign-up form, the member's profile and the admin screens.
 *
 * What the Croatian Associations Act (Zakon o udrugama, čl. 15) asks a register of members to hold:
 * name, OIB, date of birth, date of joining, membership category and date of leaving.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

defined( 'ABSPATH' ) || exit;

final class Fields {

	private const MAX_LENGTH = 200;

	/**
	 * Membership categories (slug => label). The fee of each is in Settings.
	 *
	 * @return array<string, string>
	 */
	public static function membership_types(): array {
		return array(
			'active'  => __( 'Employed', 'athletics-membership-race-calendar' ),
			'reduced' => __( 'Retired or additional family member', 'athletics-membership-race-calendar' ),
		);
	}

	/**
	 * @return array<string, string>
	 */
	public static function genders(): array {
		return array(
			'F' => __( 'Female', 'athletics-membership-race-calendar' ),
			'M' => __( 'Male', 'athletics-membership-race-calendar' ),
		);
	}

	/**
	 * Fields of a member that the member can see and change (user meta or core user fields).
	 *
	 * @return array<string, array{label: string, type: string, required?: bool, options?: array<string, string>, autocomplete?: string, core?: bool}>
	 */
	public static function profile(): array {
		return array(
			'first_name'     => array( 'label' => __( 'First name', 'athletics-membership-race-calendar' ), 'type' => 'text', 'required' => true, 'autocomplete' => 'given-name', 'core' => true ),
			'last_name'      => array( 'label' => __( 'Last name', 'athletics-membership-race-calendar' ), 'type' => 'text', 'required' => true, 'autocomplete' => 'family-name', 'core' => true ),
			'athclub_birth_date' => array( 'label' => __( 'Date of birth', 'athletics-membership-race-calendar' ), 'type' => 'date', 'required' => true, 'autocomplete' => 'bday' ),
			'athclub_gender'     => array( 'label' => __( 'Gender', 'athletics-membership-race-calendar' ), 'type' => 'select', 'required' => true, 'options' => self::genders() ),
			'athclub_oib'        => array( 'label' => __( 'Personal ID number', 'athletics-membership-race-calendar' ), 'type' => 'oib', 'required' => true ),
			'athclub_phone'      => array( 'label' => __( 'Phone', 'athletics-membership-race-calendar' ), 'type' => 'tel', 'required' => true, 'autocomplete' => 'tel' ),
			'athclub_address'    => array( 'label' => __( 'Address', 'athletics-membership-race-calendar' ), 'type' => 'text', 'required' => true, 'autocomplete' => 'street-address' ),
			'athclub_city'       => array( 'label' => __( 'Town', 'athletics-membership-race-calendar' ), 'type' => 'text', 'required' => true, 'autocomplete' => 'address-level2' ),
			'athclub_public'     => array( 'label' => __( 'My name and age category may be shown in the member list on the club\'s website.', 'athletics-membership-race-calendar' ), 'type' => 'checkbox' ),
		);
	}

	/**
	 * Cleans submitted values (already unslashed) of the given fields.
	 *
	 * @param array<string, mixed> $raw    Submitted values, keys as in profile().
	 * @param string[]             $extra  Other keys to keep: email, type, note.
	 * @return array<string, string>
	 */
	public static function sanitize( array $raw, array $extra = array() ): array {
		$out = array();
		foreach ( self::profile() as $key => $field ) {
			$value = $raw[ $key ] ?? '';
			if ( 'checkbox' === $field['type'] ) {
				$out[ $key ] = empty( $value ) ? '' : '1';
				continue;
			}
			$value = sanitize_text_field( is_string( $value ) ? $value : '' );
			if ( 'oib' === $field['type'] && self::croatian_id() ) {
				$value = preg_replace( '/\D+/', '', $value );
			}
			$out[ $key ] = mb_substr( (string) $value, 0, self::MAX_LENGTH );
		}
		if ( in_array( 'email', $extra, true ) ) {
			$out['email'] = sanitize_email( is_string( $raw['email'] ?? null ) ? $raw['email'] : '' );
		}
		if ( in_array( 'type', $extra, true ) ) {
			$type        = is_string( $raw['type'] ?? null ) ? $raw['type'] : '';
			$out['type'] = isset( self::membership_types()[ $type ] ) ? $type : '';
		}
		if ( in_array( 'note', $extra, true ) ) {
			$out['note'] = mb_substr( sanitize_textarea_field( is_string( $raw['note'] ?? null ) ? $raw['note'] : '' ), 0, 2000 );
		}
		return $out;
	}

	/**
	 * Checks cleaned values. Returns error messages by field key (empty when all is well).
	 *
	 * @param array<string, string> $v Values from sanitize().
	 * @return array<string, string>
	 */
	public static function validate( array $v ): array {
		$errors = array();
		foreach ( self::profile() as $key => $field ) {
			if ( ! empty( $field['required'] ) && '' === ( $v[ $key ] ?? '' ) ) {
				/* translators: %s: field label, e.g. "Telefon". */
				$errors[ $key ] = sprintf( __( 'Please fill in: %s.', 'athletics-membership-race-calendar' ), $field['label'] );
			}
		}
		if ( ! isset( $errors['athclub_birth_date'] ) && ! self::is_valid_birth_date( $v['athclub_birth_date'] ?? '' ) ) {
			$errors['athclub_birth_date'] = __( 'The date of birth is not valid.', 'athletics-membership-race-calendar' );
		}
		if ( ! isset( $errors['athclub_gender'] ) && ! isset( self::genders()[ $v['athclub_gender'] ?? '' ] ) ) {
			$errors['athclub_gender'] = __( 'Please choose a gender.', 'athletics-membership-race-calendar' );
		}
		if ( ! isset( $errors['athclub_oib'] ) && self::croatian_id() && ! self::is_valid_oib( $v['athclub_oib'] ?? '' ) ) {
			$errors['athclub_oib'] = __( 'The personal ID number is not valid.', 'athletics-membership-race-calendar' );
		}
		if ( ! isset( $errors['athclub_phone'] ) && strlen( (string) preg_replace( '/\D+/', '', $v['athclub_phone'] ?? '' ) ) < 6 ) {
			$errors['athclub_phone'] = __( 'The phone number is not valid.', 'athletics-membership-race-calendar' );
		}
		if ( array_key_exists( 'email', $v ) && ! is_email( $v['email'] ) ) {
			$errors['email'] = __( 'Please enter a valid email address.', 'athletics-membership-race-calendar' );
		}
		if ( array_key_exists( 'type', $v ) && '' === $v['type'] ) {
			$errors['type'] = __( 'Please choose a membership type.', 'athletics-membership-race-calendar' );
		}
		return $errors;
	}

	/**
	 * Whether the personal ID number is a Croatian OIB and is checked as one: on sites in Croatian,
	 * or as the athclub_croatian_id filter says.
	 */
	public static function croatian_id(): bool {
		return (bool) apply_filters( 'athclub_croatian_id', str_starts_with( get_locale(), 'hr' ) );
	}

	/**
	 * OIB: 11 digits, the last one a check digit (ISO 7064, MOD 11,10).
	 */
	public static function is_valid_oib( string $oib ): bool {
		if ( ! preg_match( '/^\d{11}$/', $oib ) ) {
			return false;
		}
		$a = 10;
		for ( $i = 0; $i < 10; $i++ ) {
			$a = ( $a + (int) $oib[ $i ] ) % 10;
			$a = ( 0 === $a ? 10 : $a ) * 2 % 11;
		}
		$check = 11 - $a;
		return ( 10 === $check ? 0 : $check ) === (int) $oib[10];
	}

	public static function is_valid_birth_date( string $date ): bool {
		$d     = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		$today = new \DateTimeImmutable( current_time( 'Y-m-d' ) );
		return $d && $d->format( 'Y-m-d' ) === $date && $d < $today && $d > $today->modify( '-110 years' );
	}
}
