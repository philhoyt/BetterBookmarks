<?php
/**
 * Minimal stand-ins for the WordPress REST and error classes that
 * get_preview() touches. The suite runs without WordPress loaded.
 *
 * @package BetterBookmarks
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		/** @var string */
		public $code;

		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code = $code;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return '';
		}
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {
		/** @var array */
		private $params;

		public function __construct( array $params = array() ) {
			$this->params = $params;
		}

		public function get_param( $key ) {
			return $this->params[ $key ] ?? null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		/** @var mixed */
		private $data;

		public function __construct( $data = null, $status = 200 ) {
			$this->data = $data;
		}

		public function get_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_Http' ) ) {
	/**
	 * Copy of core's WP_Http::make_absolute_url() (wp-includes/class-wp-http.php),
	 * with parse_url() in place of wp_parse_url().
	 */
	class WP_Http {
		public static function make_absolute_url( $maybe_relative_path, $url ) {
			if ( empty( $url ) ) {
				return $maybe_relative_path;
			}

			$url_parts = parse_url( $url );
			if ( ! $url_parts ) {
				return $maybe_relative_path;
			}

			$relative_url_parts = parse_url( $maybe_relative_path );
			if ( ! $relative_url_parts ) {
				return $maybe_relative_path;
			}

			if ( ! empty( $relative_url_parts['scheme'] ) ) {
				return $maybe_relative_path;
			}

			$absolute_path = $url_parts['scheme'] . '://';

			if ( isset( $relative_url_parts['host'] ) ) {
				$absolute_path .= $relative_url_parts['host'];
				if ( isset( $relative_url_parts['port'] ) ) {
					$absolute_path .= ':' . $relative_url_parts['port'];
				}
			} else {
				$absolute_path .= $url_parts['host'];
				if ( isset( $url_parts['port'] ) ) {
					$absolute_path .= ':' . $url_parts['port'];
				}
			}

			$path = ! empty( $url_parts['path'] ) ? $url_parts['path'] : '/';

			if ( ! empty( $relative_url_parts['path'] ) && '/' === $relative_url_parts['path'][0] ) {
				$path = $relative_url_parts['path'];
			} elseif ( ! empty( $relative_url_parts['path'] ) ) {
				$path  = substr( $path, 0, strrpos( $path, '/' ) + 1 );
				$path .= $relative_url_parts['path'];

				while ( strpos( $path, '../' ) > 1 ) {
					$path = preg_replace( '![^/]+/\.\./!', '', $path );
				}

				$path = preg_replace( '!^/(\.\./)+!', '', $path );
			}

			if ( ! empty( $relative_url_parts['query'] ) ) {
				$path .= '?' . $relative_url_parts['query'];
			}

			if ( ! empty( $relative_url_parts['fragment'] ) ) {
				$path .= '#' . $relative_url_parts['fragment'];
			}

			return $absolute_path . '/' . ltrim( $path, '/' );
		}
	}
}
