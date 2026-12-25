<?php
/**
 * The member's own profile on the website: saving changes, and taking members there after login.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

use AthleticsClubManager\Contracts\Registrable;

defined( 'ABSPATH' ) || exit;

final class Profile implements Registrable {

	public const ACTION = 'athclub_profile';

	/**
	 * Errors and values of the form sent in this request.
	 *
	 * @var array{values: array<string, string>, errors: array<string, string>}
	 */
	public static array $state = array( 'values' => array(), 'errors' => array() );

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'handle' ) );
		add_filter( 'login_redirect', array( $this, 'login_redirect' ), 10, 3 );
		add_filter( 'show_admin_bar', array( $this, 'admin_bar' ) );
	}

	public function handle(): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || ! isset( $_POST['athclub_profile_nonce'] ) ) {
			return;
		}
		nocache_headers();
		$user_id = get_current_user_id();
		if ( ! $user_id || ! Members::is_member( $user_id ) ) {
			return;
		}
		$raw    = wp_unslash( $_POST['acm'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by Fields::sanitize().
		$values = Fields::sanitize( is_array( $raw ) ? $raw : array() );
		self::$state['values'] = $values;

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['athclub_profile_nonce'] ) ), self::ACTION ) ) {
			self::$state['errors'] = array( 'form' => __( 'The form has expired. Please check the details and save again.', 'athletics-membership-race-calendar' ) );
			return;
		}
		$errors = Fields::validate( $values );
		if ( $errors ) {
			self::$state['errors'] = $errors;
			return;
		}
		Members::update_profile( $user_id, $values );
		wp_safe_redirect( add_query_arg( 'profil', 'spremljen', remove_query_arg( 'profil' ) ) . '#profil' );
		exit;
	}

	/**
	 * Members use the website, not the dashboard: no admin bar for them.
	 */
	public function admin_bar( bool $show ): bool {
		return $show && ! ( is_user_logged_in() && Members::is_member( get_current_user_id() ) && ! current_user_can( 'edit_posts' ) );
	}

	/**
	 * Members go to their profile after logging in, unless they were on their way somewhere.
	 *
	 * @param string            $to        Where WordPress would go.
	 * @param string            $requested Where the login form asked to go.
	 * @param \WP_User|\WP_Error $user     Who logged in.
	 */
	public function login_redirect( string $to, string $requested, $user ): string {
		if ( $user instanceof \WP_User && in_array( Members::ROLE, (array) $user->roles, true ) && ( '' === $requested || str_contains( $requested, 'wp-admin' ) ) ) {
			return Settings::profile_url();
		}
		return $to;
	}
}
