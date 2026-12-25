// The screens of the dashboard. src/Admin/Screens.php decides who sees each one.
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { Assistants } from './admin-ai';
import { act, createAndOpen, data, date, Do, fail, Messages, screen, Table, Tabs, tell, useRun, Wait, type Any } from './admin-kit';
import { AdvancedCode, SiteSettings, Submissions, Tools } from './admin-site';
import { run } from './api';
import { t } from './i18n';
import type { Collection, SharedClass, Variable } from './types';
import { Dialog, Icon, useSearch } from './ui';
import './admin.css';

type Design = { id: string; title: string; group: string; kind: string; own: boolean; image?: string };
type Entry = { id: number; type: string; title: string; status: string; url: string; edit_url: string; builder: boolean; author: string; modified: string; place?: { template?: { kind?: string; include?: string[]; exclude?: string[] }; popup?: { trigger?: string; include?: string[] } } };

const STATUS = (): Record< string, string > => ( { publish: t( 'Published' ), draft: t( 'Draft' ), pending: t( 'Waiting for review' ), private: t( 'Private' ), future: t( 'Scheduled' ) } );

/** Copies a design into something new. */
async function useDesign( id: string, title: string, type = 'page', settings: object = {} ) {
	const design = await run( 'library-get', { id } ).catch( fail );
	return design && createAndOpen( { title, type, nodes: design.nodes, settings } );
}

function Pictures( { designs, action, children }: { designs: Design[]; action: ( design: Design ) => Promise< unknown > | void; children?: ( design: Design ) => ReactNode } ) {
	return (
		<ul className="wob-pictures">
			{ designs.map( ( design ) => (
				<li key={ design.id }>
					<Do className={ `wob-picture-button${ design.kind === 'page' ? '' : ' is-part' }` } run={ () => action( design ) }>
						{ design.image ? <img src={ design.image } alt="" loading="lazy" /> : <span className="wob-no-picture"><Icon name="layout-template" /></span> }
						<span>{ design.title }</span>
					</Do>
					{ children?.( design ) }
				</li>
			) ) }
		</ul>
	);
}

/* Home */

function Home() {
	const [ title, setTitle ] = useState( '' );
	const designs = useRun< { designs: Design[] } >( 'library-list', {}, data.canDesign );
	const recent = useRun< { entries: Entry[] } >( 'content-list', { per_page: 30 } );
	const others = useRun< { entries: unknown[] } >( 'import-list', {}, data.canPages );
	const name = title.trim() || t( 'New page' );
	const made = recent.value?.entries.filter( ( entry ) => entry.builder ) ?? [];
	const steps: [ boolean, string, string, string, string ][] = [
		[ data.canDesign, 'palette', t( 'Choose your colors and fonts' ), t( 'They change on the whole site at once.' ), screen( 'wob-design' ) ],
		[ data.canDesign, 'panel-top', t( 'Make the header and the footer' ), t( 'And the look of entries, lists and the page not found.' ), screen( 'wob-templates' ) ],
		[ ! data.aiOn, 'sparkles', t( 'Work with Claude or ChatGPT' ), t( 'With your own account. You decide how much it can do.' ), screen( 'wob-ai' ) ],
		[ data.canManage && !! others.value?.entries.length, 'import', t( 'Convert your Elementor or Divi pages' ), t( 'The original pages stay as they are.' ), screen( 'wob-tools' ) ],
	];
	return (
		<>
			{ data.canPages && (
				<section className="wob-box">
					<h2>{ t( 'Create a page' ) }</h2>
					<form className="wob-line" onSubmit={ ( event ) => event.preventDefault() }>
						<label className="screen-reader-text" htmlFor="wob-new-page">{ t( 'Title of the page' ) }</label>
						<input id="wob-new-page" type="text" className="regular-text" placeholder={ t( 'Title of the page' ) } value={ title } onChange={ ( event ) => setTitle( event.target.value ) } />
						<Do className="button button-primary" type="submit" run={ () => createAndOpen( { title: name } ) }>{ t( 'Start with a blank page' ) }</Do>
					</form>
					{ data.canDesign && (
						<Wait of={ designs }>
							<h3>{ t( 'Or start from a design' ) }</h3>
							<Pictures designs={ designs.value?.designs.filter( ( design ) => design.kind === 'page' ) ?? [] } action={ ( design ) => useDesign( design.id, title.trim() || design.title ) } />
						</Wait>
					) }
				</section>
			) }
			<div className="wob-steps">
				{ steps.filter( ( [ visible ] ) => visible ).map( ( [ , icon, label, about, url ] ) => (
					<a key={ url } href={ url } className="wob-step"><Icon name={ icon } /><strong>{ label }</strong><span>{ about }</span></a>
				) ) }
			</div>
			<h2>{ t( 'Continue where you left off' ) }</h2>
			<Wait of={ recent }>
				<Entries entries={ made.slice( 0, 10 ) } empty={ t( 'Here you will see the pages that you make.' ) } reload={ recent.reload } />
			</Wait>
		</>
	);
}

function Entries( { entries, empty, reload, place }: { entries: Entry[]; empty: string; reload: () => unknown; place?: ( entry: Entry ) => ReactNode } ) {
	return (
		<Table head={ [ t( 'Title' ), ...( place ? [ t( 'Where it shows' ) ] : [] ), t( 'Status' ), t( 'Last change' ), '' ] } empty={ empty }>
			{ entries.map( ( entry ) => (
				<tr key={ entry.id }>
					<td><a href={ entry.edit_url }><strong>{ entry.title || t( '(no title)' ) }</strong></a></td>
					{ place && <td>{ place( entry ) }</td> }
					<td>{ STATUS()[ entry.status ] ?? entry.status }</td>
					<td>{ date( entry.modified ) }<br /><small>{ entry.author }</small></td>
					<td className="wob-actions">
						{ ! place && <a href={ entry.url }>{ t( 'View' ) }</a> }
						<Do className="button-link" aria-label={ t( 'Duplicate "%s"', entry.title ) } run={ async () => { if ( await act( 'document-create', { title: t( 'Copy of %s', entry.title ), type: entry.type, copy_of: entry.id, status: 'draft' }, t( 'Copied. The copy is a draft.' ) ) ) { await reload(); } } }>{ t( 'Duplicate' ) }</Do>
						<Do className="button-link button-link-delete" aria-label={ t( 'Move "%s" to the trash', entry.title ) } run={ async () => { if ( confirm( t( 'Move "%s" to the trash?', entry.title ) ) && await act( 'content-trash', { id: entry.id }, t( 'It is in the trash. You can recover it in AI assistants, Activity.' ) ) ) { await reload(); } } }>{ t( 'Delete' ) }</Do>
					</td>
				</tr>
			) ) }
		</Table>
	);
}

/* Templates */

const KINDS = (): Record< string, string > => ( { header: t( 'Header' ), footer: t( 'Footer' ), content: t( 'Content' ) } );
const TRIGGERS = (): Record< string, string > => ( { click: t( 'With a link or button' ), load: t( 'After some seconds' ), scroll: t( 'After scrolling a part of the page' ), exit: t( 'When the visitor is about to leave' ), idle: t( 'After some seconds without activity' ) } );
function where( key: string ): string {
	const [ kind, value, extra ] = key.split( ':' );
	const type = data.types.find( ( one ) => one.value === value )?.label ?? value;
	const names: Record< string, string > = {
		all: t( 'The whole site' ),
		front_page: t( 'The home page' ),
		singular: value ? t( 'Each one of: %s', type ) : t( 'Every entry and page' ),
		archive: value ? t( 'The list of: %s', type ) : t( 'Every list of entries' ),
		taxonomy: t( 'The lists by: %s', extra || value ),
		term: t( 'Those of: %s', extra ),
		post: t( 'Only one entry' ),
		author: t( 'The entries of an author' ),
		date: t( 'The entries of a date' ),
		blog: t( 'The blog' ),
		search: t( 'The search results' ),
		404: t( 'The page not found' ),
	};
	return names[ kind ] ?? key;
}

function Templates() {
	return (
		<Tabs tabs={ [ [ 'parts', t( 'Parts of the site' ) ], [ 'popups', t( 'Popups and side panels' ) ], [ 'components', t( 'Components' ) ] ] }>
			{ ( tab ) => <TemplateList key={ tab } type={ { parts: 'wob_template', popups: 'wob_popup' }[ tab ] ?? 'wob_component' } /> }
		</Tabs>
	);
}

function TemplateList( { type }: { type: string } ) {
	const list = useRun< { entries: Entry[] } >( 'content-list', { type, per_page: 100 } );
	const [ creating, setCreating ] = useState( false );
	const about = {
		wob_template: t( 'The header, the footer and the look of entries, lists, search results and the page not found. They work with any theme.' ),
		wob_popup: t( 'Windows and side panels that open by themselves or from a button. To open one from a button, choose it in its link.' ),
		wob_component: t( 'Pieces that repeat on several pages. If you change one, it changes everywhere it is used.' ),
	}[ type ];
	return (
		<>
			<p className="wob-lead">{ about } <button type="button" className="button button-primary" onClick={ () => setCreating( true ) }>{ t( 'Create' ) }</button></p>
			<Wait of={ list }>
				<Entries
					entries={ list.value?.entries ?? [] }
					empty={ t( 'There are none yet.' ) }
					reload={ list.reload }
					place={ ( { place, status } ) => {
						if ( type === 'wob_component' ) {
							return t( 'Where you add it' );
						}
						const rules = type === 'wob_popup' ? place?.popup : place?.template;
						const pages = rules?.include?.map( where ).join( ', ' );
						return (
							<>
								{ type === 'wob_popup' ? TRIGGERS()[ place?.popup?.trigger ?? 'click' ] : KINDS()[ place?.template?.kind ?? '' ] ?? t( 'You have not said what it is' ) }
								{ pages && <><br /><small>{ pages }</small></> }
								{ ! pages && type === 'wob_template' && <><br /><small>{ t( 'It does not show anywhere yet' ) }</small></> }
								{ status !== 'publish' && <><br /><small>{ t( 'Visitors do not see it until you publish it' ) }</small></> }
							</>
						);
					} }
				/>
			</Wait>
			{ creating && <NewTemplate type={ type } onClose={ () => setCreating( false ) } /> }
		</>
	);
}

function NewTemplate( { type, onClose }: { type: string; onClose: () => void } ) {
	const designs = useRun< { designs: Design[] } >( 'library-list' );
	const [ title, setTitle ] = useState( '' );
	const blank: [ string, string, object ][] = type === 'wob_template' ? [
		[ 'header', t( 'Header' ), { template: { kind: 'header', include: [ 'all' ] } } ],
		[ 'footer', t( 'Footer' ), { template: { kind: 'footer', include: [ 'all' ] } } ],
		[ 'entry', t( 'Entry' ), { template: { kind: 'content', include: [ 'singular:post' ] } } ],
		[ 'list', t( 'List of entries' ), { template: { kind: 'content', include: [ 'archive', 'blog' ] } } ],
		[ 'other', t( 'Another part' ), { template: { kind: 'content', include: [] } } ],
	] : [ [ 'blank', type === 'wob_popup' ? t( 'Blank popup' ) : t( 'Blank component' ), type === 'wob_popup' ? { popup: { kind: 'modal', trigger: 'click' } } : {} ] ];
	const kinds = type === 'wob_template' ? [ 'header', 'footer', 'content' ] : type === 'wob_popup' ? [ 'popup' ] : [];
	const ready = designs.value?.designs.filter( ( design ) => kinds.includes( design.kind ) ) ?? [];
	return (
		<Dialog title={ type === 'wob_template' ? t( 'What do you want to make?' ) : type === 'wob_popup' ? t( 'New popup' ) : t( 'New component' ) } onClose={ onClose }>
			<p><label>{ t( 'Name, only for you' ) } <input type="text" className="regular-text" value={ title } onChange={ ( event ) => setTitle( event.target.value ) } /></label></p>
			{ ready.length > 0 && (
				<>
					<h3>{ t( 'Start from a design' ) }</h3>
					<Pictures
						designs={ ready }
						action={ async ( design ) => {
							const found = await run( 'library-get', { id: design.id } ).catch( fail );
							if ( found ) {
								await createAndOpen( { title: title.trim() || design.title, type, status: 'draft', nodes: found.nodes, settings: type === 'wob_popup' ? { popup: { kind: 'modal', trigger: 'click' } } : { template: { kind: design.kind, include: [ 'all' ], ...found.template } } } );
							}
						} }
					/>
				</>
			) }
			<h3>{ t( 'Start blank' ) }</h3>
			<p className="wob-line">{ blank.map( ( [ id, label, settings ] ) => <Do key={ id } run={ () => createAndOpen( { title: title.trim() || label, type, settings, status: type === 'wob_component' ? 'publish' : 'draft' } ) }>{ label }</Do> ) }</p>
		</Dialog>
	);
}

/* Global design */

const slug = ( label: string ) => label.toLowerCase().normalize( 'NFD' ).replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' );
const isHex = ( value: string ) => /^#[0-9a-f]{6}$/i.test( value );

function GlobalDesign() {
	const design = useRun< { variables: Collection[]; classes: SharedClass[] } >( 'design-get' );
	return (
		<Tabs tabs={ [ [ 'values', t( 'Colors, fonts and sizes' ) ], [ 'styles', t( 'Shared styles' ) ] ] }>
			{ ( tab ) => <Wait of={ design }>{ tab === 'values' ? <Values groups={ design.value?.variables ?? [] } reload={ design.reload } /> : <SharedStyles classes={ design.value?.classes ?? [] } reload={ design.reload } /> }</Wait> }
		</Tabs>
	);
}

function Values( { groups, reload }: { groups: Collection[]; reload: () => Promise< unknown > } ) {
	const [ changes, setChanges ] = useState< Record< string, Record< string, Partial< Variable > | null > > >( {} );
	const [ font, setFont ] = useState( '' );
	const now = useMemo( () => groups.map( ( group ) => {
		const changed = changes[ group.id ] ?? {};
		const known = group.items.filter( ( item ) => changed[ item.id ] !== null ).map( ( item ) => ( { ...item, ...changed[ item.id ] } ) );
		const added = Object.entries( changed ).filter( ( [ id, item ] ) => item && ! group.items.some( ( old ) => old.id === id ) ).map( ( [ id, item ] ) => ( { id, label: id, value: '', ...item } ) );
		return { ...group, items: [ ...known, ...added ] };
	} ), [ groups, changes ] );
	const put = ( group: string, id: string, item: Partial< Variable > | null ) => setChanges( ( old ) => ( { ...old, [ group ]: { ...old[ group ], [ id ]: item && { ...old[ group ]?.[ id ], ...item } } } ) );
	const dirty = Object.keys( changes ).length > 0;
	const save = async () => {
		for ( const group of groups.filter( ( one ) => changes[ one.id ] ) ) {
			const list = Object.entries( changes[ group.id ] );
			if ( ! ( await act( 'design-variables-save', { collection: group.id, rev: group.rev, items: list.filter( ( [ , item ] ) => item ).map( ( [ id, item ] ) => ( { id, ...item } ) ), remove: list.filter( ( [ , item ] ) => ! item ).map( ( [ id ] ) => id ) } ) ) ) {
				return;
			}
		}
		await reload();
		setChanges( {} );
		tell( t( 'Saved. The whole site has already changed.' ) );
	};
	const all = Object.fromEntries( now.flatMap( ( group ) => group.items.map( ( item ) => [ `--wob-${ item.id }`, item.value ] ) ) );
	return (
		<>
			<p className="wob-lead">{ t( 'Every page uses these values. If you change one here, it changes everywhere.' ) } { data.canDesign && <Do disabled={ dirty } run={ async () => { if ( confirm( t( 'Replace the colors and fonts of Open Builder with those of your theme?' ) ) && await act( 'design-from-theme', {}, t( 'Done. These are now the colors and fonts of your theme.' ) ) ) { await reload(); } } }>{ t( 'Use the colors and fonts of my theme' ) }</Do> }</p>
			<div className="wob-values">
				<div>
					{ now.map( ( group ) => (
						<section key={ group.id } className="wob-box">
							<h2>{ group.label }</h2>
							<ul className={ `wob-tokens${ group.id === 'colors' ? ' is-colors' : '' }` }>
								{ group.items.map( ( item ) => (
									<li key={ item.id }>
										<label htmlFor={ `v-${ item.id }` }>{ item.label }</label>
										<div className="wob-line">
											{ ( group.id === 'colors' || isHex( item.value ) ) && <input type="color" aria-label={ t( 'Color of %s', item.label ) } value={ isHex( item.value ) ? item.value : '#000000' } onChange={ ( event ) => put( group.id, item.id, { value: event.target.value } ) } /> }
											<input id={ `v-${ item.id }` } type="text" value={ group.id === 'fonts' && item.value === 'inherit' ? '' : item.value } placeholder={ group.id === 'fonts' ? t( 'The one of the theme' ) : undefined } onChange={ ( event ) => put( group.id, item.id, { value: event.target.value || ( group.id === 'fonts' ? 'inherit' : '' ) } ) } />
											{ group.id === 'fonts' && <button type="button" className="button" onClick={ () => setFont( item.id ) }>{ t( 'Choose' ) }</button> }
										</div>
									</li>
								) ) }
							</ul>
							{ group.id !== 'fonts' && (
								<form
									className="wob-line"
									onSubmit={ ( event: FormEvent< HTMLFormElement > ) => {
										event.preventDefault();
										const field = event.currentTarget.elements.namedItem( 'label' ) as HTMLInputElement;
										const id = `${ group.id === 'colors' ? 'color' : 'size' }-${ slug( field.value ) }`;
										if ( slug( field.value ) && ! group.items.some( ( item ) => item.id === id ) ) {
											put( group.id, id, { label: field.value.trim(), value: group.id === 'colors' ? '#888888' : '1rem' } );
											field.value = '';
										}
									} }
								>
									<input name="label" type="text" placeholder={ t( 'Name of a new one' ) } aria-label={ t( 'Name of a new one' ) } />
									<button type="submit" className="button">{ t( 'Add' ) }</button>
								</form>
							) }
						</section>
					) ) }
				</div>
				<aside className="wob-sample" style={ { ...all, background: 'var(--wob-color-background)', color: 'var(--wob-color-text)', fontFamily: 'var(--wob-font-body)' } as object } aria-label={ t( 'Sample' ) }>
					<p style={ { fontFamily: 'var(--wob-font-heading)', fontSize: 'var(--wob-text-xl)', lineHeight: 1.15, margin: 0 } }>{ t( 'This is how a title looks' ) }</p>
					<p style={ { fontSize: 'var(--wob-text-m)' } }>{ t( 'And this is a paragraph, with the size and the font that you chose.' ) } <span style={ { color: 'var(--wob-color-primary)', textDecoration: 'underline' } }>{ t( 'A link' ) }</span></p>
					<p style={ { color: 'var(--wob-color-muted)', fontSize: 'var(--wob-text-s)' } }>{ t( 'A less important text' ) }</p>
					<span style={ { display: 'inline-block', padding: '.7em 1.3em', borderRadius: 'var(--wob-radius)', background: 'var(--wob-color-primary)', color: 'var(--wob-color-on-primary)', fontWeight: 600 } }>{ t( 'Button' ) }</span>
					<div style={ { marginTop: '1.25rem', padding: '1rem', borderRadius: 'var(--wob-radius)', background: 'var(--wob-color-surface)', border: '1px solid var(--wob-color-border)' } }>{ t( 'A box over the background' ) }</div>
				</aside>
			</div>
			{ dirty && <div className="wob-save"><Do className="button button-primary" run={ save }>{ t( 'Save changes' ) }</Do><button type="button" className="button" onClick={ () => setChanges( {} ) }>{ t( 'Discard' ) }</button></div> }
			{ font && <ChooseFont variable={ font } onClose={ () => setFont( '' ) } onDone={ async () => { setFont( '' ); await reload(); setChanges( ( { fonts, ...rest } ) => rest ); } } /> }
		</>
	);
}

function ChooseFont( { variable, onClose, onDone }: { variable: string; onClose: () => void; onDone: () => void } ) {
	const [ search, setSearch ] = useState( '' );
	const [ fonts, error ] = useSearch( search, async ( text ): Promise< { slug: string; name: string; preview: string }[] > => ( await run( 'design-fonts', { search: text } ) ).fonts, [] );
	return (
		<Dialog title={ t( 'Choose a font' ) } onClose={ onClose }>
			<p><input type="search" className="regular-text" value={ search } onChange={ ( event ) => setSearch( event.target.value ) } placeholder={ t( 'Search by name' ) } aria-label={ t( 'Search fonts' ) } /></p>
			{ error && <p className="wob-bad">{ error }</p> }
			<ul className="wob-fonts">
				{ fonts.map( ( font ) => <li key={ font.slug }><Do run={ async () => { if ( await act( 'design-font-install', { slug: font.slug, variable }, t( 'Font installed on your site. Visitors do not connect to Google.' ) ) ) { onDone(); } } }>{ font.preview ? <img src={ font.preview } alt={ font.name } loading="lazy" /> : font.name }</Do></li> ) }
			</ul>
		</Dialog>
	);
}

function SharedStyles( { classes, reload }: { classes: SharedClass[]; reload: () => Promise< unknown > } ) {
	const [ usage, setUsage ] = useState< Record< string, { id: number; title: string }[] > >( {} );
	return (
		<>
			<p className="wob-lead">{ t( 'A shared style gives the same look to several elements. You create and change them in the editor: choose an element and, in Design, its shared style.' ) }</p>
			<Table head={ [ t( 'Name' ), t( 'Pages that use it' ), '' ] } empty={ t( 'There are none yet.' ) }>
				{ classes.map( ( item ) => (
					<tr key={ item.id }>
						<td>
							<input
								type="text"
								defaultValue={ item.label }
								aria-label={ t( 'Name of the style' ) }
								onBlur={ async ( event ) => {
									const label = event.target.value.trim();
									if ( label && label !== item.label && await act( 'design-class-save', { id: item.id, label, rev: item.rev, styles: item.styles ?? {}, parts: item.parts ?? {}, css: item.css ?? '' }, t( 'Saved.' ) ) ) {
										await reload();
									}
								} }
							/> <code>.{ item.id }</code>
						</td>
						<td>{ usage[ item.id ] ? usage[ item.id ].map( ( page ) => page.title ).join( ', ' ) || t( 'None' ) : <Do className="button-link" run={ async () => { const answer = await act( 'design-usage', { kind: 'class', id: item.id } ); if ( answer ) { setUsage( ( old ) => ( { ...old, [ item.id ]: answer.documents } ) ); } } }>{ t( 'See where' ) }</Do> }</td>
						<td className="wob-actions">
							<Do className="button-link button-link-delete" run={ async () => { if ( confirm( t( 'Delete the style "%s"? The elements that use it will lose that look.', item.label ) ) && await act( 'design-class-delete', { id: item.id }, t( 'Deleted.' ) ) ) { await reload(); } } }>{ t( 'Delete' ) }</Do>
						</td>
					</tr>
				) ) }
			</Table>
		</>
	);
}

/* Library */

function Library() {
	const list = useRun< { designs: Design[] } >( 'library-list' );
	const designs = list.value?.designs.filter( ( design ) => [ 'design', 'page', 'section' ].includes( design.kind ) ) ?? [];
	const groups = [ ...new Set( designs.map( ( design ) => design.group ) ) ];
	return (
		<>
			<p className="wob-lead">{ t( 'Choose a design to start a page with it. Inside the editor you can add as many as you want, and save your own.' ) } { data.canManage && <a href={ screen( 'wob-tools', 'packages' ) }>{ t( 'Import designs from a file' ) }</a> }</p>
			<Wait of={ list }>
				{ groups.map( ( group ) => (
					<section key={ group }>
						<h2>{ group }</h2>
						<Pictures designs={ designs.filter( ( design ) => design.group === group ) } action={ ( design ) => useDesign( design.id, design.title ) }>
							{ ( design ) => design.own && (
								<span className="wob-actions">
									<a href={ `${ data.admin }admin.php?page=wob-editor&id=${ design.id }` }>{ t( 'Edit' ) }</a>
									{ data.canManage && <Do className="button-link" run={ async () => { const file: Any = await act( 'package-export', { ids: [ Number( design.id ) ], title: design.title } ); if ( file ) { location.href = file.url; } } }>{ t( 'Export' ) }</Do> }
									<Do className="button-link button-link-delete" run={ async () => { if ( confirm( t( 'Delete "%s" from the library?', design.title ) ) && await act( 'library-delete', { id: design.id }, t( 'Deleted.' ) ) ) { await list.reload(); } } }>{ t( 'Delete' ) }</Do>
								</span>
							) }
						</Pictures>
					</section>
				) ) }
			</Wait>
		</>
	);
}

const SCREENS: Record< string, () => ReactNode > = { wob: Home, 'wob-templates': Templates, 'wob-design': GlobalDesign, 'wob-library': Library, 'wob-submissions': Submissions, 'wob-ai': Assistants, 'wob-code': AdvancedCode, 'wob-tools': Tools, 'wob-settings': SiteSettings };
const Screen = SCREENS[ data.screen ];
createRoot( document.getElementById( 'wob-admin' )! ).render(
	<>
		<h1>{ data.title }</h1>
		<Messages />
		<Screen />
	</>
);
