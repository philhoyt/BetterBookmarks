import { InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Sidebar panel with the URL field and the Fetch Preview button.
 *
 * @param {Object} props
 * @param {Object} props.preview State and handlers from useLinkPreview().
 */
export default function LinkSettings( { preview } ) {
	const {
		inputUrl,
		setInputUrl,
		loading,
		error,
		fetchPreview,
		handleKeyDown,
	} = preview;

	return (
		<InspectorControls>
			<PanelBody title={ __( 'Link', 'better-bookmarks' ) }>
				<TextControl
					label={ __( 'URL', 'better-bookmarks' ) }
					value={ inputUrl }
					onChange={ setInputUrl }
					onKeyDown={ handleKeyDown }
					placeholder="https://"
					type="url"
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
				<Button
					variant="secondary"
					onClick={ () => fetchPreview( inputUrl ) }
					disabled={ loading || ! inputUrl }
					accessibleWhenDisabled
					isBusy={ loading }
				>
					{ __( 'Fetch Preview', 'better-bookmarks' ) }
				</Button>
				{ error && <p className="bb-editor-error">{ error }</p> }
			</PanelBody>
		</InspectorControls>
	);
}
