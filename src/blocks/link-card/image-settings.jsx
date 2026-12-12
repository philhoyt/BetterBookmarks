import { InspectorControls, useSettings } from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Options for the aspect ratio select: "Original", then the theme's ratios.
 *
 * @param {Array<{name: string, ratio: string}>|undefined} aspectRatios Theme dimensions.aspectRatios setting.
 * @return {Array<{label: string, value: string}>} SelectControl options; "auto" is left out.
 */
export function getAspectRatioOptions( aspectRatios ) {
	return [
		{ label: __( 'Original', 'better-bookmarks' ), value: '' },
		...( aspectRatios ?? [] )
			.filter( ( r ) => r.ratio !== 'auto' )
			.map( ( r ) => ( { label: r.name, value: r.ratio } ) ),
	];
}

/**
 * Styles-tab panel with the image aspect ratio and fit, shown when the card has an image.
 *
 * @param {Object}                  props
 * @param {string}                  props.imageAspectRatio Selected ratio, '' for the image's own.
 * @param {string}                  props.imageObjectFit   'contain' or 'cover'.
 * @param {boolean}                 props.showAspectRatio  False for styles that fix the ratio.
 * @param {(attrs: Object) => void} props.setAttributes    Block attribute setter.
 */
export default function ImageSettings( {
	imageAspectRatio,
	imageObjectFit,
	showAspectRatio,
	setAttributes,
} ) {
	const [ aspectRatios ] = useSettings( 'dimensions.aspectRatios' );

	return (
		<InspectorControls group="styles">
			<PanelBody title={ __( 'Image', 'better-bookmarks' ) }>
				{ showAspectRatio && (
					<SelectControl
						label={ __( 'Aspect ratio', 'better-bookmarks' ) }
						value={ imageAspectRatio }
						__next40pxDefaultSize
						options={ getAspectRatioOptions( aspectRatios ) }
						onChange={ ( val ) =>
							setAttributes( { imageAspectRatio: val } )
						}
					/>
				) }
				<SelectControl
					label={ __( 'Image fit', 'better-bookmarks' ) }
					value={ imageObjectFit }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					options={ [
						{
							label: __( 'Contain', 'better-bookmarks' ),
							value: 'contain',
						},
						{
							label: __( 'Cover', 'better-bookmarks' ),
							value: 'cover',
						},
					] }
					onChange={ ( val ) =>
						setAttributes( { imageObjectFit: val } )
					}
				/>
			</PanelBody>
		</InspectorControls>
	);
}
