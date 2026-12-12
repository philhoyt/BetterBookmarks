<?php
/**
 * PHPUnit bootstrap — loads Brain\Monkey stubs so WP functions are available
 * without a full WordPress install.
 */

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// Define the ABSPATH guard used by every plugin file.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}

// The REST class puts the version in its user agent.
if ( ! defined( 'BETTER_BOOKMARKS_VERSION' ) ) {
	define( 'BETTER_BOOKMARKS_VERSION', '0.0.0-test' );
}

require_once __DIR__ . '/stubs.php';

/*
 * get_preview() parses pages with core's WP_HTML_Tag_Processor, which a
 * Brain\Monkey suite does not load. Point WP_CORE_DIR at any WordPress 6.5+
 * install (the directory holding wp-includes/) to load the HTML API from it.
 * Without it, the tests that parse HTML are skipped (see RestTest::setUp()).
 */
$better_bookmarks_wp_includes = rtrim( (string) getenv( 'WP_CORE_DIR' ), '/' ) . '/wp-includes';
if ( ! class_exists( 'WP_HTML_Tag_Processor' ) && is_readable( $better_bookmarks_wp_includes . '/html-api/class-wp-html-tag-processor.php' ) ) {
	$better_bookmarks_html_api = array(
		'class-wp-token-map.php',
		'html-api/html5-named-character-references.php',
		'html-api/class-wp-html-attribute-token.php',
		'html-api/class-wp-html-span.php',
		'html-api/class-wp-html-text-replacement.php',
		'html-api/class-wp-html-decoder.php',
		'html-api/class-wp-html-tag-processor.php',
	);
	foreach ( $better_bookmarks_html_api as $better_bookmarks_file ) {
		if ( is_readable( $better_bookmarks_wp_includes . '/' . $better_bookmarks_file ) ) {
			require_once $better_bookmarks_wp_includes . '/' . $better_bookmarks_file;
		}
	}
}
