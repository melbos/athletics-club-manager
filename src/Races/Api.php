<?php
/**
 * REST API of the race calendar (namespace athletics-club/v1):
 *
 *   GET    /races                 upcoming races; ?from=Y-m-d&to=Y-m-d&status=open&source=runners-hr&search=
 *   GET    /races/<id>            one race
 *   POST   /races/<id>/signup     the logged-in member goes to the race; body: distance
 *   DELETE /races/<id>/signup     the member no longer goes
 *   GET    /races/sources         the portals and whether the club imports from them
 *
 * Everyone sees races and how many members go; only members see who goes.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races;

use AthleticsClubManager\Contracts\Registrable;
use AthleticsClubManager\Install;
use AthleticsClubManager\Members;
use AthleticsClubManager\Settings;

defined( 'ABSPATH' ) || exit;

final class Api implements Registrable {

	public const NS = 'athletics-club/v1';

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		$date = array( 'type' => 'string', 'format' => 'date' );
		register_rest_route(
			self::NS,
			'/races',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'from'   => $date,
					'to'     => $date,
					'status' => array( 'type' => 'string', 'enum' => array( '', RaceData::OPEN, RaceData::CLOSED, RaceData::SOON ) ),
					'source' => array( 'type' => 'string' ),
					'search' => array( 'type' => 'string' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/races/sources',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'sources' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/races/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'one' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/races/(?P<id>\d+)/signup',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'signup' ),
					'permission_callback' => array( $this, 'can_sign_up' ),
					'args'                => array( 'distance' => array( 'type' => 'string', 'default' => '' ) ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'withdraw' ),
					'permission_callback' => array( $this, 'can_sign_up' ),
				),
			)
		);
	}

	/** Signing up and withdrawing: only club members, and only for a race in the public calendar. */
	public function can_sign_up( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! Members::is_member( get_current_user_id() ) ) {
			return new \WP_Error( 'athclub_not_member', __( 'Only logged-in club members can sign up for a race.', 'athletics-membership-race-calendar' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return Races::is_listed( (int) $request['id'] ) ? true : self::no_race();
	}

	/** The same answer for a race that does not exist, is not published or is hidden. */
	private static function no_race(): \WP_Error {
		return new \WP_Error( 'athclub_no_race', __( 'The race does not exist.', 'athletics-membership-race-calendar' ), array( 'status' => 404 ) );
	}

	public function list( \WP_REST_Request $request ): \WP_REST_Response {
		$from = (string) ( $request['from'] ?: current_time( 'Y-m-d' ) );
		$to   = (string) ( $request['to'] ?: ( new \DateTimeImmutable( $from ) )->modify( '+' . Settings::all()['race_months'] . ' months' )->format( 'Y-m-d' ) );
		$ids  = Races::between( $from, $to );
		$out  = array();
		foreach ( self::prepare_many( $ids ) as $race ) {
			if ( $request['status'] && $race['status'] !== $request['status'] ) {
				continue;
			}
			if ( $request['source'] && ! in_array( $request['source'], array_column( $race['links'], 'source' ), true ) ) {
				continue;
			}
			if ( $request['search'] && false === mb_stripos( $race['name'] . ' ' . $race['place'], (string) $request['search'] ) ) {
				continue;
			}
			$out[] = $race;
		}
		$response = rest_ensure_response( $out );
		$response->header( 'X-WP-Total', (string) count( $out ) );
		return $response;
	}

	public function one( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id = (int) $request['id'];
		if ( ! Races::is_listed( $id ) ) {
			return self::no_race();
		}
		return rest_ensure_response( self::prepare_many( array( $id ) )[0] );
	}

	public function sources(): \WP_REST_Response {
		$chosen = Settings::importing();
		$out    = array();
		foreach ( Races::sources() as $slug => $source ) {
			$out[] = array( 'slug' => $slug, 'label' => $source->label(), 'url' => $source->url(), 'enabled' => in_array( $slug, $chosen, true ) );
		}
		return rest_ensure_response( $out );
	}

	public function signup( \WP_REST_Request $request ): \WP_REST_Response {
		$id = (int) $request['id'];
		Signups::add( $id, get_current_user_id(), sanitize_text_field( (string) $request['distance'] ) );
		return rest_ensure_response( self::prepare_many( array( $id ) )[0] );
	}

	public function withdraw( \WP_REST_Request $request ): \WP_REST_Response {
		$id = (int) $request['id'];
		Signups::remove( $id, get_current_user_id() );
		return rest_ensure_response( self::prepare_many( array( $id ) )[0] );
	}

	/**
	 * Races with the club's sign-ups: everyone gets the count, members also the names.
	 *
	 * @param int[] $ids Race ids.
	 * @return array<int, array<string, mixed>>
	 */
	public static function prepare_many( array $ids ): array {
		$user    = get_current_user_id();
		$member  = $user && ( Members::is_member( $user ) || current_user_can( Install::CAPABILITY ) );
		$mine    = $user ? Signups::for_user( $user ) : array();
		$counts  = Signups::counts( $ids );
		$out     = array();
		foreach ( $ids as $id ) {
			$race                   = Races::get( (int) $id );
			$race['club_count']     = $counts[ $id ] ?? 0;
			$race['club_members']   = $member && $race['club_count'] ? Signups::for_race( (int) $id ) : array();
			$race['my_signup']      = array_key_exists( (int) $id, $mine ) ? array( 'distance' => $mine[ $id ] ) : null;
			$race['club_members']   = array_map( static fn( $m ) => array( 'name' => $m['name'], 'distance' => $m['distance'] ), $race['club_members'] );
			$out[]                  = $race;
		}
		return $out;
	}
}
