<?php
namespace Loop_Rendering_For_Elementor;
defined( 'ABSPATH' ) || exit;

/** Administrator-triggered single-source observation. No settings writes or stored jobs. */
final class Template_Verifier {

	private static $probe;
	private static $documents = 0;
	public static function boot() {
		if ( is_admin() ) { add_action( 'wp_ajax_lre_verify_template', array( __CLASS__, 'ajax' ) ); }
		if ( isset( $_GET['_lre_verify'] ) ) { add_action( 'template_redirect', array( __CLASS__, 'capture' ), 0 ); }
	}

	private static function positive( $value ) {
		return is_string( $value ) && preg_match( '/^[1-9][0-9]{0,18}$/D', $value ) ? filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;
	}

	public static function sign( $data ) {
		$body = rtrim( strtr( base64_encode( wp_json_encode( $data ) ), '+/', '-_' ), '=' );
		return $body . '.' . hash_hmac( 'sha256', $body, wp_salt( 'auth' ) );
	}

	public static function decode( $token ) {
		if ( ! is_string( $token ) || strlen( $token ) > 4096 || ! preg_match( '/^([a-zA-Z0-9_-]+)\.([a-f0-9]{64})$/D', $token, $matches )
			|| ! hash_equals( hash_hmac( 'sha256', $matches[1], wp_salt( 'auth' ) ), $matches[2] ) ) { return false; }
		$data = json_decode( base64_decode( strtr( $matches[1], '-_', '+/' ), true ), true );
		if ( ! is_array( $data ) || array_keys( $data ) !== array( 'kind', 'id', 'document', 'target', 'user', 'expires', 'url', 'run' )
			|| ! in_array( $data['kind'], array( 'grid', 'carousel' ), true ) || false === self::positive( $data['id'] ) || false === self::positive( $data['document'] )
			|| ! is_int( $data['target'] ) || $data['target'] < 1 || ! is_int( $data['user'] ) || $data['user'] < 1 || ! is_int( $data['expires'] ) || $data['expires'] < time() || $data['expires'] > time() + 60
			|| ! is_string( $data['url'] ) || ! self::same_origin( $data['url'] ) || ! is_string( $data['run'] ) || ! preg_match( '/^[a-f0-9]{32}$/D', $data['run'] )
			|| ! user_can( $data['user'], 'manage_options' ) ) { return false; }
		return $data;
	}

	private static function same_origin( $url ) {
		$home = wp_parse_url( home_url( '/' ) ); $target = wp_parse_url( $url );
		return is_array( $home ) && is_array( $target ) && isset( $target['scheme'], $target['host'] )
			&& in_array( $target['scheme'], array( 'https', 'http' ), true ) && $target['scheme'] === $home['scheme']
			&& strtolower( $target['host'] ) === strtolower( $home['host'] )
			&& ( isset( $target['port'] ) ? $target['port'] : null ) === ( isset( $home['port'] ) ? $home['port'] : null )
			&& ! isset( $target['user'] ) && ! isset( $target['pass'] ) && ! isset( $target['fragment'] ) && strlen( $url ) <= 2048;
	}

	/** Resolve only a published page or one explicit native category archive assignment. */
	public static function public_source( $source ) {
		$post = get_post( $source );
		if ( ! $post || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) { return false; }
		if ( 'elementor_library' !== $post->post_type ) { return is_post_publicly_viewable( $post ) ? array( 'url' => get_permalink( $source ), 'target' => (int) $source ) : false; }
		$conditions = get_post_meta( $source, '_elementor_conditions', true );
		if ( ! is_array( $conditions ) || count( $conditions ) !== 1 || ! is_string( $conditions[0] ) || ! preg_match( '~^include/archive/category/([1-9][0-9]*)$~D', $conditions[0], $match ) ) { return false; }
		$id = filter_var( $match[1], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		$term = false !== $id ? get_term( $id, 'category' ) : null;
		if ( ! $term instanceof \WP_Term ) { return false; }
		$taxonomy = get_taxonomy( $term->taxonomy ); $url = get_term_link( $term );
		return $taxonomy && $taxonomy->public && ! is_wp_error( $url ) ? array( 'url' => $url, 'target' => $id ) : false;
	}

	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD']
			|| ! isset( $_POST['_ajax_nonce'] ) || ! is_string( $_POST['_ajax_nonce'] ) || strlen( $_POST['_ajax_nonce'] ) > 128
			|| ! wp_verify_nonce( wp_unslash( $_POST['_ajax_nonce'] ), Template_Detector::ACTION ) ) {
			wp_send_json_error( array( 'message' => __( 'Reload the settings page with an administrator account.', 'loop-rendering-for-elementor' ) ), 403 ); return;
		}
		$kind = isset( $_POST['kind'] ) && is_string( $_POST['kind'] ) ? wp_unslash( $_POST['kind'] ) : '';
		$id = isset( $_POST['id'] ) ? self::positive( wp_unslash( $_POST['id'] ) ) : false;
		$source = isset( $_POST['document'] ) ? self::positive( wp_unslash( $_POST['document'] ) ) : false;
		$widget = isset( $_POST['widget'] ) && is_string( $_POST['widget'] ) ? wp_unslash( $_POST['widget'] ) : '';
		if ( ! in_array( $kind, array( 'grid', 'carousel' ), true ) || false === $id || false === $source || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $widget ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid template or source identity.', 'loop-rendering-for-elementor' ) ), 400 ); return;
		}
		global $wpdb;
		$previous_errors = $wpdb->suppress_errors( true ); $public = false;
		try {
			$reference = Template_Detector::reference( $kind, $id, $source, $widget );
			if ( $reference && '' === $reference['reason'] ) { $public = self::public_source( $source ); }
			if ( ! empty( $wpdb->last_error ) ) { throw new \RuntimeException( 'Source read failed' ); }
		} catch ( \Throwable $error ) { $reference = null; }
		finally { $wpdb->suppress_errors( $previous_errors ); }
		if ( null === $reference ) { wp_send_json_error( array( 'message' => __( 'Verification could not read the saved source. Try again after checking the site.', 'loop-rendering-for-elementor' ) ), 503 ); return; }
		if ( false === $reference ) { wp_send_json_error( array( 'message' => __( 'This saved widget no longer references the template. Run detection again.', 'loop-rendering-for-elementor' ) ), 400 ); return; }
		$reason = $reference['reason'];
		if ( '' !== $reason ) { wp_send_json_success( array( 'message' => __( 'Settings are not suitable: ', 'loop-rendering-for-elementor' ) . Template_Detector::reason_message( $reason ) ) ); return; }
		$url = $public ? $public['url'] : false;
		if ( ! is_string( $url ) || ! self::same_origin( $url ) ) {
			wp_send_json_success( array( 'message' => __( 'Settings are suitable. This shared template has no directly accessible public page; frontend application has not been verified.', 'loop-rendering-for-elementor' ) ) ); return;
		}
		try {
			$data = array( 'kind' => $kind, 'id' => (string) $id, 'document' => (string) $source, 'target' => $public['target'], 'user' => get_current_user_id(), 'expires' => time() + 45, 'url' => $url, 'run' => bin2hex( random_bytes( 16 ) ) );
			$response = wp_safe_remote_get( add_query_arg( '_lre_verify', self::sign( $data ), $url ), array( 'timeout' => 20, 'redirection' => 0, 'limit_response_size' => 32768, 'cookies' => array(), 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
			$trace = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
		} catch ( \Throwable $error ) { $trace = null; }
		if ( ! is_array( $trace ) || array_diff( array_keys( $trace ), array( 'run', 'kind', 'id', 'cards', 'framework_hits', 'html_hits', 'layout_marked', 'applied', 'fatal' ) )
			|| ! isset( $trace['run'], $trace['kind'], $trace['id'], $trace['cards'], $trace['framework_hits'], $trace['html_hits'], $trace['layout_marked'], $trace['applied'], $trace['fatal'] )
			|| ! is_string( $trace['run'] ) || ! is_string( $trace['kind'] ) || ! is_string( $trace['id'] ) || ! is_bool( $trace['applied'] ) || ! is_bool( $trace['fatal'] )
			|| ! is_int( $trace['layout_marked'] ) || $trace['layout_marked'] < 0
			|| ! hash_equals( $data['run'], $trace['run'] ) || $trace['kind'] !== $kind || $trace['id'] !== (string) $id
			|| ! is_int( $trace['cards'] ) || ! is_int( $trace['framework_hits'] ) || ! is_int( $trace['html_hits'] ) || $trace['cards'] < 1 || $trace['cards'] > 1000000000 || $trace['framework_hits'] < 0 || $trace['framework_hits'] > 1000000000 || $trace['html_hits'] < 0 || $trace['html_hits'] > 1000000000 || ! empty( $trace['fatal'] ) ) {
			wp_send_json_success( array( 'message' => __( 'Settings are suitable, but this request did not return valid frontend rendering evidence. Application is unverified; do not infer success from HTTP 200.', 'loop-rendering-for-elementor' ) ) ); return;
		}
		if ( empty( $trace['applied'] ) && ! empty( $trace['layout_marked'] ) ) { wp_send_json_success( array( 'message' => __( 'Carousel initial layout was applied. Card rendering reuse was not applied for this template or context.', 'loop-rendering-for-elementor' ), 'trace' => $trace ) ); return; }
		if ( empty( $trace['applied'] ) ) { wp_send_json_success( array( 'message' => __( 'The template rendered on the public page, but rendering reuse was not applied. Check the feature switch, saved selection and runtime context.', 'loop-rendering-for-elementor' ), 'trace' => $trace ) ); return; }
		/* translators: 1: observed cards, 2: framework preparation hits, 3: identical card HTML hits. */
		wp_send_json_success( array( 'message' => sprintf( __( 'Frontend rendering observed. Cards: %1$d; shared framework preparation hits: %2$d; identical card HTML hits: %3$d. Zero hits can be normal when no work repeats.', 'loop-rendering-for-elementor' ), $trace['cards'], $trace['framework_hits'], $trace['html_hits'] ), 'trace' => $trace ) );
	}

	public static function capture() {
		if ( is_admin() || is_user_logged_in() || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] || ! isset( $_GET['_lre_verify'] ) || ! is_string( $_GET['_lre_verify'] ) ) { return; }
		$data = self::decode( wp_unslash( $_GET['_lre_verify'] ) );
		if ( ! $data || $data['target'] !== get_queried_object_id() ) { return; }
		$path = wp_parse_url( $data['url'], PHP_URL_PATH ); $current = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH );
		if ( $path !== $current ) { return; }
		self::$probe = $data;
		add_action( 'elementor/frontend/before_get_builder_content', array( __CLASS__, 'document_observed' ) );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		nocache_headers(); header( 'Content-Type: application/json; charset=utf-8' ); header( 'Referrer-Policy: no-referrer' );
		// Discard bounded output chunks; native rendering still executes. Only the final observation is returned.
		ob_start( array( __CLASS__, 'filter_output' ), 4096 );
	}

	public static function document_observed( $document ) {
		if ( self::$probe && is_object( $document ) && (int) $document->get_main_id() === (int) self::$probe['id'] ) { ++self::$documents; }
	}

	public static function filter_output( $chunk, $phase ) {
		if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) { return ''; }
		$data = self::$probe;
		if ( ! $data ) { return ''; }
		$stats = class_exists( 'Loop_Rendering_Grid\Module', false ) ? \Loop_Rendering_Grid\Module::observation( $data['kind'], (int) $data['id'] ) : array( 'cards' => 0, 'html_hits' => 0 );
		$prep = class_exists( 'Loop_Rendering_Grid\Prepared_Settings', false ) ? \Loop_Rendering_Grid\Prepared_Settings::statistics( (int) $data['id'], 'loop-' . $data['kind'] ) : array( 'observed' => 0, 'hit' => 0, 'miss' => 0 );
		$error = error_get_last();
		return wp_json_encode( array( 'run' => $data['run'], 'kind' => $data['kind'], 'id' => $data['id'], 'cards' => $stats['cards'] ?: self::$documents, 'layout_marked' => 'carousel' === $data['kind'] && class_exists( 'Loop_Rendering_Carousel\\Module', false ) ? \Loop_Rendering_Carousel\Module::observation( (int) $data['id'] ) : 0, 'applied' => $prep['hit'] + $prep['miss'] > 0 || $stats['html_hits'] > 0, 'framework_hits' => $prep['hit'], 'html_hits' => $stats['html_hits'], 'fatal' => $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true ) ) );
	}
}
