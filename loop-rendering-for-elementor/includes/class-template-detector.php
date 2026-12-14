<?php
namespace Loop_Rendering_For_Elementor;
defined( 'ABSPATH' ) || exit;

/** Admin-only, bounded, read-only inventory. Rendering policy stays with each module. */
final class Template_Detector {
	const ACTION = 'lre_detect_templates';
	const BATCH = 10;
	const MAX_BYTES = 2097152;
	const MAX_NODES = 3000;
	private static $page;
	private static $version;

	public static function boot( $page, $version ) {
		self::$page = $page; self::$version = $version;
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
	}

	private static function module( $kind ) {
		$class = 'grid' === $kind ? 'Loop_Rendering_Grid\\Module' : 'Loop_Rendering_Carousel\\Module';
		return in_array( $kind, array( 'grid', 'carousel' ), true ) && class_exists( $class, false ) ? $class : null;
	}

	public static function render_control( $kind ) {
		if ( ! current_user_can( 'manage_options' ) || ! self::module( $kind ) ) { return; }
		if ( ! is_file( dirname( __DIR__ ) . '/assets/js/template-detector.js' ) ) {
			echo '<p>' . esc_html__( 'Template detection is unavailable. Restore the complete plugin files.', 'loop-rendering-for-elementor' ) . '</p>';
			return;
		}
		echo '<p>';
		echo '<button type="button" class="button" data-lre-start>' . esc_html__( 'Detect suitable templates', 'loop-rendering-for-elementor' ) . '</button> ';
		echo '<button type="button" class="button" data-lre-stop hidden style="display:none">' . esc_html__( 'Stop detection', 'loop-rendering-for-elementor' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Read published, unprotected Elementor documents in small batches. Counts are widget references in saved documents, not rendered cards or public-page views. Shared documents are counted once, without expanding their embeds.', 'loop-rendering-for-elementor' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Suitable template settings still require the normal article, language and public-request checks when rendering. Counts below describe saved widget references, not rendered cards.', 'loop-rendering-for-elementor' ) . '</p>';
		echo '<p data-lre-status role="status" aria-live="polite"></p><div data-lre-results></div>';
		echo '<noscript><p>' . esc_html__( 'Enable JavaScript to run template detection.', 'loop-rendering-for-elementor' ) . '</p></noscript>';
	}

	public static function enqueue( $hook ) {
		if ( 'tools_page_' . self::$page !== $hook || ! current_user_can( 'manage_options' )
			|| ! is_file( dirname( __DIR__ ) . '/assets/js/template-detector.js' ) ) { return; }
		wp_enqueue_script( 'lre-template-detector', plugins_url( 'assets/js/template-detector.js', dirname( __DIR__ ) . '/loop-rendering-for-elementor.php' ), array(), self::$version, true );
		wp_localize_script( 'lre-template-detector', 'lreTemplateDetection', array(
			'url' => admin_url( 'admin-ajax.php' ), 'action' => self::ACTION, 'nonce' => wp_create_nonce( self::ACTION ),
			'editBase' => admin_url( 'post.php?post=' ),
			'labels' => array(
				'frameworkHtml' => __( 'Shared framework; identical HTML when runtime inputs match', 'loop-rendering-for-elementor' ),
				'frameworkOnly' => __( 'Shared framework only; content renders natively for every card', 'loop-rendering-for-elementor' ),
				'layoutOnly' => __( 'Initial layout only; card rendering stays native', 'loop-rendering-for-elementor' ),
				'sources' => __( 'Reference sources', 'loop-rendering-for-elementor' ),
				'verify' => __( 'Verify this ID', 'loop-rendering-for-elementor' ),
				'verifying' => __( 'Verifying one ID. Please wait.', 'loop-rendering-for-elementor' ),
				'sourceLimit' => __( 'Showing the first 100 sources; counts include all references.', 'loop-rendering-for-elementor' ),
				'changed' => __( 'Documents or dependencies changed during detection. Run detection again.', 'loop-rendering-for-elementor' ),
				'scanning' => __( 'Detecting. Documents checked:', 'loop-rendering-for-elementor' ),
				'complete' => __( 'Detection complete. Documents checked:', 'loop-rendering-for-elementor' ),
				'partial' => __( 'Detection stopped. Partial results. Documents checked:', 'loop-rendering-for-elementor' ),
				'stopping' => __( 'Stopping after the current small batch finishes.', 'loop-rendering-for-elementor' ),
				'incomplete' => __( 'Detection finished with skipped documents. Results are incomplete. Documents checked:', 'loop-rendering-for-elementor' ),
				'failed' => __( 'Detection failed. Results are incomplete. Run detection again.', 'loop-rendering-for-elementor' ),
				'skipped' => __( 'Documents skipped because their data was unavailable, invalid or exceeded the scan limits:', 'loop-rendering-for-elementor' ),
				'unknown' => __( 'Widgets without a valid fixed template ID:', 'loop-rendering-for-elementor' ),
				'unsupported' => __( 'The installed Elementor dependencies are not supported by this feature. No templates can currently be applied.', 'loop-rendering-for-elementor' ),
				'suitable' => __( 'Suitable template settings', 'loop-rendering-for-elementor' ),
				'excluded' => __( 'Not currently suitable', 'loop-rendering-for-elementor' ),
				'none' => __( 'No matching template references found.', 'loop-rendering-for-elementor' ),
				'id' => __( 'Loop Item ID', 'loop-rendering-for-elementor' ),
				'title' => __( 'Title', 'loop-rendering-for-elementor' ),
				'count' => __( 'Widget references', 'loop-rendering-for-elementor' ),
				'reason' => __( 'Reason', 'loop-rendering-for-elementor' ),
				'apply' => __( 'Apply', 'loop-rendering-for-elementor' ),
				'missing' => __( 'Not found. Removed when you save.', 'loop-rendering-for-elementor' ),
				'unverified' => __( 'Previously selected; not yet detected', 'loop-rendering-for-elementor' ),
				'save' => __( 'Review the list and save this tab to keep these results.', 'loop-rendering-for-elementor' ),
				'preview' => __( 'Partial preview only. Your editable list is unchanged.', 'loop-rendering-for-elementor' ),
				'limit' => __( 'Select at most 50 templates.', 'loop-rendering-for-elementor' ),
				'applyTemplate' => __( 'Apply template', 'loop-rendering-for-elementor' ),
				'suitableCount' => __( 'Suitable widget references', 'loop-rendering-for-elementor' ),
				'excludedCount' => __( 'Excluded widget references', 'loop-rendering-for-elementor' ),
			),
		) );
	}

	private static function integer( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 20 || 1 !== preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) { return false; }
		return filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
	}

	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'You cannot detect Loop templates.', 'loop-rendering-for-elementor' ) ), 403 ); return; }
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD']
			|| ! isset( $_POST['_ajax_nonce'] ) || ! is_string( $_POST['_ajax_nonce'] ) || strlen( $_POST['_ajax_nonce'] ) > 128
			|| ! wp_verify_nonce( wp_unslash( $_POST['_ajax_nonce'] ), self::ACTION ) ) {
			wp_send_json_error( array( 'message' => __( 'Reload this settings page and try again.', 'loop-rendering-for-elementor' ) ), 403 ); return;
		}
		$kind = isset( $_POST['kind'] ) && is_string( $_POST['kind'] ) ? wp_unslash( $_POST['kind'] ) : '';
		$cursor = isset( $_POST['cursor'] ) ? self::integer( wp_unslash( $_POST['cursor'] ) ) : false;
		$upper = isset( $_POST['upper'] ) ? self::integer( wp_unslash( $_POST['upper'] ) ) : false;
		if ( ! in_array( $kind, array( 'grid', 'carousel' ), true ) || false === $cursor || false === $upper || $cursor > $upper ) {
			wp_send_json_error( array( 'message' => __( 'Invalid detection request.', 'loop-rendering-for-elementor' ) ), 400 ); return;
		}
		if ( ! self::module( $kind ) ) { wp_send_json_error( array( 'message' => __( 'This Loop Rendering module is unavailable.', 'loop-rendering-for-elementor' ) ), 503 ); return; }
		global $wpdb;
		// Preserve the JSON boundary even when WordPress displays database debug errors.
		$previous_errors = $wpdb->suppress_errors( true );
		try { $result = self::scan_batch( $kind, $cursor, $upper ); }
		catch ( \Throwable $error ) { $result = null; }
		finally { $wpdb->suppress_errors( $previous_errors ); }
		if ( null === $result ) { wp_send_json_error( array( 'message' => __( 'Detection could not read the saved documents. Run detection again.', 'loop-rendering-for-elementor' ) ), 503 ); return; }
		wp_send_json_success( $result );
	}

	private static function check_database() {
		global $wpdb;
		if ( ! empty( $wpdb->last_error ) ) { throw new \RuntimeException( 'Detection database read failed' ); }
	}

	/** No options, transients, front-page requests, element instances or rendering. */
	public static function scan_batch( $kind, $cursor, $upper ) {
		global $wpdb;
		$class = self::module( $kind );
		if ( ! $class ) { throw new \RuntimeException( 'Unavailable detection module' ); }
		$where = "p.post_status = 'publish' AND p.post_password = '' AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_elementor_data')";
		if ( 0 === $upper && 0 === $cursor ) {
			$upper = (int) $wpdb->get_var( "SELECT p.ID FROM {$wpdb->posts} p WHERE {$where} ORDER BY p.ID DESC LIMIT 1" );
			self::check_database();
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p WHERE {$where} AND p.ID > %d AND p.ID <= %d ORDER BY p.ID ASC LIMIT %d", $cursor, $upper, self::BATCH + 1 ) );
		self::check_database();
		if ( ! is_array( $ids ) ) { throw new \RuntimeException( 'Invalid database result' ); }
		$done = count( $ids ) <= self::BATCH;
		$ids = array_slice( $ids, 0, self::BATCH );
		$rows = array(); $skipped = 0; $unknown = 0;
		foreach ( $ids as $doc_id ) {
			$doc_id = (int) $doc_id;
			$length = $wpdb->get_var( $wpdb->prepare( "SELECT OCTET_LENGTH(meta_value) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC LIMIT 1", $doc_id, '_elementor_data' ) );
			self::check_database();
			if ( null === $length || $length > self::MAX_BYTES ) { ++$skipped; continue; }
			// Cleared Elementor metadata is common on ordinary posts: it contains no references.
			if ( 0 === (int) $length ) { continue; }
			$raw = get_post_meta( $doc_id, '_elementor_data', true );
			if ( ! is_string( $raw ) || strlen( $raw ) > self::MAX_BYTES ) { ++$skipped; continue; }
			if ( '' === $raw ) { continue; }
			$data = json_decode( $raw, true, 64 );
			if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) || ( $data && array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) ) { ++$skipped; continue; }
			$document_rows = array(); $document_unknown = 0; $nodes = 0;
			try { self::walk( $data, $kind, 0, $nodes, $document_rows, $document_unknown ); }
			catch ( \LengthException $error ) { ++$skipped; continue; }
			foreach ( $document_rows as $row ) {
				$key = $row['id'];
				if ( ! isset( $rows[ $key ] ) ) { $rows[ $key ] = array( 'id' => $key, 'title' => $row['title'], 'eligible' => 0, 'excluded' => 0, 'reasons' => array(), 'sources' => array(), 'sources_truncated' => false ); }
				$doc = get_post( $doc_id );
				$source = array( 'document' => (string) $doc_id, 'title' => $doc ? wp_html_excerpt( wp_strip_all_tags( $doc->post_title ), 300 ) : '', 'widget' => $row['widget'], 'skin' => $row['skin'], 'role' => $row['role'], 'reason' => self::reason_message( $row['reason'] ), 'suitable' => '' === $row['reason'], 'mode' => $row['mode'] );
				if ( count( $rows[ $key ]['sources'] ) < 100 ) { $rows[ $key ]['sources'][] = $source; } else { $rows[ $key ]['sources_truncated'] = true; }
				if ( '' === $row['reason'] ) { ++$rows[ $key ]['eligible']; }
				else { ++$rows[ $key ]['excluded']; $rows[ $key ]['reasons'][ $row['reason'] ] = true; }
			}
			$unknown += $document_unknown;
			if ( count( $rows ) > 1000 ) { throw new \RuntimeException( 'Detection result limit reached' ); }
		}
		self::check_database();
		foreach ( $rows as &$row ) { $row['reasons'] = array_map( array( __CLASS__, 'reason_message' ), array_keys( $row['reasons'] ) ); }
		unset( $row );
		return array( 'kind' => $kind, 'cursor' => (string) ( $ids ? end( $ids ) : $upper ), 'upper' => (string) $upper,
			'done' => $done, 'processed' => count( $ids ), 'skipped' => $skipped, 'unknown' => $unknown,
			'fingerprint' => self::fingerprint(), 'at' => time(), 'compatible' => $class::compatible(), 'rows' => array_values( $rows ) );
	}

	/** A read-only content signature; no option, scan job or automatic cache invalidation. */
	public static function fingerprint() {
		global $wpdb;
		if ( ! method_exists( $wpdb, 'get_row' ) ) { return hash( 'sha256', 'isolated-fixture' ); }
		$previous_errors = $wpdb->suppress_errors( true );
		try {
		$row = $wpdb->get_row( "SELECT COUNT(*) AS n, COALESCE(SUM(CRC32(CONCAT(p.ID, p.post_modified_gmt, m.meta_key, m.meta_value))),0) AS checksum FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE p.post_status='publish' AND p.post_password='' AND m.meta_key IN ('_elementor_data','_elementor_page_settings','_elementor_template_type','_elementor_source')", ARRAY_A );
		self::check_database();
			$dependencies = array();
			foreach ( array( 'ELEMENTOR_VERSION', 'ELEMENTOR_PRO_VERSION', 'ACF_VERSION', 'POLYLANG_VERSION', 'L_THEPLUS_VERSION', 'RODEST_CORE_VERSION', 'TRP_PLUGIN_VERSION' ) as $name ) { $dependencies[ $name ] = defined( $name ) ? constant( $name ) : ''; }
			return hash( 'sha256', serialize( array( $row, $dependencies, self::$version ) ) );
		} finally { $wpdb->suppress_errors( $previous_errors ); }
	}

	/** Re-read one saved source; never trust a browser-provided source relationship. */
	public static function reference( $kind, $template, $source, $widget ) {
		if ( ! self::module( $kind ) ) { return false; }
		$post = get_post( $source );
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) { return false; }
		global $wpdb;
		$length = $wpdb->get_var( $wpdb->prepare( "SELECT OCTET_LENGTH(meta_value) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC LIMIT 1", $source, '_elementor_data' ) );
		self::check_database();
		if ( null === $length || $length > self::MAX_BYTES ) { return false; }
		$raw = get_post_meta( $source, '_elementor_data', true );
		if ( ! is_string( $raw ) || strlen( $raw ) > self::MAX_BYTES ) { return false; }
		$nodes = 0; $rows = array(); $unknown = 0; $data = json_decode( $raw, true, 64 );
		if ( ! is_array( $data ) ) { return false; }
		try { self::walk( $data, $kind, 0, $nodes, $rows, $unknown ); } catch ( \Throwable $error ) { return false; }
		foreach ( $rows as $row ) { if ( (int) $row['id'] === $template && $row['widget'] === $widget ) { return $row; } }
		return false;
	}

	private static function fixed_id( $value ) {
		if ( is_int( $value ) ) { return $value > 0 ? $value : false; }
		$id = self::integer( $value );
		return false !== $id && $id > 0 ? $id : false;
	}

	private static function walk( $elements, $kind, $depth, &$nodes, &$rows, &$unknown ) {
		if ( $depth > 30 ) { throw new \LengthException( 'Document depth limit' ); }
		foreach ( $elements as $node ) {
			if ( ! is_array( $node ) || ++$nodes > self::MAX_NODES ) { throw new \LengthException( 'Document node limit' ); }
			if ( isset( $node['elType'], $node['widgetType'] ) && 'widget' === $node['elType'] && 'loop-' . $kind === $node['widgetType'] ) {
				$settings = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
				$id = isset( $settings['template_id'] ) ? self::fixed_id( $settings['template_id'] ) : false;
				$references = array();
				if ( false !== $id ) { $references[ $id ] = false; } else { ++$unknown; }
				if ( 'grid' === $kind && isset( $settings['alternate_templates'] ) && is_array( $settings['alternate_templates'] ) ) {
					foreach ( $settings['alternate_templates'] as $alternate ) {
						$alternate_id = is_array( $alternate ) && isset( $alternate['template_id'] ) ? self::fixed_id( $alternate['template_id'] ) : false;
						if ( false !== $alternate_id && ! isset( $references[ $alternate_id ] ) ) { $references[ $alternate_id ] = true; }
					}
				}
				$class = self::module( $kind );
				if ( count( $references ) > 1000 ) { throw new \LengthException( 'Document reference limit' ); }
				foreach ( $references as $template_id => $alternate ) {
					$reason = 'grid' === $kind ? $class::detection_reason( $settings, (int) $template_id ) : $class::detection_reason( $settings );
					if ( 'grid' === $kind && in_array( $reason, array( 'template-controls', 'page-controls', 'acf-contract' ), true ) && \Loop_Rendering_Grid\Context::detail() ) { $reason .= ':' . \Loop_Rendering_Grid\Context::detail(); }
					$post = get_post( $template_id );
					$title = $post instanceof \WP_Post ? $post->post_title : __( 'Unavailable template', 'loop-rendering-for-elementor' );
					$rows[] = array( 'id' => (string) $template_id, 'title' => wp_html_excerpt( wp_strip_all_tags( $title ), 300 ), 'reason' => $reason, 'mode' => self::mode( $kind, $settings, (int) $template_id, $reason ), 'widget' => isset( $node['id'] ) && is_string( $node['id'] ) ? substr( preg_replace( '/[^a-zA-Z0-9_-]/', '', $node['id'] ), 0, 64 ) : '', 'skin' => isset( $settings['_skin'] ) && is_string( $settings['_skin'] ) ? substr( preg_replace( '/[^a-zA-Z0-9_-]/', '', $settings['_skin'] ), 0, 64 ) : 'post', 'role' => $alternate ? 'alternate' : 'main' );
					if ( count( $rows ) > 1000 ) { throw new \LengthException( 'Document result limit' ); }
				}
			}
			if ( ! empty( $node['elements'] ) ) {
				if ( ! is_array( $node['elements'] ) ) { throw new \LengthException( 'Invalid child elements' ); }
				self::walk( $node['elements'], $kind, $depth + 1, $nodes, $rows, $unknown );
			}
		}
	}

	private static function mode( $kind, $settings, $id, $reason ) {
		if ( '' !== $reason ) { return 'excluded'; }
		if ( 'carousel' === $kind && class_exists( 'Loop_Rendering_Grid\\Context', false ) && \Loop_Rendering_Grid\Context::has_alternates( $settings ) ) { return 'layout-only'; }
		if ( ! class_exists( 'Loop_Rendering_Grid\\Module', false ) || '' !== \Loop_Rendering_Grid\Module::detection_reason( $settings, $id ) ) { return 'layout-only'; }
		$profile = \Loop_Rendering_Grid\Context::template_profile( $id );
		return $profile && $profile['description']['result'] && ( 'carousel' === $kind || ! \Loop_Rendering_Grid\Context::has_alternates( $settings ) ) ? 'framework-html' : 'framework-only';
	}

	public static function reason_message( $reason ) {
		if ( '' === $reason ) { return ''; }
		if ( false !== strpos( $reason, ':' ) ) { list( $code, $detail ) = explode( ':', $reason, 2 ); return self::reason_message( $code ) . ' — ' . wp_strip_all_tags( $detail ); }
		switch ( $reason ) {
			case 'inactive-alternate': return __( 'This alternate template has no active repeat position, or this skin does not render alternates.', 'loop-rendering-for-elementor' );
			case 'skin': return __( 'Only native post and post-taxonomy Grids are supported; custom skins are excluded.', 'loop-rendering-for-elementor' );
			case 'alternate-settings': return __( 'The alternate-template identities or settings could not be verified.', 'loop-rendering-for-elementor' );
			case 'grid-dynamic-settings': return __( 'This Grid has dynamic widget settings.', 'loop-rendering-for-elementor' );
			case 'dependencies': return __( 'The required native Elementor APIs are unavailable or have incompatible method signatures.', 'loop-rendering-for-elementor' );
			case 'publication': return __( 'The template must be a published, unprotected Loop Item.', 'loop-rendering-for-elementor' );
			case 'page-settings': case 'page-controls': return __( 'The template has unsupported document settings.', 'loop-rendering-for-elementor' );
			case 'template-controls': return __( 'The template has unsupported elements, controls or dynamic tags.', 'loop-rendering-for-elementor' );
			case 'acf-contract': return __( 'The required ACF APIs, field definitions, callbacks or data sources are not supported.', 'loop-rendering-for-elementor' );
			case 'wrapper-link-unavailable': return __( 'The native Wrapper Link provider is unavailable.', 'loop-rendering-for-elementor' );
			case 'asset': return __( 'The Carousel layout stylesheet is unavailable.', 'loop-rendering-for-elementor' );
			case 'document': return __( 'Elementor could not identify this Loop Item document.', 'loop-rendering-for-elementor' );
			default: return __( 'This configuration could not be verified for this feature.', 'loop-rendering-for-elementor' );
		}
	}
}
