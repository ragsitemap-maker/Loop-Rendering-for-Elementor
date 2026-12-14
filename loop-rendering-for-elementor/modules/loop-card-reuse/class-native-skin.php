<?php
namespace Loop_Rendering_Grid;
defined( 'ABSPATH' ) || exit;

/** Load only after the native API/signature check. Keep the native post skin identity. */
trait Native_Render_Reuse {
	protected function render_post() {
		$config = Module::configuration_for( $this->parent );
		$settings = $this->parent->get_settings();
		// Native alternate rendering advances private counters and can recursively insert static cards.
		// Always run it; only immutable preparation can be shared across its admitted documents.
		if ( Context::has_alternates( $settings ) && 'loop-grid' === $this->parent->get_name() && 'post' === $this->parent->get_current_skin_id() ) {
			$templates = Context::template_ids( $settings ); $admitted = array();
			if ( $config['enabled'] && Context::public_request() && is_array( $templates ) ) {
				foreach ( $templates as $id ) { if ( in_array( $id, $config['templates'], true ) && '' === Module::detection_reason( $settings, $id ) ) { $admitted[] = $id; } }
			}
			Prepared_Settings::run( $admitted, function () { parent::render_post(); }, $this->parent->get_name() );
			return;
		}
		$key = Context::resolve( $this->parent, $config );
		$prepare = null !== $key || null !== Context::resolve( $this->parent, $config, true );
		$template = $prepare ? (int) $this->parent->get_settings( 'template_id' ) : 0;
		$before = Module::memo()->statistics()['hit'];
		Module::memo()->render( $key, function () use ( $prepare, $template ) {
			if ( ! $prepare ) { parent::render_post(); return; }
			Prepared_Settings::run( $template, function () { parent::render_post(); }, $this->parent->get_name() );
		}, function () use ( $key ) {
			return $key === Context::resolve( $this->parent, Module::configuration_for( $this->parent ) );
		}, function ( $html ) use ( $template ) {
			return self::reusable_fragment( $html, $template );
		} );
		Module::observe( $this->parent, $this->parent->get_settings( 'template_id' ), $before );
	}

	/** Preserve native print-once template styles on the miss, without replaying them with the cached card. */
	public static function reusable_fragment( $html, $template ) {
		$styles = '~<style\b[^>]*\bid=(["\'])(?:elementor-post-|loop-)' . (int) $template . '\1[^>]*>[\s\S]*?</style>~';
		if ( ! preg_match( $styles, $html ) ) { return $html; }
		$root = '~<div\b[^>]*data-elementor-type="loop-item"[^>]*data-elementor-id="' . (int) $template . '"[^>]*>~';
		if ( ! preg_match( $root, $html, $match, PREG_OFFSET_CAPTURE ) ) { return null; }
		$offset = $match[0][1];
		$prefix = preg_replace( $styles, '', substr( $html, 0, $offset ) );
		$body = substr( $html, $offset );
		// Only the inspected native prefix is eligible. Never strip asset-like markup from inside a card.
		if ( null === $prefix || preg_match( $styles, $body ) ) { return null; }
		return $prefix . $body;
	}
}

class Native_Skin extends \ElementorPro\Modules\LoopBuilder\Skins\Skin_Loop_Post {
	use Native_Render_Reuse;
	protected function _register_controls_actions() {}
}
