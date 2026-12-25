// Keeps the real page, inside its frame, equal to the elements of the store.
// Text, order and styles change here at once. Only what needs PHP is asked to the server, one fragment at a time.
import { run } from './api';
import { compile } from './css';
import { t } from './i18n';
import { data, elements, get, name, set, subscribe } from './store';
import { find, index } from './tree';
import type { Node } from './types';

/** Attributes that the styles or the visitor's page use. Changing them does not need a new drawing. */
const QUIET = new Set( [ 'styles', 'parts', 'css', 'hide', 'animation', 'effects', 'label', 'conditions', 'interactions', 'classes' ] );

export class Canvas {
	root!: HTMLElement;
	private styles!: HTMLStyleElement;
	private drawn: Node[] = [];
	private waiting = new Set< string >();
	private timer = 0;
	private stop: () => void;
	/** Attribute that is being written in the page. It is already there, so it is not drawn again. */
	writing = '';

	constructor( public doc: Document ) {
		this.root = doc.querySelector( '[data-wob-root]' )!;
		// Ours replaces the one of the last save.
		doc.getElementById( `wob-${ data.document.id }-css` )?.remove();
		doc.getElementById( `wob-${ data.document.id }-inline-css` )?.remove();
		this.styles = doc.head.appendChild( doc.createElement( 'style' ) );
		doc.head.appendChild( doc.createElement( 'style' ) ).textContent = FRAME;
		this.drawn = data.document.nodes;
		this.stop = subscribe( () => this.sync() );
		this.sync();
	}
	destroy() {
		this.stop();
		clearTimeout( this.timer );
	}

	element = ( id: string ) => this.root.querySelector< HTMLElement >( `[data-wob-id="${ CSS.escape( id ) }"]` );

	private seen: unknown[] = [];
	private sync() {
		const { nodes, classes, variables, settings } = get();
		const seen = [ nodes, classes, variables, settings ];
		if ( seen.every( ( item, i ) => item === this.seen[ i ] ) ) {
			return;
		}
		this.seen = seen;
		const values = variables.flatMap( ( group ) => group.items ).map( ( { id, value } ) => `--wob-${ id }:${ value.replace( /[{};<]/g, '' ) }` );
		this.styles.textContent =
			`:root:root{${ values.join( ';' ) }}` +
			compile( nodes, { elements, classes, points: data.design.breakpoints, entrances: {} } ) +
			( settings.background ? `body{background:${ String( settings.background ).replace( /[{};<]/g, '' ) }}` : '' ) +
			String( settings.css ?? '' ).replace( /<\/style/gi, '' );
		this.doc.body.classList.toggle( 'wob-hide-title', !! settings.hideTitle );
		if ( nodes !== this.drawn ) {
			this.children( this.root, this.drawn, nodes );
			this.drawn = nodes;
		}
	}

	private node( before: Node, after: Node ) {
		if ( before === after ) {
			return;
		}
		const element = this.element( after.id );
		const keys = new Set( [ ...Object.keys( before.attrs ), ...Object.keys( after.attrs ) ] );
		const changed = [ ...keys ].filter( ( key ) => before.attrs[ key ] !== after.attrs[ key ] );
		if ( ! element || changed.some( ( key ) => ! QUIET.has( key ) && this.writing !== `${ after.id }:${ key }` ) ) {
			// The button of a tab is drawn by its parent.
			return this.ask( after.type === 'wob/tab' ? index( get().nodes ).get( after.id )!.parent : after.id );
		}
		if ( changed.includes( 'classes' ) ) {
			( before.attrs.classes ?? [] ).forEach( ( id: string ) => element.classList.remove( `wob-c-${ id }` ) );
			( after.attrs.classes ?? [] ).forEach( ( id: string ) => element.classList.add( `wob-c-${ id }` ) );
		}
		if ( before.children === after.children ) {
			return;
		}
		const same = before.children.length === after.children.length && before.children.every( ( child, i ) => child.id === after.children[ i ].id );
		// Only plain boxes have their children directly inside. The others also draw buttons, titles or copies.
		if ( after.type === 'wob/container' && ! after.attrs.link?.url ) {
			this.children( element, before.children, after.children );
		} else if ( same && after.type !== 'wob/listing' ) {
			after.children.forEach( ( child, i ) => this.node( before.children[ i ], child ) );
		} else {
			this.ask( after.id );
		}
	}

	private children( parent: HTMLElement, before: Node[], after: Node[] ) {
		const old = new Map( before.map( ( node ) => [ node.id, node ] ) );
		const keep = new Set( after.map( ( node ) => node.id ) );
		before.forEach( ( node ) => {
			// If it moved to another place it will be found there, or drawn again.
			if ( ! keep.has( node.id ) && ! index( get().nodes ).has( node.id ) ) {
				this.element( node.id )?.remove();
			}
		} );
		let next: Element | null = null;
		for ( const node of [ ...after ].reverse() ) {
			let element = this.element( node.id );
			const previous = old.get( node.id ) ?? find( this.drawn, node.id );
			if ( ! element ) {
				element = this.doc.createElement( 'div' );
				element.dataset.wobId = node.id;
				element.className = 'wob-coming';
				element.textContent = name( node );
				this.ask( node.id );
			}
			if ( element.parentElement !== parent || element.nextElementSibling !== next ) {
				parent.insertBefore( element, next );
			}
			next = element;
			if ( previous ) {
				this.node( previous, node );
			}
		}
	}

	/** Draws an element again soon. Several requests together travel as one. */
	ask( id: string ) {
		this.waiting.add( id );
		clearTimeout( this.timer );
		this.timer = window.setTimeout( () => void this.draw(), 40 );
	}

	private async draw() {
		const { nodes } = get();
		const map = index( nodes );
		const ids = [ ...this.waiting ].filter( ( id ) => {
			for ( let at = map.get( id )?.parent; at; at = map.get( at )?.parent ) {
				if ( this.waiting.has( at ) ) {
					return false;
				}
			}
			return map.has( id );
		} );
		this.waiting.clear();
		if ( ! ids.length ) {
			return;
		}
		const asked = ids.map( ( id ) => map.get( id )!.node );
		try {
			const { html } = await run( 'document-render', { id: data.document.id, nodes: asked, editing: true } );
			const box = this.doc.createElement( 'template' );
			box.innerHTML = html;
			for ( const node of asked ) {
				const drawing = box.content.querySelector( `[data-wob-id="${ CSS.escape( node.id ) }"]` );
				const element = this.element( node.id );
				const now = find( get().nodes, node.id );
				if ( ! element || ! now ) {
					continue;
				}
				if ( now !== node ) {
					// It changed while the answer was coming.
					this.ask( node.id );
				} else if ( drawing && ! element.contains( this.doc.activeElement?.closest( '[contenteditable]' ) ?? null ) ) {
					element.replaceWith( drawing );
				}
			}
			get().selected.forEach( ( id ) => this.reveal( id ) );
		} catch ( error ) {
			ids.forEach( ( id ) => this.element( id )?.classList.add( 'wob-failed' ) );
			set( { notice: { kind: 'error', text: ( error as Error ).message, action: { label: t( 'Try again' ), run: () => ids.forEach( ( id ) => this.ask( id ) ) } } } );
		}
	}

	/** Opens whatever hides an element, as a closed tab. */
	reveal( id: string ) {
		const element = this.element( id );
		for ( let at: HTMLElement | null = element; at && at !== this.root; at = at.parentElement ) {
			if ( at.hidden || at.hasAttribute( 'hidden' ) ) {
				this.show( at.dataset.wobId! );
			}
			if ( at instanceof ( this.doc.defaultView as unknown as typeof globalThis ).HTMLDetailsElement ) {
				at.open = true;
			}
		}
		return element;
	}

	/** Shows a tab in the page, without changing anything in the document. */
	show( id: string ) {
		const panel = this.element( id );
		panel?.parentElement?.querySelectorAll< HTMLElement >( ':scope > [role="tabpanel"]' ).forEach( ( other ) => ( other === panel ? other.removeAttribute( 'hidden' ) : other.setAttribute( 'hidden', '' ) ) );
		this.root.querySelectorAll( `[data-wob-show]` ).forEach( ( button ) => {
			if ( button.parentElement === panel?.parentElement?.querySelector( ':scope > [role="tablist"]' ) ) {
				button.setAttribute( 'aria-selected', String( button.getAttribute( 'data-wob-show' ) === id ) );
			}
		} );
	}
}

/** Only for the frame: hints that never reach the site. */
const FRAME = `
[data-wob-root]{min-height:60vh;padding-block-end:6rem;cursor:default}
[data-wob-id]{cursor:default}
[data-wob-edit]{cursor:text}
[contenteditable]{outline:none;cursor:text;min-width:1ch}
[data-wob-edit]:empty::before{content:"…";opacity:.4}
.wob-container[data-wob-id]:empty{min-height:4.5rem;outline:1px dashed #8d96a8;outline-offset:-1px;background:repeating-linear-gradient(135deg,#8d96a814 0 8px,transparent 8px 16px)}
.wob-coming,.wob-placeholder{padding:1rem;color:#5b6476;font:14px/1.4 system-ui;background:#eef1f7;border-radius:6px;text-align:center}
.wob-coming{animation:wob-coming 1s infinite alternate}
@keyframes wob-coming{to{opacity:.45}}
.wob-failed{outline:2px solid #c8372d}
.wob-foreign{pointer-events:auto}
.wob iframe{pointer-events:none}
@media (prefers-reduced-motion:reduce){.wob-coming{animation:none}}
`;
