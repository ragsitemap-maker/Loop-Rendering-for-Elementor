<?php
namespace Loop_Rendering_Grid;
defined( 'ABSPATH' ) || exit;

trait Native_Default_Preparation {
	private $tib_initial_settings = array();

	public function __construct( $data = array(), $args = null ) {
		$this->tib_initial_settings = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
		parent::__construct( $data, $args );
	}

	protected function get_init_settings() {
		// get_data('settings') already sanitizes the full control stack. Build the lookup from untouched constructor data.
		return Prepared_Settings::initialize( $this, function () { return parent::get_init_settings(); }, $this->tib_initial_settings );
	}
}

if ( Module::preparation_compatible( 'Elementor\\Widget_Heading' ) ) { class Prepared_Heading extends \Elementor\Widget_Heading { use Native_Default_Preparation; } }
if ( Module::preparation_compatible( 'Elementor\\Widget_Button' ) ) { class Prepared_Button extends \Elementor\Widget_Button { use Native_Default_Preparation; } }
if ( Module::preparation_compatible( 'Elementor\\Widget_Text_Editor' ) ) { class Prepared_Text extends \Elementor\Widget_Text_Editor { use Native_Default_Preparation; } }
if ( Module::preparation_compatible( 'Elementor\\Widget_Spacer' ) ) { class Prepared_Spacer extends \Elementor\Widget_Spacer { use Native_Default_Preparation; } }
if ( Module::preparation_compatible( 'Elementor\\Widget_Divider' ) ) { class Prepared_Divider extends \Elementor\Widget_Divider { use Native_Default_Preparation; } }
if ( Module::preparation_compatible( 'Elementor\\Includes\\Elements\\Container' ) ) { class Prepared_Container extends \Elementor\Includes\Elements\Container { use Native_Default_Preparation; } }
if ( Module::preparation_compatible( 'Elementor\\Widget_Image' ) ) { class Prepared_Image extends \Elementor\Widget_Image { use Native_Default_Preparation; } }
if ( Module::preparation_compatible( 'Elementor\\Widget_Icon' ) ) { class Prepared_Icon extends \Elementor\Widget_Icon { use Native_Default_Preparation; } }
