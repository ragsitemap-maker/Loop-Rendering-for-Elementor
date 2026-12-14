<?php
namespace Loop_Rendering_Query_Admission;
defined( 'ABSPATH' ) || exit;

/** The native registry owns construction, rendering, controls and query restoration. */
class Taxonomy_Document extends \ElementorPro\Modules\LoopBuilder\Documents\Loop {
	public function get_container_attributes() {
		$term = Module::taxonomy_term();
		if ( ! $term || ! Module::eligible_request() ) { return parent::get_container_attributes(); }
		$attributes = \Elementor\Core\Base\Document::get_container_attributes();
		$attributes['class'] .= ' e-loop-item e-loop-item-' . (int) $term->term_id . ' ';
		$attributes['data-custom-edit-handle'] = true;
		return $attributes;
	}
}
