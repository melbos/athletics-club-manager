<?php
/**
 * Sign-ups from the website. A sign-up is kept as an application (a private post) until the club
 * approves it; only then is a WordPress account made, so spam never creates accounts.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

use AthleticsClubManager\Contracts\Registrable;

defined( 'ABSPATH' ) || exit;

final class Applications implements Registrable {

	public const POST_TYPE = 'athclub_application';
	public const ACTION    = 'athclub_apply';

	private const HOURLY_LIMIT = 5;
	private const MIN_SECONDS  = 3;

	/**
	 * Values and errors of the form sent in this request, for the block to show again.
	 *
	 * @var array{values: array<string, string>, errors: array<string, string>}
	 */
	public static array $state = array( 'values' => array(), 'errors' => array() );

	public function register(): void {
		add_action( 'init', array( $this, 'post_type' ) );
		add_action( 'template_redirect', array( $this, 'handle' ) );
	}

	public function post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'           => __( 'Membership applications', 'athletics-membership-race-calendar' ),
				'public'          => false,
				'show_ui'         => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array( 'create_posts' => Install::CAPABILITY ),
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Handles the sign-up form, sent to the page it is on.
	 */
	public function handle(): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || ! isset( $_POST['athclub_apply_nonce'] ) ) {
			return;
		}
		nocache_headers();

		$raw    = wp_unslash( $_POST['acm'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by Fields::sanitize().
		$values = Fields::sanitize( is_array( $raw ) ? $raw : array(), array( 'email', 'type', 'note' ) );
		$values['consent'] = empty( $raw['consent'] ) ? '' : '1';
		self::$state['values'] = $values;

		// A cached page can hold a form older than its nonce: keep what was typed, ask again.
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['athclub_apply_nonce'] ) ), self::ACTION ) ) {
			self::$state['errors'] = array( 'form' => __( 'The form has expired. Please check your details and send it again.', 'athletics-membership-race-calendar' ) );
			return;
		}

		// Bots: a field people never see, and a form sent faster than anyone can fill it in.
		$started = absint( wp_unslash( $_POST['athclub_started'] ?? 0 ) );
		if ( ! empty( $_POST['athclub_website'] ) || ( $started && time() - $started < self::MIN_SECONDS ) ) {
			$this->done();
		}

		$errors = Fields::validate( $values );
		if ( '1' !== $values['consent'] ) {
			$errors['consent'] = __( 'Your consent to the processing of your data is needed to apply.', 'athletics-membership-race-calendar' );
		}
		if ( ! isset( $errors['email'] ) && email_exists( $values['email'] ) ) {
			$errors['email'] = __( 'An account with this email already exists. Log in or contact the club.', 'athletics-membership-race-calendar' );
		}
		if ( $errors ) {
			self::$state['errors'] = $errors;
			return;
		}

		$limit_key = 'athclub_apply_' . md5( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ) . wp_salt() );
		$count     = (int) get_transient( $limit_key );
		if ( $count >= self::HOURLY_LIMIT ) {
			self::$state['errors'] = array( 'form' => __( 'Too many applications were sent from your connection. Try again in an hour or contact the club.', 'athletics-membership-race-calendar' ) );
			return;
		}

		// The same form sent twice: nothing new to save.
		if ( ! self::pending_for( $values['email'] ) ) {
			$id = self::create( $values );
			if ( ! $id ) {
				self::$state['errors'] = array( 'form' => __( 'The application was not saved. Try again or contact the club.', 'athletics-membership-race-calendar' ) );
				return;
			}
			set_transient( $limit_key, $count + 1, HOUR_IN_SECONDS );
			Mailer::application_received( $id );
		}
		$this->done();
	}

	/**
	 * Pending applications, oldest first.
	 *
	 * @return \WP_Post[]
	 */
	public static function pending(): array {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Values of an application.
	 *
	 * @return array<string, string>
	 */
	public static function values( int $id ): array {
		$v = get_post_meta( $id, '_athclub_values', true );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Approves an application: makes the member's account and sends the link to set a password.
	 *
	 * @return int|\WP_Error New user id.
	 */
	public static function approve( int $id ) {
		$v = self::values( $id );
		if ( ! $v || self::POST_TYPE !== get_post_type( $id ) ) {
			return new \WP_Error( 'athclub_missing', __( 'The application does not exist.', 'athletics-membership-race-calendar' ) );
		}
		if ( email_exists( $v['email'] ) ) {
			return new \WP_Error( 'athclub_email', __( 'An account with the application\'s email already exists.', 'athletics-membership-race-calendar' ) );
		}
		$user_id = wp_insert_user(
			array(
				'user_login'   => self::login_for( $v['email'] ),
				'user_email'   => $v['email'],
				'user_pass'    => wp_generate_password( 24 ),
				'first_name'   => $v['first_name'],
				'last_name'    => $v['last_name'],
				'display_name' => trim( $v['first_name'] . ' ' . $v['last_name'] ),
				'role'         => Members::ROLE,
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		Members::update_profile( $user_id, $v );
		Members::update_club_data(
			$user_id,
			array(
				'type'   => $v['type'],
				'status' => Members::STATUS_ACTIVE,
				'joined' => current_time( 'Y-m-d' ),
			)
		);
		if ( '' !== ( $v['note'] ?? '' ) ) {
			update_user_meta( $user_id, 'athclub_note', $v['note'] );
		}
		wp_delete_post( $id, true );
		Mailer::approved( $user_id );
		return $user_id;
	}

	/**
	 * Rejects an application: its data is deleted, nothing is kept.
	 */
	public static function reject( int $id ): void {
		if ( self::POST_TYPE === get_post_type( $id ) ) {
			wp_delete_post( $id, true );
		}
	}

	/**
	 * @param array<string, string> $v Values.
	 */
	private static function create( array $v ): int {
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'post_title'  => trim( $v['first_name'] . ' ' . $v['last_name'] ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $id, '_athclub_values', wp_slash( $v ) );
		update_post_meta( $id, '_athclub_email', $v['email'] );
		return $id;
	}

	private static function pending_for( string $email ): bool {
		return (bool) get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_athclub_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	/**
	 * A free user name made from the email address (ana.horvat, ana.horvat2, ...).
	 */
	private static function login_for( string $email ): string {
		$base  = sanitize_user( strtolower( strstr( $email, '@', true ) ?: 'clan' ), true ) ?: 'clan';
		$login = $base;
		for ( $i = 2; username_exists( $login ); $i++ ) {
			$login = $base . $i;
		}
		return $login;
	}

	private function done(): void {
		$url = add_query_arg( 'prijava', 'poslana', remove_query_arg( 'prijava' ) );
		wp_safe_redirect( $url . '#prijava' );
		exit;
	}
}
