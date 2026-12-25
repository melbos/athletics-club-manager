<?php
/**
 * Activation and upgrades: the payments table, the member role, the club manager capability.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

defined( 'ABSPATH' ) || exit;

final class Install {

	public const DB_VERSION = '2';
	public const CAPABILITY = 'athclub_manage_members';

	public static function activate(): void {
		self::upgrade();
	}

	/**
	 * Runs once per database version: on activation and after an update of the plugin.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'athclub_db_version' ) !== self::DB_VERSION ) {
			self::upgrade();
		}
	}

	private static function upgrade(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( Payments::schema() );
		dbDelta( Races\Signups::schema() );

		if ( ! get_role( Members::ROLE ) ) {
			add_role( Members::ROLE, __( 'Club member', 'athletics-membership-race-calendar' ), array( 'read' => true ) );
		}
		get_role( 'administrator' )?->add_cap( self::CAPABILITY );

		update_option( 'athclub_db_version', self::DB_VERSION );
	}
}
