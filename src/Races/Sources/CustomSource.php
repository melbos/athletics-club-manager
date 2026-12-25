<?php
/**
 * A portal the club adds in the settings. It needs no code of its own because it publishes its
 * races in a standard format: an iCalendar feed, schema.org events in the page, or the race API of
 * another site running this plugin.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races\Sources;

use AthleticsClubManager\Races\Api;
use AthleticsClubManager\Races\RaceData;

defined( 'ABSPATH' ) || exit;

final class CustomSource extends Source {

	public const ICAL     = 'ical';
	public const JSON_LD  = 'jsonld';
	public const ATHCLUB  = 'athclub';

	/**
	 * @param string $slug   Unique short name, starts with "custom-".
	 * @param string $label  Name shown in the calendar.
	 * @param string $url    Address of the feed or page.
	 * @param string $format ICAL, JSON_LD or ATHCLUB.
	 */
	public function __construct(
		private string $slug,
		private string $label,
		private string $url,
		private string $format,
	) {}

	/**
	 * Formats a portal can be read in (format => label).
	 *
	 * @return array<string, string>
	 */
	public static function formats(): array {
		return array(
			self::ICAL    => __( 'iCalendar feed (.ics)', 'athletics-membership-race-calendar' ),
			self::JSON_LD => __( 'Web page with schema.org events', 'athletics-membership-race-calendar' ),
			self::ATHCLUB => __( 'Another site with Athletics Membership and Race Calendar', 'athletics-membership-race-calendar' ),
		);
	}

	public function slug(): string {
		return $this->slug;
	}

	public function label(): string {
		return $this->label;
	}

	public function format(): string {
		return $this->format;
	}

	/** For another site with this plugin, its race API (the site's address is enough). */
	public function url(): string {
		if ( self::ATHCLUB === $this->format && ! str_contains( $this->url, '/wp-json/' ) ) {
			return trailingslashit( $this->url ) . 'wp-json/' . Api::NS . '/races';
		}
		return $this->url;
	}

	/** The address the club entered, shown in the settings. */
	public function address(): string {
		return $this->url;
	}

	public function parse( string $html ): array {
		return match ( $this->format ) {
			self::ICAL    => $this->parse_ical( $html ),
			self::JSON_LD => $this->parse_json_ld( $html ),
			self::ATHCLUB => $this->parse_athclub( $html ),
			default       => array(),
		};
	}

	/**
	 * @return RaceData[]
	 */
	private function parse_ical( string $text ): array {
		$text  = (string) preg_replace( "/\r?\n[ \t]/", '', $text );
		$races = array();
		if ( ! preg_match_all( '/BEGIN:VEVENT(.*?)END:VEVENT/s', $text, $events ) ) {
			return $races;
		}
		foreach ( $events[1] as $event ) {
			$prop = static function ( string $name ) use ( $event ): string {
				return preg_match( '/^' . $name . '(?:;[^:\r\n]*)?:(.*)$/m', $event, $m ) ? trim( str_replace( array( '\\n', '\\N', '\\,', '\\;', '\\\\' ), array( ' ', ' ', ',', ';', '\\' ), $m[1] ) ) : '';
			};
			$start = self::ical_date( $prop( 'DTSTART' ) );
			$name  = $prop( 'SUMMARY' );
			if ( '' === $start || '' === $name ) {
				continue;
			}
			$end = self::ical_date( $prop( 'DTEND' ) );
			if ( $end && ! str_contains( $prop( 'DTEND' ), 'T' ) ) {
				// An all-day event ends on the day after its last day.
				$end = gmdate( 'Y-m-d', (int) strtotime( $end . ' -1 day' ) );
			}
			$url     = $prop( 'URL' );
			$races[] = new RaceData( $this->slug, $url ? esc_url_raw( $url ) : $this->url, $name, $start, $end > $start ? $end : '', $prop( 'LOCATION' ) );
		}
		return $races;
	}

	/** "20261226" or "20261226T090000Z" to "2026-12-26". */
	private static function ical_date( string $value ): string {
		return preg_match( '/^(\d{4})(\d{2})(\d{2})/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? "{$m[1]}-{$m[2]}-{$m[3]}" : '';
	}

	/**
	 * @return RaceData[]
	 */
	private function parse_json_ld( string $html ): array {
		$races = array();
		if ( ! preg_match_all( '#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#is', $html, $blocks ) ) {
			return $races;
		}
		$events = array();
		foreach ( $blocks[1] as $json ) {
			self::collect_events( json_decode( html_entity_decode( trim( $json ), ENT_QUOTES, 'UTF-8' ), true ), $events );
		}
		foreach ( $events as $event ) {
			$start = substr( (string) ( $event['startDate'] ?? '' ), 0, 10 );
			$name  = wp_strip_all_tags( (string) ( $event['name'] ?? '' ) );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || '' === $name ) {
				continue;
			}
			$end      = substr( (string) ( $event['endDate'] ?? '' ), 0, 10 );
			$location = $event['location'] ?? '';
			if ( is_array( $location ) ) {
				$location = $location['address']['addressLocality'] ?? $location['name'] ?? '';
			}
			$url     = is_string( $event['url'] ?? null ) ? $this->absolute( $event['url'] ) : $this->url;
			$races[] = new RaceData( $this->slug, esc_url_raw( $url ), $name, $start, $end > $start ? $end : '', wp_strip_all_tags( (string) $location ), array(), self::json_ld_status( $event ) );
		}
		return $races;
	}

	/**
	 * Finds Event objects (Event, SportsEvent ...) anywhere in a JSON-LD document.
	 *
	 * @param mixed                            $node   Part of the document.
	 * @param array<int, array<string, mixed>> $events Events found so far.
	 */
	private static function collect_events( mixed $node, array &$events ): void {
		if ( ! is_array( $node ) ) {
			return;
		}
		$type = implode( ' ', (array) ( $node['@type'] ?? '' ) );
		if ( str_contains( $type, 'Event' ) ) {
			$events[] = $node;
			return;
		}
		foreach ( $node as $child ) {
			self::collect_events( $child, $events );
		}
	}

	/**
	 * @param array<string, mixed> $event Event.
	 */
	private static function json_ld_status( array $event ): string {
		$offers       = $event['offers'] ?? array();
		$offers       = isset( $offers['availability'] ) ? array( $offers ) : (array) $offers;
		$availability = (string) ( $offers[0]['availability'] ?? '' );
		return match ( true ) {
			str_contains( $availability, 'InStock' ), str_contains( $availability, 'LimitedAvailability' ) => RaceData::OPEN,
			str_contains( $availability, 'SoldOut' ), str_contains( $availability, 'Discontinued' ) => RaceData::CLOSED,
			str_contains( $availability, 'PreOrder' ) => RaceData::SOON,
			default => RaceData::UNKNOWN,
		};
	}

	/**
	 * @return RaceData[]
	 */
	private function parse_athclub( string $json ): array {
		$races = array();
		foreach ( (array) json_decode( $json, true ) as $race ) {
			if ( ! is_array( $race ) || empty( $race['name'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $race['date'] ?? '' ) ) ) {
				continue;
			}
			$link    = $race['links'][0]['url'] ?? $this->url;
			$races[] = new RaceData(
				$this->slug,
				esc_url_raw( (string) $link ),
				(string) $race['name'],
				(string) $race['date'],
				(string) ( $race['end_date'] ?? '' ),
				(string) ( $race['place'] ?? '' ),
				array_map( 'strval', (array) ( $race['distances'] ?? array() ) ),
				in_array( $race['status'] ?? '', array( RaceData::OPEN, RaceData::CLOSED, RaceData::SOON ), true ) ? (string) $race['status'] : RaceData::UNKNOWN,
				(string) ( $race['kind'] ?? '' )
			);
		}
		return $races;
	}
}
