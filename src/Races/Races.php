<?php
/**
 * Races of the calendar: the post type athclub_race and its data in post meta.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races;

use AthleticsClubManager\Contracts\Registrable;
use AthleticsClubManager\Install;
use AthleticsClubManager\Settings;
use AthleticsClubManager\Races\Sources\CustomSource;
use AthleticsClubManager\Races\Sources\PrijaveRun;
use AthleticsClubManager\Races\Sources\RunnersHr;
use AthleticsClubManager\Races\Sources\RunningHr;
use AthleticsClubManager\Races\Sources\Source;
use AthleticsClubManager\Races\Sources\TraceySport;
use AthleticsClubManager\Races\Sources\UtrkaCom;

defined( 'ABSPATH' ) || exit;

final class Races implements Registrable {

	public const POST_TYPE = 'athclub_race';

	public function register(): void {
		add_action( 'init', array( $this, 'post_type' ) );
	}

	public function post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Races', 'athletics-membership-race-calendar' ),
					'singular_name' => __( 'Race', 'athletics-membership-race-calendar' ),
					'menu_name'     => __( 'Race calendar', 'athletics-membership-race-calendar' ),
					'add_new_item'  => __( 'Add race', 'athletics-membership-race-calendar' ),
					'edit_item'     => __( 'Edit race', 'athletics-membership-race-calendar' ),
					'all_items'     => __( 'All races', 'athletics-membership-race-calendar' ),
					'search_items'  => __( 'Search races', 'athletics-membership-race-calendar' ),
					'not_found'     => __( 'No races.', 'athletics-membership-race-calendar' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-calendar-alt',
				'menu_position'   => 27,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array(
					'edit_posts'         => Install::CAPABILITY,
					'edit_others_posts'  => Install::CAPABILITY,
					'publish_posts'      => Install::CAPABILITY,
					'delete_posts'       => Install::CAPABILITY,
					'delete_others_posts' => Install::CAPABILITY,
					'create_posts'       => Install::CAPABILITY,
				),
				'map_meta_cap'    => true,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/**
	 * Every source the plugin knows, by slug: the built-in portals and those the club added.
	 *
	 * @param array<int, array{slug: string, label: string, url: string, format: string}>|null $portals Added portals (default: as saved).
	 * @return array<string, Source>
	 */
	public static function sources( ?array $portals = null ): array {
		$out = array();
		foreach ( array( new PrijaveRun(), new RunnersHr(), new RunningHr(), new UtrkaCom(), new TraceySport() ) as $source ) {
			$out[ $source->slug() ] = $source;
		}
		foreach ( $portals ?? Settings::all()['race_portals'] as $portal ) {
			$out[ $portal['slug'] ] = new CustomSource( $portal['slug'], $portal['label'], $portal['url'], $portal['format'] );
		}
		/**
		 * Filters the race sources. Add a Source subclass to import from another portal.
		 *
		 * @param array<string, Source> $out Sources by slug.
		 */
		return apply_filters( 'athclub_race_sources', $out );
	}

	/** Whether the race is in the public calendar: a published race that the club has not hidden. */
	public static function is_listed( int $id ): bool {
		return self::POST_TYPE === get_post_type( $id )
			&& 'publish' === get_post_status( $id )
			&& ! metadata_exists( 'post', $id, '_athclub_hidden' );
	}

	/**
	 * A race as plain data, for the block and the REST API.
	 *
	 * @return array<string, mixed>
	 */
	public static function get( int $id ): array {
		$links = get_post_meta( $id, '_athclub_links', true );
		return array(
			'id'        => $id,
			'name'      => html_entity_decode( (string) get_post_field( 'post_title', $id ), ENT_QUOTES, 'UTF-8' ),
			'date'      => (string) get_post_meta( $id, '_athclub_date', true ),
			'end_date'  => (string) get_post_meta( $id, '_athclub_end_date', true ),
			'place'     => (string) get_post_meta( $id, '_athclub_place', true ),
			'kind'      => (string) get_post_meta( $id, '_athclub_kind', true ),
			'distances' => array_values( array_filter( array_map( 'strval', (array) get_post_meta( $id, '_athclub_distances', true ) ), 'strlen' ) ),
			'status'    => (string) get_post_meta( $id, '_athclub_status', true ),
			'club'      => '1' === get_post_meta( $id, '_athclub_club', true ),
			'note'      => (string) get_post_meta( $id, '_athclub_note', true ),
			'links'     => is_array( $links ) ? array_values( $links ) : array(),
		);
	}

	/**
	 * Race ids between two dates (Y-m-d), oldest first; hidden races are left out.
	 *
	 * @return int[]
	 */
	public static function between( string $from, string $to ): array {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_athclub_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => array( 'meta_value' => 'ASC', 'title' => 'ASC' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- sort by race date.
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array( 'key' => '_athclub_date', 'value' => array( $from, $to ), 'compare' => 'BETWEEN', 'type' => 'DATE' ),
					array( 'key' => '_athclub_hidden', 'compare' => 'NOT EXISTS' ),
				),
			)
		);
	}

	/** Words for the statuses. */
	public static function status_label( string $status ): string {
		return match ( $status ) {
			RaceData::OPEN   => __( 'Registration open', 'athletics-membership-race-calendar' ),
			RaceData::CLOSED => __( 'Registration closed', 'athletics-membership-race-calendar' ),
			RaceData::SOON   => __( 'Registration soon', 'athletics-membership-race-calendar' ),
			default          => __( 'Check on the portal', 'athletics-membership-race-calendar' ),
		};
	}
}
