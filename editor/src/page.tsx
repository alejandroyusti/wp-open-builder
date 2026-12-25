// The page in its frame: choosing, dragging and writing on it.
import { useEffect, useRef, useState } from 'react';
import { Canvas } from './canvas';
import { onKey } from './keys';
import { t } from './i18n';
import { clean, Formats, pasteClean } from './rich';
import { add, canMove, data, definition, duplicate, elements, full, get, moveTo, name, removeSelected, select, set, setAttrs, use } from './store';
import { accepts, childrenOf, find, index } from './tree';
import type { Control, Node, Sample } from './types';
import { Icon, IconButton } from './ui';

export let canvas: Canvas | null = null;

/** What is being dragged, from any panel. */
export let dragging: { samples?: Sample[]; ids?: string[] } | null = null;
export function drag( event: DragEvent | React.DragEvent, what: typeof dragging ) {
	dragging = what;
	event.dataTransfer!.effectAllowed = 'copyMove';
	event.dataTransfer!.setData( 'text/plain', '' );
}
export const endDrag = () => {
	dragging = null;
	place = null;
};

type Box = { left: number; top: number; width: number; height: number };
type Place = { parent: string; position: number; line: Box };
let place: Place | null = null;

const fits = ( parent: string ) => {
	const type = parent ? find( get().nodes, parent )?.type ?? '' : '';
	return dragging?.ids ? canMove( dragging.ids, parent ) : !! dragging?.samples && accepts( elements, type, dragging.samples[ 0 ].type );
};

/** Where it would go if it were dropped here. */
function findPlace( target: Element | null, x: number, y: number ): Place | null {
	const { nodes } = get();
	const map = index( nodes );
	const boxOf = ( id: string ) => ( id ? canvas!.element( id ) : canvas!.root )?.getBoundingClientRect();
	let id = target?.closest< HTMLElement >( '[data-wob-id]' )?.dataset.wobId ?? '';
	for ( let first = true; ; first = false ) {
		const box = boxOf( id );
		const edge = box ? Math.min( 12, box.height / 4 ) : 0;
		// Near the edge of a box it goes next to it, not inside.
		const nearEdge = first && id && box && ( y - box.top < edge || box.bottom - y < edge );
		if ( box && ! nearEdge && fits( id ) ) {
			return inside( id, box, childrenOf( nodes, id ), x, y );
		}
		if ( ! id ) {
			return null;
		}
		id = map.get( id )?.parent ?? '';
	}
}
function inside( parent: string, box: DOMRect, children: Node[], x: number, y: number ): Place {
	const boxes = children.map( ( child ) => canvas!.element( child.id )?.getBoundingClientRect() );
	let best = -1;
	let distance = Infinity;
	boxes.forEach( ( rect, i ) => {
		if ( rect && rect.width + rect.height ) {
			const away = Math.hypot( Math.max( rect.left - x, 0, x - rect.right ), Math.max( rect.top - y, 0, y - rect.bottom ) );
			if ( away < distance ) {
				distance = away;
				best = i;
			}
		}
	} );
	if ( best < 0 ) {
		return { parent, position: 0, line: { left: box.left + 4, top: box.top + 4, width: box.width - 8, height: Math.max( 4, box.height - 8 ) } };
	}
	const rect = boxes[ best ]!;
	const holder = canvas!.element( children[ best ].id )!.parentElement!;
	const style = canvas!.doc.defaultView!.getComputedStyle( holder );
	const across = ( style.display.includes( 'flex' ) && style.flexDirection.startsWith( 'row' ) ) || ( style.display.includes( 'grid' ) && style.gridTemplateColumns.trim().split( /\s+/ ).length > 1 );
	const after = across ? x > rect.left + rect.width / 2 : y > rect.top + rect.height / 2;
	return {
		parent,
		position: best + ( after ? 1 : 0 ),
		line: across ? { left: ( after ? rect.right : rect.left ) - 2, top: rect.top, width: 4, height: rect.height } : { left: rect.left, top: ( after ? rect.bottom : rect.top ) - 2, width: rect.width, height: 4 },
	};
}

/* Writing in the page */

type Writing = { id: string; path: string; element: HTMLElement; control: Control };
let writing: Writing | null = null;
let onWriting: ( now: Writing | null ) => void = () => {};
let linking = false;

/** The control of an attribute, also inside a list, as in "items.0.text". */
function controlAt( node: Node, path: string ): Control | undefined {
	const [ attr, , field ] = path.split( '.' );
	const control = definition( node )?.controls.find( ( item ) => item.name === attr );
	return field ? control?.fields?.find( ( item ) => item.name === field ) : control;
}
export function write( element: HTMLElement | null | undefined, point?: { x: number; y: number } ) {
	const id = element?.closest< HTMLElement >( '[data-wob-id]' )?.dataset.wobId;
	const node = id ? find( get().nodes, id ) : undefined;
	const path = element?.dataset.wobEdit;
	const control = node && path ? controlAt( node, path ) : undefined;
	if ( ! element || ! node || ! path || ! control || ( ! full && control.design ) || writing?.element === element ) {
		return;
	}
	stopWriting();
	const doc = element.ownerDocument;
	element.contentEditable = control.type === 'richtext' ? 'true' : 'plaintext-only';
	element.setAttribute( 'role', 'textbox' );
	element.setAttribute( 'aria-label', control.label );
	doc.execCommand( 'defaultParagraphSeparator', false, 'p' );
	element.focus();
	const spot = point && doc.caretPositionFromPoint?.( point.x, point.y );
	const range = doc.createRange();
	if ( spot && element.contains( spot.offsetNode ) ) {
		range.setStart( spot.offsetNode, spot.offset );
	} else {
		range.selectNodeContents( element );
	}
	doc.getSelection()?.removeAllRanges();
	doc.getSelection()?.addRange( range );
	writing = { id: node.id, path, element, control };
	onWriting( writing );
}
function keepText() {
	if ( ! writing || ! canvas ) {
		return;
	}
	const { id, path, element, control } = writing;
	const node = find( get().nodes, id );
	if ( ! node ) {
		return;
	}
	const value = control.type === 'richtext' ? clean( element.innerHTML, control.block ) : element.innerText.replace( /\n$/, '' );
	const [ attr, at, field ] = path.split( '.' );
	canvas.writing = `${ id }:${ attr }`;
	setAttrs( id, { [ attr ]: field ? node.attrs[ attr ].map( ( item: object, i: number ) => ( i === Number( at ) ? { ...item, [ field ]: value } : item ) ) : value }, path );
	canvas.writing = '';
}
export function stopWriting() {
	if ( writing ) {
		const { element } = writing;
		writing = null;
		[ 'contenteditable', 'role', 'aria-label' ].forEach( ( attr ) => element.removeAttribute( attr ) );
		onWriting( null );
	}
}

/* The frame */

function connect( doc: Document, frame: HTMLIFrameElement ) {
	const idAt = ( target: EventTarget | null ) => ( target as Element | null )?.closest?.< HTMLElement >( '[data-wob-id]' )?.dataset.wobId ?? '';
	const on = < K extends keyof DocumentEventMap >( type: K, listener: ( event: DocumentEventMap[ K ] ) => void ) => doc.addEventListener( type, listener, true );
	on( 'click', ( event ) => {
		const target = event.target as Element;
		// Nothing of the page works while it is being edited.
		if ( target.closest( 'a,button,summary,input,select,textarea,label,form' ) ) {
			event.preventDefault();
		}
		const tab = target.closest< HTMLElement >( '[data-wob-show]' )?.dataset.wobShow;
		const id = tab ?? idAt( target );
		if ( tab ) {
			canvas?.show( tab );
		}
		if ( writing && writing.element.contains( target ) ) {
			return;
		}
		stopWriting();
		event.stopPropagation();
		if ( ! id ) {
			return select( [] );
		}
		const { selected } = get();
		if ( event.shiftKey || event.ctrlKey || event.metaKey ) {
			return select( selected.includes( id ) ? selected.filter( ( other ) => other !== id ) : [ ...selected, id ] );
		}
		if ( selected.length === 1 && selected[ 0 ] === id ) {
			return write( target.closest< HTMLElement >( '[data-wob-edit]' ), event );
		}
		select( [ id ] );
	} );
	on( 'dblclick', ( event ) => write( ( event.target as Element ).closest< HTMLElement >( '[data-wob-edit]' ), event ) );
	on( 'submit', ( event ) => event.preventDefault() );
	on( 'pointerover', ( event ) => {
		const id = idAt( event.target );
		if ( id !== get().hovered ) {
			set( { hovered: id } );
		}
	} );
	doc.documentElement.addEventListener( 'pointerleave', () => set( { hovered: '' } ) );
	on( 'input', keepText );
	on( 'focusout', ( event ) => {
		if ( writing && event.target === writing.element && ! linking ) {
			stopWriting();
		}
	} );
	on( 'paste', ( event ) => writing?.control.type === 'richtext' && pasteClean( event, doc, !! writing.control.block ) );
	on( 'keydown', ( event ) => {
		if ( writing ) {
			if ( event.key === 'Escape' || ( event.key === 'Enter' && writing.control.type !== 'richtext' && writing.control.type !== 'textarea' ) ) {
				event.preventDefault();
				stopWriting();
			} else if ( event.key === 'Enter' && ! writing.control.block ) {
				event.preventDefault();
				doc.execCommand( 'insertLineBreak' );
			}
			if ( ! ( ( event.ctrlKey || event.metaKey ) && event.key.toLowerCase() === 's' ) ) {
				return;
			}
		}
		onKey( event );
	} );
	on( 'pointerdown', ( event ) => {
		doc.querySelectorAll( '[data-wob-root] [draggable="true"]' ).forEach( ( old ) => old.removeAttribute( 'draggable' ) );
		if ( full && ! writing?.element.contains( event.target as Element ) ) {
			canvas?.element( idAt( event.target ) )?.setAttribute( 'draggable', 'true' );
		}
		// The popovers of the panels close, as with any click outside.
		document.querySelectorAll< HTMLElement >( '.wob-popover:popover-open' ).forEach( ( box ) => box.hidePopover() );
	} );
	on( 'dragstart', ( event ) => {
		const id = idAt( event.target );
		if ( ! id || ! full ) {
			return event.preventDefault();
		}
		const { selected } = get();
		if ( ! selected.includes( id ) ) {
			select( [ id ] );
		}
		drag( event, { ids: get().selected } );
	} );
	on( 'dragover', ( event ) => {
		if ( ! dragging ) {
			return;
		}
		place = findPlace( event.target as Element, event.clientX, event.clientY );
		if ( place ) {
			event.preventDefault();
		}
		// The page moves alone near the edges.
		const { innerHeight } = frame.contentWindow!;
		if ( event.clientY < 60 || event.clientY > innerHeight - 60 ) {
			frame.contentWindow!.scrollBy( 0, event.clientY < 60 ? -12 : 12 );
		}
	} );
	on( 'drop', ( event ) => {
		event.preventDefault();
		if ( place && dragging?.ids ) {
			moveTo( dragging.ids, place.parent, place.position );
		} else if ( place && dragging?.samples ) {
			add( dragging.samples, place );
		}
		endDrag();
	} );
	on( 'dragend', endDrag );
	on( 'dragleave', ( event ) => ! event.relatedTarget && ( place = null ) );
}

const WIDTHS = { base: 0, tablet: 820, mobile: 390 };

export function Page() {
	const holder = useRef< HTMLDivElement >( null );
	const frame = useRef< HTMLIFrameElement >( null );
	const over = useRef< HTMLDivElement >( null );
	const line = useRef< HTMLDivElement >( null );
	const [ size, setSize ] = useState( { width: 1200, height: 800 } );
	const [ problem, setProblem ] = useState( '' );
	const [ loading, setLoading ] = useState( true );
	const [ text, setText ] = useState< Writing | null >( null );
	const device = use( ( state ) => state.device );
	const selected = use( ( state ) => state.selected );
	const hovered = use( ( state ) => state.hovered );
	const nodes = use( ( state ) => state.nodes );

	const { breakpoints } = data.design;
	const wanted = device === 'base' ? Math.max( size.width, breakpoints.tablet + 1 ) : Math.min( WIDTHS[ device ], breakpoints[ device ] );
	const scale = Math.min( 1, size.width / wanted );

	useEffect( () => {
		onWriting = setText;
		const watch = new ResizeObserver( ( [ entry ] ) => setSize( { width: entry.contentRect.width, height: entry.contentRect.height } ) );
		watch.observe( holder.current! );
		return () => watch.disconnect();
	}, [] );

	// The marks follow the page on every frame: it can move for many reasons, as an image that finishes loading.
	const scaled = useRef( scale );
	scaled.current = scale;
	useEffect( () => {
		let next = 0;
		const put = ( mark: HTMLElement, box?: Box | null ) => {
			const by = scaled.current;
			mark.hidden = ! box;
			if ( box ) {
				mark.style.transform = `translate(${ box.left * by }px,${ box.top * by }px)`;
				mark.style.width = `${ box.width * by }px`;
				mark.style.height = `${ box.height * by }px`;
				mark.classList.toggle( 'is-low', box.top * by < 34 );
			}
		};
		const follow = () => {
			next = requestAnimationFrame( follow );
			over.current?.querySelectorAll< HTMLElement >( '[data-for]' ).forEach( ( mark ) => put( mark, canvas?.element( mark.dataset.for! )?.getBoundingClientRect() ) );
			if ( line.current ) {
				put( line.current, place?.line );
			}
		};
		follow();
		return () => cancelAnimationFrame( next );
	}, [] );

	const ready = () => {
		const doc = frame.current?.contentDocument;
		canvas?.destroy();
		canvas = null;
		setLoading( false );
		if ( ! doc?.querySelector( '[data-wob-root]' ) ) {
			return setProblem( data.safe ? t( 'The page cannot be shown here, not even in safe mode. Look at Tools, System status, for the cause.' ) : t( 'The theme or another plugin does not let the page be shown here.' ) );
		}
		setProblem( '' );
		canvas = new Canvas( doc );
		connect( doc, frame.current! );
	};

	// What is chosen in another panel comes into view.
	useEffect( () => {
		const element = selected.length === 1 ? canvas?.reveal( selected[ 0 ] ) : null;
		const box = element?.getBoundingClientRect();
		if ( box && ( box.bottom < 0 || box.top > size.height / scale ) ) {
			element!.scrollIntoView( { block: 'center', behavior: matchMedia( '(prefers-reduced-motion:reduce)' ).matches ? 'auto' : 'smooth' } );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only when the selection changes.
	}, [ selected ] );

	const one = selected.length === 1 ? index( nodes ).get( selected[ 0 ] ) : undefined;
	return (
		<main className="wob-canvas" ref={ holder } aria-label={ t( 'Page' ) }>
			<div className="wob-frame" style={ { width: wanted * scale, height: size.height } }>
				<iframe ref={ frame } src={ data.frame } title={ t( 'Page being edited' ) } onLoad={ ready } style={ { width: wanted, height: size.height / scale, transform: `scale(${ scale })` } } />
				<div className="wob-over" ref={ over }>
					{ hovered && ! selected.includes( hovered ) && index( nodes ).has( hovered ) && (
						<div className="wob-box is-hover" data-for={ hovered } hidden>
							<span className="wob-box-name">{ name( find( nodes, hovered )! ) }</span>
						</div>
					) }
					{ selected.map( ( id ) => (
						<div key={ id } className={ `wob-box${ text?.id === id ? ' is-writing' : '' }` } data-for={ id } hidden>
							{ one && ! text && (
								<div className="wob-box-bar">
									<span className="wob-box-name">{ name( one.node ) }</span>
									{ one.parent && <IconButton icon="corner-left-up" label={ t( 'Select the box that contains it' ) } onClick={ () => select( [ one.parent ] ) } /> }
									{ full && (
										<>
											<span className="wob-ib is-grab" draggable title={ t( 'Drag to move' ) } onDragStart={ ( event ) => drag( event, { ids: [ id ] } ) } onDragEnd={ endDrag }>
												<Icon name="grip-vertical" />
											</span>
											<IconButton icon="plus" label={ t( 'Add below' ) } onClick={ () => set( { left: 'add' } ) } />
											<IconButton icon="copy" label={ t( 'Duplicate' ) } keys="Ctrl+D" onClick={ () => duplicate() } />
											<IconButton icon="trash" label={ t( 'Delete' ) } keys="Del" onClick={ () => removeSelected() } />
										</>
									) }
								</div>
							) }
							{ text?.id === id && text.control.type === 'richtext' && (
								<div className="wob-box-bar">
									<Formats doc={ () => text.element.ownerDocument } block={ text.control.block } onLink={ ( open ) => ( linking = open ) } />
								</div>
							) }
						</div>
					) ) }
					<div className="wob-line" ref={ line } hidden />
				</div>
				{ loading && <p className="wob-cover" role="status">{ t( 'Loading the page…' ) }</p> }
				{ problem && (
					<div className="wob-cover" role="alert">
						<p>{ problem }</p>
						{ ! data.safe && <a className="wob-button is-main" href={ data.safeUrl }>{ t( 'Open in safe mode' ) }</a> }
					</div>
				) }
				{ ! loading && ! problem && ! nodes.length && full && (
					<div className="wob-empty">
						<p>{ t( 'This page is empty. Drag an element here, or start with a ready-made section.' ) }</p>
						<button type="button" className="wob-button is-main" onClick={ () => set( { left: 'add' } ) }>{ t( 'Add something' ) }</button>
					</div>
				) }
			</div>
		</main>
	);
}
