<?php
namespace Loop_Rendering_Grid;
defined( 'ABSPATH' ) || exit;

/** Share native, unparsed control defaults; never share rendered element objects. */
final class Prepared_Settings {

	private const MAX_ENTRY_BYTES = 4194304;
	private static $scope;
	private static $schemas = array();
	private static $entries = array();
	private static $bytes = 0;
	private static $by_template = array();
	private static $by_kind = array();
	private static $kind = '';
	private static $counts = array( 'hit' => 0, 'miss' => 0, 'bypass' => 0 );

	public static function statistics( $template = null, $kind = null ) { if ( null !== $kind ) { $key = $kind . ':' . (int) $template; return isset( self::$by_kind[ $key ] ) ? self::$by_kind[ $key ] : array( 'observed' => 0, 'hit' => 0, 'miss' => 0 ); } if ( null !== $template ) { return isset( self::$by_template[ $template ] ) ? self::$by_template[ $template ] : array( 'observed' => 0, 'hit' => 0, 'miss' => 0 ); } return self::$counts + array( 'entries' => count( self::$entries ), 'bytes' => self::$bytes ); }

	public static function run( $template, $native, $kind = '' ) {
		$previous = self::$scope; $previous_kind = self::$kind;
		$keys = array();
		foreach ( is_array( $template ) ? $template : array( $template ) as $id ) {
			$raw = get_post_meta( $id, '_elementor_data', true );
			$kit = get_option( 'elementor_active_kit', 0 );
			global $TRP_LANGUAGE;
			$identity = array( $id, $raw, get_locale(), function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : '', isset( $TRP_LANGUAGE ) ? $TRP_LANGUAGE : '', $kit, $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : array() );
			if ( self::plain( $identity ) ) { $keys[ (int) $id ] = hash( 'sha256', serialize( $identity ) ); }
		}
		self::$scope = $keys; self::$kind = $kind;
		try { return $native(); }
		finally { self::$scope = $previous; self::$kind = $previous_kind; }
	}

	public static function initialize( $element, $native, $raw = null ) {
		$document = \Elementor\Plugin::instance()->documents->get_current();
		if ( null === self::$scope || ! is_object( $document ) || ! isset( self::$scope[ (int) $document->get_main_id() ] ) ) { return $native(); }
		$id = (int) $document->get_main_id();
		if ( ! isset( self::$by_template[ $id ] ) && count( self::$by_template ) < 100 ) { self::$by_template[ $id ] = array( 'observed' => 0, 'hit' => 0, 'miss' => 0 ); }
		self::record( $id, 'observed' );
		if ( null === $raw ) { $raw = $element->get_data( 'settings' ); }
		$manager = \Elementor\Plugin::instance()->controls_manager;
		$registry = $manager->get_controls();
		$type = $element->get_name();
		if ( ! self::plain( $raw ) ) { ++self::$counts['bypass']; return $native(); }
		$stacks = self::stacks( $manager, $element );
		$schema_slot = $type . ':' . ( null !== $stacks ? (int) $stacks[3] . ':' . (int) $stacks[4] : 'default' );
		// Native registry arrays are stable until a control stack changes. Do not remerge common widget controls on every hit.
		if ( null !== $stacks && isset( self::$schemas[ $schema_slot ] ) && self::$schemas[ $schema_slot ]['stacks'] === $stacks ) {
			$controls = self::$schemas[ $schema_slot ]['controls'];
		} else { $controls = $element->get_controls(); $stacks = self::stacks( $manager, $element ); }
		if ( ! isset( self::$schemas[ $schema_slot ] ) || self::$schemas[ $schema_slot ]['controls'] !== $controls ) {
			if ( ! self::plain( $controls ) ) { ++self::$counts['bypass']; return $native(); }
			$types = array();
			foreach ( $controls as $control ) { if ( isset( $control['type'] ) ) { $types[ $control['type'] ] = true; } }
		} else { $types = self::$schemas[ $schema_slot ]['types']; }
		$objects = array();
		$defaults = array();
		foreach ( $types as $control_type => $unused ) {
			$object = isset( $registry[ $control_type ] ) ? $registry[ $control_type ] : null;
			if ( ! $object instanceof \Elementor\Base_Data_Control ) { continue; }
			$class = get_class( $object );
			if ( ! self::native_control( $class ) ) { ++self::$counts['bypass']; return $native(); }
			$objects[ $control_type ] = array( $class, spl_object_hash( $object ) );
			$defaults[ $control_type ] = array( $object->get_settings(), $object->get_default_value() );
		}
		// Compare actual structures and control identities: mutations cannot reuse an old schema.
		if ( ! isset( self::$schemas[ $schema_slot ] ) || self::$schemas[ $schema_slot ]['controls'] !== $controls || self::$schemas[ $schema_slot ]['objects'] !== $objects || self::$schemas[ $schema_slot ]['defaults'] !== $defaults ) {
			if ( ! self::plain( $defaults ) ) { ++self::$counts['bypass']; return $native(); }
			self::$schemas[ $schema_slot ] = array( 'controls' => $controls, 'stacks' => null !== $stacks && self::plain( $stacks ) ? $stacks : null, 'types' => $types, 'objects' => $objects, 'defaults' => $defaults, 'key' => hash( 'sha256', serialize( array( $controls, $objects, $defaults ) ) ) );
		}
		$key = hash( 'sha256', serialize( array( self::$scope[ (int) $document->get_main_id() ], $type, $element->get_id(), $raw, self::$schemas[ $schema_slot ]['key'] ) ) );
		if ( isset( self::$entries[ $key ] ) ) {
			++self::$counts['hit']; self::record( $id, 'hit' );
			return self::$entries[ $key ]['settings'];
		}
		++self::$counts['miss']; self::record( $id, 'miss' );
		$prepared = $native();
		if ( is_array( $prepared ) && self::plain( $prepared ) ) {
			$bytes = strlen( serialize( $prepared ) );
			if ( $bytes <= self::MAX_ENTRY_BYTES ) {
				// Keep every eligible identity until request end; total bytes are diagnostic only.
				// Native initialization can recursively publish this key before returning.
				if ( isset( self::$entries[ $key ] ) ) { self::$bytes -= self::$entries[ $key ]['bytes']; }
				self::$entries[ $key ] = array( 'settings' => $prepared, 'bytes' => $bytes ); self::$bytes += $bytes;
			}
		}
		return $prepared;
	}

	private static function record( $id, $event ) {
		if ( isset( self::$by_template[ $id ] ) ) { ++self::$by_template[ $id ][ $event ]; }
		$key = self::$kind . ':' . $id;
		if ( ! isset( self::$by_kind[ $key ] ) && count( self::$by_kind ) < 100 ) { self::$by_kind[ $key ] = array( 'observed' => 0, 'hit' => 0, 'miss' => 0 ); }
		if ( isset( self::$by_kind[ $key ] ) ) { ++self::$by_kind[ $key ][ $event ]; }
	}

	private static function stacks( $manager, $element ) {
		if ( ! method_exists( $manager, 'get_stacks' ) || ! method_exists( $element, 'get_unique_name' ) || ! class_exists( 'Elementor\\Core\\Frontend\\Performance' ) ) { return null; }
		$optimized = \Elementor\Plugin::instance()->experiments->is_feature_active( 'e_optimized_markup' );
		$style_controls = \Elementor\Core\Frontend\Performance::is_use_style_controls();
		return array( $manager->get_stacks( $element->get_unique_name() ), $manager->get_stacks( 'common' ), $manager->get_stacks( 'common-optimized' ), $optimized, $style_controls );
	}

	private static function native_control( $class ) {
		// Inspected Core 4.3.4/4.3.5 get_value/default implementations read only raw control/settings data.
		return in_array( $class, array(
			'Elementor\\Control_Select', 'Elementor\\Control_Hidden', 'Elementor\\Control_Switcher', 'Elementor\\Control_URL',
			'Elementor\\Control_Choose', 'Elementor\\Control_Color', 'Elementor\\Control_Media', 'Elementor\\Control_Text',
			'Elementor\\Control_Number', 'Elementor\\Control_Gallery', 'Elementor\\Control_Popover_Toggle', 'Elementor\\Control_Slider',
			'Elementor\\Control_Select2', 'Elementor\\Control_Visual_Choice', 'Elementor\\Control_Animation', 'Elementor\\Control_Textarea',
			'Elementor\\Control_Gaps', 'Elementor\\Control_Dimensions', 'Elementor\\Control_Box_Shadow', 'Elementor\\Control_Code',
			'Elementor\\Control_Icons', 'Elementor\\Control_Hover_Animation', 'Elementor\\Control_Font', 'Elementor\\Control_Text_Shadow',
			'Elementor\\Control_Wysiwyg',
		), true );
	}

	private static function plain( $value, $depth = 0 ) {
		if ( $depth > 25 || is_object( $value ) || is_resource( $value ) ) { return false; }
		if ( is_array( $value ) ) { foreach ( $value as $item ) { if ( ! self::plain( $item, $depth + 1 ) ) { return false; } } }
		return true;
	}
}
