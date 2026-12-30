<?php
/**
 * Bootstrap the MetForm AI Tools page.
 *
 * @package MetForm
 */

namespace MetForm\Ai_Tools;

defined( 'ABSPATH' ) || exit();

/**
 * Initializes the MetForm MCP / AI Tools admin module.
 */
class Init {

	/**
	 * Register the module hooks.
	 */
	public function __construct() {
		( new Menu() )->hooks();
		( new Actions() )->hooks();
	}
}
