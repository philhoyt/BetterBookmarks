import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';

/**
 * Fetch state for the Link Card: the URL being typed, the request in
 * flight, and the last error. A successful fetch writes the preview into
 * the block attributes.
 *
 * @param {Object}                  props
 * @param {string}                  props.url           Saved URL attribute.
 * @param {string}                  props.title         Saved title attribute.
 * @param {(attrs: Object) => void} props.setAttributes Block attribute setter.
 * @return {{inputUrl: string, setInputUrl: (value: string) => void, loading: boolean, error: ?string, fetchPreview: (fetchUrl: string) => Promise<void>, handleKeyDown: (event: KeyboardEvent) => void}} Fetch state and handlers.
 */
export default function useLinkPreview( { url, title, setAttributes } ) {
	const [ inputUrl, setInputUrl ] = useState( url );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( null );

	async function fetchPreview( fetchUrl ) {
		if ( ! fetchUrl ) {
			return;
		}
		setLoading( true );
		setError( null );
		speak( __( 'Fetching preview…', 'better-bookmarks' ) );
		try {
			const data = await apiFetch( {
				path: `/better-bookmarks/v1/preview?url=${ encodeURIComponent(
					fetchUrl
				) }`,
			} );
			setAttributes( {
				url: data.url,
				title: data.title,
				description: data.description,
				image: data.image,
				domain: data.domain,
				imageWidth: data.imageWidth ?? 0,
				imageHeight: data.imageHeight ?? 0,
			} );
			setInputUrl( data.url );
			speak( __( 'Preview loaded.', 'better-bookmarks' ) );
		} catch ( err ) {
			const message =
				err.message ??
				__( 'Could not fetch preview.', 'better-bookmarks' );
			setError( message );
			speak( message, 'assertive' );
		} finally {
			setLoading( false );
		}
	}

	// Run once on mount: if a URL was saved without metadata (e.g. after a
	// block duplicate or an interrupted fetch), re-fetch automatically.
	// Empty deps is intentional — re-running on every url/title change would
	// trigger fetches while the user is still typing.
	useEffect( () => {
		if ( url && ! title ) {
			fetchPreview( url );
		}
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	function handleKeyDown( event ) {
		if ( event.key === 'Enter' ) {
			event.preventDefault();
			fetchPreview( inputUrl );
		}
	}

	return {
		inputUrl,
		setInputUrl,
		loading,
		error,
		fetchPreview,
		handleKeyDown,
	};
}
