/* global vulocartFrontendData */
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/** ISO 3166-1 alpha-2 codes; the names come from the browser's own `Intl.DisplayNames`, so they follow the visitor's language. */
const COUNTRY_CODES =
	'AF AX AL DZ AS AD AO AI AQ AG AR AM AW AU AT AZ BS BH BD BB BY BE BZ BJ BM BT BO BQ BA BW BV BR IO BN BG BF BI KH CM CA CV KY CF TD CL CN CX CC CO KM CG CD CK CR CI HR CU CW CY CZ DK DJ DM DO EC EG SV GQ ER EE SZ ET FK FO FJ FI FR GF PF TF GA GM GE DE GH GI GR GL GD GP GU GT GG GN GW GY HT HM VA HN HK HU IS IN ID IR IQ IE IM IL IT JM JP JE JO KZ KE KI KP KR XK KW KG LA LV LB LS LR LY LI LT LU MO MG MW MY MV ML MT MH MQ MR MU YT MX FM MD MC MN ME MS MA MZ MM NA NR NP NL NC NZ NI NE NG NU NF MK MP NO OM PK PW PS PA PG PY PE PH PN PL PT PR QA RE RO RU RW BL SH KN LC MF PM VC WS SM ST SA SN RS SC SL SG SX SK SI SB SO ZA GS SS ES LK SD SR SJ SE CH SY TW TJ TZ TH TL TG TK TO TT TN TR TM TC TV UG UA AE GB US UM UY UZ VU VE VN VG VI WF EH YE ZM ZW'.split(
		' '
	);

/** Regions for the countries that have a fixed list; any other country gets a free-text "State / region" field. */
const STATES: Record< string, Record< string, string > > = {
	US: {
		AL: 'Alabama', AK: 'Alaska', AZ: 'Arizona', AR: 'Arkansas', CA: 'California', CO: 'Colorado', CT: 'Connecticut', DE: 'Delaware', DC: 'District of Columbia', FL: 'Florida', GA: 'Georgia', HI: 'Hawaii', ID: 'Idaho', IL: 'Illinois', IN: 'Indiana', IA: 'Iowa', KS: 'Kansas', KY: 'Kentucky', LA: 'Louisiana', ME: 'Maine', MD: 'Maryland', MA: 'Massachusetts', MI: 'Michigan', MN: 'Minnesota', MS: 'Mississippi', MO: 'Missouri', MT: 'Montana', NE: 'Nebraska', NV: 'Nevada', NH: 'New Hampshire', NJ: 'New Jersey', NM: 'New Mexico', NY: 'New York', NC: 'North Carolina', ND: 'North Dakota', OH: 'Ohio', OK: 'Oklahoma', OR: 'Oregon', PA: 'Pennsylvania', RI: 'Rhode Island', SC: 'South Carolina', SD: 'South Dakota', TN: 'Tennessee', TX: 'Texas', UT: 'Utah', VT: 'Vermont', VA: 'Virginia', WA: 'Washington', WV: 'West Virginia', WI: 'Wisconsin', WY: 'Wyoming', AA: 'Armed Forces (AA)', AE: 'Armed Forces (AE)', AP: 'Armed Forces (AP)',
	},
	CA: { AB: 'Alberta', BC: 'British Columbia', MB: 'Manitoba', NB: 'New Brunswick', NL: 'Newfoundland and Labrador', NT: 'Northwest Territories', NS: 'Nova Scotia', NU: 'Nunavut', ON: 'Ontario', PE: 'Prince Edward Island', QC: 'Quebec', SK: 'Saskatchewan', YT: 'Yukon' },
	AU: { ACT: 'Australian Capital Territory', NSW: 'New South Wales', NT: 'Northern Territory', QLD: 'Queensland', SA: 'South Australia', TAS: 'Tasmania', VIC: 'Victoria', WA: 'Western Australia' },
	IN: {
		AN: 'Andaman and Nicobar Islands', AP: 'Andhra Pradesh', AR: 'Arunachal Pradesh', AS: 'Assam', BR: 'Bihar', CH: 'Chandigarh', CT: 'Chhattisgarh', DN: 'Dadra and Nagar Haveli and Daman and Diu', DL: 'Delhi', GA: 'Goa', GJ: 'Gujarat', HR: 'Haryana', HP: 'Himachal Pradesh', JK: 'Jammu and Kashmir', JH: 'Jharkhand', KA: 'Karnataka', KL: 'Kerala', LA: 'Ladakh', LD: 'Lakshadweep', MP: 'Madhya Pradesh', MH: 'Maharashtra', MN: 'Manipur', ML: 'Meghalaya', MZ: 'Mizoram', NL: 'Nagaland', OR: 'Odisha', PY: 'Puducherry', PB: 'Punjab', RJ: 'Rajasthan', SK: 'Sikkim', TN: 'Tamil Nadu', TS: 'Telangana', TR: 'Tripura', UP: 'Uttar Pradesh', UT: 'Uttarakhand', WB: 'West Bengal',
	},
	AE: { AZ: 'Abu Dhabi', AJ: 'Ajman', DU: 'Dubai', FU: 'Fujairah', RK: 'Ras Al Khaimah', SH: 'Sharjah', UQ: 'Umm Al Quwain' },
	BR: {
		AC: 'Acre', AL: 'Alagoas', AP: 'Amapá', AM: 'Amazonas', BA: 'Bahia', CE: 'Ceará', DF: 'Distrito Federal', ES: 'Espírito Santo', GO: 'Goiás', MA: 'Maranhão', MT: 'Mato Grosso', MS: 'Mato Grosso do Sul', MG: 'Minas Gerais', PA: 'Pará', PB: 'Paraíba', PR: 'Paraná', PE: 'Pernambuco', PI: 'Piauí', RJ: 'Rio de Janeiro', RN: 'Rio Grande do Norte', RS: 'Rio Grande do Sul', RO: 'Rondônia', RR: 'Roraima', SC: 'Santa Catarina', SP: 'São Paulo', SE: 'Sergipe', TO: 'Tocantins',
	},
	DE: { BW: 'Baden-Württemberg', BY: 'Bavaria', BE: 'Berlin', BB: 'Brandenburg', HB: 'Bremen', HH: 'Hamburg', HE: 'Hesse', MV: 'Mecklenburg-Vorpommern', NI: 'Lower Saxony', NW: 'North Rhine-Westphalia', RP: 'Rhineland-Palatinate', SL: 'Saarland', SN: 'Saxony', ST: 'Saxony-Anhalt', SH: 'Schleswig-Holstein', TH: 'Thuringia' },
	MX: {
		AGU: 'Aguascalientes', BCN: 'Baja California', BCS: 'Baja California Sur', CAM: 'Campeche', CHP: 'Chiapas', CHH: 'Chihuahua', CMX: 'Ciudad de México', COA: 'Coahuila', COL: 'Colima', DUR: 'Durango', GUA: 'Guanajuato', GRO: 'Guerrero', HID: 'Hidalgo', JAL: 'Jalisco', MEX: 'Estado de México', MIC: 'Michoacán', MOR: 'Morelos', NAY: 'Nayarit', NLE: 'Nuevo León', OAX: 'Oaxaca', PUE: 'Puebla', QUE: 'Querétaro', ROO: 'Quintana Roo', SLP: 'San Luis Potosí', SIN: 'Sinaloa', SON: 'Sonora', TAB: 'Tabasco', TAM: 'Tamaulipas', TLA: 'Tlaxcala', VER: 'Veracruz', YUC: 'Yucatán', ZAC: 'Zacatecas',
	},
	MY: { JHR: 'Johor', KDH: 'Kedah', KTN: 'Kelantan', LBN: 'Labuan', MLK: 'Malacca', NSN: 'Negeri Sembilan', PHG: 'Pahang', PNG: 'Penang', PRK: 'Perak', PLS: 'Perlis', SBH: 'Sabah', SWK: 'Sarawak', SGR: 'Selangor', TRG: 'Terengganu', PJY: 'Putrajaya', KUL: 'Kuala Lumpur' },
	ZA: { EC: 'Eastern Cape', FS: 'Free State', GP: 'Gauteng', KZN: 'KwaZulu-Natal', LP: 'Limpopo', MP: 'Mpumalanga', NC: 'Northern Cape', NW: 'North West', WC: 'Western Cape' },
};

export interface Option {
	value: string;
	label: string;
}

let countries: Option[] | null = null;

/**
 * Returns the list of countries (code and localized name) for address dropdowns; built once and cached.
 */
export function getCountries(): Option[] {
	if ( ! countries ) {
		let names: Intl.DisplayNames | null = null;

		try {
			names = new Intl.DisplayNames( [ document.documentElement.lang || 'en' ], { type: 'region' } );
		} catch {
			names = null;
		}

		countries = COUNTRY_CODES.map( ( value ) => ( { value, label: names?.of( value ) || value } ) ).sort( ( a, b ) => a.label.localeCompare( b.label ) );
	}

	return countries;
}

/**
 * The countries a billing or a shipping address may be in (Settings → General → Where you sell). Keeps `keep`, the
 * value already chosen, so an older address still shows its country.
 */
export function allowedCountries( kind: 'billing' | 'shipping', keep = '' ): Option[] {
	const rules = 'undefined' === typeof vulocartFrontendData ? undefined : vulocartFrontendData.allowedCountries?.[ kind ];

	if ( ! rules ) {
		return getCountries();
	}

	return getCountries().filter(
		( country ) => country.value === keep || ( rules.only ? rules.only.includes( country.value ) : ! rules.except.includes( country.value ) )
	);
}

/** Whether an address may be in this country, as AddressService::country_allowed() decides. */
export function isCountryAllowed( kind: 'billing' | 'shipping', code: string ): boolean {
	return ! code || allowedCountries( kind ).some( ( country ) => country.value === code );
}

/** Display name for a stored country code; anything that isn't a known code (older free-text orders) is shown as typed. */
export function countryName( code: string ): string {
	return getCountries().find( ( country ) => country.value === code )?.label ?? code;
}

/** Region list for a country, or null when it has none (then the field stays free text). Filterable: `vulocart_checkout_states`. */
export function getStates( country: string ): Option[] | null {
	const map = applyFilters( 'vulocart_checkout_states', STATES, country ) as Record< string, Record< string, string > >;
	const list = map[ country ];

	return list ? Object.entries( list ).map( ( [ value, label ] ) => ( { value, label } ) ) : null;
}

export type RequiredAddressField = 'full_name' | 'address_1' | 'city' | 'country' | 'state' | 'postcode';

/** The fields a complete address in this country must have: the same rule as AddressService::required_fields(). */
export function requiredAddressFields( country: string ): RequiredAddressField[] {
	const rules = 'undefined' === typeof vulocartFrontendData ? undefined : vulocartFrontendData.addressRules;
	const fields: RequiredAddressField[] = [ 'full_name', 'address_1', 'city', 'country' ];

	if ( rules?.state.includes( country ) ) {
		fields.push( 'state' );
	}

	if ( ! rules?.no_postcode.includes( country ) ) {
		fields.push( 'postcode' );
	}

	return fields;
}

/** A postcode the way AddressService::normalize_postcode() checks it: capitals, single spaces, ASCII digits and signs. */
function normalizePostcode( postcode: string ): string {
	return postcode
		.replace( /[\uFF01-\uFF5E]/g, ( char ) => String.fromCharCode( char.charCodeAt( 0 ) - 0xfee0 ) )
		.replace( /[\u0660-\u0669\u06F0-\u06F9]/g, ( char ) => String( char.charCodeAt( 0 ) % 16 ) )
		.replace( /[\u2010-\u2015\u2212\u30FC]/g, '-' )
		.replace( /\s+/g, ' ' )
		.trim()
		.toUpperCase();
}

/** Whether a postcode fits its country's format (AddressService::is_valid_postcode()). Empty, or a country without a format, passes. */
export function isValidPostcode( country: string, postcode: string ): boolean {
	const pattern = 'undefined' === typeof vulocartFrontendData ? undefined : vulocartFrontendData.addressRules?.postcode?.[ country ];
	const value = normalizePostcode( postcode || '' );

	if ( ! pattern || ! value ) {
		return true;
	}

	try {
		return new RegExp( pattern ).test( value );
	} catch {
		return true;
	}
}

/** Labels of the region and postcode fields, marked as optional where the country does not need them. */
export function regionLabel( country: string ): string {
	return country && ! requiredAddressFields( country ).includes( 'state' ) ? __( 'State / region (optional)', 'vulocart' ) : __( 'State / region', 'vulocart' );
}

export function postcodeLabel( country: string ): string {
	return country && ! requiredAddressFields( country ).includes( 'postcode' ) ? __( 'Postcode (optional)', 'vulocart' ) : __( 'Postcode', 'vulocart' );
}
