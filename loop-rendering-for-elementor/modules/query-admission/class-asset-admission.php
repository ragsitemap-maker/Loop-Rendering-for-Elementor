<?php
namespace Loop_Rendering_Query_Admission;
defined( 'ABSPATH' ) || exit;

/** Preserve the existing Plus generator; correct only known non-post input paths. */
final class Asset_Admission {
	private static $instance;
	private $native;

	private function __construct( $native ) { $this->native = $native; }

	public static function register() {
		if ( self::$instance ) { return 'registered'; }
		if ( ! function_exists( 'l_theplus_generator' ) || ! class_exists( 'L_Plus_Generator' ) ) { return 'api-unavailable'; }
		$native = l_theplus_generator();
		if ( ! is_object( $native ) || 'L_Plus_Generator' !== get_class( $native ) ) { return 'existing-extension'; }
		foreach ( array( 'tp_before_enqueue_styles' => 0, 'get_post_type_post_id' => 0, 'load_asset_per_file' => 1, 'header_init_load_data' => 2 ) as $method => $arity ) {
			if ( ! Module::readable_call( $native, $method, $arity ) ) { return 'api-unavailable'; }
		}
		$bindings = array(
			array( 'elementor/frontend/before_enqueue_styles', 'tp_before_enqueue_styles', 'before_styles', 1 ),
			array( 'elementor/files/file_name', 'load_asset_per_file', 'file_name', 2 ),
		);
		foreach ( $bindings as &$binding ) {
			$priority = has_filter( $binding[0], array( $native, $binding[1] ) );
			$hook = $GLOBALS['wp_filter'][$binding[0]] ?? null;
			if ( false === $priority || ! is_object( $hook ) || 'WP_Hook' !== get_class( $hook ) || doing_filter( $binding[0] ) ) { return 'hook-conflict'; }
			$registry = get_object_vars( $hook )['callbacks'] ?? null;
			if ( ! is_array( $registry ) ) { return 'hook-conflict'; }
			$property = new \ReflectionProperty( $hook, 'callbacks' );
			if ( method_exists( $property, 'isReadOnly' ) && $property->isReadOnly() ) { return 'hook-conflict'; }
			$callbacks = $registry[$priority] ?? array();
			$key = _wp_filter_build_unique_id( $binding[0], array( $native, $binding[1] ), $priority );
			if ( ! isset( $callbacks[$key] ) || array( 'function' => array( $native, $binding[1] ), 'accepted_args' => 1 ) !== $callbacks[$key] ) { return 'hook-conflict'; }
			$binding[] = $priority;
			$binding[] = $key;
		}
		unset( $binding );
		$adapter = new self( $native );
		foreach ( $bindings as $binding ) {
			// Replace this public registry slot in place: peers retain their exact order.
			// No priority is added/removed, and neither hook is currently being iterated.
			$callback = array( $adapter, $binding[2] );
			$key = _wp_filter_build_unique_id( $binding[0], $callback, $binding[4] );
			$callbacks = array();
			foreach ( $GLOBALS['wp_filter'][$binding[0]]->callbacks[$binding[4]] as $id => $entry ) {
				$callbacks[ $id === $binding[5] ? $key : $id ] = $id === $binding[5]
					? array( 'function' => $callback, 'accepted_args' => $binding[3] ) : $entry;
			}
			$GLOBALS['wp_filter'][$binding[0]]->callbacks[$binding[4]] = $callbacks;
		}
		self::$instance = $adapter;
		return 'registered';
	}

	public function before_styles() {
		$object = get_queried_object();
		if ( Module::eligible_request() && ( $object instanceof \WP_Term || $object instanceof \WP_User ) ) {
			// Keep the generator's native archive identity initialization for later asset work.
			$this->native->get_post_type_post_id();
			return;
		}
		return $this->native->tp_before_enqueue_styles();
	}

	public function file_name( $name, $file = null ) {
		$term = Module::taxonomy_term();
		$class = 'ElementorPro\\Modules\\LoopBuilder\\Files\\Css\\Loop_Dynamic_CSS';
		if ( is_string( $name ) && ! empty( $name ) && Module::eligible_request() && $term && is_object( $file ) && $class === get_class( $file )
			&& Module::readable_call( $file, 'get_post_id', 0 ) && Module::readable_call( $file, 'get_post_id_for_data', 0 )
			&& (int) $term->term_id === Module::positive_id( $file->get_post_id() ) ) {
			$template = Module::positive_id( $file->get_post_id_for_data() );
			if ( $template ) {
				$this->native->header_init_load_data( 'post', $template );
				return $name;
			}
		}
		return $this->native->load_asset_per_file( $name );
	}
}
