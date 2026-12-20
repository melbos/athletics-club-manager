<?php
/**
 * Club settings: fee of each membership type, the profile page, who gets new sign-ups, and the
 * race portals: which ones the club turned on, which ones it has permission to import from, and
 * the portals it added itself.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'athclub_settings';

	/**
	 * @return array{fees: array<string, float>, profile_page: int, notify_email: string, race_sources: string[], race_permissions: string[], race_portals: array<int, array{slug: string, label: string, url: string, format: string}>, race_months: int}
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'fees'         => array_merge( array( 'active' => 60.0, 'reduced' => 30.0 ), (array) ( $saved['fees'] ?? array() ) ),
			'profile_page' => (int) ( $saved['profile_page'] ?? 0 ),
			'notify_email' => (string) ( $saved['notify_email'] ?? '' ),
			'race_sources'     => array_values( (array) ( $saved['race_sources'] ?? array() ) ),
			'race_permissions' => array_values( (array) ( $saved['race_permissions'] ?? array() ) ),
			'race_portals'     => array_values( array_filter( (array) ( $saved['race_portals'] ?? array() ), 'is_array' ) ),
			'race_months'      => max( 1, min( 24, (int) ( $saved['race_months'] ?? 12 ) ) ),
		);
	}

	/**
	 * Portals races are imported from: turned on, and the club confirmed it has the portal's permission.
	 *
	 * @return string[] Source slugs.
	 */
	public static function importing(): array {
		$s = self::all();
		return array_values( array_intersect( $s['race_sources'], $s['race_permissions'] ) );
	}

	public static function fee( string $type ): float {
		return (float) ( self::all()['fees'][ $type ] ?? 0 );
	}

	/**
	 * Address of the page with the member profile block (falls back to the admin profile).
	 */
	public static function profile_url(): string {
		$page = self::all()['profile_page'];
		return $page && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : admin_url( 'profile.php' );
	}

	/**
	 * Who is told about a new sign-up: the address in Settings, else the site's admin email.
	 */
	public static function notify_email(): string {
		$email = self::all()['notify_email'];
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * @param array<string, mixed> $values Raw values (unslashed).
	 */
	public static function save( array $values ): void {
		$fees = array();
		foreach ( array_keys( Fields::membership_types() ) as $type ) {
			$fees[ $type ] = max( 0, round( (float) str_replace( ',', '.', (string) ( $values['fees'][ $type ] ?? 0 ) ), 2 ) );
		}
		// Portals the club added: keep those not marked for removal, then add the new one.
		$remove  = array_map( 'sanitize_key', (array) ( $values['race_portal_remove'] ?? array() ) );
		$portals = array_values( array_filter( self::all()['race_portals'], static fn( array $p ): bool => ! in_array( $p['slug'], $remove, true ) ) );
		$new     = (array) ( $values['new_portal'] ?? array() );
		$label   = sanitize_text_field( (string) ( $new['label'] ?? '' ) );
		$url     = esc_url_raw( (string) ( $new['url'] ?? '' ), array( 'https', 'http' ) );
		$format  = sanitize_key( (string) ( $new['format'] ?? '' ) );
		if ( '' !== $label && '' !== $url && isset( \AthleticsClubManager\Races\Sources\CustomSource::formats()[ $format ] ) ) {
			$slug  = 'custom-' . sanitize_title( $label );
			$taken = array_merge( array_keys( \AthleticsClubManager\Races\Races::sources() ), array_column( $portals, 'slug' ) );
			for ( $i = 2; in_array( $slug, $taken, true ); $i++ ) {
				$slug = 'custom-' . sanitize_title( $label ) . '-' . $i;
			}
			$portals[] = array( 'slug' => $slug, 'label' => $label, 'url' => $url, 'format' => $format );
		}
		$sources = \AthleticsClubManager\Races\Races::sources( $portals );

		update_option(
			self::OPTION,
			array(
				'fees'         => $fees,
				'profile_page' => absint( $values['profile_page'] ?? 0 ),
				'notify_email' => sanitize_email( (string) ( $values['notify_email'] ?? '' ) ),
				'race_sources'     => array_values( array_intersect( array_keys( $sources ), array_map( 'sanitize_key', (array) ( $values['race_sources'] ?? array() ) ) ) ),
				'race_permissions' => array_values( array_intersect( array_keys( $sources ), array_map( 'sanitize_key', (array) ( $values['race_permissions'] ?? array() ) ) ) ),
				'race_portals'     => $portals,
				'race_months'      => max( 1, min( 24, absint( $values['race_months'] ?? 12 ) ) ),
			)
		);
	}
}
