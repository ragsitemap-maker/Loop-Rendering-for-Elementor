<?php
/**
 * Plugin Name: Loop Rendering for Elementor
 * Description: Shares Loop card framework preparation and identical rendering, with Carousel initial layout and template diagnostics.
 * Version: 1.5.10
 * Author: ragsitemap-maker
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Text Domain: loop-rendering-for-elementor
 */

namespace Loop_Rendering_For_Elementor;

defined( 'ABSPATH' ) || exit;

/** Owns only the Loop product identity, administrator page and module bootstrap. */
final class Plugin {

	const VERSION = '1.5.10';
	const SETTINGS_PAGE = 'loop-rendering-for-elementor';
	const SETTINGS_GROUP = 'lre_settings';
	private static $booted = false;
	private static $legacy_owner = false;

	/** All active plugin files are loaded before this callback, in either load order. */
	public static function boot() {
		if ( self::$booted ) { return; }
		self::$booted = true;
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_settings_page' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'settings_link' ) );
		}
		if ( class_exists( 'Template_Integrity_Loop_Reuse\\Module', false ) || class_exists( 'Template_Integrity_Loop_Carousel\\Module', false ) ) {
			self::$legacy_owner = true;
			if ( is_admin() ) { add_action( 'admin_notices', array( __CLASS__, 'render_legacy_owner_notice' ) ); }
			return;
		}
		$grid = __DIR__ . '/modules/loop-card-reuse/bootstrap.php';
		if ( is_file( $grid ) ) {
			require_once $grid;
		}
		$carousel = __DIR__ . '/modules/loop-carousel/bootstrap.php';
		if ( is_file( $carousel ) ) {
			require_once $carousel;
			\Loop_Rendering_Carousel\Module::boot( self::VERSION );
		}
		if ( class_exists( 'Loop_Rendering_Grid\\Module', false ) ) { \Loop_Rendering_Grid\Module::boot(); }
		$admission = __DIR__ . '/modules/query-admission/bootstrap.php';
		if ( is_file( $admission ) ) {
			require_once $admission;
			\Loop_Rendering_Query_Admission\Module::boot();
		}
		$verifier = __DIR__ . '/includes/class-template-verifier.php';
		$detector = __DIR__ . '/includes/class-template-detector.php';
		$settings = __DIR__ . '/includes/class-template-settings.php';
		if ( is_file( $verifier ) && is_file( $detector ) && is_file( $settings ) && ( class_exists( 'Loop_Rendering_Grid\\Module', false ) || class_exists( 'Loop_Rendering_Carousel\\Module', false ) ) ) { require_once $verifier; Template_Verifier::boot(); }
		if ( is_admin() && is_file( $detector ) && is_file( $settings ) && ( class_exists( 'Loop_Rendering_Grid\\Module', false ) || class_exists( 'Loop_Rendering_Carousel\\Module', false ) ) ) {
			require_once $detector;
			require_once $settings;
			Template_Settings::boot( self::SETTINGS_PAGE, self::SETTINGS_GROUP );
			Template_Detector::boot( self::SETTINGS_PAGE, self::VERSION );
		}
	}

	public static function register_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		add_management_page(
			esc_html__( 'Loop Rendering for Elementor', 'loop-rendering-for-elementor' ),
			esc_html__( 'Loop Rendering', 'loop-rendering-for-elementor' ),
			'manage_options', self::SETTINGS_PAGE, array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function settings_link( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) { return $links; }
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=' . self::SETTINGS_PAGE ) ) . '">' . esc_html__( 'Settings', 'loop-rendering-for-elementor' ) . '</a>' );
		return $links;
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		if ( self::$legacy_owner ) {
			self::render_legacy_owner_notice();
			echo '</div>';
			return;
		}
		settings_errors();
		if ( ! class_exists( 'Loop_Rendering_Grid\\Module', false ) && ! class_exists( 'Loop_Rendering_Carousel\\Module', false ) ) {
			echo '<p>' . esc_html__( 'Loop Rendering modules are unavailable. Restore the complete plugin files to configure these features.', 'loop-rendering-for-elementor' ) . '</p></div>';
			return;
		}

		if ( ! class_exists( __NAMESPACE__ . '\\Template_Settings', false ) ) {
			echo '<p>' . esc_html__( 'Settings are unavailable. Restore the complete plugin files.', 'loop-rendering-for-elementor' ) . '</p></div>';
			return;
		}
		$active = Template_Settings::active_tab();
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Feature settings', 'loop-rendering-for-elementor' ) . '">';
		foreach ( Template_Settings::tabs() as $kind => $title ) {
			$url = admin_url( 'tools.php?page=' . self::SETTINGS_PAGE . '&tab=' . $kind );
			echo '<a class="nav-tab' . ( $active === $kind ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $active === $kind ? ' aria-current="page"' : '' ) . '>' . esc_html( $title ) . '</a>';
		}
		echo '</nav><form method="post" action="options.php">';
		settings_fields( Template_Settings::group( $active ) );
		do_settings_sections( Template_Settings::page( $active ) );
		submit_button();
		echo '</form></div>';
	}

	public static function render_legacy_owner_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::$legacy_owner ) { return; }
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Loop Rendering for Elementor is paused because Template Integrity still contains Loop Rendering. Update Template Integrity to the version that removes its Loop modules, or deactivate it, then reload this page. Your Loop settings are preserved.', 'loop-rendering-for-elementor' ) . '</p></div>';
	}
}

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ), 0 );
