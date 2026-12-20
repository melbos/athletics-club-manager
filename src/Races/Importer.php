<?php
/**
 * Imports races from the chosen portals once a day (WP-Cron), or on demand (button in the
 * settings, `wp athclub import-races`). The same race on several portals becomes one race with a
 * link to each. Races the club made or edited keep their name and data; only links and the
 * status of registration are updated.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races;

use AthleticsClubManager\Contracts\Registrable;
use AthleticsClubManager\Settings;

defined( 'ABSPATH' ) || exit;

final class Importer implements Registrable {

	public const HOOK = 'athclub_import_races';
	public const LOG  = 'athclub_races_log';

	/** Whose place name wins: short town names first, full addresses last. */
	private const PLACE_PRIORITY = array( 'club' => 0, 'runners-hr' => 1, 'tracey-sport' => 2, 'prijave-run' => 3 );

	/** Events that are not running (cycling, fitness races). Triathlons stay. */
	private const NOT_RUNNING = array( 'biciklist', 'granfondo', 'mtb', 'hyrox', 'hybrid' );

	public function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command(
				'athclub import-races',
				static function (): void {
					foreach ( self::run() as $slug => $row ) {
						\WP_CLI::log( sprintf( '%-13s %s', $slug, $row['error'] ?: sprintf( '%d utrka, %d novih', $row['found'], $row['new'] ) ) );
					}
				}
			);
		}
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Imports from every chosen source.
	 *
	 * @return array<string, array{found: int, new: int, error: string}> Result by source.
	 */
	public static function run(): array {
		$settings = Settings::all();
		$chosen   = Settings::importing();
		$today    = current_time( 'Y-m-d' );
		$until    = ( new \DateTimeImmutable( $today ) )->modify( '+' . $settings['race_months'] . ' months' )->format( 'Y-m-d' );
		$result   = array();

		foreach ( Races::sources() as $slug => $source ) {
			if ( ! in_array( $slug, $chosen, true ) ) {
				continue;
			}
			$row      = array( 'found' => 0, 'new' => 0, 'error' => '' );
			$response = wp_remote_get(
				$source->url(),
				array(
					'timeout'    => 25,
					'user-agent' => 'WordPress race calendar; ' . home_url( '/' ),
				)
			);
			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
				$row['error'] = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response );
				$result[ $slug ] = $row;
				continue;
			}
			foreach ( $source->parse( wp_remote_retrieve_body( $response ) ) as $race ) {
				if ( $race->date < $today || $race->date > $until || self::not_running( $race->name ) ) {
					continue;
				}
				++$row['found'];
				if ( self::save( $race, $source->label() ) ) {
					++$row['new'];
				}
			}
			$result[ $slug ] = $row;
		}
		update_option( self::LOG, array( 'time' => time(), 'sources' => $result ), false );
		return $result;
	}

	/**
	 * Saves one race from a source. Returns true when the race is new.
	 */
	public static function save( RaceData $race, string $label ): bool {
		$id  = self::find( $race );
		$new = ! $id;
		if ( $new ) {
			$id = wp_insert_post(
				array(
					'post_type'   => Races::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => self::tidy( $race->name ),
				)
			);
			if ( ! $id || is_wp_error( $id ) ) {
				return false;
			}
			update_post_meta( $id, '_athclub_date', $race->date );
		}

		$links                   = get_post_meta( $id, '_athclub_links', true );
		$links                   = is_array( $links ) ? $links : array();
		$links[ $race->source ] = array(
			'source' => $race->source,
			'label'  => $label,
			'url'    => esc_url_raw( $race->url ),
			'status' => $race->status,
		);
		update_post_meta( $id, '_athclub_links', $links );
		if ( ! in_array( $race->url, get_post_meta( $id, '_athclub_url' ), true ) ) {
			add_post_meta( $id, '_athclub_url', $race->url );
		}
		update_post_meta( $id, '_athclub_status', self::status( $links ) );

		// The club's own changes win: fill only what is still empty.
		$locked = '1' === get_post_meta( $id, '_athclub_locked', true );
		$rank = self::PLACE_PRIORITY[ $race->source ] ?? 9;
		$had  = (string) get_post_meta( $id, '_athclub_place_source', true );
		if ( '' !== $race->place && ! $locked && ( '' === (string) get_post_meta( $id, '_athclub_place', true ) || $rank < ( self::PLACE_PRIORITY[ $had ] ?? 9 ) ) ) {
			update_post_meta( $id, '_athclub_place', $race->place );
			update_post_meta( $id, '_athclub_place_source', $race->source );
		}
		foreach ( array( '_athclub_end_date' => $race->end_date, '_athclub_kind' => $race->kind ) as $key => $value ) {
			if ( '' !== $value && '' === (string) get_post_meta( $id, $key, true ) ) {
				update_post_meta( $id, $key, $value );
			}
		}
		$race->distances = array_values( array_filter( array_map( 'trim', $race->distances ), 'strlen' ) );
		$distances       = (array) get_post_meta( $id, '_athclub_distances', true );
		if ( $race->distances && ( ! array_filter( $distances ) || ( ! $locked && count( $race->distances ) > count( $distances ) ) ) ) {
			update_post_meta( $id, '_athclub_distances', array_values( array_unique( $race->distances ) ) );
		}
		return $new;
	}

	/**
	 * The race already saved for this one: by its address at the source, else by date and name.
	 */
	private static function find( RaceData $race ): int {
		$by_url = get_posts(
			array(
				'post_type'      => Races::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_athclub_url', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $race->url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( $by_url ) {
			return (int) $by_url[0];
		}
		$same_day = get_posts(
			array(
				'post_type'      => Races::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_athclub_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $race->date, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		foreach ( $same_day as $id ) {
			if ( RaceData::same_race( get_the_title( $id ), $race->name ) ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/**
	 * Status of the race from the status at each portal: open anywhere is open.
	 *
	 * @param array<string, array{status: string}> $links Links by source.
	 */
	private static function status( array $links ): string {
		$all = array_column( $links, 'status' );
		foreach ( array( RaceData::OPEN, RaceData::SOON, RaceData::CLOSED ) as $status ) {
			if ( in_array( $status, $all, true ) ) {
				return $status;
			}
		}
		return RaceData::UNKNOWN;
	}

	private static function not_running( string $name ): bool {
		/**
		 * Filters the words that mark an event as not a running race.
		 *
		 * @param string[] $words Lowercase words without accents.
		 */
		$words = apply_filters( 'athclub_races_not_running', self::NOT_RUNNING );
		$name  = strtolower( remove_accents( $name ) );
		foreach ( $words as $word ) {
			if ( str_contains( $name, $word ) ) {
				return true;
			}
		}
		return false;
	}

	/** Names in capitals ("48. NOVOGODIŠNJA UTRKA") are shown with a capital first letter only. */
	private static function tidy( string $name ): string {
		$name = trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
		$letters = (string) preg_replace( '/[^\p{L}]/u', '', $name );
		if ( '' !== $letters && mb_strtoupper( $letters ) === $letters ) {
			$lower = mb_strtolower( $name );
			$name  = (string) preg_replace_callback( '/\p{L}/u', static fn( $m ) => mb_strtoupper( $m[0] ), $lower, 1 );
		}
		return $name;
	}
}
