<?php
/**
 * MetForm AI Tools admin page and assets.
 *
 * @package MetForm
 */

namespace MetForm\Ai_Tools;

defined( 'ABSPATH' ) || exit();

/**
 * Registers and renders the AI Tools admin page.
 */
class Menu {

	const SLUG    = 'metform-ai-tools';
	const PRODUCT = 'metform';

	/** Abilities MetForm exposes; shown on the install panel (no Met StarterKit to ask). */
	const ABILITY_COUNT = 49;

	/** @var string Admin page hook returned by WordPress. */
	private $page_hook = '';

	/** Register the menu and asset hooks. */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'register' ), 70 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/** Add the AI Tools submenu under MetForm. */
	public function register() {
		// Inline styles: the admin menu shows on every admin screen, but settings.css does not.
		$badge = ' <span style="display: inline-block; position: relative; top: -1px; margin-left: 5px; padding: 0 6px; border-radius: 7px; background-color: #e81454; color: #fff; font-size: 11px; font-weight: 700; line-height: 14px; vertical-align: middle">' . esc_html__( 'New', 'metform' ) . '</span>';

		$this->page_hook = add_submenu_page(
			'metform-menu',
			__( 'MCP / AI Tools', 'metform' ),
			esc_html__( 'MCP / AI Tools', 'metform' ) . $badge,
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Enqueue assets only on the AI Tools admin page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( $hook ) {
		if ( $this->page_hook !== $hook ) {
			return;
		}

		$base = METFORM_FREE_URL . 'assets/ai-tools/';
		// File time as the version, so browsers fetch the stylesheet again whenever it changes.
		$css_file    = METFORM_FREE_PATH . 'assets/ai-tools/settings.css';
		$css_version = is_readable( $css_file ) ? (string) filemtime( $css_file ) : METFORM_VERSION;
		wp_enqueue_style( 'metform-ai-tools-settings', $base . 'settings.css', array(), $css_version );
		if ( class_exists( 'MetStarterKit\\Admin\\AiTools\\PageAssets' ) ) {
			\MetStarterKit\Admin\AiTools\PageAssets::enqueue( self::PRODUCT );
			return;
		}
		$js_file    = METFORM_FREE_PATH . 'assets/ai-tools/setup.js';
		$js_version = is_readable( $js_file ) ? (string) filemtime( $js_file ) : METFORM_VERSION;
		wp_enqueue_script( 'metform-ai-tools-setup', $base . 'setup.js', array(), $js_version, true );
		wp_localize_script(
			'metform-ai-tools-setup',
			'MetstAiToolsSetup',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php', 'relative' ),
				'nonce'         => wp_create_nonce( 'metform_ai_tools' ),
				'installAction' => Actions::INSTALL_ACTION,
				'product'       => self::PRODUCT,
				'failed'        => __( 'AI Tools could not be set up. Please try again.', 'metform' ),
			)
		);
	}

	/** Render the AI Tools page and its tabs. */
	public function render() {
		?>
		<div class="wrap metst-ai-tools" id="metst-ai-tools-app">
			<div class="metst-ai-tools__header">
				<div class="metst-ai-tools__heading">
					<h1><?php esc_html_e( 'MCP / AI Tools', 'metform' ); ?></h1>
					<p><?php esc_html_e( 'Connect MetForm forms, fields, and templates with AI clients.', 'metform' ); ?></p>
				</div>
				<span class="metst-ai-tools__count" data-role="count"></span>
			</div>
			<section class="metst-ai-tools__settings" aria-labelledby="metst-ai-tools-settings-title">
				<div class="metst-ai-tools__card">
					<h2 id="metst-ai-tools-settings-title"><?php esc_html_e( 'Settings', 'metform' ); ?></h2>
				</div>
				<?php
				$this->toggle(
					'enabled',
					__( 'Enable AI Tools', 'metform' ),
					__(
						'Install and activate the central AI Tools service, then expose MetForm abilities to MCP-compatible clients.',
						'metform'
					),
					array( 'error' => true )
				);
				?>
				<?php // Shown dimmed and switched off until AI Tools is on; the dashboard script updates it. ?>
				<div class="metst-ai-tools__advanced is-disabled" data-role="advanced">
					<?php
					$this->toggle(
						'edit_enabled',
						__( 'Enable Edit Abilities', 'metform' ),
						__( 'Allow AI clients to create and update forms, fields, and page placements.', 'metform' ),
						array( 'disabled' => true )
					);
					?>
					<div class="metst-ai-tools__card is-destructive">
						<?php
						$this->toggle(
							'destructive_enabled',
							__( 'Enable Destructive Abilities', 'metform' ),
							__( 'Allow destructive operations when an ability explicitly supports them.', 'metform' ),
							array(
								'disabled' => true,
								'risky'    => true,
								'card'     => false,
							)
						);
						?>
						<div class="metst-ai-tools__destructive-warning">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7.5v5.5M12 16.5h.01"></path></svg>
							<div>
								<strong><?php esc_html_e( 'Deletions are Permanent', 'metform' ); ?></strong>
								<span><?php esc_html_e( 'Deleted forms and fields can’t be restored from here. Keep a recent backup before turning this on.', 'metform' ); ?></span>
							</div>
						</div>
					</div>
				</div>
			</section>
			<?php if ( class_exists( 'MetStarterKit\Admin\AiTools\PageRenderer' ) ) : ?>
				<?php \MetStarterKit\Admin\AiTools\PageRenderer::render( self::PRODUCT ); ?>
			<?php else : ?>
				<?php $this->install_panel(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * "AI Tools isn't installed / active yet" panel, shown in place of the tabs
	 * while Met StarterKit isn't active. setup.js runs the button.
	 */
	private function install_panel() {
		$installer = new Installer\Dependency_Installer();
		$installed = $installer->is_installed();
		// Active but too old to have the AI Tools page: only an update helps.
		$outdated = $installer->is_active();
		$can      = ! $outdated && $installer->can_set_up();

		if ( $outdated ) {
			$title = __( 'AI Tools needs an update', 'metform' );
			$text  = __( 'Update Met StarterKit to use this AI Tools interface.', 'metform' );
		} elseif ( $installed ) {
			$title = __( 'AI Tools isn’t active yet', 'metform' );
			$text  = __( 'Activate the AI Tools service to let Claude Code, Cursor and other MCP clients work with MetForm. Everything below unlocks once it’s active.', 'metform' );
		} else {
			$title = __( 'AI Tools isn’t installed yet', 'metform' );
			$text  = __( 'Install the AI Tools service to let Claude Code, Cursor and other MCP clients work with MetForm. Everything below unlocks once it’s active.', 'metform' );
		}

		if ( $outdated ) {
			$note = '';
		} elseif ( ! $can ) {
			$note = $installed
				? __( 'Ask a site administrator to activate AI Tools.', 'metform' )
				: __( 'Ask a site administrator to install AI Tools.', 'metform' );
		} else {
			$note = $installed
				? __( 'Activates the AI Tools plugin that’s already installed on this site.', 'metform' )
				: __( 'Installs and activates the free AI Tools plugin from WordPress.org.', 'metform' );
		}

		$chips = array(
			array(
				/* translators: %d: number of abilities. */
				sprintf( __( '%d Abilities', 'metform' ), self::ABILITY_COUNT ),
				'<path d="M12 3 4 7v10l8 4 8-4V7z"></path><path d="m4 7 8 4 8-4M12 11v10"></path>',
			),
			array( __( 'Server & Connect', 'metform' ), '<rect x="3" y="4" width="18" height="7" rx="2"></rect><rect x="3" y="13" width="18" height="7" rx="2"></rect><path d="M7 7.5h.01M7 16.5h.01"></path>' ),
			array( __( 'Prompt Library', 'metform' ), '<path d="M4 5h16M4 12h16M4 19h10"></path>' ),
			array( __( 'Design Systems', 'metform' ), '<circle cx="8" cy="8" r="3"></circle><circle cx="16" cy="8" r="3"></circle><circle cx="12" cy="16" r="3"></circle>' ),
		);
		$svg   = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#2B58DE" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>';
		?>
		<section class="metst-ai-tools__install" data-role="install" aria-labelledby="metst-ai-tools-install-title">
			<div class="metst-ai-tools__install-art" aria-hidden="true">
				<span class="metst-ai-tools__install-tile is-left"></span>
				<span class="metst-ai-tools__install-tile is-right"></span>
				<span class="metst-ai-tools__install-icon">
					<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#2B58DE" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 2v5M15 2v5"></path><path d="M6 7h12v4a6 6 0 0 1-12 0z"></path><path d="M12 17v5"></path></svg>
				</span>
				<span class="metst-ai-tools__install-badge">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#D17B09" stroke-width="2.2" stroke-linecap="round"><path d="M12 7v6M12 17h.01"></path></svg>
				</span>
			</div>
			<div class="metst-ai-tools__install-text">
				<h2 id="metst-ai-tools-install-title"><?php echo esc_html( $title ); ?></h2>
				<p><?php echo esc_html( $text ); ?></p>
			</div>
			<div class="metst-ai-tools__install-chips">
				<?php foreach ( $chips as $chip ) : ?>
					<span>
						<?php
						// The SVG paths are fixed strings above.
						echo sprintf( $svg, $chip[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo esc_html( $chip[0] );
						?>
					</span>
				<?php endforeach; ?>
			</div>
			<?php if ( $can ) : ?>
				<div class="metst-ai-tools__install-actions">
					<button type="button" class="metst-ai-tools__install-button" data-role="install-button" data-busy-label="<?php echo esc_attr( $installed ? __( 'Activating AI Tools…', 'metform' ) : __( 'Installing AI Tools…', 'metform' ) ); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"></path></svg>
						<span><?php echo esc_html( $installed ? __( 'Activate AI Tools', 'metform' ) : __( 'Install & Activate AI Tools', 'metform' ) ); ?></span>
					</button>
					<a class="metst-ai-tools__install-link" href="#ai-tools-docs"><?php esc_html_e( 'Learn more', 'metform' ); ?></a>
				</div>
			<?php endif; ?>
			<?php // Outside the button block, so a failed "Enable AI Tools" switch can show its error (such as too old a PHP) too. ?>
			<p class="metst-ai-tools__install-error" data-role="install-error" role="alert" hidden></p>
			<?php if ( $note ) : ?>
				<span class="metst-ai-tools__install-note"><?php echo esc_html( $note ); ?></span>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Render one settings switch row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Visible label.
	 * @param string $description Setting description.
	 * @param array  $args        Options: 'disabled' (bool) switch starts disabled,
	 *                            'risky' (bool) show the "Risky" tag,
	 *                            'card' (bool, default true) render the row as its own card,
	 *                            'error' (bool) add an empty notice line that setup.js fills when enabling fails.
	 */
	private function toggle( $key, $label, $description, $args = array() ) {
		$args    = wp_parse_args(
			$args,
			array(
				'disabled' => false,
				'risky'    => false,
				'card'     => true,
				'error'    => false,
			)
		);
		$classes = 'metst-ai-tools__setting' . ( $args['card'] ? ' metst-ai-tools__card' : '' );
		?>
		<div class="<?php echo esc_attr( $classes ); ?>">
			<div class="metst-ai-tools__setting-text">
				<div class="metst-ai-tools__setting-title">
					<h3><?php echo esc_html( $label ); ?></h3>
					<?php if ( $args['risky'] ) : ?>
						<span class="metst-ai-tools__risky"><?php esc_html_e( 'Risky', 'metform' ); ?></span>
					<?php endif; ?>
				</div>
				<p><?php echo esc_html( $description ); ?></p>
				<?php if ( $args['error'] ) : ?>
					<?php // Not role="alert": the panel's error line already announces the same message. ?>
					<p class="metst-ai-tools__setting-error" data-role="toggle-error" hidden></p>
				<?php endif; ?>
			</div>
			<label class="metst-ai-tools__switch">
				<input type="checkbox" data-setting="<?php echo esc_attr( $key ); ?>"<?php disabled( $args['disabled'] ); ?>>
				<span aria-hidden="true"></span>
				<i class="screen-reader-text"><?php echo esc_html( $label ); ?></i>
			</label>
		</div>
		<?php
	}
}
