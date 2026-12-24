import { __, sprintf } from '@wordpress/i18n';
import type { MediaItem } from './ImagePicker';
import { Swatch } from './Swatch';
import { activeOptions, combos, effectivePrice, isAvailable, isOnSale, keyOf, money, priceRange, type Combo, type Variant } from './variantsModel';
import { setState, shapeStyle, useVariantsState } from './variantsStore';

export interface PreviewContext {
	images: MediaItem[];
	currency: string;
}

/** Everything the three preview parts need, from the shared store and the product gallery. */
function usePreview( { images, currency }: PreviewContext ) {
	const s = useVariantsState();
	const urls = new Map< number, string >( Object.entries( s.imageUrls ).map( ( [ id, url ] ) => [ Number( id ), url ] ) );
	images.forEach( ( image ) => urls.set( image.id, image.url ) );
	const urlOf = ( id: number | null ) => ( null === id ? null : urls.get( id ) ?? null );

	const options = activeOptions( s.options );
	const all = combos( s.options );
	const variantOf = ( combo: Combo ): Variant => s.variants[ keyOf( combo ) ];
	const enabled = all.filter( ( combo ) => variantOf( combo )?.enabled );
	const pick = Object.fromEntries( Object.entries( s.pick ).filter( ( [ optionId, valueId ] ) => options.some( ( o ) => o.id === optionId && o.values.some( ( v ) => v.id === valueId ) ) ) );
	const compatible = ( combo: Combo ) => combo.every( ( part ) => ! pick[ part.o.id ] || pick[ part.o.id ] === part.v.id );
	const pool = enabled.filter( compatible );
	const complete = options.length > 0 && options.every( ( o ) => pick[ o.id ] );
	const matchCombo = complete ? all.find( compatible ) ?? null : null;
	const match = matchCombo ? variantOf( matchCombo ) : null;

	// Main image: clicked thumbnail, matched variant, chosen image swatch, a variant in the selection, featured.
	let image: number | null = null;

	if ( null !== s.pickImage && urlOf( s.pickImage ) ) {
		image = s.pickImage;
	} else if ( match?.imageId ) {
		image = match.imageId;
	} else {
		for ( const o of options ) {
			const value = 'image' === o.showAs && pick[ o.id ] ? o.values.find( ( v ) => v.id === pick[ o.id ] ) : null;

			if ( value?.imageId ) {
				image = value.imageId;
				break;
			}
		}

		if ( null === image && Object.keys( pick ).length ) {
			image = pool.map( variantOf ).find( ( v ) => v.imageId )?.imageId ?? null;
		}

		if ( null === image ) {
			image = images[ 0 ]?.id ?? null;
		}
	}

	const onSale = match ? match.enabled && isOnSale( match ) : pool.some( ( combo ) => isOnSale( variantOf( combo ) ) );
	const discount = match && match.enabled && isOnSale( match ) ? Math.round( ( 1 - Number( match.salePrice ) / Number( match.price ) ) * 100 ) : 0;

	return { s, urlOf, options, enabled, pick, pool, complete, match, matchCombo, image, onSale, discount, currency, images };
}

/** The main picture. */
export function PreviewMedia( props: PreviewContext ) {
	const { urlOf, image } = usePreview( props );
	const url = urlOf( image );

	return url ? (
		<img src={ url } alt="" />
	) : (
		<div className="vulocart-preview-placeholder" aria-hidden="true">
			<i className="adminfont-image" />
		</div>
	);
}

/** −N% when the matched variant is on sale, "Sale" when part of the range is. */
export function PreviewBadge( props: PreviewContext ) {
	const { discount, onSale } = usePreview( props );

	if ( discount > 0 ) {
		return <span className="vulocart-preview-discount">−{ discount }%</span>;
	}

	return onSale ? <span className="vulocart-preview-discount">{ __( 'Sale', 'vulocart' ) }</span> : null;
}

/** Price, the option picker, the note, stock and the button - as the storefront will show them. */
export function PreviewBody( props: PreviewContext ) {
	const { s, urlOf, options, enabled, pick, pool, complete, match, matchCombo, currency, images } = usePreview( props );

	const choose = ( optionId: string, valueId: string ) =>
		setState( ( current ) => {
			const next = { ...current.pick };

			if ( next[ optionId ] === valueId || '' === valueId ) {
				delete next[ optionId ];
			} else {
				next[ optionId ] = valueId;
			}

			return { pick: next, pickImage: null };
		} );

	let price = <span className="none">{ __( 'No price yet', 'vulocart' ) }</span>;
	let stock = '';
	let stockClass = '';
	let canBuy = false;

	if ( match ) {
		if ( ! match.enabled ) {
			price = <span className="none">{ __( 'This combination is unavailable', 'vulocart' ) }</span>;
			stock = __( 'Unavailable', 'vulocart' );
			stockClass = 'no';
		} else {
			if ( '' !== match.price ) {
				price = isOnSale( match ) ? (
					<>
						{ money( match.salePrice, currency ) }
						<s>{ money( match.price, currency ) }</s>
					</>
				) : (
					<>{ money( match.price, currency ) }</>
				);
			}

			const left = Number( match.stock );

			if ( '' === match.stock ) {
				stock = __( 'In stock', 'vulocart' );
				stockClass = 'ok';
			} else if ( 0 === left ) {
				stock = __( 'Out of stock', 'vulocart' );
				stockClass = 'no';
			} else if ( left <= 5 ) {
				/* translators: %d: units left. */
				stock = sprintf( __( 'Only %d left', 'vulocart' ), left );
				stockClass = 'mid';
			} else {
				/* translators: %d: units in stock. */
				stock = sprintf( __( '%d in stock', 'vulocart' ), left );
				stockClass = 'ok';
			}

			canBuy = '' !== match.price && '0' !== match.stock;
		}
	} else {
		const range = priceRange( pool.map( ( combo ) => s.variants[ keyOf( combo ) ] ).filter( ( v ) => '' !== v.price ).map( effectivePrice ), currency );

		if ( range ) {
			price = <>{ range }</>;
		}
	}

	const cta = options.length && ! complete ? __( 'Select options', 'vulocart' ) : canBuy ? __( 'Add to cart', 'vulocart' ) : 'no' === stockClass ? __( 'Sold out', 'vulocart' ) : __( 'Add to cart', 'vulocart' );

	return (
		<div className="vx vx-preview" style={ shapeStyle( s.swatchShape ) }>
			{ images.length > 1 && (
				<div className="pv-thumbs">
					{ images.slice( 0, 5 ).map( ( image ) => (
						<button key={ image.id } type="button" className={ image.id === s.pickImage ? 'on' : '' } aria-label={ __( 'Show this image', 'vulocart' ) } onClick={ () => setState( { pickImage: image.id } ) }>
							<img src={ image.url } alt="" />
						</button>
					) ) }
				</div>
			) }
			<div className="pv-price">{ price }</div>
			{ options.map( ( o ) => {
				const chosen = o.values.find( ( v ) => v.id === pick[ o.id ] );

				if ( 'dropdown' === o.showAs ) {
					return (
						<div className="pv-opt" key={ o.id }>
							<div className="pv-ol">{ o.name }</div>
							<select className="pv-sel" aria-label={ o.name } value={ chosen?.id ?? '' } onChange={ ( event ) => choose( o.id, event.target.value ) }>
								<option value="">{ sprintf( /* translators: %s: option name. */ __( 'Choose %s', 'vulocart' ), o.name.toLowerCase() ) }</option>
								{ o.values.map( ( v ) => {
									const available = isAvailable( enabled, o, v, pick );

									return (
										<option key={ v.id } value={ v.id } disabled={ ! available }>
											{ v.label }
											{ available ? '' : __( ' – unavailable', 'vulocart' ) }
										</option>
									);
								} ) }
							</select>
						</div>
					);
				}

				return (
					<div className="pv-opt" key={ o.id }>
						<div className="pv-ol">
							{ o.name }: <b>{ chosen ? chosen.label : __( 'Choose', 'vulocart' ) }</b>
						</div>
						<div className="pv-sws">
							{ o.values.map( ( v ) => {
								const on = chosen?.id === v.id;
								const available = isAvailable( enabled, o, v, pick );

								return 'button' === o.showAs ? (
									<button key={ v.id } type="button" className={ `pv-btn${ on ? ' on' : '' }${ available ? '' : ' na' }` } aria-pressed={ on } onClick={ () => choose( o.id, v.id ) }>
										{ v.label }
									</button>
								) : (
									<button key={ v.id } type="button" className={ `pv-sw${ on ? ' on' : '' }${ available ? '' : ' na' }` } title={ v.label } aria-label={ v.label } aria-pressed={ on } onClick={ () => choose( o.id, v.id ) }>
										<Swatch option={ o } value={ v } url={ urlOf( v.imageId ) } size="lg" />
									</button>
								);
							} ) }
						</div>
					</div>
				);
			} ) }
			{ match?.enabled && match.note && (
				<div className="hint" style={ { margin: '-4px 0 10px' } }>
					{ match.note }
				</div>
			) }
			{ stock && (
				<div className={ `pv-stock ${ stockClass }` }>
					● { stock }
					{ match?.sku && <span className="faint"> · { sprintf( /* translators: %s: SKU. */ __( 'SKU %s', 'vulocart' ), match.sku ) }</span> }
				</div>
			) }
			{ options.length > 0 && (
				<button type="button" className="btn primary pv-cta" disabled={ ! canBuy } data-variant={ matchCombo ? keyOf( matchCombo ) : '' }>
					{ cta }
				</button>
			) }
		</div>
	);
}
