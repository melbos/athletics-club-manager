<?php
/**
 * One race as a source lists it, before it is saved.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races;

defined( 'ABSPATH' ) || exit;

final class RaceData {

	public const OPEN    = 'open';
	public const CLOSED  = 'closed';
	public const SOON    = 'soon';
	public const UNKNOWN = '';

	/**
	 * @param string   $source    Source slug (prijave-run, runners-hr, ...).
	 * @param string   $url       Page of the race at the source (registration or info).
	 * @param string   $name      Name of the race.
	 * @param string   $date      Y-m-d.
	 * @param string   $end_date  Y-m-d, or '' for one day.
	 * @param string   $place     Town or venue, if the source gives it.
	 * @param string[] $distances E.g. "10 km", "21 km".
	 * @param string   $status    OPEN, CLOSED, SOON or UNKNOWN.
	 * @param string   $kind      Road, trail ... if the source gives it.
	 */
	public function __construct(
		public string $source,
		public string $url,
		public string $name,
		public string $date,
		public string $end_date = '',
		public string $place = '',
		public array $distances = array(),
		public string $status = self::UNKNOWN,
		public string $kind = '',
	) {}

	/**
	 * Name reduced to its words, for matching the same race across sources:
	 * no accents, numbers, years or common words.
	 *
	 * @return string[]
	 */
	public static function words( string $name ): array {
		$name  = strtolower( remove_accents( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ) );
		$name  = (string) preg_replace( '/[^a-z0-9 ]+/', ' ', $name );
		$skip  = array( 'utrka', 'utrke', 'run', 'trail', 'the', 'i', 'u', 'na', 'za', 'od', 'do', 'atletska', 'atletski', 'powered', 'by', 'race', 'trcanja', 'festival' );
		$words = array_filter( explode( ' ', $name ), static fn( string $w ): bool => '' !== $w && ! ctype_digit( $w ) && ! in_array( $w, $skip, true ) );
		return array_values( array_unique( $words ) );
	}

	/**
	 * Whether two names on the same day are the same race.
	 */
	public static function same_race( string $a, string $b ): bool {
		$wa = self::words( $a );
		$wb = self::words( $b );
		if ( ! $wa || ! $wb ) {
			return false;
		}
		$common = count( array_intersect( $wa, $wb ) );
		return $common / min( count( $wa ), count( $wb ) ) >= 0.6;
	}
}
