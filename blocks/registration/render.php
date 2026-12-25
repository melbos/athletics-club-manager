<?php
/**
 * Sign-up form. Sent to the same page; Applications::handle() saves it.
 *
 * @package AthleticsClubManager
 *
 * @var array<string, mixed> $attributes
 */

declare( strict_types = 1 );

use AthleticsClubManager\Applications;
use AthleticsClubManager\Blocks;
use AthleticsClubManager\Fields;
use AthleticsClubManager\Settings;

defined( 'ABSPATH' ) || exit;

$athclub_variant = in_array( $attributes['variant'] ?? '', array( 'card', 'plain' ), true ) ? $attributes['variant'] : 'card';
$athclub_wrapper = get_block_wrapper_attributes( array( 'class' => 'c-form c-form--' . $athclub_variant . ' js-athclub-form', 'id' => 'prijava' ) );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
if ( isset( $_GET['prijava'] ) && 'poslana' === $_GET['prijava'] && empty( Applications::$state['errors'] ) ) {
	printf(
		'<div %s><div class="c-form__notice c-form__notice--success" role="status"><p class="c-form__notice-title">%s</p><p>%s</p></div></div>',
		$athclub_wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_html__( 'Thank you, your application has been sent!', 'athletics-membership-race-calendar' ),
		esc_html__( 'A confirmation is on its way to your email. When the club approves your membership, you will get an email with access to your member profile.', 'athletics-membership-race-calendar' )
	);
	return;
}

if ( is_user_logged_in() && ! current_user_can( 'edit_posts' ) ) {
	printf(
		'<div %s><div class="c-form__notice" role="status"><p>%s <a href="%s">%s</a></p></div></div>',
		$athclub_wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_html__( 'You are already logged in.', 'athletics-membership-race-calendar' ),
		esc_url( Settings::profile_url() ),
		esc_html__( 'Open your member profile.', 'athletics-membership-race-calendar' )
	);
	return;
}

$athclub_values = Applications::$state['values'];
$athclub_errors = Applications::$state['errors'];
$athclub_fields = Fields::profile();
$athclub_fees   = Settings::all()['fees'];
$athclub_types  = array();
foreach ( Fields::membership_types() as $athclub_type => $athclub_label ) {
	/* translators: 1: membership type, 2: yearly fee. */
	$athclub_types[ $athclub_type ] = sprintf( __( '%1$s – %2$s a year', 'athletics-membership-race-calendar' ), $athclub_label, number_format_i18n( (float) ( $athclub_fees[ $athclub_type ] ?? 0 ), 0 ) . ' €' );
}
$athclub_privacy = get_privacy_policy_url();
?>
<div <?php echo $athclub_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<form class="c-form__form" method="post" action="<?php echo esc_url( remove_query_arg( 'prijava' ) . '#prijava' ); ?>" novalidate>
		<?php if ( $athclub_errors ) : ?>
			<div class="c-form__notice c-form__notice--error" role="alert" tabindex="-1">
				<p class="c-form__notice-title"><?php esc_html_e( 'The application was not sent. Please check the marked fields:', 'athletics-membership-race-calendar' ); ?></p>
				<ul><?php foreach ( $athclub_errors as $athclub_message ) : ?><li><?php echo esc_html( $athclub_message ); ?></li><?php endforeach; ?></ul>
			</div>
		<?php endif; ?>

		<fieldset class="c-form__group">
			<legend class="c-form__legend"><?php esc_html_e( 'Personal details', 'athletics-membership-race-calendar' ); ?></legend>
			<div class="c-form__grid">
				<?php
				foreach ( array( 'first_name', 'last_name', 'athclub_birth_date', 'athclub_gender', 'athclub_oib' ) as $athclub_key ) {
					echo Blocks::field( $athclub_key, $athclub_fields[ $athclub_key ], $athclub_values[ $athclub_key ] ?? '', $athclub_errors[ $athclub_key ] ?? '', 'athclub-apply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				?>
			</div>
		</fieldset>

		<fieldset class="c-form__group">
			<legend class="c-form__legend"><?php esc_html_e( 'Contact', 'athletics-membership-race-calendar' ); ?></legend>
			<div class="c-form__grid">
				<?php
				echo Blocks::field( 'email', array( 'label' => __( 'Email', 'athletics-membership-race-calendar' ), 'type' => 'email', 'required' => true, 'autocomplete' => 'email' ), $athclub_values['email'] ?? '', $athclub_errors['email'] ?? '', 'athclub-apply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				foreach ( array( 'athclub_phone', 'athclub_address', 'athclub_city' ) as $athclub_key ) {
					echo Blocks::field( $athclub_key, $athclub_fields[ $athclub_key ], $athclub_values[ $athclub_key ] ?? '', $athclub_errors[ $athclub_key ] ?? '', 'athclub-apply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				?>
			</div>
		</fieldset>

		<fieldset class="c-form__group">
			<legend class="c-form__legend"><?php esc_html_e( 'Membership', 'athletics-membership-race-calendar' ); ?></legend>
			<?php
			echo Blocks::field( 'type', array( 'label' => __( 'Membership type', 'athletics-membership-race-calendar' ), 'type' => 'select', 'required' => true, 'options' => $athclub_types ), $athclub_values['type'] ?? '', $athclub_errors['type'] ?? '', 'athclub-apply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo Blocks::field( 'note', array( 'label' => __( 'Note (e.g. which races you run, how you heard about the club)', 'athletics-membership-race-calendar' ), 'type' => 'textarea' ), $athclub_values['note'] ?? '', '', 'athclub-apply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo Blocks::field( 'athclub_public', $athclub_fields['athclub_public'], $athclub_values['athclub_public'] ?? '', '', 'athclub-apply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$athclub_consent = $athclub_privacy
				/* translators: %s: link to the privacy policy. */
				? sprintf( __( 'I agree that the club processes my data to keep its register of members, as described in the <a href="%s">privacy policy</a>.', 'athletics-membership-race-calendar' ), esc_url( $athclub_privacy ) )
				: __( 'I agree that the club processes my data to keep its register of members.', 'athletics-membership-race-calendar' );
			echo Blocks::field( 'consent', array( 'label' => $athclub_consent, 'type' => 'checkbox', 'required' => true ), $athclub_values['consent'] ?? '', $athclub_errors['consent'] ?? '', 'athclub-apply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</fieldset>

		<div class="c-form__hp" aria-hidden="true">
			<label for="athclub-website"><?php esc_html_e( 'Website', 'athletics-membership-race-calendar' ); ?></label>
			<input type="text" id="athclub-website" name="athclub_website" tabindex="-1" autocomplete="off">
		</div>
		<input type="hidden" name="athclub_started" value="<?php echo esc_attr( (string) time() ); ?>">
		<?php wp_nonce_field( Applications::ACTION, 'athclub_apply_nonce' ); ?>

		<div class="c-form__actions">
			<button type="submit" class="c-form__submit wp-element-button"><?php esc_html_e( 'Send application', 'athletics-membership-race-calendar' ); ?></button>
			<p class="c-form__hint"><?php esc_html_e( 'Fields marked with an asterisk (*) are required. The club reviews your application and replies by email.', 'athletics-membership-race-calendar' ); ?></p>
		</div>
	</form>
</div>
