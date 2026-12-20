<?php
/**
 * running.hr: cards (article.race) with the date, the name and a link to the race notice.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races\Sources;

use AthleticsClubManager\Races\RaceData;

defined( 'ABSPATH' ) || exit;

final class RunningHr extends Source {

	public function slug(): string {
		return 'running-hr';
	}

	public function label(): string {
		return 'running.hr';
	}

	public function url(): string {
		return 'https://running.hr/utrke/';
	}

	public function parse( string $html ): array {
		$x     = $this->xpath( $html );
		$races = array();
		foreach ( $x->query( '//article[' . self::cls( 'race' ) . ']' ) as $card ) {
			$name = self::text( $this->first( $x, './/*[' . self::cls( 'race__title' ) . ']', $card ) );
			$date = self::date( self::text( $this->first( $x, './/*[' . self::cls( 'race__date' ) . ']', $card ) ) );
			$link = $this->first( $x, './/a[' . self::cls( 'race__cta' ) . ']', $card );
			if ( '' === $name || '' === $date ) {
				continue;
			}
			$races[] = new RaceData(
				$this->slug(),
				$link ? $this->absolute( $link->getAttribute( 'href' ) ) : $this->url(),
				$name,
				$date,
				'',
				'',
				array(),
				self::status( (string) $card->getAttribute( 'data-status' ) . ' ' . self::text( $this->first( $x, './/*[' . self::cls( 'rr-race-state' ) . ']', $card ) ) )
			);
		}
		return $races;
	}
}
