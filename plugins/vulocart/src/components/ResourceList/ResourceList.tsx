import { createContext, useEffect, useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { AxiosInstance } from 'axios';
import { CardComponent, ContainerComponent, FormGroupComponent, FormGroupWrapperComponent, ModuleGuardComponent, PopupComponent } from '@zyra/components';
import { ButtonInput, MultiCheckboxInput, SelectInput, TextAreaInput, TextInput } from '@zyra/inputs';
import { CategoryCount, TableRow } from '@zyra/table';
import { TableCard } from '../TableCard/TableCard';
import './resource-list.scss';
import { ConfirmPopup, downloadCsv, fetchAll, headerButtons, notify, useClientTable, useHeaderNode } from './ListKit';

/**
 * What opens the row that is being drawn: its details or its edit form. ResourceList sets it for a row's first cell, so
 * that a click on the name does what people expect without every page saying so (Pro's RecordCell reads it).
 */
export const RowOpenContext = createContext< ( () => void ) | null >( null );

export type FormValue = string | boolean | string[] | Array< Record< string, string > >;
export type Form = Record< string, FormValue >;

export interface FieldDef {
	key: string;
	label: string;
	type: 'text' | 'number' | 'email' | 'textarea' | 'select' | 'multiselect' | 'toggle' | 'date' | 'datetime' | 'custom';
	/** The control of a `custom` field, whose value is text. */
	render?: ( value: string, onChange: ( value: string ) => void ) => ReactNode;
	/** Choices of a select; a function when they depend on the form (regions of the chosen countries). */
	options?: { label: string; value: string }[] | ( ( form: Form ) => { label: string; value: string }[] );
	/** A multiselect that also takes typed values (codes not in the list). */
	creatable?: boolean;
	hint?: string;
	placeholder?: string;
	/** Hide the field for some form states, e.g. an initial balance that can't change after creation. */
	hidden?: ( form: Form, isEditing: boolean ) => boolean;
	/** Upper-case what is typed (codes). */
	upper?: boolean;
	/** Must be filled in before saving (the first field always is). Marked with * and named in the message if left empty. */
	required?: boolean;
}

export interface RowAction< T > {
	label: string;
	icon: string;
	/**
	 * The row's next step, such as Approve: a button with words. Everything else is an icon with its name on hover, as on
	 * Products; from five icons in a row on, most go in a "more" menu.
	 */
	primary?: boolean;
	/** Always in the "more" menu, for steps that are seldom needed. */
	menu?: boolean;
	hidden?: ( row: T ) => boolean;
	onClick: ( row: T, reload: () => void ) => void;
}

export type ResourceRow = TableRow & { id: number | string };

export interface ResourceListProps< T > {
	client: AxiosInstance;
	/** Collection endpoint, e.g. `/coupons`; a row lives at `${path}/${id}`. */
	path: string;
	/** Singular and plural nouns for headings and notices, e.g. "Coupon" / "Coupons". */
	singular: string;
	plural: string;
	icon: string;
	textDomain?: string;
	emptyDesc: string;
	searchPlaceholder?: string;
	searchText: ( row: T ) => string;
	/** `render` also receives `reload`, for a cell that changes the row (e.g. a status select), and `edit`, which opens the row's edit form (e.g. a clickable name). */
	columns: Record< string, { label: string; render: ( row: T, reload: () => void, edit: () => void ) => ReactNode } >;
	fields: FieldDef[];
	emptyForm: Form;
	toForm?: ( row: T ) => Form;
	toPayload: ( form: Form, isEditing: boolean ) => Record< string, unknown >;
	/** No create button/form (rows are made elsewhere). */
	canAdd?: boolean;
	/** More for the header's top-right, between Export and the add button - e.g. a time-window switch. */
	headerContent?: ReactNode;
	canEdit?: boolean;
	/** `false` hides deleting; a function decides per row (e.g. a built-in row that must stay). */
	canDelete?: boolean | ( ( row: T ) => boolean );
	deleteMessage?: string;
	/** HTTP verb used to update a row. */
	updateMethod?: 'patch' | 'post' | 'put';
	rowActions?: RowAction< T >[];
	/** Extra form content after the fields - e.g. a repeatable line-item editor. */
	renderExtra?: ( form: Form, setValue: ( key: string, value: FormValue ) => void ) => ReactNode;
	/** Replaces the Add popup, e.g. to open a full-page editor instead. */
	onAdd?: () => void;
	/** Label for the Add button, when "Add {singular}" doesn't read right. */
	addText?: string;
	/**
	 * Show the Add button above the table instead of in the page header - for a list that lives inside a
	 * Settings tab, where there is no engine header to put it in.
	 */
	inlineAdd?: boolean;
	/** Query string for the list request, e.g. `{ status: 'open' }`. */
	params?: Record< string, unknown >;
	/** Shape the response into rows - for an endpoint whose rows have no `id`. */
	transform?: ( data: unknown[] ) => T[];
	/**
	 * Which status tab a row falls in (`active`, `paid`, …). Gives the table an "All" pill selected by default
	 * plus one pill per status found in the rows, each with its count. `statusLabels` overrides the pill text.
	 */
	statusOf?: ( row: T ) => string;
	statusLabels?: Record< string, string >;
	/** Words a status that has no text in `statusLabels`; by default its key made readable. */
	statusLabel?: ( status: string ) => string;
	/** Dropdown filters above the table; `test` defaults to comparing `String( row[ key ] )` with the chosen value. */
	filters?: { key: string; label: string; options: { label: string; value: string }[]; test?: ( row: T, value: string ) => boolean }[];
	/** Extra bulk actions beside the built-in Delete; `onApply` gets the selected ids. */
	bulkActions?: { label: string; value: string; onApply: ( ids: Array< number | string >, reload: () => void ) => void }[];
	/** Shows "Export CSV" with every table column whose key is a plain value on the row. Off by default: only record lists worth exporting opt in. */
	exportable?: boolean;
	/** Export CSV with these columns instead (implies `exportable`). */
	csvColumns?: Record< string, { label: string; value: ( row: T ) => string | number } >;
	/** Rendered above the card, e.g. a summary. */
	children?: ReactNode;
}

/**
 * One VuloForm-style list screen, driven by a description: the "Add" button in the header's top-right,
 * a searchable table in a card, create/edit in a popup, a lightbox confirm before delete, and an empty
 * state with its own button. The simple create/edit/delete pages, Free's and Pro's, are all this shape, so each
 * is a short description of its columns and fields instead of its own copy of the markup.
 */
export function ResourceList< T extends ResourceRow >( props: ResourceListProps< T > ) {
	const {
		client,
		path,
		singular,
		plural,
		icon,
		emptyDesc,
		searchText,
		columns,
		fields,
		emptyForm,
		toForm,
		toPayload,
		canAdd = true,
		canEdit = true,
		canDelete = true,
		updateMethod = 'patch',
		rowActions = [],
	} = props;

	const [ rows, setRows ] = useState< T[] >( [] );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ isFormOpen, setIsFormOpen ] = useState( false );
	const [ editingId, setEditingId ] = useState< number | string | null >( null );
	const [ form, setForm ] = useState< Form >( emptyForm );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ deleteTarget, setDeleteTarget ] = useState< T | null >( null );
	const [ bulkDeleteIds, setBulkDeleteIds ] = useState< Array< number | string > >( [] );

	const noticeKey = `vulocart-${ path }`;

	const load = () => {
		setIsLoading( true );

		// Every page, not just the first: the search and status pills filter these rows on the screen.
		fetchAll< unknown >( client, path, props.params )
			.then( ( data ) => setRows( props.transform ? props.transform( data as unknown[] ) : ( data as T[] ) ) )
			.finally( () => setIsLoading( false ) );
	};

	useEffect( load, [ path, JSON.stringify( props.params ?? {} ) ] );

	const openAdd = () => {
		if ( props.onAdd ) {
			props.onAdd();
			return;
		}

		setEditingId( null );
		setForm( emptyForm );
		setIsFormOpen( true );
	};

	const openEdit = ( row: T ) => {
		setEditingId( row.id );
		setForm( toForm ? toForm( row ) : emptyForm );
		setIsFormOpen( true );
	};

	const addLabel = props.addText ?? `${ __( 'Add', 'vulocart' ) } ${ singular.toLowerCase() }`;

	const filterTests = Object.fromEntries(
		( props.filters ?? [] ).map( ( filter ) => [
			filter.key,
			filter.test ?? ( ( row: T, value: string ) => String( ( row as Record< string, unknown > )[ filter.key ] ?? '' ) === value ),
		] )
	);

	const table = useClientTable< T >(
		rows,
		( row, search ) => searchText( row ).toLowerCase().includes( search ),
		filterTests,
		props.statusOf
	);

	// In the order the page names its statuses, so the same tab is always in the same place.
	const statusOrder = Object.keys( props.statusLabels ?? {} );
	const rank = ( status: string ) => ( statusOrder.includes( status ) ? statusOrder.indexOf( status ) : statusOrder.length );

	const statusCounts: CategoryCount[] = props.statusOf
		? [
				{ value: 'all', label: __( 'All', 'vulocart' ), count: rows.length },
				...Object.entries(
					rows.reduce< Record< string, number > >( ( counts, row ) => {
						const status = props.statusOf!( row );
						counts[ status ] = ( counts[ status ] ?? 0 ) + 1;
						return counts;
					}, {} )
				).sort( ( [ first ], [ second ] ) => rank( first ) - rank( second ) ).map( ( [ status, count ] ) => ( {
					value: status,
					label: props.statusLabels?.[ status ] ?? props.statusLabel?.( status ) ?? status.replace( /_/g, ' ' ).replace( /^./, ( letter ) => letter.toUpperCase() ),
					count,
				} ) ),
		  ]
		: [];

	const csvColumns =
		props.csvColumns ??
		( ! props.exportable
			? {}
			: Object.fromEntries(
			Object.entries( columns )
				.filter( ( [ key ] ) => rows.some( ( row ) => [ 'string', 'number' ].includes( typeof ( row as Record< string, unknown > )[ key ] ) ) )
				.map( ( [ key, column ] ) => [ key, { label: column.label, value: ( row: T ) => ( row as Record< string, unknown > )[ key ] as string | number } ] )
		  ) );

	const csvName = `vulocart-${ plural.toLowerCase().replace( /\s+/g, '-' ) }`;
	const hasCsv = Object.keys( csvColumns ).length > 0;
	const exportMatching = () => downloadCsv( csvColumns, table.matching, csvName );

	// Export and Add sit in the page header, like the Products list: Export first, then the page's own control, then
	// Add. A list inside a Settings tab (`inlineAdd`) has no header, so its Export stays in the table toolbar.
	// Nothing to export from an empty list.
	const showExport = hasCsv && ! props.inlineAdd && rows.length > 0;
	const showAdd = canAdd && ! props.inlineAdd;

	useHeaderNode(
		showExport || showAdd || props.headerContent ? (
			<div className="vulocart-header-actions">
				{ showExport && headerButtons( [ { text: __( 'Export', 'vulocart' ), icon: 'download', color: 'purple', onClick: exportMatching } ] ) }
				{ props.headerContent }
				{ showAdd && headerButtons( [ { text: addLabel, icon: 'plus', onClick: openAdd } ] ) }
			</div>
		) : null
	);

	const confirmBulkDelete = () => {
		const ids = bulkDeleteIds;
		setBulkDeleteIds( [] );

		Promise.all( ids.map( ( id ) => client.delete( `${ path }/${ id }` ) ) )
			.then( () => notify( 'success', `${ plural } ${ __( 'deleted.', 'vulocart' ) }`, noticeKey ) )
			.catch( () => notify( 'error', `${ __( 'Could not delete some', 'vulocart' ) } ${ plural.toLowerCase() }.`, noticeKey ) )
			.finally( load );
	};

	const bulkActions = [
		...( props.bulkActions ?? [] ).map( ( { label, value } ) => ( { label, value } ) ),
		...( canDelete ? [ { label: __( 'Delete', 'vulocart' ), value: 'delete' } ] : [] ),
	];

	const applyBulkAction = ( action: string, ids: Array< number | string > ) => {
		if ( ! ids.length ) {
			return;
		}

		if ( 'delete' === action ) {
			setBulkDeleteIds( ids );
			return;
		}

		props.bulkActions?.find( ( candidate ) => candidate.value === action )?.onApply( ids, load );
	};

	const save = () => {
		// Say what is missing instead of leaving a dead button.
		const missing = missingFields();

		if ( missing.length > 0 ) {
			notify( 'error', `${ __( 'Please fill in:', 'vulocart' ) } ${ missing.map( ( field ) => field.label ).join( ', ' ) }.`, noticeKey );

			return;
		}

		const payload = toPayload( form, null !== editingId );

		setIsSaving( true );

		const request = editingId ? client[ updateMethod ]( `${ path }/${ editingId }`, payload ) : client.post( path, payload );

		request
			.then( () => {
				notify( 'success', `${ singular } ${ __( 'saved.', 'vulocart' ) }`, noticeKey );
				setIsFormOpen( false );
				load();
			} )
			.catch( ( error ) =>
				notify( 'error', error?.response?.data?.message || `${ __( 'Could not save this', 'vulocart' ) } ${ singular.toLowerCase() }.`, noticeKey )
			)
			.finally( () => setIsSaving( false ) );
	};

	const confirmDelete = () => {
		if ( ! deleteTarget ) {
			return;
		}

		const row = deleteTarget;
		setDeleteTarget( null );

		client
			.delete( `${ path }/${ row.id }` )
			.then( () => {
				notify( 'success', `${ singular } ${ __( 'deleted.', 'vulocart' ) }`, noticeKey );
				load();
			} )
			.catch( () => notify( 'error', `${ __( 'Could not delete this', 'vulocart' ) } ${ singular.toLowerCase() }.`, noticeKey ) );
	};

	const setValue = ( key: string, value: FormValue ) => setForm( ( current ) => ( { ...current, [ key ]: value } ) );

	const renderControl = ( field: FieldDef ) => {
		const value = form[ field.key ];

		if ( 'custom' === field.type ) {
			return field.render?.( String( value ?? '' ), ( next ) => setValue( field.key, next ) );
		}

		if ( 'toggle' === field.type ) {
			return (
				<MultiCheckboxInput
					look="toggle"
					type="checkbox"
					modules={ [] }
					value={ value ? [ field.key ] : [] }
					onChange={ ( event: unknown ) => setValue( field.key, Array.isArray( event ) && event.length > 0 ) }
					options={ [ { key: field.key, value: field.key } ] }
				/>
			);
		}

		const options = 'function' === typeof field.options ? field.options( form ) : field.options ?? [];

		if ( 'multiselect' === field.type ) {
			return (
				<SelectInput
					type={ field.creatable ? 'creatable-multi' : 'multi-select' }
					name={ field.key }
					options={ options }
					placeholder={ field.placeholder }
					value={ Array.isArray( value ) ? ( value as string[] ) : [] }
					onChange={ ( next ) => setValue( field.key, Array.isArray( next ) ? next : [ next ].filter( Boolean ) ) }
				/>
			);
		}

		if ( 'select' === field.type ) {
			return (
				<SelectInput
					type="single-select"
					name={ field.key }
					options={ options }
					value={ String( value ?? '' ) }
					onChange={ ( next ) => setValue( field.key, next as string ) }
				/>
			);
		}

		if ( 'textarea' === field.type ) {
			return <TextAreaInput id={ field.key } name={ field.key } value={ String( value ?? '' ) } onChange={ ( next ) => setValue( field.key, String( next ) ) } />;
		}

		return (
			<TextInput
				id={ field.key }
				name={ field.key }
				type={ 'datetime' === field.type ? 'datetime-local' : field.type }
				placeholder={ field.placeholder }
				value={ String( value ?? '' ) }
				onChange={ ( next ) => setValue( field.key, field.upper ? String( next ).toUpperCase() : String( next ) ) }
			/>
		);
	};

	const actions = [
		...rowActions.map( ( action ) => ( {
			label: action.label,
			icon: action.icon,
			type: action.primary ? 'button' : undefined,
			menu: action.menu,
			color: 'text-purple',
			hidden: action.hidden,
			onClick: ( row: T ) => action.onClick( row, load ),
		} ) ),
		...( canEdit ? [ { label: __( 'Edit', 'vulocart' ), icon: 'edit', onClick: ( row: T ) => openEdit( row ) } ] : [] ),
		...( canDelete ? [ { label: __( 'Delete', 'vulocart' ), icon: 'delete', hidden: 'function' === typeof canDelete ? ( row: T ) => ! canDelete( row ) : undefined, onClick: ( row: T ) => setDeleteTarget( row ) } ] : [] ),
	];

	/** What a click on a row's name opens: its details when it has them, else its edit form. */
	const opener = ( row: T ) => {
		const view = rowActions.find( ( action ) => 'eye' === action.icon && ! action.hidden?.( row ) );

		if ( view ) {
			return () => view.onClick( row, load );
		}

		return canEdit ? () => openEdit( row ) : null;
	};

	const headers = {
		...Object.fromEntries(
			Object.entries( columns ).map( ( [ key, column ], index ) => [
				key,
				{
					...column,
					render: ( row: T ) => (
						<RowOpenContext.Provider value={ 0 === index ? opener( row ) : null }>{ column.render( row, load, () => openEdit( row ) ) }</RowOpenContext.Provider>
					),
				},
			] )
		),
		...( actions.length ? { actions: { label: __( 'Actions', 'vulocart' ), type: 'action', actions } } : {} ),
	};

	const isRequired = ( field: FieldDef ) => 'toggle' !== field.type && ( field.required || field.key === fields[ 0 ].key );
	const missingFields = () =>
		fields.filter( ( field ) => {
			const value = form[ field.key ];
			const empty = Array.isArray( value ) ? 0 === value.length : '' === String( value ?? '' ).trim();

			return isRequired( field ) && ! field.hidden?.( form, null !== editingId ) && empty;
		} );

	return (
		<ContainerComponent general>
			{ ! ( canAdd && props.inlineAdd && rows.length > 0 ) && props.children }
			{ /* The table brings its own panel, like the Products list - only the empty state sits in a card. */ }
			{ canAdd && props.inlineAdd && rows.length > 0 && (
				<div className="vulocart-resource-toolbar">
					<div className="vulocart-resource-toolbar-info">{ props.children }</div>
					<ButtonInput buttons={ { text: addLabel, icon: 'plus', onClick: openAdd } } />
				</div>
			) }
			{ ! isLoading && 0 === rows.length ? (
				<CardComponent>
					{ /* The page header already has the Add button; only a list inside a Settings tab needs its own. */ }
					<ModuleGuardComponent
						icon={ icon }
						title={ `${ __( 'No', 'vulocart' ) } ${ plural.toLowerCase() } ${ __( 'yet', 'vulocart' ) }` }
						desc={ emptyDesc }
						{ ...( canAdd && props.inlineAdd ? { buttonText: addLabel, onButtonClick: openAdd } : {} ) }
					/>
				</CardComponent>
			) : (
				<TableCard
					showMenu={ false }
					headers={ headers }
					rows={ table.rows }
					ids={ table.rows.map( ( row ) => row.id ) }
					totalRows={ table.total }
					isLoading={ isLoading }
					search={ { placeholder: props.searchPlaceholder ?? `${ __( 'Search', 'vulocart' ) } ${ plural.toLowerCase() }…` } }
					onQueryUpdate={ table.onQueryUpdate }
					{ ...( props.statusOf ? { categoryCounts: statusCounts, activeCategory: 'all' } : {} ) }
					{ ...( props.filters?.length
						? { filters: props.filters.map( ( filter ) => ( { key: filter.key, label: filter.label, type: 'select', size: 4, options: filter.options } ) ) }
						: {} ) }
					{ ...( bulkActions.length
						? {
								bulkActions,
								onBulkActionApply: ( action: string, ids: Array< number | string > ) => applyBulkAction( action, ids ),
						  }
						: {} ) }
					{ ...( hasCsv
						? {
								...( props.inlineAdd ? { buttonActions: [ { label: __( 'Export CSV', 'vulocart' ), icon: 'download', onClickWithQuery: exportMatching } ] } : {} ),
								onSelectCsvDownloadApply: ( ids: Array< number | string > ) =>
									downloadCsv( csvColumns, rows.filter( ( row ) => ids.includes( row.id ) ), csvName ),
						  }
						: {} ) }
					// TableCard words the search and filter cases itself ("No coupons match …").
					emptyMessage={ sprintf( /* translators: %s: what the list holds, plural, e.g. "coupons". */ __( 'No %s yet', 'vulocart' ), plural.toLowerCase() ) }
					noun={ plural.toLowerCase() }
				/>
			) }

			<PopupComponent
				open={ isFormOpen }
				onClose={ () => setIsFormOpen( false ) }
				width={ 30 }
				height="auto"
				position="lightbox"
				header={ {
					icon,
					title: `${ editingId ? __( 'Edit', 'vulocart' ) : __( 'Add', 'vulocart' ) } ${ singular.toLowerCase() }`,
				} }
				footer={
					<ButtonInput
						buttons={ [
							{ text: __( 'Cancel', 'vulocart' ), color: 'purple', onClick: () => setIsFormOpen( false ), disabled: isSaving },
							{
								text: isSaving ? __( 'Saving…', 'vulocart' ) : __( 'Save', 'vulocart' ),
								icon: 'check',
								onClick: save,
								disabled: isSaving,
							},
						] }
					/>
				}
			>
				<div className="vulocart-resource-form">
					<FormGroupWrapperComponent>
						{ fields
							.filter( ( field ) => ! field.hidden?.( form, null !== editingId ) )
							.map( ( field ) => (
								<FormGroupComponent key={ field.key } label={ isRequired( field ) ? `${ field.label } *` : field.label } htmlFor={ field.key }>
									{ renderControl( field ) }
									{ field.hint && <div className="settings-metabox-description">{ field.hint }</div> }
								</FormGroupComponent>
							) ) }
						{ props.renderExtra?.( form, setValue ) }
					</FormGroupWrapperComponent>
				</div>
			</PopupComponent>

			<ConfirmPopup
				open={ !! deleteTarget }
				title={ `${ __( 'Delete', 'vulocart' ) } ${ singular.toLowerCase() }` }
				message={ props.deleteMessage ?? __( 'This cannot be undone.', 'vulocart' ) }
				onConfirm={ confirmDelete }
				onCancel={ () => setDeleteTarget( null ) }
			/>

			<ConfirmPopup
				open={ bulkDeleteIds.length > 0 }
				title={ `${ __( 'Delete', 'vulocart' ) } ${ bulkDeleteIds.length } ${ plural.toLowerCase() }` }
				message={ __( 'The selected items will be deleted. This cannot be undone.', 'vulocart' ) }
				onConfirm={ confirmBulkDelete }
				onCancel={ () => setBulkDeleteIds( [] ) }
			/>
		</ContainerComponent>
	);
}

export default ResourceList;
