<?php
namespace Loop_Rendering_Query_Admission;
defined( 'ABSPATH' ) || exit;

/** The original manager retains every native algorithm, callback side effect and private field. */
class Preview_Admission extends \ElementorPro\Modules\ThemeBuilder\Classes\Preview_Manager {
	private $native;

	public function __construct( $native ) { $this->native = $native; }

	private function ordinary_document() {
		if ( ! Module::eligible_request() || has_filter( 'elementor/documents/get/post_id' ) ) { return false; }
		$documents = \Elementor\Plugin::instance()->documents;
		if ( ! is_object( $documents ) || 'Elementor\\Core\\Documents_Manager' !== get_class( $documents ) ) { return false; }
		$document = $documents->get( get_the_ID() );
		// Custom subclasses may provide different autosave semantics; only these native types are admitted.
		return false === $document || null === $document || ( is_object( $document ) && in_array(
			get_class( $document ), array( 'Elementor\\Core\\DocumentTypes\\Post', 'Elementor\\Core\\DocumentTypes\\Page' ), true
		) );
	}

	public function filter_query_control_args( $query_vars ) {
		return $this->ordinary_document() ? $query_vars : $this->native->filter_query_control_args( $query_vars );
	}

	public function switch_to_preview_query() {
		if ( $this->ordinary_document() ) { return; }
		return $this->native->switch_to_preview_query();
	}

	public function restore_current_query() { return $this->native->restore_current_query(); }
	public function on_atomic_before_render( $document = null ) { return $this->native->on_atomic_before_render( ...func_get_args() ); }
	public function on_atomic_after_render( $document = null ) { return $this->native->on_atomic_after_render( ...func_get_args() ); }
	public function filter_post_terms_taxonomy_arg( $taxonomy_args ) { return $this->native->filter_post_terms_taxonomy_arg( $taxonomy_args ); }
}
