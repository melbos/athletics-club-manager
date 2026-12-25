<?php
/**
 * Club data on the WordPress profile screen: the member sees and changes their own data and sees
 * their fee payments; the club also changes the membership type, status and dates.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Admin;

use AthleticsClubManager\Contracts\Registrable;
use AthleticsClubManager\Fields;
use AthleticsClubManager\Install;
use AthleticsClubManager\Members;
use AthleticsClubManager\Payments;

defined( 'ABSPATH' ) || exit;

final class UserProfile implements Registrable {

	public function register(): void {
		add_action( 'show_user_profile', array( $this, 'render' ) );
		add_action( 'edit_user_profile', array( $this, 'render' ) );
		add_action( 'user_profile_update_errors', array( $this, 'validate' ), 10, 3 );
		add_action( 'personal_options_update', array( $this, 'save' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save' ) );
	}

	public function render( \WP_User $user ): void {
		if ( ! Members::is_member( $user->ID ) ) {
			return;
		}
		$m      = Members::get( $user->ID );
		$club   = current_user_can( Install::CAPABILITY );
		$fields = array_diff_key( Fields::profile(), array_flip( array( 'first_name', 'last_name' ) ) );
		wp_nonce_field( 'athclub_user_profile', 'athclub_user_profile_nonce' );
		?>
		<h2><?php esc_html_e( 'Club member details', 'athletics-membership-race-calendar' ); ?></h2>
		<table class="form-table" role="presentation"><tbody>
			<?php foreach ( $fields as $key => $field ) : ?>
				<tr>
					<th><label for="athclub-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( 'checkbox' === $field['type'] ? __( 'Public member list', 'athletics-membership-race-calendar' ) : $field['label'] ); ?></label></th>
					<td>
						<?php if ( 'select' === $field['type'] ) : ?>
							<select id="athclub-<?php echo esc_attr( $key ); ?>" name="acm[<?php echo esc_attr( $key ); ?>]">
								<?php foreach ( $field['options'] as $value => $label ) : ?>
									<option value="<?php echo esc_attr( (string) $value ); ?>"<?php selected( (string) $value, $m[ $key ] ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php elseif ( 'checkbox' === $field['type'] ) : ?>
							<label><input type="checkbox" id="athclub-<?php echo esc_attr( $key ); ?>" name="acm[<?php echo esc_attr( $key ); ?>]" value="1"<?php checked( '1', $m[ $key ] ); ?>> <?php echo esc_html( $field['label'] ); ?></label>
						<?php else : ?>
							<input type="<?php echo esc_attr( 'date' === $field['type'] ? 'date' : 'text' ); ?>" class="regular-text" id="athclub-<?php echo esc_attr( $key ); ?>" name="acm[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $m[ $key ] ); ?>">
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<th><?php esc_html_e( 'Membership type', 'athletics-membership-race-calendar' ); ?></th>
				<td>
					<?php if ( $club ) : ?>
						<select name="athclub_club[type]">
							<?php foreach ( Fields::membership_types() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $value, $m['type'] ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<?php echo esc_html( Fields::membership_types()[ $m['type'] ] ?? '' ); ?>
					<?php endif; ?>
				</td>
			</tr>
			<?php if ( $club ) : ?>
				<tr><th><?php esc_html_e( 'Status', 'athletics-membership-race-calendar' ); ?></th><td>
					<select name="athclub_club[status]">
						<option value="<?php echo esc_attr( Members::STATUS_ACTIVE ); ?>"<?php selected( Members::STATUS_ACTIVE, $m['status'] ); ?>><?php esc_html_e( 'Active member', 'athletics-membership-race-calendar' ); ?></option>
						<option value="<?php echo esc_attr( Members::STATUS_FORMER ); ?>"<?php selected( Members::STATUS_FORMER, $m['status'] ); ?>><?php esc_html_e( 'Former member', 'athletics-membership-race-calendar' ); ?></option>
					</select></td></tr>
				<tr><th><?php esc_html_e( 'Date joined', 'athletics-membership-race-calendar' ); ?></th><td><input type="date" name="athclub_club[joined]" value="<?php echo esc_attr( $m['joined'] ); ?>"></td></tr>
				<tr><th><?php esc_html_e( 'Date left', 'athletics-membership-race-calendar' ); ?></th><td><input type="date" name="athclub_club[left]" value="<?php echo esc_attr( $m['left'] ); ?>"></td></tr>
			<?php else : ?>
				<tr><th><?php esc_html_e( 'Member since', 'athletics-membership-race-calendar' ); ?></th><td><?php echo esc_html( $m['joined'] ? mysql2date( get_option( 'date_format' ), $m['joined'] ) : '' ); ?></td></tr>
			<?php endif; ?>
		</tbody></table>

		<h2><?php esc_html_e( 'Fee payments', 'athletics-membership-race-calendar' ); ?></h2>
		<?php self::payments_table( $user->ID ); ?>
		<?php if ( $club ) : ?>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=athclub-payments&user=' . $user->ID ) ); ?>"><?php esc_html_e( 'Record payment', 'athletics-membership-race-calendar' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Payments of a member, by year (shared with the profile block).
	 */
	public static function payments_table( int $user_id, string $class = 'widefat striped' ): void {
		$payments = Payments::for_user( $user_id );
		?>
		<table class="<?php echo esc_attr( $class ); ?>">
			<thead><tr>
				<th><?php esc_html_e( 'Year', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Amount', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Payment date', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Note', 'athletics-membership-race-calendar' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $payments ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No payments recorded yet.', 'athletics-membership-race-calendar' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $payments as $p ) : ?>
				<tr>
					<td><?php echo esc_html( (string) $p->fee_year ); ?>.</td>
					<td><?php echo esc_html( Payments::money( (float) $p->amount ) ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $p->paid_on ) ); ?></td>
					<td><?php echo esc_html( $p->note ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * @param \WP_Error $errors Errors of the profile form.
	 * @param bool      $update Whether a user is being updated.
	 * @param \stdClass $user   User being saved.
	 */
	public function validate( \WP_Error $errors, bool $update, $user ): void {
		if ( ! $update || ! isset( $user->ID ) || ! Members::is_member( (int) $user->ID ) || ! isset( $_POST['athclub_user_profile_nonce'] ) ) {
			return;
		}
		check_admin_referer( 'athclub_user_profile', 'athclub_user_profile_nonce' );
		$values = $this->values( (int) $user->ID );
		foreach ( Fields::validate( $values ) as $message ) {
			$errors->add( 'acm', $message );
		}
	}

	public function save( int $user_id ): void {
		if ( ! Members::is_member( $user_id ) || ! isset( $_POST['athclub_user_profile_nonce'] ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		check_admin_referer( 'athclub_user_profile', 'athclub_user_profile_nonce' );
		$values = $this->values( $user_id );
		if ( Fields::validate( $values ) ) {
			return;
		}
		unset( $values['first_name'], $values['last_name'] ); // the core profile form saves these
		Members::update_profile( $user_id, $values );
		if ( current_user_can( Install::CAPABILITY ) && isset( $_POST['athclub_club'] ) ) {
			Members::update_club_data( $user_id, array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['athclub_club'] ) ) );
		}
	}

	/**
	 * The member fields from the profile form, with the names from the core fields.
	 *
	 * @return array<string, string>
	 */
	private function values( int $user_id ): array { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the callers.
		$raw               = (array) wp_unslash( $_POST['acm'] ?? array() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw['first_name'] = wp_unslash( $_POST['first_name'] ?? get_user_meta( $user_id, 'first_name', true ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw['last_name']  = wp_unslash( $_POST['last_name'] ?? get_user_meta( $user_id, 'last_name', true ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return Fields::sanitize( $raw );
	}
}
