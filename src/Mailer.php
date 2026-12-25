<?php
/**
 * Emails about membership: a new sign-up (to the club and to the person), an approved membership.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

defined( 'ABSPATH' ) || exit;

final class Mailer {

	public static function application_received( int $application_id ): void {
		$v    = Applications::values( $application_id );
		$club = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		wp_mail(
			Settings::notify_email(),
			/* translators: %s: name of the person who signed up. */
			sprintf( __( 'New membership application: %s', 'athletics-membership-race-calendar' ), trim( $v['first_name'] . ' ' . $v['last_name'] ) ),
			sprintf(
				/* translators: 1: name, 2: link to the list of applications. */
				__( "A new membership application has arrived from %1\$s.\n\nYou can review and approve it here:\n%2\$s", 'athletics-membership-race-calendar' ),
				trim( $v['first_name'] . ' ' . $v['last_name'] ),
				admin_url( 'admin.php?page=athclub-applications' )
			)
		);

		wp_mail(
			$v['email'],
			/* translators: %s: club name. */
			sprintf( __( 'We have received your application – %s', 'athletics-membership-race-calendar' ), $club ),
			sprintf(
				/* translators: 1: first name, 2: club name. */
				__( "Hello %1\$s,\n\nthank you for applying for membership of %2\$s. When the club approves it, you will get an email with a link to your member profile.\n\nBest regards,\n%2\$s", 'athletics-membership-race-calendar' ),
				$v['first_name'],
				$club
			)
		);
	}

	/**
	 * Tells a new member that the membership is approved, with a link to set a password.
	 */
	public static function approved( int $user_id ): void {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$key = get_password_reset_key( $user );
		if ( is_wp_error( $key ) ) {
			return;
		}
		$club = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$link = network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $user->user_login ), 'login' );

		wp_mail(
			$user->user_email,
			/* translators: %s: club name. */
			sprintf( __( 'Welcome to %s', 'athletics-membership-race-calendar' ), $club ),
			sprintf(
				/* translators: 1: first name, 2: club name, 3: user name, 4: link to set a password, 5: link to the member profile. */
				__( "Hello %1\$s,\n\nyour membership of %2\$s is approved.\n\nUsername: %3\$s\nSet your password here:\n%4\$s\n\nAfter that you can see and edit your details and see your fee payments in your member profile:\n%5\$s\n\nBest regards,\n%2\$s", 'athletics-membership-race-calendar' ),
				$user->first_name,
				$club,
				$user->user_login,
				$link,
				Settings::profile_url()
			)
		);
	}
}
