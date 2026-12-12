<?php
/**
 * Unit tests for Better_Bookmarks_Rest.
 *
 * Covers pure-logic methods that don't require a live WordPress install.
 * WP functions are mocked via Brain\Monkey; the URL guard's own checks are
 * covered in UrlGuardTest.
 *
 * @package BetterBookmarks
 */

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class RestTest extends TestCase {

	/**
	 * Instance under test.
	 *
	 * Untyped on purpose: typed properties are PHP 7.4 syntax and the suite
	 * runs on the plugin's PHP 7.3 CI floor.
	 *
	 * @var Better_Bookmarks_Rest
	 */
	private $rest;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		// Load the class under test after Brain\Monkey is active.
		if ( ! class_exists( 'Better_Bookmarks_Rest' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/class-url-guard.php';
			require_once dirname( __DIR__, 2 ) . '/includes/class-rest.php';
		}

		// Stub resolver: tests never query DNS.
		$this->rest = new Better_Bookmarks_Rest(
			new Better_Bookmarks_Url_Guard(
				static function ( $host ) {
					return 'example.com' === $host ? array( '93.184.216.34' ) : array();
				}
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// get_imdb_id() — pure regex, no WP dependencies.
	// -------------------------------------------------------------------------

	/** @test */
	public function it_extracts_an_imdb_id_from_a_title_url(): void {
		$method = new ReflectionMethod( Better_Bookmarks_Rest::class, 'get_imdb_id' );
		$method->setAccessible( true );

		$this->assertSame(
			'tt5370118',
			$method->invoke( $this->rest, 'https://www.imdb.com/title/tt5370118/' )
		);
	}

	/** @test */
	public function it_returns_empty_string_for_non_imdb_urls(): void {
		$method = new ReflectionMethod( Better_Bookmarks_Rest::class, 'get_imdb_id' );
		$method->setAccessible( true );

		$this->assertSame( '', $method->invoke( $this->rest, 'https://example.com' ) );
		$this->assertSame( '', $method->invoke( $this->rest, 'https://notimdb.com/title/tt1234567' ) );
	}

	/** @test */
	public function it_returns_empty_string_for_non_title_imdb_paths(): void {
		$method = new ReflectionMethod( Better_Bookmarks_Rest::class, 'get_imdb_id' );
		$method->setAccessible( true );

		$this->assertSame( '', $method->invoke( $this->rest, 'https://www.imdb.com/name/nm0000093/' ) );
	}

	// -------------------------------------------------------------------------
	// get_preview() — every user-supplied URL goes through wp_safe_remote_get().
	// -------------------------------------------------------------------------

	/**
	 * Stub the WP helpers get_preview() calls around the fetch.
	 *
	 * @param array $responses Response bodies keyed by fetched URL.
	 */
	private function stub_fetch( array $responses ): void {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			$this->markTestSkipped( 'get_preview() needs the core HTML API: set WP_CORE_DIR to a WordPress install (see tests/php/bootstrap.php).' );
		}
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'wp_http_validate_url' )->returnArg( 1 );
		Functions\when( 'is_wp_error' )->alias(
			static function ( $thing ) {
				return $thing instanceof WP_Error;
			}
		);
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			static function ( $response ) {
				return $response['code'];
			}
		);
		Functions\when( 'wp_remote_retrieve_header' )->alias(
			static function ( $response, $header ) {
				return $response['headers'][ $header ] ?? '';
			}
		);
		// Like core: an empty string when the scheme is not in $protocols.
		Functions\when( 'esc_url_raw' )->alias(
			static function ( $url, $protocols = null ) {
				$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
				return null === $protocols || in_array( $scheme, $protocols, true ) ? $url : '';
			}
		);
		Functions\when( 'wp_remote_retrieve_body' )->alias(
			static function ( $response ) {
				return $response['body'];
			}
		);
		Functions\expect( 'wp_remote_get' )->never();
		Functions\when( 'wp_safe_remote_get' )->alias(
			static function ( $url ) use ( $responses ) {
				return $responses[ $url ] ?? new WP_Error( 'http_request_failed' );
			}
		);
	}

	/** @test */
	public function it_fetches_the_page_with_the_redirect_checking_client(): void {
		$page = 'https://example.com/article';
		$html = '<meta property="og:title" content="Hello">'
			. '<meta property="og:image" content="https://example.com/a.png">'
			. '<meta property="og:image:width" content="1200">'
			. '<meta property="og:image:height" content="630">';
		$this->stub_fetch( array( $page => array( 'code' => 200, 'body' => $html ) ) );

		$result = $this->rest->get_preview( new WP_REST_Request( array( 'url' => $page ) ) );

		$this->assertInstanceOf( WP_REST_Response::class, $result );
		$this->assertSame( 'Hello', $result->get_data()['title'] );
		$this->assertSame( 1200, $result->get_data()['imageWidth'] );
	}

	/** @test */
	public function it_returns_an_error_when_the_safe_client_refuses_the_url(): void {
		// wp_safe_remote_get() returns a WP_Error when a redirect hop lands on a
		// private address; the stub models that by having no response for the URL.
		$this->stub_fetch( array() );

		$result = $this->rest->get_preview( new WP_REST_Request( array( 'url' => 'https://example.com/redirects-inward' ) ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'fetch_error', $result->get_error_code() );
	}

	/** @test */
	public function it_probes_og_image_dimensions_with_the_redirect_checking_client(): void {
		$page  = 'https://example.com/article';
		$image = 'http://93.184.216.34/a.png';
		$html  = '<meta property="og:title" content="Hello">'
			. '<meta property="og:image" content="' . $image . '">';
		// A 3x2 PNG: signature, then an IHDR chunk carrying width and height.
		$png = "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . 'IHDR' . pack( 'NN', 3, 2 ) . "\x08\x02\x00\x00\x00" . pack( 'N', 0 );
		$this->stub_fetch(
			array(
				$page  => array( 'code' => 200, 'body' => $html ),
				$image => array( 'code' => 206, 'body' => $png ),
			)
		);

		$result = $this->rest->get_preview( new WP_REST_Request( array( 'url' => $page ) ) );

		$this->assertSame( 3, $result->get_data()['imageWidth'] );
		$this->assertSame( 2, $result->get_data()['imageHeight'] );
	}

	// -------------------------------------------------------------------------
	// og:image normalisation.
	// -------------------------------------------------------------------------

	/**
	 * Run get_preview() on a page whose og:image is $og_image and return the image field.
	 *
	 * @param string $og_image Raw content attribute value.
	 * @param array  $pages    Extra responses keyed by URL.
	 * @param string $page     Requested page URL.
	 * @param string $final    URL that serves the HTML (after redirects); defaults to $page.
	 */
	private function preview_image( string $og_image, array $pages = array(), string $page = 'https://example.com/blog/post/', string $final = '' ): string {
		$html = '<meta property="og:title" content="Hello">'
			. '<meta property="og:image" content="' . $og_image . '">'
			. '<meta property="og:image:width" content="10">'
			. '<meta property="og:image:height" content="10">';
		$this->stub_fetch(
			$pages + array(
				( $final ? $final : $page ) => array(
					'code' => 200,
					'body' => $html,
				),
			)
		);

		$result = $this->rest->get_preview( new WP_REST_Request( array( 'url' => $page ) ) );

		$this->assertInstanceOf( WP_REST_Response::class, $result );
		return $result->get_data()['image'];
	}

	/**
	 * @dataProvider og_image_values
	 * @test
	 */
	public function it_normalizes_the_og_image_url( string $og_image, string $expected ): void {
		$this->assertSame( $expected, $this->preview_image( $og_image ) );
	}

	public function og_image_values(): array {
		return array(
			'absolute https'         => array( 'https://cdn.example.com/a.png', 'https://cdn.example.com/a.png' ),
			'path-relative'          => array( 'img/a.png', 'https://example.com/blog/post/img/a.png' ),
			'parent-relative'        => array( '../a.png', 'https://example.com/blog/a.png' ),
			'root-relative'          => array( '/a.png', 'https://example.com/a.png' ),
			'protocol-relative'      => array( '//cdn.example.com/a.png', 'https://cdn.example.com/a.png' ),
			'entity-encoded query'   => array( 'https://example.com/a.png?w=1&amp;h=2', 'https://example.com/a.png?w=1&h=2' ),
			'javascript scheme'      => array( 'javascript:alert(1)', '' ),
			'mixed-case javascript'  => array( ' JaVaScRiPt:alert(1)', '' ),
			'data URI'               => array( 'data:image/svg+xml;base64,PHN2Zz4=', '' ),
			'ftp scheme'             => array( 'ftp://example.com/a.png', '' ),
			'empty'                  => array( '', '' ),
		);
	}

	/** @test */
	public function it_resolves_a_relative_og_image_against_the_redirected_page_url(): void {
		$image = $this->preview_image(
			'a.png',
			array(
				'https://example.com/old' => array(
					'code'    => 301,
					'body'    => '',
					'headers' => array( 'location' => 'https://example.com/new/page' ),
				),
			),
			'https://example.com/old',
			'https://example.com/new/page'
		);

		$this->assertSame( 'https://example.com/new/a.png', $image );
	}

	// -------------------------------------------------------------------------
	// Head parsing (WP_HTML_Tag_Processor).
	// -------------------------------------------------------------------------

	/**
	 * Run get_preview() on a page with the given HTML and return the response data.
	 *
	 * @param string $html Page HTML.
	 * @return array
	 */
	private function preview_of( string $html ): array {
		$page = 'https://example.com/article';
		$this->stub_fetch(
			array(
				$page => array(
					'code' => 200,
					'body' => $html,
				),
			)
		);

		$result = $this->rest->get_preview( new WP_REST_Request( array( 'url' => $page ) ) );

		$this->assertInstanceOf( WP_REST_Response::class, $result );
		return $result->get_data();
	}

	/** @test */
	public function it_keeps_an_apostrophe_inside_a_double_quoted_meta_value(): void {
		$data = $this->preview_of(
			'<meta property="og:title" content="Don\'t Look Up">'
			. '<meta property="og:description" content="It\'s a comet. Don\'t panic.">'
		);

		$this->assertSame( "Don't Look Up", $data['title'] );
		$this->assertSame( "It's a comet. Don't panic.", $data['description'] );
	}

	/** @test */
	public function it_keeps_a_double_quote_inside_a_single_quoted_meta_value(): void {
		$data = $this->preview_of( "<meta content='The \"Best\" Film' property='og:title'>" );

		$this->assertSame( 'The "Best" Film', $data['title'] );
	}

	/** @test */
	public function it_decodes_entities_in_meta_values_and_the_title_element(): void {
		$data = $this->preview_of(
			'<title>Tom &amp; Jerry&#8217;s &quot;Day&quot;</title>'
			. '<meta name="description" content="Caf&eacute; &lt;open&gt; &#x1F600;">'
		);

		$this->assertSame( "Tom & Jerry\u{2019}s \"Day\"", $data['title'] );
		$this->assertSame( "Caf\u{00E9} <open> \u{1F600}", $data['description'] );
	}

	/** @test */
	public function it_reads_og_tags_written_with_name_instead_of_property(): void {
		$data = $this->preview_of(
			'<meta name="og:title" content="Named title">'
			. '<meta name="og:description" content="Named description">'
		);

		$this->assertSame( 'Named title', $data['title'] );
		$this->assertSame( 'Named description', $data['description'] );
	}

	/** @test */
	public function it_prefers_og_description_over_name_description_in_any_order(): void {
		$data = $this->preview_of(
			'<meta name="description" content="Plain">'
			. '<meta content="Open Graph" property="og:description">'
			. '<meta property="og:title" content="T">'
		);

		$this->assertSame( 'Open Graph', $data['description'] );
	}

	/** @test */
	public function it_falls_back_to_the_title_element_when_og_title_is_missing_or_empty(): void {
		$this->assertSame( 'Page title', $this->preview_of( '<title>Page title</title>' )['title'] );
		$this->assertSame(
			'Page title',
			$this->preview_of( '<meta property="og:title" content=""><title>Page title</title>' )['title']
		);
	}

	/** @test */
	public function it_ignores_meta_tags_after_the_body_starts(): void {
		$data = $this->preview_of(
			'<html><head><meta property="og:title" content="Head"></head>'
			. '<body><meta property="og:description" content="From the body"></body></html>'
		);

		$this->assertSame( 'Head', $data['title'] );
		$this->assertSame( '', $data['description'] );
	}

	/** @test */
	public function it_reads_og_image_dimensions_only_when_they_are_whole_numbers(): void {
		$data = $this->preview_of(
			'<meta property="og:title" content="T">'
			. '<meta property="og:image" content="https://example.com/a.png">'
			. '<meta property="og:image:width" content=" 1200 ">'
			. '<meta property="og:image:height" content="630">'
		);

		$this->assertSame( 1200, $data['imageWidth'] );
		$this->assertSame( 630, $data['imageHeight'] );
	}

	// -------------------------------------------------------------------------
	// Description truncation.
	// -------------------------------------------------------------------------

	/**
	 * @dataProvider long_descriptions
	 * @test
	 */
	public function it_truncates_a_long_description_by_characters_not_bytes( string $unit ): void {
		$data = $this->preview_of(
			'<meta property="og:title" content="T">'
			. '<meta property="og:description" content="' . str_repeat( $unit, 250 ) . '">'
		);

		$this->assertTrue( mb_check_encoding( $data['description'], 'UTF-8' ), 'Truncation produced invalid UTF-8.' );
		$this->assertSame( 198, mb_strlen( $data['description'], 'UTF-8' ) );
		$this->assertSame( str_repeat( $unit, 197 ) . "\u{2026}", $data['description'] );
	}

	public function long_descriptions(): array {
		return array(
			'ASCII'          => array( 'a' ),
			'Cyrillic (2 B)' => array( "\u{0416}" ),
			'CJK (3 B)'      => array( "\u{65E5}" ),
			'emoji (4 B)'    => array( "\u{1F600}" ),
		);
	}

	/** @test */
	public function it_keeps_a_200_character_multibyte_description_whole(): void {
		$description = str_repeat( "\u{65E5}", 200 );
		$data        = $this->preview_of(
			'<meta property="og:title" content="T">'
			. '<meta property="og:description" content="' . $description . '">'
		);

		$this->assertSame( $description, $data['description'] );
	}

	/** @test */
	public function it_drops_trailing_space_before_the_ellipsis(): void {
		$data = $this->preview_of(
			'<meta property="og:title" content="T">'
			. '<meta property="og:description" content="' . str_repeat( 'a', 196 ) . ' ' . str_repeat( 'b', 50 ) . '">'
		);

		$this->assertSame( str_repeat( 'a', 196 ) . "\u{2026}", $data['description'] );
	}

	/** @test */
	public function it_truncates_a_multibyte_tmdb_overview_by_characters(): void {
		if ( ! class_exists( 'Better_Bookmarks_Settings' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/class-better-bookmarks-settings.php';
		}
		Functions\when( 'get_option' )->justReturn( array( 'tmdb_api_key' => 'test-key' ) );
		Functions\when( 'add_query_arg' )->alias(
			static function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->returnArg( 1 );
		Functions\when( 'wp_remote_get' )->alias(
			static function ( $url ) {
				if ( false !== strpos( $url, '/find/' ) ) {
					return json_encode( array( 'movie_results' => array( array( 'id' => 42 ) ) ) );
				}
				return json_encode(
					array(
						'title'    => 'T',
						'overview' => str_repeat( "\u{0416}", 250 ),
					)
				);
			}
		);

		$result = $this->rest->get_preview( new WP_REST_Request( array( 'url' => 'https://www.imdb.com/title/tt0000001/' ) ) );
		$data   = $result->get_data();

		$this->assertTrue( mb_check_encoding( $data['description'], 'UTF-8' ) );
		$this->assertSame( str_repeat( "\u{0416}", 197 ) . "\u{2026}", $data['description'] );
	}

	// -------------------------------------------------------------------------
	// get_preview() outcomes pinned before the QUA-01 split.
	// -------------------------------------------------------------------------

	/** @test */
	public function it_returns_no_metadata_when_the_page_has_no_title(): void {
		$page = 'https://example.com/challenge';
		$this->stub_fetch( array( $page => array( 'code' => 200, 'body' => '<p>Checking your browser</p>' ) ) );

		$result = $this->rest->get_preview( new WP_REST_Request( array( 'url' => $page ) ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'no_metadata', $result->get_error_code() );
	}

	/** @test */
	public function it_returns_http_error_for_a_non_2xx_page(): void {
		$page = 'https://example.com/gone';
		$this->stub_fetch( array( $page => array( 'code' => 404, 'body' => '<title>Not found</title>' ) ) );

		$result = $this->rest->get_preview( new WP_REST_Request( array( 'url' => $page ) ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'http_error', $result->get_error_code() );
	}

	/** @test */
	public function it_keeps_the_meta_dimensions_when_the_image_probe_fails(): void {
		// No response is stubbed for the image URL, so the probe gets a WP_Error.
		$data = $this->preview_of(
			'<meta property="og:title" content="T">'
			. '<meta property="og:image" content="https://example.com/missing.png">'
			. '<meta property="og:image:width" content="800">'
		);

		$this->assertSame( 'https://example.com/missing.png', $data['image'] );
		$this->assertSame( 800, $data['imageWidth'] );
		$this->assertSame( 0, $data['imageHeight'] );
	}

	/** @test */
	public function it_reports_zero_dimensions_without_an_image(): void {
		$data = $this->preview_of(
			'<meta property="og:title" content="T">'
			. '<meta property="og:image:width" content="800">'
			. '<meta property="og:image:height" content="600">'
		);

		$this->assertSame( '', $data['image'] );
		$this->assertSame( 0, $data['imageWidth'] );
		$this->assertSame( 0, $data['imageHeight'] );
		$this->assertSame( 'example.com', $data['domain'] );
	}

	// -------------------------------------------------------------------------
	// fetch_from_tmdb() outcomes pinned before the QUA-02 split.
	// -------------------------------------------------------------------------

	/**
	 * Stub the TMDb API: $responses maps a URL substring to [ code, body ].
	 *
	 * @param array  $responses Responses keyed by a substring of the request URL.
	 * @param string $api_key   Configured key ('' for none).
	 * @return ArrayObject Requested URLs, in order.
	 */
	private function stub_tmdb( array $responses, string $api_key = 'test-key' ): ArrayObject {
		if ( ! class_exists( 'Better_Bookmarks_Settings' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/class-better-bookmarks-settings.php';
		}
		$requested = new ArrayObject();
		Functions\when( 'get_option' )->justReturn( array( 'tmdb_api_key' => $api_key ) );
		Functions\when( 'add_query_arg' )->alias(
			static function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			static function ( $response ) {
				return $response['code'];
			}
		);
		Functions\when( 'wp_remote_retrieve_body' )->alias(
			static function ( $response ) {
				return $response['body'];
			}
		);
		Functions\when( 'wp_remote_get' )->alias(
			static function ( $url ) use ( $responses, $requested ) {
				$requested[] = $url;
				foreach ( $responses as $needle => $response ) {
					if ( false !== strpos( $url, $needle ) ) {
						return array(
							'code' => $response[0],
							'body' => $response[1],
						);
					}
				}
				return array(
					'code' => 404,
					'body' => '',
				);
			}
		);
		return $requested;
	}

	/**
	 * Call the private fetch_from_tmdb().
	 *
	 * @return array|null
	 */
	private function tmdb_preview() {
		$method = new ReflectionMethod( Better_Bookmarks_Rest::class, 'fetch_from_tmdb' );
		$method->setAccessible( true );
		return $method->invoke( $this->rest, 'tt0000001', 'https://www.imdb.com/title/tt0000001/' );
	}

	/** @test */
	public function it_maps_a_tmdb_movie_with_a_poster(): void {
		$requested = $this->stub_tmdb(
			array(
				'/find/tt0000001' => array( 200, json_encode( array( 'movie_results' => array( array( 'id' => 42 ) ) ) ) ),
				'/movie/42'       => array( 200, json_encode( array( 'title' => 'Film', 'overview' => 'Plot', 'poster_path' => '/p.jpg' ) ) ),
			)
		);

		$this->assertSame(
			array(
				'url'         => 'https://www.imdb.com/title/tt0000001/',
				'title'       => 'Film',
				'description' => 'Plot',
				'image'       => 'https://image.tmdb.org/t/p/w500/p.jpg',
				'domain'      => 'imdb.com',
				'imageWidth'  => 500,
				'imageHeight' => 750,
			),
			$this->tmdb_preview()
		);
		$this->assertSame(
			array(
				'https://api.themoviedb.org/3/find/tt0000001?api_key=test-key&external_source=imdb_id',
				'https://api.themoviedb.org/3/movie/42?api_key=test-key',
			),
			$requested->getArrayCopy()
		);
	}

	/** @test */
	public function it_maps_a_tmdb_tv_show_by_name_without_a_poster(): void {
		$this->stub_tmdb(
			array(
				'/find/' => array( 200, json_encode( array( 'tv_results' => array( array( 'id' => 7 ) ) ) ) ),
				'/tv/7'  => array( 200, json_encode( array( 'name' => 'Show', 'title' => 'Ignored' ) ) ),
			)
		);

		$data = $this->tmdb_preview();

		$this->assertSame( 'Show', $data['title'] );
		$this->assertSame( '', $data['image'] );
		$this->assertSame( 0, $data['imageWidth'] );
		$this->assertSame( 0, $data['imageHeight'] );
	}

	/** @test */
	public function it_skips_tmdb_without_an_api_key(): void {
		$requested = $this->stub_tmdb( array(), '' );

		$this->assertNull( $this->tmdb_preview() );
		$this->assertCount( 0, $requested );
	}

	/** @test */
	public function it_returns_null_when_tmdb_finds_nothing(): void {
		$requested = $this->stub_tmdb(
			array( '/find/' => array( 200, json_encode( array( 'movie_results' => array(), 'tv_results' => array() ) ) ) )
		);

		$this->assertNull( $this->tmdb_preview() );
		$this->assertCount( 1, $requested );
	}

	/** @test */
	public function it_returns_null_when_a_tmdb_request_fails(): void {
		$this->stub_tmdb( array( '/find/' => array( 500, '' ) ) );
		$this->assertNull( $this->tmdb_preview() );

		$this->stub_tmdb(
			array(
				'/find/'    => array( 200, json_encode( array( 'movie_results' => array( array( 'id' => 42 ) ) ) ) ),
				'/movie/42' => array( 401, '' ),
			)
		);
		$this->assertNull( $this->tmdb_preview() );
	}
}
