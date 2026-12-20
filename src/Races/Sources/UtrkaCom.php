<?php
/**
 * utrka.com: a table with the status (icon title), date and name of each race.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races\Sources;

use AthleticsClubManager\Races\RaceData;

defined( 'ABSPATH' ) || exit;

final class UtrkaCom extends Source {

	public function slug(): string {
		return 'utrka-com';
	}

	public function label(): string {
		return 'utrka.com';
	}

	public function url(): string {
		return 'https://www.utrka.com/';
	}

	public function parse( string $html ): array {
		$x     = $this->xpath( $html );
		$races = array();
		foreach ( $x->query( '//tr[./td[' . self::cls( 'utrke-list-naziv' ) . ']]' ) as $row ) {
			$link = $this->first( $x, './td[' . self::cls( 'utrke-list-naziv' ) . ']//a', $row );
			$date = self::date( self::text( $this->first( $x, './td[' . self::cls( 'utrke-list-datum' ) . ']', $row ) ) );
			if ( ! $link || '' === $date ) {
				continue;
			}
			$icon    = $this->first( $x, './td[' . self::cls( 'utrke-list-status' ) . ']//*[@title]', $row );
			$races[] = new RaceData(
				$this->slug(),
				$this->absolute( $link->getAttribute( 'href' ) ),
				self::text( $link ),
				$date,
				'',
				'',
				array(),
				self::status( $icon ? $icon->getAttribute( 'title' ) : '' )
			);
		}
		return $races;
	}
}
