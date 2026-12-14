<?php
namespace Loop_Rendering_Grid;
defined( 'ABSPATH' ) || exit;

/** Native provider/query/loop remain inherited; no second query-control registration. */
class Native_Taxonomy_Skin extends \ElementorPro\Modules\LoopBuilder\Skins\Skin_Loop_Post_Taxonomy {
	use Native_Render_Reuse;
	protected function _register_controls_actions() { $this->init_provider(); }
}
