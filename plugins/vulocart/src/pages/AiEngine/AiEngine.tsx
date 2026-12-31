/* global vulocartLocalizer */
import { useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { getApiLink, getApiResponse } from '@zyra/core';
import { EngineScreen, ModuleRequired, type EngineView } from '../../components/EngineScreen/EngineScreen';
import './ai-engine.scss';
import { AI_SAMPLES } from './AiSamples';

interface AiEngineProps {
	/** An old tab link (`catalog`|`checkout`|`support`|`search`): the page scrolls to that tool. */
	view: string | null;
}

interface AiTool {
	/** Asked of `vulocart_ai_view` as `{ view: id, layout: 'card' }`. */
	id: string;
	title: string;
	description: string;
	/** `adminfont-*` icon for the card shown while the tool's module is not there. */
	icon: string;
	/** Old `&view=` values that point at this tool. */
	aliases: string[];
}

/** The assistant: the main column of the page. */
const CHAT: AiTool = {
	id: 'chat',
	title: __( 'Chat with VuloCart AI', 'vulocart' ),
	description: __( 'Ask about your products, orders and customers in plain words.', 'vulocart' ),
	icon: 'support',
	aliases: [ 'support' ],
};

/** Focused tools - the side column. */
const TOOLS: AiTool[] = [
	{ id: 'catalog', title: __( 'Create a product with AI', 'vulocart' ), description: __( 'Describe it in a sentence; AI drafts the title, description and price.', 'vulocart' ), icon: 'add-product', aliases: [ 'catalog' ] },
	{ id: 'checkout', title: __( 'Checkout protection', 'vulocart' ), description: __( 'Every order is scored for fraud risk; risky ones wait for your review.', 'vulocart' ), icon: 'security', aliases: [ 'checkout' ] },
	{ id: 'search', title: __( 'Smart search', 'vulocart' ), description: __( 'Shoppers find products by meaning, not exact words.', 'vulocart' ), icon: 'search-discovery', aliases: [ 'search' ] },
];

const pageHeader: EngineView = {
	title: __( 'AI Copilot', 'vulocart' ),
	description: __( 'Ask about your store, draft products and catch risky orders.', 'vulocart' ),
	icon: 'ai',
	module: 'ai',
};

/** The card a tool's module registers, or null when that module is not there. */
const moduleCard = ( tool: AiTool ) => applyFilters( 'vulocart_ai_view', null, { view: tool.id, layout: 'card' } ) as ReactNode;

/** The page's layout - the chat in the main column, the tools beside it - with whatever goes in each slot. */
const aiGrid = ( slots: ReactNode[] ) => (
	<div className="vulocart-ai-grid">
		<div className="vulocart-ai-main">{ slots[ 0 ] }</div>
		<aside className="vulocart-ai-side">{ slots.slice( 1 ) }</aside>
	</div>
);

/**
 * AI screen: the assistant chat in the main column and the focused AI tools (product drafting, checkout protection,
 * smart search) as cards beside it. The free plugin owns the frame and the layout; each card is registered by
 * vulocart-pro's AI module into `vulocart_ai_view` (`layout: 'card'`). Connecting AI (VuloCloud) is under Settings →
 * Integrations; the header says whether it is connected.
 */
export function AiEngine( { view }: AiEngineProps ) {
	const [ connected, setConnected ] = useState< boolean | null >( null );

	useEffect( () => {
		getApiResponse< { vulocloud_status: { connected: boolean } } >( getApiLink( vulocartLocalizer, 'vulocloud-ai-connection' ), {
			headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
		} ).then( ( response ) => setConnected( !! response?.vulocloud_status?.connected ) );
	}, [] );

	// Old tab links land on the matching tool.
	useEffect( () => {
		const tool = [ CHAT, ...TOOLS ].find( ( candidate ) => view && candidate.aliases.includes( view ) );

		if ( tool && 'chat' !== tool.id ) {
			window.setTimeout( () => document.getElementById( `vulocart-ai-${ tool.id }` )?.scrollIntoView( { behavior: 'smooth', block: 'start' } ), 400 );
		}
	}, [ view ] );

	const licensed = !! vulocartLocalizer.is_data_populated;
	const tools = [ CHAT, ...TOOLS ];
	const cards = tools.map( ( tool ) => ( { tool, card: moduleCard( tool ) } ) );
	const anyAvailable = cards.some( ( { card } ) => !! card );

	// Without Pro, without a license, or with the AI card off, every tool is locked for the same reason: the whole page
	// is drawn with sample data behind one card that says so, as on the other Pro pages.
	if ( ! licensed || ! anyAvailable ) {
		const samples = tools.map( ( tool ) => {
			const Sample = AI_SAMPLES[ tool.id ];

			return (
				<section key={ tool.id } className="vulocart-ai-slot">
					<Sample />
				</section>
			);
		} );

		return (
			<EngineScreen view={ pageHeader }>
				<ModuleRequired view={ { ...pageHeader, pro: true } } previewNode={ aiGrid( samples ) } />
			</EngineScreen>
		);
	}

	// Whether VuloCloud AI is connected only matters once there is a tool to use it.
	const status =
		null === connected ? null : (
			<a
				className={ `admin-btn btn-purple vulocart-ai-status ${ connected ? 'is-online' : 'is-offline' }` }
				href={ `${ vulocartLocalizer.adminUrl }admin.php?page=vulocart#&tab=settings&subtab=integrations` }
				title={ connected ? __( 'Connected to VuloCloud AI', 'vulocart' ) : __( 'Connect VuloCloud AI in Settings → Integrations', 'vulocart' ) }
			>
				<i aria-hidden="true" />
				{ connected ? __( 'AI connected', 'vulocart' ) : __( 'Connect AI', 'vulocart' ) }
			</a>
		);

	return (
		<EngineScreen view={ pageHeader } headerExtra={ status }>
			{ aiGrid(
				cards.map( ( { tool, card } ) => (
					<section key={ tool.id } id={ `vulocart-ai-${ tool.id }` } className="vulocart-ai-slot">
						{ card }
					</section>
				) )
			) }
		</EngineScreen>
	);
}

export default AiEngine;
