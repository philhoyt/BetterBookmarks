<?php
/**
 * Unit tests for Better_Bookmarks_Card_Styles and the link-card render.php.
 *
 * @package BetterBookmarks
 */

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class CardStylesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		if ( ! class_exists( 'Better_Bookmarks_Card_Styles' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/class-card-styles.php';
		}
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// Validators.
	// -------------------------------------------------------------------------

	/** @test */
	public function it_allows_only_contain_and_cover_for_object_fit(): void {
		$this->assertSame( 'contain', Better_Bookmarks_Card_Styles::object_fit( 'contain' ) );
		$this->assertSame( 'cover', Better_Bookmarks_Card_Styles::object_fit( 'cover' ) );
		$this->assertSame( 'cover', Better_Bookmarks_Card_Styles::object_fit( 'cover;position:fixed;inset:0;z-index:99999' ) );
		$this->assertSame( 'cover', Better_Bookmarks_Card_Styles::object_fit( 'fill' ) );
		$this->assertSame( 'cover', Better_Bookmarks_Card_Styles::object_fit( array( 'contain' ) ) );
	}

	/**
	 * @dataProvider aspect_ratios
	 * @test
	 */
	public function it_validates_aspect_ratios( $value, string $expected ): void {
		$this->assertSame( $expected, Better_Bookmarks_Card_Styles::aspect_ratio( $value ) );
	}

	public function aspect_ratios(): array {
		return array(
			'ratio with spaces'       => array( '16 / 9', '16 / 9' ),
			'ratio without spaces'    => array( '4/3', '4/3' ),
			'decimal ratio'           => array( '1.91 / 1', '1.91 / 1' ),
			'single number (square)'  => array( '1', '1' ),
			'auto'                    => array( 'auto', 'auto' ),
			'empty'                   => array( '', '' ),
			'extra declaration'       => array( '1;background:url(https://t.example/x)', '' ),
			'trailing declaration'    => array( '16 / 9; position: fixed', '' ),
			'negative'                => array( '-1 / 2', '' ),
			'expression'              => array( 'calc(1/2)', '' ),
			'non-string'              => array( 16, '' ),
		);
	}

	/**
	 * @dataProvider max_widths
	 * @test
	 */
	public function it_validates_max_widths( $value, string $expected ): void {
		$this->assertSame( $expected, Better_Bookmarks_Card_Styles::max_width( $value ) );
	}

	public function max_widths(): array {
		return array(
			'px'                => array( '320px', '320px' ),
			'decimal em'        => array( '20.5em', '20.5em' ),
			'rem'               => array( '20rem', '20rem' ),
			'percent'           => array( '100%', '100%' ),
			'no unit'           => array( '320', '' ),
			'other unit'        => array( '50vw', '' ),
			'empty'             => array( '', '' ),
			'extra declaration' => array( '320px;position:fixed;inset:0', '' ),
			'url'               => array( 'url(https://t.example/x)', '' ),
			'negative'          => array( '-10px', '' ),
			'non-string'        => array( 320, '' ),
		);
	}

	// -------------------------------------------------------------------------
	// render.php output.
	// -------------------------------------------------------------------------

	/**
	 * Render the block with the given attributes and return its HTML.
	 *
	 * @param array $attributes Block attributes.
	 */
	private function render( array $attributes ): string {
		Functions\when( 'esc_attr' )->alias(
			static function ( $text ) {
				return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
			}
		);
		Functions\when( 'esc_html' )->alias(
			static function ( $text ) {
				return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
			}
		);
		Functions\when( 'esc_url' )->alias(
			static function ( $url ) {
				return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
			}
		);
		Functions\when( 'get_block_wrapper_attributes' )->alias(
			static function ( $extra ) {
				$html = '';
				foreach ( $extra as $name => $value ) {
					$html .= $name . '="' . $value . '" ';
				}
				return trim( $html );
			}
		);

		ob_start();
		require dirname( __DIR__, 2 ) . '/src/blocks/link-card/render.php';
		return (string) ob_get_clean();
	}

	/**
	 * Attributes for a compact-stacked card with an image.
	 *
	 * @param array $overrides Attribute overrides.
	 */
	private function card( array $overrides ): array {
		return $overrides + array(
			'url'       => 'https://example.com/',
			'title'     => 'Hello',
			'image'     => 'https://example.com/a.png',
			'className' => 'is-style-compact-stacked',
		);
	}

	/** @test */
	public function it_renders_nothing_without_a_url(): void {
		$this->assertSame( '', trim( $this->render( array() ) ) );
	}

	/** @test */
	public function it_renders_valid_style_values(): void {
		$html = $this->render(
			$this->card(
				array(
					'imageObjectFit'   => 'contain',
					'imageAspectRatio' => '4 / 3',
					'cardMaxWidth'     => '25rem',
				)
			)
		);

		$this->assertStringContainsString( 'style="max-width:25rem"', $html );
		$this->assertStringContainsString( 'style="aspect-ratio:4 / 3"', $html );
		$this->assertStringContainsString( 'style="object-fit:contain"', $html );
	}

	/** @test */
	public function it_drops_invalid_style_values(): void {
		$html = $this->render(
			$this->card(
				array(
					'imageObjectFit'   => 'cover;position:fixed;inset:0;z-index:99999',
					'imageAspectRatio' => '1;background:url(https://t.example/x)',
					'cardMaxWidth'     => '320px;position:fixed',
					'imageWidth'       => 1200,
					'imageHeight'      => 630,
				)
			)
		);

		$this->assertStringNotContainsString( 'position', $html );
		$this->assertStringNotContainsString( 'background', $html );
		$this->assertStringNotContainsString( 'z-index', $html );
		$this->assertStringNotContainsString( 'max-width', $html );
		$this->assertStringContainsString( 'style="object-fit:cover"', $html );
		// An invalid ratio falls back to the image's own dimensions.
		$this->assertStringContainsString( 'style="aspect-ratio:1200 / 630"', $html );
	}
}
