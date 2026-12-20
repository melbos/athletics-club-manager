<?php
/**
 * Club members: WordPress users with the role "Član kluba" and their club data in user meta.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

defined( 'ABSPATH' ) || exit;

final class Members {

	public const ROLE = 'athclub_member';

	public const STATUS_ACTIVE = 'active';
	public const STATUS_FORMER = 'former';

	public static function is_member( int $user_id ): bool {
		$user = get_userdata( $user_id );
		return $user && in_array( self::ROLE, (array) $user->roles, true );
	}

	/**
	 * Everything the club keeps about a member.
	 *
	 * @return array<string, string>
	 */
	public static function get( int $user_id ): array {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return array();
		}
		$data = array( 'email' => $user->user_email );
		foreach ( array_keys( Fields::profile() ) as $key ) {
			$data[ $key ] = (string) get_user_meta( $user_id, $key, true );
		}
		foreach ( array( 'type', 'status', 'joined', 'left' ) as $key ) {
			$data[ $key ] = (string) get_user_meta( $user_id, 'athclub_' . $key, true );
		}
		return $data;
	}

	/**
	 * Saves the fields the member can change (values from Fields::sanitize()).
	 *
	 * @param array<string, string> $v Values.
	 */
	public static function update_profile( int $user_id, array $v ): void {
		$core = array( 'ID' => $user_id );
		foreach ( Fields::profile() as $key => $field ) {
			if ( ! array_key_exists( $key, $v ) ) {
				continue;
			}
			if ( ! empty( $field['core'] ) ) {
				$core[ $key ] = $v[ $key ];
			} else {
				update_user_meta( $user_id, $key, $v[ $key ] );
			}
		}
		if ( isset( $core['first_name'], $core['last_name'] ) ) {
			$core['display_name'] = trim( $core['first_name'] . ' ' . $core['last_name'] );
		}
		wp_update_user( $core );
	}

	/**
	 * Saves what only the club changes: membership type, status, dates of joining and leaving.
	 *
	 * @param array<string, string> $v Keys type, status, joined, left.
	 */
	public static function update_club_data( int $user_id, array $v ): void {
		if ( isset( $v['type'] ) && isset( Fields::membership_types()[ $v['type'] ] ) ) {
			update_user_meta( $user_id, 'athclub_type', $v['type'] );
		}
		if ( isset( $v['status'] ) && in_array( $v['status'], array( self::STATUS_ACTIVE, self::STATUS_FORMER ), true ) ) {
			update_user_meta( $user_id, 'athclub_status', $v['status'] );
		}
		foreach ( array( 'joined', 'left' ) as $key ) {
			if ( isset( $v[ $key ] ) && ( '' === $v[ $key ] || \DateTimeImmutable::createFromFormat( '!Y-m-d', $v[ $key ] ) ) ) {
				update_user_meta( $user_id, 'athclub_' . $key, $v[ $key ] );
			}
		}
	}

	/**
	 * Members, sorted by last name.
	 *
	 * @param string $status 'active', 'former' or '' for all.
	 * @return \WP_User[]
	 */
	public static function all( string $status = self::STATUS_ACTIVE ): array {
		$args = array(
			'role'     => self::ROLE,
			'orderby'  => 'meta_value',
			'meta_key' => 'last_name', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'order'    => 'ASC',
			'number'   => -1,
		);
		if ( '' !== $status ) {
			$args['meta_query'] = array( array( 'key' => 'athclub_status', 'value' => $status ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
		return get_users( $args );
	}

	/**
	 * Age category for races, by the age reached in the given year: "<20", "20-24", ... "80-84".
	 */
	public static function category( string $birth_date, ?int $year = null ): string {
		if ( ! preg_match( '/^(\d{4})-/', $birth_date, $m ) ) {
			return '';
		}
		$age = ( $year ?? (int) current_time( 'Y' ) ) - (int) $m[1];
		if ( $age < 20 ) {
			return '<20';
		}
		$from = intdiv( $age, 5 ) * 5;
		return $from . '-' . ( $from + 4 );
	}

	/**
	 * Fee of a member for a year, by membership type (Settings).
	 */
	public static function fee( int $user_id ): float {
		$type = (string) get_user_meta( $user_id, 'athclub_type', true );
		return Settings::fee( '' !== $type ? $type : 'active' );
	}
}
