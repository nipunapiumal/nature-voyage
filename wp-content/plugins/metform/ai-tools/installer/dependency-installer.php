<?php
/**
 * Install and activate the shared AI Tools dependency.
 *
 * @package MetForm
 */

namespace MetForm\Ai_Tools\Installer;

defined( 'ABSPATH' ) || exit();

/**
 * Installs and activates the Met StarterKit AI Tools dependency.
 */
class Dependency_Installer {

	const SLUG            = 'met-starter-templates';
	const PLUGIN_FILE     = 'met-starter-templates/met-starter-templates.php';
	const MINIMUM_VERSION = '3.0.2';
	const LOCK            = 'metform_ai_tools_install_lock';
	// Requirements of the WordPress.org release, cached so the page doesn't ask on every view.
	const REQUIREMENTS = 'metform_ai_tools_requirements';

	/** @var object|\WP_Error|null WordPress.org plugin information, fetched once per request. */
	private $api;

	/**
	 * Ensure that the dependency is installed and active.
	 *
	 * @return true|\WP_Error
	 */
	public function ensure_active() {
		// Stop before downloading anything when this site can't run the plugin.
		// Also when it's active: on too old a PHP it stops before loading its classes.
		$unmet = $this->requirements_error();
		if ( $unmet ) {
			return $unmet;
		}

		if ( $this->is_active() ) {
			return true;
		}

		if ( get_transient( self::LOCK ) ) {
			return new \WP_Error(
				'metform_ai_tools_busy',
				__( 'AI Tools are already being set up. Please wait a moment.', 'metform' ),
				array( 'status' => 409 )
			);
		}

		set_transient( self::LOCK, 1, MINUTE_IN_SECONDS * 5 );
		try {
			if ( ! $this->is_installed() ) {
				$result = $this->install();
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}

			return $this->activate();
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Explain why this site can't run Met StarterKit, if it can't.
	 *
	 * @return \WP_Error|null Error naming the PHP or WordPress version needed, or null when the site meets both.
	 */
	public function requirements_error() {
		$needs = $this->requirements();

		if ( ! is_php_version_compatible( $needs['php'] ) ) {
			return new \WP_Error(
				'metform_ai_tools_php_version',
				sprintf(
					/* translators: 1: PHP version AI Tools needs, 2: PHP version this site runs. */
					__( 'AI Tools needs PHP %1$s or newer, but this site runs PHP %2$s. Ask your host to update PHP, then try again.', 'metform' ),
					$needs['php'],
					PHP_VERSION
				)
			);
		}

		if ( ! is_wp_version_compatible( $needs['wp'] ) ) {
			return new \WP_Error(
				'metform_ai_tools_wp_version',
				sprintf(
					/* translators: 1: WordPress version AI Tools needs, 2: WordPress version this site runs. */
					__( 'AI Tools needs WordPress %1$s or newer, but this site runs WordPress %2$s. Update WordPress, then try again.', 'metform' ),
					$needs['wp'],
					get_bloginfo( 'version' )
				)
			);
		}

		return null;
	}

	/**
	 * PHP and WordPress versions Met StarterKit needs: from its own header once
	 * installed, otherwise from WordPress.org. Empty when unknown, which doesn't block.
	 *
	 * @return array{php: string, wp: string} Required versions.
	 */
	private function requirements() {
		if ( $this->is_installed() ) {
			$header = get_file_data(
				WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE,
				array(
					'php' => 'Requires PHP',
					'wp'  => 'Requires at least',
				)
			);
			return array(
				'php' => (string) $header['php'],
				'wp'  => (string) $header['wp'],
			);
		}

		$cached = get_transient( self::REQUIREMENTS );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$api   = $this->plugin_information();
		$needs = array(
			'php' => is_wp_error( $api ) || empty( $api->requires_php ) ? '' : (string) $api->requires_php,
			'wp'  => is_wp_error( $api ) || empty( $api->requires ) ? '' : (string) $api->requires,
		);
		// When WordPress.org can't be reached, try again in an hour; install() reports that error itself.
		set_transient( self::REQUIREMENTS, $needs, is_wp_error( $api ) ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );

		return $needs;
	}

	/**
	 * Ask WordPress.org about Met StarterKit, once per request.
	 *
	 * @return object|\WP_Error Plugin information.
	 */
	private function plugin_information() {
		if ( null === $this->api ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			$this->api = plugins_api(
				'plugin_information',
				array(
					'slug'   => self::SLUG,
					'fields' => array( 'sections' => false ),
				)
			);
		}

		return $this->api;
	}

	/**
	 * Check whether Met StarterKit is active.
	 *
	 * @return bool Whether the plugin is active.
	 */
	public function is_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( self::PLUGIN_FILE );
	}

	/**
	 * Check whether the dependency file exists.
	 *
	 * @return bool Whether the plugin is installed.
	 */
	public function is_installed() {
		return file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE );
	}

	/**
	 * Whether the current user may run the missing step (install or activate).
	 * Normal admins always can; this is false only on locked-down sites
	 * (e.g. multisite sub-site admins or DISALLOW_FILE_MODS).
	 *
	 * @return bool Whether the setup button should be shown.
	 */
	public function can_set_up() {
		if ( $this->is_installed() ) {
			return current_user_can( 'activate_plugins' );
		}

		return current_user_can( 'install_plugins' ) && wp_is_file_mod_allowed( 'install_plugins' );
	}

	/**
	 * Install Met StarterKit from WordPress.org.
	 *
	 * @return true|\WP_Error Installation result.
	 */
	private function install() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return new \WP_Error(
				'metform_cannot_install',
				__( 'You are not allowed to install the AI Tools dependency.', 'metform' ),
				array( 'status' => 403 )
			);
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$api = $this->plugin_information();
		if ( is_wp_error( $api ) || empty( $api->download_link ) ) {
			return is_wp_error( $api )
				? $api
				: new \WP_Error(
					'metform_dependency_package_missing',
					__(
						'The AI Tools package could not be found.',
						'metform'
					)
				);
		}

		if ( empty( $api->version ) || version_compare( $api->version, self::MINIMUM_VERSION, '<' ) ) {
			return new \WP_Error(
				'metform_ai_tools_release_unavailable',
				__( 'The current Met StarterKit release does not include AI Tools yet. Please install a compatible release or try again after it is published.', 'metform' )
			);
		}

		$skin   = new \Automatic_Upgrader_Skin();
		$result = ( new \Plugin_Upgrader( $skin ) )->install( $api->download_link );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $result || ! $this->is_installed() ) {
			return new \WP_Error(
				'metform_dependency_install_failed',
				__(
					'Met StarterKit could not be installed.',
					'metform'
				)
			);
		}

		return true;
	}

	/**
	 * Activate the installed dependency.
	 *
	 * @return true|\WP_Error Activation result.
	 */
	private function activate() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return new \WP_Error(
				'metform_cannot_activate',
				__( 'You are not allowed to activate the AI Tools dependency.', 'metform' ),
				array( 'status' => 403 )
			);
		}

		$result = activate_plugin( self::PLUGIN_FILE );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		delete_option( 'metst_activation_redirect' );
		return true;
	}
}
