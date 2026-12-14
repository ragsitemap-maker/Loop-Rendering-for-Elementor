<?php
namespace Loop_Rendering_For_Elementor;

defined( 'ABSPATH' ) || exit;

/** Settings API owner. Inventory and selection commit together in each existing option. */
final class Template_Settings {

	private static $page;
	private static $group;
	private static $sanitized = array();

	public static function boot( $page, $group ) {
		self::$page = $page; self::$group = $group;
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ), 25 );
	}

	public static function module( $kind ) {
		$classes = array( 'grid' => 'Loop_Rendering_Grid\\Module', 'carousel' => 'Loop_Rendering_Carousel\\Module' );
		return isset( $classes[ $kind ] ) && class_exists( $classes[ $kind ], false ) ? $classes[ $kind ] : null;
	}

	public static function tabs() {
		$tabs = array();
		if ( self::module( 'grid' ) ) { $tabs['grid'] = __( 'Loop Grid settings', 'loop-rendering-for-elementor' ); }
		if ( self::module( 'carousel' ) ) { $tabs['carousel'] = __( 'Loop Carousel settings', 'loop-rendering-for-elementor' ); }
		return $tabs;
	}

	public static function active_tab() {
		$tabs = self::tabs();
		$kind = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? wp_unslash( $_GET['tab'] ) : '';
		return isset( $tabs[ $kind ] ) ? $kind : key( $tabs );
	}

	public static function group( $kind ) { return self::$group . '_' . $kind; }
	public static function page( $kind ) { return self::$page . '_' . $kind; }

	public static function register_settings() {
		// admin_init also runs during AJAX. Do not register or translate settings there.
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) { return; }
		foreach ( self::tabs() as $kind => $title ) {
			$class = self::module( $kind );
			register_setting( self::group( $kind ), $class::OPTION, array(
				'type' => 'array', 'default' => array( 'enabled' => 0, 'templates' => array() ),
				'sanitize_callback' => array( __CLASS__, 'sanitize_' . $kind ), 'show_in_rest' => false,
			) );
			add_settings_section( $class::OPTION, '', array( $class, 'render_description' ), self::page( $kind ) );
			add_settings_field( $class::OPTION, $title, array( __CLASS__, 'render_' . $kind ), self::page( $kind ), $class::OPTION );
		}
	}

	private static function stored( $kind ) {
		$class = self::module( $kind );
		return get_option( $class::OPTION, array() );
	}

	public static function baseline( $kind ) { return hash( 'sha256', serialize( self::stored( $kind ) ) ); }

	/** Strict, bounded display metadata; never an alternative rendering admission policy. */
	private static function rows( $rows ) {
		if ( ! is_array( $rows ) || count( $rows ) > 2000 || ( $rows && array_keys( $rows ) !== range( 0, count( $rows ) - 1 ) ) ) { return false; }
		$result = array(); $seen = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || array_diff( array_keys( $row ), array( 'id', 'title', 'eligible', 'excluded', 'reasons', 'unverified', 'sources', 'sources_truncated' ) )
				|| ! isset( $row['id'], $row['title'], $row['eligible'], $row['excluded'], $row['reasons'] )
				|| ! is_string( $row['id'] ) || ! preg_match( '/^[1-9][0-9]{0,19}$/D', $row['id'] )
				|| false === filter_var( $row['id'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) )
				|| isset( $seen[ $row['id'] ] ) || ! is_string( $row['title'] ) || strlen( $row['title'] ) > 4800
				|| ! is_int( $row['eligible'] ) || $row['eligible'] < 0 || $row['eligible'] > 1000000000
				|| ! is_int( $row['excluded'] ) || $row['excluded'] < 0 || $row['excluded'] > 1000000000
				|| ! is_array( $row['reasons'] ) || count( $row['reasons'] ) > 50
				|| ( isset( $row['unverified'] ) && ! is_bool( $row['unverified'] ) ) ) { return false; }
			$reasons = array();
			foreach ( $row['reasons'] as $reason ) {
				if ( ! is_string( $reason ) || strlen( $reason ) > 8000 ) { return false; }
				$reasons[] = wp_strip_all_tags( $reason );
			}
			$sources = self::sources( isset( $row['sources'] ) ? $row['sources'] : array() );
			if ( false === $sources || ( isset( $row['sources_truncated'] ) && ! is_bool( $row['sources_truncated'] ) ) ) { return false; }
			$seen[ $row['id'] ] = true;
			$result[] = array( 'id' => $row['id'], 'title' => wp_strip_all_tags( $row['title'] ), 'eligible' => $row['eligible'],
				'excluded' => $row['excluded'], 'reasons' => array_values( array_unique( $reasons ) ), 'unverified' => ! empty( $row['unverified'] ), 'sources' => $sources, 'sources_truncated' => ! empty( $row['sources_truncated'] ) );
		}
		return $result;
	}

	private static function sources( $sources ) {
		if ( ! is_array( $sources ) || count( $sources ) > 100 || ( $sources && array_keys( $sources ) !== range( 0, count( $sources ) - 1 ) ) ) { return false; }
		$result = array();
		foreach ( $sources as $source ) {
			if ( ! is_array( $source ) || array_diff( array_keys( $source ), array( 'document', 'title', 'widget', 'skin', 'role', 'reason', 'suitable', 'mode' ) )
				|| ! isset( $source['document'], $source['title'], $source['widget'], $source['skin'], $source['role'], $source['reason'], $source['suitable'] )
				|| ! is_string( $source['document'] ) || ! preg_match( '/^[1-9][0-9]{0,18}$/D', $source['document'] ) || false === filter_var( $source['document'], FILTER_VALIDATE_INT )
				|| ! is_string( $source['title'] ) || strlen( $source['title'] ) > 4800 || ! is_string( $source['reason'] ) || strlen( $source['reason'] ) > 8000
				|| ! is_string( $source['widget'] ) || ! preg_match( '/^[a-zA-Z0-9_-]{0,64}$/D', $source['widget'] )
				|| ! is_string( $source['skin'] ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $source['skin'] )
				|| ! in_array( $source['role'], array( 'main', 'alternate' ), true ) || ! is_bool( $source['suitable'] ) ) { return false; }
			if ( isset( $source['mode'] ) && ! in_array( $source['mode'], array( 'excluded', 'layout-only', 'framework-only', 'framework-html' ), true ) ) { return false; }
			$source['title'] = wp_strip_all_tags( $source['title'] ); $source['reason'] = wp_strip_all_tags( $source['reason'] ); $result[] = $source;
		}
		return $result;
	}

	private static function scan( $value ) {
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'at', 'fingerprint' ) ) || ! isset( $value['at'], $value['fingerprint'] )
			|| ! is_int( $value['at'] ) || $value['at'] < 1 || $value['at'] > time() + 60 || ! is_string( $value['fingerprint'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $value['fingerprint'] ) ) { return false; }
		return $value;
	}

	public static function inventory( $kind ) {
		$class = self::module( $kind ); $stored = self::stored( $kind );
		$rows = is_array( $stored ) && isset( $stored['inventory'] ) ? self::rows( $stored['inventory'] ) : array();
		if ( false === $rows ) { $rows = array(); }
		$known = array_column( $rows, 'id' );
		foreach ( $class::configuration()['templates'] as $id ) {
			if ( in_array( (string) $id, $known, true ) ) { continue; }
			$post = get_post( $id );
			$rows[] = array( 'id' => (string) $id, 'title' => $post ? wp_html_excerpt( wp_strip_all_tags( $post->post_title ), 300 ) : '',
				'eligible' => 0, 'excluded' => 0, 'reasons' => array(), 'unverified' => true );
		}
		return $rows;
	}

	public static function sanitize_grid( $value ) { return self::sanitize( 'grid', $value ); }
	public static function sanitize_carousel( $value ) { return self::sanitize( 'carousel', $value ); }

	private static function invalid( $kind, $stale = false ) {
		$class = self::module( $kind );
		add_settings_error( $class::OPTION, $stale ? 'lre_stale_settings' : 'lre_invalid_settings', $stale
			? __( 'These settings changed after this page was opened. Reload the page before saving again.', 'loop-rendering-for-elementor' )
			: __( 'Settings were not saved. Use a valid detected list and select at most 50 template IDs.', 'loop-rendering-for-elementor' ) );
		return self::stored( $kind );
	}

	private static function sanitize( $kind, $value ) {
		if ( ! self::module( $kind ) ) { return array( 'enabled' => 0, 'templates' => array() ); }
		if ( ! current_user_can( 'manage_options' ) ) { return self::stored( $kind ); }
		// add_option can sanitize the exact result again during the first core save.
		if ( isset( self::$sanitized[ $kind ] ) && $value === self::$sanitized[ $kind ] ) { return $value; }
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'enabled', 'templates', 'inventory', 'baseline', 'scan' ) )
			|| ! isset( $value['baseline'] ) || ! is_string( $value['baseline'] ) ) { return self::invalid( $kind ); }
		if ( ! hash_equals( self::baseline( $kind ), $value['baseline'] ) ) { return self::invalid( $kind, true ); }
		$enabled = isset( $value['enabled'] ) ? $value['enabled'] : '0';
		if ( ! in_array( $enabled, array( '0', '1', 0, 1 ), true ) || ! isset( $value['inventory'] )
			|| ! is_string( $value['inventory'] ) || strlen( $value['inventory'] ) > 1048576 ) { return self::invalid( $kind ); }
		$rows = self::rows( json_decode( $value['inventory'], true, 16 ) );
		if ( JSON_ERROR_NONE !== json_last_error() || false === $rows ) { return self::invalid( $kind ); }
		$selected = isset( $value['templates'] ) ? $value['templates'] : '';
		if ( '' === $selected ) { $selected = array(); }
		if ( ! is_array( $selected ) || count( $selected ) > 50 ) { return self::invalid( $kind ); }
		$class = self::module( $kind ); $previous = $class::configuration()['templates']; $allowed = array();
		$unverified = array();
		foreach ( self::inventory( $kind ) as $row ) { if ( $row['unverified'] ) { $unverified[] = $row['id']; } }
		foreach ( $rows as $row ) {
			if ( $row['unverified'] && ! in_array( $row['id'], $unverified, true ) ) { return self::invalid( $kind ); }
			if ( $row['eligible'] > 0 || $row['unverified'] || in_array( (int) $row['id'], $previous, true ) ) { $allowed[] = (int) $row['id']; }
		}
		$ids = array();
		foreach ( $selected as $id ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]{0,19}$/D', $id ) ) { return self::invalid( $kind ); }
			$id = filter_var( $id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			if ( false === $id || ! in_array( $id, $allowed, true ) ) { return self::invalid( $kind ); }
			$ids[] = $id;
		}
		$result = $class::sanitize( array( 'enabled' => (int) $enabled, 'templates' => array_values( array_unique( $ids ) ) ) );
		$result['inventory'] = $rows;
		if ( isset( $value['scan'] ) && '' !== $value['scan'] ) {
			if ( ! is_string( $value['scan'] ) || strlen( $value['scan'] ) > 256 || false === ( $scan = self::scan( json_decode( $value['scan'], true ) ) ) ) { return self::invalid( $kind ); }
			$result['scan'] = $scan;
		} elseif ( is_array( self::stored( $kind ) ) && isset( self::stored( $kind )['scan'] ) ) { $result['scan'] = self::stored( $kind )['scan']; }
		self::$sanitized[ $kind ] = $result;
		return $result;
	}

	public static function render_grid() { self::render_control( 'grid' ); }
	public static function render_carousel() { self::render_control( 'carousel' ); }

	private static function render_control( $kind ) {
		if ( ! current_user_can( 'manage_options' ) || ! self::module( $kind ) ) { return; }
		$class = self::module( $kind ); $config = $class::configuration(); $rows = self::inventory( $kind ); $option = $class::OPTION;
		echo '<div class="lre-template-detection" data-lre-kind="' . esc_attr( $kind ) . '" data-lre-option="' . esc_attr( $option ) . '" aria-busy="false">';
		echo '<label><input type="checkbox" name="' . esc_attr( $option ) . '[enabled]" value="1" ' . checked( 1, $config['enabled'], false ) . '> ' . esc_html__( 'Enable this feature for the selected templates', 'loop-rendering-for-elementor' ) . '</label>';
		echo '<input type="hidden" name="' . esc_attr( $option ) . '[baseline]" value="' . esc_attr( self::baseline( $kind ) ) . '">';
		$stored = self::stored( $kind ); $scan = isset( $stored['scan'] ) ? self::scan( $stored['scan'] ) : false;
		echo '<input type="hidden" data-lre-scan name="' . esc_attr( $option ) . '[scan]" value="' . esc_attr( $scan ? wp_json_encode( $scan ) : '' ) . '">';
		$current = null;
		if ( $scan ) { try { $current = Template_Detector::fingerprint(); } catch ( \Throwable $error ) { $current = null; } }
		$stale = ! $scan || null === $current || ! hash_equals( $scan['fingerprint'], $current );
		echo '<p data-lre-freshness class="description">' . esc_html( $scan ? sprintf( __( 'Last complete detection (UTC): %s', 'loop-rendering-for-elementor' ), gmdate( 'Y-m-d H:i:s', $scan['at'] ) ) : __( 'No saved complete detection timestamp.', 'loop-rendering-for-elementor' ) ) . ' ' . esc_html( $scan && null === $current ? __( 'Detection freshness could not be checked. Your saved list is preserved.', 'loop-rendering-for-elementor' ) : ( $stale ? __( 'Results may be outdated. Run detection again.', 'loop-rendering-for-elementor' ) : __( 'Saved detection matches current documents and dependencies.', 'loop-rendering-for-elementor' ) ) ) . '</p>';
		echo '<input type="hidden" data-lre-inventory name="' . esc_attr( $option ) . '[inventory]" value="' . esc_attr( wp_json_encode( $rows ) ) . '">';
		echo '<input type="hidden" name="' . esc_attr( $option ) . '[templates]" value="">';
		echo '<p class="description">' . esc_html__( 'Select up to 50 templates, then save this tab. Detection and checkbox changes are saved only when you press Save Changes.', 'loop-rendering-for-elementor' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'After a complete detection, missing items turn grey and are removed when saved. Incomplete detection leaves your saved list and selections unchanged. Previously selected items that are currently unsuitable stay selected until you uncheck them; rendering checks still apply.', 'loop-rendering-for-elementor' ) . '</p>';
		Template_Detector::render_control( $kind );
		echo '<div data-lre-list><table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Apply', 'loop-rendering-for-elementor' ), __( 'Loop Item ID', 'loop-rendering-for-elementor' ), __( 'Title', 'loop-rendering-for-elementor' ),
			__( 'Suitable widget references', 'loop-rendering-for-elementor' ), __( 'Excluded widget references', 'loop-rendering-for-elementor' ), __( 'Status / reason', 'loop-rendering-for-elementor' ) ) as $title ) { echo '<th scope="col">' . esc_html( $title ) . '</th>'; }
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$selected = in_array( (int) $row['id'], $config['templates'], true );
			$disabled = ! $selected && ! $row['unverified'] && ! $row['eligible'];
			echo '<tr><td><input type="checkbox" data-lre-select name="' . esc_attr( $option ) . '[templates][]" value="' . esc_attr( $row['id'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Apply template %s', 'loop-rendering-for-elementor' ), $row['id'] ) ) . '" ' . checked( true, $selected, false ) . ( $disabled ? ' disabled' : '' ) . '></td>';
			foreach ( array( $row['id'], $row['title'], $row['eligible'], $row['excluded'], $row['unverified'] ? __( 'Previously selected; not yet detected', 'loop-rendering-for-elementor' ) : implode( '; ', $row['reasons'] ) ) as $cell ) { echo '<td>' . esc_html( $cell ) . '</td>'; }
			echo '</tr>';
		}
		echo '</tbody></table></div></div>';
	}
}
