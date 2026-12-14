<?php
namespace Loop_Rendering_Query_Admission;
defined( 'ABSPATH' ) || exit;

if ( ! trait_exists( __NAMESPACE__ . '\\Pagination_Admission', false ) ) {
	trait Pagination_Admission {
		public function has_multiple_posts_widgets_on_page(): bool {
			if ( Module::eligible_request() ) {
				$object = get_queried_object();
				if ( $object && ! $object instanceof \WP_Post ) { return false; }
			}
			return parent::has_multiple_posts_widgets_on_page();
		}
	}
}

// Declare only inspected parents; an absent or incompatible optional widget stays native.
if ( Module::widget_admitted( 'loop-grid' ) && ! class_exists( __NAMESPACE__ . '\\Loop_Grid', false ) ) {
	class Loop_Grid extends \ElementorPro\Modules\LoopBuilder\Widgets\Loop_Grid { use Pagination_Admission; }
}
if ( Module::widget_admitted( 'loop-carousel' ) && ! class_exists( __NAMESPACE__ . '\\Loop_Carousel', false ) ) {
	class Loop_Carousel extends \ElementorPro\Modules\LoopBuilder\Widgets\Loop_Carousel { use Pagination_Admission; }
}
