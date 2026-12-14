<?php
/** Read admission for native preview and Loop pagination; no query or result cache. */
namespace Loop_Rendering_Query_Admission;
defined( 'ABSPATH' ) || exit;

final class Module {

	private static $booted = false;
	private static $status = array();
	private static $widgets = array();

	public static function boot() {
		if ( self::$booted ) { return; }
		self::$booted = true;
		add_action( 'elementor/init', array( __CLASS__, 'register_preview' ), PHP_INT_MAX );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widgets' ), PHP_INT_MAX );
		add_action( 'elementor/documents/register', array( __CLASS__, 'register_taxonomy_document' ), PHP_INT_MAX );
		add_action( 'wp', array( __CLASS__, 'register_asset_reads' ), PHP_INT_MAX );
	}

	/** Request-local diagnostics; never persist an applied/skipped decision. */
	public static function status() { return self::$status; }

	public static function eligible_request() {
		return ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! ( function_exists( 'wp_is_rest_endpoint' ) && wp_is_rest_endpoint() )
			&& in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true );
	}

	/** Positive native IDs, without turning unknown scalar data into another identity. */
	public static function positive_id( $value ) {
		if ( ! is_int( $value ) && ! is_string( $value ) ) { return 0; }
		$id = (int) $value;
		return $id > 0 && (string) $id === (string) $value ? $id : 0;
	}

	/** Native taxonomy Loop state; the surrounding queried object may still be a post. */
	public static function taxonomy_term() {
		$query = $GLOBALS['wp_query'] ?? null;
		$term = is_object( $query ) ? ( $query->loop_term ?? null ) : null;
		return ! empty( $query->is_loop_taxonomy ) && $term instanceof \WP_Term && self::positive_id( $term->term_id ) ? $term : null;
	}

	/** Called APIs may add optional arguments and return types without breaking callers. */
	public static function readable_call( $class, $name, $arity, $static = false ) {
		if ( ! method_exists( $class, $name ) ) { return false; }
		$method = new \ReflectionMethod( $class, $name );
		if ( ! $method->isPublic() || $method->isStatic() !== $static || $method->isAbstract()
			|| $method->getNumberOfRequiredParameters() > $arity || $method->getNumberOfParameters() < $arity ) { return false; }
		foreach ( array_slice( $method->getParameters(), 0, $arity ) as $parameter ) {
			if ( $parameter->hasType() || $parameter->isPassedByReference() || $parameter->isVariadic() ) { return false; }
		}
		return true;
	}

	public static function register_taxonomy_document( $manager ) {
		self::$status['taxonomy-document'] = 'request-outside-scope';
		if ( ! self::eligible_request() ) { return; }
		$class = 'ElementorPro\\Modules\\LoopBuilder\\Documents\\Loop';
		$base = 'Elementor\\Core\\Base\\Document';
		self::$status['taxonomy-document'] = 'api-unavailable';
		if ( ! is_object( $manager ) || 'Elementor\\Core\\Documents_Manager' !== get_class( $manager )
			|| ! class_exists( $class ) || ! is_subclass_of( $class, $base )
			|| ! self::readable_call( $manager, 'get_document_type', 1 ) || ! self::readable_call( $manager, 'register_document_type', 2 )
			|| ! self::readable_call( $class, 'get_property', 1, true )
			|| ! self::readable_call( $base, 'get_container_attributes', 0 )
			|| ! self::readable_call( $class, 'get_container_attributes', 0 )
			|| ! is_file( __DIR__ . '/class-taxonomy-document.php' ) ) { return; }
		$reflection = new \ReflectionClass( $class );
		$method = $reflection->getMethod( 'get_container_attributes' );
		if ( ! self::subclassable( $reflection ) || $method->isFinal() || $method->hasReturnType()
			|| $method->returnsReference() || $method->getNumberOfParameters() ) { return; }
		$current = $manager->get_document_type( 'loop-item' );
		if ( Taxonomy_Document::class === $current ) { self::$status['taxonomy-document'] = 'registered'; return; }
		self::$status['taxonomy-document'] = 'existing-extension';
		if ( $class !== $current ) { return; }
		// The public registration also assigns CPT defaults. Do not overwrite a later owner.
		$registry = new \ReflectionClass( $manager );
		self::$status['taxonomy-document'] = 'registry-state';
		if ( ! $registry->hasProperty( 'cpt' ) ) { return; }
		$property = $registry->getProperty( 'cpt' );
		$property->setAccessible( true );
		if ( $property->isStatic() || ! $property->isInitialized( $manager ) ) { return; }
		$cpt = $property->getValue( $manager );
		$types = $class::get_property( 'cpt' );
		if ( ! is_array( $cpt ) || ! is_array( $types ) ) { return; }
		foreach ( $types as $type ) {
			if ( ! is_string( $type ) || 'loop-item' !== ( $cpt[$type] ?? null ) ) { return; }
		}
		require_once __DIR__ . '/class-taxonomy-document.php';
		$manager->register_document_type( 'loop-item', Taxonomy_Document::class );
		self::$status['taxonomy-document'] = 'registered';
	}

	public static function register_asset_reads() {
		self::$status['asset-reads'] = 'request-outside-scope';
		if ( ! self::eligible_request() ) { return; }
		self::$status['asset-reads'] = 'api-unavailable';
		if ( ! is_file( __DIR__ . '/class-asset-admission.php' ) ) { return; }
		require_once __DIR__ . '/class-asset-admission.php';
		self::$status['asset-reads'] = Asset_Admission::register();
	}

	private static function subclassable( \ReflectionClass $class ) {
		return ! $class->isFinal() && ! $class->isAbstract()
			&& ! ( method_exists( $class, 'isReadOnly' ) && $class->isReadOnly() );
	}

	/** The module registry exposes untyped calls; an altered signature stays native. */
	private static function registry_call( $class, $name, $arity, $static = false ) {
		if ( ! method_exists( $class, $name ) ) { return false; }
		$method = new \ReflectionMethod( $class, $name );
		if ( ! $method->isPublic() || $method->isStatic() !== $static || $method->isAbstract()
			|| $method->getNumberOfRequiredParameters() > $arity || $method->getNumberOfParameters() !== $arity ) { return false; }
		foreach ( $method->getParameters() as $parameter ) {
			if ( $parameter->hasType() || $parameter->isPassedByReference() || $parameter->isVariadic() ) { return false; }
		}
		return true;
	}

	private static function preview_contract( $class ) {
		$reflection = new \ReflectionClass( $class );
		if ( ! self::subclassable( $reflection ) || $reflection->getProperties( \ReflectionProperty::IS_PUBLIC )
			|| ( $reflection->getConstructor() && $reflection->getConstructor()->isFinal() ) ) { return false; }
		$methods = array(
			'filter_query_control_args' => array( 'query_vars', true ),
			'switch_to_preview_query' => array(), 'restore_current_query' => array(),
			'filter_post_terms_taxonomy_arg' => array( 'taxonomy_args', true ),
			'on_atomic_before_render' => array( 'document', false ),
			'on_atomic_after_render' => array( 'document', false ),
		);
		foreach ( $reflection->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
			if ( '__construct' !== $method->name && ! array_key_exists( $method->name, $methods ) ) { return false; }
		}
		foreach ( $methods as $name => $argument ) {
			if ( ! $reflection->hasMethod( $name ) ) { return false; }
			$method = $reflection->getMethod( $name );
			if ( ! $method->isPublic() || $method->isFinal() || $method->isStatic() || $method->returnsReference()
				|| $method->hasReturnType() || $method->getNumberOfParameters() !== ( $argument ? 1 : 0 ) ) { return false; }
			if ( $argument ) {
				$parameter = $method->getParameters()[0];
				if ( $parameter->hasType() || $parameter->isPassedByReference() || $parameter->isVariadic()
					|| $parameter->getName() !== $argument[0] || $parameter->isOptional() === $argument[1] ) { return false; }
			}
		}
		return true;
	}

	public static function register_preview() {
		self::$status['preview'] = 'request-outside-scope';
		if ( ! self::eligible_request() ) { return; }
		$class = 'ElementorPro\\Modules\\ThemeBuilder\\Classes\\Preview_Manager';
		$module_class = 'ElementorPro\\Modules\\ThemeBuilder\\Module';
		self::$status['preview'] = 'api-unavailable';
		if ( ! class_exists( $class ) || ! class_exists( $module_class ) || ! self::preview_contract( $class )
			|| ! self::registry_call( $module_class, 'instance', 0, true )
			|| ! self::registry_call( $module_class, 'get_preview_manager', 0 )
			|| ! self::registry_call( $module_class, 'add_component', 2 )
			|| ! class_exists( 'Elementor\\Plugin' ) || ! self::registry_call( 'Elementor\\Plugin', 'instance', 0, true )
			|| ! method_exists( 'Elementor\\Core\\Documents_Manager', 'get' )
			|| ! is_file( __DIR__ . '/class-preview-admission.php' ) ) { return; }
		$get_document = new \ReflectionMethod( 'Elementor\\Core\\Documents_Manager', 'get' );
		if ( ! $get_document->isPublic() || $get_document->isStatic() || $get_document->getNumberOfRequiredParameters() > 1
			|| $get_document->getNumberOfParameters() < 1 || $get_document->getParameters()[0]->isPassedByReference()
			|| $get_document->getParameters()[0]->hasType() || $get_document->getParameters()[0]->isVariadic() ) { return; }
		$module = $module_class::instance();
		if ( ! is_object( $module ) || ! is_a( $module, $module_class ) ) { return; }
		$native = $module->get_preview_manager();
		if ( $native instanceof Preview_Admission ) { self::$status['preview'] = 'registered'; return; }
		self::$status['preview'] = 'existing-extension';
		if ( ! is_object( $native ) || get_class( $native ) !== $class || get_object_vars( $native ) ) { return; }
		$bindings = array(
			array( 'elementor/query/get_query_args/current_query', 'filter_query_control_args' ),
			array( 'elementor/theme/posts_archive/query_posts/query_vars', 'filter_query_control_args' ),
			array( 'elementor/template-library/before_get_source_data', 'switch_to_preview_query' ),
			array( 'elementor/dynamic_tags/before_render', 'switch_to_preview_query' ),
		);
		foreach ( $bindings as &$binding ) {
			$priority = has_filter( $binding[0], array( $native, $binding[1] ) );
			$callbacks = false === $priority ? array() : ( $GLOBALS['wp_filter'][$binding[0]]->callbacks[$priority] ?? array() );
			self::$status['preview'] = 'callback-contract';
			// Removing and re-adding a peer would change its order. Leave that hook set untouched.
			if ( 1 !== count( $callbacks ) ) { return; }
			$binding[] = $priority;
			$binding[] = (int) reset( $callbacks )['accepted_args'];
		}
		unset( $binding );
		require_once __DIR__ . '/class-preview-admission.php';
		$guard = new Preview_Admission( $native );
		foreach ( $bindings as list( $hook, $method, $priority, $arguments ) ) {
			remove_filter( $hook, array( $native, $method ), $priority );
			add_filter( $hook, array( $guard, $method ), $priority, $arguments );
		}
		$module->add_component( 'preview', $guard );
		self::$status['preview'] = 'registered';
	}

	public static function widget_admitted( $name ) { return ! empty( self::$widgets[$name] ); }

	/** Adopt only a stateless type prototype; its native skins and hooks already exist. */
	private static function widget_type_state( $widget, \ReflectionClass $class ) {
		// Do not create an uninitialized object whose destructor could run on incomplete state.
		if ( $class->hasMethod( '__destruct' ) || ! $class->hasMethod( 'is_type_instance' ) ) { return false; }
		$type = $class->getMethod( 'is_type_instance' );
		if ( ! $type->isPublic() || $type->isStatic() || $type->getNumberOfRequiredParameters()
			|| true !== $widget->is_type_instance() ) { return false; }
		// Include private/protected/dynamic fields without copying or assuming their names.
		return (array) $widget === (array) $class->newInstanceWithoutConstructor();
	}

	public static function register_widgets( $manager ) {
		self::$status['widgets'] = 'request-outside-scope';
		if ( ! self::eligible_request() ) { return; }
		self::$status['widgets'] = 'api-unavailable';
		if ( ! is_object( $manager ) || ! is_callable( array( $manager, 'get_widget_types' ) )
			|| ! is_callable( array( $manager, 'register' ) ) || ! is_file( __DIR__ . '/class-loop-widgets.php' ) ) { return; }
		$get = new \ReflectionMethod( $manager, 'get_widget_types' );
		$register = new \ReflectionMethod( $manager, 'register' );
		if ( $get->getNumberOfRequiredParameters() > 1 || $get->getNumberOfParameters() !== 1 || $get->isStatic()
			|| $get->getParameters()[0]->hasType() || $get->getParameters()[0]->isPassedByReference() || $get->getParameters()[0]->isVariadic()
			|| $register->getNumberOfRequiredParameters() > 1 || $register->getNumberOfParameters() !== 1 || $register->isStatic()
			|| $register->getParameters()[0]->isPassedByReference() || $register->getParameters()[0]->isVariadic() ) { return; }
		$types = array(
			'loop-grid' => array( 'ElementorPro\\Modules\\LoopBuilder\\Widgets\\Loop_Grid', 'Loop_Grid' ),
			'loop-carousel' => array( 'ElementorPro\\Modules\\LoopBuilder\\Widgets\\Loop_Carousel', 'Loop_Carousel' ),
		);
		$ready = array();
		foreach ( $types as $name => list( $parent, $child ) ) {
			$child = __NAMESPACE__ . '\\' . $child;
			$widget = $manager->get_widget_types( $name );
			if ( is_object( $widget ) && get_class( $widget ) === $child ) { continue; }
			self::$status[$name] = 'existing-extension-or-unavailable';
			if ( ! is_object( $widget ) || get_class( $widget ) !== $parent ) { continue; }
			$class = new \ReflectionClass( $parent );
			$constructor = $class->getConstructor();
			self::$status[$name] = 'api-unavailable';
			if ( ! self::subclassable( $class ) || ( $constructor && ( ! $constructor->isPublic() || $constructor->getNumberOfRequiredParameters() ) )
				|| ! $class->hasMethod( 'has_multiple_posts_widgets_on_page' ) ) { continue; }
			$method = $class->getMethod( 'has_multiple_posts_widgets_on_page' );
			$return = $method->getReturnType();
			if ( ! $method->isPublic() || $method->isFinal() || $method->isStatic() || $method->returnsReference()
				|| $method->getNumberOfParameters() || ! $return instanceof \ReflectionNamedType
				|| 'bool' !== $return->getName() || $return->allowsNull() ) { continue; }
			$type = $register->getParameters()[0]->getType();
			if ( $type && ( ! $type instanceof \ReflectionNamedType || $type->isBuiltin() || ! is_a( $parent, $type->getName(), true ) ) ) { continue; }
			self::$status[$name] = 'prototype-state';
			if ( ! self::widget_type_state( $widget, $class ) ) { continue; }
			self::$widgets[$name] = true;
			$ready[$name] = $child;
		}
		if ( ! $ready ) { return; }
		require __DIR__ . '/class-loop-widgets.php';
		foreach ( $ready as $name => $child ) {
			// Re-running the type constructor would register every skin/control hook twice.
			// Data-bearing widget instances still inherit the complete native constructor.
			$manager->register( ( new \ReflectionClass( $child ) )->newInstanceWithoutConstructor() );
			self::$status[$name] = 'registered';
		}
		self::$status['widgets'] = 'registered';
	}
}
