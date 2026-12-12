import { useBlockProps } from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import useLinkPreview from './use-link-preview';
import LinkSettings from './link-settings';
import LayoutSettings from './layout-settings';
import ImageSettings from './image-settings';
import UrlPlaceholder from './url-placeholder';
import CardPreview from './card-preview';

/**
 * Link Card block editor component.
 *
 * Allows pasting a URL to fetch and preview Open Graph metadata,
 * and renders the card preview in the editor.
 *
 * @param {Object}                  props
 * @param {Object}                  props.attributes    Block attributes.
 * @param {(attrs: Object) => void} props.setAttributes Block attribute setter.
 * @param {string}                  props.clientId      Block client ID.
 */
export default function Edit( { attributes, setAttributes, clientId } ) {
	const { url, title, image, cardMaxWidth } = attributes;
	const blockClassName = useSelect(
		( select ) =>
			select( 'core/block-editor' ).getBlockAttributes( clientId )
				?.className ?? '',
		[ clientId ]
	);
	const isCompactStacked = blockClassName.includes(
		'is-style-compact-stacked'
	);
	const isFixedAspectRatioStyle =
		blockClassName.includes( 'is-style-compact' ) || isCompactStacked;
	const preview = useLinkPreview( { url, title, setAttributes } );

	const blockProps = useBlockProps( {
		className: 'bb-link-card',
		style: isCompactStacked ? { maxWidth: cardMaxWidth } : undefined,
	} );

	const hasCard = url && title;

	return (
		<div { ...blockProps }>
			<LinkSettings preview={ preview } />
			{ isCompactStacked && (
				<LayoutSettings
					cardMaxWidth={ cardMaxWidth }
					setAttributes={ setAttributes }
				/>
			) }
			{ image && (
				<ImageSettings
					imageAspectRatio={ attributes.imageAspectRatio }
					imageObjectFit={ attributes.imageObjectFit }
					showAspectRatio={ ! isFixedAspectRatioStyle }
					setAttributes={ setAttributes }
				/>
			) }
			{ ! hasCard && <UrlPlaceholder preview={ preview } /> }
			{ hasCard && <CardPreview attributes={ attributes } /> }
		</div>
	);
}
