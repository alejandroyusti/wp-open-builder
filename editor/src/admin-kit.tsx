// What the screens of the dashboard share. They use the look of WordPress itself.
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { ApiError, run } from './api';
import { t } from './i18n';
import type { Sample } from './types';

export type Any = any; // eslint-disable-line @typescript-eslint/no-explicit-any -- The answers of the operations.
type Option = { value: string; label: string };
type AdminData = {
	screen: string;
	title: string;
	pages: string[];
	admin: string;
	home: string;
	site: string;
	canManage: boolean;
	canDesign: boolean;
	canPages: boolean;
	types: Option[];
	roles: Option[];
	levels: string[];
	aiOn: boolean;
	aiReady: boolean;
	aiUrl: string;
	places: Record< string, string[] >;
	canFiles: boolean;
	fileUrl: string;
};
export const data = window.wobData as unknown as AdminData;

export const screen = ( page: string, tab = '' ) => `${ data.admin }admin.php?page=${ page }${ tab ? `&tab=${ tab }` : '' }`;
const language = () => document.documentElement.lang || undefined;
/** Dates arrive in UTC, except those of the entries. */
/** Shows a date in the time of the person. Those of our tables come in UTC and without saying it. */
export const date = ( text: string | null ) => ( text ? new Date( text.includes( 'T' ) ? text : `${ text.replace( ' ', 'T' ) }Z` ).toLocaleString( language(), { dateStyle: 'medium', timeStyle: 'short' } ) : '—' );
export const number = ( value: number ) => value.toLocaleString( language() );

/* Messages */

export type Message = { text: string; bad?: boolean; action?: { label: string; run: () => void } };
let show: ( message: Message | undefined ) => void = () => {};
export const tell = ( text: string, action?: Message[ 'action' ] ) => show( { text, action } );
export const fail = ( problem: unknown ) => show( { text: ( problem as Error ).message, bad: true } );
export function Messages() {
	const [ message, setMessage ] = useState< Message >();
	show = setMessage;
	return (
		<div className="wob-messages" aria-live="polite">
			{ message && (
				<div className={ `notice notice-${ message.bad ? 'error' : 'success' } wob-notice` }>
					<p>{ message.text }</p>
					{ message.action && <button type="button" className="button" onClick={ () => ( setMessage( undefined ), message.action!.run() ) }>{ message.action.label }</button> }
					<button type="button" className="button-link" onClick={ () => setMessage( undefined ) }>{ t( 'Close' ) }</button>
				</div>
			) }
		</div>
	);
}

/* Operations */

/** Asks something when the screen opens. */
export function useRun< T = Any >( name: string, input: object = {}, when = true ) {
	const [ value, setValue ] = useState< T >();
	const [ error, setError ] = useState( '' );
	const key = JSON.stringify( input );
	const reload = useCallback( () => run( name, JSON.parse( key ) ).then( ( answer ) => ( setValue( answer ), setError( '' ), answer ), ( problem: Error ) => setError( problem.message ) ), [ name, key ] );
	useEffect( () => {
		if ( when ) {
			void reload();
		}
	}, [ reload, when ] );
	return { value, error, reload, setValue };
}

/** Does something and tells how it went. Answers undefined if it failed. */
export async function act( name: string, input: object, done = '' ): Promise< Any > {
	try {
		const answer = await run( name, input );
		if ( done ) {
			tell( done );
		}
		return answer ?? {};
	} catch ( problem ) {
		fail( problem );
	}
}

/** Undoes a change. If something changed later, the person decides. */
export async function undo( id: number, then: () => void ) {
	try {
		await run( 'activity-undo', { id } );
	} catch ( problem ) {
		if ( ! ( problem instanceof ApiError ) || problem.code !== 'conflict' ) {
			return fail( problem );
		}
		if ( ! confirm( `${ problem.message }\n\n${ t( 'Undo it anyway? The later changes will be lost.' ) }` ) || ! ( await act( 'activity-undo', { id, force: true } ) ) ) {
			return;
		}
	}
	tell( t( 'Undone.' ) );
	then();
}

/** Creates something and opens it in the editor. */
export async function createAndOpen( input: { title: string; type?: string; nodes?: Sample[]; settings?: object; status?: string } ) {
	const made = await act( 'document-create', input );
	if ( made ) {
		location.href = made.edit_url;
	}
	return !! made;
}

/* Pieces */

/** A button that waits for what it started. */
export function Do( { run: start, children, className = 'button', disabled, ...rest }: { run: () => Promise< unknown > | void; children: ReactNode } & Omit< React.ButtonHTMLAttributes< HTMLButtonElement >, 'onClick' > ) {
	const [ busy, setBusy ] = useState( false );
	return (
		<button
			type="button"
			{ ...rest }
			className={ className }
			disabled={ disabled || busy }
			aria-busy={ busy }
			onClick={ async () => {
				setBusy( true );
				try {
					await start();
				} finally {
					setBusy( false );
				}
			} }
		>
			{ children }
		</button>
	);
}

export function Wait( { of: { value, error }, children }: { of: { value: unknown; error: string }; children: ReactNode } ) {
	if ( error ) {
		return <div className="notice notice-error inline"><p>{ error }</p></div>;
	}
	return value === undefined ? <p role="status">{ t( 'Loading…' ) }</p> : <>{ children }</>;
}

/** Tabs that remain in the address, so they can be shared and the "back" button works. */
export function Tabs( { tabs, children }: { tabs: [ string, string ][]; children: ( tab: string ) => ReactNode } ) {
	const read = () => {
		const asked = new URLSearchParams( location.search ).get( 'tab' ) ?? '';
		return tabs.some( ( [ id ] ) => id === asked ) ? asked : tabs[ 0 ][ 0 ];
	};
	const [ tab, setTab ] = useState( read );
	useEffect( () => {
		const back = () => setTab( read() );
		addEventListener( 'popstate', back );
		return () => removeEventListener( 'popstate', back );
	} );
	return (
		<>
			<nav className="nav-tab-wrapper" aria-label={ t( 'Sections of this screen' ) }>
				{ tabs.map( ( [ id, label ] ) => (
					<a
						key={ id }
						href={ screen( data.screen, id ) }
						className={ `nav-tab${ id === tab ? ' nav-tab-active' : '' }` }
						aria-current={ id === tab ? 'page' : undefined }
						onClick={ ( event ) => {
							if ( ! event.metaKey && ! event.ctrlKey && ! event.shiftKey ) {
								event.preventDefault();
								history.pushState( null, '', screen( data.screen, id ) );
								setTab( id );
							}
						} }
					>
						{ label }
					</a>
				) ) }
			</nav>
			{ children( tab ) }
		</>
	);
}

export function Table( { head, children, empty }: { head: string[]; children: ReactNode[]; empty: string } ) {
	if ( ! children.length ) {
		return <p className="wob-empty">{ empty }</p>;
	}
	return (
		<div className="wob-table">
			<table className="widefat striped">
				<thead><tr>{ head.map( ( label, i ) => <th key={ i } scope="col">{ label || <span className="screen-reader-text">{ t( 'Actions' ) }</span> }</th> ) }</tr></thead>
				<tbody>{ children }</tbody>
			</table>
		</div>
	);
}

/** A field with its label and its explanation, as in the settings of WordPress. */
export function Field( { label, help, children }: { label: string; help?: ReactNode; children: ( id: string ) => ReactNode } ) {
	const id = `wob-${ label.replace( /\W+/g, '-' ).toLowerCase() }`;
	return (
		<tr>
			<th scope="row"><label htmlFor={ id }>{ label }</label></th>
			<td>
				{ children( id ) }
				{ help && <p className="description">{ help }</p> }
			</td>
		</tr>
	);
}

/** Text to copy with one click. */
export function Copy( { text, label }: { text: string; label: string } ) {
	const [ done, setDone ] = useState( false );
	return (
		<div className="wob-copy">
			<input type="text" className="code" readOnly value={ text } aria-label={ label } onFocus={ ( event ) => event.target.select() } />
			<button type="button" className="button" onClick={ () => navigator.clipboard?.writeText( text ).then( () => setDone( true ), () => setDone( false ) ) }>{ done ? t( 'Copied' ) : t( 'Copy' ) }</button>
		</div>
	);
}

/** The answer of an import or a package: what did not arrive as it was. */
export function Problems( { list }: { list: { code: string; what: string; where: string; times: number; detail: string }[] } ) {
	return list.length ? (
		<>
			<h3>{ t( 'To review' ) }</h3>
			<Table head={ [ t( 'What' ), t( 'Where' ), t( 'What happened' ) ] } empty="">
				{ list.map( ( item, i ) => <tr key={ i }><td><strong>{ item.what }</strong>{ item.times > 1 ? ` × ${ item.times }` : '' }</td><td>{ item.where }</td><td>{ item.detail }</td></tr> ) }
			</Table>
		</>
	) : <p>{ t( 'Everything could be converted.' ) }</p>;
}
