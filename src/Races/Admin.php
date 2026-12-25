<?php
/**
 * Races in the admin: list columns, and a box with the race's data, its portals and the members
 * who go. A race the club saves by hand is "locked": the daily import no longer changes its data.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager\Races;

use AthleticsClubManager\Contracts\Registrable;

defined( 'ABSPATH' ) || exit;

final class Admin implements Registrable {

	public function register(): void {
		add_action( 'add_meta_boxes_' . Races::POST_TYPE, array( $this, 'boxes' ) );
		add_action( 'save_post_' . Races::POST_TYPE, array( $this, 'save' ), 10, 2 );
		add_filter( 'manage_' . Races::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . Races::POST_TYPE . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_filter( 'manage_edit-' . Races::POST_TYPE . '_sortable_columns', static fn( array $c ): array => $c + array( 'athclub_date' => 'athclub_date' ) );
		add_action( 'pre_get_posts', array( $this, 'order' ) );
	}

	public function boxes(): void {
		add_meta_box( 'athclub-race', __( 'Race details', 'athletics-membership-race-calendar' ), array( $this, 'box' ), Races::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'athclub-race-members', __( 'Members going', 'athletics-membership-race-calendar' ), array( $this, 'members_box' ), Races::POST_TYPE, 'side' );
	}

	public function box( \WP_Post $post ): void {
		$r = Races::get( $post->ID );
		wp_nonce_field( 'athclub_race', 'athclub_race_nonce' );
		$row = static function ( string $label, string $html ): void {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $label ), $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		};
		echo '<table class="form-table" role="presentation"><tbody>';
		$row( __( 'Date', 'athletics-membership-race-calendar' ), sprintf( '<input type="date" name="athclub_race[date]" value="%s" required> – <input type="date" name="athclub_race[end_date]" value="%s"> <span class="description">%s</span>', esc_attr( $r['date'] ), esc_attr( $r['end_date'] ), esc_html__( 'second date only for races over several days', 'athletics-membership-race-calendar' ) ) );
		$row( __( 'Town', 'athletics-membership-race-calendar' ), sprintf( '<input type="text" class="regular-text" name="athclub_race[place]" value="%s">', esc_attr( $r['place'] ) ) );
		$row( __( 'Type', 'athletics-membership-race-calendar' ), sprintf( '<input type="text" class="regular-text" name="athclub_race[kind]" value="%s" placeholder="Cestovna, Trail …">', esc_attr( $r['kind'] ) ) );
		$row( __( 'Distances', 'athletics-membership-race-calendar' ), sprintf( '<input type="text" class="regular-text" name="athclub_race[distances]" value="%s" placeholder="5 km, 10 km, 21,1 km"> <span class="description">%s</span>', esc_attr( implode( '; ', $r['distances'] ) ), esc_html__( 'separated by semicolons', 'athletics-membership-race-calendar' ) ) );
		$options = '';
		foreach ( array( RaceData::OPEN, RaceData::SOON, RaceData::CLOSED, RaceData::UNKNOWN ) as $status ) {
			$options .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $status ), selected( $status, $r['status'], false ), esc_html( Races::status_label( $status ) ) );
		}
		$row( __( 'Applications', 'athletics-membership-race-calendar' ), '<select name="athclub_race[status]">' . $options . '</select>' );
		$row( __( 'Registration link', 'athletics-membership-race-calendar' ), sprintf( '<input type="url" class="regular-text" name="athclub_race[url]" value="%s" placeholder="https://"> <span class="description">%s</span>', esc_attr( $r['links']['club']['url'] ?? '' ), esc_html__( 'for races the club adds itself', 'athletics-membership-race-calendar' ) ) );
		$row( __( 'Club note', 'athletics-membership-race-calendar' ), sprintf( '<textarea class="large-text" rows="2" name="athclub_race[note]" placeholder="%s">%s</textarea>', esc_attr__( 'e.g. the club pays the entry fee, shared transport', 'athletics-membership-race-calendar' ), esc_textarea( $r['note'] ) ) );
		$row( __( 'Display', 'athletics-membership-race-calendar' ), sprintf( '<label><input type="checkbox" name="athclub_race[club]" value="1"%s> %s</label><br><label><input type="checkbox" name="athclub_race[hidden]" value="1"%s> %s</label>', checked( $r['club'], true, false ), esc_html__( 'Club race (highlighted in the calendar)', 'athletics-membership-race-calendar' ), checked( '1', get_post_meta( $post->ID, '_athclub_hidden', true ), false ), esc_html__( 'Hide from the calendar', 'athletics-membership-race-calendar' ) ) );
		echo '</tbody></table>';

		$imported = array_filter( $r['links'], static fn( $l ) => 'club' !== $l['source'] );
		if ( $imported ) {
			echo '<p><strong>' . esc_html__( 'On the portals:', 'athletics-membership-race-calendar' ) . '</strong> ';
			echo implode( ' · ', array_map( static fn( $l ) => sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a> (%s)', esc_url( $l['url'] ), esc_html( $l['label'] ), esc_html( Races::status_label( $l['status'] ) ) ), $imported ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</p><p class="description">' . esc_html__( 'Once you save a race, the daily import no longer changes its details, only its links and registration status.', 'athletics-membership-race-calendar' ) . '</p>';
		}
	}

	public function members_box( \WP_Post $post ): void {
		$list = Signups::for_race( $post->ID );
		if ( ! $list ) {
			echo '<p>' . esc_html__( 'Nobody from the club yet.', 'athletics-membership-race-calendar' ) . '</p>';
			return;
		}
		echo '<ol>';
		foreach ( $list as $m ) {
			printf( '<li><a href="%s">%s</a>%s</li>', esc_url( get_edit_user_link( $m['user_id'] ) ), esc_html( $m['name'] ), $m['distance'] ? ' – ' . esc_html( $m['distance'] ) : '' );
		}
		echo '</ol>';
	}

	public function save( int $id, \WP_Post $post ): void {
		if ( ! isset( $_POST['athclub_race_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['athclub_race_nonce'] ) ), 'athclub_race' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
			return;
		}
		$v = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['athclub_race'] ?? array() ) );
		foreach ( array( 'date', 'end_date' ) as $key ) {
			$date = $v[ $key ] ?? '';
			update_post_meta( $id, '_athclub_' . $key, \DateTimeImmutable::createFromFormat( '!Y-m-d', $date ) ? $date : '' );
		}
		foreach ( array( 'place', 'kind', 'note' ) as $key ) {
			update_post_meta( $id, '_athclub_' . $key, $v[ $key ] ?? '' );
		}
		update_post_meta( $id, '_athclub_distances', array_values( array_filter( array_map( 'trim', explode( ';', $v['distances'] ?? '' ) ) ) ) );
		update_post_meta( $id, '_athclub_status', in_array( $v['status'] ?? '', array( RaceData::OPEN, RaceData::SOON, RaceData::CLOSED ), true ) ? $v['status'] : '' );

		$links = get_post_meta( $id, '_athclub_links', true );
		$links = is_array( $links ) ? $links : array();
		$url   = esc_url_raw( $v['url'] ?? '' );
		if ( $url ) {
			$links['club'] = array( 'source' => 'club', 'label' => __( 'Log in', 'athletics-membership-race-calendar' ), 'url' => $url, 'status' => $v['status'] ?? '' );
		} else {
			unset( $links['club'] );
		}
		update_post_meta( $id, '_athclub_links', $links );

		foreach ( array( 'club', 'hidden' ) as $flag ) {
			if ( ! empty( $v[ $flag ] ) ) {
				update_post_meta( $id, '_athclub_' . $flag, '1' );
			} else {
				delete_post_meta( $id, '_athclub_' . $flag );
			}
		}
		update_post_meta( $id, '_athclub_locked', '1' );
	}

	/**
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		return array(
			'cb'           => $columns['cb'],
			'athclub_date'     => __( 'Date', 'athletics-membership-race-calendar' ),
			'title'        => __( 'Race', 'athletics-membership-race-calendar' ),
			'athclub_place'    => __( 'Town', 'athletics-membership-race-calendar' ),
			'athclub_status'   => __( 'Applications', 'athletics-membership-race-calendar' ),
			'athclub_sources'  => __( 'Race portals', 'athletics-membership-race-calendar' ),
			'athclub_members'  => __( 'Members going', 'athletics-membership-race-calendar' ),
		);
	}

	public function column( string $column, int $id ): void {
		$r = Races::get( $id );
		switch ( $column ) {
			case 'athclub_date':
				echo esc_html( $r['date'] ? mysql2date( 'j. n. Y.', $r['date'] ) : '' );
				break;
			case 'athclub_place':
				echo esc_html( trim( $r['place'] . ( $r['kind'] ? ' · ' . $r['kind'] : '' ), ' ·' ) );
				break;
			case 'athclub_status':
				echo esc_html( Races::status_label( $r['status'] ) );
				break;
			case 'athclub_sources':
				echo implode( ', ', array_map( static fn( $l ) => sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $l['url'] ), esc_html( $l['label'] ) ), $r['links'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'athclub_members':
				echo esc_html( (string) ( Signups::counts( array( $id ) )[ $id ] ?? 0 ) );
				break;
		}
	}

	/** The admin list is in date order, nearest first. */
	public function order( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || Races::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		if ( ! $query->get( 'orderby' ) || 'athclub_date' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_athclub_date' );
			$query->set( 'orderby', 'meta_value' );
			$query->set( 'order', $query->get( 'order' ) ?: 'ASC' );
		}
	}
}
