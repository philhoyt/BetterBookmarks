<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- short name intentional.
/**
 * REST API endpoint for fetching Open Graph preview data.
 *
 * @package BetterBookmarks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Better_Bookmarks_Rest
 */
class Better_Bookmarks_Rest {

	/**
	 * Maximum response body size to read (2 MB).
	 */
	const MAX_RESPONSE_SIZE = 2 * 1024 * 1024;

	/**
	 * Longest description returned, in characters, ellipsis included.
	 */
	const DESCRIPTION_MAX_LENGTH = 200;

	/**
	 * Characters kept before the ellipsis when a description is cut.
	 *
	 * Three under the maximum, so the cut text plus "…" stays within it.
	 */
	const DESCRIPTION_CUT_LENGTH = self::DESCRIPTION_MAX_LENGTH - 3;

	/**
	 * Timeout in seconds for the page fetch and each TMDb API call.
	 */
	const REQUEST_TIMEOUT = 10;

	/**
	 * Timeout in seconds for the og:image size probe.
	 */
	const IMAGE_PROBE_TIMEOUT = 5;

	/**
	 * Bytes read from an image to find its size; 32 KB covers every format header.
	 */
	const IMAGE_PROBE_BYTES = 32768;

	/**
	 * TMDb v3 API root and poster image root.
	 */
	const TMDB_API_BASE   = 'https://api.themoviedb.org/3/';
	const TMDB_IMAGE_BASE = 'https://image.tmdb.org/t/p/';

	/**
	 * TMDb poster size requested; w500 posters are always 500×750 (2:3).
	 */
	const TMDB_POSTER_SIZE   = 'w500';
	const TMDB_POSTER_WIDTH  = 500;
	const TMDB_POSTER_HEIGHT = 750;

	/**
	 * SSRF guard used for the page fetch and the image probe.
	 *
	 * @var Better_Bookmarks_Url_Guard
	 */
	private $guard;

	/**
	 * Constructor.
	 *
	 * @param Better_Bookmarks_Url_Guard|null $guard SSRF guard; a default one is created when omitted.
	 */
	public function __construct( ?Better_Bookmarks_Url_Guard $guard = null ) {
		$this->guard = $guard ? $guard : new Better_Bookmarks_Url_Guard();
	}

	/**
	 * Register hooks.
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			'better-bookmarks/v1',
			'/preview',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_preview' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'url' => array(
						'required'          => true,
						'validate_callback' => function ( $url ) {
							return filter_var( $url, FILTER_VALIDATE_URL ) !== false
								&& $this->guard->is_safe_url( $url );
						},
						'sanitize_callback' => 'esc_url_raw',
					),
				),
			)
		);
	}

	/**
	 * Turn an og:image value into an absolute http(s) URL, or an empty string.
	 *
	 * Relative values are resolved against the page URL; any other scheme
	 * (javascript:, data:, …) is dropped.
	 *
	 * @param string $image    Entity-decoded og:image content.
	 * @param string $page_url URL of the page the value came from.
	 * @return string
	 */
	private function normalize_image_url( string $image, string $page_url ): string {
		$image = trim( $image );
		if ( '' === $image ) {
			return '';
		}

		$image  = WP_Http::make_absolute_url( $image, $page_url );
		$scheme = strtolower( (string) wp_parse_url( $image, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		return esc_url_raw( $image, array( 'http', 'https' ) );
	}

	/**
	 * Cut a description to DESCRIPTION_MAX_LENGTH characters, ending in "…" when cut.
	 *
	 * Counts characters with mb_*, so the cut never lands inside a multibyte one.
	 *
	 * @param string $text Description text.
	 * @return string
	 */
	private function truncate_description( string $text ): string {
		if ( mb_strlen( $text, 'UTF-8' ) <= self::DESCRIPTION_MAX_LENGTH ) {
			return $text;
		}
		return rtrim( mb_substr( $text, 0, self::DESCRIPTION_CUT_LENGTH, 'UTF-8' ) ) . '…';
	}

	/**
	 * Extract an IMDb title ID from a URL, or return an empty string.
	 *
	 * @param string $url The URL to check.
	 * @return string IMDb ID (e.g. "tt5370118") or empty string.
	 */
	private function get_imdb_id( string $url ): string {
		if ( preg_match( '#^https?://(?:www\.)?imdb\.com/title/(tt\d+)#i', $url, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Fetch metadata from TMDb for a given IMDb ID.
	 *
	 * Returns a response-ready data array on success, or null if the key is
	 * missing, the lookup fails, or the title cannot be found.
	 *
	 * @param string $imdb_id IMDb title ID (e.g. "tt5370118").
	 * @param string $url     Original IMDb URL, used as the canonical URL in the response.
	 * @return array|null
	 */
	private function fetch_from_tmdb( string $imdb_id, string $url ): ?array {
		$api_key = Better_Bookmarks_Settings::get_tmdb_api_key();
		if ( ! $api_key ) {
			return null;
		}

		// Step 1: resolve IMDb ID → TMDb ID + media type.
		$found = $this->tmdb_request( 'find/' . rawurlencode( $imdb_id ), $api_key, array( 'external_source' => 'imdb_id' ) );
		$match = null === $found ? null : $this->tmdb_match( $found );
		if ( ! $match ) {
			return null;
		}

		// Step 2: fetch full details.
		$detail = $this->tmdb_request( $match['media_type'] . '/' . rawurlencode( (string) $match['id'] ), $api_key );
		return null === $detail ? null : $this->map_tmdb_detail( $detail, $match['media_type'], $url );
	}

	/**
	 * GET a TMDb v3 API path and decode the JSON body.
	 *
	 * @param string $path    Path under the v3 API root, already URL-encoded.
	 * @param string $api_key TMDb API key.
	 * @param array  $args    Extra query arguments.
	 * @return array|null Decoded body (empty when it is not a JSON object), or null on a transport error or non-200 status.
	 */
	private function tmdb_request( string $path, string $api_key, array $args = array() ): ?array {
		$response = wp_remote_get(
			add_query_arg( array_merge( array( 'api_key' => $api_key ), $args ), self::TMDB_API_BASE . $path ),
			array(
				'timeout'   => self::REQUEST_TIMEOUT,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * The first movie result of a TMDb find response, else the first TV result.
	 *
	 * @param array $find_data Decoded /find response.
	 * @return array|null `id` and `media_type` ('movie' or 'tv'), or null when nothing matched.
	 */
	private function tmdb_match( array $find_data ): ?array {
		foreach ( array(
			'movie_results' => 'movie',
			'tv_results'    => 'tv',
		) as $results_key => $media_type ) {
			if ( empty( $find_data[ $results_key ] ) ) {
				continue;
			}
			$tmdb_id = $find_data[ $results_key ][0]['id'] ?? null;
			return $tmdb_id ? array(
				'id'         => $tmdb_id,
				'media_type' => $media_type,
			) : null;
		}
		return null;
	}

	/**
	 * Turn a TMDb movie or TV detail response into preview response data.
	 *
	 * @param array  $detail     Decoded detail response.
	 * @param string $media_type 'movie' or 'tv'; TV shows carry their title in `name`.
	 * @param string $url        Original IMDb URL.
	 * @return array
	 */
	private function map_tmdb_detail( array $detail, string $media_type, string $url ): array {
		$title       = 'movie' === $media_type ? ( $detail['title'] ?? '' ) : ( $detail['name'] ?? '' );
		$poster_path = $detail['poster_path'] ?? '';
		$image       = $poster_path ? self::TMDB_IMAGE_BASE . self::TMDB_POSTER_SIZE . $poster_path : '';

		return array(
			'url'         => $url,
			'title'       => $title,
			'description' => $this->truncate_description( $detail['overview'] ?? '' ),
			'image'       => $image,
			'domain'      => 'imdb.com',
			'imageWidth'  => $image ? self::TMDB_POSTER_WIDTH : 0,
			'imageHeight' => $image ? self::TMDB_POSTER_HEIGHT : 0,
		);
	}

	/**
	 * Pull the preview fields out of a page's head.
	 *
	 * The og:* values win over the plain <title> and <meta name="description">;
	 * an og:* tag with empty content falls through to the plain one.
	 *
	 * @param string $html Page HTML.
	 * @return array{title: string, description: string, image: string, imageWidth: int, imageHeight: int}
	 *               Entity-decoded text values; dimensions are 0 when absent or not a whole number.
	 */
	private function parse_metadata( string $html ): array {
		$head = $this->read_head( $html );
		$meta = $head['meta'];

		return array(
			'title'       => $this->first_filled( $meta['og:title'] ?? '', $head['title'] ),
			'description' => $this->first_filled( $meta['og:description'] ?? '', $meta['description'] ?? '' ),
			'image'       => $meta['og:image'] ?? '',
			'imageWidth'  => $this->to_dimension( $meta['og:image:width'] ?? '' ),
			'imageHeight' => $this->to_dimension( $meta['og:image:height'] ?? '' ),
		);
	}

	/**
	 * Walk the tags before <body> and collect the <title> text and every META key.
	 *
	 * A META's key is its property attribute, else its name attribute, lowercased,
	 * so `property="og:title"` and `name="og:title"` both count. The first tag for
	 * a key wins. WP_HTML_Tag_Processor returns attribute values and title text
	 * already entity-decoded, whatever the quote style or attribute order.
	 *
	 * @param string $html Page HTML.
	 * @return array{meta: array<string, string>, title: string}
	 */
	private function read_head( string $html ): array {
		$processor = new WP_HTML_Tag_Processor( $html );
		$meta      = array();
		$title     = '';

		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();
			if ( 'BODY' === $tag ) {
				break;
			}
			if ( 'TITLE' === $tag && '' === $title ) {
				$title = wp_strip_all_tags( $processor->get_modifiable_text() );
				continue;
			}
			if ( 'META' !== $tag ) {
				continue;
			}
			$key     = $this->meta_key( $processor );
			$content = $processor->get_attribute( 'content' );
			if ( '' !== $key && is_string( $content ) && ! isset( $meta[ $key ] ) ) {
				$meta[ $key ] = $content;
			}
		}

		return array(
			'meta'  => $meta,
			'title' => $title,
		);
	}

	/**
	 * The lowercased property or name of the META tag the processor is on.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on a META tag.
	 * @return string Empty when the tag has neither attribute.
	 */
	private function meta_key( WP_HTML_Tag_Processor $processor ): string {
		foreach ( array( 'property', 'name' ) as $attribute ) {
			$key = $processor->get_attribute( $attribute );
			if ( is_string( $key ) && '' !== trim( $key ) ) {
				return strtolower( trim( $key ) );
			}
		}
		return '';
	}

	/**
	 * The first argument that is not empty after trimming, or an empty string.
	 *
	 * @param string ...$values Candidates in order of preference.
	 * @return string
	 */
	private function first_filled( string ...$values ): string {
		foreach ( $values as $value ) {
			if ( '' !== trim( $value ) ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * An og:image:width/height value as a pixel count.
	 *
	 * @param string $value Meta content.
	 * @return int 0 unless the value is a whole number.
	 */
	private function to_dimension( string $value ): int {
		$value = trim( $value );
		return preg_match( '/^\d+$/', $value ) ? (int) $value : 0;
	}

	/**
	 * Fetch Open Graph metadata for a URL.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_preview( WP_REST_Request $request ) {
		$url = $request->get_param( 'url' );

		// For IMDb URLs, use the TMDb API when a key is configured.
		$tmdb_data = $this->get_tmdb_preview( $url );
		if ( $tmdb_data ) {
			return new WP_REST_Response( $tmdb_data, 200 );
		}

		$body = $this->fetch_page( $url );
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$meta = $this->parse_metadata( $body );

		// If we couldn't extract a title the page likely blocked the request
		// (e.g. a bot-challenge page that returned HTTP 200).
		if ( '' === $meta['title'] ) {
			return new WP_Error(
				'no_metadata',
				__( 'Could not retrieve metadata. The site may be blocking automated requests.', 'better-bookmarks' ),
				array( 'status' => 400 )
			);
		}

		return new WP_REST_Response( $this->build_page_preview( $url, $meta ), 200 );
	}

	/**
	 * The TMDb preview for an IMDb title URL.
	 *
	 * @param string $url Requested URL.
	 * @return array|null Response data, or null for non-IMDb URLs and failed lookups.
	 */
	private function get_tmdb_preview( string $url ): ?array {
		$imdb_id = $this->get_imdb_id( $url );
		return $imdb_id ? $this->fetch_from_tmdb( $imdb_id, $url ) : null;
	}

	/**
	 * Fetch a page's HTML through the SSRF guard.
	 *
	 * The guard resolves every A/AAAA record of each hop, refuses private
	 * and reserved addresses, and follows redirects itself so every hop is
	 * checked the same way.
	 *
	 * @param string $url Page URL.
	 * @return string|WP_Error The body of a 2xx response, or a 400 error.
	 */
	private function fetch_page( string $url ) {
		$response = $this->guard->safe_get(
			$url,
			array(
				'timeout'             => self::REQUEST_TIMEOUT,
				'limit_response_size' => self::MAX_RESPONSE_SIZE,
				'user-agent'          => 'Mozilla/5.0 (compatible; BetterBookmarks/' . BETTER_BOOKMARKS_VERSION . '; +https://wordpress.org)',
				'sslverify'           => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'fetch_error',
				$response->get_error_message(),
				array( 'status' => 400 )
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( $status_code < 200 || $status_code >= 300 ) {
			return new WP_Error(
				'http_error',
				/* translators: %d: HTTP status code */
				sprintf( __( 'Remote server returned HTTP %d.', 'better-bookmarks' ), $status_code ),
				array( 'status' => 400 )
			);
		}

		return wp_remote_retrieve_body( $response );
	}

	/**
	 * Assemble the REST response data for a scraped page.
	 *
	 * @param string $url  Requested URL.
	 * @param array  $meta Output of parse_metadata().
	 * @return array
	 */
	private function build_page_preview( string $url, array $meta ): array {
		$host  = wp_parse_url( $url, PHP_URL_HOST );
		$image = $this->normalize_image_url( $meta['image'], $this->guard->get_effective_url() );
		$size  = $image ? $this->image_size( $image, $meta['imageWidth'], $meta['imageHeight'] ) : array( 0, 0 );

		return array(
			'url'         => $url,
			'title'       => $meta['title'],
			'description' => $this->truncate_description( $meta['description'] ),
			'image'       => $image,
			'domain'      => $host ? preg_replace( '/^www\./', '', $host ) : '',
			'imageWidth'  => $size[0],
			'imageHeight' => $size[1],
		);
	}

	/**
	 * An image's size: the og:image:width/height values when both are set, else a probe.
	 *
	 * @param string $image  Absolute image URL.
	 * @param int    $width  og:image:width, 0 when absent.
	 * @param int    $height og:image:height, 0 when absent.
	 * @return int[] Width and height; the meta values when the probe fails.
	 */
	private function image_size( string $image, int $width, int $height ): array {
		if ( $width && $height ) {
			return array( $width, $height );
		}
		$probed = $this->probe_image_size( $image );
		return $probed ? $probed : array( $width, $height );
	}

	/**
	 * Read an image's size from its first bytes.
	 *
	 * The guard applies the same checks as for the page URL to the image and
	 * each of its redirect hops, which prevents chained SSRF via a malicious
	 * og:image value.
	 *
	 * @param string $image Absolute image URL.
	 * @return int[]|null Width and height, or null when the image cannot be read.
	 */
	private function probe_image_size( string $image ): ?array {
		$response = $this->guard->safe_get(
			$image,
			array(
				'timeout'             => self::IMAGE_PROBE_TIMEOUT,
				'limit_response_size' => self::IMAGE_PROBE_BYTES,
				'headers'             => array( 'Range' => 'bytes=0-' . ( self::IMAGE_PROBE_BYTES - 1 ) ),
				'sslverify'           => true,
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}

		// Accept 200 (Range ignored) or 206 (partial content).
		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code && 206 !== $code ) {
			return null;
		}

		$size = getimagesizefromstring( wp_remote_retrieve_body( $response ) );
		return $size ? array( $size[0], $size[1] ) : null;
	}
}
