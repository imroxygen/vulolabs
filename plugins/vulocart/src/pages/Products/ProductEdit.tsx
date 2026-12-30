/* global vulocartLocalizer */
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { formatWpDate, formatWpDateTime } from '../../services/formatWpDate';
import { PriceList } from './PriceList';
import { ContentBlock, FaqEditor, SeoFields, SpecsEditor, TranslationsEditor } from './ContentFields';
import type { FaqRow, SpecRow, Translation } from './ContentFields';
import { TermPicker } from './TermPicker';
import type { TermOption } from './TermPicker';
import { defaultPrice, getPriceTypes, newPriceId, toEditablePrices, toPayloadPrice, priceProblem } from './prices';
import type { EditablePrice } from './prices';
import type { ReactNode } from 'react';
import axios from 'axios';
import TaxFields from './TaxFields';
import { getApiLink } from '@zyra/core';
import { showErrorToast, showToast, errorMessageOf } from '../../services/rest-errors';
import { CardComponent, FormGroupWrapperComponent, FormGroupComponent, SaveStatusComponent } from '@zyra/components';
import { TextInput, TextAreaInput, SelectInput, ButtonInput, MultiCheckboxInput, FileInput } from '@zyra/inputs';
import { EmbedCodeSection } from './EmbedCodeSection';
import { CollapsibleCard } from './CollapsibleCard';
import { HeaderPicker } from './HeaderPicker';
import { ProModuleHint } from './ProModuleHint';
import { TypeChooser } from './TypeChooser';
import { BookingDetailsSample } from './BookingDetails';
import { DownloadFileField } from './DownloadFileField';
import { TYPE_PROFILES, cardsFor, fieldsFor, lockedSubtypeModule, profileFor, subtypeFor, type TypeDetailField } from './typeProfiles';
import './products-page.scss';
import './product-edit-v2.scss';
import { CURRENCIES } from '../../services/currencies';
import { WEIGHT_UNITS, fromKg, toKg, toWeightUnit, type WeightUnit } from '../../services/weight';
import { formatMoney } from '../../blocks/shared/money';

const PRODUCT_STATUS_OPTIONS = [
	{ label: __( 'Draft', 'vulocart' ), value: 'draft' },
	{ label: __( 'Published', 'vulocart' ), value: 'published' },
	{ label: __( 'Archived', 'vulocart' ), value: 'archived' },
];

/** Keeps a typed value numeric: digits only (`integer`) or digits with a single decimal point. Never negative. */
function sanitizeNumber( value: unknown, integer = false ): string {
	const cleaned = String( value ?? '' ).replace( integer ? /[^0-9]/g : /[^0-9.]/g, '' );

	if ( integer ) {
		return cleaned;
	}

	const [ whole, ...rest ] = cleaned.split( '.' );

	return rest.length ? `${ whole }.${ rest.join( '' ) }` : whole;
}

const STOCK_STATUS_OPTIONS = [
	{ label: __( 'In stock', 'vulocart' ), value: 'in_stock' },
	{ label: __( 'Out of stock', 'vulocart' ), value: 'out_of_stock' },
	{ label: __( 'Available on backorder', 'vulocart' ), value: 'backorder' },
];

const SHIPPING_CLASS_OPTIONS = [
	{ label: __( 'Standard', 'vulocart' ), value: 'standard' },
	{ label: __( 'Fragile', 'vulocart' ), value: 'fragile' },
	{ label: __( 'Oversized', 'vulocart' ), value: 'oversized' },
	{ label: __( 'Free shipping', 'vulocart' ), value: 'free_shipping' },
];

// The compact picker in the Pricing card header shows the code only.
const CURRENCY_OPTIONS = CURRENCIES.map( ( { code } ) => ( { label: code, value: code } ) );

interface CategoryTerm {
	id: number;
	name: string;
	slug: string;
	parent_id: number | null;
}

/**
 * Real, DB-backed categories now (`GET /categories`,
 * classes/RestAPI/Controllers/Terms.php) - managed from the Products
 * menu's own "Categories" page (`src/pages/Terms/TermsPage.tsx`), no
 * longer a hardcoded list. Selections persist in `meta.categories` by
 * slug (Controllers/Products.php's `sanitize_product_meta()`), unchanged;
 * `formatCategoryOptions()` re-derives the "- " child-indentation
 * presentation from each term's real `parent_id` instead of that being
 * hand-typed per option.
 *
 * @param terms Categories fetched from `GET /categories`.
 * @return { key: string; value: string; label: string }[]
 */
function formatCategoryOptions( terms: CategoryTerm[] ) {
	const byParent = new Map< number | null, CategoryTerm[] >();

	terms.forEach( ( term ) => {
		const siblings = byParent.get( term.parent_id ) ?? [];
		siblings.push( term );
		byParent.set( term.parent_id, siblings );
	} );

	const options: { key: string; value: string; label: string; id: number; depth: number }[] = [];

	const appendChildren = ( parentId: number | null, depth: number ) => {
		( byParent.get( parentId ) ?? [] ).forEach( ( term ) => {
			options.push( {
				key: term.slug,
				value: term.slug,
				id: term.id,
				depth,
				label: depth > 0 ? `${ '- '.repeat( depth ) }${ term.name }` : term.name,
			} );
			appendChildren( term.id, depth + 1 );
		} );
	};

	appendChildren( null, 0 );

	return options;
}

/**
 * Every type's delivery nature is now derived from `type` itself rather
 * than a separate manual picker (the old "How will this be delivered?"
 * 4-card section) - `type` already encodes physical vs. digital vs.
 * service, so asking the merchant to pick delivery *again* would just be
 * redundant. Still persisted to `meta.delivery_method`
 * (Controllers/Products.php's `sanitize_product_meta()`) for any future
 * code (search/filtering) that wants a coarse delivery bucket without
 * inspecting all 11 `type` values.
 */
const TYPE_TO_DELIVERY_METHOD: Record< string, string > = {
	physical: 'physical',
	digital: 'downloadable',
	subscription: 'digital_service',
	course: 'digital_service',
	service: 'digital_service',
	membership: 'digital_service',
	booking: 'digital_service',
	rental: 'physical',
	bundle: 'other',
	donation: 'digital_service',
	gift_card: 'downloadable',
	license: 'downloadable',
};

/**
 * Types whose amounts are a list the customer picks from. They are not separate fields: each amount is one price in
 * the Pricing card, so the storefront's price picker shows them with no extra code.
 */
const PRICE_LIST_HINTS: Record< string, string > = {
	gift_card: __( 'Add one price per denomination - for example $25, $50 and $100.', 'vulocart' ),
	donation: __( 'Add one price per suggested amount - for example $10, $25 and $50.', 'vulocart' ),
	membership: __( 'A recurring membership needs a Subscription price. Fixed term and Lifetime need a one-time price or a Payment plan.', 'vulocart' ),
	rental: __( 'Every price is for one day, or for one hour when you rent it by the hour. Rentals need one-time prices.', 'vulocart' ),
};

/** A comma-separated id list (related / add-on products) as an array, without blanks. */
const idList = ( value: string ): string[] =>
	value
		.split( ',' )
		.map( ( item ) => item.trim() )
		.filter( Boolean );

interface MediaItem {
	id: number;
	url: string;
}

interface ProductFormState {
	type: string;
	subtype: string;
	title: string;
	sku: string;
	price: string;
	currency: string;
	status: string;
	shortDescription: string;
	fullDescription: string;
	salePrice: string;
	prices: EditablePrice[];
	stockManagement: boolean;
	stockQuantity: string;
	stockStatus: string;
	weight: string;
	weightUnit: WeightUnit;
	length: string;
	width: string;
	height: string;
	shippingClass: string;
	taxStatus: string;
	taxClass: string;
	taxCode: string;
	shippingPolicy: string;
	refundPolicy: string;
	cancellationPolicy: string;
	relatedProducts: string;
	addonProducts: string;
	featured: boolean;
	catalogVisibility: string;
	categories: string[];
	tags: string[];
	brand: string;
	collections: string[];
	featuredImage: MediaItem | null;
	gallery: MediaItem[];
	typeDetails: Record< string, string | boolean >;
	seoTitle: string;
	seoDescription: string;
	specifications: SpecRow[];
	faqs: FaqRow[];
	translations: Record< string, Translation >;
	/** Kept as stored and sent back unchanged (written by AI; no editor field of its own). */
	pricingSuggestion: Record< string, unknown > | null;
	inventoryPrediction: Record< string, unknown > | null;
}

const EMPTY_FORM: ProductFormState = {
	subtype: '',
	type: 'physical',
	title: '',
	sku: '',
	price: '',
	// Prices are typed in the store currency (Settings → General).
	currency: vulocartLocalizer.store_currency || 'USD',
	status: 'draft',
	shortDescription: '',
	fullDescription: '',
	salePrice: '',
	prices: toEditablePrices( null, '', '' ),
	stockManagement: false,
	stockQuantity: '',
	stockStatus: 'in_stock',
	weight: '',
	weightUnit: 'kg',
	length: '',
	width: '',
	height: '',
	shippingClass: '',
	taxStatus: 'taxable',
	taxClass: 'standard',
	taxCode: '',
	shippingPolicy: '',
	refundPolicy: '',
	cancellationPolicy: '',
	relatedProducts: '',
	addonProducts: '',
	featured: false,
	catalogVisibility: 'shop_and_search',
	categories: [],
	tags: [],
	brand: '',
	collections: [],
	featuredImage: null,
	gallery: [],
	typeDetails: {},
	seoTitle: '',
	seoDescription: '',
	specifications: [],
	faqs: [],
	translations: {},
	pricingSuggestion: null,
	inventoryPrediction: null,
};

interface ProductEditProps {
	id: number | null;
}

/**
 * Full page for creating or editing one product, at the bookmarkable URL
 * `admin.php?page=products&action=edit&id=123`.
 *
 * Layout: the left column has "Product Setup" (type and a recommended checklist); the center has "Product Details"
 * (name, description, pricing, attributes), an optional per-type "Type Details" card, an optional "Inventory &
 * Shipping" card and "Policies & Related Products"; the right has "Publishing", "Organization" (category, tags,
 * brand, collections, all taxonomy terms; see Catalog\Taxonomy) and "Upload image". Sub-sections inside a card
 * use a plain `<h4>` (`.vulocart-subsection-title`).
 *
 * Fields other than title, type, sku, price, currency and status (the real columns of Product\Product) are
 * stored in the generic `meta` JSON column.
 *
 * The form changes with the product type: "Inventory & Shipping" renders only for types that track stock or ship a
 * package (STOCK_TRACKED_TYPES, SHIPPABLE_TYPES, each gating its own sub-section), and every non-physical type has a
 * "Type Details" card driven by TYPE_FIELD_CONFIG (a Subscription shows billing interval and trial period, a Course
 * shows lesson count and skill level, a Gift Card shows denominations and expiry). The delivery nature is derived
 * from `type` (TYPE_TO_DELIVERY_METHOD).
 *
 * "Related products" and "Offer as an add-on" are stored as comma-separated id lists in `meta`, because there is no
 * product picker yet. "Attributes & Variations" is replaced by the Variants module of vulocart-pro through
 * `vulocart_product_variants_section`; free-tier sites without that module see a notice.
 *
 * `vulocart_product_edit_sections` is a `@wordpress/hooks` filter applied at the end of the center column, so a Pro
 * module's card appears as one more card in the same grid. It only runs once the product has an id (`isEditMode`).
 * The Passport module of vulocart-pro registers a card there.
 */
export function ProductEdit( { id }: ProductEditProps ) {
	const isEditMode = null !== id;

	const [ formData, setFormData ] = useState< ProductFormState >( EMPTY_FORM );
	/** The SKU saving makes when the field is left empty, from the server so it is the one that will be saved. */
	const [ suggestedSku, setSuggestedSku ] = useState( '' );
	/** Type and subtype as last saved, so a choice the store cannot offer now stays on the product that has it. */
	const [ savedType, setSavedType ] = useState( '' );
	const [ savedSubtype, setSavedSubtype ] = useState( '' );
	const [ isLoadingInitial, setIsLoadingInitial ] = useState( isEditMode );

	// A new product starts on the "What are you selling?" screen unless the address already names a type (?type=service).
	const [ typeChosen, setTypeChosen ] = useState( () => {
		if ( isEditMode ) {
			return true;
		}

		const wanted = new URLSearchParams( window.location.search ).get( 'type' );

		// The step can be turned off for good (Settings → General, or "Don't show this again" on the screen itself).
		if ( ! vulocartLocalizer.ask_product_type ) {
			return true;
		}

		return !! wanted && TYPE_PROFILES.some( ( entry ) => entry.value === wanted );
	} );
	const [ notFound, setNotFound ] = useState( false );
	const [ isSaving, setIsSaving ] = useState( false );
	const isSavingRef = useRef( false );
	isSavingRef.current = isSaving;
	const [ savedNotice, setSavedNotice ] = useState( false );
	const [ showProgress, setShowProgress ] = useState( false );
	/** Problems found by the last Save click, by field. Re-checked on every edit until they are all fixed. */
	const [ fieldErrors, setFieldErrors ] = useState< Record< string, { message: string; target: string } > >( {} );

	// What the form looked like when it was last loaded or saved - anything different is an unsaved change.
	const savedSnapshot = useRef< string | null >( null );

	// On a product not saved yet, the type alone is no unsaved work: it lives in the address (see below).
	const snapshotOf = ( data: ProductFormState ) => JSON.stringify( isEditMode ? data : { ...data, type: '', subtype: '' } );

	useEffect( () => {
		if ( ! isLoadingInitial && null === savedSnapshot.current ) {
			savedSnapshot.current = snapshotOf( formData );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- only the moment loading finishes matters here.
	}, [ isLoadingInitial ] );

	/** A card that keeps its own data (Variants) reports edits here, so "Unsaved changes" and the leave warning cover it. */
	const [ extrasDirty, setExtrasDirty ] = useState( false );
	const [ extrasRevision, setExtrasRevision ] = useState( 0 );
	const markExtrasDirty = () => {
		setExtrasDirty( true );
		setExtrasRevision( ( n ) => n + 1 );
	};
	const isDirty = ( null !== savedSnapshot.current && snapshotOf( formData ) !== savedSnapshot.current ) || extrasDirty;
	// Set right before a saved new product moves to its edit page, which happens before React re-renders as clean.
	const leavingSaved = useRef( false );

	// Only a saved product warns before the page is left; Add product never does.
	useEffect( () => {
		if ( ! isDirty || ! isEditMode ) {
			return undefined;
		}

		const warn = ( event: BeforeUnloadEvent ) => {
			if ( leavingSaved.current ) {
				return;
			}

			event.preventDefault();
			event.returnValue = '';
		};

		window.addEventListener( 'beforeunload', warn );

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ isDirty ] );
	const progressRef = useRef< HTMLDivElement >( null );
	const [ showStatusMenu, setShowStatusMenu ] = useState( false );
	const statusRef = useRef< HTMLDivElement >( null );
	const [ showMoreMenu, setShowMoreMenu ] = useState( false );
	// The type chip's popover (Delivered as / Product type), in the page header.
	// Live preview: how the product shows as a card, on its page, or on a phone. Photos dropped on it upload to the
	// media library and join the product's images; clicking a part of it jumps to the field that sets it.
	const [ previewMode, setPreviewMode ] = useState< 'card' | 'page' | 'mobile' >( 'card' );
	const [ previewImage, setPreviewImage ] = useState( 0 );
	const [ previewDrop, setPreviewDrop ] = useState( false );
	const [ uploadingCount, setUploadingCount ] = useState( 0 );
	const previewFileRef = useRef< HTMLInputElement >( null );

	const uploadImages = ( list: FileList | File[] ) => {
		const files = Array.from( list ).filter( ( file ) => /^image\/(jpeg|png|gif|webp)$/.test( file.type ) );

		if ( ! files.length ) {
			showToast( 'error', __( 'Drop photos as JPG, PNG, GIF or WebP files.', 'vulocart' ) );
			return;
		}

		setUploadingCount( files.length );

		Promise.all(
			files.map( ( file ) =>
				axios
					.post< { id: number; source_url: string } >( `${ vulocartLocalizer.apiUrl }/wp/v2/media`, file, {
						headers: {
							'X-WP-Nonce': vulocartLocalizer.nonce,
							'Content-Type': file.type,
							// Header values must be plain ASCII; WordPress cleans the name further itself.
							'Content-Disposition': `attachment; filename="${ file.name.replace( /[^\x20-\x7e]|["\\]/g, '-' ) }"`,
						},
					} )
					.then( ( response ): MediaItem => ( { id: response.data.id, url: response.data.source_url } ) )
					.catch( () => null )
			)
		)
			.then( ( results ) => {
				const added = results.filter( ( item ): item is MediaItem => null !== item );

				if ( added.length ) {
					setFormData( ( prev ) => {
						const all = [ ...( prev.featuredImage ? [ prev.featuredImage ] : [] ), ...prev.gallery, ...added ];

						return { ...prev, featuredImage: all[ 0 ], gallery: all.slice( 1 ) };
					} );
				}

				if ( added.length < files.length ) {
					showToast( 'error', __( 'Some photos could not be uploaded. Try adding them from the Images card.', 'vulocart' ) );
				}
			} )
			.finally( () => setUploadingCount( 0 ) );
	};

	/** Scrolls to a field of the form, focuses it and flashes it, so a click in the preview lands where to type. */
	const focusField = ( selector: string ) => {
		const target = document.querySelector< HTMLElement >( selector );

		if ( ! target ) {
			return;
		}

		target.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		target.focus( { preventScroll: true } );
		const ring = target.closest< HTMLElement >( '.form-group' ) ?? target;
		ring.classList.add( 'vulocart-field-flash' );
		window.setTimeout( () => ring.classList.remove( 'vulocart-field-flash' ), 1400 );
	};

	/** Props that make a part of the preview a link to its field: click or Enter. */
	const editable = ( selector: string, label: string ) => ( {
		role: 'button' as const,
		tabIndex: 0,
		'data-edit': label,
		title: label,
		onClick: () => focusField( selector ),
		onKeyDown: ( event: { key: string; preventDefault: () => void } ) => {
			if ( 'Enter' === event.key || ' ' === event.key ) {
				event.preventDefault();
				focusField( selector );
			}
		},
	} );

	// The sticky header's height, as a CSS variable on the page, so the pinned preview sits just under it however
	// many lines the title and pills take.
	const topbarRef = useRef< HTMLDivElement >( null );

	useEffect( () => {
		const bar = topbarRef.current;

		if ( ! bar || ! window.ResizeObserver ) {
			return undefined;
		}

		const observer = new window.ResizeObserver( () => bar.parentElement?.style.setProperty( '--vulocart-topbar-height', `${ bar.offsetHeight }px` ) );
		observer.observe( bar );

		return () => observer.disconnect();
	}, [ typeChosen ] );

	const [ showTypeMenu, setShowTypeMenu ] = useState( false );
	const typeRef = useRef< HTMLDivElement >( null );

	useEffect( () => {
		if ( ! showTypeMenu ) {
			return undefined;
		}

		const onPointerDown = ( event: MouseEvent ) => {
			if ( typeRef.current && ! typeRef.current.contains( event.target as Node ) ) {
				setShowTypeMenu( false );
			}
		};
		const onKeyDown = ( event: KeyboardEvent ) => {
			// The pickers inside close themselves first; Escape on the popover itself closes it.
			if ( 'Escape' === event.key && ! typeRef.current?.querySelector( '.vulocart-type-button.is-open' ) ) {
				setShowTypeMenu( false );
			}
		};

		document.addEventListener( 'mousedown', onPointerDown );
		document.addEventListener( 'keydown', onKeyDown );

		return () => {
			document.removeEventListener( 'mousedown', onPointerDown );
			document.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ showTypeMenu ] );
	const moreRef = useRef< HTMLDivElement >( null );

	useEffect( () => {
		if ( ! showMoreMenu ) {
			return undefined;
		}

		const onPointerDown = ( event: MouseEvent ) => {
			if ( moreRef.current && ! moreRef.current.contains( event.target as Node ) ) {
				setShowMoreMenu( false );
			}
		};
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( 'Escape' === event.key ) {
				setShowMoreMenu( false );
			}
		};

		document.addEventListener( 'mousedown', onPointerDown );
		document.addEventListener( 'keydown', onKeyDown );

		return () => {
			document.removeEventListener( 'mousedown', onPointerDown );
			document.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ showMoreMenu ] );

	useEffect( () => {
		if ( ! showStatusMenu ) {
			return undefined;
		}

		const onPointerDown = ( event: MouseEvent ) => {
			if ( statusRef.current && ! statusRef.current.contains( event.target as Node ) ) {
				setShowStatusMenu( false );
			}
		};
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( 'Escape' === event.key ) {
				setShowStatusMenu( false );
			}
		};

		document.addEventListener( 'mousedown', onPointerDown );
		document.addEventListener( 'keydown', onKeyDown );

		return () => {
			document.removeEventListener( 'mousedown', onPointerDown );
			document.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ showStatusMenu ] );

	useEffect( () => {
		if ( ! showProgress ) {
			return undefined;
		}

		const onPointerDown = ( event: MouseEvent ) => {
			if ( progressRef.current && ! progressRef.current.contains( event.target as Node ) ) {
				setShowProgress( false );
			}
		};
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( 'Escape' === event.key ) {
				setShowProgress( false );
			}
		};

		document.addEventListener( 'mousedown', onPointerDown );
		document.addEventListener( 'keydown', onKeyDown );

		return () => {
			document.removeEventListener( 'mousedown', onPointerDown );
			document.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ showProgress ] );
	const [ publishedAt, setPublishedAt ] = useState< string | null >( null );
	/** The product's page on the storefront. */
	const [ permalink, setPermalink ] = useState( '' );
	const [ categoryOptions, setCategoryOptions ] = useState< { key: string; value: string; label: string; id?: number; depth?: number }[] >( [] );
	const [ tagOptions, setTagOptions ] = useState< { key: string; value: string; label: string }[] >( [] );
	const [ brandOptions, setBrandOptions ] = useState< { label: string; value: string }[] >( [] );
	const [ collectionOptions, setCollectionOptions ] = useState< { key: string; value: string; label: string }[] >( [] );

	const update = ( patch: Partial< ProductFormState > ) =>
		setFormData( ( prev ) => ( { ...prev, ...patch } ) );

	// A new product opens as Physical; when the store has that type switched off, start on the first one it has on.
	useEffect( () => {
		const off: string[] = vulocartLocalizer.disabled_product_types ?? [];

		if ( isEditMode || ! off.includes( EMPTY_FORM.type ) ) {
			return;
		}

		const next = TYPE_PROFILES.find( ( entry ) => 'license' !== entry.value && ! off.includes( entry.value ) );

		if ( next ) {
			update( { type: next.value, subtype: next.subtypes[ 0 ].value } );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- once, on open.
	}, [] );

	/**
	 * Edits the price list. The single `price` / `salePrice` the rest of this page reads (preview, checklist,
	 * the `price` column on save) are always the default price's, so they are rewritten with every change.
	 */
	const setPrices = ( prices: EditablePrice[] ) => {
		const main = defaultPrice( prices );

		update( { prices, price: main.amount, salePrice: main.sale_amount } );
	};

	/**
	 * Applies a saved template (or any prefill) to the new-product form. The price list is the source of truth, so a
	 * template's `prices` replace it (with fresh ids), and a bare `price` / `salePrice` from an older template is
	 * written into the default price - either way the Pricing card shows it straight away.
	 */
	/** What the chosen type and subtype need on screen - see typeProfiles.ts. */
	const profile = profileFor( formData.type );
	const subtype = subtypeFor( formData.type, formData.subtype );
	const cards = cardsFor( formData.type, formData.subtype );
	const typeFields = fieldsFor( formData.type, formData.subtype );
	const variantsOn = vulocartLocalizer.active_modules.includes( 'product-variants' );
	// A Variable product is priced and stocked per variant: the Variants card replaces the price list and the
	// product-level stock, on a new product too.
	const variantMode = cards.variants && variantsOn;
	const tracksStock = cards.inventory && ! variantMode;

	// Collapsed cards say what is set inside them, so nothing has to be opened just to check.
	const nothingSet = __( 'Nothing added yet', 'vulocart' );
	const counted = ( count: number, text: string ) => ( count ? sprintf( text, count ) : '' );
	const relatedCount = idList( formData.relatedProducts ).length;
	const addonCount = idList( formData.addonProducts ).length;
	const specCount = formData.specifications.filter( ( row ) => row.key.trim() ).length;
	const faqCount = formData.faqs.filter( ( row ) => row.question.trim() ).length;
	const translationCount = Object.keys( formData.translations || {} ).length;
	const policiesSummary =
		[
			cards.shippingPolicy && formData.shippingPolicy.trim() ? __( 'Shipping policy', 'vulocart' ) : '',
			formData.refundPolicy.trim() ? __( 'Refund policy', 'vulocart' ) : '',
			cards.cancellation && formData.cancellationPolicy.trim() ? __( 'Cancellation policy', 'vulocart' ) : '',
			/* translators: %d: number of products. */
			counted( relatedCount, _n( '%d related product', '%d related products', relatedCount, 'vulocart' ) ),
			/* translators: %d: number of products. */
			counted( addonCount, _n( '%d checkout add-on', '%d checkout add-ons', addonCount, 'vulocart' ) ),
		]
			.filter( Boolean )
			.join( ' · ' ) || nothingSet;
	const contentSummary =
		[
			formData.seoTitle.trim() || formData.seoDescription.trim() ? __( 'Search listing', 'vulocart' ) : '',
			/* translators: %d: number of specifications. */
			counted( specCount, _n( '%d specification', '%d specifications', specCount, 'vulocart' ) ),
			/* translators: %d: number of questions. */
			counted( faqCount, _n( '%d question', '%d questions', faqCount, 'vulocart' ) ),
			/* translators: %d: number of languages. */
			counted( translationCount, _n( '%d translation', '%d translations', translationCount, 'vulocart' ) ),
		]
			.filter( Boolean )
			.join( ' · ' ) || nothingSet;

	// `...&action=add&type=booking` (optionally `&kind=`) opens the editor with that type already chosen.
	useEffect( () => {
		const query = new URLSearchParams( window.location.search );
		const wanted = query.get( 'type' );

		if ( ! isEditMode && wanted && TYPE_PROFILES.some( ( entry ) => entry.value === wanted ) ) {
			update( { type: wanted, subtype: subtypeFor( wanted, query.get( 'kind' ) ?? '' ).value } );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- runs once, on mount.
	}, [] );

	// The chosen type goes into the address, so a refresh reopens this editor instead of "What are you selling?".
	useEffect( () => {
		if ( isEditMode ) {
			return;
		}

		const url = new URL( window.location.href );

		if ( typeChosen ) {
			url.searchParams.set( 'type', formData.type );
			url.searchParams.set( 'kind', formData.subtype );
		} else {
			url.searchParams.delete( 'type' );
			url.searchParams.delete( 'kind' );
		}

		window.history.replaceState( window.history.state, '', url );
	}, [ isEditMode, typeChosen, formData.type, formData.subtype ] );

	const applyPrefill = ( patch: Record< string, unknown > ) => {
		const { prices, price, salePrice, ...rest } = patch;

		setFormData( ( prev ) => {
			let nextPrices = prev.prices;

			if ( Array.isArray( prices ) && prices.length > 0 ) {
				nextPrices = toEditablePrices(
					prices.map( ( entry ) => ( { ...( entry as Record< string, unknown > ), id: newPriceId() } ) ),
					null,
					null
				);
			} else if ( undefined !== price || undefined !== salePrice ) {
				const current = defaultPrice( prev.prices );

				nextPrices = prev.prices.map( ( entry ) =>
					entry.id === current.id
						? {
								...entry,
								...( undefined !== price ? { amount: String( price ?? '' ) } : {} ),
								...( undefined !== salePrice ? { sale_amount: String( salePrice ?? '' ) } : {} ),
						  }
						: entry
				);
			}

			const main = defaultPrice( nextPrices );

			return { ...prev, ...( rest as Partial< ProductFormState > ), prices: nextPrices, price: main.amount, salePrice: main.sale_amount };
		} );
	};

	/**
	 * Creates a term from the picker (`POST /{route}` with just a name) and hands back its option, adding it to the
	 * list the picker draws from. A failure shows a toast and resolves null so the picker simply stays as it was.
	 */
	const createTerm = ( route: string, add: ( option: TermOption ) => void ) => ( name: string ): Promise< TermOption | null > =>
		axios
			.post< CategoryTerm >( getApiLink( vulocartLocalizer, route ), { name }, { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } } )
			.then( ( response ) => {
				const option = { value: response.data.slug, label: response.data.name };

				add( option );

				return option;
			} )
			.catch( ( error ) => {
				showErrorToast( errorMessageOf( error ) );

				return null;
			} );

	/** Creates a category (optionally under a parent) and reloads the tree so it appears in the right place. */
	const createCategory = ( name: string, parentId?: number ): Promise< TermOption | null > =>
		axios
			.post< CategoryTerm >(
				getApiLink( vulocartLocalizer, 'categories' ),
				{ name, ...( parentId ? { parent_id: parentId } : {} ) },
				{ headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } }
			)
			.then( ( created ) =>
				axios
					.get< CategoryTerm[] >( getApiLink( vulocartLocalizer, 'categories' ), { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } } )
					.then( ( response ) => {
						setCategoryOptions( formatCategoryOptions( response.data ) );

						return { value: created.data.slug, label: created.data.name };
					} )
			)
			.catch( ( error ) => {
				showErrorToast( errorMessageOf( error ) );

				return null;
			} );

	// Other products, by name, for "Related products" and "Checkout add-ons" (stored as comma-separated ids).
	const [ productOptions, setProductOptions ] = useState< TermOption[] >( [] );

	useEffect( () => {
		axios
			.get< { id: number; title: string }[] >( getApiLink( vulocartLocalizer, 'products' ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
				params: { per_page: 100 },
			} )
			.then( ( response ) =>
				setProductOptions(
					( response.data || [] ).filter( ( product ) => product.id !== id ).map( ( product ) => ( { value: String( product.id ), label: product.title || `#${ product.id }` } ) )
				)
			)
			.catch( () => setProductOptions( [] ) );
	}, [ id ] );

	useEffect( () => {
		axios
			.get< CategoryTerm[] >( getApiLink( vulocartLocalizer, 'categories' ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
			} )
			.then( ( response ) => setCategoryOptions( formatCategoryOptions( response.data ) ) );

		// Tags/Collections are flat (Catalog\Taxonomy's own docblock -
		// hierarchy only applies to Category), so formatCategoryOptions()
		// degenerates correctly here too: every term has parent_id null,
		// so it's just a flat, unindented option list.
		axios
			.get< CategoryTerm[] >( getApiLink( vulocartLocalizer, 'tags' ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
			} )
			.then( ( response ) => setTagOptions( formatCategoryOptions( response.data ) ) );

		axios
			.get< CategoryTerm[] >( getApiLink( vulocartLocalizer, 'collections' ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
			} )
			.then( ( response ) => setCollectionOptions( formatCategoryOptions( response.data ) ) );

		axios
			.get< CategoryTerm[] >( getApiLink( vulocartLocalizer, 'brands' ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
			} )
			.then( ( response ) =>
				setBrandOptions( response.data.map( ( term ) => ( { label: term.name, value: term.slug } ) ) )
			);
	}, [] );

	useEffect( () => {
		if ( ! isEditMode ) {
			return;
		}

		axios
			.get( getApiLink( vulocartLocalizer, `products/${ id }` ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
			} )
			.then( ( response ) => {
				const product = response.data;
				const meta = product.meta || {};

				setSavedType( product.type || 'physical' );
				setSavedSubtype( meta.subtype || '' );

				setFormData( {
					type: product.type || 'physical',
					// Products saved before subtypes existed keep the options card they may already be using.
					subtype: meta.subtype || ( 'physical' === product.type ? 'variable' : '' ),
					title: product.title || '',
					sku: product.sku || '',
					price: product.price !== null && product.price !== undefined ? String( product.price ) : '',
					currency: product.currency || vulocartLocalizer.store_currency || 'USD',
					status: product.status || 'draft',
					shortDescription: meta.short_description || '',
					fullDescription: meta.full_description || '',
					salePrice: meta.sale_price !== null && meta.sale_price !== undefined ? String( meta.sale_price ) : '',
					prices: toEditablePrices( meta.prices, product.price, meta.sale_price ),
					stockManagement: !! meta.stock_management,
					stockQuantity: meta.stock_quantity !== null && meta.stock_quantity !== undefined ? String( meta.stock_quantity ) : '',
					stockStatus: meta.stock_status || 'in_stock',
					weight: fromKg( meta.weight, toWeightUnit( meta.weight_unit ) ),
					weightUnit: toWeightUnit( meta.weight_unit ),
					length: meta.length || '',
					width: meta.width || '',
					height: meta.height || '',
					shippingClass: meta.shipping_class || '',
					taxStatus: meta.tax_status || 'taxable',
					taxClass: meta.tax_class || 'standard',
					taxCode: meta.tax_code || '',
					shippingPolicy: meta.shipping_policy || '',
					refundPolicy: meta.refund_policy || '',
					cancellationPolicy: meta.cancellation_policy || '',
					relatedProducts: meta.related_products || '',
					addonProducts: meta.addon_products || '',
					featured: !! meta.featured,
					catalogVisibility: meta.catalog_visibility || 'shop_and_search',
					categories: Array.isArray( meta.categories ) ? meta.categories : [],
					tags: Array.isArray( meta.tags ) ? meta.tags : [],
					brand: meta.brand || '',
					collections: Array.isArray( meta.collections ) ? meta.collections : [],
					featuredImage: meta.featured_image || null,
					gallery: Array.isArray( meta.gallery ) ? meta.gallery : [],
					typeDetails:
						meta.type_details && 'object' === typeof meta.type_details ? meta.type_details : {},
					seoTitle: meta.seo_title || '',
					seoDescription: meta.seo_description || '',
					specifications: Array.isArray( meta.specifications ) ? meta.specifications : [],
					faqs: Array.isArray( meta.faqs ) ? meta.faqs : [],
					translations: meta.translations && 'object' === typeof meta.translations && ! Array.isArray( meta.translations ) ? meta.translations : {},
					pricingSuggestion: meta.pricing_suggestion && 'object' === typeof meta.pricing_suggestion ? meta.pricing_suggestion : null,
					inventoryPrediction: meta.inventory_prediction && 'object' === typeof meta.inventory_prediction ? meta.inventory_prediction : null,
				} );
				setPublishedAt( product.published_at || null );
				setPermalink( ( product as { permalink?: string } ).permalink ?? '' );
				setIsLoadingInitial( false );
			} )
			.catch( () => {
				setNotFound( true );
				setIsLoadingInitial( false );
			} );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- id is fixed for this page's lifetime (a new id means a new page load, not a re-render).
	}, [] );

	const recommendedChecklist = useMemo( () => {
		const items = [
			{
				key: 'title',
				label: __( 'Product Name', 'vulocart' ),
				desc: __( 'A clear, descriptive title that helps customers find your product', 'vulocart' ),
				done: !! formData.title,
			},
			{
				key: 'price',
				label: __( 'Price', 'vulocart' ),
				desc: __( 'Set competitive prices including any sale or discount options', 'vulocart' ),
				done: !! formData.price || ( 'bundle' === formData.type && 'items' === formData.typeDetails.bundle_pricing ),
			},
		];

		// Stock only makes sense for types STOCK_TRACKED_TYPES actually
		// tracks - the checklist (and its X/N denominator) reflects that,
		// same "dynamic per type" principle the form fields themselves follow.
		if ( tracksStock ) {
			items.push( {
				key: 'stock',
				label: __( 'Stock', 'vulocart' ),
				desc: __( 'Track your available quantity and let customers know what is in stock', 'vulocart' ),
				done: formData.stockManagement,
			} );
		}

		items.push(
			{
				key: 'images',
				label: __( 'Product Images', 'vulocart' ),
				desc: __( 'High-quality photos showing your product from multiple angles', 'vulocart' ),
				done: !! formData.featuredImage,
			},
			{
				key: 'category',
				label: __( 'Category', 'vulocart' ),
				desc: __( 'Organize your product to help customers browse your store', 'vulocart' ),
				done: formData.categories.length > 0,
			},
			{
				key: 'policies',
				label: __( 'Policies', 'vulocart' ),
				desc: __( 'Being upfront about shipping, returns, and cancellations builds trust', 'vulocart' ),
				done: !! ( formData.shippingPolicy || formData.refundPolicy || formData.cancellationPolicy ),
			}
		);

		/**
		 * `vulocart_product_checklist` - steps a card that keeps its own data adds to Setup progress
		 * (`{key, label, desc, done, target?}`).
		 */
		return applyFilters( 'vulocart_product_checklist', items, { id, type: formData.type, subtype: formData.subtype } ) as typeof items;
		// eslint-disable-next-line react-hooks/exhaustive-deps -- extrasRevision stands for the cards' own data.
	}, [ formData, extrasRevision ] );

	const doneCount = recommendedChecklist.filter( ( item ) => item.done ).length;
	const progressPercent = recommendedChecklist.length ? Math.round( ( doneCount / recommendedChecklist.length ) * 100 ) : 0;

	/**
	 * `vulocart_product_variants_section`: a narrower filter than `vulocart_product_edit_sections` (which only
	 * appends at the end of the center column). It replaces the "Attributes & Variations" sub-section in place, so a
	 * Pro module such as Variants can render a matrix editor exactly there. When there is no registrant, or the
	 * product has no id yet, the notice below is shown.
	 */
	const variantsSection = variantsOn
		? applyFilters( 'vulocart_product_variants_section', null, {
				id,
				type: formData.type,
				subtype: formData.subtype,
				currency: formData.currency,
				markDirty: markExtrasDirty,
				productName: formData.title,
				weight: formData.weight,
				weightUnit: formData.weightUnit,
				setCurrency: ( currency: string ) => update( { currency } ),
				images: [ ...( formData.featuredImage ? [ formData.featuredImage ] : [] ), ...formData.gallery ],
				addImages: ( items: MediaItem[] ) =>
					setFormData( ( prev ) => {
						const known = [ ...( prev.featuredImage ? [ prev.featuredImage ] : [] ), ...prev.gallery ];
						const fresh = items.filter( ( item ) => ! known.some( ( other ) => other.id === item.id ) );

						return prev.featuredImage ? { ...prev, gallery: [ ...prev.gallery, ...fresh ] } : { ...prev, featuredImage: fresh[ 0 ] ?? null, gallery: [ ...prev.gallery, ...fresh.slice( 1 ) ] };
					} ),
				removeImage: ( imageId: number ) =>
					setFormData( ( prev ) => {
						const list = [ ...( prev.featuredImage ? [ prev.featuredImage ] : [] ), ...prev.gallery ].filter( ( item ) => item.id !== imageId );

						return { ...prev, featuredImage: list[ 0 ] ?? null, gallery: list.slice( 1 ) };
					} ),
		  } )
		: null;

	/**
	 * `vulocart_product_preview` - a module that changes how this product sells (Variants) may supply parts of the live
	 * preview: `media` (main image), `badge` (top-right) and `body` (price, picker, stock, button).
	 */
	const previewSlot = applyFilters( 'vulocart_product_preview', null, {
		id,
		type: formData.type,
		subtype: formData.subtype,
		currency: formData.currency,
		images: [ ...( formData.featuredImage ? [ formData.featuredImage ] : [] ), ...formData.gallery ],
	} ) as null | { media?: ReactNode; badge?: ReactNode; body?: ReactNode };

	// While the Variants card is on screen the live preview stays pinned on the right, so every change can be seen
	// as it is made; past the card it goes back to its place in the column.
	const variantsCardRef = useRef< HTMLDivElement >( null );
	const [ pinPreview, setPinPreview ] = useState( false );

	useEffect( () => {
		const node = variantsCardRef.current;

		// Without Product Variants the card is only a notice to turn it on: nothing changes live, so nothing to pin.
		if ( ! node || ! cards.variants || ! variantsOn || 'undefined' === typeof IntersectionObserver ) {
			setPinPreview( false );
			return undefined;
		}

		const observer = new IntersectionObserver( ( [ entry ] ) => setPinPreview( entry.isIntersecting ), { rootMargin: '-46px 0px 0px 0px' } );
		observer.observe( node );

		return () => observer.disconnect();
	}, [ cards.variants, variantsOn, typeChosen, isLoadingInitial ] );

	// A kind whose module is off (Variable needs Product Variants) is hidden, except on a product already saved that way.
	const kindOptions = profile.subtypes.filter(
		( option ) =>
			! lockedSubtypeModule( formData.type, option.value, vulocartLocalizer.active_modules ) || ( savedType === formData.type && savedSubtype === option.value )
	);

	const previewPrice = formData.price ? Number( formData.price ) : 0;
	const previewSale = formData.salePrice ? Number( formData.salePrice ) : 0;
	const previewDiscount =
		previewPrice > 0 && previewSale > 0 && previewSale < previewPrice ? Math.round( ( 1 - previewSale / previewPrice ) * 100 ) : 0;

	const currencySymbol = ( () => {
		try {
			return (
				new Intl.NumberFormat( undefined, { style: 'currency', currency: formData.currency || 'USD' } )
					.formatToParts( 0 )
					.find( ( part ) => 'currency' === part.type )?.value ?? formData.currency
			);
		} catch {
			return formData.currency;
		}
	} )();

	const previewMoney = ( amount: number ): string => formatMoney( amount, formData.currency || 'USD' );

	/**
	 * `vulocart_product_ai_button` - where an AI assistant plugs into the page. Called once per place a button can sit
	 * (`field` says which: `description`, `seo`, `specifications`, `faqs`, `translation`, `pricing`, `inventory`, or
	 * `menu` for the top bar) with the product's id, a snapshot of the form, and `apply( patch )`, which merges a
	 * suggestion into the form. Nothing is ever written to the database from here: a suggestion lands in the form like
	 * a typed edit, and is saved with Update. Free ships no AI; with nothing registered the slot draws nothing, and it
	 * is only offered for a product that already exists.
	 */
	const aiForm = {
		title: formData.title,
		type: formData.type,
		shortDescription: formData.shortDescription,
		fullDescription: formData.fullDescription,
		price: formData.price,
		salePrice: formData.salePrice,
		currency: formData.currency,
		stockManagement: formData.stockManagement,
		stockQuantity: formData.stockQuantity,
		seoTitle: formData.seoTitle,
		seoDescription: formData.seoDescription,
		specifications: formData.specifications,
		faqs: formData.faqs,
		translations: formData.translations,
		gallery: formData.gallery,
		featuredImage: formData.featuredImage,
	};

	const renderAi = ( field: string ) =>
		applyFilters( 'vulocart_product_ai_button', null, { field, id: id ?? 0, form: aiForm, apply: applyPrefill } );

	/** The AI slot wrapped for sitting beside a field, or nothing when no assistant is registered. */
	const aiSlot = ( field: string ) => {
		const node = renderAi( field );

		return node ? <span className="vulocart-ai-slot">{ node as ReactNode }</span> : null;
	};

	/**
	 * `vulocart_product_more_actions` - entries for the top bar's "..." menu: `{ key, label, icon?, onClick }`. Things
	 * that act on this product but don't belong on the page itself (vulocart-pro's "Save as template"). The menu is
	 * only drawn when something registered an entry, and only for a product that already exists.
	 */
	const moreActions = (
		isEditMode ? applyFilters( 'vulocart_product_more_actions', [], { id, type: formData.type } ) : []
	) as { key: string; label: string; icon?: string; onClick: () => void }[];

	/**
	 * Edit-mode-only slots inside the Pricing and Inventory & Shipping cards, so a Pro module's pricing
	 * rules / per-warehouse stock sit in the card they belong to instead of a second card of the same name.
	 */
	const pricingSection =
		null !== id ? applyFilters( 'vulocart_product_pricing_section', null, {
				id,
				type: formData.type,
				categories: formData.categories,
				currency: formData.currency,
				onDirty: markExtrasDirty,
			} ) : null;
	const inventorySection =
		null !== id ? applyFilters( 'vulocart_product_inventory_section', null, { id, type: formData.type } ) : null;
	/** A module's own card in place of the type's details card; null means the type's standard fields. */
	const typeDetailsCard = applyFilters( 'vulocart_product_type_details', null, {
		id,
		type: formData.type,
		subtype: subtype.value,
		details: formData.typeDetails,
		isNew: null === id,
		onChange: ( patch: Record< string, string | boolean > ) => setFormData( ( prev ) => ( { ...prev, typeDetails: { ...prev.typeDetails, ...patch } } ) ),
	} ) as ReactNode;

	/** Quick-start options above a new product (AI draft, saved presets) - nothing is drawn when none are registered. */
	const startOptions = ! isEditMode
		? applyFilters( 'vulocart_product_add_prefill', null, { type: formData.type, applyPrefill } )
		: null;

	const buildMetaPayload = () => ( {
		short_description: formData.shortDescription || undefined,
		full_description: formData.fullDescription || undefined,
		sale_price: formData.salePrice ? Number( formData.salePrice ) : null,
		prices: formData.prices.map( toPayloadPrice ),
		subtype: subtype.value,
		stock_management: tracksStock && formData.stockManagement,
		stock_quantity: tracksStock && formData.stockManagement && '' !== formData.stockQuantity ? Number( formData.stockQuantity ) : null,
		stock_status: formData.stockStatus,
		delivery_method: TYPE_TO_DELIVERY_METHOD[ formData.type ] || 'other',
		weight: toKg( formData.weight, formData.weightUnit ) || undefined,
		weight_unit: formData.weightUnit,
		length: formData.length || undefined,
		width: formData.width || undefined,
		height: formData.height || undefined,
		shipping_class: formData.shippingClass || undefined,
		tax_status: 'none' === formData.taxStatus ? 'none' : undefined,
		tax_class: 'standard' !== formData.taxClass ? formData.taxClass : undefined,
		tax_code: formData.taxCode || undefined,
		shipping_policy: formData.shippingPolicy || undefined,
		refund_policy: formData.refundPolicy || undefined,
		cancellation_policy: formData.cancellationPolicy || undefined,
		related_products: formData.relatedProducts || undefined,
		addon_products: formData.addonProducts || undefined,
		featured: formData.featured,
		catalog_visibility: formData.catalogVisibility,
		categories: formData.categories,
		tags: formData.tags,
		brand: formData.brand || null,
		collections: formData.collections,
		featured_image: formData.featuredImage,
		gallery: formData.gallery,
		type_details: formData.typeDetails,
		seo_title: formData.seoTitle || undefined,
		seo_description: formData.seoDescription || undefined,
		specifications: formData.specifications.filter( ( row ) => row.key.trim() ),
		faqs: formData.faqs.filter( ( row ) => row.question.trim() ),
		translations: formData.translations,
		pricing_suggestion: formData.pricingSuggestion ?? undefined,
		inventory_prediction: formData.inventoryPrediction ?? undefined,
	} );

	/** What must be fixed before this product can be saved (or published). */
	const findProblems = (): Record< string, { message: string; target: string } > => {
		const problems: Record< string, { message: string; target: string } > = {};

		if ( ! formData.title.trim() ) {
			problems.title = { message: __( 'Give this product a name.', 'vulocart' ), target: 'vulocart-product-title' };
		}

		const onRequest = 'service' === formData.type && !! formData.typeDetails.price_on_request;

		// Its products give it a price (vulocart-pro's Bundles).
		const byItems = 'bundle' === formData.type && 'items' === formData.typeDetails.bundle_pricing;

		if ( ! variantMode && ! onRequest && ! byItems && 'published' === formData.status && '' === String( formData.price ).trim() ) {
			problems.price = {
				message: __( 'Add a price before publishing - enter 0 if it is free.', 'vulocart' ),
				target: 'vulocart-pricing-card',
			};
		}

		if ( tracksStock && formData.stockManagement && '' === formData.stockQuantity ) {
			problems.stockQuantity = {
				message: __( 'Enter how many units you have, or turn off Track stock.', 'vulocart' ),
				target: 'vulocart-product-stock-quantity',
			};
		}

		return problems;
	};

	// Once the user has tried to save, keep the messages in step with what they are fixing.
	useEffect( () => {
		if ( Object.keys( fieldErrors ).length ) {
			setFieldErrors( findProblems() );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- re-check on form edits only.
	}, [ formData ] );

	// Leaving Variable hides the Variants card; its options stay in this page's memory and come back.
	const leaveVariants = ( change: () => void ) => {
		// eslint-disable-next-line no-alert -- a native confirm, like the other "are you sure" prompts on this page.
		if ( ! variantMode || window.confirm( __( 'Switch to Simple? Your options and variants are kept and come back if you switch to Variable again.', 'vulocart' ) ) ) {
			change();
		}
	};

	const handleSave = () => {
		const problems = findProblems();

		setFieldErrors( problems );

		const first = Object.values( problems )[ 0 ];

		if ( first ) {
			const node = document.getElementById( first.target );

			node?.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			window.setTimeout( () => node?.focus?.( { preventScroll: true } ), 250 );
			showErrorToast( first.message );

			return;
		}

		const types = getPriceTypes();
		const priceIssue = variantMode
			? ''
			: formData.prices.map( ( price ) => priceProblem( price, types.find( ( type ) => type.value === price.type ) ) ).find( Boolean );

		if ( priceIssue ) {
			showErrorToast( priceIssue );
			return;
		}

		/**
		 * `vulocart_product_save_problems` - a card that keeps its own data (Variants) says what still needs fixing
		 * before the product can be saved; the first problem is shown and the save stops.
		 */
		const moduleIssue = ( applyFilters( 'vulocart_product_save_problems', [], { id, type: formData.type, subtype: formData.subtype } ) as Array< { message: string; target?: string } > )[ 0 ];

		if ( moduleIssue ) {
			if ( moduleIssue.target ) {
				document.getElementById( moduleIssue.target )?.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			}

			showErrorToast( moduleIssue.message );
			return;
		}

		setIsSaving( true );
		setSavedNotice( false );

		const payload = {
			type: formData.type,
			title: formData.title,
			status: formData.status,
			sku: formData.sku || undefined,
			// A Variable product's price follows its cheapest variant, set when the variants are saved.
			price: variantMode ? undefined : formData.price ? Number( formData.price ) : isEditMode ? 0 : undefined,
			currency: formData.price || variantMode ? formData.currency : undefined,
			meta: buildMetaPayload(),
		};

		const request = isEditMode
			? axios.patch( getApiLink( vulocartLocalizer, `products/${ id }` ), payload, {
					headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
			  } )
			: axios.post( getApiLink( vulocartLocalizer, 'products' ), payload, {
					headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
			  } );

		request
			.then( async ( response ) => {
				// A product saved without a SKU gets one from the server.
				const saved = ! formData.sku && response.data.sku ? { ...formData, sku: String( response.data.sku ) } : formData;

				if ( saved !== formData ) {
					setFormData( saved );
				}

				savedSnapshot.current = snapshotOf( saved );

				/**
				 * `vulocart_product_after_save` - cards that keep their own data save it now that the product has an
				 * id. Each returns a promise of an error message, or null.
				 */
				const followUps = applyFilters( 'vulocart_product_after_save', [], { id: response.data.id, isNew: ! isEditMode } ) as Array< Promise< string | null > >;
				const failed = ( await Promise.all( followUps ) ).find( Boolean );

				if ( failed ) {
					showErrorToast( failed );
				} else {
					setExtrasDirty( false );
				}

				if ( isEditMode ) {
					setIsSaving( false );
					setSavedNotice( ! failed );
					setSavedType( formData.type );
					setSavedSubtype( formData.subtype );
				} else {
					leavingSaved.current = true;
					window.location.href = `admin.php?page=products&action=edit&id=${ response.data.id }`;
				}
			} )
			.catch( ( error ) => {
				setIsSaving( false );
				showErrorToast( errorMessageOf( error ) );
			} );
	};

	useEffect( () => {
		if ( formData.sku || ! formData.title.trim() ) {
			setSuggestedSku( '' );
			return;
		}

		let stale = false;
		const timer = window.setTimeout( () => {
			axios
				.get( getApiLink( vulocartLocalizer, 'products/sku-suggestion' ), {
					params: { title: formData.title, id: id ?? 0 },
					headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
				} )
				.then( ( response ) => ! stale && setSuggestedSku( String( response.data?.sku ?? '' ) ) )
				.catch( () => ! stale && setSuggestedSku( '' ) );
		}, 400 );

		return () => {
			stale = true;
			window.clearTimeout( timer );
		};
	}, [ formData.title, formData.sku, id ] );

	// Ctrl/⌘+S saves, like the Save button.
	const saveRef = useRef( handleSave );
	saveRef.current = handleSave;

	useEffect( () => {
		const onKey = ( event: KeyboardEvent ) => {
			if ( ( event.metaKey || event.ctrlKey ) && 's' === event.key.toLowerCase() ) {
				event.preventDefault();

				if ( ! isSavingRef.current ) {
					saveRef.current();
				}
			}
		};

		window.addEventListener( 'keydown', onKey );

		return () => window.removeEventListener( 'keydown', onKey );
	}, [] );

	const updateTypeDetail = ( key: string, value: string | boolean ) =>
		update( { typeDetails: { ...formData.typeDetails, [ key ]: value } } );

	/**
	 * Renders one TYPE_FIELD_CONFIG entry as the right zyra input for its
	 * `kind` - a single small switch rather than one-off JSX per type, so
	 * adding a 12th type's fields later is a config entry, not new markup.
	 */
	const renderTypeDetailField = ( field: TypeDetailField ) => {
		const rawValue = formData.typeDetails[ field.key ];

		// `vulocart_product_type_detail_field`: a module's own input for one of its type's fields (the product list of a
		// bundle). Null keeps the plain input below.
		const custom = applyFilters( 'vulocart_product_type_detail_field', null, {
			field: field.key,
			type: formData.type,
			subtype: subtype.value,
			value: String( rawValue ?? '' ),
			prices: formData.prices,
			onChange: ( value: string ) => updateTypeDetail( field.key, value ),
		} ) as ReactNode;

		if ( custom ) {
			return custom;
		}

		if ( 'checkbox' === field.kind ) {
			return (
				<MultiCheckboxInput
					value={ rawValue ? [ 'on' ] : [] }
					look="toggle"
					modules={ [] }
					options={ [ { key: 'on', value: 'on' } ] }
					onChange={ ( val ) => updateTypeDetail( field.key, val.includes( 'on' ) ) }
				/>
			);
		}

		if ( 'file' === field.kind ) {
			return <DownloadFileField value={ ( rawValue as string ) ?? '' } onChange={ ( value ) => updateTypeDetail( field.key, value ) } />;
		}

		if ( 'lines' === field.kind ) {
			return <TextAreaInput name={ field.key } rowNumber={ 4 } value={ ( rawValue as string ) ?? '' } onChange={ ( value ) => updateTypeDetail( field.key, String( value ) ) } />;
		}

		if ( 'select' === field.kind ) {
			return (
				<SelectInput
					name={ field.key }
					type="single-select"
					options={ field.options || [] }
					value={ ( rawValue as string ) || '' }
					onChange={ ( value ) => updateTypeDetail( field.key, value as string ) }
				/>
			);
		}

		return (
			<TextInput
				type={ { number: 'number', date: 'date', datetime: 'datetime-local' }[ field.kind as string ] ?? 'text' }
				name={ field.key }
				value={ ( rawValue as string ) ?? '' }
				onChange={ ( value ) => updateTypeDetail( field.key, String( value ) ) }
			/>
		);
	};

	// Back to the type screen. If the step had been switched off for good, this also switches it back on.
	const bringBackTypeStep = () => {
		if ( ! vulocartLocalizer.ask_product_type ) {
			vulocartLocalizer.ask_product_type = true;
			axios
				.post( getApiLink( vulocartLocalizer, 'settings' ), { ask_product_type: [ 'ask_product_type' ] }, { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } } )
				.then( () => showToast( 'success', __( 'The "What are you selling?" step is back on.', 'vulocart' ) ) )
				.catch( () => undefined );
		}

		setTypeChosen( false );
	};

	if ( ! typeChosen ) {
		return (
			<TypeChooser
				onChoose={ ( type, kind ) => {
					update( { type, subtype: kind ?? profileFor( type ).subtypes[ 0 ].value } );
					setTypeChosen( true );
				} }
			/>
		);
	}

	if ( isLoadingInitial ) {
		return <p className="vulocart-product-loading">{ __( 'Loading…', 'vulocart' ) }</p>;
	}

	if ( notFound ) {
		return (
			<div className="vulocart-product-edit-page">
				<nav className="vulocart-breadcrumbs" aria-label={ __( 'Breadcrumb', 'vulocart' ) }>
					<a href="admin.php?page=products">{ __( 'Products', 'vulocart' ) }</a>
					<i className="adminfont-pagination-next-arrow" aria-hidden="true" />
					<span aria-current="page">{ __( 'Edit product', 'vulocart' ) }</span>
				</nav>
				<p>{ __( 'No product exists with this id.', 'vulocart' ) }</p>
			</div>
		);
	}

	return (
		<div className="vulocart-product-edit-page">
			<div className="vulocart-product-edit-topbar" ref={ topbarRef }>
				<div>
					<nav className="vulocart-breadcrumbs" aria-label={ __( 'Breadcrumb', 'vulocart' ) }>
						<a href="admin.php?page=products">{ __( 'Products', 'vulocart' ) }</a>
						<i className="adminfont-pagination-next-arrow" aria-hidden="true" />
						<span aria-current="page">{ isEditMode ? formData.title || __( 'Edit product', 'vulocart' ) : __( 'Add product', 'vulocart' ) }</span>
					</nav>
					<h1 className="vulocart-edit-page-title">
						{ variantMode
							? isEditMode
								? sprintf( /* translators: %s: product name. */ __( 'Edit Variable Product: %s', 'vulocart' ), formData.title || __( 'Untitled product', 'vulocart' ) )
								: __( 'Add Variable Product', 'vulocart' )
							: isEditMode
							? formData.title || __( 'Untitled product', 'vulocart' )
							: __( 'Add product', 'vulocart' ) }
					</h1>
					{ /* The product's type and kind as one chip beside the title; its popover holds both pickers. While adding,
					      it also leads back to the "What are you selling?" step. */ }
					<div className="vulocart-type-chip-anchor" ref={ typeRef }>
						<button
							type="button"
							className={ `vulocart-type-chip${ showTypeMenu ? ' is-open' : '' }` }
							aria-haspopup="dialog"
							aria-expanded={ showTypeMenu }
							title={ subtype.hint }
							onClick={ () => setShowTypeMenu( ! showTypeMenu ) }
						>
							<span className="vulocart-type-chip-icon" aria-hidden="true">
								<i className={ `adminfont-${ profile.icon }` } />
							</span>
							<span className="vulocart-type-chip-label">
								{ profile.label }
								{ profile.subtypes.length > 1 && (
									<>
										<span aria-hidden="true">·</span>
										{ subtype.label }
									</>
								) }
							</span>
							<i className="adminfont-keyboard-arrow-down" aria-hidden="true" />
						</button>
						{ showTypeMenu && (
							<section className="vulocart-type-popover" role="dialog" aria-label={ __( 'Product type', 'vulocart' ) }>
								<HeaderPicker
									caption={ 'physical' === formData.type ? __( 'Delivered as', 'vulocart' ) : __( 'Type', 'vulocart' ) }
									ariaLabel={ __( 'Product type', 'vulocart' ) }
									options={ TYPE_PROFILES.filter( ( entry ) => entry.value === formData.type || ! ( vulocartLocalizer.disabled_product_types ?? [] ).includes( entry.value ) ).map( ( entry ) => ( { value: entry.value, label: entry.label, hint: entry.hint } ) ) }
									value={ formData.type }
									onSelect={ ( value ) => leaveVariants( () => update( { type: value, subtype: profileFor( value ).subtypes[ 0 ].value } ) ) }
								/>
								{ profile.subtypes.length > 1 && (
									<HeaderPicker
										caption={ 'physical' === formData.type ? __( 'Product type', 'vulocart' ) : __( 'Kind', 'vulocart' ) }
										ariaLabel={ __( 'Product subtype', 'vulocart' ) }
										options={ kindOptions.some( ( option ) => option.value === subtype.value ) ? kindOptions : [ subtype, ...kindOptions ] }
										value={ subtype.value }
										onSelect={ ( value ) => ( 'variable' === value ? update( { subtype: value } ) : leaveVariants( () => update( { subtype: value } ) ) ) }
									/>
								) }
								<p>{ subtype.hint }</p>
								{ ! isEditMode && (
									<button
										type="button"
										className="vulocart-type-popover-link"
										onClick={ () => {
											setShowTypeMenu( false );
											bringBackTypeStep();
										} }
									>
										{ __( 'Back to "What are you selling?"', 'vulocart' ) }
									</button>
								) }
							</section>
						) }
					</div>
				</div>

				<div className="vulocart-topbar-actions">
					<div className="vulocart-topbar-status" ref={ statusRef }>
						<button
							type="button"
							className={ `vulocart-status-trigger vulocart-status-tag is-${ formData.status }` }
							aria-haspopup="menu"
							aria-expanded={ showStatusMenu }
							title={ __( 'Change status', 'vulocart' ) }
							onClick={ () => setShowStatusMenu( ! showStatusMenu ) }
						>
							<i aria-hidden="true" />
							{ PRODUCT_STATUS_OPTIONS.find( ( option ) => option.value === formData.status )?.label ?? formData.status }
							<span className="adminfont-keyboard-arrow-down" aria-hidden="true" />
						</button>
						{ showStatusMenu && (
							<ul className="vulocart-status-menu" role="menu">
								{ PRODUCT_STATUS_OPTIONS.map( ( option ) => (
									<li key={ option.value }>
										<button
										type="button"
										role="menuitemradio"
										aria-checked={ option.value === formData.status }
										className={ option.value === formData.status ? 'is-active' : '' }
										onClick={ () => {
											update( { status: option.value } );
											setShowStatusMenu( false );
										} }
										>
										<span className={ `vulocart-status-tag is-${ option.value }` }>
											<i aria-hidden="true" />
											{ option.label }
										</span>
										{ option.value === formData.status && <i className="adminfont-check" aria-hidden="true" /> }
										</button>
									</li>
								) ) }
							</ul>
						) }
						{ publishedAt && 'published' === formData.status && (
							<span className="vulocart-status-since" title={ formatWpDateTime( publishedAt ) }>
								{ sprintf( /* translators: %s: date the product was published. */ __( 'Since %s', 'vulocart' ), formatWpDate( publishedAt ) ) }
							</span>
						) }
					</div>
					{ /* SaveStatusComponent has no "unsaved" state, so that one keeps its own warning pill. */ }
					{ ! isSaving && isDirty && (
						<span className="vulocart-unsaved" role="status">
							<i aria-hidden="true" />
							{ __( 'Unsaved changes', 'vulocart' ) }
						</span>
					) }
					{ ( isSaving || ( ! isDirty && savedNotice ) ) && (
						<SaveStatusComponent
							status={ isSaving ? 'saving' : 'saved' }
							labels={ { saving: __( 'Saving…', 'vulocart' ), saved: __( 'All changes saved', 'vulocart' ) } }
						/>
					) }
					<div className="vulocart-progress-anchor" ref={ progressRef }>
					<button
						type="button"
						className={ `vulocart-progress-pill${ showProgress ? ' is-open' : '' }${ doneCount === recommendedChecklist.length ? ' is-complete' : '' }` }
						aria-expanded={ showProgress }
						aria-controls="vulocart-setup-progress"
						onClick={ () => setShowProgress( ! showProgress ) }
					>
						<span className="vulocart-progress-ring" style={ { [ '--progress' as string ]: `${ progressPercent }%` } } aria-hidden="true" />
						<span>
							{ __( 'Setup progress', 'vulocart' ) } · { doneCount }/{ recommendedChecklist.length }
						</span>
						<i className="adminfont-keyboard-arrow-down" aria-hidden="true" />
					</button>
					{ showProgress && (
						<section id="vulocart-setup-progress" className="vulocart-progress-popover" role="dialog" aria-label={ __( 'Setup progress', 'vulocart' ) }>
							<header>
								<span className="vulocart-progress-ring is-large" style={ { [ '--progress' as string ]: `${ progressPercent }%` } } aria-hidden="true">
									<b>{ progressPercent }%</b>
								</span>
								<div>
									<strong>
										{ doneCount === recommendedChecklist.length
											? __( 'Ready to publish', 'vulocart' )
											: __( 'Almost there', 'vulocart' ) }
									</strong>
									<span>
										{ doneCount }/{ recommendedChecklist.length } { __( 'steps complete', 'vulocart' ) }
									</span>
								</div>
								<button type="button" className="vulocart-progress-close" aria-label={ __( 'Close', 'vulocart' ) } onClick={ () => setShowProgress( false ) }>
									<i className="adminfont-close" aria-hidden="true" />
								</button>
							</header>
							<ul className="vulocart-recommended-checklist">
								{ recommendedChecklist.map( ( item ) => (
									<li key={ item.key } className={ item.done ? 'is-done' : '' } title={ item.desc }>
										<i className={ `adminfont-${ item.done ? 'check' : 'radio' }` } />
										<div>
											<span>{ item.label }</span>
											<small>{ item.desc }</small>
										</div>
									</li>
								) ) }
							</ul>
						</section>
					) }
					</div>
				{ /* Opens the storefront page: a secondary button, the same size as Update beside it. */ }
				{ isEditMode && permalink && (
					<a className="admin-btn btn-purple vulocart-view-button" href={ permalink } target="_blank" rel="noopener noreferrer">
						<i className="adminfont-eye" aria-hidden="true" />
						{ 'published' === formData.status ? __( 'View', 'vulocart' ) : __( 'Preview', 'vulocart' ) }
					</a>
				) }
				<ButtonInput
					buttons={ [
						{
							icon: 'save',
							text: isSaving
								? __( 'Saving…', 'vulocart' )
								: isEditMode
								? __( 'Update', 'vulocart' )
								: __( 'Save', 'vulocart' ),
							onClick: handleSave,
							disabled: isSaving,
						},
					] }
				/>
				{ renderAi( 'menu' ) }
				{ moreActions.length > 0 && (
					<div className="vulocart-more" ref={ moreRef }>
						<button
							type="button"
							className="vulocart-more-button"
							aria-haspopup="menu"
							aria-expanded={ showMoreMenu }
							aria-label={ __( 'More actions', 'vulocart' ) }
							onClick={ () => setShowMoreMenu( ! showMoreMenu ) }
						>
							<i className="adminfont-more-vertical" aria-hidden="true" />
						</button>
						{ showMoreMenu && (
							<ul className="vulocart-status-menu vulocart-more-menu" role="menu">
								{ moreActions.map( ( action ) => (
									<li key={ action.key }>
										<button
											type="button"
											role="menuitem"
											onClick={ () => {
												setShowMoreMenu( false );
												action.onClick();
											} }
										>
											{ action.icon && <i className={ `adminfont-${ action.icon }` } aria-hidden="true" /> }
											<span>{ action.label }</span>
										</button>
									</li>
								) ) }
							</ul>
						) }
					</div>
				) }
				</div>
			</div>

			{
				/**
				 * `vulocart_product_add_prefill` - only in add mode
				 * (`!isEditMode`): there's no product id yet for
				 * `vulocart_product_edit_sections` to attach to (that
				 * filter's own docblock explains why it's edit-mode-only),
				 * but a Pro module like vulocart-pro's Product Templates
				 * still needs a hook to prefill `formData` before the
				 * first save. Hands the registrant `type` (so it can only
				 * offer templates matching the chosen product type) and
				 * `applyPrefill` - a direct pass-through to this
				 * component's own `update()` - rather than a `data`/`onPick`
				 * pair, so a template only ever changes fields it actually
				 * has a value for.
				 */
				startOptions && (
					<div className="vulocart-start-bar" role="region" aria-label={ __( 'Quick start', 'vulocart' ) }>
						{ startOptions as ReactNode }
					</div>
				)
			}

			{ savedNotice && (
				<div className="vulocart-saved-notice">{ __( 'Product updated.', 'vulocart' ) }</div>
			) }


			<div className="vulocart-product-edit-grid">
				{ /* Main column */ }
				<div className="vulocart-product-edit-col vulocart-product-edit-col--center">
					<CardComponent
						titleIcon="catalog"
						title={
							<span className="vulocart-title-with-star">
								{ __( 'Product Details', 'vulocart' ) }
								<button
									type="button"
									className={ `vulocart-star${ formData.featured ? ' is-on' : '' }` }
									aria-pressed={ formData.featured }
									aria-label={ formData.featured ? __( 'Featured - click to remove', 'vulocart' ) : __( 'Feature this product', 'vulocart' ) }
									title={ formData.featured ? __( 'Featured', 'vulocart' ) : __( 'Feature this product', 'vulocart' ) }
									onClick={ () => update( { featured: ! formData.featured } ) }
								>
									<i className="adminfont-star" aria-hidden="true" />
									<span>{ formData.featured ? __( 'Featured', 'vulocart' ) : __( 'Feature this', 'vulocart' ) }</span>
								</button>
							</span>
						}
					>
						<FormGroupWrapperComponent>
							<FormGroupComponent label={ profile.nameLabel } htmlFor="vulocart-product-title">
								<TextInput
									id="vulocart-product-title"
									name="title"
									inputClass={ fieldErrors.title ? 'has-error' : '' }
									value={ formData.title }
									onChange={ ( value ) => update( { title: value as string } ) }
								/>
								{ fieldErrors.title && <p className="vulocart-field-error" role="alert">{ fieldErrors.title.message }</p> }
							</FormGroupComponent>

							<div className="vulocart-ai-anchor">
								{ aiSlot( 'description' ) }
								<FormGroupComponent
									label={ __( 'Short description', 'vulocart' ) }
									htmlFor="vulocart-product-short-desc"
								>
									<TextAreaInput
										name="shortDescription"
										rowNumber={ 2 }
										value={ formData.shortDescription }
										onChange={ ( value ) => update( { shortDescription: value } ) }
									/>
								</FormGroupComponent>
							</div>

							<FormGroupComponent label={ __( 'Full description', 'vulocart' ) } htmlFor="vulocart-product-full-desc">
								<TextAreaInput
									name="fullDescription"
									rowNumber={ 4 }
									value={ formData.fullDescription }
									onChange={ ( value ) => update( { fullDescription: value } ) }
								/>
							</FormGroupComponent>
						</FormGroupWrapperComponent>
					</CardComponent>

{ /* A Variable product reads as a story: details, then options, then a price per variant. */ }
					{ cards.variants && (
					<div ref={ variantsCardRef }>
					<CardComponent
						titleIcon="variable"
						title={ __( 'Variants', 'vulocart' ) }
						action={
							variantMode ? (
								<div className="vulocart-currency-pill">
									<span>{ __( 'Currency', 'vulocart' ) }</span>
									<SelectInput
										name="currency"
										type="single-select"
										options={ CURRENCY_OPTIONS }
										value={ formData.currency }
										onChange={ ( value ) => update( { currency: value as string } ) }
									/>
								</div>
							) : undefined
						}
					>
						<div id="vulocart-variants-card" tabIndex={ -1 } />
						{ variantsSection || (
							variantsOn ? (
								<p className="vulocart-field-hint vulocart-locked-note">
									<i className="adminfont-lock" aria-hidden="true" /> { __( 'Variants could not be loaded. Reload the page to try again.', 'vulocart' ) }
								</p>
							) : (
								<ProModuleHint
									module="product-variants"
									title={ __( 'Variable products need Product Variants', 'vulocart' ) }
									description={
										'variable' === savedSubtype
											? __( 'Product Variants is off, so this product cannot be bought and its options cannot be changed. Nothing has been deleted: turn the module back on and everything is as you left it.', 'vulocart' )
											: __( 'Turn on Product Variants to sell one product in several options, such as Colour × Size.', 'vulocart' )
									}
								/>
							)
						) }
					</CardComponent>
					</div>
					) }

					{ ! variantMode && (
					<CardComponent
						titleIcon="payment"
						title={ __( 'Pricing', 'vulocart' ) }
						action={
							<div className="vulocart-card-actions">
								{ aiSlot( 'pricing' ) }
							<div className="vulocart-currency-pill">
								<span>{ __( 'Currency', 'vulocart' ) }</span>
								<SelectInput
									name="currency"
									type="single-select"
									options={ CURRENCY_OPTIONS }
									value={ formData.currency }
									onChange={ ( value ) => update( { currency: value as string } ) }
								/>
							</div>
							</div>
						}
					>
						<div id="vulocart-pricing-card" tabIndex={ -1 } />
						{ fieldErrors.price && <p className="vulocart-field-error" role="alert">{ fieldErrors.price.message }</p> }
						{ variantMode ? (
							<p className="vulocart-variant-pricing-note">
								<i className="adminfont-variable" aria-hidden="true" />
								<span>
									<strong>{ __( 'Priced per variant', 'vulocart' ) }</strong>
									{ __( 'Add options like size or colour in Variants below, then give each variant its price. Customers see the range, lowest to highest price.', 'vulocart' ) }
								</span>
							</p>
						) : (
							<>
								<div id="vulocart-product-pricing">
								<PriceList prices={ formData.prices } onChange={ setPrices } symbol={ currencySymbol } money={ previewMoney } withActivations={ 'digital' === formData.type && 'software' === subtype.value } />
								</div>
								{ PRICE_LIST_HINTS[ formData.type ] && <p className="vulocart-price-type-hint">{ PRICE_LIST_HINTS[ formData.type ] }</p> }
							</>
						) }

						{ pricingSection ??
							( isEditMode && (
								<ProModuleHint
									module="pricing-rules"
									title={ __( 'Pricing rules', 'vulocart' ) }
									description={ __( 'Automatic percentage or fixed discounts for this product, its category or the whole store.', 'vulocart' ) }
								/>
							) ) }
					</CardComponent>
					) }


					{ /* A module's own card for the type's details (Bookings' Booking Details). */ }
					{ typeDetailsCard ?? ( 'booking' === formData.type && <BookingDetailsSample subtype={ subtype.value } /> ) }

					{ /* Right under the type's own card: a module's settings that belong with it (Bookings' Availability). A card with its own data calls onDirty and saves on `vulocart_product_after_save`. */ }
					{ applyFilters( 'vulocart_product_type_details_after', null, { id, type: formData.type, subtype: subtype.value, onDirty: markExtrasDirty } ) as ReactNode }

					{ ! typeDetailsCard && typeFields.length > 0 && (
						<CardComponent
							titleIcon="feature"
							title={ subtype.detailsTitle || profile.detailsTitle || __( 'Type Details', 'vulocart' ) }
						>
							<FormGroupWrapperComponent>
								{ typeFields.map( ( field ) => (
									<FormGroupComponent
										key={ field.key }
										label={ field.label }
										htmlFor={ `vulocart-product-${ field.key }` }
									>
										{ renderTypeDetailField( field ) }
										{ field.hint && <p className="vulocart-field-hint">{ field.hint }</p> }
									</FormGroupComponent>
								) ) }
							</FormGroupWrapperComponent>
						</CardComponent>
					) }

					{ tracksStock && (
						<CardComponent
							titleIcon="store-inventory"
							title={ __( 'Inventory', 'vulocart' ) }
							action={
								<div className="vulocart-card-actions">
									{ aiSlot( 'inventory' ) }
									<label className="vulocart-switch-row vulocart-stock-toggle" htmlFor="vulocart-stock-switch">
										<span>{ __( 'Track stock', 'vulocart' ) }</span>
										<button
											type="button"
											role="switch"
											id="vulocart-stock-switch"
											aria-checked={ formData.stockManagement }
											className={ `vulocart-switch${ formData.stockManagement ? ' is-on' : '' }` }
											onClick={ () => update( { stockManagement: ! formData.stockManagement } ) }
										>
											<span aria-hidden="true" />
										</button>
									</label>
								</div>
							}
						>
							<div className="vulocart-two-col-fields">
								<FormGroupComponent label={ __( 'SKU', 'vulocart' ) } htmlFor="vulocart-product-sku">
									<TextInput
										id="vulocart-product-sku"
										name="sku"
										value={ formData.sku }
										placeholder={ suggestedSku || __( 'Made from the name when you save', 'vulocart' ) }
										onChange={ ( value ) => update( { sku: String( value ) } ) }
									/>
									<p className="vulocart-field-hint">
										{ formData.sku
											? __( 'This SKU is saved with the product.', 'vulocart' )
											: suggestedSku
											? sprintf(
													/* translators: %s: the SKU that will be generated, e.g. BLUE-BOTTLE. */
													__( 'Leave it empty to use %s, or type your own.', 'vulocart' ),
													suggestedSku
											  )
											: __( 'Type your own, or leave it empty and one is made from the name.', 'vulocart' ) }
									</p>
								</FormGroupComponent>
								<FormGroupComponent label={ __( 'Availability', 'vulocart' ) } htmlFor="vulocart-product-stock-status">
									<SelectInput
										name="stockStatus"
										type="single-select"
										options={ STOCK_STATUS_OPTIONS }
										value={ formData.stockStatus }
										onChange={ ( value ) => update( { stockStatus: value as string } ) }
									/>
								</FormGroupComponent>
							</div>

							{ formData.stockManagement && (
								<div className="vulocart-two-col-fields">
									<FormGroupComponent label={ __( 'Units in stock', 'vulocart' ) } htmlFor="vulocart-product-stock-quantity">
										<TextInput
											id="vulocart-product-stock-quantity"
											name="stockQuantity"
											type="number"
											minNumber={ 0 }
											inputClass={ fieldErrors.stockQuantity ? 'has-error' : '' }
											postText={ __( 'units', 'vulocart' ) }
											value={ formData.stockQuantity }
											onChange={ ( value ) => update( { stockQuantity: sanitizeNumber( value, true ) } ) }
										/>
										{ fieldErrors.stockQuantity && <p className="vulocart-field-error" role="alert">{ fieldErrors.stockQuantity.message }</p> }
									</FormGroupComponent>
								</div>
							) }

							{ formData.stockManagement && '' !== formData.stockQuantity && 0 === Number( formData.stockQuantity ) && 'out_of_stock' !== formData.stockStatus && (
								<p className="vulocart-field-warning" role="status">
									{ __( 'Units in stock is 0 but this is not marked out of stock - customers may order something you cannot ship.', 'vulocart' ) }
								</p>
							) }

							{ inventorySection }
						</CardComponent>
					) }

					{ cards.shipping && (
						<CardComponent
							titleIcon="shipping"
							title={ __( 'Shipping', 'vulocart' ) }
							action={
								'' !== formData.weight || '' !== formData.length || '' !== formData.width || '' !== formData.height ? (
									<span className="vulocart-package-chip">
										<i className="adminfont-shipping" aria-hidden="true" />
										{ [
											'' !== formData.weight ? `${ formData.weight } ${ formData.weightUnit }` : '',
											'' !== formData.length || '' !== formData.width || '' !== formData.height
												? `${ formData.length || '0' } × ${ formData.width || '0' } × ${ formData.height || '0' } in`
												: '',
										]
											.filter( Boolean )
											.join( ' · ' ) }
									</span>
								) : null
							}
						>

							<div className="vulocart-two-col-fields">
								<FormGroupComponent label={ __( 'Weight', 'vulocart' ) } htmlFor="vulocart-product-weight">
									<div className="vulocart-unit-field">
										<TextInput
											id="vulocart-product-weight"
											name="weight"
											placeholder="0"
											value={ formData.weight }
											onChange={ ( value ) => update( { weight: sanitizeNumber( value ) } ) }
										/>
										<select
											className="vulocart-unit-select"
											aria-label={ __( 'Weight unit', 'vulocart' ) }
											value={ formData.weightUnit }
											onChange={ ( event ) => update( { weightUnit: toWeightUnit( event.target.value ) } ) }
										>
											{ WEIGHT_UNITS.map( ( unit ) => (
												<option key={ unit } value={ unit }>
													{ unit }
												</option>
											) ) }
										</select>
									</div>
								</FormGroupComponent>
								<FormGroupComponent label={ __( 'Shipping class', 'vulocart' ) } htmlFor="vulocart-product-shipping-class">
									<SelectInput
										name="shippingClass"
										type="single-select"
										options={ SHIPPING_CLASS_OPTIONS }
										value={ formData.shippingClass }
										onChange={ ( value ) => update( { shippingClass: value as string } ) }
									/>
								</FormGroupComponent>
							</div>

							<h4 className="vulocart-subsection-title">{ __( 'Package size', 'vulocart' ) }</h4>
							<div className="vulocart-three-col-fields">
								{ ( [
									[ 'length', __( 'Length', 'vulocart' ) ],
									[ 'width', __( 'Width', 'vulocart' ) ],
									[ 'height', __( 'Height', 'vulocart' ) ],
								] as const ).map( ( [ key, label ] ) => (
									<FormGroupComponent key={ key } label={ label } htmlFor={ `vulocart-product-${ key }` }>
										<TextInput
											id={ `vulocart-product-${ key }` }
											name={ key }
											placeholder="0"
											postText="in"
											value={ formData[ key ] }
											onChange={ ( value ) => update( { [ key ]: sanitizeNumber( value ) } ) }
										/>
									</FormGroupComponent>
								) ) }
							</div>
						</CardComponent>
					) }

					{ /* Rarely changed after the first save: collapsed unless something is set, with what is set as its summary. */ }
					<CollapsibleCard
						titleIcon="legal-compliance"
						title={ __( 'Policies & related products', 'vulocart' ) }
						desc={ policiesSummary }
						initiallyOpen={ policiesSummary !== nothingSet }
					>
						<FormGroupWrapperComponent>
							{ cards.shippingPolicy && (
								<FormGroupComponent label={ __( 'Shipping policy', 'vulocart' ) } htmlFor="vulocart-product-shipping-policy">
									<TextAreaInput
										name="shippingPolicy"
										rowNumber={ 2 }
										placeholder={ __( 'How you ship it and how long it takes', 'vulocart' ) }
										value={ formData.shippingPolicy }
										onChange={ ( value ) => update( { shippingPolicy: value } ) }
									/>
								</FormGroupComponent>
							) }

							<FormGroupComponent label={ __( 'Refund policy', 'vulocart' ) } htmlFor="vulocart-product-refund-policy">
								<TextAreaInput
									name="refundPolicy"
									rowNumber={ 2 }
									placeholder={ __( 'Whether customers can return or exchange it', 'vulocart' ) }
									value={ formData.refundPolicy }
									onChange={ ( value ) => update( { refundPolicy: value } ) }
								/>
							</FormGroupComponent>

							{ cards.cancellation && (
								<FormGroupComponent label={ __( 'Cancellation policy', 'vulocart' ) } htmlFor="vulocart-product-cancellation-policy">
									<TextAreaInput
										name="cancellationPolicy"
										rowNumber={ 2 }
										placeholder={ __( 'Whether an order can be cancelled after it is placed', 'vulocart' ) }
										value={ formData.cancellationPolicy }
										onChange={ ( value ) => update( { cancellationPolicy: value } ) }
									/>
								</FormGroupComponent>
							) }
						</FormGroupWrapperComponent>

						{ /* Picked by name; still saved as the comma-separated ids the storefront reads. */ }
						<TermPicker
							label={ __( 'Related products', 'vulocart' ) }
							noun={ __( 'product', 'vulocart' ) }
							plural={ __( 'products', 'vulocart' ) }
							options={ productOptions }
							value={ idList( formData.relatedProducts ) }
							onChange={ ( values ) => update( { relatedProducts: values.join( ',' ) } ) }
						/>
						<TermPicker
							label={ __( 'Checkout add-ons', 'vulocart' ) }
							noun={ __( 'product', 'vulocart' ) }
							plural={ __( 'products', 'vulocart' ) }
							options={ productOptions }
							value={ idList( formData.addonProducts ) }
							onChange={ ( values ) => update( { addonProducts: values.join( ',' ) } ) }
						/>
					</CollapsibleCard>

					<CollapsibleCard
						titleIcon="catalog"
						title={ __( 'Search & content', 'vulocart' ) }
						desc={ contentSummary }
						initiallyOpen={ contentSummary !== nothingSet }
					>
						<ContentBlock title={ __( 'Search listing', 'vulocart' ) } action={ aiSlot( 'seo' ) }>
							<SeoFields
								title={ formData.seoTitle }
								description={ formData.seoDescription }
								fallbackTitle={ formData.title }
								onChange={ ( patch ) => update( patch ) }
							/>
						</ContentBlock>

						{ cards.specs && (
						<ContentBlock title={ __( 'Specifications', 'vulocart' ) } action={ aiSlot( 'specifications' ) } addLabel={ __( 'Add specification', 'vulocart' ) } onAdd={ () => update( { specifications: [ ...formData.specifications, { key: '', value: '' } ] } ) }>
							<SpecsEditor rows={ formData.specifications } onChange={ ( rows ) => update( { specifications: rows } ) } />
						</ContentBlock>
						) }

						<ContentBlock title={ __( 'Frequently asked questions', 'vulocart' ) } action={ aiSlot( 'faqs' ) } addLabel={ __( 'Add question', 'vulocart' ) } onAdd={ () => update( { faqs: [ ...formData.faqs, { question: '', answer: '' } ] } ) }>
							<FaqEditor rows={ formData.faqs } onChange={ ( rows ) => update( { faqs: rows } ) } />
						</ContentBlock>

						<ContentBlock title={ __( 'Translations', 'vulocart' ) } action={ aiSlot( 'translation' ) }>
							<TranslationsEditor translations={ formData.translations } onChange={ ( translations ) => update( { translations } ) } />
						</ContentBlock>
					</CollapsibleCard>

					{ null !== id && (
						<div className="vulocart-edit-extra-sections">
							{ vulocartLocalizer.active_modules.includes( 'taxes' ) && <TaxFields status={ formData.taxStatus } taxClass={ formData.taxClass } taxCode={ formData.taxCode } onChange={ ( patch ) => update( patch ) } /> }
							{ applyFilters( 'vulocart_product_edit_sections', null, { id, type: formData.type, subtype: subtype.value, shippable: cards.shipping } ) }
							{ /* Last, after the modules' sections (Digital Product Passport, ...). */ }
							<EmbedCodeSection productId={ id } />
						</div>
					) }

					{ /* Same cards on a new product; the ones that need a saved product are shown locked. */ }
					{ null === id && (
						<div className="vulocart-edit-extra-sections">
							{ [
								...( applyFilters( 'vulocart_product_pending_sections', [], { type: formData.type, subtype: subtype.value, shippable: cards.shipping } ) as { key: string; title: string; desc: string; icon?: string }[] ),
								{
									key: 'embed',
									title: __( 'Embed code', 'vulocart' ),
									desc: __( 'Sell this product on any website', 'vulocart' ),
									icon: 'shortcode',
								},
							].map( ( section ) => (
								<CardComponent key={ section.key } titleIcon={ section.icon } title={ section.title } desc={ section.desc }>
									<p className="vulocart-field-hint vulocart-locked-note">
										<i className="adminfont-lock" aria-hidden="true" /> { __( 'Available once you create the product.', 'vulocart' ) }
									</p>
								</CardComponent>
							) ) }
						</div>
					) }
				</div>

				{ /* Side column */ }
				<div className={ `vulocart-product-edit-col vulocart-product-edit-col--right${ pinPreview ? ' is-preview-pinned' : '' }` }>
					{ ( () => {
						const images: MediaItem[] = [ ...( formData.featuredImage ? [ formData.featuredImage ] : [] ), ...formData.gallery ];
						const shown = images[ Math.min( previewImage, Math.max( images.length - 1, 0 ) ) ];
						// Before its release a pre-order sells whatever the stock says.
						const releaseDate = String( formData.typeDetails.release_date ?? '' );
						const isPreOrder = 'physical' === formData.type && 'preorder' === subtype.value && ( ! releaseDate || releaseDate > new Date().toLocaleDateString( 'en-CA' ) );
						const soldOut = tracksStock && ! isPreOrder && 'out_of_stock' === formData.stockStatus;
						const isPage = 'card' !== previewMode;
						const fullText = formData.fullDescription.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).trim();
						const modes: Array< { value: typeof previewMode; label: string } > = [
							{ value: 'card', label: __( 'Card', 'vulocart' ) },
							{ value: 'page', label: __( 'Page', 'vulocart' ) },
							{ value: 'mobile', label: __( 'Mobile', 'vulocart' ) },
						];

						return (
							<section className={ `vulocart-preview-panel is-${ previewMode }` }>
								<header className="vulocart-preview-head">
									<span>{ __( 'Preview', 'vulocart' ) }</span>
									<div className="vulocart-preview-tabs" role="tablist" aria-label={ __( 'Preview as', 'vulocart' ) }>
										{ modes.map( ( mode ) => (
											<button
												key={ mode.value }
												type="button"
												role="tab"
												aria-selected={ previewMode === mode.value }
												className={ previewMode === mode.value ? 'is-on' : '' }
												onClick={ () => setPreviewMode( mode.value ) }
											>
												{ mode.label }
											</button>
										) ) }
									</div>
								</header>

								<div className="vulocart-preview-stage">
									<aside
										className={ `vulocart-preview is-${ previewMode }${ previewDrop ? ' is-drop' : '' }` }
										aria-label={ __( 'Storefront preview', 'vulocart' ) }
										onDragOver={ ( event ) => {
											if ( Array.from( event.dataTransfer.types ).includes( 'Files' ) ) {
												event.preventDefault();
												setPreviewDrop( true );
											}
										} }
										onDragLeave={ ( event ) => {
											if ( ! event.currentTarget.contains( event.relatedTarget as Node ) ) {
												setPreviewDrop( false );
											}
										} }
										onDrop={ ( event ) => {
											event.preventDefault();
											setPreviewDrop( false );
											uploadImages( event.dataTransfer.files );
										} }
									>
										<div className="vulocart-preview-media">
											{ previewSlot?.media ? (
												previewSlot.media
											) : shown ? (
												<img src={ shown.url } alt="" />
											) : (
												<button type="button" className="vulocart-preview-placeholder" onClick={ () => previewFileRef.current?.click() }>
													<i className="adminfont-image" aria-hidden="true" />
													<span>{ __( 'Drop photos here or click to add', 'vulocart' ) }</span>
													<small>{ __( 'The first one is the cover', 'vulocart' ) }</small>
												</button>
											) }
											<div className="vulocart-preview-badges">
												{ formData.featured && (
													<span className="vulocart-preview-badge is-featured">
														<i className="adminfont-star" aria-hidden="true" /> { __( 'Featured', 'vulocart' ) }
													</span>
												) }
											</div>
											{ previewSlot?.badge ?? ( previewDiscount > 0 && <span className="vulocart-preview-discount">-{ previewDiscount }%</span> ) }
											{ ( previewDrop || uploadingCount > 0 ) && (
												<div className="vulocart-preview-dropzone" aria-live="polite">
													{ uploadingCount > 0
														? sprintf( /* translators: %d: number of photos. */ _n( 'Uploading %d photo…', 'Uploading %d photos…', uploadingCount, 'vulocart' ), uploadingCount )
														: __( 'Drop photos here · the first is the cover', 'vulocart' ) }
												</div>
											) }
										</div>

										{ ! previewSlot?.media && images.length > 0 && (
											<ul className="vulocart-preview-thumbs">
												{ images.map( ( item, index ) => (
													<li key={ `${ item.id }-${ item.url }` }>
														<button
															type="button"
															className={ item === shown ? 'is-on' : '' }
															aria-label={ sprintf( /* translators: %d: photo number. */ __( 'Show photo %d', 'vulocart' ), index + 1 ) }
															onClick={ () => setPreviewImage( index ) }
														>
															<img src={ item.url } alt="" />
														</button>
													</li>
												) ) }
												<li>
													<button type="button" className="is-add" aria-label={ __( 'Add photos', 'vulocart' ) } title={ __( 'Add photos', 'vulocart' ) } onClick={ () => previewFileRef.current?.click() }>
														<i className="adminfont-plus" aria-hidden="true" />
													</button>
												</li>
											</ul>
										) }
										<input
											ref={ previewFileRef }
											type="file"
											accept="image/jpeg,image/png,image/gif,image/webp"
											multiple
											hidden
											onChange={ ( event ) => {
												if ( event.target.files?.length ) {
													uploadImages( event.target.files );
												}
												event.target.value = '';
											} }
										/>

										<div className="vulocart-preview-body">
											<h3 className="vulocart-preview-edit" { ...editable( '#vulocart-product-title', __( 'Edit the name', 'vulocart' ) ) }>
												{ formData.title || __( 'Untitled product', 'vulocart' ) }
											</h3>
											<p className="vulocart-preview-edit" { ...editable( 'textarea[name="shortDescription"]', __( 'Edit the short description', 'vulocart' ) ) }>
												{ formData.shortDescription || __( 'Your short description appears here.', 'vulocart' ) }
											</p>
											{ previewSlot?.body ?? (
												<>
													<div className="vulocart-preview-buyline">
														<div className="vulocart-preview-price vulocart-preview-edit" { ...editable( '#vulocart-product-pricing input', __( 'Edit the price', 'vulocart' ) ) }>
															{ previewPrice ? (
																previewSale && previewDiscount > 0 ? (
																	<>
																		<strong>{ previewMoney( previewSale ) }</strong>
																		<s>{ previewMoney( previewPrice ) }</s>
																	</>
																) : (
																	<strong>{ previewMoney( previewPrice ) }</strong>
																)
															) : (
																<span>{ __( 'No price yet', 'vulocart' ) }</span>
															) }
														</div>
														{ tracksStock && ! isPreOrder && (
															<span className={ `vulocart-preview-stock is-${ formData.stockStatus }` }>
																<i aria-hidden="true" />
																{ STOCK_STATUS_OPTIONS.find( ( option ) => option.value === formData.stockStatus )?.label }
															</span>
														) }
													</div>
													{ /* Looks like the storefront button; it does nothing here. */ }
													<div className="vulocart-preview-cart" aria-hidden="true">
														{ isPage && ! soldOut && (
															<span className="vulocart-preview-qty">
																<span>−</span>1<span>+</span>
															</span>
														) }
														<span className={ `vulocart-preview-cart-button${ soldOut ? ' is-off' : '' }` }>
															{ soldOut && __( 'Sold out', 'vulocart' ) }
															{ isPreOrder && __( 'Pre-order now', 'vulocart' ) }
															{ ! soldOut && ! isPreOrder && __( 'Add to cart', 'vulocart' ) }
														</span>
													</div>
												</>
											) }
											{ isPage && (
												<div className="vulocart-preview-desc vulocart-preview-edit" { ...editable( 'textarea[name="fullDescription"]', __( 'Edit the full description', 'vulocart' ) ) }>
													<b>{ __( 'Description', 'vulocart' ) }</b>
													<span>{ fullText ? ( fullText.length > 320 ? `${ fullText.slice( 0, 320 ) }…` : fullText ) : __( 'Tell customers what it is, what it is made of and why they will love it.', 'vulocart' ) }</span>
												</div>
											) }
										</div>
									</aside>
								</div>
								<p className="vulocart-preview-hint">{ __( 'Click anything in the preview to edit it, or drop photos onto it.', 'vulocart' ) }</p>
							</section>
						);
					} )() }

					<CardComponent titleIcon="image" title={ __( 'Images', 'vulocart' ) }>
						{ /* One list: the first picture is the featured one; any picture can be made featured. */ }
						{ ( () => {
							const images: MediaItem[] = [ ...( formData.featuredImage ? [ formData.featuredImage ] : [] ), ...formData.gallery ];
							const setImages = ( list: MediaItem[] ) => update( { featuredImage: list[ 0 ] ?? null, gallery: list.slice( 1 ) } );

							return (
								<div className="vulocart-images">
									{ images.length > 0 && (
										<ul className="vulocart-image-grid">
											{ images.map( ( item, index ) => (
												<li key={ `${ item.id }-${ item.url }` } className={ 0 === index ? 'is-featured' : undefined }>
													<img src={ item.url } alt="" />
													{ 0 === index && (
														<span className="vulocart-image-badge">
															<i className="adminfont-star" aria-hidden="true" />
															{ __( 'Featured', 'vulocart' ) }
														</span>
													) }
													<div className="vulocart-image-actions">
														{ 0 !== index && (
															<button type="button" title={ __( 'Make this the featured image', 'vulocart' ) } onClick={ () => setImages( [ item, ...images.filter( ( _, at ) => at !== index ) ] ) }>
																<i className="adminfont-star" aria-hidden="true" />
																{ __( 'Feature', 'vulocart' ) }
															</button>
														) }
														<button type="button" className="is-remove" aria-label={ __( 'Remove image', 'vulocart' ) } onClick={ () => setImages( images.filter( ( _, at ) => at !== index ) ) }>
															<i className="adminfont-close" aria-hidden="true" />
														</button>
													</div>
												</li>
											) ) }
										</ul>
									) }
									<FileInput
										name="images"
										multiple
										accept=".jpg,.jpeg,.png,.gif,.webp"
										imageSrc={ [] }
										imageWidth={ 90 }
										imageHeight={ 90 }
										openUploader={ images.length ? __( 'Add images', 'vulocart' ) : __( 'Add product images', 'vulocart' ) }
										onChange={ ( value ) => {
											const files = ( Array.isArray( value ) ? value : [ value ] ).filter( ( file ) => file && file.url ).map( ( file ) => ( { id: file.id || 0, url: file.url } ) );
											const fresh = files.filter( ( file ) => ! images.some( ( item ) => item.url === file.url ) );

											if ( fresh.length ) {
												setImages( [ ...images, ...fresh ] );
											}
										} }
									/>
								</div>
							);
						} )() }
					</CardComponent>

					<CardComponent
						titleIcon="category"
						title={ __( 'Catalog & Sourcing', 'vulocart' ) }
					>
						<TermPicker
							label={ __( 'Category', 'vulocart' ) }
							noun={ __( 'category', 'vulocart' ) }
							plural={ __( 'categories', 'vulocart' ) }
							options={ categoryOptions }
							value={ formData.categories }
							onChange={ ( values ) => update( { categories: values } ) }
							onCreate={ createCategory }
						/>

						<TermPicker
							label={ __( 'Tags', 'vulocart' ) }
							noun={ __( 'tag', 'vulocart' ) }
							plural={ __( 'tags', 'vulocart' ) }
							options={ tagOptions }
							value={ formData.tags }
							onChange={ ( values ) => update( { tags: values } ) }
							onCreate={ createTerm( 'tags', ( option ) => setTagOptions( ( current ) => [ ...current, { key: option.value, ...option } ] ) ) }
						/>

						<TermPicker
							single
							label={ __( 'Brand', 'vulocart' ) }
							noun={ __( 'brand', 'vulocart' ) }
							plural={ __( 'brands', 'vulocart' ) }
							options={ brandOptions }
							value={ formData.brand ? [ formData.brand ] : [] }
							onChange={ ( values ) => update( { brand: values[ 0 ] ?? '' } ) }
							onCreate={ createTerm( 'brands', ( option ) => setBrandOptions( ( current ) => [ ...current, option ] ) ) }
						/>

						<TermPicker
							label={ __( 'Collections', 'vulocart' ) }
							noun={ __( 'collection', 'vulocart' ) }
							plural={ __( 'collections', 'vulocart' ) }
							options={ collectionOptions }
							value={ formData.collections }
							onChange={ ( values ) => update( { collections: values } ) }
							onCreate={ createTerm( 'collections', ( option ) => setCollectionOptions( ( current ) => [ ...current, { key: option.value, ...option } ] ) ) }
						/>

						{ applyFilters( 'vulocart_product_organization_fields', null, { id, TermPicker } ) }
					</CardComponent>
				</div>
			</div>
		</div>
	);
}

export default ProductEdit;
