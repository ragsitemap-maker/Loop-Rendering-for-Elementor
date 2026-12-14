<?php
/** Independent Carousel initial-display module; the host supplies the asset version. */
namespace Loop_Rendering_Carousel;
defined( 'ABSPATH' ) || exit;

final class Module {

	const OPTION = 'tib_loop_carousel_initial_display';
	const STYLE = 'tib-loop-carousel-initial-layout';
	const MARKER = 'tib-loop-carousel-initial-layout';
	private static $version;
	private static $booted = false;
	private static $observed = array();
	public static function observation( $id ) { return isset( self::$observed[ $id ] ) ? self::$observed[ $id ] : 0; }

	public static function boot( $version ) {
		if ( self::$booted || ! is_string( $version ) || '' === $version ) { return; }
		self::$booted = true;
		self::$version = $version;
		$config = self::configuration();
		if ( $config['enabled'] && $config['templates'] ) {
			// Enqueue before head styles print; per-widget enqueue would arrive too late for initial display.
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ), 30 );
			add_action( 'elementor/frontend/widget/before_render', array( __CLASS__, 'prepare_widget' ), 30 );
		}
	}

	public static function configuration() {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) { return array( 'enabled' => 0, 'templates' => array() ); }
		$ids = isset( $value['templates'] ) && is_array( $value['templates'] ) ? $value['templates'] : array();
		$ids = array_values( array_unique( array_filter( $ids, function ( $id ) { return is_int( $id ) && $id > 0; } ) ) );
		return array( 'enabled' => isset( $value['enabled'] ) && 1 === $value['enabled'] ? 1 : 0, 'templates' => array_slice( $ids, 0, 50 ) );
	}

	public static function sanitize( $value ) {
		$valid = is_array( $value ) && ! array_diff( array_keys( $value ), array( 'enabled', 'templates' ) );
		if ( ! is_array( $value ) ) { $value = array(); }
		$enabled = isset( $value['enabled'] ) ? $value['enabled'] : 0;
		$valid = $valid && in_array( $enabled, array( 0, 1, '0', '1' ), true );
		$input = isset( $value['templates'] ) ? $value['templates'] : '';
		// WordPress can sanitize again when storing the first canonical option value.
		if ( $valid && is_array( $input ) && count( $input ) <= 50 ) {
			$ids = array_filter( $input, function ( $id ) { return is_int( $id ) && $id > 0; } );
			if ( count( $ids ) === count( $input ) ) { return array( 'enabled' => (int) $enabled, 'templates' => array_values( array_unique( $input ) ) ); }
		}
		$valid = $valid && is_string( $input ) && strlen( $input ) <= 1000 && 1 === preg_match( '/^[0-9,\s]*$/D', $input );
		$ids = array();
		if ( $valid ) {
			foreach ( preg_split( '/[,\s]+/', trim( $input ), -1, PREG_SPLIT_NO_EMPTY ) as $token ) {
				$id = filter_var( $token, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
				if ( false === $id ) { $valid = false; break; }
				$ids[] = $id;
			}
			$ids = array_values( array_unique( $ids ) ); $valid = $valid && count( $ids ) <= 50;
		}
		if ( ! $valid ) {
			add_settings_error( self::OPTION, 'tib_invalid_carousel_templates', __( 'Enter up to 50 Loop Item template IDs (positive whole numbers), separated by commas or spaces.', 'loop-rendering-for-elementor' ) );
			return self::configuration();
		}
		return array( 'enabled' => (int) $enabled, 'templates' => $ids );
	}

	public static function render_description() {
		echo '<p>' . esc_html__( 'Show Loop Carousel cards at the widths and spacing configured in Elementor while the slider starts. This avoids an initial layout with one full-width card when multiple cards should be visible. The feature is off by default and applies to the Loop Item templates selected below.', 'loop-rendering-for-elementor' ) . '</p>';
		echo '<p>' . esc_html__( 'Uses the Carousel\'s existing responsive card count, gap, Offset Sides and Offset Width settings. Right-side previews are visible while the slider starts; left-side previews that need duplicate slides appear when Elementor initializes them. Elementor then handles sizing, navigation, swiping and autoplay. The initial-layout stylesheet changes starting geometry. Shared framework preparation and identical card rendering are separate optimizations; slider downloads and readiness remain native.', 'loop-rendering-for-elementor' ) . '</p>';
		echo '<p>' . esc_html__( 'Selected suitable Carousel cards also share native framework preparation. Different content still renders independently; fully matching cards may reuse completed HTML. Source details and individual verification report framework and HTML reuse separately. Grid and Carousel result identities remain separate.', 'loop-rendering-for-elementor' ) . '</p>';
		echo '<p>' . esc_html__( 'Applies to native post Loop Carousels on public pages for visitors who are not logged in. Uses the available native Carousel APIs. Dependency version changes alone do not disable this feature. Custom Carousel skins and editor previews keep Elementor\'s normal layout.', 'loop-rendering-for-elementor' ) . '</p>';
	}

	public static function compatible() {
		$class = 'ElementorPro\\Modules\\LoopBuilder\\Widgets\\Loop_Carousel';
		try {
			if ( ! class_exists( $class ) ) { return false; }
			// Only APIs called by prepare_widget; optional parameters and return types are unrestricted.
			foreach ( array( 'get_name' => 0, 'get_current_skin_id' => 0, 'get_skin' => 1, 'get_settings' => 0, 'get_render_attributes' => 2, 'add_render_attribute' => 4 ) as $name => $arguments ) {
				$method = new \ReflectionMethod( $class, $name );
				if ( ! $method->isPublic() || $method->isAbstract() || $method->getNumberOfRequiredParameters() > $arguments ) { return false; }
			}
			return true;
		} catch ( \Throwable $error ) { return false; }
	}

	/** Shared static ID and publication checks, independent of the saved selection. */
	public static function template_id( $settings ) {
		if ( ! is_array( $settings ) || ! empty( $settings['__dynamic__']['template_id'] ) || ! isset( $settings['template_id'] ) ) { return false; }
		$value = $settings['template_id'];
		if ( ! is_int( $value ) && ( ! is_string( $value ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $value ) ) ) { return false; }
		return filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	}

	public static function template_available( $id ) {
		$template = get_post( $id );
		return $template instanceof \WP_Post && 'publish' === $template->post_status && empty( $template->post_password )
			&& 'elementor_library' === $template->post_type && 'loop-item' === get_post_meta( $id, '_elementor_template_type', true );
	}

	public static function detection_reason( $settings ) {
		try {
			if ( ! is_array( $settings ) || ( isset( $settings['_skin'] ) && 'post' !== $settings['_skin'] ) ) { return 'skin'; }
			$id = self::template_id( $settings );
			if ( false === $id ) { return 'template-identity'; }
			if ( ! self::compatible() ) { return 'dependencies'; }
			if ( ! is_file( __DIR__ . '/assets/initial-layout.css' ) ) { return 'asset'; }
			return self::template_available( $id ) ? '' : 'publication';
		} catch ( \Throwable $error ) { return 'context-error'; }
	}

	private static function eligible_request() {
		if ( is_admin() || is_user_logged_in() || is_preview() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( function_exists( 'wp_is_rest_endpoint' ) && wp_is_rest_endpoint() )
			|| ! isset( $_SERVER['REQUEST_METHOD'] ) || ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) || ! self::compatible() ) { return false; }
		if ( function_exists( 'trp_is_translation_editor' ) && trp_is_translation_editor( 'true' ) ) { return false; }
		try {
			$elementor = \Elementor\Plugin::instance();
			foreach ( array( 'editor' => 'is_edit_mode', 'preview' => 'is_preview_mode', 'frontend' => 'is_static_render_mode' ) as $component => $method ) {
				if ( ! is_object( $elementor ) || ! isset( $elementor->$component ) || ! is_object( $elementor->$component ) || ! method_exists( $elementor->$component, $method ) ) { return false; }
			}
			return ! $elementor->editor->is_edit_mode() && ! $elementor->preview->is_preview_mode() && ! $elementor->frontend->is_static_render_mode();
		} catch ( \Throwable $error ) { return false; }
	}

	public static function enqueue_styles() {
		$config = self::configuration();
		if ( ! $config['enabled'] || ! $config['templates'] || ! self::eligible_request() || ! is_file( __DIR__ . '/assets/initial-layout.css' ) ) { return; }
		wp_enqueue_style( self::STYLE, plugins_url( 'assets/initial-layout.css', __FILE__ ), array( 'elementor-frontend' ), self::$version );
	}

	public static function prepare_widget( $widget ) {
		$config = self::configuration();
		if ( ! $config['enabled'] || ! $config['templates'] || ! self::eligible_request()
			|| ( ! wp_style_is( self::STYLE, 'enqueued' ) && ! wp_style_is( self::STYLE, 'done' ) ) ) { return; }
		try {
			if ( ! is_object( $widget ) || ! in_array( get_class( $widget ), array( 'ElementorPro\\Modules\\LoopBuilder\\Widgets\\Loop_Carousel', 'Loop_Rendering_Query_Admission\\Loop_Carousel' ), true )
				|| 'loop-carousel' !== $widget->get_name() || 'post' !== $widget->get_current_skin_id() ) { return; }
			$skin = $widget->get_skin( 'post' );
			if ( ! is_object( $skin ) || ! in_array( get_class( $skin ), array( 'ElementorPro\\Modules\\LoopBuilder\\Skins\\Skin_Loop_Post', 'Loop_Rendering_Grid\\Native_Skin' ), true ) ) { return; }
			$settings = $widget->get_settings();
			$id = self::template_id( $settings );
			if ( false === $id || ! in_array( $id, $config['templates'], true ) ) { return; }
			if ( ! self::template_available( $id ) ) { return; }
			$classes = $widget->get_render_attributes( '_wrapper', 'class' );
			// Native before_render can run before the wrapper's attributes exist.
			if ( null === $classes ) { $classes = array(); }
			if ( ! is_array( $classes ) ) { return; }
			if ( ! in_array( self::MARKER, $classes, true ) ) { $widget->add_render_attribute( '_wrapper', 'class', self::MARKER ); }
			if ( count( self::$observed ) < 100 || isset( self::$observed[ $id ] ) ) { self::$observed[ $id ] = self::observation( $id ) + 1; }
			// Native frontend offset controls are active only for infinite Carousels.
			// Width/breakpoint resolution stays with Elementor's generated CSS variables.
			if ( isset( $settings['infinite'], $settings['offset_sides'] ) && 'yes' === $settings['infinite']
				&& in_array( $settings['offset_sides'], array( 'left', 'right', 'both' ), true ) ) {
				$widget->add_render_attribute( '_wrapper', 'data-tib-carousel-offset', $settings['offset_sides'], true );
			}
		} catch ( \Throwable $error ) { return; }
	}
}
