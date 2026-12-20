<?php
/**
 * The plugin: creates its parts and registers them with WordPress.
 *
 * @package AthleticsClubManager
 */

declare( strict_types = 1 );

namespace AthleticsClubManager;

use AthleticsClubManager\Contracts\Registrable;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?Plugin $instance = null;

	/**
	 * @var Registrable[]
	 */
	private array $services;

	private function __construct() {
		$this->services = array(
			new Applications(),
			new Profile(),
			new Blocks(),
			new Races\Races(),
			new Races\Importer(),
			new Races\Api(),
			new Races\Admin(),
			new Admin\Menu(),
			new Admin\UserProfile(),
		);
	}

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	public function boot(): void {
		Install::maybe_upgrade();
		foreach ( $this->services as $service ) {
			$service->register();
		}
	}
}
