<?php
namespace Loop_Rendering_Grid;
defined( 'ABSPATH' ) || exit;

/** Conservative native-card admission; unknown integrations stay on the original renderer. */
final class Context {
	private static $descriptions = array();
	private static $reason = '';

	/** Request-only diagnostics, with fixed reasons and no visitor/content data. */
	public static function bypass_reason() { return self::$reason; }
	private static function reject( $reason ) { self::$reason = $reason; return null; }

	public static function resolve( $widget, $config, $preparation_only = false ) {
		self::$reason = '';
		try {
			if ( ! $config['enabled'] || ! self::public_request() ) { return self::reject( 'request' ); }
			$elementor = \Elementor\Plugin::instance();
			if ( ! in_array( $widget->get_name(), array( 'loop-grid', 'loop-carousel' ), true ) || ! in_array( $widget->get_current_skin_id(), array( 'post', 'post_taxonomy' ), true ) ) { return self::reject( 'skin' ); }
			if ( 'loop-carousel' === $widget->get_name() && 'post' !== $widget->get_current_skin_id() ) { return self::reject( 'skin' ); }
			$settings = $widget->get_settings();
			if ( 'loop-carousel' === $widget->get_name() && self::has_alternates( $settings ) ) { return self::reject( 'alternate-settings' ); }
			$id = self::template_id( $settings );
			if ( null === $id ) { return null; }
			if ( ! in_array( $id, $config['templates'], true ) ) { return self::reject( 'not-selected' ); }
			$post_id = get_the_ID();
			$post = get_post( $post_id );
			if ( ! $post instanceof \WP_Post || $post_id <= 0 || ! is_post_publicly_viewable( $post ) || ! empty( $post->post_password ) ) { return self::reject( 'publication' ); }
			$profile = self::template_profile( $id, $elementor );
			if ( null === $profile ) { return null; }
			if ( ! $preparation_only && ! $profile['description']['result'] ) { return self::reject( 'framework-only' ); }
			$signature = $profile['signature']; $page_settings = $profile['page_settings'];
			$description = $profile['description']; $document = $profile['document'];
			if ( $description['acf'] && ! self::acf_definitions_supported( array_keys( $description['acf'] ) ) ) { return self::reject( 'acf-contract' ); }
			$language = array( 'locale' => get_locale(), 'polylang' => '', 'translatepress' => '' );
			if ( function_exists( 'pll_current_language' ) ) {
				$language['polylang'] = pll_current_language( 'slug' );
				if ( ! is_string( $language['polylang'] ) || '' === $language['polylang'] ) { return self::reject( 'polylang-language' ); }
			}
			if ( defined( 'TRP_PLUGIN_VERSION' ) ) {
				global $TRP_LANGUAGE;
				if ( ! is_string( $TRP_LANGUAGE ) || '' === $TRP_LANGUAGE ) { return self::reject( 'translatepress-language' ); }
				$language['translatepress'] = $TRP_LANGUAGE;
			}
			global $wp_query;
			$query = isset( $wp_query->query_vars ) ? $wp_query->query_vars : array();
			// The inspected card tags/controls read its document and post, not outer Grid layout/query/editor labels.
			// The Grid still renders its own wrapper, styles, query and pagination on every occurrence.
			// Inspected Carousel adds fixed slide/group attributes. Its responsive/query controls belong to the outer widget, not this card fragment.
			// Keep kind/widget identity without serializing the entire default control stack into every card key.
			$context = array(
				'schema' => 3, 'kind' => $widget->get_name(), 'skin' => $widget->get_current_skin_id(), 'stage' => 'native-render-post-output', 'site' => get_current_blog_id(),
				'template' => $id, 'template_data' => $signature, 'template_settings' => $page_settings,
				'post' => (int) $post_id, 'modified' => $post->post_modified_gmt, 'language' => $language,
				'query' => $query, 'widget' => 'loop-carousel' === $widget->get_name() && method_exists( $widget, 'get_id' ) ? $widget->get_id() : '', 'queried_id' => get_queried_object_id(),
			);
			if ( 'post_taxonomy' === $widget->get_current_skin_id() ) {
				$loop_term = isset( $wp_query->loop_term ) ? $wp_query->loop_term : null;
				if ( ! $loop_term instanceof \WP_Term || empty( $wp_query->is_loop_taxonomy ) || $loop_term->term_id < 1 ) { return self::reject( 'term-context' ); }
				$taxonomy = get_taxonomy( $loop_term->taxonomy );
				if ( ! $taxonomy || ! $taxonomy->public ) { return self::reject( 'term-publication' ); }
				if ( $preparation_only ) { return $signature; }
				$context['term'] = get_object_vars( $loop_term );
				$context['term_meta'] = get_term_meta( $loop_term->term_id );
				$context['term_link'] = get_term_link( $loop_term );
				if ( is_wp_error( $context['term_link'] ) ) { return self::reject( 'term-link' ); }
			}
			if ( $preparation_only ) { return $signature; }
			if ( $description['acf'] ) {
				$acf = self::acf_snapshot( array_keys( $description['acf'] ), 'post_taxonomy' === $widget->get_current_skin_id() ? $loop_term : $post_id, $document, $elementor );
				if ( null === $acf ) { return self::reject( 'acf-contract' ); }
				$context['acf'] = $acf;
			}
			$fields = array();
			foreach ( array( 'post_title', 'post_excerpt', 'post_content', 'post_name', 'post_parent', 'post_date', 'post_date_gmt', 'post_modified' ) as $field ) { $fields[ $field ] = isset( $post->$field ) ? $post->$field : null; }
			$context['date_options'] = array( get_option( 'date_format' ), get_option( 'timezone_string' ), get_option( 'gmt_offset' ) );
			$context['post_fields'] = hash( 'sha256', serialize( $fields ) );
			if ( function_exists( 'get_permalink' ) ) { $context['permalink'] = get_permalink( $post_id ); }
			if ( function_exists( 'get_object_taxonomies' ) && function_exists( 'get_the_terms' ) ) {
				$terms = array(); $term_order = array(); $term_links = array();
				foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
					$items = get_the_terms( $post_id, $taxonomy );
					if ( is_wp_error( $items ) ) { return self::reject( 'terms' ); }
					foreach ( (array) $items as $term ) { if ( is_object( $term ) ) { $term_order[ $taxonomy ][] = $term->term_id; if ( isset( $description['term_links'][ $taxonomy ] ) && function_exists( 'get_term_link' ) ) { $link = get_term_link( $term ); if ( is_wp_error( $link ) ) { return self::reject( 'terms' ); } $term_links[ $taxonomy ][ $term->term_id ] = $link; } $terms[ $taxonomy ][ $term->term_id ] = array( $term->slug, $term->name, $term->parent ); } }
				}
				$context['term_order'] = $term_order; $context['term_links'] = $term_links;
				$context['terms'] = hash( 'sha256', serialize( $terms ) );
			}
			$thumbnail = get_post_meta( $post_id, '_thumbnail_id', true );
			$attachment = $thumbnail ? get_post( (int) $thumbnail ) : null;
			$context['archive'] = function_exists( 'get_queried_object' ) ? get_object_vars( get_queried_object() ?: new \stdClass() ) : array();
			$context['media'] = self::media_snapshot( $id );
			$term_wrapper = 'post_taxonomy' === $widget->get_current_skin_id() && $document instanceof \Loop_Rendering_Query_Admission\Taxonomy_Document;
			$context['post_classes'] = ! $term_wrapper && function_exists( 'get_post_class' ) ? get_post_class( array(), 'post_taxonomy' === $widget->get_current_skin_id() ? $loop_term->term_id : $post_id ) : array();
			$context['thumbnail_alt'] = $thumbnail ? get_post_meta( (int) $thumbnail, '_wp_attachment_image_alt', true ) : '';
			$context['thumbnail'] = array( $thumbnail, $attachment instanceof \WP_Post ? $attachment->post_modified_gmt : '', $thumbnail ? get_post_meta( (int) $thumbnail, '_wp_attachment_metadata', true ) : '' );
			$kit = get_option( 'elementor_active_kit', 0 );
			$context['kit'] = array( $kit, $kit ? get_post_meta( (int) $kit, '_elementor_page_settings', true ) : '' );
			if ( ! self::canonicalize( $context ) ) { return self::reject( 'context-shape' ); }
			$serialized = serialize( $context );
			return strlen( $serialized ) <= 32768 ? hash( 'sha256', $serialized ) : self::reject( 'context-size' );
		} catch ( \Throwable $error ) { return self::reject( 'context-error' ); }
	}

	public static function public_request() {
		try {
			if ( is_admin() || is_user_logged_in() || is_preview() || wp_doing_ajax() || wp_doing_cron()
				|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
				|| ( function_exists( 'wp_is_rest_endpoint' ) && wp_is_rest_endpoint() )
				|| ! isset( $_SERVER['REQUEST_METHOD'] ) || ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) ) { return false; }
			if ( function_exists( 'trp_is_translation_editor' ) && trp_is_translation_editor( 'true' ) ) { return false; }
			$elementor = \Elementor\Plugin::instance();
			if ( $elementor->editor->is_edit_mode() || $elementor->preview->is_preview_mode() || $elementor->frontend->is_static_render_mode() ) { return false; }
			return true;
		} catch ( \Throwable $error ) { return false; }
	}

	/** Shared saved-widget admission; does not depend on a visitor or selected option. */
	public static function template_id( $settings ) {
		if ( ! is_array( $settings ) ) { return self::reject( 'grid-settings' ); }
		if ( null === self::template_ids( $settings ) ) { return null; }
		if ( ! empty( $settings['__dynamic__'] ) ) { return self::reject( 'grid-dynamic-settings' ); }
		if ( ! isset( $settings['template_id'] ) || ( ! is_int( $settings['template_id'] ) && ( ! is_string( $settings['template_id'] ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $settings['template_id'] ) ) ) ) { return self::reject( 'template-identity' ); }
		$id = isset( $settings['template_id'] ) ? filter_var( $settings['template_id'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;
		return false === $id ? self::reject( 'not-selected' ) : $id;
	}

	/** Native saved repeaters can contain an entirely inactive default row. */
	public static function has_alternates( $settings ) {
		if ( empty( $settings['alternate_templates'] ) ) { return false; }
		if ( ! is_array( $settings['alternate_templates'] ) ) { return true; }
		foreach ( $settings['alternate_templates'] as $row ) { if ( ! is_array( $row ) || ! empty( $row['template_id'] ) || ! empty( $row['repeat_template'] ) || ! empty( $row['__dynamic__'] ) ) { return true; } }
		return false;
	}

	/** Validate saved identities only; native alternate position/query logic is never duplicated. */
	public static function template_ids( $settings ) {
		if ( ! is_array( $settings ) || ! empty( $settings['__dynamic__'] ) ) { return self::reject( 'grid-dynamic-settings' ); }
		$ids = array();
		foreach ( array_merge( array( array( 'template_id' => isset( $settings['template_id'] ) ? $settings['template_id'] : null ) ), isset( $settings['alternate_templates'] ) && is_array( $settings['alternate_templates'] ) ? $settings['alternate_templates'] : array() ) as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['__dynamic__'] ) ) { return self::reject( 'alternate-settings' ); }
			if ( empty( $row['template_id'] ) ) { continue; }
			$value = $row['template_id'];
			if ( ! is_int( $value ) && ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/D', $value ) ) ) { return self::reject( 'template-identity' ); }
			$id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			if ( false === $id ) { return self::reject( 'template-identity' ); }
			$ids[] = $id;
		}
		if ( isset( $settings['alternate_templates'] ) && ! is_array( $settings['alternate_templates'] ) ) { return self::reject( 'alternate-settings' ); }
		return count( $ids ) <= 50 ? array_values( array_unique( $ids ) ) : self::reject( 'alternate-settings' );
	}

	public static function detail() { return self::$detail; }
	private static $detail = '';
	private static function unsupported( $detail ) { self::$detail = substr( (string) $detail, 0, 300 ); return false; }

	/** Same template admission for detection and native rendering; never renders content. */
	public static function template_profile( $id, $elementor = null ) {
		self::$detail = '';
		try {
			$template = get_post( $id );
			if ( ! $template instanceof \WP_Post || 'publish' !== $template->post_status || ! empty( $template->post_password )
				|| 'loop-item' !== get_post_meta( $id, '_elementor_template_type', true ) ) { return self::reject( 'publication' ); }
			$raw = get_post_meta( $id, '_elementor_data', true );
			$page_settings = get_post_meta( $id, '_elementor_page_settings', true );
			if ( '' !== $page_settings && ! is_array( $page_settings ) ) { return self::reject( 'page-settings' ); }
			if ( ! is_string( $raw ) || strlen( $raw ) > 262144 || ! self::safe_settings( is_array( $page_settings ) ? $page_settings : array() ) ) { return self::reject( 'page-controls' ); }
			$signature = hash( 'sha256', $raw );
			if ( ! isset( self::$descriptions[ $signature ] ) ) {
				$data = json_decode( $raw, true );
				$count = 0;
				$description = array( 'acf' => array(), 'term_links' => array(), 'result' => true, 'wrapper_link' => false );
				if ( ! is_array( $data ) || empty( $data ) || ! self::safe_elements( $data, 0, $count, $description ) ) { $description = false; }
				if ( false !== $description && count( self::$descriptions ) < 50 ) { self::$descriptions[ $signature ] = $description; }
			} else { $description = self::$descriptions[ $signature ]; }
			if ( false === $description ) { return self::reject( 'template-controls' ); }
			if ( $description['wrapper_link'] && ! class_exists( 'Tpae_Wrapper_Link' ) ) { return self::reject( 'wrapper-link-unavailable' ); }
			if ( null === $elementor ) { $elementor = \Elementor\Plugin::instance(); }
			$document = $elementor->documents->get( $id );
			if ( ! is_object( $document ) || 'loop-item' !== $document::get_type() || (int) $document->get_main_id() !== $id ) { return self::reject( 'document' ); }
			return array( 'signature' => $signature, 'page_settings' => $page_settings, 'description' => $description, 'document' => $document );
		} catch ( \Throwable $error ) { return self::reject( 'context-error' ); }
	}

	private static function safe_elements( $elements, $depth, &$count, &$description ) {
		if ( $depth > 12 ) { return false; }
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) || ++$count > 100 || ! isset( $element['elType'], $element['settings'] ) || ! is_array( $element['settings'] ) ) { return false; }
			$type = $element['elType'];
			$widget = isset( $element['widgetType'] ) ? $element['widgetType'] : '';
			if ( 'container' !== $type && ( 'widget' !== $type || ! in_array( $widget, array( 'heading', 'button', 'text-editor', 'spacer', 'divider', 'image', 'icon', 'html', 'nested-accordion' ), true ) ) ) { return self::unsupported( 'element ' . ( isset( $element['id'] ) ? $element['id'] : '?' ) . ' / widget: ' . ( $widget ? $widget : $type ) ); }
			// These original widget objects still render on every occurrence. Only already-supported containers/children share preparation.
			if ( in_array( $widget, array( 'html', 'nested-accordion' ), true ) ) { $description['result'] = false; }
			if ( ! self::safe_settings( $element['settings'], $description, $type, $widget ) ) { return self::unsupported( 'element ' . ( isset( $element['id'] ) ? $element['id'] : '?' ) . ' / ' . self::$detail ); }
			if ( ! empty( $element['elements'] ) && ( ! is_array( $element['elements'] ) || ! self::safe_elements( $element['elements'], $depth + 1, $count, $description ) ) ) { return false; }
		}
		return true;
	}

	private static function safe_settings( $settings, &$description = null, $type = '', $widget = '' ) {
		// Raw saved controls only. Unknown nonempty control names are rejected, including third-party extensions.
		$names = array( 'title', 'header_size', 'html_tag', 'editor', 'text', 'link', 'button_type', 'size', 'selected_icon', 'icon_align', 'icon_indent', 'align', 'space', 'divider_type', 'weight', 'width', 'gap', 'color', 'text_color', 'title_color', 'background_color', 'hover_color', 'button_background_hover_color', 'hover_animation', 'typography_typography', 'typography_font_family', 'typography_font_size', 'typography_font_weight', 'typography_text_transform', 'typography_font_style', 'typography_text_decoration', 'typography_line_height', 'typography_letter_spacing', 'border_border', 'border_width', 'border_color', 'border_radius', 'text_padding', 'content_width', 'boxed_width', 'min_height', 'flex_direction', 'flex_wrap', 'flex_justify_content', 'flex_align_items', 'flex_align_content', 'flex_gap', 'padding', 'margin', 'css_classes', '_css_classes', '_margin', '_padding', '_element_width', '_element_custom_width', '_flex_size', '_flex_grow', '_flex_shrink', '_flex_align_self', '_flex_order', 'background_background', 'background_color', 'background_image', 'background_position', 'background_repeat', 'background_size', 'background_overlay_background', 'background_overlay_color', 'background_overlay_opacity', 'border_border', 'border_width', 'border_color', 'border_radius', 'custom_css', '_background_background', '_background_color', '_background_image', '_background_position', '_background_repeat', '_background_size' );
		$names = array_merge( array( '_position', '_offset_x', '_offset_y', '_offset_x_end', '_offset_y_end', '_offset_orientation_h', '_z_index', 'background_hover_color_stop', 'background_hover_color_b', 'background_hover_color_b_stop', 'pattern_height', 'pattern_size', 'position', 'hide', 'hide_desktop', 'background_hover_background', 'background_hover_color', 'typography_word_spacing', 'grid_outline', 'grid_columns_grid', 'grid_rows_grid', 'grid_auto_flow', 'grid_justify_items', 'source', 'preview_type', 'preview_id', 'preview_width', 'hide_title', 'image', 'image_size', 'image_custom_dimension', 'caption_source', 'caption', 'link_to', 'open_lightbox', 'view', 'shape', 'primary_color', 'secondary_color', 'icon_size', 'rotate', 'image_border_radius', 'object_fit', 'object_position' ), $names, array( '_title', 'presetTitle', 'presetIcon', 'button_text_color', 'style', '_border_border', '_border_width', '_border_color', '_border_radius', '_offset_orientation_v', 'background_overlay_color_stop', 'background_overlay_color_b', 'background_overlay_color_b_stop', 'background_overlay_hover_color', 'background_overlay_hover_color_b', 'background_overlay_hover_color_b_stop', 'background_overlay_hover_opacity', 'background_overlay_hover_transition' ) );
		$names = array_merge( $names, array( 'background_color_stop', 'background_color_b', 'background_color_b_stop', 'background_gradient_angle', 'background_hover_gradient_angle', '_transform_translate_popover', '_transform_translate_popover_hover', '_transform_translateX_effect_hover' ) );
		if ( 'nested-accordion' === $widget ) {
			$names = array_merge( $names, array( 'accordion_item_title_position_horizontal', 'accordion_item_title_icon_position', 'accordion_item_title_icon', 'accordion_item_title_icon_active', 'faq_schema', 'default_state', 'accordion_border_normal_border', 'content_padding', 'accordion_padding', 'title_typography_typography', 'title_typography_font_size', 'accordion_border_normal_color', 'hover_title_color', 'active_title_color', 'accordion_background_active_color', 'hover_icon_color', 'normal_title_color' ) );
		}
		foreach ( array( 'qodef_offset_type', 'qodef_parallax_type' ) as $feature ) { if ( ! empty( $settings[ $feature ] ) && 'no' !== $settings[ $feature ] ) { return self::unsupported( 'active control: ' . $feature ); } }
		foreach ( $settings as $name => $value ) {
			if ( ! is_string( $name ) ) { return false; }
			$base = preg_replace( '/_(tablet|mobile|widescreen|laptop|tablet_extra|mobile_extra)$/', '', $name );
			if ( in_array( $base, array( 'animation', '_animation', 'animation_duration', 'animation_delay', '_animation_delay' ), true ) ) {
				$is_animation = in_array( $base, array( 'animation', '_animation' ), true );
				$allowed = 'container' === $type ? array( 'animation', 'animation_duration', 'animation_delay' ) : ( 'widget' === $type ? array( '_animation', 'animation_duration', '_animation_delay' ) : array() );
				if ( ! is_array( $description ) || ! in_array( $base, $allowed, true ) || ( $name !== $base && ! $is_animation ) ) { return self::unsupported( 'Entrance Animation control: ' . $name ); }
				if ( $is_animation ) {
					if ( ! is_string( $value ) ) { return self::unsupported( 'Entrance Animation value: ' . $name ); }
					if ( '' !== $value && 'none' !== $value ) {
						// Use only native built-ins, without the third-party additional_animations filter.
						if ( ! is_callable( array( '\Elementor\Control_Animation', 'get_default_animations' ) ) ) { return self::unsupported( 'Entrance Animation provider unavailable' ); }
						$known = false;
						foreach ( \Elementor\Control_Animation::get_default_animations() as $group ) { if ( is_array( $group ) && array_key_exists( $value, $group ) ) { $known = true; break; } }
						if ( ! $known ) { return self::unsupported( 'Entrance Animation value: ' . $name ); }
					}
				} elseif ( 'animation_duration' === $base ) {
					if ( ! in_array( $value, array( '', 'slow', 'fast' ), true ) ) { return self::unsupported( 'Entrance Animation duration' ); }
				} elseif ( '' !== $value && ( ( ! is_int( $value ) && ( ! is_string( $value ) || 1 !== preg_match( '/^(0|[1-9][0-9]{0,4})$/D', $value ) ) ) || (int) $value < 0 || (int) $value > 60000 ) ) {
					return self::unsupported( 'Entrance Animation delay: ' . $name );
				}
				// Preserve native attributes, assets and per-occurrence initialization; never replay animated HTML.
				if ( '' !== $value ) { $description['result'] = false; }
				continue;
			}
			if ( '__dynamic__' === $name ) {
				if ( ! is_array( $value ) ) { return false; }
				foreach ( $value as $field => $tag ) {
					if ( ! in_array( $field, array( 'title', 'editor', 'text', 'link', 'image', 'background_image', '_background_image', 'sc_link' ), true ) ) { return self::unsupported( 'dynamic control: ' . $field ); }
					if ( ! is_string( $tag ) || 1 !== preg_match( '/^\[elementor-tag id="[a-zA-Z0-9]+" name="(post-title|post-excerpt|post-url|post-featured-image|post-id|post-date|post-terms|archive-title|archive-description|archive-url|acf-text|acf-image)" settings="([^"<>]*)"\]$/D', $tag, $match ) ) { return self::unsupported( 'dynamic tag: ' . $field . ' ' . substr( (string) $tag, 0, 220 ) ); }
					$options = json_decode( rawurldecode( $match[2] ), true );
					if ( ! is_array( $options ) || ! self::safe_value( $options ) ) { return false; }
					if ( 'post-terms' === $match[1] && is_array( $description ) ) {
						$taxonomy = isset( $options['taxonomy'] ) ? $options['taxonomy'] : 'post_tag';
						if ( ! is_string( $taxonomy ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $taxonomy ) ) { return self::unsupported( 'post-terms taxonomy' ); }
						if ( ! isset( $options['link'] ) || in_array( $options['link'], array( 'yes', true ), true ) ) { $description['term_links'][ $taxonomy ] = true; }
					}
					if ( 'post-date' === $match[1] && isset( $options['format'] ) && 'human' === $options['format'] ) { return self::unsupported( 'dynamic tag: time-relative post-date' ); }
					if ( 'acf-image' === $match[1] ) {
						if ( ! is_array( $description ) || ! isset( $options['key'] ) || ! is_string( $options['key'] ) || ! preg_match( '/^field_[a-zA-Z0-9_]+:[a-zA-Z0-9_-]+$/D', $options['key'] ) || ! in_array( $field, array( 'image', 'background_image', '_background_image' ), true ) || array_diff( array_keys( $options ), array( 'key', 'fallback' ) ) ) { return self::unsupported( 'acf-image settings' ); }
						$description['acf'][ $options['key'] ] = true; $description['result'] = false;
					}
					if ( 'acf-text' === $match[1] ) {
						if ( ! is_array( $description ) || ! in_array( $field, array( 'title', 'text', 'editor' ), true ) || ! isset( $options['key'] ) || ! is_string( $options['key'] ) || 1 !== preg_match( '/^field_[a-zA-Z0-9_]+:[a-zA-Z0-9_-]+$/D', $options['key'] ) || array_diff( array_keys( $options ), array( 'key', 'before', 'after', 'fallback' ) ) ) { return false; }
						$description['acf'][ $options['key'] ] = true;
					}
					if ( 'sc_link' === $field ) {
						if ( ( 'container' !== $type && 'spacer' !== $widget ) || ! in_array( $match[1], array( 'post-url', 'archive-url' ), true ) || ! is_array( $description ) ) { return self::unsupported( 'Wrapper Link: sc_link requires a container or native spacer and post-url/archive-url' ); }
						if ( 'spacer' === $widget ) { $description['result'] = false; }
						$description['wrapper_link'] = true;
					}
				}
				continue;
			}
			if ( '__globals__' === $name ) {
				if ( ! is_array( $value ) ) { return false; }
				foreach ( $value as $field => $reference ) { if ( '' === $reference ) { continue; } if ( ! in_array( $field, $names, true ) || ! is_string( $reference ) ) { return self::unsupported( 'global control: ' . $field ); } }
				continue;
			}
			if ( '' === $value || null === $value || false === $value || array() === $value ) { continue; }
			if ( '_title' === $name ) {
				// Elementor's editor label is not text-editor content or a shortcode input.
				if ( ! is_string( $value ) || strlen( $value ) > 1000 ) { return false; }
				continue;
			}
			if ( in_array( $name, array( 'sc_link', 'sc_link_switch' ), true ) ) {
				if ( ( 'container' !== $type && 'spacer' !== $widget ) || ! is_array( $description ) || ! self::safe_value( $value ) || ( 'sc_link_switch' === $name && ! in_array( $value, array( 'yes', 'no' ), true ) ) ) { return self::unsupported( 'Wrapper Link control: ' . $name ); }
				if ( 'sc_link' === $name && ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'url', 'is_external', 'nofollow', 'custom_attributes' ) ) ) ) { return self::unsupported( 'Wrapper Link shape: sc_link' ); }
				if ( 'spacer' === $widget ) { $description['result'] = false; }
				$description['wrapper_link'] = true; continue;
			}
			if ( 'html' === $widget && 'html' === $name ) {
				if ( ! self::static_html( $value ) ) { return false; }
				continue;
			}
			if ( 'nested-accordion' === $widget && 'items' === $name ) {
				if ( ! self::accordion_items( $value, $description ) ) { return false; }
				continue;
			}
			if ( in_array( $name, array( 'qodef_offset_type', 'qodef_parallax_type', 'qodef_offset_vertical_position', 'qodef_offset_horizontal_position' ), true ) ) {
				if ( 'container' !== $type || ! is_array( $description ) || ! self::safe_value( $value ) ) { return false; }
				// Native theme controls are passed through; no theme API or version is consumed here.
				continue;
			}
			if ( 'title' === $name && is_string( $value ) && false !== strpos( $value, '[' ) && is_array( $description ) ) {
				// Content may execute a shortcode filter. Share immutable framework only; never memoize its output.
				$description['result'] = false;
				if ( ! self::safe_value( str_replace( '[', '', $value ) ) ) { return self::unsupported( 'control: title' ); }
				continue;
			}
			if ( 'custom_css' === $name && is_string( $value ) && self::safe_value( str_replace( '[', '', $value ) ) ) { continue; }
			if ( ! in_array( $base, $names, true ) || ! self::safe_value( $value ) ) { return self::unsupported( 'control: ' . $name ); }
		}
		return true;
	}

	/** Admission only: never sanitize, rewrite or replay the native HTML widget's output. */
	private static function static_html( $html ) {
		if ( ! is_string( $html ) || ! self::safe_value( $html ) ) { return self::unsupported( 'HTML: dynamic, active, identity-bearing or oversized markup' ); }
		if ( ! class_exists( '\\WP_HTML_Tag_Processor' ) ) { return self::unsupported( 'HTML: core tag parser unavailable' ); }
		$parser = new \WP_HTML_Tag_Processor( $html ); $count = 0;
		$tags = array( 'DIV', 'SPAN', 'BUTTON', 'AP', 'SP', 'SVG', 'PATH', 'LINE', 'CIRCLE' );
		$attributes = array( 'class', 'style', 'type', 'role', 'aria-label', 'aria-hidden', 'viewbox', 'fill', 'xmlns', 'width', 'height', 'd', 'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'stroke', 'stroke-width' );
		while ( $parser->next_tag() ) {
			if ( ++$count > 200 || ! in_array( $parser->get_tag(), $tags, true ) ) { return self::unsupported( 'HTML tag: ' . $parser->get_tag() ); }
			foreach ( $parser->get_attribute_names_with_prefix( '' ) as $name ) {
				$value = $parser->get_attribute( $name );
				if ( ! in_array( strtolower( $name ), $attributes, true ) || ! is_string( $value ) || ! self::safe_value( $value ) ) { return self::unsupported( 'HTML attribute: ' . $name ); }
				if ( 'style' === strtolower( $name ) && ! preg_match( '/^\s*--index\s*:\s*[0-9]{1,3}\s*;?\s*$/D', $value ) ) { return self::unsupported( 'HTML inline style: only static --index is inspected' ); }
			}
		}
		return $parser->paused_at_incomplete_token() ? self::unsupported( 'HTML: incomplete markup' ) : true;
	}

	/** Native repeater preparation is deliberately untouched; validate only the inspected saved row contract. */
	private static function accordion_items( $items, &$description ) {
		if ( ! is_array( $items ) || count( $items ) > 20 || ( $items && array_keys( $items ) !== range( 0, count( $items ) - 1 ) ) ) { return self::unsupported( 'Accordion items: invalid list or limit' ); }
		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) || array_diff( array_keys( $item ), array( '_id', 'item_title', '__dynamic__' ) ) || ! isset( $item['_id'] ) || ! is_string( $item['_id'] ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $item['_id'] ) ) { return self::unsupported( 'Accordion items[' . $index . ']: unsupported row' ); }
			if ( isset( $item['item_title'] ) && ! is_string( $item['item_title'] ) ) { return self::unsupported( 'Accordion items[' . $index . ']: title type' ); }
			$title = array();
			if ( isset( $item['item_title'] ) ) { $title['title'] = $item['item_title']; }
			if ( isset( $item['__dynamic__'] ) ) {
				if ( ! is_array( $item['__dynamic__'] ) || array_diff( array_keys( $item['__dynamic__'] ), array( 'item_title' ) ) ) { return self::unsupported( 'Accordion items[' . $index . ']: dynamic field' ); }
				if ( isset( $item['__dynamic__']['item_title'] ) ) { $title['__dynamic__'] = array( 'title' => $item['__dynamic__']['item_title'] ); }
			}
			if ( ! self::safe_settings( $title, $description ) ) { return self::unsupported( 'Accordion items[' . $index . '] / ' . self::$detail ); }
		}
		return true;
	}

	private static function media_snapshot( $id ) {
		$raw = get_post_meta( $id, '_elementor_data', true );
		$media = array();
		$walk = function ( $nodes ) use ( &$walk, &$media ) {
			foreach ( $nodes as $node ) {
				if ( ! is_array( $node ) ) { continue; }
				foreach ( array( 'image', 'background_image', '_background_image' ) as $key ) {
					$value = isset( $node['settings'][ $key ]['id'] ) ? $node['settings'][ $key ]['id'] : 0;
					if ( is_numeric( $value ) && $value > 0 ) { $post = get_post( (int) $value ); $media[ (int) $value ] = array( $post instanceof \WP_Post ? $post->post_modified_gmt : '', get_post_meta( (int) $value, '_wp_attachment_metadata', true ), get_post_meta( (int) $value, '_wp_attachment_image_alt', true ) ); }
				}
				if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) { $walk( $node['elements'] ); }
			}
		};
		$data = json_decode( $raw, true ); if ( is_array( $data ) ) { $walk( $data ); }
		return $media;
	}

	private static function acf_snapshot( $selectors, $post_id, $document, $elementor ) {
		if ( ! function_exists( 'acf_get_field' ) || ! function_exists( 'acf_get_valid_post_id' ) ) { return null; }
		// Use the native ACF source policy in the same Loop document context as its provider; restore our own switch.
		$elementor->documents->switch_to_document( $document );
		try { $source = acf_get_valid_post_id( $post_id ); }
		finally { $elementor->documents->restore_document(); }
		$term_source = $post_id instanceof \WP_Term;
		if ( $term_source ) {
			if ( ! is_string( $source ) || $source !== 'term_' . $post_id->term_id ) { return null; }
			$source_id = (int) $post_id->term_id;
		} else {
			if ( ! is_int( $source ) && ( ! is_string( $source ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $source ) ) ) { return null; }
			$source = (int) $source; $source_id = $source;
			$source_post = get_post( $source );
			if ( ! $source_post instanceof \WP_Post || ! is_post_publicly_viewable( $source_post ) || ! empty( $source_post->post_password ) ) { return null; }
		}
		$fields = array();
		foreach ( $selectors as $selector ) {
			list( $key, $name ) = explode( ':', $selector, 2 );
			$field = self::acf_definition( $selector );
			if ( null === $field ) { return null; }
			$value = $term_source ? get_term_meta( $source_id, $name, true ) : get_post_meta( $source_id, $name, true );
			if ( ! self::safe_value( $value ) ) { return null; }
			$fields[ $selector ] = array( hash( 'sha256', serialize( $field ) ), hash( 'sha256', serialize( $value ) ), $term_source ? get_term_meta( $source_id, '_' . $name, true ) : get_post_meta( $source_id, '_' . $name, true ) );
		}
		return array( 'source' => $source, 'fields' => $fields );
	}

	/** Validate static ACF definitions; each article still checks its own source and values. */
	public static function acf_definitions_supported( $selectors ) {
		if ( ! function_exists( 'acf_get_field' ) || ! function_exists( 'acf_get_valid_post_id' ) ) { return false; }
		foreach ( $selectors as $selector ) { if ( null === self::acf_definition( $selector ) ) { return self::unsupported( 'ACF selector: ' . $selector ); } }
		return true;
	}

	private static function acf_definition( $selector ) {
		list( $key, $name ) = explode( ':', $selector, 2 );
		$field = acf_get_field( $key );
		if ( ! is_array( $field ) || ! isset( $field['key'], $field['name'], $field['type'] ) || $key !== $field['key'] || $name !== $field['name'] || ! in_array( $field['type'], array( 'checkbox', 'select', 'text', 'textarea', 'number', 'url', 'email', 'true_false', 'image' ), true ) ) { return null; }
		if ( ! self::acf_callbacks_supported( $field ) ) { return null; }
		if ( ! self::safe_value( isset( $field['choices'] ) ? $field['choices'] : array() ) || ! self::safe_value( isset( $field['default_value'] ) ? $field['default_value'] : '' ) ) { return null; }
		if ( ! self::canonicalize( $field ) || strlen( serialize( $field ) ) > 65536 ) { return null; }
		return $field;
	}

	private static function acf_callbacks_supported( $field ) {
		global $wp_filter;
		foreach ( array( 'acf/load_field', 'acf/load_value', 'acf/format_value', 'acf/pre_load_field', 'acf/pre_load_value', 'acf/pre_format_value' ) as $base ) {
			foreach ( array( $base, $base . '/type=' . $field['type'], $base . '/name=' . $field['name'], $base . '/key=' . $field['key'] ) as $hook ) {
				if ( ! isset( $wp_filter[ $hook ] ) ) { continue; }
				foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) { foreach ( $callbacks as $callback ) {
					$function = $callback['function'];
					if ( is_string( $function ) && '_acf_apply_hook_variations' === $function ) { continue; }
					if ( ! is_array( $function ) || 2 !== count( $function ) ) { return false; }
					$class = is_object( $function[0] ) ? get_class( $function[0] ) : $function[0];
					if ( ( 'acf_field_select' === $class && in_array( $function[1], array( 'load_value', 'format_value' ), true ) ) || ( 'acf_field_checkbox' === $class && 'format_value' === $function[1] ) || ( in_array( $class, array( 'acf_field_text', 'acf_field_textarea', 'acf_field_number', 'acf_field_url', 'acf_field_email', 'acf_field_true_false', 'acf_field_image' ), true ) && 'format_value' === $function[1] ) || ( 'WP_Syntex\\Polylang_Pro\\Integrations\\ACF\\Labels\\Field_Groups' === $class && 'translate_field_labels' === $function[1] ) ) { continue; }
					return false;
				} }
			}
		}
		return true;
	}

	private static function safe_value( $value, $depth = 0 ) {
		if ( $depth > 10 || is_object( $value ) || is_resource( $value ) ) { return false; }
		if ( is_string( $value ) && ( strlen( $value ) > 16384 || false !== strpos( $value, '[' ) || false !== stripos( $value, 'elementor-action' ) || false !== stripos( $value, '<script' ) || false !== stripos( $value, '<form' ) || 1 === preg_match( '/\bid\s*=/i', $value ) ) ) { return false; }
		if ( is_array( $value ) ) { foreach ( $value as $item ) { if ( ! self::safe_value( $item, $depth + 1 ) ) { return false; } } }
		return true;
	}

	private static function canonicalize( &$value, $depth = 0 ) {
		if ( $depth > 15 || is_object( $value ) || is_resource( $value ) ) { return false; }
		if ( is_array( $value ) ) {
			ksort( $value );
			foreach ( $value as &$item ) { if ( ! self::canonicalize( $item, $depth + 1 ) ) { return false; } }
			unset( $item );
		}
		return true;
	}
}
