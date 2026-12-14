<?php
/** Independent rendering module; administrator settings are owned by the host. */
namespace Loop_Rendering_Grid;
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-request-memo.php';
require_once __DIR__ . '/class-context.php';
require_once __DIR__ . '/class-prepared-settings.php';

final class Module {

	const OPTION = 'tib_loop_card_reuse';
	private static $booted = false;
	private static $memo;

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		$config = self::configuration();
		$carousel = class_exists( 'Loop_Rendering_Carousel\\Module', false ) ? \Loop_Rendering_Carousel\Module::configuration() : array( 'enabled' => 0, 'templates' => array() );
		if ( ( $config['enabled'] && $config['templates'] ) || ( $carousel['enabled'] && $carousel['templates'] ) ) {
			add_action( 'elementor/widget/loop-carousel/skins_init', array( __CLASS__, 'register_adapter' ), 100 );
		}
		if ( ( $config['enabled'] && $config['templates'] ) || ( $carousel['enabled'] && $carousel['templates'] ) ) {
			add_action( 'elementor/widget/loop-grid/skins_init', array( __CLASS__, 'register_adapter' ), 100 );
			add_action( 'elementor/widgets/register', array( __CLASS__, 'register_prepared_widgets' ), 100 );
			add_action( 'elementor/elements/elements_registered', array( __CLASS__, 'register_prepared_container' ), 100 );
		}
	}

	public static function configuration() {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) {
			return array( 'enabled' => 0, 'templates' => array() );
		}
		$ids = isset( $value['templates'] ) && is_array( $value['templates'] ) ? $value['templates'] : array();
		$ids = array_values( array_unique( array_filter( $ids, function ( $id ) { return is_int( $id ) && $id > 0; } ) ) );
		return array( 'enabled' => isset( $value['enabled'] ) && 1 === $value['enabled'] ? 1 : 0, 'templates' => array_slice( $ids, 0, 50 ) );
	}

	public static function configuration_for( $widget ) {
		if ( 'loop-carousel' === $widget->get_name() ) { return class_exists( 'Loop_Rendering_Carousel\\Module', false ) ? \Loop_Rendering_Carousel\Module::configuration() : array( 'enabled' => 0, 'templates' => array() ); }
		return self::configuration();
	}

	public static function sanitize( $value ) {
		$valid = is_array( $value ) && ! array_diff( array_keys( $value ), array( 'enabled', 'templates' ) );
		if ( ! is_array( $value ) ) { $value = array(); }
		$enabled = isset( $value['enabled'] ) ? $value['enabled'] : 0;
		$valid = $valid && in_array( $enabled, array( 0, 1, '0', '1' ), true );
		$input = isset( $value['templates'] ) ? $value['templates'] : '';
		// WordPress may sanitize again while add_option stores the first sanitized value.
		if ( $valid && is_array( $input ) && count( $input ) <= 50 ) {
			$valid_ids = array_filter( $input, function ( $id ) { return is_int( $id ) && $id > 0; } );
			if ( count( $valid_ids ) === count( $input ) ) {
				return array( 'enabled' => (int) $enabled, 'templates' => array_values( array_unique( $input ) ) );
			}
		}
		$valid = $valid && is_string( $input ) && strlen( $input ) <= 1000 && 1 === preg_match( '/^[0-9,\s]*$/D', $input );
		$ids = array();
		if ( $valid ) {
			foreach ( preg_split( '/[,\s]+/', trim( $input ), -1, PREG_SPLIT_NO_EMPTY ) as $token ) {
				$id = filter_var( $token, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
				if ( false === $id ) { $valid = false; break; }
				$ids[] = $id;
			}
			$ids = array_values( array_unique( $ids ) );
			$valid = $valid && count( $ids ) <= 50;
		}
		if ( ! $valid ) {
			add_settings_error( self::OPTION, 'tib_invalid_loop_reuse', __( 'Enter up to 50 Loop Item template IDs (positive whole numbers), separated by commas or spaces.', 'loop-rendering-for-elementor' ) );
			return self::configuration();
		}
		return array( 'enabled' => (int) $enabled, 'templates' => $ids );
	}

	public static function render_description() {
		echo '<p>' . esc_html__( 'Share native framework preparation across supported post and taxonomy Loop Grid cards. Different content keeps fresh elements, native dynamic binding, links and styles. Fully matching cards can also reuse completed HTML during the same page request.', 'loop-rendering-for-elementor' ) . '</p>';
		echo '<p>' . esc_html__( 'Configured alternate templates, native entrance animations, ACF images and shortcode headings share framework preparation while native content renders on every occurrence. Source details distinguish shared framework preparation from identical card HTML reuse.', 'loop-rendering-for-elementor' ) . '</p>';
		echo '<p>' . esc_html__( 'Both reuse caches end with each page request. Savings depend on repeated work; small Grids may show little or no improvement. Native queries, ordering and pagination remain in control.', 'loop-rendering-for-elementor' ) . '</p>';
		echo '<p>' . esc_html__( 'Off by default. Applies to selected suitable templates on public pages for visitors who are not logged in. Uses the available native Elementor APIs and template data. Dependency version changes alone do not disable reuse. Unsupported configurations and private/editor contexts retain native rendering.', 'loop-rendering-for-elementor' ) . '</p>';
	}

	public static function compatible() {
		// These methods are overridden below; validate their inheritance contract, not release labels.
		$class = 'ElementorPro\\Modules\\LoopBuilder\\Skins\\Skin_Loop_Post';
		try {
			if ( ! class_exists( $class ) ) { return false; }
			foreach ( array( 'render_post', '_register_controls_actions' ) as $name ) {
				$method = new \ReflectionMethod( $class, $name );
				if ( ! $method->isProtected() || $method->isFinal() || $method->isStatic() || $method->returnsReference() || 0 !== $method->getNumberOfParameters() || $method->hasReturnType() ) { return false; }
			}
			$native = new \ReflectionClass( $class );
			return ! $native->isFinal() && ! $native->isAbstract();
		} catch ( \Throwable $error ) { return false; }
	}

	public static function taxonomy_compatible() {
		$class = 'ElementorPro\\Modules\\LoopBuilder\\Skins\\Skin_Loop_Post_Taxonomy';
		try {
			if ( ! self::compatible() || ! class_exists( $class ) ) { return false; }
			$native = new \ReflectionClass( $class );
			if ( $native->isFinal() || $native->isAbstract() ) { return false; }
			foreach ( array( 'render_post', '_register_controls_actions' ) as $name ) {
				$method = new \ReflectionMethod( $class, $name );
				if ( ! $method->isProtected() || $method->isFinal() || $method->isStatic() || $method->returnsReference() || $method->getNumberOfParameters() || $method->hasReturnType() ) { return false; }
			}
			// Called, not overridden: public/final methods, optional arguments and return types are valid.
			$provider = $native->getMethod( 'init_provider' );
			return ! $provider->isPrivate() && 0 === $provider->getNumberOfRequiredParameters();
		} catch ( \Throwable $error ) { return false; }
	}

	/** Read-only configuration admission; per-article runtime checks still apply. */
	public static function detection_reason( $settings, $candidate = null ) {
		try {
			if ( ! is_array( $settings ) || ( isset( $settings['_skin'] ) && ! in_array( $settings['_skin'], array( 'post', 'post_taxonomy' ), true ) ) ) { return 'skin'; }
			$id = Context::template_id( $settings );
			if ( null !== $id && null !== $candidate ) { $ids = Context::template_ids( $settings ); $id = is_array( $ids ) && in_array( $candidate, $ids, true ) ? $candidate : null; }
			if ( null === $id ) { return Context::bypass_reason(); }
			if ( ! self::compatible() || ( isset( $settings['_skin'] ) && 'post_taxonomy' === $settings['_skin'] && ! self::taxonomy_compatible() ) ) { return 'dependencies'; }
			if ( null !== $candidate && (int) $settings['template_id'] !== $candidate ) {
				$active = false;
				foreach ( isset( $settings['alternate_templates'] ) ? $settings['alternate_templates'] : array() as $row ) { if ( isset( $row['template_id'] ) && (int) $row['template_id'] === $candidate && ! empty( $row['repeat_template'] ) ) { $active = true; } }
				if ( ! $active || ( isset( $settings['_skin'] ) && 'post' !== $settings['_skin'] ) ) { return 'inactive-alternate'; }
			}
			$profile = Context::template_profile( $id );
			if ( null === $profile ) { return Context::bypass_reason(); }
			if ( $profile['description']['acf'] && ! Context::acf_definitions_supported( array_keys( $profile['description']['acf'] ) ) ) { return 'acf-contract'; }
			return '';
		} catch ( \Throwable $error ) { return 'context-error'; }
	}

	public static function register_adapter( $widget ) {
		try {
			if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ) { return; }
			$config = self::configuration_for( $widget );
			if ( ! $config['enabled'] || ! $config['templates'] || ! self::compatible() ) { return; }
			if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_skin' ) || ! method_exists( $widget, 'add_skin' ) || ! in_array( $widget->get_name(), array( 'loop-grid', 'loop-carousel' ), true ) ) { return; }
			require_once __DIR__ . '/class-native-skin.php';
			$original = $widget->get_skin( 'post' );
			if ( is_object( $original ) && 'ElementorPro\\Modules\\LoopBuilder\\Skins\\Skin_Loop_Post' === get_class( $original ) ) { $widget->add_skin( new Native_Skin( $widget ) ); }
			$original = $widget->get_skin( 'post_taxonomy' );
			if ( 'loop-grid' === $widget->get_name() && self::taxonomy_compatible() && is_object( $original ) && 'ElementorPro\\Modules\\LoopBuilder\\Skins\\Skin_Loop_Post_Taxonomy' === get_class( $original ) ) {
				require_once __DIR__ . '/class-native-taxonomy-skin.php';
				$widget->add_skin( new Native_Taxonomy_Skin( $widget ) );
			}
		} catch ( \Throwable $error ) { return; }
	}

	private static function preparation_available() {
		if ( is_admin() || is_user_logged_in() || ! self::compatible() ) { return false; }
		require_once __DIR__ . '/class-prepared-elements.php';
		return true;
	}

	/** Check only the native class being extended; one unavailable widget must not disable its siblings. */
	public static function preparation_compatible( $class ) {
		try {
			if ( ! class_exists( $class ) ) { return false; }
			$native = new \ReflectionClass( $class );
			$constructor = $native->getConstructor();
			$method = $native->getMethod( 'get_init_settings' );
			return ! $native->isFinal() && ! $native->isAbstract()
				&& $constructor && ! $constructor->isFinal() && ! $constructor->isPrivate() && $constructor->getNumberOfRequiredParameters() <= 2
				&& $method->isProtected() && ! $method->isFinal() && ! $method->isStatic() && ! $method->returnsReference()
				&& ! $method->hasReturnType() && 0 === $method->getNumberOfParameters();
		} catch ( \Throwable $error ) { return false; }
	}

	public static function register_prepared_widgets( $manager ) {
		if ( ! self::preparation_available() ) { return; }
		foreach ( array( 'heading' => 'Prepared_Heading', 'button' => 'Prepared_Button', 'text-editor' => 'Prepared_Text', 'spacer' => 'Prepared_Spacer', 'divider' => 'Prepared_Divider', 'image' => 'Prepared_Image', 'icon' => 'Prepared_Icon' ) as $name => $class ) {
			$original = $manager->get_widget_types( $name );
			$class = __NAMESPACE__ . '\\' . $class;
			if ( class_exists( $class ) && is_object( $original ) && get_class( $original ) === get_parent_class( $class ) ) { $manager->register( new $class() ); }
		}
	}

	public static function register_prepared_container( $manager ) {
		if ( ! self::preparation_available() ) { return; }
		$original = $manager->get_element_types( 'container' );
		if ( class_exists( __NAMESPACE__ . '\\Prepared_Container', false ) && is_object( $original ) && get_class( $original ) === 'Elementor\\Includes\\Elements\\Container' ) { $manager->register_element_type( new Prepared_Container() ); }
	}

	private static $observations = array();
	public static function observe( $widget, $id, $before ) {
		if ( ! is_int( $id ) && ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]*$/D', $id ) ) ) { return; }
		$key = $widget->get_name() . ':' . (int) $id;
		if ( ! isset( self::$observations[ $key ] ) && count( self::$observations ) < 100 ) { self::$observations[ $key ] = array( 'cards' => 0, 'native' => 0, 'html_hits' => 0 ); }
		if ( ! isset( self::$observations[ $key ] ) ) { return; }
		$hit = self::memo()->statistics()['hit'] > $before;
		++self::$observations[ $key ]['cards']; ++self::$observations[ $key ][ $hit ? 'html_hits' : 'native' ];
	}
	public static function observation( $kind, $id ) { $key = 'loop-' . $kind . ':' . (int) $id; return isset( self::$observations[ $key ] ) ? self::$observations[ $key ] : array( 'cards' => 0, 'native' => 0, 'html_hits' => 0 ); }

	public static function memo() {
		if ( null === self::$memo ) { self::$memo = new Request_Memo(); }
		return self::$memo;
	}
}
