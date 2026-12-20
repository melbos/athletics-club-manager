<?php
/**
 * Membership fee payments: one row per payment in {prefix}athclub_payments.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

defined( 'ABSPATH' ) || exit;

final class Payments {

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'athclub_payments';
	}

	public static function schema(): string {
		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			fee_year smallint(4) unsigned NOT NULL,
			amount decimal(10,2) NOT NULL DEFAULT 0,
			paid_on date NOT NULL,
			note varchar(255) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_year (user_id,fee_year)
		) {$charset};";
	}

	public static function add( int $user_id, int $year, float $amount, string $paid_on, string $note = '' ): int {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
			self::table(),
			array(
				'user_id'    => $user_id,
				'fee_year'   => $year,
				'amount'     => round( $amount, 2 ),
				'paid_on'    => $paid_on,
				'note'       => mb_substr( $note, 0, 255 ),
				'created_by' => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%f', '%s', '%s', '%d', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	}

	/**
	 * Payments of a member, newest year first.
	 *
	 * @return array<int, object{id: string, fee_year: string, amount: string, paid_on: string, note: string}>
	 */
	public static function for_user( int $user_id ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		return $wpdb->get_results( $wpdb->prepare( "SELECT id, fee_year, amount, paid_on, note FROM %i WHERE user_id = %d ORDER BY fee_year DESC, paid_on DESC", $table, $user_id ) );
	}

	/**
	 * Total paid per member for a year.
	 *
	 * @return array<int, float> user id => amount.
	 */
	public static function totals_for_year( int $year ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, SUM(amount) AS total FROM %i WHERE fee_year = %d GROUP BY user_id", $table, $year ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->user_id ] = (float) $row->total;
		}
		return $out;
	}

	/**
	 * Latest payments, for the admin list.
	 *
	 * @return array<int, object>
	 */
	public static function recent( int $limit = 100 ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY paid_on DESC, id DESC LIMIT %d", $table, $limit ) );
	}

	/**
	 * Amount as Croatian money: "60,00 €".
	 */
	public static function money( float $amount ): string {
		return number_format( $amount, 2, ',', '.' ) . ' €';
	}
}
