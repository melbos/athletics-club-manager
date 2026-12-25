<?php
/**
 * Plugin Name:       Athletics Membership and Race Calendar
 * Plugin URI:        https://github.com/melbos/athletics-membership-race-calendar
 * Description:       Membership and a race calendar for running and athletics clubs: an online application form, approval, member profiles, membership fees, a public member list, and a race calendar where members tell the club which races they go to.
 * Version:           1.0.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Melita Poropat
 * Author URI:        https://profiles.wordpress.org/mebo/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       athletics-membership-race-calendar
 * Domain Path:       /languages
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

const ATHCLUB_FILE    = __FILE__;
const ATHCLUB_VERSION = '1.0.0';

if ( is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
} else {
	require_once __DIR__ . '/src/Autoloader.php';
	\AthleticsClubManager\Autoloader::register( __DIR__ . '/src' );
}

register_activation_hook( __FILE__, array( \AthleticsClubManager\Install::class, 'activate' ) );

add_action( 'plugins_loaded', array( \AthleticsClubManager\Plugin::instance(), 'boot' ) );
