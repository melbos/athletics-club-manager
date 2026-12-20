<?php
/**
 * Members going to a race: one row per member and race in {prefix}athclub_race_signups.
 * The club sees who goes where (for group registration or a fee the club pays).
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races;

defined( 'ABSPATH' ) || exit;

final class Signups {

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'athclub_race_signups';
	}

	public static function schema(): string {
		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			race_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			distance varchar(40) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY race_user (race_id,user_id),
			KEY user_id (user_id)
		) {$charset};";
	}

	/** Adds or changes the member's sign-up. */
	public static function add( int $race_id, int $user_id, string $distance ): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		return false !== $wpdb->query( $wpdb->prepare( "INSERT INTO %i (race_id, user_id, distance, created_at) VALUES (%d, %d, %s, %s) ON DUPLICATE KEY UPDATE distance = VALUES(distance)", $table, $race_id, $user_id, mb_substr( $distance, 0, 40 ), current_time( 'mysql' ) ) );
	}

	public static function remove( int $race_id, int $user_id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'race_id' => $race_id, 'user_id' => $user_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	}

	/**
	 * Members going to a race.
	 *
	 * @return array<int, array{user_id: int, name: string, distance: string}>
	 */
	public static function for_race( int $race_id ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, distance FROM %i WHERE race_id = %d ORDER BY created_at", $table, $race_id ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$user = get_userdata( (int) $row->user_id );
			if ( $user ) {
				$out[] = array( 'user_id' => $user->ID, 'name' => $user->display_name, 'distance' => (string) $row->distance );
			}
		}
		return $out;
	}

	/**
	 * Sign-ups of a member: race id => distance.
	 *
	 * @return array<int, string>
	 */
	public static function for_user( int $user_id ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT race_id, distance FROM %i WHERE user_id = %d", $table, $user_id ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->race_id ] = (string) $row->distance;
		}
		return $out;
	}

	/**
	 * Number of members per race.
	 *
	 * @param int[] $race_ids Races.
	 * @return array<int, int>
	 */
	public static function counts( array $race_ids ): array {
		global $wpdb;
		$race_ids = array_filter( array_map( 'intval', $race_ids ) );
		if ( ! $race_ids ) {
			return array();
		}
		$table = self::table();
		$in    = implode( ',', array_fill( 0, count( $race_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own table; one %d per race.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT race_id, COUNT(*) AS n FROM %i WHERE race_id IN ({$in}) GROUP BY race_id", $table, ...$race_ids ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->race_id ] = (int) $row->n;
		}
		return $out;
	}
}
