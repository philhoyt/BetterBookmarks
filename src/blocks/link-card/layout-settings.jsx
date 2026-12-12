import { InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis -- still experimental per https://developer.wordpress.org/block-editor/reference-guides/components/unit-control/
	__experimentalUnitControl as UnitControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const MAX_WIDTH_UNITS = [
	{ value: 'px', label: 'px', default: 320 },
	{ value: 'em', label: 'em', default: 20 },
	{ value: 'rem', label: 'rem', default: 20 },
	{ value: '%', label: '%', default: 100 },
];

/**
 * Styles-tab panel with the card max width, shown for the Compact Stacked style.
 *
 * @param {Object}                  props
 * @param {string}                  props.cardMaxWidth  Current max width with unit.
 * @param {(attrs: Object) => void} props.setAttributes Block attribute setter.
 */
export default function LayoutSettings( { cardMaxWidth, setAttributes } ) {
	return (
		<InspectorControls group="styles">
			<PanelBody title={ __( 'Layout', 'better-bookmarks' ) }>
				<UnitControl
					label={ __( 'Max width', 'better-bookmarks' ) }
					value={ cardMaxWidth }
					units={ MAX_WIDTH_UNITS }
					onChange={ ( val ) =>
						setAttributes( { cardMaxWidth: val } )
					}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</PanelBody>
		</InspectorControls>
	);
}
