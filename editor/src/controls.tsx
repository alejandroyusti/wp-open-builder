// One control for each type that an element can declare in its block.json.
import { useState } from 'react';
import { request, run } from './api';
import { t } from './i18n';
import { RichText } from './rich';
import { data, definition, elements, full, get, name, setAttrs, use } from './store';
import { index } from './tree';
import type { Attrs, Choice, Control, Node } from './types';
import { Dialog, Icon, IconButton, loadIcons, Popover, Row, Section, Select, TextInput, Toggle, useSearch } from './ui';

// eslint-disable-next-line @typescript-eslint/no-explicit-any -- Each type of control has its own value.
type Props = { id: string; control: Control; value: any; onChange: ( value: any ) => void; node?: Node };

/* Pictures */

type Picture = { id?: number; url?: string; alt?: string; width?: number; height?: number };
/** Opens the media library of WordPress. */
export function chooseMedia( type: 'image' | 'video', multiple: boolean, chosen: number[], done: ( pictures: Picture[] ) => void ) {
	const frame = window.wp.media( { title: multiple ? t( 'Choose images' ) : type === 'video' ? t( 'Choose a video' ) : t( 'Choose an image' ), library: { type }, multiple: multiple ? 'add' : false } );
	frame.on( 'open', () => chosen.forEach( ( id ) => frame.state().get( 'selection' ).add( window.wp.media.attachment( id ) ) ) );
	frame.on( 'select', () =>
		done(
			frame
				.state()
				.get( 'selection' )
				.toJSON()
				.map( ( { id, url, alt, width, height }: Required< Picture > ) => ( { id, url, alt, width, height } ) )
		)
	);
	frame.open();
}

export function ImageControl( { id, value, onChange }: Omit< Props, 'control' > ) {
	const picture: Picture = typeof value === 'string' ? { url: value } : value ?? {};
	const choose = () => chooseMedia( 'image', false, picture.id ? [ picture.id ] : [], ( [ first ] ) => first && onChange( first ) );
	return (
		<div className="wob-picture">
			<button type="button" id={ id } className="wob-picture-view" onClick={ choose } aria-label={ picture.url ? t( 'Change the image' ) : t( 'Choose an image' ) }>
				{ picture.url ? <img src={ picture.url } alt="" /> : <><Icon name="image-plus" />{ t( 'Choose an image' ) }</> }
			</button>
			{ picture.url && (
				<>
					<TextInput value={ picture.alt ?? '' } placeholder={ t( 'Describe the image for people who cannot see it' ) } aria-label={ t( 'Description of the image' ) } onChange={ ( alt ) => onChange( { ...picture, alt } ) } />
					<button type="button" className="wob-link" onClick={ () => onChange( undefined ) }>{ t( 'Remove the image' ) }</button>
				</>
			) }
			{ ! picture.id && <TextInput value={ picture.url ?? '' } placeholder={ t( 'Or paste an address' ) } aria-label={ t( 'Address of the image' ) } onChange={ ( url ) => onChange( url ? { ...picture, url } : undefined ) } /> }
		</div>
	);
}

function Gallery( { id, value, onChange }: Props ) {
	const pictures: Picture[] = value ?? [];
	return (
		<div>
			<ul className="wob-thumbs">
				{ pictures.map( ( picture, i ) => (
					<li key={ `${ picture.id ?? picture.url }-${ i }` }>
						<img src={ picture.url } alt={ picture.alt ?? '' } />
						<IconButton icon="arrow-left" label={ t( 'Move before' ) } disabled={ ! i } onClick={ () => onChange( pictures.toSpliced( i, 1 ).toSpliced( i - 1, 0, picture ) ) } />
						<IconButton icon="x" label={ t( 'Remove' ) } onClick={ () => onChange( pictures.toSpliced( i, 1 ) ) } />
					</li>
				) ) }
			</ul>
			<button type="button" id={ id } className="wob-button" onClick={ () => chooseMedia( 'image', true, [], ( added ) => onChange( [ ...pictures, ...added ] ) ) }>{ t( 'Add images' ) }</button>
		</div>
	);
}

/* Icons */

export function IconControl( { id, value, onChange }: Omit< Props, 'control' > ) {
	const [ open, setOpen ] = useState( false );
	const [ search, setSearch ] = useState( '' );
	const [ all, setAll ] = useState< Record< string, [ string, string ] > >( {} );
	const words = search.toLowerCase().trim();
	const found = Object.entries( all ).filter( ( [ key, [ , tags ] ] ) => key.includes( words ) || tags.includes( words ) );
	return (
		<div className="wob-inline">
			<button type="button" id={ id } className="wob-button" onClick={ () => ( setOpen( true ), void loadIcons().then( setAll ) ) }>
				{ value ? <><Icon name={ value } /> { value }</> : t( 'Choose an icon' ) }
			</button>
			{ value && <IconButton icon="x" label={ t( 'Remove the icon' ) } onClick={ () => onChange( '' ) } /> }
			{ open && (
				<Dialog title={ t( 'Icons' ) } onClose={ () => setOpen( false ) }>
					<TextInput type="search" autoFocus value={ search } onChange={ setSearch } placeholder={ t( 'Search in English: heart, phone, cart…' ) } aria-label={ t( 'Search icons' ) } />
					<div className="wob-icons">
						{ found.slice( 0, 240 ).map( ( [ key, [ svg ] ] ) => (
							<button key={ key } type="button" aria-label={ key } title={ key } aria-pressed={ key === value } onClick={ () => ( onChange( key ), setOpen( false ) ) }>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" dangerouslySetInnerHTML={ { __html: svg } } />
							</button>
						) ) }
					</div>
					{ found.length > 240 && <p className="wob-help">{ t( 'There are %s more. Write a word to find them.', found.length - 240 ) }</p> }
				</Dialog>
			) }
		</div>
	);
}

/* Links */

type Link = { url?: string; newTab?: boolean; nofollow?: boolean };
const searchPages = ( text: string ): Promise< { id: number; title: string; url: string }[] > => ( text && ! /^(https?:|#|\/|mailto:|tel:)/.test( text ) ? request( `wp/v2/search?per_page=8&_fields=id,title,url&search=${ encodeURIComponent( text ) }` ) : Promise.resolve( [] ) );
export function LinkControl( { id, value, onChange }: Omit< Props, 'control' > ) {
	const link: Link = typeof value === 'string' ? { url: value } : value ?? {};
	const [ found ] = useSearch( link.url ?? '', searchPages, [] );
	return (
		<div>
			<TextInput id={ id } value={ link.url ?? '' } placeholder={ t( 'Search a page or paste an address' ) } onChange={ ( url ) => onChange( url ? { ...link, url } : undefined ) } />
			{ found.length > 0 && (
				<ul className="wob-found">
					{ found.map( ( page ) => (
						<li key={ page.id }>
							<button type="button" onClick={ () => onChange( { ...link, url: page.url } ) }>{ page.title }</button>
						</li>
					) ) }
				</ul>
			) }
			{ data.lists.popup.length > 0 && (
				<Select value={ link.url?.startsWith( '#popup-' ) ? link.url : '' } aria-label={ t( 'Open a popup' ) } onChange={ ( url ) => onChange( url ? { url } : undefined ) } options={ [ [ '', t( 'Or open a popup…' ) ], ...data.lists.popup.map( ( popup ) => [ `#popup-${ popup.value }`, popup.label ] as const ) ] } />
			) }
			{ link.url && ! link.url.startsWith( '#' ) && (
				<div className="wob-checks">
					<label><input type="checkbox" checked={ !! link.newTab } onChange={ ( event ) => onChange( { ...link, newTab: event.target.checked } ) } /> { t( 'Open in another tab' ) }</label>
					<label><input type="checkbox" checked={ !! link.nofollow } onChange={ ( event ) => onChange( { ...link, nofollow: event.target.checked } ) } /> { t( 'Tell search engines not to follow it' ) }</label>
				</div>
			) }
		</div>
	);
}

/* Entries of the site */

function Post( { id, value, onChange }: Props ) {
	const [ text, setText ] = useState( '' );
	const [ found, error ] = useSearch( text, searchPages, [] );
	return (
		<div>
			<TextInput id={ id } type="search" value={ text } placeholder={ value ? t( 'Chosen: %s', value ) : t( 'Search by title' ) } onChange={ setText } />
			{ error && <p className="wob-error">{ error }</p> }
			<ul className="wob-found">
				{ found.map( ( page ) => (
					<li key={ page.id }><button type="button" onClick={ () => ( onChange( page.id ), setText( '' ) ) }>{ page.title }</button></li>
				) ) }
			</ul>
		</div>
	);
}

const ORDERS = (): [ string, string ][] => [
	[ 'date', t( 'Date' ) ],
	[ 'modified', t( 'Last change' ) ],
	[ 'title', t( 'Title' ) ],
	[ 'menu_order', t( 'Order set by hand' ) ],
	[ 'comment_count', t( 'Number of comments' ) ],
	[ 'rand', t( 'Random' ) ],
];
function Query( { value, onChange }: Props ) {
	const query: Attrs = value ?? {};
	const put = ( change: Attrs ) => onChange( Object.fromEntries( Object.entries( { ...query, ...change } ).filter( ( [ , item ] ) => item !== '' && item !== undefined && item !== false ) ) );
	const field = ( label: string, key: string, type: 'number' | 'text' ) => (
		<Row label={ label }>
			{ ( id ) => <TextInput id={ id } type={ type } min={ 0 } value={ String( query[ key ] ?? '' ) } onChange={ ( text ) => put( { [ key ]: type === 'number' && text ? Number( text ) : text } ) } /> }
		</Row>
	);
	const isProduct = query.type === 'product';
	return (
		<div>
			<Row label={ t( 'What it shows' ) }>
				{ ( id ) => <Select id={ id } value={ query.source ?? '' } onChange={ ( source ) => put( { source } ) } options={ [ [ '', t( 'What I choose here' ) ], [ 'current', t( 'What corresponds to the page: archive or search' ) ], [ 'related', t( 'Similar to the current entry' ) ] ] } /> }
			</Row>
			{ ! query.source && (
				<>
					<Row label={ t( 'Type of content' ) }>{ ( id ) => <Select id={ id } value={ query.type ?? 'post' } onChange={ ( type ) => put( { type } ) } options={ data.lists.post_type.map( toOption ) } /> }</Row>
					<Row label={ t( 'Order' ) }>{ ( id ) => <Select id={ id } value={ query.orderBy ?? 'date' } onChange={ ( orderBy ) => put( { orderBy } ) } options={ [ ...ORDERS(), ...( isProduct ? ( [ [ 'price', t( 'Price' ) ], [ 'popularity', t( 'Best sellers' ) ] ] as [ string, string ][] ) : [] ) ] } /> }</Row>
					<Row label={ t( 'Lowest or oldest first' ) }>{ ( id ) => <Toggle id={ id } checked={ query.order === 'asc' } onChange={ ( on ) => put( { order: on ? 'asc' : '' } ) } /> }</Row>
					<Row label={ t( 'Only from' ) } stacked>{ ( id ) => <Terms id={ id } value={ query.terms ?? [] } onChange={ ( terms ) => put( { terms: terms.length ? terms : undefined } ) } /> }</Row>
					{ field( t( 'With these words' ), 'search', 'text' ) }
				</>
			) }
			{ query.source !== 'current' && field( t( 'How many' ), 'perPage', 'number' ) }
			{ ! query.source && field( t( 'Skip the first' ), 'offset', 'number' ) }
			{ isProduct && (
				<>
					<Row label={ t( 'Only on sale' ) }>{ ( id ) => <Toggle id={ id } checked={ !! query.onSale } onChange={ ( onSale ) => put( { onSale } ) } /> }</Row>
					<Row label={ t( 'Only featured' ) }>{ ( id ) => <Toggle id={ id } checked={ !! query.featured } onChange={ ( featured ) => put( { featured } ) } /> }</Row>
				</>
			) }
		</div>
	);
}

/** Categories, tags or any other classification. */
export function Terms( { id, value, onChange, single }: { id: string; value: string[]; onChange: ( value: string[] ) => void; single?: boolean } ) {
	const [ text, setText ] = useState( '' );
	const [ found ] = useSearch( text, async ( words ): Promise< { id: string; label: string }[] > => {
		if ( ! words ) {
			return [];
		}
		const answer = await request( `wp/v2/search?type=term&per_page=10&_fields=id,title,url,type&search=${ encodeURIComponent( words ) }` );
		const bases: Record< string, { rest_base: string; name: string } > = await request( 'wp/v2/taxonomies' );
		return Promise.all( answer.map( async ( term: { id: number; title: string; type: string } ) => ( { id: `${ term.type }:${ ( await request( `wp/v2/${ bases[ term.type ]?.rest_base ?? term.type }/${ term.id }?_fields=slug` ) ).slug }`, label: `${ term.title } (${ bases[ term.type ]?.name ?? term.type })` } ) ) );
	}, [] );
	return (
		<div>
			<div className="wob-chips">
				{ value.map( ( term ) => (
					<span key={ term } className="wob-chip">
						{ term.split( ':' ).slice( 1 ).join( ':' ) }
						<button type="button" aria-label={ t( 'Remove %s', term ) } onClick={ () => onChange( value.filter( ( other ) => other !== term ) ) }>×</button>
					</span>
				) ) }
			</div>
			{ ( ! single || ! value.length ) && <TextInput id={ id } type="search" value={ text } onChange={ setText } placeholder={ t( 'Search a category or tag' ) } /> }
			<ul className="wob-found">
				{ found.map( ( term ) => (
					<li key={ term.id }><button type="button" onClick={ () => ( onChange( [ ...new Set( [ ...value, term.id ] ) ] ), setText( '' ) ) }>{ term.label }</button></li>
				) ) }
			</ul>
		</div>
	);
}

/* Lists with repeated fields */

function Items( { control, value, onChange, node }: Props ) {
	const items: Attrs[] = value ?? [];
	const [ open, setOpen ] = useState( -1 );
	const fields = control.fields ?? [];
	const titleOf = ( item: Attrs, i: number ) => fields.map( ( field ) => ( [ 'text', 'richtext' ].includes( field.type ) ? String( item[ field.name ] ?? '' ).replace( /<[^>]*>/g, '' ) : '' ) ).find( Boolean ) || t( 'Item %s', i + 1 );
	return (
		<div>
			<ol className="wob-items-list">
				{ items.map( ( item, i ) => (
					<li key={ i }>
						<div className="wob-item-bar">
							<button type="button" aria-expanded={ open === i } onClick={ () => setOpen( open === i ? -1 : i ) }>{ titleOf( item, i ) }</button>
							{ full && (
								<>
									<IconButton icon="arrow-up" label={ t( 'Move up' ) } disabled={ ! i } onClick={ () => ( onChange( items.toSpliced( i, 1 ).toSpliced( i - 1, 0, item ) ), setOpen( -1 ) ) } />
									<IconButton icon="arrow-down" label={ t( 'Move down' ) } disabled={ i === items.length - 1 } onClick={ () => ( onChange( items.toSpliced( i, 1 ).toSpliced( i + 1, 0, item ) ), setOpen( -1 ) ) } />
									<IconButton icon="copy" label={ t( 'Duplicate' ) } onClick={ () => onChange( items.toSpliced( i + 1, 0, { ...item, ...( item.id ? { id: '' } : {} ) } ) ) } />
									<IconButton icon="trash" label={ t( 'Delete' ) } onClick={ () => ( onChange( items.toSpliced( i, 1 ) ), setOpen( -1 ) ) } />
								</>
							) }
						</div>
						{ open === i && (
							<div className="wob-item-fields">
								{ fields.map( ( field ) => (
									<Field key={ field.name } control={ field } value={ item[ field.name ] } node={ node } onChange={ ( next ) => onChange( items.map( ( old, at ) => ( at === i ? { ...old, [ field.name ]: next } : old ) ) ) } />
								) ) }
							</div>
						) }
					</li>
				) ) }
			</ol>
			{ full && (
				<button type="button" className="wob-button" onClick={ () => ( onChange( [ ...items, Object.fromEntries( fields.filter( ( field ) => field.options?.length ).map( ( field ) => [ field.name, field.options![ 0 ][ 0 ] ] ) ) ] ), setOpen( items.length ) ) }>
					<Icon name="plus" /> { t( 'Add' ) }
				</button>
			) }
		</div>
	);
}

/** Texts and images of a component that change only in this place. */
function Overrides( { value, onChange, node }: Props ) {
	const component = data.lists.component.find( ( item ) => item.value === node?.attrs.ref );
	const [ nodes, error ] = useSearch( String( component?.id ?? '' ), async ( id ): Promise< Node[] > => ( id ? ( await run( 'document-get', { id: Number( id ) } ) ).nodes : [] ), [] );
	if ( ! component ) {
		return <p className="wob-help">{ t( 'Choose a component first.' ) }</p>;
	}
	const all: Record< string, Attrs > = value ?? {};
	return (
		<div>
			{ error && <p className="wob-error">{ error }</p> }
			{ [ ...index( nodes ).values() ].map( ( { node: inner } ) => {
				const controls = ( definition( inner )?.controls ?? [] ).filter( isContent );
				return controls.length ? (
					<Section key={ inner.id } title={ name( inner ) } mark={ !! all[ inner.id ] }>
						{ controls.map( ( control ) => (
							<Field key={ control.name } control={ control } value={ all[ inner.id ]?.[ control.name ] ?? inner.attrs[ control.name ] } onChange={ ( next ) => onChange( { ...all, [ inner.id ]: { ...all[ inner.id ], [ control.name ]: next } } ) } />
						) ) }
						{ all[ inner.id ] && <button type="button" className="wob-link" onClick={ () => { const { [ inner.id ]: _, ...rest } = all; onChange( rest ); } }>{ t( 'Use the content of the component' ) }</button> }
					</Section>
				) : null;
			} ) }
			<a className="wob-link" href={ `${ data.admin }admin.php?page=wob-editor&id=${ component.id }` } target="_blank" rel="noreferrer">{ t( 'Edit the component' ) }</a>
		</div>
	);
}

/* All together */

const toOption = ( { value, label }: Choice ): [ string, string ] => [ String( value ), label ];
const CONTENT = [ 'text', 'textarea', 'richtext', 'html', 'link', 'image', 'gallery', 'icon', 'url', 'items', 'datetime', 'number' ];
const isContent = ( control: Control ) => CONTENT.includes( control.type ) && ! control.design;

function Input( props: Props ) {
	const { id, control, value, onChange, node } = props;
	const text = String( value ?? '' );
	const nodes = use( ( state ) => state.nodes );
	switch ( control.type ) {
		case 'textarea':
			return <TextInput id={ id } multiline value={ text } onChange={ onChange } />;
		case 'richtext':
			return <RichText id={ id } label={ control.label } value={ text } block={ control.block } onChange={ onChange } />;
		case 'html':
			return data.canHtml ? <TextInput id={ id } multiline className="is-code" spellCheck={ false } value={ text } onChange={ onChange } /> : <p className="wob-help">{ t( 'Your user cannot write HTML on this site.' ) }</p>;
		case 'url':
			return (
				<div className="wob-inline">
					<TextInput id={ id } type="url" value={ text } placeholder="https://" onChange={ onChange } />
					{ control.media === 'video' && <IconButton icon="film" label={ t( 'Choose a video of the library' ) } onClick={ () => chooseMedia( 'video', false, [], ( [ video ] ) => video?.url && onChange( video.url ) ) } /> }
				</div>
			);
		case 'link':
			return <LinkControl { ...props } />;
		case 'image':
			return <ImageControl { ...props } />;
		case 'gallery':
			return <Gallery { ...props } />;
		case 'icon':
			return <IconControl { ...props } />;
		case 'number':
			return <TextInput id={ id } type="number" min={ control.min } max={ control.max } value={ text } onChange={ ( next ) => onChange( next === '' ? undefined : Number( next ) ) } />;
		case 'toggle':
			return <Toggle id={ id } checked={ !! value } onChange={ onChange } />;
		case 'select':
			return <Select id={ id } value={ text } options={ control.options ?? [] } onChange={ ( next ) => onChange( typeof value === 'number' ? Number( next ) : next ) } />;
		case 'datetime':
			return <TextInput id={ id } type="datetime-local" value={ text.replace( ' ', 'T' ).slice( 0, 16 ) } onChange={ onChange } />;
		case 'post':
			return <Post { ...props } />;
		case 'query':
			return <Query { ...props } />;
		case 'items':
			return <Items { ...props } />;
		case 'overrides':
			return <Overrides { ...props } />;
		case 'element': {
			const others = [ ...index( nodes ).values() ].filter( ( item ) => item.node.id !== node?.id && ( ! control.only || item.node.type === control.only ) );
			return <Select id={ id } value={ text } onChange={ onChange } options={ [ [ '', t( 'Choose…' ) ], ...others.map( ( item ) => [ item.node.id, name( item.node ) ] as const ) ] } />;
		}
		case 'menu':
		case 'component':
		case 'taxonomy':
		case 'post_type':
		case 'provider':
			return <Select id={ id } value={ text } onChange={ ( next ) => onChange( control.type === 'menu' ? Number( next ) || undefined : next ) } options={ [ [ '', control.type === 'post_type' ? t( 'All' ) : t( 'Choose…' ) ], ...data.lists[ control.type ].map( toOption ) ] } />;
	}
	return <TextInput id={ id } value={ text } onChange={ onChange } />;
}

const WIDE = [ 'textarea', 'richtext', 'html', 'link', 'image', 'gallery', 'items', 'query', 'overrides', 'url', 'post', 'text' ];
export function Field( { control, value, onChange, node, extra }: { control: Control; value: Props[ 'value' ]; onChange: Props[ 'onChange' ]; node?: Node; extra?: React.ReactNode } ) {
	return (
		<Row label={ control.label } stacked={ WIDE.includes( control.type ) } extra={ extra }>
			{ ( id ) => <Input id={ id } control={ control } value={ value } onChange={ onChange } node={ node } /> }
		</Row>
	);
}

/** Content that comes from the site: the title of the entry, a custom field, the name of the author… */
function Dynamic( { control, node }: { control: Control; node: Node } ) {
	const all: Record< string, Attrs > = node.attrs.dynamic ?? {};
	const now = all[ control.name ];
	const kind = control.type === 'image' ? 'image' : [ 'link', 'url' ].includes( control.type ) ? 'url' : 'text';
	const sources = Object.entries( data.sources ).filter( ( [ , source ] ) => source.type === kind || ( kind === 'url' && source.type === 'image' ) );
	const groups = [ ...new Set( sources.map( ( [ , source ] ) => source.group ) ) ];
	const put = ( change: Attrs | null ) => {
		const { [ control.name ]: _, ...rest } = all;
		const next = change ? { ...rest, [ control.name ]: { ...now, ...change } } : rest;
		setAttrs( node.id, { dynamic: Object.keys( next ).length ? next : undefined }, `dynamic:${ control.name }` );
	};
	return (
		<Popover className={ `wob-ib${ now ? ' is-on' : '' }` } label={ t( 'Use data of the site: %s', control.label ) } button={ <Icon name="database" /> }>
			{ () => (
				<div className="wob-popover-body">
					<label>
						{ t( 'Take it from' ) }
						<select className="wob-input" value={ now?.source ?? '' } onChange={ ( event ) => put( event.target.value ? { source: event.target.value } : null ) }>
							<option value="">{ t( 'What I write here' ) }</option>
							{ groups.map( ( group ) => (
								<optgroup key={ group } label={ group }>
									{ sources.filter( ( [ , source ] ) => source.group === group ).map( ( [ key, source ] ) => <option key={ key } value={ key }>{ source.label }</option> ) }
								</optgroup>
							) ) }
						</select>
					</label>
					{ now && data.sources[ now.source ]?.key && <label>{ data.sources[ now.source ].key }<TextInput value={ now.key ?? '' } onChange={ ( key ) => put( { key } ) } /></label> }
					{ now && kind === 'text' && (
						<>
							<label>{ t( 'Text before' ) }<TextInput value={ now.before ?? '' } onChange={ ( before ) => put( { before } ) } /></label>
							<label>{ t( 'Text after' ) }<TextInput value={ now.after ?? '' } onChange={ ( after ) => put( { after } ) } /></label>
						</>
					) }
					{ now && <label>{ t( 'If there is nothing' ) }<TextInput value={ now.empty ?? '' } onChange={ ( empty ) => put( { empty } ) } /></label> }
				</div>
			) }
		</Popover>
	);
}

const LIVE = [ 'text', 'textarea', 'richtext', 'link', 'image', 'url' ];
export function ContentTab( { node }: { node: Node } ) {
	const element = definition( node );
	if ( node.type === 'foreign' ) {
		return <p className="wob-help">{ t( 'This part was made with the editor of WordPress or with another plugin. It is kept exactly as it is. You can move it, duplicate it or delete it, and edit it in the editor of WordPress.' ) }</p>;
	}
	if ( ! element ) {
		return <p className="wob-help">{ t( 'The plugin that makes this element is not active. Its data is safe.' ) }</p>;
	}
	const controls = element.controls.filter( ( control ) => full || isContent( control ) );
	return (
		<div>
			{ element.description && <p className="wob-help">{ element.description }</p> }
			{ controls.map( ( control ) => (
				<Field
					key={ control.name }
					control={ control }
					node={ node }
					value={ node.attrs[ control.name ] ?? element.defaults[ control.name ] }
					onChange={ ( value ) => setAttrs( node.id, { [ control.name ]: value } ) }
					extra={ full && LIVE.includes( control.type ) && ! control.design ? <Dynamic control={ control } node={ node } /> : null }
				/>
			) ) }
			{ ! controls.length && <p className="wob-help">{ element.container ? t( 'This box has no content of its own. Put elements inside it, or change how it looks in Design.' ) : t( 'This element has no options here.' ) }</p> }
		</div>
	);
}
export const canHold = ( type: string ) => !! elements.get( type )?.container;
export const isEmptyDocument = () => ! get().nodes.length;
