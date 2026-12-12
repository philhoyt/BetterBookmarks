<?php
/**
 * Unit tests for Better_Bookmarks_Url_Guard.
 *
 * DNS is never queried: every guard gets a stub resolver.
 *
 * @package BetterBookmarks
 */

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class UrlGuardTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		if ( ! class_exists( 'Better_Bookmarks_Url_Guard' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/class-url-guard.php';
		}

		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'wp_http_validate_url' )->returnArg( 1 );
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'is_wp_error' )->alias(
			static function ( $thing ) {
				return $thing instanceof WP_Error;
			}
		);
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
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Guard whose resolver answers from a fixed host → addresses map.
	 *
	 * @param array $dns Addresses keyed by host name.
	 */
	private function guard( array $dns ): Better_Bookmarks_Url_Guard {
		return new Better_Bookmarks_Url_Guard(
			static function ( $host ) use ( $dns ) {
				return $dns[ $host ] ?? array();
			}
		);
	}

	// -------------------------------------------------------------------------
	// is_public_ip()
	// -------------------------------------------------------------------------

	/**
	 * @dataProvider blocked_addresses
	 * @test
	 */
	public function it_rejects_non_public_addresses( string $ip ): void {
		$this->assertFalse( Better_Bookmarks_Url_Guard::is_public_ip( $ip ) );
	}

	public function blocked_addresses(): array {
		return array(
			'IPv4 private 10/8'          => array( '10.0.0.1' ),
			'IPv4 private 172.16/12'     => array( '172.20.1.1' ),
			'IPv4 private 192.168/16'    => array( '192.168.1.1' ),
			'IPv4 loopback'              => array( '127.0.0.1' ),
			'IPv4 link-local metadata'   => array( '169.254.169.254' ),
			'IPv4 CGNAT'                 => array( '100.100.100.200' ),
			'IPv4 this-network'          => array( '0.0.0.0' ),
			'IPv4 multicast'             => array( '224.0.0.1' ),
			'IPv4 broadcast'             => array( '255.255.255.255' ),
			'IPv6 loopback'              => array( '::1' ),
			'IPv6 unspecified'           => array( '::' ),
			'IPv6 unique local'          => array( 'fd00::1' ),
			'IPv6 AWS metadata'          => array( 'fd00:ec2::254' ),
			'IPv6 link-local'            => array( 'fe80::1' ),
			'IPv6 site-local'            => array( 'fec0::1' ),
			'IPv6 multicast'             => array( 'ff02::1' ),
			'IPv6 documentation'         => array( '2001:db8::1' ),
			'IPv6 NAT64'                 => array( '64:ff9b::a00:1' ),
			'IPv6 6to4'                  => array( '2002:a00:1::1' ),
			'IPv6 Teredo'                => array( '2001::1' ),
			'IPv4-mapped loopback'       => array( '::ffff:127.0.0.1' ),
			'IPv4-mapped private (hex)'  => array( '::ffff:a00:1' ),
			'IPv4-mapped metadata'       => array( '::ffff:169.254.169.254' ),
			'IPv4-compatible (obsolete)' => array( '::10.0.0.1' ),
			'not an address'             => array( 'example.com' ),
			'IPv6 with zone id'          => array( 'fe80::1%eth0' ),
		);
	}

	/**
	 * @dataProvider public_addresses
	 * @test
	 */
	public function it_accepts_public_addresses( string $ip ): void {
		$this->assertTrue( Better_Bookmarks_Url_Guard::is_public_ip( $ip ) );
	}

	public function public_addresses(): array {
		return array(
			'IPv4'                => array( '93.184.216.34' ),
			'IPv6'                => array( '2606:2800:220:1:248:1893:25c8:1946' ),
			'IPv4-mapped public'  => array( '::ffff:93.184.216.34' ),
			'IPv4 next to 172.16' => array( '172.32.0.1' ),
		);
	}

	// -------------------------------------------------------------------------
	// is_safe_url()
	// -------------------------------------------------------------------------

	/** @test */
	public function it_rejects_non_http_schemes(): void {
		$guard = $this->guard( array() );

		$this->assertFalse( $guard->is_safe_url( 'ftp://example.com/file.jpg' ) );
		$this->assertFalse( $guard->is_safe_url( 'javascript:alert(1)' ) );
		$this->assertFalse( $guard->is_safe_url( 'file:///etc/passwd' ) );
	}

	/** @test */
	public function it_rejects_urls_that_fail_wp_http_validate_url(): void {
		Functions\when( 'wp_http_validate_url' )->justReturn( false );
		$guard = $this->guard( array( 'example.com' => array( '93.184.216.34' ) ) );

		$this->assertFalse( $guard->is_safe_url( 'https://example.com/' ) );
	}

	/** @test */
	public function it_rejects_private_ip_literals(): void {
		$guard = $this->guard( array() );

		$this->assertFalse( $guard->is_safe_url( 'http://10.0.0.1/img.jpg' ) );
		$this->assertFalse( $guard->is_safe_url( 'http://169.254.169.254/latest/meta-data/' ) );
		$this->assertFalse( $guard->is_safe_url( 'http://[::1]/' ) );
		$this->assertFalse( $guard->is_safe_url( 'http://[::ffff:127.0.0.1]/' ) );
		$this->assertFalse( $guard->is_safe_url( 'http://[fd00:ec2::254]/' ) );
	}

	/** @test */
	public function it_accepts_a_host_whose_records_are_all_public(): void {
		$guard = $this->guard(
			array( 'example.com' => array( '93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946' ) )
		);

		$this->assertTrue( $guard->is_safe_url( 'https://example.com/page' ) );
		$this->assertTrue( $guard->is_safe_url( 'http://93.184.216.34/page' ) );
	}

	/** @test */
	public function it_rejects_a_host_with_a_private_aaaa_record(): void {
		$guard = $this->guard( array( 'sneaky.example' => array( '93.184.216.34', 'fd00::1' ) ) );

		$this->assertFalse( $guard->is_safe_url( 'https://sneaky.example/' ) );
	}

	/** @test */
	public function it_rejects_a_host_when_any_of_several_a_records_is_private(): void {
		$guard = $this->guard( array( 'multi.example' => array( '93.184.216.34', '10.0.0.5', '93.184.216.35' ) ) );

		$this->assertFalse( $guard->is_safe_url( 'https://multi.example/' ) );
	}

	/** @test */
	public function it_rejects_a_host_with_only_an_ipv6_loopback_record(): void {
		$guard = $this->guard( array( 'v6only.example' => array( '::1' ) ) );

		$this->assertFalse( $guard->is_safe_url( 'https://v6only.example/' ) );
	}

	/** @test */
	public function it_rejects_a_host_that_does_not_resolve(): void {
		$guard = $this->guard( array() );

		$this->assertFalse( $guard->is_safe_url( 'https://nxdomain.example/' ) );
	}

	// -------------------------------------------------------------------------
	// safe_get() — redirects and pinning.
	// -------------------------------------------------------------------------

	/**
	 * Stub wp_safe_remote_get() with canned responses and record each call.
	 *
	 * @param array $responses Responses keyed by URL.
	 * @param array $calls     Receives [ url, args ] per request.
	 */
	private function stub_requests( array $responses, array &$calls ): void {
		Functions\when( 'wp_safe_remote_get' )->alias(
			static function ( $url, $args ) use ( $responses, &$calls ) {
				$calls[] = array( $url, $args );
				return $responses[ $url ] ?? new WP_Error( 'http_request_failed' );
			}
		);
	}

	/** @test */
	public function it_disables_core_redirects_and_follows_safe_hops_itself(): void {
		$calls = array();
		$this->stub_requests(
			array(
				'https://example.com/a'     => array(
					'code'    => 301,
					'headers' => array( 'location' => '/b' ),
				),
				'https://example.com/b'     => array(
					'code'    => 302,
					'headers' => array( 'location' => 'https://cdn.example.net/c' ),
				),
				'https://cdn.example.net/c' => array(
					'code'    => 200,
					'headers' => array(),
				),
			),
			$calls
		);
		$guard = $this->guard(
			array(
				'example.com'     => array( '93.184.216.34' ),
				'cdn.example.net' => array( '93.184.216.40' ),
			)
		);

		$response = $guard->safe_get( 'https://example.com/a', array( 'redirection' => 5 ) );

		$this->assertSame( 200, $response['code'] );
		$this->assertSame( 'https://cdn.example.net/c', $guard->get_effective_url() );
		$this->assertCount( 3, $calls );
		foreach ( $calls as $call ) {
			$this->assertSame( 0, $call[1]['redirection'] );
		}
	}

	/** @test */
	public function it_refuses_a_redirect_to_a_host_with_a_private_record(): void {
		$calls = array();
		$this->stub_requests(
			array(
				'https://example.com/a' => array(
					'code'    => 302,
					'headers' => array( 'location' => 'http://internal.example/admin' ),
				),
			),
			$calls
		);
		$guard = $this->guard(
			array(
				'example.com'      => array( '93.184.216.34' ),
				'internal.example' => array( '93.184.216.35', 'fe80::1' ),
			)
		);

		$response = $guard->safe_get( 'https://example.com/a' );

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'unsafe_url', $response->get_error_code() );
		$this->assertCount( 1, $calls, 'The private hop must never be requested.' );
	}

	/** @test */
	public function it_refuses_a_redirect_to_a_metadata_ip_literal(): void {
		$calls = array();
		$this->stub_requests(
			array(
				'https://example.com/a' => array(
					'code'    => 307,
					'headers' => array( 'location' => 'http://169.254.169.254/latest/meta-data/' ),
				),
			),
			$calls
		);

		$response = $this->guard( array( 'example.com' => array( '93.184.216.34' ) ) )->safe_get( 'https://example.com/a' );

		$this->assertSame( 'unsafe_url', $response->get_error_code() );
		$this->assertCount( 1, $calls );
	}

	/** @test */
	public function it_gives_up_after_too_many_redirects(): void {
		$calls = array();
		$this->stub_requests(
			array(
				'https://example.com/loop' => array(
					'code'    => 302,
					'headers' => array( 'location' => '/loop' ),
				),
			),
			$calls
		);

		$response = $this->guard( array( 'example.com' => array( '93.184.216.34' ) ) )->safe_get( 'https://example.com/loop' );

		$this->assertSame( 'too_many_redirects', $response->get_error_code() );
		$this->assertCount( Better_Bookmarks_Url_Guard::MAX_REDIRECTS + 1, $calls );
	}

	/** @test */
	public function it_pins_curl_to_the_checked_address_only_during_the_request(): void {
		$pinned_during_request = null;
		Functions\when( 'wp_safe_remote_get' )->alias(
			static function () use ( &$pinned_during_request ) {
				$pinned_during_request = has_action( 'http_api_curl' );
				return array(
					'code'    => 200,
					'headers' => array(),
				);
			}
		);

		$this->guard( array( 'example.com' => array( '93.184.216.34' ) ) )->safe_get( 'https://example.com/a' );

		$this->assertTrue( $pinned_during_request );
		$this->assertFalse( has_action( 'http_api_curl' ) );
	}

	/** @test */
	public function it_builds_curl_resolve_entries(): void {
		$this->assertSame(
			'example.com:443:93.184.216.34',
			Better_Bookmarks_Url_Guard::curl_resolve_entry( 'https://example.com/a', array( '2606:2800:220:1::1', '93.184.216.34' ) )
		);
		$this->assertSame(
			'example.com:8080:[2606:2800:220:1::1]',
			Better_Bookmarks_Url_Guard::curl_resolve_entry( 'http://example.com:8080/a', array( '2606:2800:220:1::1' ) )
		);
		$this->assertSame( '', Better_Bookmarks_Url_Guard::curl_resolve_entry( 'http://93.184.216.34/', array() ) );
	}
}
