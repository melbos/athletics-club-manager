<?php
/**
 * runners.hr: a list by month ("Prosinac 2026.") with the day, place, kind and distances.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races\Sources;

use AthleticsClubManager\Races\RaceData;

defined( 'ABSPATH' ) || exit;

final class RunnersHr extends Source {

	/** Words runners.hr uses for the kind of race, not for a place. */
	private const KINDS = array( 'Cesta', 'Trail', 'Mješovito', 'Staza', 'Dvorana', 'Planinska', 'Virtualna' );

	private const MONTHS = array( 'sijecanj', 'veljaca', 'ozujak', 'travanj', 'svibanj', 'lipanj', 'srpanj', 'kolovoz', 'rujan', 'listopad', 'studeni', 'prosinac' );

	public function slug(): string {
		return 'runners-hr';
	}

	public function label(): string {
		return 'runners.hr';
	}

	public function url(): string {
		return 'https://runners.hr/utrke?gdje=&raspon=&kada=';
	}

	public function parse( string $html ): array {
		$x     = $this->xpath( $html );
		$races = array();
		foreach ( $x->query( '//section[' . self::cls( 'mjesec' ) . ']' ) as $month ) {
			$title = strtolower( remove_accents( self::text( $this->first( $x, './/h2', $month ) ) ) );
			if ( ! preg_match( '/([a-z]+)\s+(\d{4})/', $title, $m ) || false === ( $index = array_search( $m[1], self::MONTHS, true ) ) ) {
				continue;
			}
			foreach ( $x->query( './/a[' . self::cls( 'red' ) . ']', $month ) as $row ) {
				$day  = (int) self::text( $this->first( $x, './/*[' . self::cls( 'dd' ) . ']', $row ) );
				$name = self::text( $this->first( $x, './/*[' . self::cls( 'ime' ) . ']', $row ) );
				if ( ! $day || '' === $name || ! checkdate( $index + 1, $day, (int) $m[2] ) ) {
					continue;
				}
				$meta = array_map( 'trim', explode( '·', self::text( $this->first( $x, './/*[' . self::cls( 'meta' ) . ']', $row ) ) ) );
				if ( 1 === count( $meta ) && in_array( $meta[0], self::KINDS, true ) ) {
					array_unshift( $meta, '' ); // only the kind, no place
				}
				$distances = array();
				foreach ( $x->query( './/*[' . self::cls( 'ch' ) . ']', $row ) as $chip ) {
					$distances[] = self::text( $chip );
				}
				$races[] = new RaceData(
					$this->slug(),
					$this->absolute( $row->getAttribute( 'href' ) ),
					$name,
					sprintf( '%04d-%02d-%02d', $m[2], $index + 1, $day ),
					'',
					trim( $meta[0] ?? '' ),
					$distances,
					self::status( self::text( $this->first( $x, './/*[' . self::cls( 'tag' ) . ']', $row ) ) ),
					trim( $meta[1] ?? '' )
				);
			}
		}
		return $races;
	}
}
