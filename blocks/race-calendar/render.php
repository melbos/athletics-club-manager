<?php
/**
 * Race calendar: upcoming races by month, the portals to register at, and the club's members
 * who go. The buttons use the REST API (view.js); everything else works without JavaScript.
 *
 * @package AthleticsClubManager
 *
 * @var array<string, mixed> $attributes
 */

declare( strict_types = 1 );

use AthleticsClubManager\Install;
use AthleticsClubManager\Members;
use AthleticsClubManager\Races\Api;
use AthleticsClubManager\Races\Races;
use AthleticsClubManager\Settings;

defined( 'ABSPATH' ) || exit;

$athclub_settings = Settings::all();
$athclub_months   = (int) ( $attributes['months'] ?? 0 ) ?: $athclub_settings['race_months'];
$athclub_variant  = 'compact' === ( $attributes['variant'] ?? '' ) ? 'compact' : 'list';
$athclub_today    = current_time( 'Y-m-d' );
$athclub_until    = ( new DateTimeImmutable( $athclub_today ) )->modify( '+' . $athclub_months . ' months' )->format( 'Y-m-d' );
$athclub_races    = Api::prepare_many( Races::between( $athclub_today, $athclub_until ) );
$athclub_user     = get_current_user_id();
$athclub_member   = $athclub_user && Members::is_member( $athclub_user );
$athclub_names    = $athclub_member || current_user_can( Install::CAPABILITY );

/**
 * Month heading, e.g. "December 2026" (the month name in the site's language, capitalised).
 */
$athclub_month_title = static function ( string $key ): string {
	$title = wp_date( _x( 'F Y', 'race calendar month', 'athletics-membership-race-calendar' ), (int) strtotime( $key . '-15' ) );
	return mb_strtoupper( mb_substr( $title, 0, 1 ) ) . mb_substr( $title, 1 );
};
/* translators: day of the month of a race, PHP date format. */
$athclub_day_format = _x( 'j', 'race day', 'athletics-membership-race-calendar' );

$athclub_by_month = array();
foreach ( $athclub_races as $athclub_race ) {
	$athclub_by_month[ substr( $athclub_race['date'], 0, 7 ) ][] = $athclub_race;
}

$athclub_wrapper = get_block_wrapper_attributes(
	array(
		'class'        => 'c-race-calendar c-race-calendar--' . $athclub_variant . ' js-race-calendar',
		'data-api'     => esc_url_raw( rest_url( Api::NS . '/races/' ) ),
		'data-nonce'   => $athclub_member ? wp_create_nonce( 'wp_rest' ) : '',
		/* translators: %s: names of members. */
		'data-label-members' => __( 'Going from the club: %s', 'athletics-membership-race-calendar' ),
		/* translators: %d: number of members (1). */
		'data-label-one'     => _n( '%d club member is going', '%d club members are going', 1, 'athletics-membership-race-calendar' ),
		/* translators: %d: number of members (several). */
		'data-label-many'    => _n( '%d club member is going', '%d club members are going', 5, 'athletics-membership-race-calendar' ),
		/* translators: %s: error message. */
		'data-label-error'   => __( 'That did not work: %s', 'athletics-membership-race-calendar' ),
	)
);

/**
 * Text of the club line under a race.
 *
 * @param array<string, mixed> $race Race.
 */
$athclub_club_line = static function ( array $race ) use ( $athclub_names ): string {
	if ( ! $race['club_count'] ) {
		return '';
	}
	if ( $athclub_names && $race['club_members'] ) {
		$names = array_map( static fn( $m ) => $m['name'] . ( $m['distance'] ? ' (' . $m['distance'] . ')' : '' ), $race['club_members'] );
		/* translators: %s: names of members. */
		return sprintf( __( 'Going from the club: %s', 'athletics-membership-race-calendar' ), implode( ', ', $names ) );
	}
	/* translators: %d: number of members. */
	return sprintf( _n( '%d club member is going', '%d club members are going', $race['club_count'], 'athletics-membership-race-calendar' ), $race['club_count'] );
};
?>
<div <?php echo $athclub_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( ! empty( $attributes['showFilters'] ) && $athclub_races ) : ?>
		<form class="c-race-calendar__filters" role="search" onsubmit="return false">
			<label class="c-race-calendar__filter c-race-calendar__filter--search">
				<span class="c-race-calendar__filter-label"><?php esc_html_e( 'Search races or places', 'athletics-membership-race-calendar' ); ?></span>
				<input type="search" class="c-race-calendar__input js-race-search" placeholder="<?php esc_attr_e( 'e.g. half marathon, trail', 'athletics-membership-race-calendar' ); ?>">
			</label>
			<label class="c-race-calendar__filter">
				<span class="c-race-calendar__filter-label"><?php esc_html_e( 'Month', 'athletics-membership-race-calendar' ); ?></span>
				<select class="c-race-calendar__input js-race-month">
					<option value=""><?php esc_html_e( 'All months', 'athletics-membership-race-calendar' ); ?></option>
					<?php foreach ( array_keys( $athclub_by_month ) as $athclub_key ) : ?>
						<option value="<?php echo esc_attr( $athclub_key ); ?>"><?php echo esc_html( $athclub_month_title( $athclub_key ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="c-race-calendar__check"><input type="checkbox" class="js-race-open"> <?php esc_html_e( 'Registration open only', 'athletics-membership-race-calendar' ); ?></label>
			<?php if ( $athclub_member ) : ?>
				<label class="c-race-calendar__check"><input type="checkbox" class="js-race-mine"> <?php esc_html_e( 'My races', 'athletics-membership-race-calendar' ); ?></label>
			<?php endif; ?>
			<p class="c-race-calendar__count" aria-live="polite"><span class="js-race-count"><?php echo esc_html( (string) count( $athclub_races ) ); ?></span> <?php esc_html_e( 'races', 'athletics-membership-race-calendar' ); ?></p>
		</form>
	<?php endif; ?>

	<?php if ( ! $athclub_races ) : ?>
		<p class="c-race-calendar__empty"><?php esc_html_e( 'There are no races in the calendar yet.', 'athletics-membership-race-calendar' ); ?></p>
	<?php endif; ?>

	<?php if ( ! $athclub_member ) : ?>
		<p class="c-race-calendar__intro">
			<?php esc_html_e( 'You register for a race on the organiser\'s website (links next to each race).', 'athletics-membership-race-calendar' ); ?>
			<?php
			/* translators: %s: link to the member profile. */
			printf( wp_kses( __( 'Club members can <a href="%s">log in</a> to tell the club which races they are going to.', 'athletics-membership-race-calendar' ), array( 'a' => array( 'href' => array() ) ) ), esc_url( Settings::profile_url() ) );
			?>
		</p>
	<?php endif; ?>

	<?php foreach ( $athclub_by_month as $athclub_key => $athclub_list ) : ?>
		<section class="c-race-calendar__month js-race-section" data-month="<?php echo esc_attr( $athclub_key ); ?>">
			<h2 class="c-race-calendar__month-title"><?php echo esc_html( $athclub_month_title( $athclub_key ) ); ?></h2>
			<ul class="c-race-calendar__list">
				<?php foreach ( $athclub_list as $athclub_race ) : ?>
					<?php
					$athclub_date  = new DateTimeImmutable( $athclub_race['date'] );
					$athclub_days  = $athclub_date->format( $athclub_day_format );
					if ( $athclub_race['end_date'] && $athclub_race['end_date'] !== $athclub_race['date'] ) {
						$athclub_days = $athclub_date->format( $athclub_day_format ) . '–' . ( new DateTimeImmutable( $athclub_race['end_date'] ) )->format( $athclub_day_format );
					}
					$athclub_classes = 'c-race-calendar__race js-race' . ( $athclub_race['club'] ? ' c-race-calendar__race--club' : '' ) . ( $athclub_race['my_signup'] ? ' is-going' : '' );
					?>
					<li class="<?php echo esc_attr( $athclub_classes ); ?>" data-id="<?php echo esc_attr( (string) $athclub_race['id'] ); ?>" data-status="<?php echo esc_attr( $athclub_race['status'] ); ?>" data-search="<?php echo esc_attr( mb_strtolower( remove_accents( $athclub_race['name'] . ' ' . $athclub_race['place'] . ' ' . $athclub_race['kind'] . ' ' . implode( ' ', $athclub_race['distances'] ) ) ) ); ?>">
						<time class="c-race-calendar__date" datetime="<?php echo esc_attr( $athclub_race['date'] ); ?>">
							<span class="c-race-calendar__day"><?php echo esc_html( $athclub_days ); ?></span>
							<span class="c-race-calendar__weekday"><?php echo esc_html( wp_date( 'D', $athclub_date->getTimestamp(), new DateTimeZone( 'UTC' ) ) ); ?></span>
						</time>
						<div class="c-race-calendar__body">
							<h3 class="c-race-calendar__name">
								<?php if ( $athclub_race['club'] ) : ?><span class="c-race-calendar__badge"><?php esc_html_e( 'Club race', 'athletics-membership-race-calendar' ); ?></span><?php endif; ?>
								<?php echo esc_html( $athclub_race['name'] ); ?>
							</h3>
							<?php if ( $athclub_race['place'] || $athclub_race['kind'] ) : ?>
								<p class="c-race-calendar__meta"><?php echo esc_html( trim( $athclub_race['place'] . ( $athclub_race['place'] && $athclub_race['kind'] ? ' · ' : '' ) . $athclub_race['kind'] ) ); ?></p>
							<?php endif; ?>
							<?php if ( $athclub_race['distances'] ) : ?>
								<ul class="c-race-calendar__distances"><?php foreach ( $athclub_race['distances'] as $athclub_d ) : ?><li class="c-race-calendar__distance"><?php echo esc_html( $athclub_d ); ?></li><?php endforeach; ?></ul>
							<?php endif; ?>
							<?php if ( $athclub_race['note'] ) : ?>
								<p class="c-race-calendar__note"><?php echo esc_html( $athclub_race['note'] ); ?></p>
							<?php endif; ?>
							<p class="c-race-calendar__club js-race-club"<?php echo $athclub_race['club_count'] ? '' : ' hidden'; ?>><?php echo esc_html( $athclub_club_line( $athclub_race ) ); ?></p>
						</div>
						<div class="c-race-calendar__side">
							<span class="c-race-calendar__status c-race-calendar__status--<?php echo esc_attr( $athclub_race['status'] ?: 'unknown' ); ?>"><?php echo esc_html( Races::status_label( $athclub_race['status'] ) ); ?></span>
							<?php if ( $athclub_race['links'] ) : ?>
								<p class="c-race-calendar__links">
									<?php foreach ( $athclub_race['links'] as $athclub_link ) : ?>
										<a class="c-race-calendar__link" href="<?php echo esc_url( $athclub_link['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $athclub_link['label'] ); ?> <span aria-hidden="true">↗</span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'athletics-membership-race-calendar' ); ?></span></a>
									<?php endforeach; ?>
								</p>
							<?php endif; ?>
							<?php if ( $athclub_member ) : ?>
								<div class="c-race-calendar__signup js-race-signup">
									<?php if ( count( $athclub_race['distances'] ) > 1 ) : ?>
										<label class="screen-reader-text" for="athclub-distance-<?php echo esc_attr( (string) $athclub_race['id'] ); ?>"><?php esc_html_e( 'Distance', 'athletics-membership-race-calendar' ); ?></label>
										<select id="athclub-distance-<?php echo esc_attr( (string) $athclub_race['id'] ); ?>" class="c-race-calendar__input c-race-calendar__input--small js-race-distance">
											<?php foreach ( $athclub_race['distances'] as $athclub_d ) : ?>
												<option<?php selected( $athclub_d, $athclub_race['my_signup']['distance'] ?? '' ); ?>><?php echo esc_html( $athclub_d ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php endif; ?>
									<button type="button" class="c-race-calendar__button js-race-go" data-label-go="<?php esc_attr_e( 'I\'m going', 'athletics-membership-race-calendar' ); ?>" data-label-going="<?php esc_attr_e( 'Going ✓ (cancel)', 'athletics-membership-race-calendar' ); ?>" aria-pressed="<?php echo $athclub_race['my_signup'] ? 'true' : 'false'; ?>">
										<?php echo esc_html( $athclub_race['my_signup'] ? __( 'Going ✓ (cancel)', 'athletics-membership-race-calendar' ) : __( 'I\'m going', 'athletics-membership-race-calendar' ) ); ?>
									</button>
								</div>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endforeach; ?>
	<p class="c-race-calendar__empty js-race-none" hidden><?php esc_html_e( 'No race matches your choice.', 'athletics-membership-race-calendar' ); ?></p>
	<p class="c-race-calendar__sources">
		<?php
		$athclub_labels = array();
		foreach ( Races::sources() as $athclub_slug => $athclub_source ) {
			if ( in_array( $athclub_slug, Settings::importing(), true ) ) {
				$athclub_labels[] = sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $athclub_source->url() ), esc_html( $athclub_source->label() ) );
			}
		}
		/* translators: %s: list of portals. */
		printf( esc_html__( 'Races imported from: %s', 'athletics-membership-race-calendar' ), implode( ', ', $athclub_labels ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
	</p>
</div>
