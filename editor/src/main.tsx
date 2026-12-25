// The window of the editor: bar, panels and page.
import { Component, useEffect, useState, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { AdvancedTab } from './advanced';
import { run } from './api';
import { ContentTab } from './controls';
import { DesignTab } from './design';
import { t } from './i18n';
import { actions, onKey, showKeys } from './keys';
import { Page } from './page';
import { AddPanel, DesignPanel, HistoryPanel, LayersPanel, PagePanel, tiles } from './panels';
import { add, autosave, change, data, dropCopy, full, get, isDirty, load, localCopy, name, redo, save, select, selectedNode, set, style, undo, url, use, writeCopy } from './store';
import { find, index, topOnly } from './tree';
import type { Device } from './types';
import { Dialog, Icon, IconButton, TextInput } from './ui';
import './style.css';

const PANELS = (): { id: 'add' | 'layers' | 'design' | 'page' | 'history'; icon: string; label: string; panel: () => ReactNode; design?: boolean }[] => [
	{ id: 'add', icon: 'plus', label: t( 'Add' ), panel: AddPanel, design: true },
	{ id: 'layers', icon: 'layers', label: t( 'Layers' ), panel: LayersPanel },
	{ id: 'design', icon: 'palette', label: t( 'Global design' ), panel: DesignPanel, design: true },
	{ id: 'page', icon: 'settings', label: t( 'Page' ), panel: PagePanel },
	{ id: 'history', icon: 'rotate-ccw-clock', label: t( 'Versions' ), panel: HistoryPanel },
];

function Bar() {
	const device = use( ( state ) => state.device );
	const left = use( ( state ) => state.left );
	const back = use( ( state ) => state.past.length );
	const forward = use( ( state ) => state.future.length );
	const saving = use( ( state ) => state.saving );
	const dirty = use( ( state ) => isDirty( state ) );
	const status = use( ( state ) => state.fields.status );
	const title = use( ( state ) => state.fields.title );
	const live = data.own || [ 'publish', 'private', 'future' ].includes( status );
	const devices: [ Device, string, string ][] = [ [ 'base', t( 'Computer' ), 'monitor' ], [ 'tablet', t( 'Tablet' ), 'tablet' ], [ 'mobile', t( 'Phone' ), 'smartphone' ] ];
	return (
		<header className="wob-bar">
			<a className="wob-ib" href={ data.exit } aria-label={ t( 'Leave the editor' ) } title={ t( 'Leave the editor' ) }><Icon name="arrow-left" /></a>
			<nav aria-label={ t( 'Panels' ) }>
				{ PANELS().filter( ( panel ) => full || ! panel.design ).map( ( panel ) => <button key={ panel.id } type="button" className="wob-tool" aria-pressed={ left === panel.id } onClick={ () => set( { left: left === panel.id ? '' : panel.id } ) }><Icon name={ panel.icon } /><span>{ panel.label }</span></button> ) }
			</nav>
			<h1>{ title || t( 'Untitled' ) }</h1>
			<div className="wob-segments" role="group" aria-label={ t( 'See as' ) }>
				{ devices.map( ( [ id, label, icon ] ) => <button key={ id } type="button" aria-pressed={ device === id } aria-label={ label } title={ label } onClick={ () => set( { device: id } ) }><Icon name={ icon } /></button> ) }
			</div>
			<IconButton icon="undo-2" label={ t( 'Undo' ) } keys={ showKeys( 'Mod+Z' ) } disabled={ ! back } onClick={ undo } />
			<IconButton icon="redo-2" label={ t( 'Redo' ) } keys={ showKeys( 'Mod+Shift+Z' ) } disabled={ ! forward } onClick={ redo } />
			<IconButton icon="search" label={ t( 'Search for an action or element' ) } keys={ showKeys( 'Mod+K' ) } onClick={ () => set( { dialog: 'commands' } ) } />
			{ ! data.own && <a className="wob-ib" href={ url } target="_blank" rel="noreferrer" aria-label={ t( 'See the page in another tab' ) } title={ t( 'See the page in another tab' ) }><Icon name="external-link" /></a> }
			<span className="wob-state" role="status">{ saving ? t( 'Saving…' ) : dirty ? t( 'Not saved' ) : t( 'Saved' ) }</span>
			{ ! live && <button type="button" className="wob-button" disabled={ saving || ! dirty } onClick={ () => void save() }>{ t( 'Save draft' ) }</button> }
			<button type="button" className="wob-button is-main" disabled={ saving || ( live && ! dirty ) } onClick={ () => void save( live || ! data.canPublish ? undefined : 'publish' ) }>{ live ? t( 'Save' ) : data.canPublish ? t( 'Publish' ) : t( 'Save' ) }</button>
		</header>
	);
}

function Inspector() {
	const node = use( selectedNode );
	const count = use( ( state ) => state.selected.length );
	const tab = use( ( state ) => state.tab );
	if ( ! node ) {
		return (
			<aside className="wob-side is-right" aria-label={ t( 'Element' ) }>
				<div className="wob-nothing">
					{ count > 1 ? (
						<>
							<p>{ t( '%s elements selected.', count ) }</p>
							<p className="wob-help">{ t( 'You can move them, duplicate them, delete them or put them inside a box.' ) }</p>
							{ actions().filter( ( action ) => [ 'duplicate', 'wrap', 'copy', 'delete' ].includes( action.id ) ).map( ( action ) => <button key={ action.id } type="button" className="wob-button" onClick={ action.run }>{ action.label }</button> ) }
						</>
					) : (
						<>
							<Icon name="mouse-pointer-click" />
							<p>{ t( 'Click something on the page to change it.' ) }</p>
							<p className="wob-help">{ t( 'Click it again to write directly on the page.' ) }</p>
						</>
					) }
				</div>
			</aside>
		);
	}
	const tabs = ( [ [ 'content', t( 'Content' ) ], [ 'design', t( 'Design' ) ], [ 'advanced', t( 'Advanced' ) ] ] as const ).filter( ( [ id ] ) => id === 'content' || ( full && node.type !== 'foreign' ) );
	const active = tabs.some( ( [ id ] ) => id === tab ) ? tab : 'content';
	return (
		<aside className="wob-side is-right" aria-label={ t( 'Element' ) }>
			<h2>{ name( node ) }</h2>
			{ tabs.length > 1 && (
				<div className="wob-tabs" role="tablist" aria-label={ t( 'Options of the element' ) } onKeyDown={ ( event ) => { const by = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0; if ( by ) { const next = tabs[ ( tabs.findIndex( ( [ id ] ) => id === active ) + by + tabs.length ) % tabs.length ][ 0 ]; set( { tab: next } ); ( event.currentTarget.children[ tabs.findIndex( ( [ id ] ) => id === next ) ] as HTMLElement ).focus(); } } }>
					{ tabs.map( ( [ id, label ] ) => <button key={ id } type="button" role="tab" id={ `wob-tab-${ id }` } aria-controls="wob-tab-panel" aria-selected={ active === id } tabIndex={ active === id ? 0 : -1 } onClick={ () => set( { tab: id } ) }>{ label }</button> ) }
				</div>
			) }
			<div className="wob-scroll" role={ tabs.length > 1 ? 'tabpanel' : undefined } id="wob-tab-panel" aria-labelledby={ tabs.length > 1 ? `wob-tab-${ active }` : undefined } key={ node.id }>
				{ active === 'content' ? <ContentTab node={ node } /> : active === 'design' ? <DesignTab node={ node } /> : <AdvancedTab node={ node } /> }
			</div>
		</aside>
	);
}

/** Finds and runs anything, only with the keyboard. */
function Commands() {
	const [ text, setText ] = useState( '' );
	const [ at, setAt ] = useState( 0 );
	const nodes = use( ( state ) => state.nodes );
	const close = () => set( { dialog: '' } );
	const plain = ( value: string ) => value.toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
	const all = [
		...actions().filter( ( action ) => action.id !== 'commands' ).map( ( { id, label, keys, run: go } ) => ( { id, label, hint: showKeys( keys ), run: go } ) ),
		...( full ? tiles().map( ( tile ) => ( { id: tile.key, label: t( 'Add: %s', tile.title ), hint: '', run: () => add( [ tile.sample ] ) } ) ) : [] ),
		...[ ...index( nodes ).values() ].map( ( { node } ) => ( { id: `go:${ node.id }`, label: t( 'Go to: %s', name( node ) ), hint: '', run: () => select( [ node.id ] ) } ) ),
	];
	const found = all.filter( ( item ) => plain( text ).split( /\s+/ ).every( ( word ) => plain( item.label ).includes( word ) ) ).slice( 0, 60 );
	const go = ( item?: ( typeof found )[ 0 ] ) => {
		if ( item ) {
			close();
			item.run();
		}
	};
	return (
		<Dialog title={ t( 'What do you want to do?' ) } onClose={ close } className="is-top">
			<input
				className="wob-input"
				type="text"
				role="combobox"
				aria-expanded="true"
				aria-controls="wob-commands"
				aria-activedescendant={ found[ at ] ? `wob-command-${ at }` : undefined }
				autoFocus
				value={ text }
				placeholder={ t( 'Write an action or the name of an element' ) }
				aria-label={ t( 'Search' ) }
				onChange={ ( event ) => ( setText( event.target.value ), setAt( 0 ) ) }
				onKeyDown={ ( event ) => {
					if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
						event.preventDefault();
						const next = Math.max( 0, Math.min( found.length - 1, at + ( event.key === 'ArrowDown' ? 1 : -1 ) ) );
						setAt( next );
						document.getElementById( `wob-command-${ next }` )?.scrollIntoView( { block: 'nearest' } );
					} else if ( event.key === 'Enter' ) {
						event.preventDefault();
						go( found[ at ] );
					}
				} }
			/>
			<ul className="wob-found is-open is-tall" role="listbox" id="wob-commands" aria-label={ t( 'Results' ) }>
				{ found.map( ( item, i ) => <li key={ item.id } id={ `wob-command-${ i }` } role="option" aria-selected={ i === at } onClick={ () => go( item ) }>{ item.label }{ item.hint && <kbd>{ item.hint }</kbd> }</li> ) }
			</ul>
			{ ! found.length && <p className="wob-help">{ t( 'Nothing was found.' ) }</p> }
		</Dialog>
	);
}

function Keys() {
	return (
		<Dialog title={ t( 'Keyboard shortcuts' ) } onClose={ () => set( { dialog: '' } ) }>
			<dl className="wob-keys">{ actions().filter( ( action ) => action.keys ).map( ( action ) => <div key={ action.id }><dt>{ action.label }</dt><dd><kbd>{ showKeys( action.keys ) }</kbd></dd></div> ) }</dl>
		</Dialog>
	);
}

function SaveDesign() {
	const [ title, setTitle ] = useState( '' );
	const [ as, setAs ] = useState< 'design' | 'component' >( 'design' );
	const [ error, setError ] = useState( '' );
	const { nodes, selected } = get();
	const chosen = selected.length ? topOnly( nodes, selected ).map( ( id ) => find( nodes, id )! ) : nodes;
	const close = () => set( { dialog: '' } );
	const send = async ( event: React.FormEvent ) => {
		event.preventDefault();
		try {
			const made = await run( as === 'component' ? 'document-create' : 'library-save', { ...( as === 'component' ? { type: 'wob_component' } : {} ), title: title.trim(), nodes: chosen } );
			if ( as === 'component' ) {
				data.lists.component.push( { value: made.slug, label: made.title, id: made.id } );
			}
			set( { dialog: '', notice: { kind: 'info', text: as === 'component' ? t( 'Component created. You will find it in Add.' ) : t( 'Saved. You will find it in Add, Ready-made.' ) } } );
		} catch ( problem ) {
			setError( ( problem as Error ).message );
		}
	};
	return (
		<Dialog title={ t( 'Save for later' ) } onClose={ close }>
			<form onSubmit={ ( event ) => void send( event ) } className="wob-popover-body">
				<p>{ selected.length ? t( 'What is selected will be saved.' ) : t( 'The whole page will be saved.' ) }</p>
				<label>{ t( 'Name' ) }<TextInput autoFocus required value={ title } onChange={ setTitle } /></label>
				<fieldset>
					<legend>{ t( 'How' ) }</legend>
					<label><input type="radio" name="as" checked={ as === 'design' } onChange={ () => setAs( 'design' ) } /> { t( 'Design: each copy is independent' ) }</label>
					<label><input type="radio" name="as" checked={ as === 'component' } onChange={ () => setAs( 'component' ) } /> { t( 'Component: if you change it, it changes everywhere' ) }</label>
				</fieldset>
				{ error && <p className="wob-error" role="alert">{ error }</p> }
				<button type="submit" className="wob-button is-main" disabled={ ! title.trim() || ! chosen.length }>{ t( 'Save' ) }</button>
			</form>
		</Dialog>
	);
}

/** "Only this one or all the same?" */
function Scope() {
	const scope = use( ( state ) => state.scope );
	const classes = use( ( state ) => state.classes );
	const nodes = use( ( state ) => state.nodes );
	const [ pages, setPages ] = useState< number | null >( null );
	useEffect( () => {
		setPages( null );
		if ( scope ) {
			run( 'design-usage', { kind: 'class', id: scope.class } ).then( ( answer ) => setPages( answer.documents.length ), () => {} );
		}
	}, [ scope ] );
	if ( ! scope ) {
		return null;
	}
	const label = classes.find( ( item ) => item.id === scope.class )?.label ?? scope.class;
	const here = [ ...index( nodes ).values() ].filter( ( { node } ) => node.attrs.classes?.includes( scope.class ) ).length;
	return (
		<Dialog title={ t( 'Only this one, or all the same?' ) } onClose={ () => set( { scope: null } ) }>
			<p>{ t( 'This element uses the shared style "%s".', label ) }</p>
			<p className="wob-help">{ t( 'On this page it is used by %s.', here ) } { pages !== null && t( 'On the site, in %s pages.', pages ) }</p>
			<div className="wob-actions">
				<button type="button" className="wob-button" onClick={ () => style( scope.rules, 'one' ) }>{ t( 'Only this one' ) }</button>
				<button type="button" className="wob-button is-main" onClick={ () => style( scope.rules, 'all' ) }>{ t( 'All of them' ) }</button>
			</div>
		</Dialog>
	);
}

function Conflict() {
	const conflict = use( ( state ) => state.conflict );
	const [ sure, setSure ] = useState( false );
	if ( ! conflict ) {
		return null;
	}
	return (
		<Dialog title={ t( 'This page changed while you were editing it' ) } onClose={ () => set( { conflict: null } ) }>
			<p>{ conflict.by ? t( '%s saved another version. Yours is safe in this browser: nothing has been lost.', conflict.by ) : t( 'Another version was saved. Yours is safe in this browser: nothing has been lost.' ) }</p>
			<div className="wob-actions">
				<button type="button" className="wob-button" onClick={ () => void load().then( () => dropCopy() ) }>{ t( 'See the other version' ) }</button>
				{ sure ? <button type="button" className="wob-button is-main" onClick={ () => void save( undefined, conflict.rev ) }>{ t( 'Yes, save mine over it' ) }</button> : <button type="button" className="wob-button" onClick={ () => setSure( true ) }>{ t( 'Keep mine' ) }</button> }
			</div>
			<p className="wob-help">{ t( 'Whatever you choose, both stay in Versions, and seeing the other one can be undone.' ) }</p>
		</Dialog>
	);
}

/** Offers what was not saved the last time. */
function Recover() {
	const [ kept, setKept ] = useState( localCopy );
	const [ autosaved, setAutosaved ] = useState( data.autosave );
	const when = ( date: number | string ) => new Date( date ).toLocaleString( document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' } );
	if ( ! kept && ! autosaved ) {
		return null;
	}
	const close = () => {
		setKept( null );
		setAutosaved( null );
	};
	return (
		<div className="wob-strip" role="alert">
			<p>{ t( 'There is work from %s that was not saved.', when( kept?.date ?? autosaved!.date ) ) }</p>
			<button type="button" className="wob-button is-main" onClick={ () => { if ( kept ) { const { nodes, settings, fields, classes, variables } = kept; change( { nodes, settings, fields, classes, variables }, '', { selected: [] } ); } else { void load( autosaved!.revision ); } close(); } }>{ t( 'Bring it back' ) }</button>
			<button type="button" className="wob-button" onClick={ () => ( dropCopy(), close() ) }>{ t( 'Discard it' ) }</button>
		</div>
	);
}

function App() {
	const left = use( ( state ) => state.left );
	const notice = use( ( state ) => state.notice );
	const dialog = use( ( state ) => state.dialog );
	const [ locked, setLocked ] = useState( data.lockedBy );
	useEffect( () => {
		document.addEventListener( 'keydown', onKey );
		const timer = setInterval( () => void autosave(), 10000 );
		const leaving = ( event: BeforeUnloadEvent ) => {
			writeCopy();
			if ( isDirty() ) {
				event.preventDefault();
			}
		};
		window.addEventListener( 'beforeunload', leaving );
		// WordPress tells when another person takes the page.
		const { jQuery, wp } = window;
		let { lock } = data as unknown as { lock: string };
		wp?.heartbeat?.interval( 15 );
		jQuery?.( document )
			.on( 'heartbeat-send.wob', ( _: unknown, sent: Record< string, unknown > ) => ( sent[ 'wp-refresh-post-lock' ] = { post_id: data.document.id, lock } ) )
			.on( 'heartbeat-tick.wob', ( _: unknown, got: Record< string, { new_lock?: string; lock_error?: { name?: string; text?: string } } > ) => {
				const answer = got[ 'wp-refresh-post-lock' ];
				lock = answer?.new_lock ?? lock;
				if ( answer?.lock_error ) {
					setLocked( answer.lock_error.name || t( 'Another person' ) );
				}
			} );
		return () => {
			clearInterval( timer );
			document.removeEventListener( 'keydown', onKey );
			window.removeEventListener( 'beforeunload', leaving );
			jQuery?.( document ).off( '.wob' );
		};
	}, [] );
	useEffect( () => {
		if ( notice?.kind === 'info' ) {
			const timer = setTimeout( () => set( { notice: null } ), 5000 );
			return () => clearTimeout( timer );
		}
	}, [ notice ] );
	const open = PANELS().find( ( panel ) => panel.id === left );
	return (
		<div className="wob-editor">
			<Bar />
			{ locked && (
				<div className="wob-strip" role="alert">
					<p>{ t( '%s is editing this page now. If you both save, the second one will be warned.', locked ) }</p>
					<a className="wob-button" href={ data.takeUrl }>{ t( 'Take over' ) }</a>
					<button type="button" className="wob-button" onClick={ () => setLocked( '' ) }>{ t( 'Continue' ) }</button>
				</div>
			) }
			<Recover />
			{ data.safe && <div className="wob-strip"><p>{ t( 'Safe mode: the page is shown without the theme extras and without other plugins.' ) }</p><a className="wob-button" href={ data.safeUrl }>{ t( 'Leave' ) }</a></div> }
			<div className="wob-work">
				{ open && (
					<aside className="wob-side is-left" aria-label={ open.label }>
						<h2>{ open.label }<IconButton icon="x" label={ t( 'Close' ) } onClick={ () => set( { left: '' } ) } /></h2>
						<div className="wob-scroll"><open.panel /></div>
					</aside>
				) }
				<Page />
				<Inspector />
			</div>
			{ dialog === 'commands' && <Commands /> }
			{ dialog === 'keys' && <Keys /> }
			{ dialog === 'save-library' && <SaveDesign /> }
			<Scope />
			<Conflict />
			<div className="wob-notices" aria-live="polite">
				{ notice && (
					<div className={ `wob-notice is-${ notice.kind }` } role={ notice.kind === 'error' ? 'alert' : undefined }>
						<p>{ notice.text }</p>
						{ notice.action && <button type="button" className="wob-button" onClick={ () => { set( { notice: null } ); notice.action!.run(); } }>{ notice.action.label }</button> }
						<IconButton icon="x" label={ t( 'Close' ) } onClick={ () => set( { notice: null } ) } />
					</div>
				) }
			</div>
		</div>
	);
}

/** If something breaks, the work is still in the browser and the person knows what to do. */
class Net extends Component< { children: ReactNode }, { error: Error | null } > {
	state = { error: null as Error | null };
	static getDerivedStateFromError = ( error: Error ) => ( { error } );
	componentDidCatch() {
		writeCopy();
	}
	render() {
		return this.state.error ? (
			<div className="wob-cover" role="alert">
				<h1>{ t( 'The editor stopped' ) }</h1>
				<p>{ t( 'Your work is safe in this browser. Reload to continue where you were.' ) }</p>
				<p><code>{ this.state.error.message }</code></p>
				<button type="button" className="wob-button is-main" onClick={ () => location.reload() }>{ t( 'Reload' ) }</button>
				<a className="wob-button" href={ data.safeUrl }>{ t( 'Open in safe mode' ) }</a>
			</div>
		) : this.props.children;
	}
}

createRoot( document.getElementById( 'wob-editor' )! ).render( <Net><App /></Net> );
