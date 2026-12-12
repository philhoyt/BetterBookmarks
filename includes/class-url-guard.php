<?php
/**
 * SSRF guard for outbound requests made on behalf of editors.
 *
 * @package BetterBookmarks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Better_Bookmarks_Url_Guard
 *
 * Resolves every A and AAAA record of a host, refuses the URL when any of
 * them is private, reserved, loopback or link-local, follows redirects one
 * hop at a time so each hop gets the same check, and pins cURL to the
 * address that was checked so the name is not resolved a second time.
 */
class Better_Bookmarks_Url_Guard {

	/**
	 * Redirect hops followed before giving up.
	 */
	const MAX_REDIRECTS = 5;

	/**
	 * Ranges that must never be fetched (CIDR notation, IPv4 and IPv6).
	 *
	 * IPv4-mapped IPv6 addresses (::ffff:0:0/96) are unwrapped and checked
	 * against the IPv4 ranges instead of being listed here.
	 */
	const BLOCKED_RANGES = array(
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.88.99.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
		'::/96',
		'64:ff9b::/96',
		'64:ff9b:1::/48',
		'100::/64',
		'2001::/23',
		'2001:db8::/32',
		'2002::/16',
		'3fff::/20',
		'fc00::/7',
		'fe80::/10',
		'fec0::/10',
		'ff00::/8',
	);

	/**
	 * Returns every IP address a host name resolves to.
	 *
	 * @var callable
	 */
	private $resolver;

	/**
	 * URL of the last hop safe_get() requested.
	 *
	 * @var string
	 */
	private $effective_url = '';

	/**
	 * Constructor.
	 *
	 * @param callable|null $resolver Takes a host name and returns an array of
	 *                                IP strings. Defaults to resolve_host().
	 */
	public function __construct( ?callable $resolver = null ) {
		$this->resolver = $resolver ? $resolver : array( self::class, 'resolve_host' );
	}

	/**
	 * Resolve all A and AAAA records of a host.
	 *
	 * Combines the system resolver (which reads the hosts file) with a DNS
	 * query for both record types.
	 *
	 * @param string $host Host name.
	 * @return string[]
	 */
	public static function resolve_host( string $host ): array {
		$ips = gethostbynamel( $host );
		$ips = is_array( $ips ) ? $ips : array();

		// dns_get_record() emits a warning when the lookup fails; failure is handled below.
		$records = @dns_get_record( $host, DNS_A | DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $records ) ) {
			foreach ( $records as $record ) {
				if ( isset( $record['ip'] ) ) {
					$ips[] = $record['ip'];
				}
				if ( isset( $record['ipv6'] ) ) {
					$ips[] = $record['ipv6'];
				}
			}
		}

		return array_values( array_unique( $ips ) );
	}

	/**
	 * Whether an IP address is publicly routable.
	 *
	 * @param string $ip IPv4 or IPv6 address.
	 * @return bool
	 */
	public static function is_public_ip( string $ip ): bool {
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		$packed = inet_pton( $ip );
		if ( false === $packed ) {
			return false;
		}

		// IPv4-mapped IPv6 (::ffff:a.b.c.d) reaches the embedded IPv4 address.
		if ( 16 === strlen( $packed ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
			return self::is_public_ip( (string) inet_ntop( substr( $packed, 12 ) ) );
		}

		foreach ( self::BLOCKED_RANGES as $range ) {
			if ( self::in_range( $packed, $range ) ) {
				return false;
			}
		}

		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Whether a URL is safe to fetch (public http/https only).
	 *
	 * @param string $url The URL to validate.
	 * @return bool
	 */
	public function is_safe_url( string $url ): bool {
		return null !== $this->check_url( $url );
	}

	/**
	 * Fetch a URL with wp_safe_remote_get(), validating every redirect hop.
	 *
	 * @param string $url  URL to fetch.
	 * @param array  $args Arguments for wp_safe_remote_get(); 'redirection' is forced to 0.
	 * @return array|WP_Error Response array, or WP_Error when a hop is refused or fails.
	 */
	public function safe_get( string $url, array $args = array() ) {
		$args['redirection'] = 0;

		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$ips = $this->check_url( $url );
			if ( null === $ips ) {
				return new WP_Error( 'unsafe_url', __( 'The URL points to a private or reserved address.', 'better-bookmarks' ) );
			}

			$this->effective_url = $url;
			$response            = $this->pinned_get( $url, $args, $ips );
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$location = $this->redirect_location( $response );
			if ( '' === $location ) {
				return $response;
			}

			$url = WP_Http::make_absolute_url( $location, $url );
		}

		return new WP_Error( 'too_many_redirects', __( 'The URL redirected too many times.', 'better-bookmarks' ) );
	}

	/**
	 * URL of the last hop safe_get() requested, after redirects.
	 *
	 * @return string
	 */
	public function get_effective_url(): string {
		return $this->effective_url;
	}

	/**
	 * Validate a URL and return the addresses its host resolves to.
	 *
	 * @param string $url The URL to validate.
	 * @return string[]|null Checked addresses (empty for an IP-literal host), or null when unsafe.
	 */
	private function check_url( string $url ): ?array {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return null;
		}

		if ( ! wp_http_validate_url( $url ) ) {
			return null;
		}

		$host = trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' );
		if ( '' === $host ) {
			return null;
		}

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return self::is_public_ip( $host ) ? array() : null;
		}

		$ips = call_user_func( $this->resolver, $host );
		if ( ! is_array( $ips ) || empty( $ips ) ) {
			return null;
		}

		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( (string) $ip ) ) {
				return null;
			}
		}

		return array_values( $ips );
	}

	/**
	 * Run one request with cURL pinned to an address that passed the check.
	 *
	 * Without the pin, cURL resolves the name again and a DNS-rebinding host
	 * could answer with a private address the second time.
	 *
	 * @param string   $url  URL to fetch.
	 * @param array    $args Request arguments.
	 * @param string[] $ips  Checked addresses for the URL's host.
	 * @return array|WP_Error
	 */
	private function pinned_get( string $url, array $args, array $ips ) {
		$pin = self::curl_resolve_entry( $url, $ips );
		if ( '' === $pin ) {
			return wp_safe_remote_get( $url, $args );
		}

		$pin_address = static function ( $handle ) use ( $pin ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- pinning WP_Http's own cURL handle.
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $pin ) );
		};

		add_action( 'http_api_curl', $pin_address );
		$response = wp_safe_remote_get( $url, $args );
		remove_action( 'http_api_curl', $pin_address );

		return $response;
	}

	/**
	 * Build a CURLOPT_RESOLVE entry ("host:port:address") for a URL.
	 *
	 * Prefers an IPv4 address; IPv6 addresses are bracketed.
	 *
	 * @param string   $url URL being fetched.
	 * @param string[] $ips Checked addresses for the URL's host.
	 * @return string Empty when there is nothing to pin.
	 */
	public static function curl_resolve_entry( string $url, array $ips ): string {
		if ( empty( $ips ) ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		$host  = $parts['host'] ?? '';
		$port  = $parts['port'] ?? ( 'https' === strtolower( $parts['scheme'] ?? '' ) ? 443 : 80 );

		$ipv4 = array_values( array_filter( $ips, 'Better_Bookmarks_Url_Guard::is_ipv4' ) );
		$ip   = $ipv4 ? $ipv4[0] : '[' . reset( $ips ) . ']';

		return $host . ':' . $port . ':' . $ip;
	}

	/**
	 * Whether a string is an IPv4 address.
	 *
	 * @param string $ip Candidate address.
	 * @return bool
	 */
	public static function is_ipv4( string $ip ): bool {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 );
	}

	/**
	 * Location header of a 3xx response, or an empty string.
	 *
	 * @param array $response HTTP response.
	 * @return string
	 */
	private function redirect_location( $response ): string {
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 300 || $code >= 400 ) {
			return '';
		}

		$location = wp_remote_retrieve_header( $response, 'location' );
		if ( is_array( $location ) ) {
			$location = end( $location );
		}

		return is_string( $location ) ? trim( $location ) : '';
	}

	/**
	 * Whether a packed address falls inside a CIDR range of the same family.
	 *
	 * @param string $packed Address from inet_pton().
	 * @param string $range  CIDR range.
	 * @return bool
	 */
	private static function in_range( string $packed, string $range ): bool {
		list( $subnet, $bits ) = explode( '/', $range );
		$packed_subnet         = inet_pton( $subnet );
		if ( false === $packed_subnet || strlen( $packed_subnet ) !== strlen( $packed ) ) {
			return false;
		}

		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $packed, 0, $bytes ) !== substr( $packed_subnet, 0, $bytes ) ) {
			return false;
		}

		$remainder = $bits % 8;
		if ( 0 === $remainder ) {
			return true;
		}

		$mask = ( 0xFF << ( 8 - $remainder ) ) & 0xFF;
		return ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $packed_subnet[ $bytes ] ) & $mask );
	}
}
