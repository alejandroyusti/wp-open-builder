import { t } from './i18n';

export class ApiError extends Error {
	constructor( public code: string, message: string, public data: Record< string, unknown > = {} ) {
		super( message );
	}
}

let nonce = '';

const query = ( value: unknown, name: string ): string[] => {
	if ( value === undefined ) {
		return [];
	}
	if ( value !== null && typeof value === 'object' ) {
		return Object.entries( value ).flatMap( ( [ key, item ] ) => query( item, `${ name }[${ key }]` ) );
	}
	return [ `${ encodeURIComponent( name ) }=${ encodeURIComponent( typeof value === 'boolean' ? Number( value ) : String( value ) ) }` ];
};

/** Calls the REST API of WordPress. */
export async function request( path: string, options: RequestInit = {}, again = true ): Promise< any > { // eslint-disable-line @typescript-eslint/no-explicit-any
	const { rest, admin } = window.wobData;
	nonce ||= window.wobData.nonce;
	const url = rest + path.replace( /^\//, '' );
	let response: Response;
	try {
		// Sites without pretty permalinks already have a "?" in the address.
		response = await fetch( rest.includes( '?' ) ? url.replace( /\?(?=.*\?)|(?<=\?.*)\?/g, ( mark, at ) => ( at === url.indexOf( '?' ) ? mark : '&' ) ) : url, {
			credentials: 'same-origin',
			...options,
			headers: { 'X-WP-Nonce': nonce, ...( options.body && ! ( options.body instanceof FormData ) ? { 'Content-Type': 'application/json' } : {} ), ...options.headers },
		} );
	} catch {
		throw new ApiError( 'offline', t( 'There is no connection with the site. Your work is safe in this browser.' ) );
	}
	const text = await response.text();
	let body;
	try {
		body = JSON.parse( text );
	} catch {
		throw new ApiError( 'bad_answer', t( 'The site answered something unexpected (%s). Another plugin or the hosting may be blocking it.', response.status ) );
	}
	if ( ! response.ok ) {
		if ( body.code === 'rest_cookie_invalid_nonce' && again ) {
			// The page has been open for many hours.
			nonce = ( await ( await fetch( admin + 'admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' } ) ).text() ).trim();
			return request( path, options, false );
		}
		throw new ApiError( body.code ?? 'error', body.message ?? t( 'Something went wrong.' ), body.data ?? {} );
	}
	return body;
}

/** Operations that only read. The rest are sent as POST. */
const READ = /^(document-(get|history)|elements-list|design-(get|usage|fonts)|activity-list|approval-(list|status)|connection-list|capability-list|library-(list|get)|menu-get|settings-get|submission-list|test-list|system-status|content-(list|get)|media-list|term-list|snippet-list|package-list)$/;

/** Runs one of our operations. */
export const run = ( name: string, input: object = {} ): Promise< any > => { // eslint-disable-line @typescript-eslint/no-explicit-any
	const path = `wp-abilities/v1/abilities/wob/${ name }/run`;
	if ( READ.test( name ) ) {
		const search = query( input, 'input' ).join( '&' );
		return request( search ? `${ path }?${ search }` : path );
	}
	return request( path, { method: 'POST', body: JSON.stringify( { input } ) } );
};
