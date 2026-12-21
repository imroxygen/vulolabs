/* global vulopilotAppLocalizer */
import React, { useEffect, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { getApiLink, getApiResponse, sendApiResponse } from '@zyra/core';
import { NoticeManager, PopupComponent } from '@zyra/components';
import { ButtonInput, SelectInput } from '@zyra/inputs';
import ShowProPopup from '../Popup/Popup';
import { useSetting } from '../../contexts/SettingContext';
import { formatWpDate } from '../../services/formatWpDate';
import FieldError from '../FieldError/FieldError';
import {
	useGoogleServicesConnection,
	GoogleServicesStatus,
} from '../../services/useGoogleServicesConnection';

interface GscSite {
	site_url: string;
	permission_level: string;
}

interface Ga4Property {
	property_id: string;
	property_name: string;
}

interface Ga4Account {
	account_id: string;
	account_name: string;
	properties: Ga4Property[];
}

interface Ga4DataStream {
	data_stream_id: string;
	display_name: string;
	measurement_id: string;
}

interface AdSenseAccount {
	account_id: string;
	display_name: string;
}

interface GtmAccount {
	account_id: string;
	account_name: string;
}

interface GtmContainer {
	container_id: string;
	container_name: string;
	public_id: string;
}

interface TestResults {
	search_console: boolean;
	analytics: boolean;
	adsense: boolean;
	tag_manager: boolean;
}

const nonceHeaders = { headers: { 'X-WP-Nonce': vulopilotAppLocalizer.nonce } };

const BENEFITS = [
	__( 'Verify site ownership on Google Search Console in a single click.', 'vulopilot' ),
	__( 'See real Search Console properties without leaving your WP dashboard.', 'vulopilot' ),
	__( 'Set up Google Analytics (GA4) tracking without another 3rd-party plugin.', 'vulopilot' ),
	__( 'Read your real AdSense account, if this site has one.', 'vulopilot' ),
	__( 'Connect Google Tag Manager and install a container without pasting its ID in by hand.', 'vulopilot' ),
];

const TEST_RESULT_LABEL: Record<keyof TestResults, string> = {
	search_console: __( 'Search Console', 'vulopilot' ),
	analytics: __( 'Analytics', 'vulopilot' ),
	adsense: __( 'AdSense', 'vulopilot' ),
	tag_manager: __( 'Tag Manager', 'vulopilot' ),
};

interface GoogleServiceCardProps {
	icon: string;
	title: string;
	desc: string;
	isConnected: boolean;
	statusLines: React.ReactNode;
	manageLabel: string;
	onManage: () => void;
	isMenuOpen: boolean;
	onToggleMenu: () => void;
	onTest: () => void;
	onDisconnect: () => void;
	isDisconnecting: boolean;
	isExpanded: boolean;
	children?: React.ReactNode;
}

/** One Google service row: summary on top, setup panel below when expanded. */
const GoogleServiceCard = ( {
	icon,
	title,
	desc,
	isConnected,
	statusLines,
	manageLabel,
	onManage,
	isMenuOpen,
	onToggleMenu,
	onTest,
	onDisconnect,
	isDisconnecting,
	isExpanded,
	children,
}: GoogleServiceCardProps ) => (
	<div className={ `gsc-card${ isExpanded ? ' is-expanded' : '' }${ isConnected ? ' is-connected' : '' }` }>
		<div className="gsc-card-row">
			<span className="gsc-card-icon">
				<i className={ `adminfont-${ icon }` } />
			</span>

			<div className="gsc-card-main">
				<div className="gsc-card-title">
					{ title }
					<span className={ `gsc-status-pill ${ isConnected ? 'is-on' : 'is-off' }` }>
						<span className="gsc-status-dot" />
						{ isConnected ? __( 'Connected', 'vulopilot' ) : __( 'Setup needed', 'vulopilot' ) }
					</span>
				</div>
				<div className="gsc-card-desc">{ desc }</div>
				<div className="gsc-card-meta">{ statusLines }</div>
			</div>

			<div className="gsc-card-actions">
				<ButtonInput
					buttons={ {
						text: isExpanded ? __( 'Close', 'vulopilot' ) : manageLabel,
						icon: isExpanded ? undefined : isConnected ? 'setting' : undefined,
						color: isConnected || isExpanded ? 'border-purple' : undefined,
						onClick: onManage,
					} }
				/>
				<div className="gsc-service-menu">
					<button
						type="button"
						className="gsc-icon-button"
						onClick={ onToggleMenu }
						aria-label={ __( 'More actions', 'vulopilot' ) }
						aria-expanded={ isMenuOpen }
					>
						<i className="adminfont-more-vertical" />
					</button>
					{ isMenuOpen && (
						<div className="gsc-service-menu-dropdown">
							<button type="button" onClick={ onTest }>
								{ __( 'Test connection', 'vulopilot' ) }
							</button>
							{ isConnected && (
								<button type="button" className="is-destructive" onClick={ onDisconnect } disabled={ isDisconnecting }>
									{ isDisconnecting ? __( 'Disconnecting…', 'vulopilot' ) : __( 'Disconnect', 'vulopilot' ) }
								</button>
							) }
						</div>
					) }
				</div>
			</div>
		</div>

		{ isExpanded && <div className="gsc-card-panel">{ children }</div> }
	</div>
);

/** Labelled field wrapper for the setup panels. */
const GscField = ( { label, children }: { label: string; children: React.ReactNode } ) => (
	<div className="gsc-field">
		<span className="gsc-field-label">{ label }</span>
		{ children }
	</div>
);

/** Empty/info state inside a setup panel. */
const GscEmpty = ( { icon = 'info', children }: { icon?: string; children: React.ReactNode } ) => (
	<div className="gsc-empty">
		<i className={ `adminfont-${ icon }` } />
		<span>{ children }</span>
	</div>
);

/**
 * A real on/off switch (track + thumb + "On"/"Off" text), not zyra's `ToggleInput` -
 * for a lone checkbox, its checked/unchecked states only differ by a faint shadow,
 * which reads as an inert button rather than something that just changed state.
 */
const GscSwitch = ( {
	label,
	checked,
	onChange,
}: {
	label: string;
	checked: boolean;
	onChange: () => void;
} ) => (
	<label className="gsc-switch-row">
		<span className={ `gsc-switch${ checked ? ' is-on' : '' }` }>
			<input type="checkbox" role="switch" checked={ checked } onChange={ onChange } />
			<span className="gsc-switch-track">
				<span className="gsc-switch-thumb" />
			</span>
		</span>
		<span className="gsc-switch-label">
			{ label }
			<span className="gsc-switch-state">{ checked ? __( 'On', 'vulopilot' ) : __( 'Off', 'vulopilot' ) }</span>
		</span>
	</label>
);

/** Settings → Connections → Google Services. */
const GoogleServicesPanel = () => {
	const { setting, updateSetting } = useSetting();

	const {
		status,
		setStatus,
		isLoading,
		isConnecting,
		isDisconnecting,
		connectError,
		connect: handleConnect,
		disconnect: handleDisconnect,
	} = useGoogleServicesConnection( 'settings' );

	const [ testResults, setTestResults ] = useState<TestResults | null>( null );

	const [ gscSites, setGscSites ] = useState<GscSite[] | null>( null );
	const [ ga4Accounts, setGa4Accounts ] = useState<Ga4Account[] | null>( null );
	const [ ga4Streams, setGa4Streams ] = useState<Ga4DataStream[] | null>( null );
	const [ adsenseAccounts, setAdsenseAccounts ] = useState<AdSenseAccount[] | null>( null );
	const [ gtmAccounts, setGtmAccounts ] = useState<GtmAccount[] | null>( null );
	const [ gtmContainers, setGtmContainers ] = useState<GtmContainer[] | null>( null );

	const [ selectedAccountId, setSelectedAccountId ] = useState( '' );
	const [ selectedPropertyId, setSelectedPropertyId ] = useState( '' );
	const [ selectedGtmAccountId, setSelectedGtmAccountId ] = useState( '' );

	const [ expandedCard, setExpandedCard ] = useState<string | null>( null );
	const [ openMenu, setOpenMenu ] = useState<string | null>( null );
	const panelRef = useRef<HTMLDivElement>( null );

	// react-select's own text input has no `name`/`autocomplete` of its own, so a password
	// manager guesses from the visible "Account"/"Container" labels next to it and rewrites
	// the input's real `type` to "password" (masked dots) - blocking autofill isn't enough,
	// since that's a request the extension can ignore; the `type` it set has to be undone.
	// None of these are real form fields - every value here is written via onChange, not
	// submitted - so autofill is never wanted.
	useEffect( () => {
		const root = panelRef.current;

		if ( ! root ) {
			return;
		}

		const delockInput = ( input: HTMLInputElement ) => {
			if ( 'password' === input.type ) {
				input.type = 'text';
			}

			input.setAttribute( 'autocomplete', 'off' );
			input.setAttribute( 'data-lpignore', 'true' );
			input.setAttribute( 'data-1p-ignore', 'true' );
			input.setAttribute( 'data-bwignore', 'true' );
		};

		root.querySelectorAll( 'input' ).forEach( delockInput );

		// A password manager can rewrite `type` again after its own scan runs, asynchronously,
		// after this effect already ran once - keep correcting it for as long as the panel exists.
		// Also covers inputs that don't exist yet (e.g. a card's picker only mounts once expanded).
		const observer = new MutationObserver( ( mutations ) => {
			mutations.forEach( ( mutation ) => {
				if ( 'attributes' === mutation.type && mutation.target instanceof HTMLInputElement ) {
					delockInput( mutation.target );
					return;
				}

				mutation.addedNodes.forEach( ( node ) => {
					if ( ! ( node instanceof Element ) ) {
						return;
					}

					if ( node instanceof HTMLInputElement ) {
						delockInput( node );
					}

					node.querySelectorAll?.( 'input' ).forEach( delockInput );
				} );
			} );
		} );

		observer.observe( root, {
			attributes: true,
			attributeFilter: [ 'type' ],
			childList: true,
			subtree: true,
		} );

		return () => observer.disconnect();
	}, [] );
	/**
	 * Shown via the `confirmMode` popup below instead of `window.confirm()`. `'all'` confirms the
	 * shared account disconnect; any other value confirms unlinking just that one service.
	 */
	const [ confirmDisconnectTarget, setConfirmDisconnectTarget ] = useState<null | 'all' | keyof TestResults>( null );
	const [ disconnectingService, setDisconnectingService ] = useState<keyof TestResults | null>( null );

	const installTrackingCode = ( ( setting.ga_install_tracking_code as string[] ) || [] ).length > 0;
	const anonymizeIp = ( ( setting.ga_anonymize_ip as string[] ) || [] ).length > 0;
	const selfHostedJs = ( ( setting.ga_self_hosted_js as string[] ) || [] ).length > 0;
	const excludeLoggedInUsers = ( ( setting.ga_exclude_logged_in_users as string[] ) || [] ).length > 0;
	const gtmInstallTrackingCode = ( ( setting.gtm_install_tracking_code as string[] ) || [] ).length > 0;

	const toggleSetting = ( key: string, isOn: boolean ) => {
		const newValue = isOn ? [] : [ key ];
		updateSetting( key, newValue );
		sendApiResponse( vulopilotAppLocalizer, getApiLink( vulopilotAppLocalizer, 'settings' ), {
			setting: { [ key ]: newValue },
		} );
	};

	// Once connected, real per-service pickers load their own real data.
	useEffect( () => {
		if ( ! status?.connected ) {
			return;
		}

		if ( null === gscSites && ! status.search_console_site ) {
			getApiResponse<GscSite[]>(
				getApiLink( vulopilotAppLocalizer, 'google-services/search-console-sites' ),
				nonceHeaders
			).then( ( response ) => setGscSites( response ?? [] ) );
		}

		if ( null === ga4Accounts ) {
			getApiResponse<Ga4Account[]>(
				getApiLink( vulopilotAppLocalizer, 'google-services/analytics-accounts' ),
				nonceHeaders
			).then( ( response ) => {
				setGa4Accounts( response ?? [] );
				if ( status.ga4_account_id ) {
					setSelectedAccountId( status.ga4_account_id );
					setSelectedPropertyId( status.ga4_property_id );
				}
			} );
		}

		if ( null === adsenseAccounts ) {
			getApiResponse<AdSenseAccount[]>(
				getApiLink( vulopilotAppLocalizer, 'google-services/adsense-accounts' ),
				nonceHeaders
			).then( ( response ) => setAdsenseAccounts( response ?? [] ) );
		}

		if ( null === gtmAccounts && ! status.gtm_container_id ) {
			getApiResponse<GtmAccount[]>(
				getApiLink( vulopilotAppLocalizer, 'google-services/gtm-accounts' ),
				nonceHeaders
			).then( ( response ) => {
				if ( null === response ) {
					NoticeManager.add( {
						uniqueKey: 'vulopilot-gtm-accounts-failed',
						type: 'error',
						position: 'float',
						message: __( 'Could not load your Google Tag Manager accounts. Please try again.', 'vulopilot' ),
					} );
				}
				setGtmAccounts( response ?? [] );
			} );
		}
	}, [ status?.connected ] );

	// Real containers load whenever the selected Tag Manager account changes.
	useEffect( () => {
		if ( ! selectedGtmAccountId ) {
			setGtmContainers( null );
			return;
		}

		getApiResponse<GtmContainer[]>(
			getApiLink(
				vulopilotAppLocalizer,
				`google-services/gtm-containers?account_id=${ encodeURIComponent( selectedGtmAccountId ) }`
			),
			nonceHeaders
		).then( ( response ) => {
			if ( null === response ) {
				NoticeManager.add( {
					uniqueKey: 'vulopilot-gtm-containers-failed',
					type: 'error',
					position: 'float',
					message: __( 'Could not load this account’s Tag Manager containers. Please try again.', 'vulopilot' ),
				} );
			}
			setGtmContainers( response ?? [] );
		} );
	}, [ selectedGtmAccountId ] );

	// Real data streams load whenever the selected property changes.
	useEffect( () => {
		if ( ! selectedPropertyId ) {
			setGa4Streams( null );
			return;
		}

		getApiResponse<Ga4DataStream[]>(
			getApiLink(
				vulopilotAppLocalizer,
				`google-services/analytics-data-streams?property_id=${ encodeURIComponent( selectedPropertyId ) }`
			),
			nonceHeaders
		).then( ( response ) => setGa4Streams( response ?? [] ) );
	}, [ selectedPropertyId ] );

	/** Opens the `confirmMode` popup for the shared account disconnect. */
	const disconnectAndResetPickers = () => {
		setConfirmDisconnectTarget( 'all' );
	};

	/** Opens the `confirmMode` popup for unlinking just one service. */
	const disconnectServiceConfirm = ( service: keyof TestResults ) => {
		setConfirmDisconnectTarget( service );
	};

	const GA_SETTING_KEYS = [ 'ga_install_tracking_code', 'ga_anonymize_ip', 'ga_self_hosted_js', 'ga_exclude_logged_in_users' ];
	const GTM_SETTING_KEYS = [ 'gtm_install_tracking_code' ];

	// The server already deleted these; clearing local state stops a later settings save from writing them back.
	const clearLocalSettings = ( keys: string[] ) => keys.forEach( ( key ) => updateSetting( key, [] ) );

	const confirmDisconnect = () => {
		setConfirmDisconnectTarget( null );

		handleDisconnect().then( () => {
			setGscSites( null );
			setGa4Accounts( null );
			setGa4Streams( null );
			setAdsenseAccounts( null );
			setGtmAccounts( null );
			setGtmContainers( null );
			setSelectedAccountId( '' );
			setSelectedPropertyId( '' );
			setSelectedGtmAccountId( '' );
			setTestResults( null );
			clearLocalSettings( [ ...GA_SETTING_KEYS, ...GTM_SETTING_KEYS ] );
		} );
		setOpenMenu( null );
	};

	/** Deletes one service's saved selection and settings - the shared Google login stays connected. */
	const confirmDisconnectService = ( service: keyof TestResults ) => {
		setConfirmDisconnectTarget( null );
		setOpenMenu( null );
		setDisconnectingService( service );

		sendApiResponse<GoogleServicesStatus>(
			vulopilotAppLocalizer,
			getApiLink( vulopilotAppLocalizer, 'google-services/disconnect-service' ),
			{ service }
		).then( ( response ) => {
			if ( response ) {
				setStatus( response );
			}

			if ( 'analytics' === service ) {
				setSelectedAccountId( '' );
				setSelectedPropertyId( '' );
				clearLocalSettings( GA_SETTING_KEYS );
			}

			if ( 'tag_manager' === service ) {
				setSelectedGtmAccountId( '' );
				clearLocalSettings( GTM_SETTING_KEYS );
			}
		} ).finally( () => setDisconnectingService( null ) );
	};

	const handleTestConnections = ( onlyService?: keyof TestResults ) => {
		getApiResponse<TestResults>(
			getApiLink( vulopilotAppLocalizer, 'google-services/test-connections' ),
			nonceHeaders
		).then( ( response ) => {
			if ( ! response ) {
				return;
			}

			setTestResults( response );

			if ( onlyService ) {
				NoticeManager.add( {
					uniqueKey: `gsc-test-${ onlyService }`,
					type: response[ onlyService ] ? 'success' : 'error',
					position: 'float',
					message: response[ onlyService ]
						? __( 'Connection OK.', 'vulopilot' )
						: __( 'This service isn’t responding - try reconnecting.', 'vulopilot' ),
				} );
			}
		} );
		setOpenMenu( null );
	};

	const handleSelectSite = ( siteUrl: string ) => {
		sendApiResponse<GoogleServicesStatus>(
			vulopilotAppLocalizer,
			getApiLink( vulopilotAppLocalizer, 'google-services/select-search-console-site' ),
			{ site_url: siteUrl }
		).then( ( response ) => {
			if ( response ) {
				setStatus( response );
			}
		} );
	};

	const handleSelectAdsense = ( accountId: string ) => {
		sendApiResponse<GoogleServicesStatus>(
			vulopilotAppLocalizer,
			getApiLink( vulopilotAppLocalizer, 'google-services/select-adsense-account' ),
			{ account_id: accountId }
		).then( ( response ) => {
			if ( response ) {
				setStatus( response );
			}
		} );
	};

	const handleSelectDataStream = ( dataStreamId: string ) => {
		if ( ! selectedAccountId || ! selectedPropertyId ) {
			return;
		}

		sendApiResponse<GoogleServicesStatus>(
			vulopilotAppLocalizer,
			getApiLink( vulopilotAppLocalizer, 'google-services/select-analytics-property' ),
			{
				account_id: selectedAccountId,
				property_id: selectedPropertyId,
				data_stream_id: dataStreamId,
			}
		).then( ( response ) => {
			if ( response ) {
				setStatus( response );
			}
		} );
	};

	const handleSelectGtmContainer = ( containerId: string ) => {
		if ( ! selectedGtmAccountId ) {
			return;
		}

		sendApiResponse<GoogleServicesStatus>(
			vulopilotAppLocalizer,
			getApiLink( vulopilotAppLocalizer, 'google-services/select-gtm-container' ),
			{ account_id: selectedGtmAccountId, container_id: containerId }
		).then( ( response ) => {
			if ( response ) {
				setStatus( response );
			}
		} );
	};

	const selectedAccount = ga4Accounts?.find( ( account ) => account.account_id === selectedAccountId );

	if ( isLoading || ! status ) {
		return (
			<div className="gsc-panel" aria-busy="true">
				{ [ 0, 1, 2 ].map( ( row ) => (
					<div key={ row } className="gsc-skeleton" />
				) ) }
			</div>
		);
	}

	if ( ! status.connected ) {
		return (
			<div className="gsc-panel">
				{ ! status.has_broker ? (
					<div className="gsc-connect-card is-unavailable">
						<span className="gsc-connect-icon">
							<i className="adminfont-error" />
						</span>
						<div className="gsc-connect-body">
							<div className="gsc-connect-title">{ __( 'Google Connect isn’t available yet', 'vulopilot' ) }</div>
							<p className="gsc-connect-desc">
								{ __(
									'This build doesn’t have a Google Cloud OAuth Client configured yet - that’s a one-time setup VuloLabs does, not something you configure. Flag if you’re seeing this on a real release.',
									'vulopilot'
								) }
							</p>
						</div>
					</div>
				) : (
					<div className="gsc-connect-card">
						<div className="gsc-connect-head">
							<span className="gsc-connect-icon">
								<i className="adminfont-google" />
							</span>
							<div className="gsc-connect-body">
								<div className="gsc-connect-title">{ __( 'Connect your Google account', 'vulopilot' ) }</div>
								<p className="gsc-connect-desc">
									{ __(
										'One sign-in covers Search Console, Analytics, AdSense and Tag Manager. Everything is processed and stored on your own site, and tokens are encrypted at rest.',
										'vulopilot'
									) }
								</p>
							</div>
							<div className="gsc-connect-cta">
								<ButtonInput
									buttons={ {
										text: isConnecting ? __( 'Redirecting…', 'vulopilot' ) : __( 'Connect Google Services', 'vulopilot' ),
										icon: 'google',
										onClick: handleConnect,
										disabled: isConnecting,
									} }
								/>
							</div>
						</div>

						<ul className="gsc-benefit-grid">
							{ BENEFITS.map( ( benefit ) => (
								<li key={ benefit }>
									<i className="adminfont-check" />
									<span>{ benefit }</span>
								</li>
							) ) }
						</ul>

						{ connectError && <FieldError variant="block">{ connectError }</FieldError> }
					</div>
				) }
			</div>
		);
	}

	const connectedSince = status.connected_at ? formatWpDate( status.connected_at ) : null;
	const connectedCount = [
		status.search_console_site,
		status.ga4_measurement_id,
		status.adsense_account_name,
		status.gtm_container_id,
	].filter( Boolean ).length;
	const connectedCountLabel = sprintf(
		/* translators: %d: number of Google services finished setting up, out of 4. */
		__( '%d of 4 services set up', 'vulopilot' ),
		connectedCount
	);

	return (
		<div className="gsc-panel" ref={ panelRef }>
			<div className="gsc-account-bar">
				<span className="gsc-account-icon">
					<i className="adminfont-google" />
				</span>
				<div className="gsc-account-info">
					<div className="gsc-account-title">
						{ __( 'Google account connected', 'vulopilot' ) }
						<span className="gsc-account-count">{ connectedCountLabel }</span>
					</div>
					{ connectedSince && (
						<div className="gsc-account-sub">
							{ __( 'Connected', 'vulopilot' ) } { connectedSince }
						</div>
					) }
				</div>
				<div className="gsc-account-actions">
					<button type="button" className="gsc-text-button" onClick={ () => handleTestConnections() }>
						<i className="adminfont-refresh" />
						{ __( 'Test all', 'vulopilot' ) }
					</button>
					<button type="button" className="gsc-text-button" onClick={ handleConnect } disabled={ isConnecting }>
						<i className="adminfont-google" />
						{ isConnecting ? __( 'Redirecting…', 'vulopilot' ) : __( 'Reconnect', 'vulopilot' ) }
					</button>
					<button
						type="button"
						className="gsc-text-button is-destructive"
						onClick={ disconnectAndResetPickers }
						disabled={ isDisconnecting }
					>
						<i className="adminfont-close" />
						{ isDisconnecting ? __( 'Disconnecting…', 'vulopilot' ) : __( 'Disconnect', 'vulopilot' ) }
					</button>
				</div>

				{ testResults && (
					<div className="gsc-test-results">
						{ ( [ 'search_console', 'analytics', 'adsense', 'tag_manager' ] as const ).map( ( key ) => (
							<span key={ key } className={ `gsc-test-chip ${ testResults[ key ] ? 'is-ok' : 'is-fail' }` }>
								<i className={ `adminfont-${ testResults[ key ] ? 'check' : 'close' }` } />
								{ TEST_RESULT_LABEL[ key ] }
							</span>
						) ) }
					</div>
				) }
			</div>

			<div className="gsc-card-list">
			<GoogleServiceCard
				icon="search-discovery"
				title={ __( 'Search Console', 'vulopilot' ) }
				desc={ __( "Monitor your site's search performance and indexing coverage.", 'vulopilot' ) }
				isConnected={ !! status.search_console_site }
				statusLines={
					status.search_console_site ? (
						<>
							<div>
								{ __( 'Property:', 'vulopilot' ) } <strong>{ status.search_console_site }</strong>
							</div>
							{ connectedSince && (
								<div className="desc">{ __( 'Connected:', 'vulopilot' ) } { connectedSince }</div>
							) }
						</>
					) : (
						<div className="desc">
							{ __( 'Choose a verified property to finish connecting Search Console.', 'vulopilot' ) }
						</div>
					)
				}
				manageLabel={ __( 'Manage Connection', 'vulopilot' ) }
				onManage={ () => setExpandedCard( expandedCard === 'gsc' ? null : 'gsc' ) }
				isMenuOpen={ openMenu === 'gsc' }
				onToggleMenu={ () => setOpenMenu( openMenu === 'gsc' ? null : 'gsc' ) }
				onTest={ () => handleTestConnections( 'search_console' ) }
				onDisconnect={ () => disconnectServiceConfirm( 'search_console' ) }
				isDisconnecting={ 'search_console' === disconnectingService }
				isExpanded={ expandedCard === 'gsc' }
			>
				{ status.search_console_site ? (
					<GscEmpty icon="check">
						{ __( 'Already connected. Disconnect and reconnect to choose a different property.', 'vulopilot' ) }
					</GscEmpty>
				) : (
					<GscField label={ __( 'Verified property', 'vulopilot' ) }>
						{ gscSites && 0 === gscSites.length && (
							<GscEmpty>
								{ __(
									'No verified Search Console properties found on this Google account. Verify this site in Search Console, then reopen this panel.',
									'vulopilot'
								) }
							</GscEmpty>
						) }
						{ ( null === gscSites || gscSites.length > 0 ) && (
							<SelectInput
								type="single-select"
								name="gsc_site"
								placeholder={ null === gscSites ? __( 'Loading…', 'vulopilot' ) : __( 'Select property', 'vulopilot' ) }
								value={ status.search_console_site }
								options={ ( gscSites ?? [] ).map( ( site ) => ( {
									label: `${ site.site_url } (${ site.permission_level })`,
									value: site.site_url,
								} ) ) }
								onChange={ ( value ) => handleSelectSite( value as string ) }
								size="100%"
							/>
						) }
					</GscField>
				) }
			</GoogleServiceCard>

			<GoogleServiceCard
				icon="bar-chart"
				title={ __( 'Analytics', 'vulopilot' ) }
				desc={ __( 'Track visitor behavior and understand how users engage with your site.', 'vulopilot' ) }
				isConnected={ !! status.ga4_measurement_id }
				statusLines={
					status.ga4_measurement_id ? (
						<>
							<div>
								{ __( 'Property:', 'vulopilot' ) } <strong>{ status.ga4_property_name }</strong>
							</div>
							<div className="desc">
								{ __( 'View ID:', 'vulopilot' ) } <code>{ status.ga4_measurement_id }</code>
							</div>
						</>
					) : (
						<div className="desc">
							{ __( 'Choose an account, property, and data stream to finish connecting Analytics.', 'vulopilot' ) }
						</div>
					)
				}
				manageLabel={ __( 'Manage Connection', 'vulopilot' ) }
				onManage={ () => setExpandedCard( expandedCard === 'analytics' ? null : 'analytics' ) }
				isMenuOpen={ openMenu === 'analytics' }
				onToggleMenu={ () => setOpenMenu( openMenu === 'analytics' ? null : 'analytics' ) }
				onTest={ () => handleTestConnections( 'analytics' ) }
				onDisconnect={ () => disconnectServiceConfirm( 'analytics' ) }
				isDisconnecting={ 'analytics' === disconnectingService }
				isExpanded={ 'analytics' === expandedCard }
			>
				{ ga4Accounts && 0 === ga4Accounts.length && (
					<GscEmpty>
						{ __( 'No Analytics accounts were returned for this Google account. Create a GA4 property, or test the connection from the menu.', 'vulopilot' ) }
					</GscEmpty>
				) }

				<div className="gsc-field-grid">
					<GscField label={ __( '1. Account', 'vulopilot' ) }>
						<SelectInput
							type="single-select"
							name="ga4_account"
							placeholder={ null === ga4Accounts ? __( 'Loading…', 'vulopilot' ) : __( 'Select account', 'vulopilot' ) }
							value={ selectedAccountId }
							options={ ( ga4Accounts ?? [] ).map( ( account ) => ( {
								label: account.account_name,
								value: account.account_id,
							} ) ) }
							onChange={ ( value ) => {
								setSelectedAccountId( value as string );
								setSelectedPropertyId( '' );
							} }
							size="100%"
						/>
					</GscField>
					<GscField label={ __( '2. Property', 'vulopilot' ) }>
						<SelectInput
							type="single-select"
							name="ga4_property"
							placeholder={ __( 'Select property', 'vulopilot' ) }
							value={ selectedPropertyId }
							options={ ( selectedAccount?.properties ?? [] ).map( ( property ) => ( {
								label: property.property_name,
								value: property.property_id,
							} ) ) }
							onChange={ ( value ) => setSelectedPropertyId( value as string ) }
							size="100%"
						/>
					</GscField>
					<GscField label={ __( '3. Data stream', 'vulopilot' ) }>
						<SelectInput
							type="single-select"
							name="ga4_data_stream"
							placeholder={ __( 'Select data stream', 'vulopilot' ) }
							value={ status.ga4_measurement_id }
							options={ ( ga4Streams ?? [] ).map( ( stream ) => ( {
								label: `${ stream.display_name } (${ stream.measurement_id })`,
								value: stream.data_stream_id,
							} ) ) }
							onChange={ ( value ) => handleSelectDataStream( value as string ) }
							size="100%"
						/>
					</GscField>
				</div>

				<div className="gsc-toggle-block">
					<GscSwitch
						label={ __( 'Install analytics code', 'vulopilot' ) }
						checked={ installTrackingCode }
						onChange={ () => toggleSetting( 'ga_install_tracking_code', installTrackingCode ) }
					/>
					<p className="gsc-toggle-help">
						{ __(
							'Adds the gtag.js snippet for the selected data stream to your site. Leave it off if another plugin or your theme already adds Analytics, to avoid double-counting.',
							'vulopilot'
						) }
					</p>
				</div>

				{ installTrackingCode && (
					<div className="gsc-sub-toggles">
						{ (
							[
								[ 'ga_anonymize_ip', __( 'Anonymize IP addresses', 'vulopilot' ), anonymizeIp ],
								[ 'ga_self_hosted_js', __( 'Self-Hosted Analytics JS File', 'vulopilot' ), selfHostedJs ],
								[ 'ga_exclude_logged_in_users', __( 'Exclude logged-in users', 'vulopilot' ), excludeLoggedInUsers ],
							] as const
						).map( ( [ key, label, isOn ] ) => (
							<GscSwitch key={ key } label={ label } checked={ isOn } onChange={ () => toggleSetting( key, isOn ) } />
						) ) }
					</div>
				) }
			</GoogleServiceCard>

			<GoogleServiceCard
				icon="dollar"
				title={ __( 'AdSense', 'vulopilot' ) }
				desc={ __( 'Connect your AdSense account inside VuloPilot.', 'vulopilot' ) }
				isConnected={ !! status.adsense_account_name }
				statusLines={
					status.adsense_account_name ? (
						<div>
							{ __( 'Account:', 'vulopilot' ) } <strong>{ status.adsense_account_name }</strong>
						</div>
					) : (
						<div className="desc">
							{ __(
								// Deliberately doesn't promise "ad performance and earnings".
								'Connect AdSense to link your account. Ad performance and earnings reporting aren’t built yet.',
								'vulopilot'
							) }
						</div>
					)
				}
				manageLabel={
					status.adsense_account_name ? __( 'Manage Connection', 'vulopilot' ) : __( 'Connect AdSense', 'vulopilot' )
				}
				onManage={ () => setExpandedCard( expandedCard === 'adsense' ? null : 'adsense' ) }
				isMenuOpen={ openMenu === 'adsense' }
				onToggleMenu={ () => setOpenMenu( openMenu === 'adsense' ? null : 'adsense' ) }
				onTest={ () => handleTestConnections( 'adsense' ) }
				onDisconnect={ () => disconnectServiceConfirm( 'adsense' ) }
				isDisconnecting={ 'adsense' === disconnectingService }
				isExpanded={ 'adsense' === expandedCard }
			>
				{ status.adsense_account_name ? (
					<GscEmpty icon="check">
						{ __( 'Already connected. Disconnect and reconnect to choose a different account.', 'vulopilot' ) }
					</GscEmpty>
				) : (
					<GscField label={ __( 'AdSense account', 'vulopilot' ) }>
						{ adsenseAccounts && 0 === adsenseAccounts.length && (
							<GscEmpty>
								{ __(
									'No AdSense account found on this Google account - that’s fine, AdSense is optional.',
									'vulopilot'
								) }
							</GscEmpty>
						) }
						{ ( null === adsenseAccounts || adsenseAccounts.length > 0 ) && (
							<SelectInput
								type="single-select"
								name="adsense_account"
								placeholder={ null === adsenseAccounts ? __( 'Loading…', 'vulopilot' ) : __( 'Select account', 'vulopilot' ) }
								value={ status.adsense_account_id }
								options={ ( adsenseAccounts ?? [] ).map( ( account ) => ( {
									label: account.display_name,
									value: account.account_id,
								} ) ) }
								onChange={ ( value ) => handleSelectAdsense( value as string ) }
								size="100%"
							/>
						) }
					</GscField>
				) }
			</GoogleServiceCard>

			<GoogleServiceCard
				icon="link"
				title={ __( 'Tag Manager', 'vulopilot' ) }
				desc={ __( 'Connect a Google Tag Manager container and install it on this site.', 'vulopilot' ) }
				isConnected={ !! status.gtm_container_id }
				statusLines={
					status.gtm_container_id ? (
						<>
							<div>
								{ __( 'Container:', 'vulopilot' ) } <strong>{ status.gtm_container_name }</strong>
							</div>
							<div className="desc">
								{ __( 'Container ID:', 'vulopilot' ) } <code>{ status.gtm_public_id }</code>
							</div>
							<div className="desc">
								{ gtmInstallTrackingCode
									? __( 'Installed on this site.', 'vulopilot' )
									: __( 'Connected, but not installed yet - turn on “Install on this site” below.', 'vulopilot' ) }
							</div>
						</>
					) : (
						<div className="desc">
							{ __( 'Choose an account and container to finish connecting Tag Manager.', 'vulopilot' ) }
						</div>
					)
				}
				manageLabel={
					status.gtm_container_id ? __( 'Manage Connection', 'vulopilot' ) : __( 'Connect Tag Manager', 'vulopilot' )
				}
				onManage={ () => setExpandedCard( expandedCard === 'gtm' ? null : 'gtm' ) }
				isMenuOpen={ openMenu === 'gtm' }
				onToggleMenu={ () => setOpenMenu( openMenu === 'gtm' ? null : 'gtm' ) }
				onTest={ () => handleTestConnections( 'tag_manager' ) }
				onDisconnect={ () => disconnectServiceConfirm( 'tag_manager' ) }
				isDisconnecting={ 'tag_manager' === disconnectingService }
				isExpanded={ 'gtm' === expandedCard }
			>
				{ status.gtm_container_id ? (
					<div className="gsc-toggle-block">
						<GscSwitch
							label={ __( 'Install on this site', 'vulopilot' ) }
							checked={ gtmInstallTrackingCode }
							onChange={ () => toggleSetting( 'gtm_install_tracking_code', gtmInstallTrackingCode ) }
						/>
						<p className="gsc-toggle-help">
							{ __(
								'Adds the container snippet in <head> and right after <body> on every page.',
								'vulopilot'
							) }
						</p>
					</div>
				) : (
					<>
						{ gtmAccounts && 0 === gtmAccounts.length && (
							<GscEmpty>
								{ __( 'No Tag Manager accounts were returned for this Google account. Create one at tagmanager.google.com, or test the connection from the menu.', 'vulopilot' ) }
							</GscEmpty>
						) }
						<div className="gsc-field-grid is-two">
							<GscField label={ __( '1. Account', 'vulopilot' ) }>
								<SelectInput
									type="single-select"
									name="gtm_account"
									placeholder={ null === gtmAccounts ? __( 'Loading…', 'vulopilot' ) : __( 'Select account', 'vulopilot' ) }
									value={ selectedGtmAccountId }
									options={ ( gtmAccounts ?? [] ).map( ( account ) => ( {
										label: account.account_name,
										value: account.account_id,
									} ) ) }
									onChange={ ( value ) => setSelectedGtmAccountId( value as string ) }
									size="100%"
								/>
							</GscField>
							<GscField label={ __( '2. Container', 'vulopilot' ) }>
								<SelectInput
									type="single-select"
									name="gtm_container"
									placeholder={ __( 'Select container', 'vulopilot' ) }
									value={ status.gtm_container_id }
									options={ ( gtmContainers ?? [] ).map( ( container ) => ( {
										label: `${ container.container_name } (${ container.public_id })`,
										value: container.container_id,
									} ) ) }
									onChange={ ( value ) => handleSelectGtmContainer( value as string ) }
									size="100%"
								/>
							</GscField>
						</div>
					</>
				) }
			</GoogleServiceCard>
			</div>

			<div className="gsc-footnote">
				<i className="adminfont-lock" />
				<p>
					{ __(
						'Read-only access: VuloPilot never changes anything in your Google account, and your Google data stays on this site - nothing is stored on our servers.',
						'vulopilot'
					) }
				</p>
			</div>

			<PopupComponent
				position="lightbox"
				open={ null !== confirmDisconnectTarget }
				onClose={ () => setConfirmDisconnectTarget( null ) }
				width={ 31.25 }
				height="auto"
			>
				{ 'all' === confirmDisconnectTarget ? (
					<ShowProPopup
						confirmMode
						title={ __( 'Disconnect Google Account', 'vulopilot' ) }
						confirmMessage={ __(
							'Disconnect your Google account? Search Console, Analytics, AdSense, and Tag Manager share one connection, so all four are disconnected and their saved settings and synced data are deleted.',
							'vulopilot'
						) }
						confirmYesText={ __( 'Disconnect', 'vulopilot' ) }
						confirmNoText={ __( 'Cancel', 'vulopilot' ) }
						onConfirm={ confirmDisconnect }
						onCancel={ () => setConfirmDisconnectTarget( null ) }
					/>
				) : (
					confirmDisconnectTarget && (
						<ShowProPopup
							confirmMode
							title={ sprintf(
								/* translators: %s: the one service being unlinked, e.g. "Tag Manager". */
								__( 'Disconnect %s', 'vulopilot' ),
								TEST_RESULT_LABEL[ confirmDisconnectTarget ]
							) }
							confirmMessage={ sprintf(
								/* translators: %1$s: the one service being unlinked, e.g. "Tag Manager". */
								__(
									'Unlink %1$s? Its saved settings and synced data are deleted. Your Google account stays connected for the other services, and you can reconnect %1$s at any time.',
									'vulopilot'
								),
								TEST_RESULT_LABEL[ confirmDisconnectTarget ]
							) }
							confirmYesText={ __( 'Disconnect', 'vulopilot' ) }
							confirmNoText={ __( 'Cancel', 'vulopilot' ) }
							onConfirm={ () => confirmDisconnectService( confirmDisconnectTarget ) }
							onCancel={ () => setConfirmDisconnectTarget( null ) }
						/>
					)
				) }
			</PopupComponent>
		</div>
	);
};

export default GoogleServicesPanel;
