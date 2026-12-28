/* global vulocartLocalizer */
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { ButtonInput } from '@zyra/inputs';
import './migration.scss';

interface Step {
	id: string;
	label: string;
	total: number;
	migrated: number;
}

interface Source {
	id: string;
	label: string;
	steps: Step[];
	/** Records not migrated yet. */
	count: number;
	migrated: number;
	/** Settings to change before migrating (currency, tax). */
	notices: string[];
	/** What stops working once the old plugin is deactivated. */
	keep: string[];
	/** The old plugin's basename while it is active, else ''. */
	plugin_file: string;
}

interface Batch {
	migrated: number;
	skipped: number;
	warnings: string[];
	errors: string[];
	done: boolean;
	next_page: number | null;
}

interface Report {
	migrated: number;
	warnings: string[];
	errors: string[];
	failed: string | null;
}

const api = ( path: string ) => getApiLink( vulocartLocalizer, path );
const headers = () => ( { 'X-WP-Nonce': vulocartLocalizer.nonce } );

const left = ( step: Step ) => Math.max( 0, step.total - step.migrated );

/** The error message of a failed request. */
const messageOf = ( error: unknown ) =>
	( axios.isAxiosError( error ) && ( error.response?.data as { message?: string } | undefined )?.message ) || __( 'The request failed. Check your connection and try again.', 'vulocart' );

/**
 * VuloCart → Dashboard: offers to copy another store plugin's data (WooCommerce, Easy Digital Downloads, SureCart) into VuloCart, then to deactivate
 * that plugin. The same flow as VuloForm's "Bring your forms into VuloForm" banner, except that a store is migrated
 * step by step (categories, products, coupons, customers, orders) and each step in batches, so this card drives
 * `POST /migration/run` until every step is done and shows how far it got.
 *
 * Running it again is safe: what was migrated before is skipped (classes/Migration/AbstractMigrator.php).
 */
export function MigrationCard() {
	const [ sources, setSources ] = useState< Source[] >( [] );
	const [ running, setRunning ] = useState< { step: string; done: number; total: number } | null >( null );
	const [ report, setReport ] = useState< Report | null >( null );
	const [ isDeactivating, setIsDeactivating ] = useState( false );
	const [ deactivated, setDeactivated ] = useState< string | null >( null );

	const load = () =>
		axios
			.get< { data: Source[] } >( api( 'migration/sources' ), { headers: headers() } )
			.then( ( response ) => setSources( response.data.data ) )
			.catch( () => {} );

	useEffect( () => {
		load();
	}, [] );

	const migrate = async ( source: Source ) => {
		const result: Report = { migrated: 0, warnings: [], errors: [], failed: null };
		// Progress counts records read, over the steps that still have something to migrate.
		const steps = source.steps.filter( ( step ) => left( step ) > 0 );
		const total = steps.reduce( ( sum, step ) => sum + step.total, 0 );
		let done = 0;

		setReport( null );

		try {
			for ( const step of steps ) {
				let page: number | null = 1;
				let read = 0;

				setRunning( { step: step.label, done, total } );

				while ( page ) {
					const { data }: { data: Batch } = await axios.post< Batch >( api( 'migration/run' ), { source: source.id, step: step.id, page }, { headers: headers() } );

					result.migrated += data.migrated;
					result.warnings.push( ...data.warnings );
					result.errors.push( ...data.errors );

					read += data.migrated + data.skipped + data.errors.length;
					setRunning( { step: step.label, done: done + Math.min( read, step.total ), total } );

					page = data.done ? null : data.next_page;
				}

				done += step.total;
			}
		} catch ( error ) {
			result.failed = messageOf( error );
		}

		setRunning( null );
		setReport( result );
		load();
	};

	const deactivate = ( source: Source ) => {
		if ( ! window.confirm( sprintf( /* translators: %s: plugin name, e.g. WooCommerce. */ __( 'Deactivate %s? Its pages, such as the shop and checkout, stop working, and its data stays in the database. You can activate it again from Plugins.', 'vulocart' ), source.label ) ) ) {
			return;
		}

		setIsDeactivating( true );

		axios
			.post( api( 'migration/deactivate-source' ), { source: source.id }, { headers: headers() } )
			.then( () => {
				setDeactivated( source.label );
				load();
			} )
			.catch( ( error ) => setReport( { migrated: 0, warnings: [], errors: [], failed: messageOf( error ) } ) )
			.finally( () => setIsDeactivating( false ) );
	};

	// With two old plugins, first the one that still holds something.
	const source = sources.find( ( item ) => item.count > 0 ) || sources.find( ( item ) => item.migrated > 0 && item.plugin_file );

	if ( deactivated && ! source ) {
		return (
			<section className="vcd-card vcm is-done" aria-live="polite">
				<div className="vcm-in">
					<i className="adminfont-check vcm-icon" aria-hidden="true" />
					<div>
						<h2>{ sprintf( /* translators: %s: plugin name. */ __( '%s is deactivated', 'vulocart' ), deactivated ) }</h2>
						<p className="vcm-text">{ __( 'Your store now runs on VuloCart.', 'vulocart' ) }</p>
					</div>
				</div>
			</section>
		);
	}

	if ( ! source ) {
		return null;
	}

	const pending = source.steps.filter( ( step ) => left( step ) > 0 );
	const isComplete = 0 === source.count;
	const notices = [ ...( isComplete ? [] : source.notices ), ...source.keep ];
	const percent = running && running.total ? Math.round( ( running.done / running.total ) * 100 ) : 0;

	return (
		<section className={ `vcd-card vcm${ isComplete ? ' is-done' : '' }` } aria-labelledby="vcm-title">
			<div className="vcm-in">
				<i className={ `${ isComplete ? 'adminfont-check' : 'adminfont-migration' } vcm-icon` } aria-hidden="true" />
				<div className="vcm-main">
					{ isComplete ? (
						<>
							<h2 id="vcm-title">{ __( 'Migration complete', 'vulocart' ) }</h2>
							<p className="vcm-text">
								{ sprintf(
									source.keep.length > 0
										? /* translators: %s: plugin name, e.g. WooCommerce. */
										  __( 'Your %s store is in VuloCart too. Check a few products and orders.', 'vulocart' )
										: /* translators: %s: plugin name, e.g. WooCommerce. */
										  __( 'Your %s store is in VuloCart too. Check a few products and orders, then you can deactivate it.', 'vulocart' ),
									source.label
								) }
							</p>
						</>
					) : (
						<>
							<h2 id="vcm-title">{ sprintf( /* translators: %s: plugin name, e.g. WooCommerce. */ __( 'Bring your %s store into VuloCart', 'vulocart' ), source.label ) }</h2>
							<p className="vcm-text">
								{ sprintf(
									/* translators: %s: plugin name. */
									__( 'Migrating copies these into VuloCart; %s stays untouched, and anything migrated before is skipped.', 'vulocart' ),
									source.label
								) }
							</p>
							<ul className="vcm-steps">
								{ pending.map( ( step ) => (
									<li key={ step.id } className={ running?.step === step.label ? 'is-current' : '' }>
										<span>{ step.label }</span>
										<b className="vcd-num">{ left( step ) }</b>
									</li>
								) ) }
							</ul>
						</>
					) }

					{ notices.length > 0 && (
						<ul className="vcm-notices">
							{ notices.map( ( notice ) => (
								<li key={ notice }>
									<i className="adminfont-error" aria-hidden="true" />
									{ notice }
								</li>
							) ) }
						</ul>
					) }

					{ running && (
						<div className="vcm-progress" role="status">
							<span className="vcm-bar" aria-hidden="true">
								<i style={ { width: `${ Math.max( 2, percent ) }%` } } />
							</span>
							<span className="vcd-muted">
								{ sprintf(
									/* translators: 1: step, e.g. "Products", 2: percent done. */
									__( 'Migrating %1$s… %2$d%%', 'vulocart' ),
									running.step,
									percent
								) }
							</span>
						</div>
					) }

					{ report && <MigrationReport report={ report } /> }
				</div>

				<div className="vcm-actions">
					{ isComplete ? (
						source.plugin_file && (
							<ButtonInput wrapperClass="is-inline" buttons={ { text: isDeactivating ? __( 'Deactivating…', 'vulocart' ) : sprintf( /* translators: %s: plugin name. */ __( 'Deactivate %s', 'vulocart' ), source.label ), color: 'purple', onClick: () => deactivate( source ), disabled: isDeactivating } } />
						)
					) : (
						<ButtonInput wrapperClass="is-inline" buttons={ { text: running ? __( 'Migrating…', 'vulocart' ) : report?.failed ? __( 'Continue', 'vulocart' ) : __( 'Migrate now', 'vulocart' ), onClick: () => migrate( source ), disabled: !! running } } />
					) }
				</div>
			</div>
		</section>
	);
}

/** What the last run did, and what to check by hand. */
function MigrationReport( { report }: { report: Report } ) {
	return (
		<div className="vcm-report" aria-live="polite">
			{ report.migrated > 0 && (
				<p className="vcm-good">{ sprintf( /* translators: %d: number of records. */ _n( '%d record migrated.', '%d records migrated.', report.migrated, 'vulocart' ), report.migrated ) }</p>
			) }
			{ report.failed && (
				<p className="vcm-bad">
					{ report.failed } { __( 'Click Continue to carry on where it stopped.', 'vulocart' ) }
				</p>
			) }
			{ report.errors.length > 0 && (
				<details className="vcm-list is-bad" open>
					<summary>{ sprintf( /* translators: %d: number of records. */ _n( '%d record could not be migrated', '%d records could not be migrated', report.errors.length, 'vulocart' ), report.errors.length ) }</summary>
					<ul>
						{ report.errors.map( ( error, index ) => (
							<li key={ index }>{ error }</li>
						) ) }
					</ul>
				</details>
			) }
			{ report.warnings.length > 0 && (
				<details className="vcm-list">
					<summary>{ sprintf( /* translators: %d: number of notes. */ _n( '%d thing to check', '%d things to check', report.warnings.length, 'vulocart' ), report.warnings.length ) }</summary>
					<ul>
						{ report.warnings.map( ( warning, index ) => (
							<li key={ index }>{ warning }</li>
						) ) }
					</ul>
				</details>
			) }
		</div>
	);
}
