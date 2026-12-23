/* global vulocartLocalizer */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { showToast } from '../../lib/rest-errors';
import { TYPE_PROFILES, lockedSubtypeModule, type TypeProfile } from './typeProfiles';
import UpgradeToPro from '../../components/Popup/UpgradeToPro';
import Popup from '../../components/Popup/Popup';
import { PopupComponent } from '@zyra/components';
import './type-chooser.scss';

interface StoreType {
	type: string;
	enabled: boolean;
	/** Every type but Physical needs VuloCart Pro. */
	pro_only?: boolean;
	/** Set when the type only works with a vulocart-pro module. */
	pro: { module: string; label: string } | null;
	/** The module the type needs is not built yet, so nothing can turn it on. */
	coming_soon?: boolean;
}

const COMING_SOON = () => __( 'Coming soon', 'vulocart' );

/** A few words per type for the tiles, where the editor's full sentence would wrap. */
const SHORT_HINTS: Record< string, string > = {
	physical: __( 'Something you ship or hand over', 'vulocart' ),
	digital: __( 'A file or link they download', 'vulocart' ),
	'physical-variable': __( 'Sizes or colours', 'vulocart' ),
	subscription: __( 'Billed every month', 'vulocart' ),
	course: __( 'Lessons to work through', 'vulocart' ),
	service: __( 'Work you do', 'vulocart' ),
	membership: __( 'Members-only access', 'vulocart' ),
	booking: __( 'A slot, seat or ticket', 'vulocart' ),
	rental: __( 'Used, then returned', 'vulocart' ),
	bundle: __( 'Products sold together', 'vulocart' ),
	donation: __( 'Any amount', 'vulocart' ),
	gift_card: __( 'A balance to spend', 'vulocart' ),
};

/** The chooser's own glyphs where the editor's would read oddly at this size. */
const ICONS: Record< string, string > = { physical: 'delivery' };

/** What people sell as each of the two everyday types, so the choice is obvious. */
const EXAMPLES: Record< string, string > = {
	physical: __( 'e.g. candles, T-shirts, books', 'vulocart' ),
	digital: __( 'e.g. eBooks, music, templates', 'vulocart' ),
};

/** Why a type cannot be picked right now, or null when it can. */
/** Only a type switched off in Product Types can be enabled from there. */
interface ChooserCard {
	key: string;
	/** The kind the card starts with; the type's first kind when omitted. */
	kind?: string;
	profile: TypeProfile;
	/** Why the type cannot be picked here (not enabled, needs Pro), or null. */
	off: string | null;
	/** The module the card needs that is switched off, offered as a one-click switch. */
	needs: { module: string; name: string } | null;
}


const canEnable = ( reason: string ) => reason === __( 'Turned off for this store', 'vulocart' );

/** Why a product type cannot be chosen (for example its module is off), or null when it can. */
const reasonOff = ( row: StoreType | undefined ): string | null => {
	if ( ! row ) {
		return null;
	}

	if ( row.pro_only && ! vulocartLocalizer.is_data_populated ) {
		return __( 'Needs VuloCart Pro', 'vulocart' );
	}

	if ( row.coming_soon ) {
		return COMING_SOON();
	}

	if ( ! row.enabled ) {
		return __( 'Turned off for this store', 'vulocart' );
	}

	if ( row.pro && ! vulocartLocalizer.is_data_populated ) {
		return __( 'Needs VuloCart Pro', 'vulocart' );
	}

	if ( row.pro && ! vulocartLocalizer.active_modules.includes( row.pro.module ) ) {
		return sprintf(
			/* translators: %s: module name, e.g. Subscriptions. */
			__( 'Turn on %s first', 'vulocart' ),
			row.pro.label
		);
	}

	return null;
};

/**
 * The first screen of "Add Product": what are you selling? A card for each type that can be started now; picking one
 * opens the editor with that type (and its first kind, or the kind chip clicked) already chosen. Types that cannot be
 * started yet are listed below as small tiles, grouped by what unlocks them (a module, Product Types, VuloCart Pro),
 * each group with its one way forward - so they stay visible without crowding out the real choices.
 */
export function TypeChooser( { onChoose }: { onChoose: ( type: string, subtype?: string ) => void } ) {
	const [ rows, setRows ] = useState< StoreType[] | null >( null );
	const [ skipNext, setSkipNext ] = useState( false );

	useEffect( () => {
		axios
			.get< StoreType[] >( getApiLink( vulocartLocalizer, 'product-types' ), { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } } )
			.then( ( response ) => setRows( response.data ) )
			// If the list cannot be read, offer every type rather than none.
			.catch( () => setRows( [] ) );
	}, [] );

	// "Don't show this again" saves straight away, like the other settings; it can be turned back on in Settings → General.
	const rememberChoice = ( stop: boolean ) => {
		setSkipNext( stop );

		axios
			.post( getApiLink( vulocartLocalizer, 'settings' ), { ask_product_type: stop ? [] : [ 'ask_product_type' ] }, { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } } )
			.then( () =>
				showToast(
					'success',
					stop
						? __( 'Got it - new products will open straight on the product page. You can turn this back on in Settings → General.', 'vulocart' )
						: __( 'This step will show again when you add a product.', 'vulocart' )
				)
			)
			.catch( () => setSkipNext( ! stop ) );
	};

	const profiles = TYPE_PROFILES.filter( ( profile ) => 'license' !== profile.value );
	const all: ChooserCard[] = [];

	profiles.forEach( ( profile ) => {
		const row = rows?.find( ( item ) => item.type === profile.value );
		// A licensed store whose type only waits on a Pro module gets a one-click switch instead of a reason.
		const moduleOff =
			!! row?.pro && ! row.coming_soon && row.enabled && !! vulocartLocalizer.is_data_populated && ! vulocartLocalizer.active_modules.includes( row.pro.module );
		const off = moduleOff ? null : reasonOff( row );

		all.push( { key: profile.value, profile, off, needs: moduleOff && row?.pro ? { module: row.pro.module, name: row.pro.label } : null } );

		// A physical product with options gets its own card, so "Variable product" is a first-class choice. It is
		// a Physical product of kind Variable, so it follows Physical's availability and Product Variants'.
		if ( 'physical' === profile.value ) {
			const variable = profile.subtypes.find( ( kind ) => 'variable' === kind.value );

			if ( variable ) {
				const needs = lockedSubtypeModule( 'physical', 'variable', vulocartLocalizer.active_modules );

				all.push( {
					key: 'physical-variable',
					kind: 'variable',
					profile: {
						...profile,
						icon: 'variable',
						label: __( 'Variable product', 'vulocart' ),
						hint: __( 'One product in several options, like size or colour, each with its own price and stock.', 'vulocart' ),
						subtypes: [],
					},
					off,
					// Product Variants is part of VuloCart, so while it is off the card offers to turn it on.
					needs: off ? null : needs,
				} );
			}
		}
	} );

	const isOff = ( card: ChooserCard ) => !! card.off || !! card.needs;
	const available = all.filter( ( card ) => ! isOff( card ) );
	const unavailable = all.filter( isOff );

	// The Variable product card switches Product Variants on in place, as the editor's module hints do.
	const [ activating, setActivating ] = useState< string | null >( null );
	const activate = ( module: string ) => {
		setActivating( module );

		axios
			.post( `${ vulocartLocalizer.apiUrl }/${ vulocartLocalizer.restUrl }/modules`, { id: module, action: 'activate' }, { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } } )
			.then( () => window.location.reload() )
			.catch( () => {
				setActivating( null );
				showToast( 'error', __( 'Could not turn the module on. Try again from Modules.', 'vulocart' ) );
			} );
	};

	// Unavailable types are grouped by what it takes to use them, so each group needs only one way forward.
	const needsPro = unavailable.filter( ( card ) => card.off === __( 'Needs VuloCart Pro', 'vulocart' ) );
	const turnedOff = unavailable.filter( ( card ) => card.off && canEnable( card.off ) );
	const comingSoon = unavailable.filter( ( card ) => card.off === COMING_SOON() );
	const needsModule = unavailable.filter( ( card ) => ! needsPro.includes( card ) && ! turnedOff.includes( card ) && ! comingSoon.includes( card ) );

	// The Pro type whose popup is open (what Pro adds, with the buy button).
	const [ proType, setProType ] = useState< TypeProfile | null >( null );

	const tile = ( { key, profile, off, needs }: ChooserCard, action?: ReactNode ) => {
		const isPro = needsPro.some( ( card ) => card.key === key );
		const body = (
			<>
				<span className="vc-type-tile-icon" aria-hidden="true">
					<i className={ `adminfont-${ profile.icon }` } />
				</span>
				{ ( isPro || off ) && ! needs && <i className="adminfont-lock vc-type-tile-lock" aria-hidden="true" /> }
				<strong>{ profile.label }</strong>
				<small>
					{ needs
						? sprintf( /* translators: %s: module name, e.g. Product Variants. */ __( 'Needs %s', 'vulocart' ), needs.name )
						: SHORT_HINTS[ key ] ?? profile.hint }
				</small>
				{ action }
				{ ! action && off && ! isPro && needsModule.some( ( card ) => card.key === key ) && <small className="vc-type-tile-why">{ off }</small> }
			</>
		);

		return (
			<li key={ key }>
				{ isPro ? (
					<button
						type="button"
						className="vc-type-tile"
						aria-label={ sprintf( /* translators: 1: product type, 2: what it is. */ __( '%1$s is in VuloCart Pro. %2$s', 'vulocart' ), profile.label, profile.hint ) }
						onClick={ () => setProType( profile ) }
					>
						{ body }
						<span className="vc-type-tip" role="tooltip">
							<b>{ sprintf( /* translators: %s: product type. */ __( '%s is in Pro.', 'vulocart' ), profile.label ) }</b> { profile.hint } <em>{ __( 'See plans →', 'vulocart' ) }</em>
						</span>
					</button>
				) : (
					<div className="vc-type-tile is-static" title={ profile.hint }>
						{ body }
					</div>
				) }
			</li>
		);
	};

	return (
		<div className="vulocart-product-edit-page vc-chooser-page">
			<section className="vc-chooser" aria-labelledby="vc-chooser-title">
				<header className="vc-chooser-head">
					<div>
						<h1 id="vc-chooser-title">{ __( 'What are you selling?', 'vulocart' ) }</h1>
						<p>{ __( 'Pick the closest match. You can change it later from the editor.', 'vulocart' ) }</p>
					</div>
					<a className="vc-chooser-close" href="admin.php?page=products" aria-label={ __( 'Back to products', 'vulocart' ) }>
						<i className="adminfont-close" aria-hidden="true" />
					</a>
				</header>

				{ /* Types that can be started now: one big tile each; the kind (Simple, Pre-order…) is picked in the editor. */ }
				<ul className={ `vc-type-big${ available.length > 2 ? ' is-many' : '' }` }>
					{ available.map( ( { key, kind: startKind, profile } ) => (
						<li key={ key }>
							<button type="button" className="vc-type-card" onClick={ () => onChoose( profile.value, startKind ) }>
								<span className="vc-type-card-icon" aria-hidden="true">
									<i className={ `adminfont-${ ICONS[ key ] ?? profile.icon }` } />
								</span>
								<span className="vc-type-card-text">
									<strong>
										{ profile.label }
										{ 'physical' === key && <span className="vc-type-badge">{ __( 'Most common', 'vulocart' ) }</span> }
									</strong>
									<span>{ SHORT_HINTS[ key ] ?? profile.hint }</span>
									{ EXAMPLES[ key ] && <small>{ EXAMPLES[ key ] }</small> }
								</span>
								<span className="vc-type-card-go" aria-hidden="true">
									<i className="adminfont-arrow-right" />
								</span>
							</button>
						</li>
					) ) }
				</ul>

				{ needsPro.length > 0 && (
					<div className="vc-type-group">
						<h2>
							{ __( 'More product types', 'vulocart' ) }
							<span className="vc-type-pro">{ __( 'Pro', 'vulocart' ) }</span>
							<UpgradeToPro className="vc-type-group-link" label={ __( "See what's in Pro", 'vulocart' ) } />
						</h2>
						<ul className="vc-type-tiles">{ needsPro.map( ( card ) => tile( card ) ) }</ul>
					</div>
				) }

				{ needsModule.length > 0 && (
					<div className="vc-type-group">
						<h2>{ __( 'Needs a module', 'vulocart' ) }</h2>
						<ul className="vc-type-tiles">
							{ needsModule.map( ( card ) =>
								tile(
									card,
									card.needs ? (
										<button type="button" className="vc-type-enable" disabled={ null !== activating } onClick={ () => activate( card.needs!.module ) }>
											{ activating === card.needs.module
												? __( 'Turning on…', 'vulocart' )
												: __( 'Turn on', 'vulocart' ) }
										</button>
									) : undefined
								)
							) }
						</ul>
					</div>
				) }

				{ comingSoon.length > 0 && (
					<div className="vc-type-group">
						<h2>{ __( 'Coming soon', 'vulocart' ) }</h2>
						<ul className="vc-type-tiles">{ comingSoon.map( ( card ) => tile( card ) ) }</ul>
					</div>
				) }

				{ turnedOff.length > 0 && (
					<div className="vc-type-group">
						<h2>
							{ __( 'Turned off for this store', 'vulocart' ) }
							<a className="vc-type-group-link" href="admin.php?page=products&view=product-types">
								{ __( 'Manage product types', 'vulocart' ) }
							</a>
						</h2>
						<ul className="vc-type-tiles">{ turnedOff.map( ( card ) => tile( card ) ) }</ul>
					</div>
				) }

				<footer className="vc-chooser-foot">
					<label>
						<input type="checkbox" checked={ skipNext } onChange={ ( event ) => rememberChoice( event.target.checked ) } />
						{ __( 'Remember my choice and skip this step', 'vulocart' ) }
					</label>
				</footer>
			</section>

			{ proType && (
				<PopupComponent position="lightbox" open onClose={ () => setProType( null ) } width={ 46 } height="auto">
					<Popup feature={ { title: proType.label, description: proType.hint, icon: proType.icon } } />
				</PopupComponent>
			) }
		</div>
	);
}
