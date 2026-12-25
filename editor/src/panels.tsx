// The panels of the left side.
import { useEffect, useMemo, useRef, useState } from 'react';
import { run } from './api';
import { chooseMedia, isEmptyDocument, Terms } from './controls';
import { Color, Size } from './design';
import { t } from './i18n';
import { drag, endDrag, dragging } from './page';
import { add, canMove, change, data, definition, full, get, load, moveTo, name, nudge, refreshDesign, sample, select, set, setAttrs, setVariable, use } from './store';
import { find as findIn, index } from './tree';
import type { Attrs, Collection, Fields, Node, Sample } from './types';
import { Dialog, Icon, IconButton, Row, Section, Select, TextInput, Toggle, useSearch } from './ui';

/* Add */

const GROUPS = (): [ string, string ][] => [
	[ 'layout', t( 'Boxes and columns' ) ],
	[ 'basic', t( 'Basic' ) ],
	[ 'media', t( 'Images and video' ) ],
	[ 'interactive', t( 'Interactive' ) ],
	[ 'site', t( 'Parts of the site' ) ],
	[ 'shop', t( 'Shop' ) ],
];
type Tile = { key: string; title: string; description: string; icon: string; group: string; sample: Sample };
export const tiles = (): Tile[] => [
	...data.elements
		.filter( ( element ) => element.available && ! element.hidden && ! element.parent )
		.flatMap( ( element ) => {
			const own: Tile = { key: element.name, title: element.title, description: element.description, icon: element.icon, group: element.group, sample: sample( element.name ) };
			return [ ...( element.name === 'wob/container' ? [] : [ own ] ), ...element.variants.map( ( variant, i ) => ( { ...own, key: `${ element.name }:${ i }`, title: variant.title, icon: variant.icon, sample: sample( element.name, variant ) } ) ), ...( element.name === 'wob/container' ? [ own ] : [] ) ];
		} ),
	...data.lists.component.map( ( component ) => ( { key: `component:${ component.value }`, title: component.label, description: t( 'Component' ), icon: 'component', group: 'components', sample: { type: 'wob/component', attrs: { ref: component.value } } } ) ),
];

function Tiles( { list }: { list: Tile[] } ) {
	return (
		<div className="wob-tiles">
			{ list.map( ( tile ) => (
				<button key={ tile.key } type="button" title={ tile.description } draggable onDragStart={ ( event ) => drag( event, { samples: [ tile.sample ] } ) } onDragEnd={ endDrag } onClick={ () => add( [ tile.sample ] ) }>
					<Icon name={ tile.icon } />
					{ tile.title }
				</button>
			) ) }
		</div>
	);
}

type Design = { id: string; title: string; group: string; kind: string; own: boolean; image?: string };
export function AddPanel() {
	const [ search, setSearch ] = useState( '' );
	const [ tab, setTab ] = useState< 'elements' | 'library' >( 'elements' );
	const all = useMemo( tiles, [] );
	const words = search.toLowerCase().trim();
	const found = all.filter( ( tile ) => `${ tile.title } ${ tile.description } ${ tile.key }`.toLowerCase().includes( words ) );
	const inside = use( ( state ) => state.selected.at( -1 ) );
	const spot = inside ? findIn( get().nodes, inside ) : undefined;
	return (
		<>
			<div className="wob-tabs" role="tablist" aria-label={ t( 'What to add' ) }>
				<button type="button" role="tab" aria-selected={ tab === 'elements' } onClick={ () => setTab( 'elements' ) }>{ t( 'Elements' ) }</button>
				<button type="button" role="tab" aria-selected={ tab === 'library' } onClick={ () => setTab( 'library' ) }>{ t( 'Ready-made' ) }</button>
			</div>
			<TextInput type="search" value={ search } onChange={ setSearch } placeholder={ tab === 'elements' ? t( 'Search an element' ) : t( 'Search a design' ) } aria-label={ t( 'Search' ) } />
			<p className="wob-help">{ spot ? t( 'It will be added next to or inside "%s". You can also drag it.', name( spot ) ) : t( 'It will be added at the end of the page. You can also drag it.' ) }</p>
			{ tab === 'library' ? (
				<Library search={ words } />
			) : words ? (
				found.length ? <Tiles list={ found } /> : <p className="wob-help">{ t( 'There is no element with that name.' ) }</p>
			) : (
				[ ...GROUPS(), [ 'components', t( 'Your components' ) ], [ 'other', t( 'From other plugins' ) ] ].map( ( [ group, title ] ) => {
					const list = all.filter( ( tile ) => tile.group === group || ( group === 'other' && ! [ ...GROUPS().map( ( [ id ] ) => id ), 'components' ].includes( tile.group ) ) );
					return list.length ? <Section key={ group } title={ title } open={ ! [ 'site', 'shop' ].includes( group ) }><Tiles list={ list } /></Section> : null;
				} )
			) }
		</>
	);
}

function Library( { search }: { search: string } ) {
	const [ reload, setReload ] = useState( 0 );
	const [ designs, error ] = useSearch( String( reload ), async (): Promise< Design[] > => ( await run( 'library-list' ) ).designs, [] );
	const [ busy, setBusy ] = useState( '' );
	const use = async ( design: Design ) => {
		setBusy( design.id );
		try {
			add( ( await run( 'library-get', { id: design.id } ) ).nodes );
		} catch ( problem ) {
			set( { notice: { kind: 'error', text: ( problem as Error ).message } } );
		}
		setBusy( '' );
	};
	const remove = ( design: Design ) => run( 'library-delete', { id: design.id } ).then( () => setReload( reload + 1 ), ( problem: Error ) => set( { notice: { kind: 'error', text: problem.message } } ) );
	// Headers, footers and popups only make sense in their own documents.
	const fits = ( design: Design ) => design.own || data.own || [ 'section', 'page' ].includes( design.kind );
	const found = designs.filter( ( design ) => fits( design ) && `${ design.title } ${ design.group }`.toLowerCase().includes( search ) );
	return (
		<>
			{ error && <p className="wob-error">{ error }</p> }
			{ [ ...new Set( found.map( ( design ) => design.group ) ) ].map( ( group ) => (
				<Section key={ group } title={ group } open>
					<div className="wob-designs">
						{ found.filter( ( design ) => design.group === group ).map( ( design ) => (
							<div key={ design.id } className="wob-design">
								<button type="button" disabled={ !! busy } aria-busy={ busy === design.id } onClick={ () => void use( design ) }>
									{ design.image ? <img src={ design.image } alt="" loading="lazy" /> : <Icon name="layout-template" /> }
									{ design.title }
								</button>
								{ design.own && <IconButton icon="trash" label={ t( 'Delete "%s" from the library', design.title ) } onClick={ () => void remove( design ) } /> }
							</div>
						) ) }
					</div>
				</Section>
			) ) }
			<button type="button" className="wob-button" onClick={ () => set( { dialog: 'save-library' } ) }>{ t( 'Save what is selected as a design' ) }</button>
		</>
	);
}

/* Layers */

export function LayersPanel() {
	const nodes = use( ( state ) => state.nodes );
	const selected = use( ( state ) => state.selected );
	const [ closed, setClosed ] = useState< Set< string > >( new Set() );
	const [ naming, setNaming ] = useState( '' );
	const [ over, setOver ] = useState< { id: string; where: 'before' | 'after' | 'inside' } | null >( null );
	const tree = useRef< HTMLUListElement >( null );
	const map = index( nodes );
	const visible = [ ...map.values() ].filter( ( { parent } ) => {
		for ( let at = parent; at; at = map.get( at )!.parent ) {
			if ( closed.has( at ) ) {
				return false;
			}
		}
		return true;
	} );
	useEffect( () => {
		tree.current?.querySelector( '[aria-selected="true"]' )?.scrollIntoView( { block: 'nearest' } );
	}, [ selected ] );
	const focus = ( id?: string ) => {
		if ( id ) {
			select( [ id ] );
			requestAnimationFrame( () => tree.current?.querySelector< HTMLElement >( `[data-id="${ id }"]` )?.focus() );
		}
	};
	const fold = ( id: string, close: boolean ) => setClosed( ( old ) => { const next = new Set( old ); next[ close ? 'add' : 'delete' ]( id ); return next; } );
	const onKeyDown = ( event: React.KeyboardEvent, node: Node ) => {
		if ( event.altKey && event.key.startsWith( 'Arrow' ) ) {
			nudge( ( { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'out', ArrowRight: 'in' } as const )[ event.key as 'ArrowUp' ] );
			requestAnimationFrame( () => focus( node.id ) );
		} else {
			const at = visible.findIndex( ( item ) => item.node.id === node.id );
			const keys: Record< string, () => void > = {
				ArrowDown: () => focus( visible[ at + 1 ]?.node.id ),
				ArrowUp: () => focus( visible[ at - 1 ]?.node.id ),
				Home: () => focus( visible[ 0 ]?.node.id ),
				End: () => focus( visible.at( -1 )?.node.id ),
				ArrowRight: () => ( closed.has( node.id ) ? fold( node.id, false ) : focus( node.children[ 0 ]?.id ) ),
				ArrowLeft: () => ( node.children.length && ! closed.has( node.id ) ? fold( node.id, true ) : focus( map.get( node.id )?.parent ) ),
				F2: () => setNaming( node.id ),
			};
			if ( ! keys[ event.key ] ) {
				return;
			}
			keys[ event.key ]();
		}
		event.preventDefault();
		event.stopPropagation();
	};
	const target = ( event: React.DragEvent, node: Node ) => {
		if ( ! dragging ) {
			return;
		}
		const box = event.currentTarget.getBoundingClientRect();
		const y = ( event.clientY - box.top ) / box.height;
		const parent = map.get( node.id )!.parent;
		const ids = dragging.ids;
		const inside = ids ? canMove( ids, node.id ) : !! definition( node )?.container;
		const beside = ids ? canMove( ids, parent ) : true;
		const where = inside && ( ! beside || ( y > 0.3 && y < 0.7 ) ) ? 'inside' : beside ? ( y < 0.5 ? 'before' : 'after' ) : null;
		setOver( where && { id: node.id, where } );
		if ( where ) {
			event.preventDefault();
		}
	};
	const drop = ( event: React.DragEvent, node: Node ) => {
		event.preventDefault();
		if ( over && dragging ) {
			const { parent, position } = map.get( node.id )!;
			const spot = over.where === 'inside' ? { parent: node.id, position: node.children.length } : { parent, position: position + ( over.where === 'after' ? 1 : 0 ) };
			if ( dragging.ids ) {
				moveTo( dragging.ids, spot.parent, spot.position );
			} else {
				add( dragging.samples!, spot );
			}
		}
		setOver( null );
		endDrag();
	};
	if ( isEmptyDocument() ) {
		return <p className="wob-help">{ t( 'The page is empty.' ) }</p>;
	}
	return (
		<>
			<ul className="wob-tree" role="tree" aria-label={ t( 'Layers' ) } aria-multiselectable ref={ tree }>
				{ visible.map( ( { node, depth } ) => (
					<li
						key={ node.id }
						role="treeitem"
						data-id={ node.id }
						data-over={ over?.id === node.id ? over.where : undefined }
						aria-level={ depth + 1 }
						aria-selected={ selected.includes( node.id ) }
						aria-expanded={ node.children.length ? ! closed.has( node.id ) : undefined }
						tabIndex={ ( selected[ 0 ] ?? visible[ 0 ].node.id ) === node.id ? 0 : -1 }
						style={ { paddingInlineStart: `${ depth * 14 + 4 }px` } }
						draggable={ full && ! naming }
						onDragStart={ ( event ) => { if ( ! selected.includes( node.id ) ) { select( [ node.id ] ); } drag( event, { ids: get().selected } ); } }
						onDragOver={ ( event ) => target( event, node ) }
						onDragLeave={ () => setOver( null ) }
						onDrop={ ( event ) => drop( event, node ) }
						onDragEnd={ endDrag }
						onClick={ ( event ) => select( event.shiftKey || event.ctrlKey || event.metaKey ? ( selected.includes( node.id ) ? selected.filter( ( id ) => id !== node.id ) : [ ...selected, node.id ] ) : [ node.id ] ) }
						onDoubleClick={ () => full && setNaming( node.id ) }
						onKeyDown={ ( event ) => ! naming && onKeyDown( event, node ) }
						onPointerEnter={ () => set( { hovered: node.id } ) }
						onPointerLeave={ () => set( { hovered: '' } ) }
					>
						<span className={ `wob-fold${ closed.has( node.id ) ? ' is-closed' : '' }` } aria-hidden="true" onClick={ ( event ) => { event.stopPropagation(); fold( node.id, ! closed.has( node.id ) ); } }>{ node.children.length > 0 && <Icon name="chevron-down" /> }</span>
						<Icon name={ definition( node )?.icon ?? 'box' } />
						{ naming === node.id ? (
							<input autoFocus className="wob-input" aria-label={ t( 'Name' ) } defaultValue={ name( node ) } onKeyDown={ ( event ) => { event.stopPropagation(); if ( event.key === 'Enter' ) { event.currentTarget.blur(); } else if ( event.key === 'Escape' ) { setNaming( '' ); } } } onBlur={ ( event ) => { setAttrs( node.id, { label: event.target.value.trim() || undefined } ); setNaming( '' ); } } />
						) : (
							<span className="wob-tree-name">{ name( node ) }</span>
						) }
						{ ( node.attrs.hide ?? [] ).length > 0 && <Icon name="eye-off" /> }
					</li>
				) ) }
			</ul>
			<p className="wob-help">{ t( 'Drag to change the order. With the keyboard: arrows to move around, Alt and arrows to move the element, F2 to rename it.' ) }</p>
		</>
	);
}

/* Global design */

function Fonts( { group }: { group: Collection } ) {
	const [ choosing, setChoosing ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ fonts, error ] = useSearch( choosing ? search : '\0', async ( text ): Promise< { slug: string; name: string; preview: string }[] > => ( text === '\0' ? [] : ( await run( 'design-fonts', { search: text } ) ).fonts ), [] );
	const install = async ( slug: string ) => {
		setBusy( true );
		try {
			await run( 'design-font-install', { slug, variable: choosing } );
			await refreshDesign();
			set( { notice: { kind: 'info', text: t( 'Font installed on your site. Visitors do not connect to Google. Reload the editor to see it.' ) } } );
			setChoosing( '' );
		} catch ( problem ) {
			set( { notice: { kind: 'error', text: ( problem as Error ).message } } );
		}
		setBusy( false );
	};
	return (
		<>
			{ group.items.map( ( item ) => (
				<Row key={ item.id } label={ item.label } stacked>
					{ ( id ) => (
						<div className="wob-inline">
							<TextInput id={ id } value={ item.value === 'inherit' ? '' : item.value } placeholder={ t( 'The one of the theme' ) } onChange={ ( value ) => setVariable( group.id, { id: item.id, value: value || 'inherit' } ) } />
							<button type="button" className="wob-button" onClick={ () => ( setChoosing( item.id ), setSearch( '' ) ) }>{ t( 'Choose' ) }</button>
						</div>
					) }
				</Row>
			) ) }
			{ choosing && (
				<Dialog title={ t( 'Choose a font' ) } onClose={ () => setChoosing( '' ) }>
					<TextInput type="search" autoFocus value={ search } onChange={ setSearch } placeholder={ t( 'Search by name' ) } aria-label={ t( 'Search fonts' ) } />
					{ error && <p className="wob-error">{ error }</p> }
					<ul className="wob-found is-open is-tall" aria-busy={ busy }>
						{ fonts.map( ( font ) => <li key={ font.slug }><button type="button" disabled={ busy } onClick={ () => void install( font.slug ) }>{ font.preview ? <img src={ font.preview } alt={ font.name } loading="lazy" /> : font.name }</button></li> ) }
					</ul>
				</Dialog>
			) }
		</>
	);
}

export function DesignPanel() {
	const variables = use( ( state ) => state.variables );
	const classes = use( ( state ) => state.classes );
	const nodes = use( ( state ) => state.nodes );
	const [ busy, setBusy ] = useState( false );
	const slug = ( label: string ) => label.toLowerCase().normalize( 'NFD' ).replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' );
	const fromTheme = async () => {
		setBusy( true );
		try {
			await run( 'design-from-theme' );
			await refreshDesign();
			set( { notice: { kind: 'info', text: t( 'Done. These are now the colors and fonts of your theme.' ) } } );
		} catch ( problem ) {
			set( { notice: { kind: 'error', text: ( problem as Error ).message } } );
		}
		setBusy( false );
	};
	if ( ! data.canDesign ) {
		return <p className="wob-help">{ t( 'Your role cannot change the design of the whole site.' ) }</p>;
	}
	return (
		<>
			<p className="wob-help">{ t( 'What you change here changes on the whole site when you save.' ) }</p>
			{ variables.map( ( group ) => (
				<Section key={ group.id } title={ group.label } open={ group.id === 'colors' }>
					{ group.id === 'fonts' ? <Fonts group={ group } /> : group.items.map( ( item ) => (
						<Row key={ item.id } label={ item.label } stacked>
							{ ( id ) => group.id === 'colors' ? (
								<div className="wob-inline">
									<input type="color" aria-label={ item.label } value={ /^#[0-9a-f]{6}$/i.test( item.value ) ? item.value : '#000000' } onChange={ ( event ) => setVariable( group.id, { id: item.id, value: event.target.value } ) } />
									<TextInput id={ id } value={ item.value } onChange={ ( value ) => setVariable( group.id, { id: item.id, value } ) } />
								</div>
							) : <Size id={ id } label={ item.label } value={ item.value } onChange={ ( value ) => value && setVariable( group.id, { id: item.id, value } ) } /> }
						</Row>
					) ) }
					{ group.id !== 'fonts' && (
						<form className="wob-inline" onSubmit={ ( event ) => { event.preventDefault(); const field = event.currentTarget.elements.namedItem( 'label' ) as HTMLInputElement; const label = field.value.trim(); if ( slug( label ) ) { setVariable( group.id, { id: `${ group.id === 'colors' ? 'color' : 'size' }-${ slug( label ) }`, label, value: group.id === 'colors' ? '#888888' : '1rem' } ); field.value = ''; } } }>
							<input name="label" className="wob-input" placeholder={ t( 'Name of a new one' ) } aria-label={ t( 'Name of a new one' ) } />
							<button type="submit" className="wob-button">{ t( 'Add' ) }</button>
						</form>
					) }
				</Section>
			) ) }
			<Section title={ t( 'Shared styles' ) } open={ classes.length > 0 }>
				{ ! classes.length && <p className="wob-help">{ t( 'There are none yet. Choose an element and, in Design, create one from its look.' ) }</p> }
				<ul className="wob-plain">
					{ classes.map( ( item ) => {
						const here = [ ...index( nodes ).values() ].filter( ( { node } ) => node.attrs.classes?.includes( item.id ) );
						return (
							<li key={ item.id } className="wob-inline">
								<TextInput aria-label={ t( 'Name of the style' ) } value={ item.label } onChange={ ( label ) => change( { classes: classes.map( ( old ) => ( old === item ? { ...old, label } : old ) ) }, `class:${ item.id }` ) } />
								<button type="button" className="wob-button" disabled={ ! here.length } title={ t( 'Elements of this page that use it' ) } onClick={ () => ( select( here.map( ( { node } ) => node.id ) ), set( { target: item.id, tab: 'design' } ) ) }>{ here.length }</button>
							</li>
						);
					} ) }
				</ul>
			</Section>
			<button type="button" className="wob-button" disabled={ busy } onClick={ () => void fromTheme() }>{ t( 'Use the colors and fonts of my theme' ) }</button>
		</>
	);
}

/* Page */

const PLACES = (): [ string, string ][] => [
	[ 'all', t( 'The whole site' ) ],
	[ 'front_page', t( 'The home page' ) ],
	[ 'singular', t( 'Every entry and page' ) ],
	...data.lists.post_type.map( ( type ) => [ `singular:${ type.value }`, t( 'Each one of: %s', type.label ) ] as [ string, string ] ),
	[ 'archive', t( 'Every list of entries' ) ],
	...data.lists.post_type.filter( ( type ) => type.value !== 'page' ).map( ( type ) => [ `archive:${ type.value }`, t( 'The list of: %s', type.label ) ] as [ string, string ] ),
	...data.lists.taxonomy.map( ( type ) => [ `taxonomy:${ type.value }`, t( 'The lists by: %s', type.label ) ] as [ string, string ] ),
	[ 'author', t( 'The entries of an author' ) ],
	[ 'date', t( 'The entries of a date' ) ],
	[ 'search', t( 'The search results' ) ],
	[ '404', t( 'The page not found' ) ],
];
function Places( { label, value, onChange }: { label: string; value: string[]; onChange: ( value: string[] ) => void } ) {
	const places = PLACES();
	const title = ( key: string ) => places.find( ( [ id ] ) => id === key )?.[ 1 ] ?? key.replace( /^term:/, '' ).replace( /^post:/, `${ t( 'Entry' ) } ` );
	return (
		<Row label={ label } stacked>
			{ ( id ) => (
				<>
					<div className="wob-chips">{ value.map( ( key ) => <span key={ key } className="wob-chip">{ title( key ) }<button type="button" aria-label={ t( 'Remove %s', title( key ) ) } onClick={ () => onChange( value.filter( ( other ) => other !== key ) ) }>×</button></span> ) }</div>
					<Select id={ id } value="" onChange={ ( key ) => key && onChange( [ ...new Set( [ ...value, key ] ) ] ) } options={ [ [ '', t( 'Add…' ) ], ...places ] } />
					<Terms id="" value={ [] } onChange={ ( [ term ] ) => term && onChange( [ ...new Set( [ ...value, `term:${ term }` ] ) ] ) } />
				</>
			) }
		</Row>
	);
}

export function PagePanel() {
	const fields = use( ( state ) => state.fields );
	const settings = use( ( state ) => state.settings );
	const [ image, setImage ] = useState( '' );
	const { type } = data.document;
	const put = ( what: Partial< Fields > ) => change( { fields: { ...fields, ...what } }, `fields:${ Object.keys( what ) }` );
	const set1 = ( what: Attrs ) => change( { settings: { ...settings, ...what } }, `settings:${ Object.keys( what ) }` );
	const template: Attrs = settings.template ?? {};
	const popup: Attrs = settings.popup ?? {};
	return (
		<>
			<Row label={ t( 'Title' ) } stacked>{ ( id ) => <TextInput id={ id } value={ fields.title } onChange={ ( title ) => put( { title } ) } /> }</Row>
			{ type === 'wob_template' && (
				<Section title={ t( 'Where it is used' ) } open>
					<Row label={ t( 'It is' ) }>{ ( id ) => <Select id={ id } value={ template.kind ?? '' } onChange={ ( kind ) => set1( { template: { ...template, kind } } ) } options={ [ [ '', t( 'Choose…' ) ], [ 'header', t( 'A header' ) ], [ 'footer', t( 'A footer' ) ], [ 'content', t( 'The content' ) ] ] } /> }</Row>
					<Places label={ t( 'Show on' ) } value={ template.include ?? [] } onChange={ ( include ) => set1( { template: { ...template, include } } ) } />
					<Places label={ t( 'Except on' ) } value={ template.exclude ?? [] } onChange={ ( exclude ) => set1( { template: { ...template, exclude } } ) } />
					<Row label={ t( 'Priority if there are several' ) }>{ ( id ) => <TextInput id={ id } type="number" value={ String( template.priority ?? '' ) } onChange={ ( value ) => set1( { template: { ...template, priority: Number( value ) || 0 } } ) } /> }</Row>
				</Section>
			) }
			{ type === 'wob_popup' && (
				<Section title={ t( 'How it opens' ) } open>
					<Row label={ t( 'Shape' ) }>{ ( id ) => <Select id={ id } value={ popup.kind ?? 'modal' } onChange={ ( kind ) => set1( { popup: { ...popup, kind } } ) } options={ [ [ 'modal', t( 'In the center' ) ], [ 'left', t( 'Panel on the left' ) ], [ 'right', t( 'Panel on the right' ) ], [ 'top', t( 'Bar at the top' ) ], [ 'bottom', t( 'Bar at the bottom' ) ] ] } /> }</Row>
					<Row label={ t( 'It opens' ) }>{ ( id ) => <Select id={ id } value={ popup.trigger ?? 'click' } onChange={ ( trigger ) => set1( { popup: { ...popup, trigger } } ) } options={ [ [ 'click', t( 'With a link or button' ) ], [ 'load', t( 'After some seconds' ) ], [ 'scroll', t( 'After scrolling a part of the page' ) ], [ 'exit', t( 'When the visitor is about to leave' ) ], [ 'idle', t( 'After some seconds without activity' ) ] ] } /> }</Row>
					{ [ 'load', 'scroll', 'idle' ].includes( popup.trigger ) && <Row label={ popup.trigger === 'scroll' ? t( 'Percentage of the page' ) : t( 'Seconds' ) }>{ ( id ) => <TextInput id={ id } type="number" min={ 0 } value={ String( popup.value ?? '' ) } onChange={ ( value ) => set1( { popup: { ...popup, value: Number( value ) || 0 } } ) } /> }</Row> }
					{ ( popup.trigger ?? 'click' ) !== 'click' && (
						<>
							<Row label={ t( 'How often' ) }>{ ( id ) => <Select id={ id } value={ popup.frequency ?? 'session' } onChange={ ( frequency ) => set1( { popup: { ...popup, frequency } } ) } options={ [ [ 'always', t( 'Always' ) ], [ 'session', t( 'Once per visit' ) ], [ 'days', t( 'Once every several days' ) ] ] } /> }</Row>
							{ popup.frequency === 'days' && <Row label={ t( 'Days' ) }>{ ( id ) => <TextInput id={ id } type="number" min={ 1 } value={ String( popup.days ?? 7 ) } onChange={ ( value ) => set1( { popup: { ...popup, days: Number( value ) || 7 } } ) } /> }</Row> }
							<Places label={ t( 'Show on' ) } value={ popup.include ?? [] } onChange={ ( include ) => set1( { popup: { ...popup, include } } ) } />
							<Places label={ t( 'Except on' ) } value={ popup.exclude ?? [] } onChange={ ( exclude ) => set1( { popup: { ...popup, exclude } } ) } />
						</>
					) }
					<Row label={ t( 'The page can still be used behind' ) }>{ ( id ) => <Toggle id={ id } checked={ !! popup.background } onChange={ ( background ) => set1( { popup: { ...popup, background } } ) } /> }</Row>
					<p className="wob-help">{ t( 'To open it from a button, choose it in the link of the button.' ) }</p>
				</Section>
			) }
			{ ! data.own && (
				<>
					<Row label={ t( 'Address' ) } stacked>{ ( id ) => <TextInput id={ id } value={ fields.slug } placeholder={ t( 'Made from the title' ) } onChange={ ( value ) => put( { slug: value.replace( /[\s/]+/g, '-' ) } ) } /> }</Row>
					<Row label={ t( 'Status' ) }>{ ( id ) => <Select id={ id } value={ fields.status } onChange={ ( status ) => put( { status } ) } options={ [ [ 'draft', t( 'Draft' ) ], [ 'pending', t( 'Waiting for review' ) ], ...( data.canPublish || fields.status === 'publish' ? ( [ [ 'publish', t( 'Published' ) ], [ 'private', t( 'Private' ) ], [ 'future', t( 'Scheduled' ) ] ] as [ string, string ][] ) : [] ) ] } /> }</Row>
					{ fields.status === 'future' && <Row label={ t( 'Date' ) } stacked>{ ( id ) => <TextInput id={ id } type="datetime-local" value={ fields.date.replace( ' ', 'T' ).slice( 0, 16 ) } onChange={ ( date ) => put( { date: `${ date.replace( 'T', ' ' ) }:00` } ) } /> }</Row> }
					<Row label={ t( 'Summary, for lists and search engines' ) } stacked>{ ( id ) => <TextInput id={ id } multiline value={ fields.excerpt } onChange={ ( excerpt ) => put( { excerpt } ) } /> }</Row>
					<Row label={ t( 'Featured image' ) } stacked>
						{ ( id ) => (
							<div className="wob-inline">
								<button id={ id } type="button" className="wob-button" onClick={ () => chooseMedia( 'image', false, fields.thumbnail ? [ fields.thumbnail ] : [], ( [ picture ] ) => { if ( picture?.id ) { put( { thumbnail: picture.id } ); setImage( picture.url ?? '' ); } } ) }>{ image ? <img src={ image } alt={ t( 'Change the image' ) } /> : fields.thumbnail ? t( 'Change the image' ) : t( 'Choose an image' ) }</button>
								{ fields.thumbnail > 0 && <button type="button" className="wob-link" onClick={ () => ( put( { thumbnail: 0 } ), setImage( '' ) ) }>{ t( 'Remove' ) }</button> }
							</div>
						) }
					</Row>
				</>
			) }
			{ full && (
				<>
					{ ! data.own && (
						<>
							<Row label={ t( 'Around the content' ) }>{ ( id ) => <Select id={ id } value={ settings.layout ?? 'theme' } onChange={ ( layout ) => set1( { layout } ) } options={ [ [ 'theme', t( 'As the theme does it' ) ], [ 'full', t( 'Header, full width and footer' ) ], [ 'canvas', t( 'Nothing: blank canvas' ) ] ] } /> }</Row>
							<p className="wob-help">{ t( 'This change is seen when you save and reload.' ) }</p>
							<Row label={ t( 'Hide the title of the theme' ) }>{ ( id ) => <Toggle id={ id } checked={ !! settings.hideTitle } onChange={ ( hideTitle ) => set1( { hideTitle } ) } /> }</Row>
							<Row label={ t( 'Background of the page' ) } stacked>{ ( id ) => <Color id={ id } label={ t( 'Background of the page' ) } value={ settings.background ?? '' } onChange={ ( background ) => set1( { background } ) } /> }</Row>
						</>
					) }
					<Row label={ t( 'CSS of the page' ) } stacked>{ ( id ) => <TextInput id={ id } multiline className="is-code" spellCheck={ false } value={ settings.css ?? '' } onChange={ ( css ) => set1( { css } ) } /> }</Row>
				</>
			) }
		</>
	);
}

/* History */

export function HistoryPanel() {
	const saved = use( ( state ) => state.saved );
	const [ versions, setVersions ] = useState< { revision: number; date: string; author: string; autosave: boolean }[] >();
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		run( 'document-history', { id: data.document.id } ).then( ( answer ) => setVersions( answer.versions ), ( problem: Error ) => setError( problem.message ) );
	}, [ saved ] );
	return (
		<>
			<p className="wob-help">{ t( 'Choose a version to see it on the page. Nothing changes on the site until you save, and you can undo it.' ) }</p>
			{ error && <p className="wob-error">{ error }</p> }
			{ ! versions && ! error && <p className="wob-help" role="status">{ t( 'Loading…' ) }</p> }
			{ versions?.length === 0 && <p className="wob-help">{ t( 'There are no older versions yet.' ) }</p> }
			<ul className="wob-found is-open is-tall">
				{ versions?.map( ( version ) => (
					<li key={ version.revision }>
						<button type="button" onClick={ () => void load( version.revision ).catch( ( problem: Error ) => setError( problem.message ) ) }>
							{ new Date( version.date ).toLocaleString( document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' } ) }
							<small>{ version.author }{ version.autosave ? ` · ${ t( 'automatic copy' ) }` : '' }</small>
						</button>
					</li>
				) ) }
			</ul>
		</>
	);
}

