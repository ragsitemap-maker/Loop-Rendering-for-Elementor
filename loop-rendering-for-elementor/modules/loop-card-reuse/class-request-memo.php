<?php
namespace Loop_Rendering_Grid;
defined( 'ABSPATH' ) || exit;

/** Request-local strings and handle lists only. No WordPress persistence or Elementor objects. */
final class Request_Memo {
	private $entries = array();
	private $active = array();
	private $tainted = array();
	private $bytes = 0;
	private $max_entries;
	private $max_bytes;
	private $counts = array( 'hit' => 0, 'miss' => 0, 'bypass' => 0 );

	public function __construct( $max_entries = 200, $max_bytes = 4194304 ) {
		$this->max_entries = $max_entries;
		$this->max_bytes = $max_bytes;
	}

	public function statistics() { return $this->counts + array( 'entries' => count( $this->entries ), 'bytes' => $this->bytes ); }

	public function render( $key, $native, $unchanged, $prepare = null ) {
		if ( ! is_string( $key ) || '' === $key || isset( $this->active[ $key ] ) ) {
			if ( is_string( $key ) && isset( $this->active[ $key ] ) ) { $this->tainted[ $key ] = true; }
			++$this->counts['bypass'];
			$native();
			return;
		}
		if ( isset( $this->entries[ $key ] ) && $this->replay_assets( $this->entries[ $key ] ) ) {
			++$this->counts['hit'];
			echo $this->entries[ $key ]['html']; // Native escaped output; never accept external HTML.
			return;
		}
		++$this->counts['miss'];
		if ( count( $this->entries ) >= $this->max_entries || $this->bytes >= $this->max_bytes ) { $native(); return; }
		$this->active[ $key ] = true;
		$level = ob_get_level();
		try {
			ob_start();
			$native();
			if ( ob_get_level() !== $level + 1 ) {
				// Do not cache an incomplete buffer; drain only buffers nested under our capture.
				while ( ob_get_level() > $level + 1 ) { ob_end_flush(); }
				if ( ob_get_level() === $level + 1 ) { ob_end_flush(); }
				return;
			}
			$html = ob_get_clean();
			$assets = $this->assets();
			$reusable = null === $prepare ? $html : $prepare( $html );
			if ( is_string( $reusable ) && '' !== $reusable && is_array( $assets ) && ! isset( $this->tainted[ $key ] ) && $unchanged() ) {
				$entry = $assets + array( 'html' => $reusable );
				$size = strlen( serialize( $entry ) );
				if ( $size + $this->bytes <= $this->max_bytes ) {
					if ( isset( $this->entries[ $key ] ) ) { $this->bytes -= strlen( serialize( $this->entries[ $key ] ) ); }
					$this->entries[ $key ] = $entry;
					$this->bytes += $size;
				}
			}
			echo $html; // Keep all native HTML and dynamic CSS occurrences unchanged.
		} finally {
			while ( ob_get_level() > $level ) { ob_end_clean(); }
			unset( $this->active[ $key ] );
			unset( $this->tainted[ $key ] );
		}
	}

	private function assets() {
		$result = array();
		foreach ( array( 'styles' => 'wp_styles', 'scripts' => 'wp_scripts' ) as $type => $function ) {
			$registry = $function();
			if ( ! is_object( $registry ) || ! isset( $registry->queue ) || ! is_array( $registry->queue ) || count( $registry->queue ) > 256 ) { return null; }
			foreach ( $registry->queue as $handle ) { if ( ! is_string( $handle ) || strlen( $handle ) > 200 ) { return null; } }
			// Capture the whole queue: print-once dependencies may predate this particular miss.
			$result[ $type ] = array_values( $registry->queue );
		}
		return $result;
	}

	private function replay_assets( $entry ) {
		foreach ( array( 'styles' => 'wp_style_is', 'scripts' => 'wp_script_is' ) as $type => $function ) {
			foreach ( $entry[ $type ] as $handle ) { if ( ! $function( $handle, 'registered' ) ) { return false; } }
		}
		foreach ( $entry['styles'] as $handle ) { wp_enqueue_style( $handle ); }
		foreach ( $entry['scripts'] as $handle ) { wp_enqueue_script( $handle ); }
		return true;
	}
}
