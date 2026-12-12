/**
 * Ratio used when neither a chosen ratio nor the image's size is known:
 * the 1200×630 Open Graph recommendation.
 */
const DEFAULT_IMAGE_ASPECT_RATIO = '1.91 / 1';

/**
 * CSS aspect-ratio for the card image.
 *
 * @param {string} imageAspectRatio Ratio chosen in the sidebar, '' for none.
 * @param {number} imageWidth       Image width in px, 0 when unknown.
 * @param {number} imageHeight      Image height in px, 0 when unknown.
 * @return {string} The chosen ratio, else the image's own, else 1.91 / 1.
 */
export function getImageAspectRatio(
	imageAspectRatio,
	imageWidth,
	imageHeight
) {
	if ( imageAspectRatio ) {
		return imageAspectRatio;
	}
	return imageWidth && imageHeight
		? `${ imageWidth } / ${ imageHeight }`
		: DEFAULT_IMAGE_ASPECT_RATIO;
}

/**
 * Editor rendering of a fetched card; mirrors the markup render.php prints.
 *
 * @param {Object} props
 * @param {Object} props.attributes Block attributes.
 */
export default function CardPreview( { attributes } ) {
	const {
		title,
		description,
		image,
		domain,
		imageWidth,
		imageHeight,
		imageAspectRatio,
		imageObjectFit,
	} = attributes;

	return (
		<div className="bb-link-card__link">
			{ image && (
				<div
					className="bb-link-card__image-wrap"
					style={ {
						aspectRatio: getImageAspectRatio(
							imageAspectRatio,
							imageWidth,
							imageHeight
						),
					} }
				>
					<img
						className="bb-link-card__image"
						src={ image }
						alt=""
						style={ { objectFit: imageObjectFit } }
					/>
				</div>
			) }
			<div className="bb-link-card__body">
				{ domain && (
					<span className="bb-link-card__domain">{ domain }</span>
				) }
				{ title && (
					<strong className="bb-link-card__title">{ title }</strong>
				) }
				{ description && (
					<p className="bb-link-card__description">{ description }</p>
				) }
			</div>
		</div>
	);
}
