import { render, screen } from '@testing-library/react';
import CardPreview, { getImageAspectRatio } from '../card-preview';
import { getAspectRatioOptions } from '../image-settings';

describe( 'getImageAspectRatio', () => {
	it( 'prefers the ratio chosen in the sidebar', () => {
		expect( getImageAspectRatio( '16/9', 1200, 630 ) ).toBe( '16/9' );
	} );

	it( 'falls back to the image size when no ratio is chosen', () => {
		expect( getImageAspectRatio( '', 1200, 630 ) ).toBe( '1200 / 630' );
	} );

	it( 'falls back to 1.91 / 1 when the size is unknown or partial', () => {
		expect( getImageAspectRatio( '', 0, 0 ) ).toBe( '1.91 / 1' );
		expect( getImageAspectRatio( '', 1200, 0 ) ).toBe( '1.91 / 1' );
	} );
} );

describe( 'getAspectRatioOptions', () => {
	it( 'starts with Original and drops the auto ratio', () => {
		expect(
			getAspectRatioOptions( [
				{ name: 'Original', ratio: 'auto' },
				{ name: 'Square', ratio: '1' },
				{ name: 'Wide', ratio: '16/9' },
			] )
		).toEqual( [
			{ label: 'Original', value: '' },
			{ label: 'Square', value: '1' },
			{ label: 'Wide', value: '16/9' },
		] );
	} );

	it( 'returns only Original when the theme sets no ratios', () => {
		expect( getAspectRatioOptions( undefined ) ).toEqual( [
			{ label: 'Original', value: '' },
		] );
	} );
} );

describe( 'CardPreview', () => {
	it( 'leaves out the image wrapper and empty fields', () => {
		render(
			<CardPreview
				attributes={ {
					title: 'Only a title',
					imageObjectFit: 'cover',
				} }
			/>
		);

		expect( screen.getByText( 'Only a title' ) ).toBeInTheDocument();
		expect(
			document.querySelector( '.bb-link-card__image-wrap' )
		).toBeNull();
		expect( document.querySelector( '.bb-link-card__domain' ) ).toBeNull();
	} );

	it( 'sizes the image wrapper from the image dimensions', () => {
		render(
			<CardPreview
				attributes={ {
					title: 'T',
					image: 'https://example.com/a.png',
					imageWidth: 1200,
					imageHeight: 630,
					imageObjectFit: 'contain',
				} }
			/>
		);

		expect(
			document.querySelector( '.bb-link-card__image-wrap' ).style
				.aspectRatio
		).toBe( '1200 / 630' );
		expect(
			document.querySelector( '.bb-link-card__image' ).style.objectFit
		).toBe( 'contain' );
	} );
} );
