// The same rules as src/Styles in PHP, so that styles appear at once in the editor.
// tests/fixtures/styles.json checks that both write exactly the same.
import type { Attrs, Definition, Device, Node, SharedClass, State, Styles } from './types';

export const DEVICES: Device[] = [ 'base', 'tablet', 'mobile' ];
export const STATES: Record< State, string > = {
	default: '',
	hover: ':hover',
	focus: ':focus-visible',
	active: ':active',
	current: ':is([aria-current],[aria-selected="true"],[open])',
};
export type Points = { tablet: number; mobile: number };
type Bucket = Record< string, string[] >;

const isProperty = ( name: string ) => /^(--[a-zA-Z0-9_-]+|-?[a-z]+(-[a-z0-9]+)*)$/.test( name ) && ! [ 'behavior', '-moz-binding' ].includes( name );

/** A value that cannot leave its rule, or null. The server decides in the end: this only keeps both equal. */
export function cleanValue( value: unknown ): string | null {
	if ( typeof value !== 'string' && typeof value !== 'number' ) {
		return null;
	}
	const text = String( value ).trim();
	const checked = text.replace( /data:image\/(png|jpe?g|gif|webp|avif);base64,[a-z0-9+/=]+/gi, '' );
	// eslint-disable-next-line no-control-regex
	if ( ! text || text.length > 2000 || /[{}<>;\\\x00-\x1f]|\/\*|expression\s*\(|javascript\s*:|vbscript\s*:|@import/i.test( checked ) ) {
		return null;
	}
	const plain = text.replace( /"[^"]*"|'[^']*'/g, '' );
	if ( /["']/.test( plain ) || plain.split( '(' ).length !== plain.split( ')' ).length ) {
		return null;
	}
	for ( const [ , url ] of text.matchAll( /url\(\s*["']?([^"')]*)/gi ) ) {
		if ( ! /^(https?:\/\/|\/(?!\/)|#|data:image\/(png|jpe?g|gif|webp|avif);base64,)/i.test( url ) ) {
			return null;
		}
	}
	return text;
}

function add( rules: Bucket, selector: string, styles: Styles ) {
	for ( const device of DEVICES ) {
		for ( const [ state, suffix ] of Object.entries( STATES ) as [ State, string ][] ) {
			const body = Object.entries( styles[ device ]?.[ state ] ?? {} )
				.map( ( [ property, value ] ) => [ property, isProperty( property ) ? cleanValue( value ) : null ] )
				.filter( ( [ , value ] ) => value !== null )
				.map( ( [ property, value ] ) => `${ property }:${ value }` )
				.join( ';' );
			if ( body ) {
				( rules[ device ] ??= [] ).push( `${ selector }${ suffix }{${ body }}` );
			}
		}
	}
}

const clamp = ( value: unknown, min: number, max: number ) => Math.min( max, Math.max( min, Math.trunc( Number( value ) || 0 ) ) );

function motion( selector: string, attrs: Attrs, entrances: Record< string, string > ): string {
	const key = selector.replace( /[^a-z0-9_-]/gi, '' );
	const names: string[] = [];
	const ranges: string[] = [];
	let css = '';
	const entrance = entrances[ attrs.animation?.name ];
	if ( entrance ) {
		const delay = clamp( attrs.animation.delay, 0, 60 );
		css += `@keyframes ${ key }-in{from{${ entrance }}}`;
		names.push( `${ key }-in` );
		ranges.push( `entry ${ delay }% cover ${ Math.min( 90, delay + 30 ) }%` );
	}
	const { parallax, rotate, scale, fade } = attrs.effects ?? {};
	const from: string[] = [];
	const to: string[] = [];
	if ( parallax ) {
		const distance = clamp( parallax, -400, 400 );
		from.push( `translate:0 ${ distance }px` );
		to.push( `translate:0 ${ -distance }px` );
	}
	if ( rotate ) {
		const turn = clamp( rotate, -360, 360 );
		from.push( `rotate:${ -turn }deg` );
		to.push( `rotate:${ turn }deg` );
	}
	if ( scale ) {
		from.push( `scale:${ clamp( scale, 10, 300 ) / 100 }` );
		to.push( 'scale:1' );
	}
	if ( fade ) {
		from.push( 'opacity:.1' );
		to.push( 'opacity:1' );
	}
	if ( from.length ) {
		css += `@keyframes ${ key }-scroll{from{${ from.join( ';' ) }}to{${ to.join( ';' ) }}}`;
		names.push( `${ key }-scroll` );
		ranges.push( 'cover 0% cover 100%' );
	}
	return names.length
		? `@supports (animation-timeline:view()){${ css }${ selector }{animation:${ names.map( ( name ) => `${ name } linear both` ).join( ',' ) };animation-timeline:${ names.map( () => 'view()' ).join( ',' ) };animation-range:${ ranges.join( ',' ) }}}`
		: '';
}

function custom( css: string ): string {
	const text = css.replace( /\/\*[\s\S]*?\*\//g, '' ).trim();
	return text.split( '{' ).length !== text.split( '}' ).length || /<|\\|expression\s*\(|javascript\s*:|@import|@charset|-moz-binding|behavior\s*:/i.test( text ) ? '' : text;
}

function addAll( rules: Bucket, selector: string, attrs: Attrs, parts: Record< string, string >, entrances: Record< string, string > ) {
	add( rules, selector, attrs.styles ?? {} );
	for ( const [ part, styles ] of Object.entries( attrs.parts ?? {} ) ) {
		if ( parts[ part ] ) {
			add( rules, `${ selector } ${ parts[ part ] }`, styles as Styles );
		}
	}
	for ( const device of attrs.hide ?? [] ) {
		( rules[ `only-${ device }` ] ??= [] ).push( `${ selector }{display:none!important}` );
	}
	const moving = motion( selector, attrs, entrances );
	if ( moving ) {
		( rules.motion ??= [] ).push( moving );
	}
	if ( attrs.css ) {
		( rules.custom ??= [] ).push( custom( attrs.css ).replaceAll( 'selector', selector ) );
	}
}

function join( rules: Bucket, { tablet, mobile }: Points ): string {
	const media: Record< string, string > = {
		base: '',
		tablet: `(max-width:${ tablet }px)`,
		mobile: `(max-width:${ mobile }px)`,
		'only-base': `(min-width:${ tablet + 1 }px)`,
		'only-tablet': `(min-width:${ mobile + 1 }px) and (max-width:${ tablet }px)`,
		'only-mobile': `(max-width:${ mobile }px)`,
		motion: '(prefers-reduced-motion:no-preference)',
		custom: '',
	};
	return Object.entries( media )
		.filter( ( [ key ] ) => rules[ key ]?.length )
		.map( ( [ key, query ] ) => ( query ? `@media ${ query }{${ rules[ key ].join( '' ) }}` : rules[ key ].join( '' ) ) )
		.join( '' );
}

export type Sheet = { elements: Map< string, Pick< Definition, 'baseCss' | 'parts' > >; classes: SharedClass[]; points: Points; entrances: Record< string, string > };

/** The style sheet of a document. */
export function compile( nodes: Node[], { elements, classes, points, entrances }: Sheet ): string {
	const base = new Map< string, string >();
	const used = new Map< string, Record< string, string > >();
	const own: Bucket = {};
	const walk = ( list: Node[] ) =>
		list.forEach( ( node ) => {
			const definition = elements.get( node.type );
			if ( definition ) {
				base.set( node.type, definition.baseCss );
				for ( const id of node.attrs.classes ?? [] ) {
					used.set( id, { ...used.get( id ), ...definition.parts } );
				}
				addAll( own, `.wob .wob-${ node.id }`, node.attrs, definition.parts, entrances );
			}
			walk( node.children );
		} );
	walk( nodes );
	const shared: Bucket = {};
	for ( const item of classes ) {
		const parts = used.get( item.id );
		if ( parts ) {
			addAll( shared, `.wob .wob-c-${ item.id }`, item, parts, entrances );
		}
	}
	return [ ...base.values() ].join( '' ) + join( shared, points ) + join( own, points );
}
