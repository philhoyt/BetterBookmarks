import { renderHook, act, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import useLinkPreview from '../use-link-preview';

beforeEach( () => apiFetch.mockReset() );

describe( 'useLinkPreview', () => {
	it( 're-fetches on mount when a URL was saved without a title', async () => {
		apiFetch.mockResolvedValueOnce( {
			url: 'https://example.com/',
			title: 'Example',
			description: '',
			image: '',
			domain: 'example.com',
		} );
		const setAttributes = jest.fn();

		const { result } = renderHook( () =>
			useLinkPreview( {
				url: 'https://example.com',
				title: '',
				setAttributes,
			} )
		);

		await waitFor( () => expect( setAttributes ).toHaveBeenCalled() );
		expect( setAttributes ).toHaveBeenCalledWith(
			expect.objectContaining( {
				title: 'Example',
				imageWidth: 0,
				imageHeight: 0,
			} )
		);
		expect( result.current.inputUrl ).toBe( 'https://example.com/' );
		expect( result.current.loading ).toBe( false );
	} );

	it( 'does not fetch on mount when the card already has a title', () => {
		renderHook( () =>
			useLinkPreview( {
				url: 'https://example.com',
				title: 'Saved',
				setAttributes: jest.fn(),
			} )
		);

		expect( apiFetch ).not.toHaveBeenCalled();
	} );

	it( 'ignores a fetch for an empty URL', async () => {
		const { result } = renderHook( () =>
			useLinkPreview( { url: '', title: '', setAttributes: jest.fn() } )
		);

		await act( () => result.current.fetchPreview( '' ) );

		expect( apiFetch ).not.toHaveBeenCalled();
	} );

	it( 'falls back to a generic error message', async () => {
		apiFetch.mockRejectedValueOnce( {} );
		const { result } = renderHook( () =>
			useLinkPreview( { url: '', title: '', setAttributes: jest.fn() } )
		);

		await act( () => result.current.fetchPreview( 'https://x.example' ) );

		expect( result.current.error ).toBe( 'Could not fetch preview.' );
	} );

	it( 'fetches the typed URL on Enter only', async () => {
		apiFetch.mockResolvedValue( {
			url: 'https://example.com',
			title: 'T',
		} );
		const { result } = renderHook( () =>
			useLinkPreview( { url: '', title: '', setAttributes: jest.fn() } )
		);
		act( () => result.current.setInputUrl( 'https://example.com' ) );

		const preventDefault = jest.fn();
		await act( async () =>
			result.current.handleKeyDown( { key: 'a', preventDefault } )
		);
		expect( apiFetch ).not.toHaveBeenCalled();

		await act( async () =>
			result.current.handleKeyDown( { key: 'Enter', preventDefault } )
		);
		expect( preventDefault ).toHaveBeenCalledTimes( 1 );
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/better-bookmarks/v1/preview?url=https%3A%2F%2Fexample.com',
		} );
	} );
} );
