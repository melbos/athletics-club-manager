<?php
/**
 * The logged-in member's profile: their data (editable) and fee payments.
 *
 * @package AthleticsClubManager
 *
 * @var array<string, mixed> $attributes
 */

declare( strict_types = 1 );

use AthleticsClubManager\Admin\UserProfile;
use AthleticsClubManager\Blocks;
use AthleticsClubManager\Fields;
use AthleticsClubManager\Members;
use AthleticsClubManager\Payments;
use AthleticsClubManager\Profile;

defined( 'ABSPATH' ) || exit;

$athclub_variant = in_array( $attributes['variant'] ?? '', array( 'card', 'plain' ), true ) ? $attributes['variant'] : 'card';
$athclub_wrapper = get_block_wrapper_attributes( array( 'class' => 'c-form c-form--' . $athclub_variant . ' c-member-profile', 'id' => 'profil' ) );
$athclub_user_id = get_current_user_id();

if ( ! $athclub_user_id ) {
	echo '<div ' . $athclub_wrapper . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '<p class="c-form__intro">' . esc_html__( 'Log in with your username or email and the password you set after your membership was approved.', 'athletics-membership-race-calendar' ) . '</p>';
	wp_login_form(
		array(
			'redirect'       => get_permalink(),
			'label_username' => __( 'Username or email', 'athletics-membership-race-calendar' ),
			'label_password' => __( 'Password', 'athletics-membership-race-calendar' ),
			'label_remember' => __( 'Remember me', 'athletics-membership-race-calendar' ),
			'label_log_in'   => __( 'Log in', 'athletics-membership-race-calendar' ),
		)
	);
	printf( '<p class="c-form__hint"><a href="%s">%s</a></p>', esc_url( wp_lostpassword_url( (string) get_permalink() ) ), esc_html__( 'Forgot your password?', 'athletics-membership-race-calendar' ) );
	echo '</div>';
	return;
}

if ( ! Members::is_member( $athclub_user_id ) ) {
	printf(
		'<div %s><div class="c-form__notice" role="status"><p>%s</p></div></div>',
		$athclub_wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_html__( 'Club members see their profile here. Your account is not a member account.', 'athletics-membership-race-calendar' )
	);
	return;
}

$athclub_member = Members::get( $athclub_user_id );
$athclub_values = Profile::$state['values'] ? Profile::$state['values'] : $athclub_member;
$athclub_errors = Profile::$state['errors'];
$athclub_year   = (int) current_time( 'Y' );
$athclub_fee    = Members::fee( $athclub_user_id );
$athclub_paid   = Payments::totals_for_year( $athclub_year )[ $athclub_user_id ] ?? 0.0;
?>
<div <?php echo $athclub_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<div class="c-member-profile__summary">
		<p class="c-member-profile__name"><?php echo esc_html( trim( $athclub_member['first_name'] . ' ' . $athclub_member['last_name'] ) ); ?></p>
		<dl class="c-member-profile__facts">
			<div><dt><?php esc_html_e( 'Member since', 'athletics-membership-race-calendar' ); ?></dt><dd><?php echo esc_html( $athclub_member['joined'] ? mysql2date( get_option( 'date_format' ), $athclub_member['joined'] ) : '–' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Membership type', 'athletics-membership-race-calendar' ); ?></dt><dd><?php echo esc_html( Fields::membership_types()[ $athclub_member['type'] ] ?? '–' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Age category', 'athletics-membership-race-calendar' ); ?></dt><dd><?php echo esc_html( Members::category( $athclub_member['athclub_birth_date'] ) ?: '–' ); ?></dd></div>
			<div><dt><?php /* translators: %d: year. */ echo esc_html( sprintf( __( 'Membership fee %d', 'athletics-membership-race-calendar' ), $athclub_year ) ); ?></dt>
				<dd class="<?php echo esc_attr( $athclub_paid >= $athclub_fee && $athclub_fee > 0 ? 'is-paid' : 'is-unpaid' ); ?>">
					<?php echo esc_html( $athclub_paid >= $athclub_fee && $athclub_fee > 0 ? __( 'paid', 'athletics-membership-race-calendar' ) : sprintf( /* translators: %s: amount. */ __( 'not paid (%s)', 'athletics-membership-race-calendar' ), Payments::money( $athclub_fee ) ) ); ?>
				</dd></div>
		</dl>
	</div>

	<h2 class="c-form__heading"><?php esc_html_e( 'Fee payments', 'athletics-membership-race-calendar' ); ?></h2>
	<figure class="wp-block-table c-table"><?php UserProfile::payments_table( $athclub_user_id, 'c-member-profile__payments' ); ?></figure>

	<h2 class="c-form__heading"><?php esc_html_e( 'My details', 'athletics-membership-race-calendar' ); ?></h2>
	<?php if ( isset( $_GET['profil'] ) && 'spremljen' === $_GET['profil'] && ! $athclub_errors ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="c-form__notice c-form__notice--success" role="status"><p><?php esc_html_e( 'Your details are saved.', 'athletics-membership-race-calendar' ); ?></p></div>
	<?php endif; ?>
	<form class="c-form__form" method="post" action="<?php echo esc_url( remove_query_arg( 'profil' ) . '#profil' ); ?>" novalidate>
		<?php if ( $athclub_errors ) : ?>
			<div class="c-form__notice c-form__notice--error" role="alert">
				<ul><?php foreach ( $athclub_errors as $athclub_message ) : ?><li><?php echo esc_html( $athclub_message ); ?></li><?php endforeach; ?></ul>
			</div>
		<?php endif; ?>
		<div class="c-form__grid">
			<?php foreach ( Fields::profile() as $athclub_key => $athclub_field ) : ?>
				<?php echo Blocks::field( $athclub_key, $athclub_field, $athclub_values[ $athclub_key ] ?? '', $athclub_errors[ $athclub_key ] ?? '', 'athclub-profile' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endforeach; ?>
		</div>
		<p class="c-form__hint">
			<?php /* translators: %s: email address. */ echo esc_html( sprintf( __( 'Account email: %s. You change your password and email in your account settings.', 'athletics-membership-race-calendar' ), $athclub_member['email'] ) ); ?>
			<a href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>"><?php esc_html_e( 'Account settings', 'athletics-membership-race-calendar' ); ?></a>
		</p>
		<?php wp_nonce_field( Profile::ACTION, 'athclub_profile_nonce' ); ?>
		<div class="c-form__actions">
			<button type="submit" class="c-form__submit wp-element-button"><?php esc_html_e( 'Save details', 'athletics-membership-race-calendar' ); ?></button>
			<a class="c-form__link" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'athletics-membership-race-calendar' ); ?></a>
		</div>
	</form>
</div>
