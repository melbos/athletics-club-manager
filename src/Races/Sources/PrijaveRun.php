<?php
/**
 * prijave.run: cards with data-date, data-location and a link to the registration.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races\Sources;

use AthleticsClubManager\Races\RaceData;

defined( 'ABSPATH' ) || exit;

final class PrijaveRun extends Source {

	public function slug(): string {
		return 'prijave-run';
	}

	public function label(): string {
		return 'prijave.run';
	}

	public function url(): string {
		return 'https://prijave.run/';
	}

	public function parse( string $html ): array {
		$x     = $this->xpath( $html );
		$races = array();
		foreach ( $x->query( '//*[@data-date][.//*[' . self::cls( 'event-naziv' ) . ']]' ) as $card ) {
			$name = self::text( $this->first( $x, './/*[' . self::cls( 'event-naziv' ) . ']', $card ) );
			$link = $this->first( $x, './/a[' . self::cls( 'card-overlay' ) . ']', $card );
			$date = (string) $card->getAttribute( 'data-date' );
			if ( '' === $name || ! $link || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				continue;
			}
			$end     = (string) $card->getAttribute( 'data-end-date' );
			$races[] = new RaceData(
				$this->slug(),
				$this->absolute( $link->getAttribute( 'href' ) ),
				$name,
				$date,
				$end !== $date ? $end : '',
				(string) $card->getAttribute( 'data-location' ),
				array(),
				self::status( self::text( $this->first( $x, './/*[' . self::cls( 'badge' ) . ']', $card ) ) )
			);
		}
		return $races;
	}
}
