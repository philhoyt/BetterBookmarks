<?php
/**
 * Validation for link-card attributes that end up inside a style attribute.
 *
 * @package BetterBookmarks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Better_Bookmarks_Card_Styles
 *
 * The esc_attr() function keeps a value inside the attribute but not its CSS
 * declaration, so "cover;position:fixed" would add a declaration. Each
 * method returns the value only when it matches the expected shape.
 */
class Better_Bookmarks_Card_Styles {

	/**
	 * Allowed object-fit values, matching the editor's Image fit control.
	 */
	const OBJECT_FITS = array( 'contain', 'cover' );

	/**
	 * Fallback object-fit, matching the block.json default.
	 */
	const DEFAULT_OBJECT_FIT = 'cover';

	/**
	 * "auto", a number, or "number / number".
	 */
	const ASPECT_RATIO_PATTERN = '#^(auto|\d+(\.\d+)?(\s*/\s*\d+(\.\d+)?)?)$#';

	/**
	 * A non-negative number with one of the units the editor offers.
	 */
	const MAX_WIDTH_PATTERN = '/^\d+(\.\d+)?(px|em|rem|%)$/';

	/**
	 * Allowed object-fit value, or the default.
	 *
	 * @param mixed $value Attribute value.
	 * @return string
	 */
	public static function object_fit( $value ): string {
		return is_string( $value ) && in_array( $value, self::OBJECT_FITS, true ) ? $value : self::DEFAULT_OBJECT_FIT;
	}

	/**
	 * Valid aspect ratio, or an empty string.
	 *
	 * @param mixed $value Attribute value.
	 * @return string
	 */
	public static function aspect_ratio( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );
		return preg_match( self::ASPECT_RATIO_PATTERN, $value ) ? $value : '';
	}

	/**
	 * Valid max-width length, or an empty string.
	 *
	 * @param mixed $value Attribute value.
	 * @return string
	 */
	public static function max_width( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );
		return preg_match( self::MAX_WIDTH_PATTERN, $value ) ? $value : '';
	}
}
