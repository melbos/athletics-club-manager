<?php
/**
 * traceysport.com: an Angular page that carries its calendar data as JSON (the "ng-state"
 * script). Only running events are kept (road, trail, stairs), not cycling or triathlon.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races\Sources;

use AthleticsClubManager\Races\RaceData;

defined( 'ABSPATH' ) || exit;

final class TraceySport extends Source {

	/** Tracey sport ids: 30 road running, 36 trail running, 44 stairs running. */
	private const RUNNING = array( 30, 36, 44 );

	public function slug(): string {
		return 'tracey-sport';
	}

	public function label(): string {
		return 'Tracey Sport';
	}

	public function url(): string {
		return 'https://www.traceysport.com/eventCalendar';
	}

	public function parse( string $html ): array {
		if ( ! preg_match( '#<script[^>]+type="application/json"[^>]*>(.*?)</script>#s', $html, $m ) ) {
			return array();
		}
		$state = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
		$races = array();
		foreach ( is_array( $state ) ? $state : array() as $entry ) {
			if ( ! is_array( $entry ) || ! str_ends_with( (string) ( $entry['u'] ?? '' ), '/events/calendar/filter' ) ) {
				continue;
			}
			foreach ( (array) ( $entry['b']['result'] ?? array() ) as $e ) {
				if ( ! is_array( $e ) || ! array_intersect( self::RUNNING, (array) ( $e['sports'] ?? array() ) ) ) {
					continue;
				}
				$start = self::local_date( (string) ( $e['start'] ?? '' ) );
				$end   = self::local_date( (string) ( $e['end'] ?? '' ) );
				if ( '' === $start || '' === trim( (string) ( $e['name'] ?? '' ) ) ) {
					continue;
				}
				$races[] = new RaceData(
					$this->slug(),
					'https://www.traceysport.com/eventDetails/' . (int) $e['id'],
					trim( (string) $e['name'] ),
					$start,
					$end !== $start ? $end : '',
					trim( (string) ( $e['city'] ?? '' ) ),
					array_map( array( self::class, 'length' ), (array) ( $e['lengths'] ?? array() ) ),
					! empty( $e['open'] ) ? RaceData::OPEN : RaceData::CLOSED,
					in_array( 36, (array) $e['sports'], true ) ? 'Trail' : 'Cestovna'
				);
			}
		}
		return $races;
	}

	/** "2026-12-26T16:45:00.000Z" to the date in the site's time zone. */
	private static function local_date( string $iso ): string {
		try {
			return ( new \DateTimeImmutable( $iso ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		} catch ( \Exception $e ) {
			return '';
		}
	}

	/** "21.098" (km) to "21,1 km", "0.500" to "500 m". */
	private static function length( $km ): string {
		$km = (float) $km;
		if ( $km < 1 ) {
			return round( $km * 1000 ) . ' m';
		}
		return str_replace( '.', ',', (string) round( $km, 1 ) ) . ' km';
	}
}
