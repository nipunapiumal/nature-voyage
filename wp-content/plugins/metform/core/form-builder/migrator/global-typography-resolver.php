<?php
/**
 * Resolves Elementor global fonts into plain typography settings before migration.
 *
 * @package MetForm\Core\FormBuilder\Migrator
 * @since 4.4.0
 */

namespace MetForm\Core\FormBuilder\Migrator;

use MetForm\Traits\Singleton;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor saves no font for a typography setting that uses a global font
 * (Site Settings › Global Fonts): either the user linked one
 * (`__globals__[ '<prefix>typography' ] = 'globals/typography?id=primary'`) or
 * the widget declares one as its default (most MetForm fields default to
 * Primary), which Elementor never saves. Elementor still shows that font, so
 * this class writes the global's values into the widget settings as if they
 * had been typed in, the same way Elementor resolves them:
 *
 * 1. A linked global replaces the setting's own values.
 * 2. A value the user set wins over the default global.
 * 3. Empty values take the default global, unless "Disable Default Fonts" is on.
 *
 * The typography extractors then read the values unchanged. Site Settings are
 * read once and each widget type's controls once per conversion.
 *
 * @since 4.4.0
 */
class Global_Typography_Resolver {
	use Singleton;

	/**
	 * Prefix of every global typography link.
	 *
	 * @since 4.4.0
	 * @var string
	 */
	private const LINK_PREFIX = 'globals/typography?id=';

	/**
	 * Global fonts by ID, e.g. `primary` => `[ 'typography_font_family' => 'Roboto', ... ]`.
	 *
	 * @since 4.4.0
	 * @var array|null Null until first read.
	 */
	private $globals = null;

	/**
	 * Typography groups per widget type (see get_groups()).
	 *
	 * @since 4.4.0
	 * @var array<string, array>
	 */
	private $groups = array();

	/**
	 * Elementor's Default Generic Fonts (see get_generic_fallback()).
	 *
	 * @since 4.4.0
	 * @var string|null Null until first read.
	 */
	private $generic_fallback = null;

	/**
	 * Fills a widget's typography settings from the global fonts it uses.
	 *
	 * @since 4.4.0
	 *
	 * @param string $widget_type Elementor widget name, e.g. `mf-text`.
	 * @param array  $settings    Saved widget settings.
	 * @return array Settings with the resolved values added.
	 */
	public function resolve( string $widget_type, array $settings ): array {
		if ( ! $this->elementor_ready() ) {
			return $settings;
		}

		$globals = $this->get_globals();
		if ( ! $globals ) {
			return $settings;
		}

		$groups = $this->get_groups( $widget_type );
		$links  = isset( $settings['__globals__'] ) && is_array( $settings['__globals__'] ) ? $settings['__globals__'] : array();

		// 1. Linked globals replace the setting's own values.
		foreach ( $links as $key => $link ) {
			if ( ! is_string( $link ) || 0 !== strpos( $link, self::LINK_PREFIX ) || ! $this->ends_with( (string) $key, 'typography' ) ) {
				continue;
			}
			$item = $globals[ substr( $link, strlen( self::LINK_PREFIX ) ) ] ?? null;
			if ( ! $item ) {
				continue;
			}
			$prefix     = substr( (string) $key, 0, -strlen( 'typography' ) );
			$properties = $groups[ $prefix ]['properties'] ?? null;

			foreach ( (array) $properties as $property ) {
				unset( $settings[ $prefix . $property ] );
			}
			$settings = $this->apply( $settings, $prefix, $item, $properties );
		}

		// 2 + 3. Empty values take the default global.
		if ( ! $this->defaults_enabled() ) {
			return $settings;
		}
		foreach ( $groups as $prefix => $group ) {
			if ( empty( $group['default'] ) ) {
				continue;
			}
			$item = $globals[ substr( $group['default'], strlen( self::LINK_PREFIX ) ) ] ?? null;
			if ( $item ) {
				$settings = $this->apply( $settings, $prefix, $item, $group['properties'] );
			}
		}

		return $settings;
	}

	/**
	 * Elementor's fallback after every font (Site Settings › Typography ›
	 * Default Generic Fonts, `Sans-serif` by default), read once. Elementor
	 * adds it to each font, so a font the visitor can't load falls back to
	 * it instead of the browser's default (often a serif).
	 *
	 * @since 4.4.0
	 *
	 * @return string E.g. `Sans-serif`; `sans-serif` without Elementor.
	 */
	public function get_generic_fallback(): string {
		if ( null !== $this->generic_fallback ) {
			return $this->generic_fallback;
		}
		$this->generic_fallback = 'sans-serif';

		$kits = $this->elementor_ready() ? ( \Elementor\Plugin::$instance->kits_manager ?? null ) : null;
		if ( $kits && method_exists( $kits, 'get_current_settings' ) ) {
			$value = trim( (string) $kits->get_current_settings( 'default_generic_fonts' ) );
			if ( '' !== $value ) {
				$this->generic_fallback = $value;
			}
		}
		return $this->generic_fallback;
	}

	/**
	 * Copies a global's values into empty settings of one typography group.
	 *
	 * @since 4.4.0
	 *
	 * @param array      $settings   Widget settings.
	 * @param string     $prefix     Group prefix, e.g. `mf_input_label_typography_`.
	 * @param array      $item       Global font, keys like `typography_font_family`.
	 * @param array|null $properties Properties the widget has (null: all).
	 * @return array
	 */
	private function apply( array $settings, string $prefix, array $item, ?array $properties ): array {
		foreach ( $item as $key => $value ) {
			if ( 0 !== strpos( (string) $key, 'typography_' ) || 'typography_typography' === $key ) {
				continue;
			}
			$property = substr( (string) $key, strlen( 'typography_' ) );
			if ( null !== $properties && ! in_array( $property, $properties, true ) ) {
				continue;
			}
			if ( $this->is_empty( $value ) || ! $this->is_empty( $settings[ $prefix . $property ] ?? null ) ) {
				continue;
			}
			$settings[ $prefix . $property ] = $value;
		}
		return $settings;
	}

	/**
	 * Site Settings global fonts (built-in and custom) by ID, read once.
	 * Elementor returns its built-in defaults (Primary: Roboto 600) when the
	 * user never saved Site Settings.
	 *
	 * @since 4.4.0
	 *
	 * @return array<string, array>
	 */
	private function get_globals(): array {
		if ( null !== $this->globals ) {
			return $this->globals;
		}
		$this->globals = array();

		$kits = \Elementor\Plugin::$instance->kits_manager ?? null;
		if ( ! $kits || ! method_exists( $kits, 'get_current_settings' ) ) {
			return $this->globals;
		}
		foreach ( array( 'system_typography', 'custom_typography' ) as $list ) {
			foreach ( (array) $kits->get_current_settings( $list ) as $item ) {
				if ( is_array( $item ) && ! empty( $item['_id'] ) ) {
					$this->globals[ (string) $item['_id'] ] = $item;
				}
			}
		}
		return $this->globals;
	}

	/**
	 * Typography groups of a widget type, read once per type from its
	 * Elementor controls: `prefix => [ 'default' => link|'' , 'properties' => [...] ]`.
	 * Empty when the widget type is unknown (only linked globals resolve then).
	 *
	 * @since 4.4.0
	 *
	 * @param string $widget_type Elementor widget name.
	 * @return array<string, array>
	 */
	private function get_groups( string $widget_type ): array {
		if ( isset( $this->groups[ $widget_type ] ) ) {
			return $this->groups[ $widget_type ];
		}
		$groups = array();

		$manager  = \Elementor\Plugin::$instance->widgets_manager ?? null;
		$widget   = $manager ? $manager->get_widget_types( $widget_type ) : null;
		$controls = array();
		if ( $widget ) {
			// Outside the editor Elementor keeps style controls (typography
			// included) in their own list, which get_controls() leaves out.
			$stack    = $widget->get_stack();
			$controls = (array) ( $stack['controls'] ?? array() ) + (array) ( $stack['style_controls'] ?? array() );
		}

		foreach ( (array) $controls as $name => $control ) {
			if ( 'typography' !== ( $control['groupType'] ?? '' ) || empty( $control['groupPrefix'] ) ) {
				continue;
			}
			$prefix = (string) $control['groupPrefix'];
			if ( ! isset( $groups[ $prefix ] ) ) {
				$groups[ $prefix ] = array(
					'default'    => '',
					'properties' => array(),
				);
			}
			if ( $prefix . 'typography' === $name ) {
				// The group's toggle holds the default global.
				$default = (string) ( $control['global']['default'] ?? '' );
				if ( 0 === strpos( $default, self::LINK_PREFIX ) ) {
					$groups[ $prefix ]['default'] = $default;
				}
				continue;
			}
			$groups[ $prefix ]['properties'][] = substr( (string) $name, strlen( $prefix ) );
		}

		$this->groups[ $widget_type ] = $groups;
		return $groups;
	}

	/**
	 * Whether Elementor applies default global fonts ("Disable Default Fonts" off).
	 *
	 * @since 4.4.0
	 *
	 * @return bool
	 */
	private function defaults_enabled(): bool {
		$kits = \Elementor\Plugin::$instance->kits_manager ?? null;
		if ( $kits && method_exists( $kits, 'is_custom_typography_enabled' ) ) {
			return (bool) $kits->is_custom_typography_enabled();
		}
		return ! get_option( 'elementor_disable_typography_schemes' );
	}

	/**
	 * Whether Elementor is loaded far enough to read Site Settings.
	 *
	 * @since 4.4.0
	 *
	 * @return bool
	 */
	private function elementor_ready(): bool {
		return class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance );
	}

	/**
	 * Empty setting value; `0` counts as set, like in Elementor.
	 *
	 * @since 4.4.0
	 *
	 * @param mixed $value Setting value.
	 * @return bool
	 */
	private function is_empty( $value ): bool {
		if ( is_array( $value ) ) {
			// Size values: `[ 'unit' => 'px', 'size' => '' ]` is empty.
			return array_key_exists( 'size', $value ) ? '' === (string) $value['size'] : empty( $value );
		}
		return null === $value || '' === $value || false === $value;
	}

	/**
	 * PHP 7 friendly str_ends_with().
	 *
	 * @since 4.4.0
	 *
	 * @param string $haystack Text.
	 * @param string $needle   Ending.
	 * @return bool
	 */
	private function ends_with( string $haystack, string $needle ): bool {
		return '' === $needle || substr( $haystack, -strlen( $needle ) ) === $needle;
	}
}
