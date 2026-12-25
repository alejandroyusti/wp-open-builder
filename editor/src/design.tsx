// How an element looks. Every element has the same options.
import { useRef, useState, type ReactNode } from 'react';
import { chooseMedia } from './controls';
import { t } from './i18n';
import { current, definition, get, newClass, set, setAttrs, style, use } from './store';
import type { Node, State } from './types';
import { Icon, IconButton, Popover, Row, Section, Segments, Select, TextInput } from './ui';

/* Pieces for one value */

/** Values of the global design that fit a property, as [ var(--wob-x), name, value ]. */
const useTokens = ( kind: 'color' | 'font' | 'text' | 'space' | 'any' ) => {
	const variables = use( ( state ) => state.variables );
	const items = variables.flatMap( ( group ) => group.items.map( ( item ) => ( { ...item, group: group.id } ) ) );
	const fits = items.filter( ( { id, group } ) => ( kind === 'color' ? group === 'colors' || id.startsWith( 'color' ) : kind === 'font' ? group === 'fonts' || id.startsWith( 'font' ) : group !== 'colors' && group !== 'fonts' && ( kind === 'any' || id.startsWith( kind ) || ! /^(text|space)-/.test( id ) ) ) );
	return fits.map( ( { id, label, value, family } ) => ( { css: `var(--wob-${ id })`, label, value, family } ) );
};

export function Color( { id, value, placeholder, onChange, label }: { id?: string; value: string; placeholder?: string; onChange: ( value: string ) => void; label: string } ) {
	const tokens = useTokens( 'color' );
	const shown = value || placeholder || '';
	const token = tokens.find( ( item ) => item.css === shown );
	const real = token?.value ?? shown;
	return (
		<div className="wob-inline">
			<Popover label={ t( 'Choose a color: %s', label ) } className="wob-swatch" button={ <span style={ { background: real || 'transparent' } } /> }>
				{ ( close ) => (
					<div className="wob-popover-body">
						<p className="wob-help">{ t( 'Colors of the site. If you change them in Global design, they change everywhere.' ) }</p>
						<div className="wob-palette">
							{ tokens.map( ( item ) => (
								<button key={ item.css } type="button" aria-pressed={ item.css === value } title={ item.label } aria-label={ item.label } style={ { background: item.value } } onClick={ () => ( onChange( item.css ), close() ) } />
							) ) }
						</div>
						<label>{ t( 'Another color' ) }<input type="color" value={ /^#[0-9a-f]{6}$/i.test( real ) ? real : '#000000' } onChange={ ( event ) => onChange( event.target.value ) } /></label>
					</div>
				) }
			</Popover>
			<TextInput id={ id } value={ token && value ? token.label : value } readOnly={ !! token && !! value } placeholder={ token?.label ?? placeholder ?? t( 'Not set' ) } onChange={ onChange } />
			{ value && <IconButton icon="x" label={ t( 'Remove' ) } onClick={ () => onChange( '' ) } /> }
		</div>
	);
}

const UNITS = [ 'px', 'rem', 'em', '%', 'vw', 'vh', 'dvh', 'fr', 'deg', 's', 'ms', 'ch' ];
/** A number with its unit, a size of the site, or any CSS value. */
export function Size( { id, value, placeholder, onChange, label, kind = 'any', units = [ 'px', 'rem', '%', 'vw' ] }: { id?: string; value: string; placeholder?: string; onChange: ( value: string ) => void; label: string; kind?: 'text' | 'space' | 'any'; units?: string[] } ) {
	const tokens = useTokens( kind );
	const name = ( css?: string ) => tokens.find( ( item ) => item.css === css )?.label;
	const parts = value.match( /^(-?[\d.]+)([a-z%]*)$/i );
	const last = useRef( units[ 0 ] );
	if ( parts?.[ 2 ] ) {
		last.current = parts[ 2 ];
	}
	if ( name( value ) ) {
		return (
			<div className="wob-inline">
				<span className="wob-chip is-wide">{ name( value ) }<button type="button" id={ id } aria-label={ t( 'Remove %s', label ) } onClick={ () => onChange( '' ) }>×</button></span>
			</div>
		);
	}
	return (
		<div className="wob-inline">
			<TextInput
				id={ id }
				inputMode="decimal"
				value={ parts ? parts[ 1 ] : value }
				placeholder={ name( placeholder ) ?? placeholder ?? '' }
				onChange={ ( text ) => onChange( /^-?[\d.]+$/.test( text ) ? text + ( text === '0' && ! parts ? '' : last.current ) : text ) }
				onKeyDown={ ( event ) => {
					if ( ( event.key === 'ArrowUp' || event.key === 'ArrowDown' ) && ( parts || ! value ) ) {
						event.preventDefault();
						const by = ( event.shiftKey ? 10 : 1 ) * ( [ 'rem', 'em' ].includes( last.current ) && ! event.shiftKey ? 0.1 : 1 ) * ( event.key === 'ArrowUp' ? 1 : -1 );
						onChange( `${ Number( ( Number( parts?.[ 1 ] ?? 0 ) + by ).toFixed( 2 ) ) }${ last.current }` );
					}
				} }
			/>
			{ ( parts || ! value ) && <Select aria-label={ t( 'Unit: %s', label ) } className="wob-input is-unit" value={ parts?.[ 2 ] || last.current } options={ [ ...new Set( [ ...units, last.current, ...( units.length > 2 ? UNITS.slice( 0, 6 ) : [] ) ] ) ].map( ( unit ) => [ unit, unit ] as const ) } onChange={ ( unit ) => { last.current = unit; if ( parts ) { onChange( parts[ 1 ] + unit ); } } } /> }
			{ tokens.length > 0 && (
				<Popover label={ t( 'Sizes of the site: %s', label ) } className="wob-ib" button={ <Icon name="ruler" /> }>
					{ ( close ) => (
						<ul className="wob-found is-open">
							{ tokens.map( ( token ) => <li key={ token.css }><button type="button" onClick={ () => ( onChange( token.css ), close() ) }>{ token.label } <small>{ token.value }</small></button></li> ) }
						</ul>
					) }
				</Popover>
			) }
		</div>
	);
}

/* One property */

type Kind = 'color' | 'size' | 'text' | 'select' | 'segments' | 'number' | 'font';
type Spec = { p: string; label: string; kind: Kind; options?: ( readonly [ string, string, string? ] )[]; units?: string[]; size?: 'text' | 'space' | 'any'; stacked?: boolean };

export function Property( { p, label, kind, options, units, size, stacked }: Spec ) {
	const { value, own, from } = current( p );
	const shown = own ? value : '';
	const put = ( next: string ) => style( { [ p ]: next } );
	const fonts = useTokens( 'font' );
	const control = ( id: string ): ReactNode => {
		switch ( kind ) {
			case 'color':
				return <Color id={ id } label={ label } value={ shown } placeholder={ value } onChange={ put } />;
			case 'size':
				return <Size id={ id } label={ label } value={ shown } placeholder={ value } onChange={ put } units={ units } kind={ size } />;
			case 'font':
				return <Select id={ id } value={ shown } onChange={ put } options={ [ [ '', value && ! own ? fonts.find( ( font ) => font.css === value )?.label ?? value : t( 'The one of the site' ) ], ...fonts.map( ( font ) => [ font.css, font.label ] as const ), [ 'system-ui, sans-serif', t( 'The one of the device' ) ], [ 'Georgia, serif', 'Georgia' ], [ 'ui-monospace, monospace', t( 'Code' ) ] ] } />;
			case 'select':
				return <Select id={ id } value={ shown } onChange={ put } options={ [ [ '', value && ! own ? options!.find( ( [ key ] ) => key === value )?.[ 1 ] ?? value : '—' ], ...options!.map( ( [ key, text ] ) => [ key, text ] as const ) ] } />;
			case 'segments':
				return <Segments label={ label } value={ value } onChange={ put } options={ options!.map( ( [ key, text, icon ] ) => ( { value: key, label: text, icon } ) ) } />;
			default:
				return <TextInput id={ id } type={ kind === 'number' ? 'number' : 'text' } step="any" value={ shown } placeholder={ value } onChange={ put } />;
		}
	};
	return <Row label={ label } own={ own } from={ from } onReset={ () => put( '' ) } stacked={ stacked }>{ control }</Row>;
}

/** The four sides at once, or one by one. */
function Sides( { base, label, names, kind = 'space' }: { base: 'margin' | 'padding' | 'border-radius' | 'border-width' | 'inset'; label: string; names: [ string, string ][]; kind?: 'space' | 'any' } ) {
	const all = current( base );
	const each = names.map( ( [ p ] ) => current( p ) );
	const [ apart, setApart ] = useState( each.some( ( side ) => side.own ) );
	// "1rem 2rem" is also valid, and it is easier to understand apart.
	const pieces = all.value.match( /(?:[^\s(]+|\((?:[^()]|\([^()]*\))*\))+/g ) ?? [];
	const of = ( i: number ) => pieces[ i ] ?? pieces[ i - 2 ] ?? pieces[ 0 ] ?? '';
	const split = () => {
		if ( all.own && ! apart ) {
			style( { [ base ]: '', ...Object.fromEntries( names.map( ( [ p ], i ) => [ p, of( i ) ] ) ) } );
		}
		setApart( ! apart );
	};
	const simple = pieces.length < 2;
	return (
		<div className="wob-sides">
			<Row label={ label } own={ all.own || each.some( ( side ) => side.own ) } from={ all.from } onReset={ () => style( { [ base ]: '', ...Object.fromEntries( names.map( ( [ p ] ) => [ p, '' ] ) ) } ) } extra={ <IconButton icon={ apart ? 'link-horizontal' : 'square-dashed' } label={ apart ? t( 'All sides together' ) : t( 'Each side apart' ) } onClick={ split } /> }>
				{ ( id ) => ( apart ? <span className="wob-help">{ t( 'Each side apart' ) }</span> : simple ? <Size id={ id } label={ label } kind={ kind } value={ all.own ? all.value : '' } placeholder={ all.value } onChange={ ( value ) => style( { [ base ]: value } ) } /> : <TextInput id={ id } value={ all.own ? all.value : '' } placeholder={ all.value } onChange={ ( value ) => style( { [ base ]: value } ) } /> ) }
			</Row>
			{ apart && (
				<div className="wob-four">
					{ names.map( ( [ p, side ], i ) => (
						<label key={ p }>{ side }<Size label={ `${ label } ${ side }` } kind={ kind } value={ each[ i ].own ? each[ i ].value : '' } placeholder={ each[ i ].value || of( i ) } onChange={ ( value ) => style( { [ p ]: value } ) } /></label>
					) ) }
				</div>
			) }
		</div>
	);
}

/** Functions such as blur(4px) brightness(1.2), each one with its own field. */
function Functions( { p, list }: { p: 'filter' | 'backdrop-filter' | 'transform'; list: [ string, string, string ][] } ) {
	const { value, own } = current( p );
	const read = ( name: string ) => value.match( new RegExp( `(?:^|\\s)${ name }\\(([^)]*)\\)` ) )?.[ 1 ] ?? '';
	const put = ( name: string, next: string ) => style( { [ p ]: list.map( ( [ key ] ) => [ key, key === name ? next : read( key ) ] ).filter( ( [ , text ] ) => text !== '' ).map( ( [ key, text ] ) => `${ key }(${ text })` ).join( ' ' ) } );
	return (
		<>
			{ list.map( ( [ name, label, unit ] ) => (
				<Row key={ name } label={ label } own={ own && read( name ) !== '' } onReset={ () => put( name, '' ) }>
					{ ( id ) => <Size id={ id } label={ label } value={ read( name ) } units={ [ unit ] } onChange={ ( next ) => put( name, next ) } /> }
				</Row>
			) ) }
		</>
	);
}

function Background() {
	const image = current( 'background-image' );
	const address = image.value.match( /^url\(["']?(.*?)["']?\)$/ )?.[ 1 ];
	return (
		<>
			<Property p="background-color" label={ t( 'Color' ) } kind="color" />
			<Row label={ t( 'Image' ) } own={ image.own } from={ image.from } onReset={ () => style( { 'background-image': '' } ) }>
				{ ( id ) => <button id={ id } type="button" className="wob-button" onClick={ () => chooseMedia( 'image', false, [], ( [ picture ] ) => picture?.url && style( { 'background-image': `url("${ picture.url }")`, 'background-size': 'cover', 'background-position': 'center' } ) ) }>{ address ? <img src={ address } alt={ t( 'Change the image' ) } /> : t( 'Choose' ) }</button> }
			</Row>
			<Property p="background-image" label={ t( 'Gradient or CSS' ) } kind="text" stacked />
			<div className="wob-presets">
				{ [ 'linear-gradient(135deg, var(--wob-color-primary), var(--wob-color-accent))', 'linear-gradient(180deg, var(--wob-color-surface), var(--wob-color-background))', 'radial-gradient(circle at top, var(--wob-color-surface), transparent 70%)', 'linear-gradient(rgb(0 0 0 / .55), rgb(0 0 0 / .55))' ].map( ( gradient ) => (
					<button key={ gradient } type="button" aria-label={ t( 'Use this gradient' ) } style={ { background: gradient.replace( /var\(--wob-([a-z-]+)\)/g, ( _, id ) => get().variables.flatMap( ( group ) => group.items ).find( ( item ) => item.id === id )?.value ?? '#ccc' ) } } onClick={ () => style( { 'background-image': gradient } ) } />
				) ) }
			</div>
			<Property p="background-size" label={ t( 'Size' ) } kind="select" options={ [ [ 'cover', t( 'Fill' ) ], [ 'contain', t( 'Whole image' ) ], [ 'auto', t( 'Original' ) ] ] } />
			<Property p="background-position" label={ t( 'Position' ) } kind="select" options={ [ [ 'center', t( 'Center' ) ], [ 'top', t( 'Top' ) ], [ 'bottom', t( 'Bottom' ) ], [ 'left', t( 'Left' ) ], [ 'right', t( 'Right' ) ] ] } />
			<Property p="background-repeat" label={ t( 'Repeat' ) } kind="select" options={ [ [ 'no-repeat', t( 'No' ) ], [ 'repeat', t( 'Yes' ) ], [ 'repeat-x', t( 'Sideways' ) ], [ 'repeat-y', t( 'Down' ) ] ] } />
			<Property p="background-attachment" label={ t( 'When scrolling' ) } kind="select" options={ [ [ 'scroll', t( 'Moves with the page' ) ], [ 'fixed', t( 'Stays still' ) ] ] } />
		</>
	);
}

const SHADOWS = (): [ string, string ][] => [
	[ '0 1px 3px rgb(0 0 0 / .14)', t( 'Soft' ) ],
	[ '0 6px 20px rgb(0 0 0 / .12)', t( 'Medium' ) ],
	[ '0 18px 48px rgb(0 0 0 / .2)', t( 'Large' ) ],
	[ '6px 6px 0 rgb(0 0 0 / .9)', t( 'Hard' ) ],
	[ 'none', t( 'None' ) ],
];

const FLEX = () => ( {
	justify: [ [ 'flex-start', t( 'Start' ), 'align-start-vertical' ], [ 'center', t( 'Center' ), 'align-center-vertical' ], [ 'flex-end', t( 'End' ), 'align-end-vertical' ], [ 'space-between', t( 'Spread out' ), 'align-horizontal-space-between' ] ] as const,
	align: [ [ 'flex-start', t( 'Start' ), 'align-start-horizontal' ], [ 'center', t( 'Center' ), 'align-center-horizontal' ], [ 'flex-end', t( 'End' ), 'align-end-horizontal' ], [ 'stretch', t( 'Stretch' ), 'stretch-horizontal' ] ] as const,
} );

function Layout( { node }: { node: Node } ) {
	const display = current( 'display' ).value || ( node.type === 'wob/container' ? 'flex' : '' );
	const columns = current( 'grid-template-columns' );
	const count = columns.value.match( /^repeat\((\d+)/ )?.[ 1 ] ?? '';
	return (
		<>
			<Property p="display" label={ t( 'Order inside' ) } kind="select" options={ [ [ 'flex', t( 'In a line' ) ], [ 'grid', t( 'Grid' ) ], [ 'block', t( 'One below another' ) ], [ 'inline-block', t( 'Within the text' ) ], [ 'none', t( 'Hidden' ) ] ] } />
			{ display.includes( 'flex' ) && (
				<>
					<Property p="flex-direction" label={ t( 'Direction' ) } kind="segments" options={ [ [ 'row', t( 'Sideways' ), 'arrow-right' ], [ 'column', t( 'Down' ), 'arrow-down' ], [ 'row-reverse', t( 'Sideways, reversed' ), 'arrow-left' ], [ 'column-reverse', t( 'Up' ), 'arrow-up' ] ] } />
					<Property p="flex-wrap" label={ t( 'If it does not fit' ) } kind="select" options={ [ [ 'wrap', t( 'Continue on another line' ) ], [ 'nowrap', t( 'Shrink' ) ] ] } />
				</>
			) }
			{ display.includes( 'grid' ) && (
				<>
					<Row label={ t( 'Columns' ) } own={ columns.own } from={ columns.from } onReset={ () => style( { 'grid-template-columns': '' } ) }>
						{ ( id ) => <TextInput id={ id } type="number" min={ 1 } max={ 12 } value={ count } placeholder={ columns.value } onChange={ ( text ) => style( { 'grid-template-columns': text ? `repeat(${ Math.min( 12, Math.max( 1, Number( text ) ) ) }, minmax(0, 1fr))` : '' } ) } /> }
					</Row>
					<Property p="grid-template-columns" label={ t( 'Exact columns' ) } kind="text" stacked />
					<Property p="grid-template-rows" label={ t( 'Exact rows' ) } kind="text" stacked />
				</>
			) }
			{ /flex|grid/.test( display ) && (
				<>
					<Property p="justify-content" label={ t( 'Main alignment' ) } kind="segments" options={ [ ...FLEX().justify ] } />
					<Property p="align-items" label={ t( 'Cross alignment' ) } kind="segments" options={ [ ...FLEX().align ] } />
					<Property p="gap" label={ t( 'Space between elements' ) } kind="size" size="space" />
				</>
			) }
		</>
	);
}

/* The whole tab */

const SIDES = ( base: string ): [ string, string ][] => [ [ `${ base }-top`, t( 'Top' ) ], [ `${ base }-right`, t( 'Right' ) ], [ `${ base }-bottom`, t( 'Bottom' ) ], [ `${ base }-left`, t( 'Left' ) ] ];
const STATES = (): [ State, string ][] => [ [ 'default', t( 'Normal' ) ], [ 'hover', t( 'Mouse over' ) ], [ 'focus', t( 'Keyboard focus' ) ], [ 'active', t( 'Pressed' ) ], [ 'current', t( 'Current or open' ) ] ];

/** Chooses what receives the styles: this element, a part of it or everything with the same class. */
function Target( { node }: { node: Node } ) {
	const { classes, target, part, state } = get();
	const parts = Object.keys( definition( node )?.parts ?? {} );
	const own: string[] = node.attrs.classes ?? [];
	const [ label, setLabel ] = useState( '' );
	return (
		<div className="wob-target">
			<Row label={ t( 'Change' ) } stacked>
				{ () => (
					<div className="wob-chips">
						<button type="button" className="wob-chip" aria-pressed={ ! target } onClick={ () => set( { target: '' } ) }>{ t( 'Only this one' ) }</button>
						{ own.map( ( id ) => (
							<span key={ id } className="wob-chip is-class" data-on={ target === id || undefined }>
								<button type="button" aria-pressed={ target === id } title={ t( 'Change all the elements with this style' ) } onClick={ () => set( { target: id } ) }>{ classes.find( ( item ) => item.id === id )?.label ?? id }</button>
								<button type="button" aria-label={ t( 'Take the style "%s" off this element', id ) } onClick={ () => ( set( { target: '' } ), setAttrs( node.id, { classes: own.filter( ( other ) => other !== id ) } ) ) }>×</button>
							</span>
						) ) }
						<Popover label={ t( 'Shared styles' ) } className="wob-chip" button={ <><Icon name="plus" /> { t( 'Shared style' ) }</> }>
							{ ( close ) => (
								<div className="wob-popover-body">
									<p className="wob-help">{ t( 'A shared style is used by many elements. Change it once and all of them change.' ) }</p>
									<ul className="wob-found is-open">
										{ classes.filter( ( item ) => ! own.includes( item.id ) ).map( ( item ) => <li key={ item.id }><button type="button" onClick={ () => ( setAttrs( node.id, { classes: [ ...own, item.id ] } ), set( { target: item.id } ), close() ) }>{ item.label }</button></li> ) }
									</ul>
									<form onSubmit={ ( event ) => { event.preventDefault(); event.stopPropagation(); if ( label.trim() ) { newClass( label.trim(), node ); setLabel( '' ); close(); } } }>
										<label>{ t( 'Make one with the look of this element' ) }<TextInput value={ label } onChange={ setLabel } placeholder={ t( 'Name, for example: Card' ) } /></label>
										<button type="submit" className="wob-button is-main">{ t( 'Create' ) }</button>
									</form>
								</div>
							) }
						</Popover>
					</div>
				) }
			</Row>
			<div className="wob-two">
				{ parts.length > 0 && <Select aria-label={ t( 'Part of the element' ) } value={ part } onChange={ ( next ) => set( { part: next } ) } options={ [ [ '', t( 'The whole element' ) ], ...parts.map( ( key ) => [ key, t( PARTS[ key ] ?? key ) ] as const ) ] } /> }
				<Select aria-label={ t( 'Moment' ) } value={ state } onChange={ ( next ) => set( { state: next as State } ) } options={ STATES() } />
			</div>
		</div>
	);
}
const PARTS: Record< string, string > = { icon: 'Icon', image: 'Image', caption: 'Caption', title: 'Title', content: 'Content', item: 'Item', link: 'Link', links: 'Links', button: 'Button', input: 'Field to write', label: 'Label', field: 'Row of the form', panel: 'Panel', toggle: 'Menu button', slide: 'Slide', arrow: 'Arrow', dot: 'Dot', list: 'List', tab: 'Tab', current: 'Chosen one', option: 'Option', number: 'Number', unit: 'Unit', bar: 'Bar', track: 'Track', price: 'Price', count: 'Amount', comment: 'Comment', pages: 'Pages', grid: 'Grid', drawing: 'Drawing' };
// They are translated here so that the script that collects texts finds them.
export const PART_TEXTS = () => [ t( 'Icon' ), t( 'Image' ), t( 'Caption' ), t( 'Title' ), t( 'Content' ), t( 'Item' ), t( 'Link' ), t( 'Links' ), t( 'Button' ), t( 'Field to write' ), t( 'Label' ), t( 'Row of the form' ), t( 'Panel' ), t( 'Menu button' ), t( 'Slide' ), t( 'Arrow' ), t( 'Dot' ), t( 'List' ), t( 'Tab' ), t( 'Chosen one' ), t( 'Option' ), t( 'Number' ), t( 'Unit' ), t( 'Bar' ), t( 'Track' ), t( 'Price' ), t( 'Amount' ), t( 'Comment' ), t( 'Pages' ), t( 'Grid' ), t( 'Drawing' ) ];

export function DesignTab( { node }: { node: Node } ) {
	const element = definition( node );
	const box = node.type === 'wob/container' || element?.container;
	// The values of every property depend on all of this.
	use( ( state ) => state.nodes );
	use( ( state ) => state.classes );
	const { device, state, part, target } = get();
	use( ( now ) => `${ now.device }${ now.state }${ now.part }${ now.target }` );
	const changed = ( ...list: string[] ) => list.some( ( p ) => current( p ).own );
	return (
		<div key={ `${ node.id }${ device }${ state }${ part }${ target }` }>
			<Target node={ node } />
			{ ! part && element?.design.map( ( item ) => (
				<Property key={ item.property } p={ item.property } label={ item.label } kind={ item.type === 'number' ? 'number' : item.type === 'color' ? 'color' : 'size' } />
			) ) }
			<Section title={ t( 'Layout' ) } open={ !! box && ! part } mark={ changed( 'display', 'flex-direction', 'gap', 'justify-content', 'align-items', 'grid-template-columns' ) }>
				<Layout node={ node } />
				<Property p="align-self" label={ t( 'Its place in the box' ) } kind="segments" options={ [ ...FLEX().align ] } />
				<Property p="flex" label={ t( 'Share of the space' ) } kind="select" options={ [ [ '1 1 0', t( 'Fill what is left' ) ], [ '0 0 auto', t( 'Only what it needs' ) ], [ '2 1 0', t( 'Double' ) ] ] } />
				<Property p="grid-column" label={ t( 'Columns it takes' ) } kind="select" options={ [ [ 'span 2', '2' ], [ 'span 3', '3' ], [ 'span 4', '4' ], [ '1 / -1', t( 'All' ) ] ] } />
				<Property p="order" label={ t( 'Visual order' ) } kind="number" />
			</Section>
			<Section title={ t( 'Text' ) } open={ ! box || !! part } mark={ changed( 'color', 'font-family', 'font-size', 'font-weight', 'line-height', 'text-align' ) }>
				<Property p="color" label={ t( 'Color' ) } kind="color" />
				<Property p="font-family" label={ t( 'Font' ) } kind="font" />
				<Property p="font-size" label={ t( 'Size' ) } kind="size" size="text" />
				<Property p="font-weight" label={ t( 'Weight' ) } kind="select" options={ [ [ '300', t( 'Light' ) ], [ '400', t( 'Normal' ) ], [ '500', t( 'Medium' ) ], [ '600', t( 'Semibold' ) ], [ '700', t( 'Bold' ) ], [ '800', t( 'Extra bold' ) ] ] } />
				<Property p="text-align" label={ t( 'Alignment' ) } kind="segments" options={ [ [ 'left', t( 'Left' ), 'text-align-start' ], [ 'center', t( 'Center' ), 'text-align-center' ], [ 'right', t( 'Right' ), 'text-align-end' ], [ 'justify', t( 'Justify' ), 'text-align-justify' ] ] } />
				<Property p="line-height" label={ t( 'Space between lines' ) } kind="number" />
				<Property p="letter-spacing" label={ t( 'Space between letters' ) } kind="size" units={ [ 'em', 'px' ] } />
				<Property p="text-transform" label={ t( 'Capital letters' ) } kind="select" options={ [ [ 'none', t( 'As written' ) ], [ 'uppercase', t( 'All capitals' ) ], [ 'lowercase', t( 'All lowercase' ) ], [ 'capitalize', t( 'First letter of each word' ) ] ] } />
				<Property p="font-style" label={ t( 'Italics' ) } kind="select" options={ [ [ 'normal', t( 'No' ) ], [ 'italic', t( 'Yes' ) ] ] } />
				<Property p="text-decoration" label={ t( 'Underline' ) } kind="select" options={ [ [ 'none', t( 'No' ) ], [ 'underline', t( 'Yes' ) ], [ 'line-through', t( 'Crossed out' ) ] ] } />
				<Property p="text-wrap" label={ t( 'Line breaks' ) } kind="select" options={ [ [ 'balance', t( 'Balanced, for titles' ) ], [ 'pretty', t( 'Without loose words' ) ], [ 'nowrap', t( 'In a single line' ) ] ] } />
				<Property p="text-shadow" label={ t( 'Text shadow' ) } kind="text" stacked />
			</Section>
			<Section title={ t( 'Background' ) } mark={ changed( 'background-color', 'background-image' ) }>
				<Background />
			</Section>
			<Section title={ t( 'Space' ) } mark={ changed( 'margin', 'padding', ...SIDES( 'margin' ).map( ( [ p ] ) => p ), ...SIDES( 'padding' ).map( ( [ p ] ) => p ) ) }>
				<Sides base="padding" label={ t( 'Inside' ) } names={ SIDES( 'padding' ) } />
				<Sides base="margin" label={ t( 'Outside' ) } names={ SIDES( 'margin' ) } />
			</Section>
			<Section title={ t( 'Size' ) } mark={ changed( 'width', 'max-width', 'min-width', 'height', 'min-height', 'max-height', 'aspect-ratio' ) }>
				<Property p="width" label={ t( 'Width' ) } kind="size" units={ [ '%', 'px', 'rem', 'vw' ] } />
				<Property p="max-width" label={ t( 'Maximum width' ) } kind="size" />
				<Property p="min-width" label={ t( 'Minimum width' ) } kind="size" />
				<Property p="height" label={ t( 'Height' ) } kind="size" units={ [ 'px', 'rem', 'vh', '%' ] } />
				<Property p="min-height" label={ t( 'Minimum height' ) } kind="size" units={ [ 'px', 'rem', 'vh', '%' ] } />
				<Property p="max-height" label={ t( 'Maximum height' ) } kind="size" units={ [ 'px', 'rem', 'vh', '%' ] } />
				<Property p="aspect-ratio" label={ t( 'Proportion' ) } kind="select" options={ [ [ '1/1', t( 'Square' ) ], [ '4/3', '4:3' ], [ '3/2', '3:2' ], [ '16/9', '16:9' ], [ '3/4', '3:4' ], [ '9/16', '9:16' ] ] } />
				<Property p="object-fit" label={ t( 'How the image fits' ) } kind="select" options={ [ [ 'cover', t( 'Fill, cutting what is left over' ) ], [ 'contain', t( 'Whole image' ) ] ] } />
				<Property p="overflow" label={ t( 'What does not fit' ) } kind="select" options={ [ [ 'visible', t( 'Is seen' ) ], [ 'hidden', t( 'Is hidden' ) ], [ 'auto', t( 'Can be scrolled' ) ] ] } />
			</Section>
			<Section title={ t( 'Border and shadow' ) } mark={ changed( 'border-width', 'border-style', 'border-color', 'border-radius', 'box-shadow' ) }>
				<Property p="border-style" label={ t( 'Line' ) } kind="select" options={ [ [ 'solid', t( 'Solid' ) ], [ 'dashed', t( 'Dashed' ) ], [ 'dotted', t( 'Dotted' ) ], [ 'none', t( 'None' ) ] ] } />
				<Sides base="border-width" label={ t( 'Thickness' ) } kind="any" names={ [ [ 'border-top-width', t( 'Top' ) ], [ 'border-right-width', t( 'Right' ) ], [ 'border-bottom-width', t( 'Bottom' ) ], [ 'border-left-width', t( 'Left' ) ] ] } />
				<Property p="border-color" label={ t( 'Color' ) } kind="color" />
				<Sides base="border-radius" label={ t( 'Rounded corners' ) } kind="any" names={ [ [ 'border-top-left-radius', t( 'Top left' ) ], [ 'border-top-right-radius', t( 'Top right' ) ], [ 'border-bottom-right-radius', t( 'Bottom right' ) ], [ 'border-bottom-left-radius', t( 'Bottom left' ) ] ] } />
				<Property p="box-shadow" label={ t( 'Shadow' ) } kind="select" options={ SHADOWS() } />
				<Property p="box-shadow" label={ t( 'Shadow in CSS' ) } kind="text" stacked />
			</Section>
			<Section title={ t( 'Position' ) } mark={ changed( 'position', 'z-index', 'inset', 'top', 'right', 'bottom', 'left' ) }>
				<Property p="position" label={ t( 'Position' ) } kind="select" options={ [ [ 'static', t( 'Normal' ) ], [ 'relative', t( 'Relative' ) ], [ 'absolute', t( 'Free inside its box' ) ], [ 'sticky', t( 'Sticks when scrolling' ) ], [ 'fixed', t( 'Fixed on the screen' ) ] ] } />
				{ [ [ 'top', t( 'Top' ) ], [ 'right', t( 'Right' ) ], [ 'bottom', t( 'Bottom' ) ], [ 'left', t( 'Left' ) ] ].map( ( [ p, label ] ) => <Property key={ p } p={ p } label={ label } kind="size" /> ) }
				<Property p="z-index" label={ t( 'In front or behind' ) } kind="number" />
			</Section>
			<Section title={ t( 'Transform' ) } mark={ changed( 'transform', 'transform-origin' ) }>
				<Functions p="transform" list={ [ [ 'translateX', t( 'Move sideways' ), 'px' ], [ 'translateY', t( 'Move up or down' ), 'px' ], [ 'scale', t( 'Scale' ), '' ], [ 'rotate', t( 'Rotate' ), 'deg' ], [ 'skewX', t( 'Tilt' ), 'deg' ] ] } />
				<Property p="transform-origin" label={ t( 'From' ) } kind="select" options={ [ [ 'center', t( 'Center' ) ], [ 'top left', t( 'Top left' ) ], [ 'top right', t( 'Top right' ) ], [ 'bottom left', t( 'Bottom left' ) ], [ 'bottom right', t( 'Bottom right' ) ] ] } />
				<Property p="transition" label={ t( 'Speed of the change' ) } kind="select" options={ [ [ 'all .15s ease', t( 'Fast' ) ], [ 'all .3s ease', t( 'Normal' ) ], [ 'all .6s ease', t( 'Slow' ) ] ] } />
			</Section>
			<Section title={ t( 'Filters' ) } mark={ changed( 'opacity', 'filter', 'backdrop-filter', 'mix-blend-mode' ) }>
				<Property p="opacity" label={ t( 'Opacity, from 0 to 1' ) } kind="number" />
				<Functions p="filter" list={ [ [ 'blur', t( 'Blur' ), 'px' ], [ 'brightness', t( 'Brightness' ), '%' ], [ 'contrast', t( 'Contrast' ), '%' ], [ 'saturate', t( 'Color strength' ), '%' ], [ 'grayscale', t( 'Black and white' ), '%' ], [ 'hue-rotate', t( 'Turn the colors' ), 'deg' ] ] } />
				<Property p="backdrop-filter" label={ t( 'Glass' ) } kind="select" options={ [ [ 'blur(6px)', t( 'Soft' ) ], [ 'blur(14px)', t( 'Strong' ) ], [ 'none', t( 'None' ) ] ] } />
				<Property p="mix-blend-mode" label={ t( 'Mix with what is behind' ) } kind="select" options={ [ 'normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'difference', 'luminosity' ].map( ( mode ) => [ mode, mode ] as const ) } />
			</Section>
		</div>
	);
}
