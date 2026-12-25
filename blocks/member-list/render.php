<?php
/**
 * Public list of active members who agreed to be shown: name and age category only.
 *
 * @package AthleticsClubManager
 *
 * @var array<string, mixed> $attributes
 */

declare( strict_types = 1 );

use AthleticsClubManager\Members;

defined( 'ABSPATH' ) || exit;

$athclub_variant  = 'grid' === ( $attributes['variant'] ?? '' ) ? 'grid' : 'table';
$athclub_category = ! empty( $attributes['showCategory'] );
$athclub_members  = array_values( array_filter( Members::all(), static fn( \WP_User $u ): bool => '1' === get_user_meta( $u->ID, 'athclub_public', true ) ) );
$athclub_wrapper  = get_block_wrapper_attributes( array( 'class' => 'c-member-list c-member-list--' . $athclub_variant ) );

if ( ! $athclub_members ) {
	printf( '<div %s><p>%s</p></div>', $athclub_wrapper, esc_html__( 'The member list is empty.', 'athletics-membership-race-calendar' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}
?>
<div <?php echo $athclub_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( 'table' === $athclub_variant ) : ?>
		<figure class="wp-block-table c-table"><table>
			<thead><tr><th>#</th><th><?php esc_html_e( 'Name', 'athletics-membership-race-calendar' ); ?></th><?php if ( $athclub_category ) : ?><th><?php esc_html_e( 'Category', 'athletics-membership-race-calendar' ); ?></th><?php endif; ?></tr></thead>
			<tbody>
			<?php foreach ( $athclub_members as $athclub_i => $athclub_user ) : ?>
				<tr><td><?php echo esc_html( (string) ( $athclub_i + 1 ) ); ?></td><td><?php echo esc_html( $athclub_user->display_name ); ?></td><?php if ( $athclub_category ) : ?><td><?php echo esc_html( Members::category( (string) get_user_meta( $athclub_user->ID, 'athclub_birth_date', true ) ) ); ?></td><?php endif; ?></tr>
			<?php endforeach; ?>
			</tbody>
		</table></figure>
	<?php else : ?>
		<ul class="c-member-list__grid">
			<?php foreach ( $athclub_members as $athclub_user ) : ?>
				<li class="c-member-list__item">
					<span class="c-member-list__name"><?php echo esc_html( $athclub_user->display_name ); ?></span>
					<?php if ( $athclub_category ) : ?><span class="c-member-list__category"><?php echo esc_html( Members::category( (string) get_user_meta( $athclub_user->ID, 'athclub_birth_date', true ) ) ); ?></span><?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
