<?php
/**
 * A website that lists races. Each source turns its listing page into RaceData.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races\Sources;

use AthleticsClubManager\Races\RaceData;

defined( 'ABSPATH' ) || exit;

abstract class Source {

	/** Short name, saved with each race. */
	abstract public function slug(): string;

	/** Name shown on the website, e.g. "prijave.run". */
	abstract public function label(): string;

	/** Address of the listing page. */
	abstract public function url(): string;

	/**
	 * @return RaceData[]
	 */
	abstract public function parse( string $html ): array;

	/**
	 * The listing page as a DOM (errors of real-world HTML are ignored).
	 */
	protected function xpath( string $html ): \DOMXPath {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		return new \DOMXPath( $doc );
	}

	/** XPath test for one class name. */
	protected static function cls( string $name ): string {
		return sprintf( 'contains(concat(" ", normalize-space(@class), " "), " %s ")', $name );
	}

	protected static function text( ?\DOMNode $node ): string {
		return $node ? trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) ) : '';
	}

	protected function first( \DOMXPath $x, string $query, \DOMNode $context ): ?\DOMNode {
		$list = $x->query( $query, $context );
		return $list && $list->length ? $list->item( 0 ) : null;
	}

	/** Absolute address of a link on the source. */
	protected function absolute( string $href ): string {
		if ( preg_match( '#^https?://#', $href ) ) {
			return $href;
		}
		$p = wp_parse_url( $this->url() );
		return $p['scheme'] . '://' . $p['host'] . '/' . ltrim( $href, '/' );
	}

	/** "26. 12. 2026." or "26.12.2026." to "2026-12-26". */
	protected static function date( string $text ): string {
		if ( preg_match( '/(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/', $text, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
			return sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
		}
		return '';
	}

	/** Status from the words the sources use. */
	protected static function status( string $text ): string {
		$t = strtolower( remove_accents( $text ) );
		return match ( true ) {
			str_contains( $t, 'zatvor' ), str_contains( $t, 'closed' ) => RaceData::CLOSED,
			str_contains( $t, 'otvor' ), str_contains( $t, 'open' ) => RaceData::OPEN,
			str_contains( $t, 'najav' ), str_contains( $t, 'uskoro' ) => RaceData::SOON,
			default => RaceData::UNKNOWN,
		};
	}
}
