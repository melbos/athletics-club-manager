<?php
/**
 * Admin screens under "Članovi": members (with this year's fee), applications, payments, settings,
 * and the export of the register of members.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Admin;

use AthleticsClubManager\Applications;
use AthleticsClubManager\Contracts\Registrable;
use AthleticsClubManager\Fields;
use AthleticsClubManager\Install;
use AthleticsClubManager\Members;
use AthleticsClubManager\Payments;
use AthleticsClubManager\Settings;

defined( 'ABSPATH' ) || exit;

final class Menu implements Registrable {

	private const CAP = Install::CAPABILITY;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'scripts' ) );
		foreach ( array( 'approve', 'reject', 'add_payment', 'delete_payment', 'save_settings', 'export', 'import_races' ) as $action ) {
			add_action( 'admin_post_athclub_' . $action, array( $this, $action ) );
		}
	}

	public function menu(): void {
		$pending = count( Applications::pending() );
		$bubble  = $pending ? sprintf( ' <span class="awaiting-mod">%d</span>', $pending ) : '';

		add_menu_page( __( 'Members', 'athletics-membership-race-calendar' ), __( 'Members', 'athletics-membership-race-calendar' ) . $bubble, self::CAP, 'athclub-members', array( $this, 'members_page' ), 'dashicons-groups', 26 );
		add_submenu_page( 'athclub-members', __( 'Members', 'athletics-membership-race-calendar' ), __( 'All members', 'athletics-membership-race-calendar' ), self::CAP, 'athclub-members', array( $this, 'members_page' ) );
		add_submenu_page( 'athclub-members', __( 'Membership applications', 'athletics-membership-race-calendar' ), __( 'Applications', 'athletics-membership-race-calendar' ) . $bubble, self::CAP, 'athclub-applications', array( $this, 'applications_page' ) );
		add_submenu_page( 'athclub-members', __( 'Fee payments', 'athletics-membership-race-calendar' ), __( 'Payments', 'athletics-membership-race-calendar' ), self::CAP, 'athclub-payments', array( $this, 'payments_page' ) );
		add_submenu_page( 'athclub-members', __( 'Membership settings', 'athletics-membership-race-calendar' ), __( 'Settings', 'athletics-membership-race-calendar' ), self::CAP, 'athclub-settings', array( $this, 'settings_page' ) );
	}

	/** The payments screen fills in the amount when a member is chosen. */
	public function scripts(): void {
		if ( 'athclub-payments' !== sanitize_key( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$file = 'public/js/payments.js';
		wp_enqueue_script( 'athclub-payments', plugins_url( $file, ATHCLUB_FILE ), array(), (string) filemtime( plugin_dir_path( ATHCLUB_FILE ) . $file ), true );
	}

	// ---- pages ------------------------------------------------------------------------------------

	public function members_page(): void {
		$year   = (int) current_time( 'Y' );
		$status = isset( $_GET['status'] ) && 'former' === $_GET['status'] ? Members::STATUS_FORMER : Members::STATUS_ACTIVE; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter = sanitize_key( $_GET['fee'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paid   = Payments::totals_for_year( $year );
		$types  = Fields::membership_types();
		$rows   = array();
		foreach ( Members::all( $status ) as $user ) {
			$fee     = Members::fee( $user->ID );
			$has     = $paid[ $user->ID ] ?? 0.0;
			$is_paid = $has >= $fee && $fee > 0;
			if ( ( 'paid' === $filter && ! $is_paid ) || ( 'unpaid' === $filter && $is_paid ) ) {
				continue;
			}
			$rows[] = array( $user, Members::get( $user->ID ), $fee, $has, $is_paid );
		}
		$this->open( __( 'Members', 'athletics-membership-race-calendar' ) );
		$base = admin_url( 'admin.php?page=athclub-members' );
		?>
		<p class="subsubsub">
			<a href="<?php echo esc_url( $base ); ?>"<?php echo Members::STATUS_ACTIVE === $status && '' === $filter ? ' class="current"' : ''; ?>><?php esc_html_e( 'Active', 'athletics-membership-race-calendar' ); ?></a> |
			<a href="<?php echo esc_url( add_query_arg( 'fee', 'unpaid', $base ) ); ?>"<?php echo 'unpaid' === $filter ? ' class="current"' : ''; ?>>
				<?php /* translators: %d: year. */ echo esc_html( sprintf( __( 'Not paid for %d', 'athletics-membership-race-calendar' ), $year ) ); ?></a> |
			<a href="<?php echo esc_url( add_query_arg( 'fee', 'paid', $base ) ); ?>"<?php echo 'paid' === $filter ? ' class="current"' : ''; ?>>
				<?php /* translators: %d: year. */ echo esc_html( sprintf( __( 'Paid for %d', 'athletics-membership-race-calendar' ), $year ) ); ?></a> |
			<a href="<?php echo esc_url( add_query_arg( 'status', 'former', $base ) ); ?>"<?php echo Members::STATUS_FORMER === $status ? ' class="current"' : ''; ?>><?php esc_html_e( 'Former members', 'athletics-membership-race-calendar' ); ?></a>
		</p>
		<p style="float:right"><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=athclub_export' ), 'athclub_export' ) ); ?>"><?php esc_html_e( 'Export register of members (CSV)', 'athletics-membership-race-calendar' ); ?></a></p>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Name', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Email', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Phone', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Category', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Membership type', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php /* translators: %d: year. */ echo esc_html( sprintf( __( 'Membership fee %d', 'athletics-membership-race-calendar' ), $year ) ); ?></th>
				<th><?php esc_html_e( 'Member since', 'athletics-membership-race-calendar' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'No members.', 'athletics-membership-race-calendar' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as [ $user, $m, $fee, $has, $is_paid ] ) : ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->display_name ); ?></a></strong></td>
					<td><a href="mailto:<?php echo esc_attr( $m['email'] ); ?>"><?php echo esc_html( $m['email'] ); ?></a></td>
					<td><?php echo esc_html( $m['athclub_phone'] ); ?></td>
					<td><?php echo esc_html( Members::category( $m['athclub_birth_date'] ) ); ?></td>
					<td><?php echo esc_html( $types[ $m['type'] ] ?? '' ); ?></td>
					<td>
						<?php if ( $is_paid ) : ?>
							<span style="color:#008a20">✔ <?php echo esc_html( Payments::money( $has ) ); ?></span>
						<?php else : ?>
							<span style="color:#b32d2e"><?php echo esc_html( $has > 0 ? sprintf( /* translators: 1: paid, 2: fee. */ __( '%1$s on %2$s', 'athletics-membership-race-calendar' ), Payments::money( $has ), Payments::money( $fee ) ) : __( 'Not paid', 'athletics-membership-race-calendar' ) ); ?></span>
							– <a href="<?php echo esc_url( admin_url( 'admin.php?page=athclub-payments&user=' . $user->ID ) ); ?>"><?php esc_html_e( 'record payment', 'athletics-membership-race-calendar' ); ?></a>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $m['joined'] ? mysql2date( get_option( 'date_format' ), $m['joined'] ) : '' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$this->close();
	}

	public function applications_page(): void {
		$this->open( __( 'Membership applications', 'athletics-membership-race-calendar' ) );
		$apps   = Applications::pending();
		$fields = Fields::profile();
		$types  = Fields::membership_types();
		if ( ! $apps ) {
			echo '<p>' . esc_html__( 'No new applications.', 'athletics-membership-race-calendar' ) . '</p>';
		}
		foreach ( $apps as $app ) {
			$v = Applications::values( $app->ID );
			?>
			<div class="card" style="max-width:760px">
				<h2><?php echo esc_html( $app->post_title ); ?></h2>
				<p><?php /* translators: %s: date. */ echo esc_html( sprintf( __( 'Sent: %s', 'athletics-membership-race-calendar' ), get_the_date( get_option( 'date_format' ) . ' H:i', $app ) ) ); ?></p>
				<table class="form-table" role="presentation"><tbody>
					<tr><th><?php esc_html_e( 'Email', 'athletics-membership-race-calendar' ); ?></th><td><?php echo esc_html( $v['email'] ?? '' ); ?></td></tr>
					<?php foreach ( $fields as $key => $field ) : ?>
						<?php
						if ( in_array( $key, array( 'first_name', 'last_name' ), true ) ) {
							continue;
						}
						$value = $v[ $key ] ?? '';
						if ( 'select' === $field['type'] ) {
							$value = $field['options'][ $value ] ?? $value;
						} elseif ( 'checkbox' === $field['type'] ) {
							$value = '1' === $value ? __( 'Yes', 'athletics-membership-race-calendar' ) : __( 'No', 'athletics-membership-race-calendar' );
						}
						?>
						<tr><th><?php echo esc_html( 'checkbox' === $field['type'] ? __( 'On the public list', 'athletics-membership-race-calendar' ) : $field['label'] ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
					<?php endforeach; ?>
					<tr><th><?php esc_html_e( 'Membership type', 'athletics-membership-race-calendar' ); ?></th><td><?php echo esc_html( $types[ $v['type'] ?? '' ] ?? '' ); ?></td></tr>
					<?php if ( ! empty( $v['note'] ) ) : ?>
						<tr><th><?php esc_html_e( 'Note', 'athletics-membership-race-calendar' ); ?></th><td><?php echo nl2br( esc_html( $v['note'] ) ); ?></td></tr>
					<?php endif; ?>
				</tbody></table>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=athclub_approve&id=' . $app->ID ), 'athclub_approve_' . $app->ID ) ); ?>"><?php esc_html_e( 'Approve and send access', 'athletics-membership-race-calendar' ); ?></a>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=athclub_reject&id=' . $app->ID ), 'athclub_reject_' . $app->ID ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Reject the application? Its data will be deleted.', 'athletics-membership-race-calendar' ) ); ?>');"><?php esc_html_e( 'Reject', 'athletics-membership-race-calendar' ); ?></a>
				</p>
			</div>
			<?php
		}
		$this->close();
	}

	public function payments_page(): void {
		$this->open( __( 'Fee payments', 'athletics-membership-race-calendar' ) );
		$selected = absint( $_GET['user'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$members  = Members::all( '' );
		$year     = (int) current_time( 'Y' );
		?>
		<h2><?php esc_html_e( 'New payment', 'athletics-membership-race-calendar' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="athclub_add_payment">
			<?php wp_nonce_field( 'athclub_add_payment' ); ?>
			<table class="form-table" role="presentation"><tbody>
				<tr><th><label for="athclub-user"><?php esc_html_e( 'Member', 'athletics-membership-race-calendar' ); ?></label></th><td>
					<select id="athclub-user" name="user" required>
						<option value=""><?php esc_html_e( '– choose –', 'athletics-membership-race-calendar' ); ?></option>
						<?php foreach ( $members as $user ) : ?>
							<option value="<?php echo esc_attr( (string) $user->ID ); ?>" data-fee="<?php echo esc_attr( (string) Members::fee( $user->ID ) ); ?>"<?php selected( $selected, $user->ID ); ?>><?php echo esc_html( $user->last_name . ' ' . $user->first_name ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
				<tr><th><label for="athclub-year"><?php esc_html_e( 'Fee for the year', 'athletics-membership-race-calendar' ); ?></label></th><td><input id="athclub-year" type="number" name="year" min="2000" max="<?php echo esc_attr( (string) ( $year + 1 ) ); ?>" value="<?php echo esc_attr( (string) $year ); ?>" required></td></tr>
				<tr><th><label for="athclub-amount"><?php esc_html_e( 'Amount', 'athletics-membership-race-calendar' ); ?></label></th><td><input id="athclub-amount" type="text" inputmode="decimal" name="amount" value="<?php echo esc_attr( $selected ? number_format( Members::fee( $selected ), 2, ',', '' ) : '' ); ?>" required></td></tr>
				<tr><th><label for="athclub-date"><?php esc_html_e( 'Payment date', 'athletics-membership-race-calendar' ); ?></label></th><td><input id="athclub-date" type="date" name="paid_on" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" required></td></tr>
				<tr><th><label for="athclub-note"><?php esc_html_e( 'Note', 'athletics-membership-race-calendar' ); ?></label></th><td><input id="athclub-note" type="text" class="regular-text" name="note" placeholder="<?php esc_attr_e( 'e.g. cash, bank transfer', 'athletics-membership-race-calendar' ); ?>"></td></tr>
			</tbody></table>
			<?php submit_button( __( 'Save payment', 'athletics-membership-race-calendar' ) ); ?>
		</form>
		<h2><?php esc_html_e( 'Latest payments', 'athletics-membership-race-calendar' ); ?></h2>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Member', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Year', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Amount', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Payment date', 'athletics-membership-race-calendar' ); ?></th>
				<th><?php esc_html_e( 'Note', 'athletics-membership-race-calendar' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php $recent = Payments::recent(); ?>
			<?php if ( ! $recent ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No payments yet.', 'athletics-membership-race-calendar' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $recent as $p ) : ?>
				<?php $user = get_userdata( (int) $p->user_id ); ?>
				<tr>
					<td><?php echo $user ? '<a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html( $user->display_name ) . '</a>' : '–'; ?></td>
					<td><?php echo esc_html( (string) $p->fee_year ); ?></td>
					<td><?php echo esc_html( Payments::money( (float) $p->amount ) ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $p->paid_on ) ); ?></td>
					<td><?php echo esc_html( $p->note ); ?></td>
					<td><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=athclub_delete_payment&id=' . $p->id ), 'athclub_delete_payment_' . $p->id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this payment?', 'athletics-membership-race-calendar' ) ); ?>');"><?php esc_html_e( 'Delete', 'athletics-membership-race-calendar' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$this->close();
	}

	public function settings_page(): void {
		$s = Settings::all();
		$this->open( __( 'Membership settings', 'athletics-membership-race-calendar' ) );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="athclub_save_settings">
			<?php wp_nonce_field( 'athclub_save_settings' ); ?>
			<table class="form-table" role="presentation"><tbody>
				<?php foreach ( Fields::membership_types() as $type => $label ) : ?>
					<tr><th><label for="athclub-fee-<?php echo esc_attr( $type ); ?>"><?php /* translators: %s: membership type. */ echo esc_html( sprintf( __( 'Annual fee: %s', 'athletics-membership-race-calendar' ), $label ) ); ?></label></th>
					<td><input id="athclub-fee-<?php echo esc_attr( $type ); ?>" type="text" inputmode="decimal" name="fees[<?php echo esc_attr( $type ); ?>]" value="<?php echo esc_attr( number_format( $s['fees'][ $type ] ?? 0, 2, ',', '' ) ); ?>"></td></tr>
				<?php endforeach; ?>
				<tr><th><label for="athclub-profile-page"><?php esc_html_e( 'Member profile page', 'athletics-membership-race-calendar' ); ?></label></th><td>
					<?php
					wp_dropdown_pages(
						array(
							'name'              => 'profile_page',
							'id'                => 'athclub-profile-page',
							'selected'          => $s['profile_page'], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							'show_option_none'  => esc_html__( '– profile in the admin –', 'athletics-membership-race-calendar' ),
							'option_none_value' => '0',
						)
					);
					?>
					<p class="description"><?php esc_html_e( 'The page with the Member profile block. Members land on it after logging in, and the welcome email links to it.', 'athletics-membership-race-calendar' ); ?></p></td></tr>
				<tr><th><label for="athclub-notify"><?php esc_html_e( 'Email for new applications', 'athletics-membership-race-calendar' ); ?></label></th><td><input id="athclub-notify" type="email" class="regular-text" name="notify_email" value="<?php echo esc_attr( $s['notify_email'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>"></td></tr>
			</tbody></table>

			<h2><?php esc_html_e( 'Race calendar', 'athletics-membership-race-calendar' ); ?></h2>
			<p><?php esc_html_e( 'Races are imported once a day from the portals you turn on. The same race on several portals becomes one race, with a link to each portal.', 'athletics-membership-race-calendar' ); ?></p>
			<p><?php esc_html_e( 'Import only from a portal that allows it: ask the portal first, then confirm its permission here. A portal is imported only when it is turned on and its permission is confirmed. Nothing is imported until you do this; races the club adds itself need no portal.', 'athletics-membership-race-calendar' ); ?></p>
			<table class="widefat striped" style="max-width:960px">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Import', 'athletics-membership-race-calendar' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Portal', 'athletics-membership-race-calendar' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Permission', 'athletics-membership-race-calendar' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Remove', 'athletics-membership-race-calendar' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( \AthleticsClubManager\Races\Races::sources() as $slug => $source ) : ?>
					<?php $custom = $source instanceof \AthleticsClubManager\Races\Sources\CustomSource; ?>
					<tr>
						<td><input type="checkbox" id="athclub-source-<?php echo esc_attr( $slug ); ?>" name="race_sources[]" value="<?php echo esc_attr( $slug ); ?>"<?php checked( in_array( $slug, $s['race_sources'], true ) ); ?>></td>
						<td><label for="athclub-source-<?php echo esc_attr( $slug ); ?>"><strong><?php echo esc_html( $source->label() ); ?></strong></label><br>
							<a href="<?php echo esc_url( $custom ? $source->address() : $source->url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $custom ? $source->address() : (string) wp_parse_url( $source->url(), PHP_URL_HOST ) ); ?></a>
							<?php if ( $custom ) : ?>
								<br><span class="description"><?php echo esc_html( \AthleticsClubManager\Races\Sources\CustomSource::formats()[ $source->format() ] ?? '' ); ?></span>
							<?php endif; ?>
						</td>
						<td><label><input type="checkbox" name="race_permissions[]" value="<?php echo esc_attr( $slug ); ?>"<?php checked( in_array( $slug, $s['race_permissions'], true ) ); ?>> <?php esc_html_e( 'The club has this portal\'s permission to import its race list', 'athletics-membership-race-calendar' ); ?></label>
							<?php if ( in_array( $slug, $s['race_sources'], true ) && ! in_array( $slug, $s['race_permissions'], true ) ) : ?>
								<br><span style="color:#b32d2e"><?php esc_html_e( 'Not imported until the permission is confirmed.', 'athletics-membership-race-calendar' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( $custom ) : ?>
								<label><input type="checkbox" name="race_portal_remove[]" value="<?php echo esc_attr( $slug ); ?>"> <?php esc_html_e( 'Remove', 'athletics-membership-race-calendar' ); ?></label>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'Add a portal', 'athletics-membership-race-calendar' ); ?></h3>
			<p><?php esc_html_e( 'Any portal that publishes its races in a standard format: an iCalendar feed, schema.org events in its pages, or another club site running this plugin.', 'athletics-membership-race-calendar' ); ?></p>
			<table class="form-table" role="presentation"><tbody>
				<tr><th><label for="athclub-new-portal-label"><?php esc_html_e( 'Portal name', 'athletics-membership-race-calendar' ); ?></label></th><td><input id="athclub-new-portal-label" type="text" class="regular-text" name="new_portal[label]"></td></tr>
				<tr><th><label for="athclub-new-portal-url"><?php esc_html_e( 'Address', 'athletics-membership-race-calendar' ); ?></label></th><td><input id="athclub-new-portal-url" type="url" class="regular-text" name="new_portal[url]" placeholder="https://"></td></tr>
				<tr><th><label for="athclub-new-portal-format"><?php esc_html_e( 'Format', 'athletics-membership-race-calendar' ); ?></label></th><td><select id="athclub-new-portal-format" name="new_portal[format]">
					<?php foreach ( \AthleticsClubManager\Races\Sources\CustomSource::formats() as $format => $label ) : ?>
						<option value="<?php echo esc_attr( $format ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			</tbody></table>

			<table class="form-table" role="presentation"><tbody>
				<tr><th><label for="athclub-race-months"><?php esc_html_e( 'Months ahead', 'athletics-membership-race-calendar' ); ?></label></th><td><input id="athclub-race-months" type="number" min="1" max="24" name="race_months" value="<?php echo esc_attr( (string) $s['race_months'] ); ?>"></td></tr>
			</tbody></table>
			<?php submit_button(); ?>
		</form>
		<?php $log = get_option( \AthleticsClubManager\Races\Importer::LOG ); ?>
		<h2><?php esc_html_e( 'Last race import', 'athletics-membership-race-calendar' ); ?></h2>
		<?php if ( is_array( $log ) ) : ?>
			<p><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' H:i', (int) $log['time'] ) ); ?></p>
			<ul>
				<?php foreach ( (array) $log['sources'] as $slug => $row ) : ?>
					<li><strong><?php echo esc_html( \AthleticsClubManager\Races\Races::sources()[ $slug ]?->label() ?? $slug ); ?>:</strong>
						<?php echo esc_html( $row['error'] ? sprintf( /* translators: %s: error. */ __( 'error – %s', 'athletics-membership-race-calendar' ), $row['error'] ) : sprintf( /* translators: 1: races found, 2: new races. */ __( '%1$d races, %2$d new', 'athletics-membership-race-calendar' ), $row['found'], $row['new'] ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p><?php esc_html_e( 'No races imported yet.', 'athletics-membership-race-calendar' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="athclub_import_races">
			<?php wp_nonce_field( 'athclub_import_races' ); ?>
			<?php submit_button( __( 'Import races now', 'athletics-membership-race-calendar' ), 'secondary' ); ?>
		</form>
		<?php
		$this->close();
	}

	public function import_races(): void {
		$this->check( 'athclub_import_races' );
		$found = 0;
		$errors = array();
		foreach ( \AthleticsClubManager\Races\Importer::run() as $slug => $row ) {
			$found += $row['found'];
			if ( $row['error'] ) {
				$errors[] = $slug;
			}
		}
		/* translators: %d: number of races. */
		$message = sprintf( __( '%d races imported.', 'athletics-membership-race-calendar' ), $found ) . ( $errors ? ' ' . __( 'Some portals did not answer, see the list below.', 'athletics-membership-race-calendar' ) : '' );
		$this->back( 'athclub-settings', $message, (bool) $errors && ! $found );
	}

	// ---- actions ----------------------------------------------------------------------------------
	// Each action calls check() first, which checks the capability and the nonce
	// (check_admin_referer), so the request values read below are already verified.
	// phpcs:disable WordPress.Security.NonceVerification

	public function approve(): void {
		$id = absint( $_GET['id'] ?? 0 );
		$this->check( 'athclub_approve_' . $id );
		$result = Applications::approve( $id );
		$this->back( 'athclub-applications', is_wp_error( $result ) ? $result->get_error_message() : __( 'The application is approved. The member got an email with access.', 'athletics-membership-race-calendar' ), is_wp_error( $result ) );
	}

	public function reject(): void {
		$id = absint( $_GET['id'] ?? 0 );
		$this->check( 'athclub_reject_' . $id );
		Applications::reject( $id );
		$this->back( 'athclub-applications', __( 'The application is rejected and deleted.', 'athletics-membership-race-calendar' ) );
	}

	public function add_payment(): void {
		$this->check( 'athclub_add_payment' );
		$user    = absint( $_POST['user'] ?? 0 );
		$year    = absint( $_POST['year'] ?? 0 );
		$amount  = (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['amount'] ?? '' ) ) );
		$paid_on = sanitize_text_field( wp_unslash( $_POST['paid_on'] ?? '' ) );
		$note    = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );
		if ( ! Members::is_member( $user ) || $year < 2000 || $amount <= 0 || ! \DateTimeImmutable::createFromFormat( '!Y-m-d', $paid_on ) ) {
			$this->back( 'athclub-payments', __( 'The payment was not saved: check the member, year, amount and date.', 'athletics-membership-race-calendar' ), true );
		}
		Payments::add( $user, $year, $amount, $paid_on, $note );
		$this->back( 'athclub-payments', __( 'The payment is saved.', 'athletics-membership-race-calendar' ) );
	}

	public function delete_payment(): void {
		$id = absint( $_GET['id'] ?? 0 );
		$this->check( 'athclub_delete_payment_' . $id );
		Payments::delete( $id );
		$this->back( 'athclub-payments', __( 'The payment is deleted.', 'athletics-membership-race-calendar' ) );
	}

	public function save_settings(): void {
		$this->check( 'athclub_save_settings' );
		Settings::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in Settings::save().
		$this->back( 'athclub-settings', __( 'Settings saved.', 'athletics-membership-race-calendar' ) );
	}

	/**
	 * The register of members as CSV (Zakon o udrugama: name, OIB, date of birth, joined, category, left).
	 */
	public function export(): void {
		$this->check( 'athclub_export' );
		$types = Fields::membership_types();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=popis-clanova-' . current_time( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM, so Excel reads UTF-8.
		fputcsv( $out, array( __( 'Last name', 'athletics-membership-race-calendar' ), __( 'First name', 'athletics-membership-race-calendar' ), __( 'Personal ID number', 'athletics-membership-race-calendar' ), __( 'Date of birth', 'athletics-membership-race-calendar' ), __( 'Gender', 'athletics-membership-race-calendar' ), __( 'Address', 'athletics-membership-race-calendar' ), __( 'Town', 'athletics-membership-race-calendar' ), __( 'Email', 'athletics-membership-race-calendar' ), __( 'Phone', 'athletics-membership-race-calendar' ), __( 'Membership category', 'athletics-membership-race-calendar' ), __( 'Date joined', 'athletics-membership-race-calendar' ), __( 'Date left', 'athletics-membership-race-calendar' ), __( 'Status', 'athletics-membership-race-calendar' ) ), ';' );
		foreach ( Members::all( '' ) as $user ) {
			$m = Members::get( $user->ID );
			fputcsv( $out, array( $m['last_name'], $m['first_name'], $m['athclub_oib'], $m['athclub_birth_date'], $m['athclub_gender'], $m['athclub_address'], $m['athclub_city'], $m['email'], $m['athclub_phone'], $types[ $m['type'] ] ?? '', $m['joined'], $m['left'], Members::STATUS_FORMER === $m['status'] ? 'bivši član' : 'aktivan' ), ';' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	// ---- helpers ----------------------------------------------------------------------------------

	// phpcs:enable WordPress.Security.NonceVerification

	private function check( string $nonce ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'athletics-membership-race-calendar' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	private function back( string $page, string $message, bool $error = false ): void {
		set_transient( 'athclub_notice_' . get_current_user_id(), array( $message, $error ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . $page ) );
		exit;
	}

	private function open( string $title ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'athletics-membership-race-calendar' ), 403 );
		}
		echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1>';
		$notice = get_transient( 'athclub_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'athclub_notice_' . get_current_user_id() );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $notice[1] ? 'error' : 'success', esc_html( $notice[0] ) );
		}
	}

	private function close(): void {
		echo '</div>';
	}
}
