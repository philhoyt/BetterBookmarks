import { Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Canvas placeholder shown until a card is fetched: a URL input that fetches on Enter.
 *
 * @param {Object} props
 * @param {Object} props.preview State and handlers from useLinkPreview().
 */
export default function UrlPlaceholder( { preview } ) {
	const { inputUrl, setInputUrl, loading, error, handleKeyDown } = preview;

	return (
		<div className="bb-link-card-editor__placeholder">
			<input
				type="url"
				className="bb-link-card-editor__url-input"
				aria-label={ __( 'Link URL', 'better-bookmarks' ) }
				value={ inputUrl }
				onChange={ ( e ) => setInputUrl( e.target.value ) }
				onKeyDown={ handleKeyDown }
				placeholder={ __(
					'Paste a URL and press Enter…',
					'better-bookmarks'
				) }
			/>
			{ loading && <Spinner /> }
			{ error && <p className="bb-editor-error">{ error }</p> }
		</div>
	);
}
