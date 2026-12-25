// Submissions, tests, tools, settings and code.
import { useEffect, useState, type ReactNode } from 'react';
import { Pages } from './admin-ai';
import { act, type Any, data, date, Do, fail, Field, number, Problems, screen, Table, Tabs, tell, undo, useRun, Wait } from './admin-kit';
import { request, run } from './api';
import { t } from './i18n';
import { Icon } from './ui';

/* Submissions and tests */

type Submission = { id: number; form_id: string; form_name: string; post_id: number; created: string; status: string; email: string; fields: { label: string; value: string }[] };

export function Submissions() {
	return <Tabs tabs={ [ [ 'forms', t( 'Submissions' ) ], [ 'tests', t( 'A/B tests' ) ] ] }>{ ( tab ) => ( tab === 'tests' ? <Tests /> : <Forms /> ) }</Tabs>;
}

/** One value. The files are only given to administrators, through WordPress. */
const Value = ( { text }: { text: string } ) => ( text.startsWith( 'file:' ) ? <a href={ data.fileUrl + encodeURIComponent( text.slice( 5 ) ) }>{ t( 'Download the file' ) }</a> : <>{ text }</> );

/** Spreadsheets run what starts with these signs, and strangers write these texts. */
const cell = ( text: string ) => `"${ ( /^[=+\-@\t\r]/.test( text ) ? `'${ text }` : text ).replaceAll( '"', '""' ) }"`;

async function download( form: string ) {
	const all: Submission[] = [];
	for ( let page = 1; ; page++ ) {
		const { submissions } = await run( 'submission-list', { form, page } );
		all.push( ...submissions );
		if ( submissions.length < 50 ) {
			break;
		}
	}
	const labels = [ ...new Set( all.flatMap( ( one ) => one.fields.map( ( field ) => field.label ) ) ) ];
	const rows = [ [ t( 'Date' ), t( 'Form' ), ...labels ], ...all.map( ( one ) => [ date( one.created ), one.form_name, ...labels.map( ( label ) => one.fields.filter( ( field ) => field.label === label ).map( ( field ) => field.value.replace( /^file:/, '' ) ).join( ', ' ) ) ] ) ];
	const link = document.createElement( 'a' );
	link.href = URL.createObjectURL( new Blob( [ '\uFEFF' + rows.map( ( row ) => row.map( cell ).join( ',' ) ).join( '\r\n' ) ], { type: 'text/csv' } ) );
	link.download = 'submissions.csv';
	link.click();
	URL.revokeObjectURL( link.href );
}

function Forms() {
	const [ form, setForm ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const [ asked, setAsked ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ chosen, setChosen ] = useState< number[] >( [] );
	const list = useRun< { submissions: Submission[]; forms: { value: string; label: string; total: number }[] } >( 'submission-list', { form, search: asked, page } );
	const rows = list.value?.submissions ?? [];
	const mark = async ( ids: number[], status: string, done: string ) => {
		if ( await act( 'submission-mark', { ids, status }, done ) ) {
			setChosen( [] );
			await list.reload();
		}
	};
	return (
		<>
			<form className="wob-line" onSubmit={ ( event ) => { event.preventDefault(); setPage( 1 ); setAsked( search.trim() ); } }>
				<label>{ t( 'Form' ) } <select value={ form } onChange={ ( event ) => ( setForm( event.target.value ), setPage( 1 ) ) }><option value="">{ t( 'All' ) }</option>{ list.value?.forms.map( ( one ) => <option key={ one.value } value={ one.value }>{ one.label } ({ number( one.total ) })</option> ) }</select></label>
				<input type="search" value={ search } onChange={ ( event ) => setSearch( event.target.value ) } aria-label={ t( 'Search in the submissions' ) } />
				<button type="submit" className="button">{ t( 'Search' ) }</button>
				{ rows.length > 0 && <Do run={ () => download( form ).catch( fail ) }>{ t( 'Download for a spreadsheet' ) }</Do> }
			</form>
			{ chosen.length > 0 && (
				<p className="wob-line">
					{ t( '%s chosen', number( chosen.length ) ) }
					<Do run={ () => mark( chosen, 'read', t( 'Saved.' ) ) }>{ t( 'Mark as read' ) }</Do>
					<Do run={ () => mark( chosen, 'new', t( 'Saved.' ) ) }>{ t( 'Mark as new' ) }</Do>
					<Do className="button button-link-delete" run={ async () => { if ( confirm( t( 'Delete them for ever? This cannot be undone.' ) ) ) { await mark( chosen, 'delete', t( 'Deleted.' ) ); } } }>{ t( 'Delete for ever' ) }</Do>
				</p>
			) }
			<Wait of={ list }>
				<Table head={ [ t( 'Choose' ), t( 'What they sent' ), t( 'Form' ), t( 'Date' ) ] } empty={ t( 'Nobody has sent a form yet.' ) }>
					{ rows.map( ( row ) => (
						<tr key={ row.id } className={ row.status === 'new' ? 'wob-new' : '' }>
							<td><input type="checkbox" aria-label={ t( 'Choose the submission of %s', date( row.created ) ) } checked={ chosen.includes( row.id ) } onChange={ ( event ) => setChosen( ( old ) => ( event.target.checked ? [ ...old, row.id ] : old.filter( ( id ) => id !== row.id ) ) ) } /></td>
							<td>
								{ row.status === 'new' && <span className="wob-badge">{ t( 'New' ) }</span> }
								<dl className="wob-sent">{ row.fields.map( ( field, i ) => <div key={ i }><dt>{ field.label }</dt><dd><Value text={ field.value } /></dd></div> ) }</dl>
							</td>
							<td>{ row.form_name }</td>
							<td>{ date( row.created ) }</td>
						</tr>
					) ) }
				</Table>
				<Pages page={ page } more={ rows.length === 50 } onChange={ setPage } />
			</Wait>
		</>
	);
}

type Version = { id: string; label: string; views: number; goals: number; rate: number; confidence?: number };

function verdict( versions: Version[] ): string {
	const views = versions.reduce( ( sum, one ) => sum + one.views, 0 );
	const best = versions.slice( 1 ).reduce< Version | undefined >( ( top, one ) => ( ( one.confidence ?? 0 ) > ( top?.confidence ?? 0 ) ? one : top ), undefined );
	if ( views < 200 || ! best ) {
		return t( 'It is too soon to know. Wait until more people see it.' );
	}
	if ( best.confidence! >= 95 ) {
		return t( '"%s" works better. You can keep it.', best.label );
	}
	return versions.slice( 1 ).every( ( one ) => ( one.confidence ?? 50 ) <= 5 ) ? t( 'The original works better.' ) : t( 'There is no clear winner yet.' );
}

function Tests() {
	const list = useRun< { tests: { id: string; name: string; page: string; document: number; running: boolean; versions: Version[] }[] } >( 'test-list' );
	return (
		<>
			<p className="wob-lead">{ t( 'Show different versions of a part of a page and see which one works better. Add the element "A/B test" in the editor.' ) }</p>
			<Wait of={ list }>
				{ ! list.value?.tests.length && <p className="wob-empty">{ t( 'There are no tests yet.' ) }</p> }
				{ list.value?.tests.map( ( test ) => (
					<section key={ test.id } className="wob-box">
						<h2>{ test.name || t( 'Test' ) } <small>· <a href={ `${ data.admin }admin.php?page=wob-editor&id=${ test.document }` }>{ test.page }</a>{ ! test.running && ` · ${ t( 'Stopped' ) }` }</small></h2>
						<p><strong>{ verdict( test.versions ) }</strong></p>
						<Table head={ [ t( 'Version' ), t( 'People who saw it' ), t( 'Goals' ), t( 'Rate' ), t( 'Chance of being better than the original' ) ] } empty="">
							{ test.versions.map( ( one ) => <tr key={ one.id }><td>{ one.label }</td><td>{ number( one.views ) }</td><td>{ number( one.goals ) }</td><td>{ number( one.rate ) } %</td><td>{ one.confidence === undefined ? '—' : `${ number( Math.round( one.confidence ) ) } %` }</td></tr> ) }
						</Table>
					</section>
				) ) }
			</Wait>
		</>
	);
}

/* Tools */

export function Tools() {
	return (
		<Tabs tabs={ [ [ 'import', t( 'From Elementor or Divi' ) ], [ 'packages', t( 'Copy to another site' ) ], [ 'address', t( 'Change of address' ) ], [ 'status', t( 'State of the system' ) ] ] }>
			{ ( tab ) => ( { packages: <Packages />, address: <Address />, status: <Status /> }[ tab ] ?? <Convert /> ) }
		</Tabs>
	);
}

type Converted = { pages: { id?: number; title: string; edit?: string }[]; converted: number; problems: Any[]; fonts: string[]; activity_id?: number };

function Convert() {
	const list = useRun< { entries: { id: number; title: string; type: string; status: string; builder: string; url: string }[] } >( 'import-list' );
	const [ images, setImages ] = useState( true );
	const [ trust, setTrust ] = useState( false );
	const [ result, setResult ] = useState< Converted >();
	const [ file, setFile ] = useState< { name: string; text: string } >();
	const convert = async ( input: object, test: boolean ) => {
		const answer: Converted | undefined = await act( 'import-run', { ...input, images, trust, dry_run: test } );
		if ( answer ) {
			setResult( answer );
			scrollTo( { top: 0 } );
		}
	};
	const buttons = ( input: object, title: string ) => (
		<>
			<Do aria-label={ t( 'See what would happen with "%s"', title ) } run={ () => convert( input, true ) }>{ t( 'Check first' ) }</Do>
			<Do className="button button-primary" aria-label={ t( 'Convert "%s"', title ) } run={ () => convert( input, false ) }>{ t( 'Convert' ) }</Do>
		</>
	);
	if ( result ) {
		const made = result.pages.filter( ( page ) => page.edit );
		return (
			<section className="wob-box">
				<h2>{ made.length ? t( 'Converted' ) : t( 'This is what would happen' ) }</h2>
				<p>{ t( '%s elements can be edited with Open Builder.', number( result.converted ) ) } { made.length > 0 && t( 'The result is a draft. The original page was not changed.' ) }</p>
				{ made.length > 0 && <p className="wob-line">{ made.map( ( page ) => <a key={ page.id } className="button button-primary" href={ page.edit }>{ t( 'Open "%s"', page.title ) }</a> ) }</p> }
				<Problems list={ result.problems } />
				{ result.fonts.length > 0 && <p>{ t( 'It uses these fonts: %s. Install them in Global design so it looks the same.', result.fonts.join( ', ' ) ) }</p> }
				<p className="wob-line">
					<button type="button" className="button" onClick={ () => setResult( undefined ) }>{ t( 'Back' ) }</button>
					{ result.activity_id && <Do run={ () => undo( result.activity_id!, () => setResult( undefined ) ) }>{ t( 'Undo the conversion' ) }</Do> }
				</p>
			</section>
		);
	}
	return (
		<>
			<p className="wob-lead">{ t( 'It makes a copy of the page as a draft and tells you one by one what could not be converted. The original is not touched.' ) }</p>
			<p><label><input type="checkbox" checked={ images } onChange={ ( event ) => setImages( event.target.checked ) } /> { t( 'Copy to the library the images that are on other sites' ) }</label></p>
			<h2>{ t( 'Pages of this site' ) }</h2>
			<Wait of={ list }>
				<Table head={ [ t( 'Title' ), t( 'Made with' ), '' ] } empty={ t( 'There are no pages made with Elementor or Divi.' ) }>
					{ ( list.value?.entries ?? [] ).map( ( entry ) => (
						<tr key={ entry.id }>
							<td><a href={ entry.url }><strong>{ entry.title }</strong></a><br /><small>{ entry.type }</small></td>
							<td>{ { elementor: 'Elementor', divi: 'Divi' }[ entry.builder ] ?? entry.builder }</td>
							<td className="wob-actions">{ buttons( { id: entry.id }, entry.title ) }</td>
						</tr>
					) ) }
				</Table>
			</Wait>
			<h2>{ t( 'From a file' ) }</h2>
			<p>{ t( 'A template exported from Elementor or from the library of Divi, with .json at the end.' ) }</p>
			<p><label><input type="checkbox" checked={ trust } onChange={ ( event ) => setTrust( event.target.checked ) } /> { t( 'I made this file' ) }</label><br /><small>{ t( 'It keeps its scripts. Do not check it if someone else gave it to you.' ) }</small></p>
			<p className="wob-line">
				<input type="file" accept=".json,application/json" aria-label={ t( 'File to convert' ) } onChange={ async ( event ) => { const chosen = event.target.files?.[ 0 ]; setFile( chosen && { name: chosen.name, text: await chosen.text() } ); } } />
				{ file && buttons( { data: file.text }, file.name ) }
			</p>
		</>
	);
}

type Package = { file: string; title: string; from: string; entries: { title: string; type: string; known: boolean }[]; media: number; classes: number; menus: number; home: boolean; hasDesign: boolean };

function Packages() {
	const [ made, setMade ] = useState< { size: number; entries: number; media: number; url: string } >();
	const [ mine, setMine ] = useState( false );
	const [ file, setFile ] = useState< File >();
	const [ about, setAbout ] = useState< Package >();
	const [ options, setOptions ] = useState( { publish: false, home: false, design: 'keep', trust: false } );
	const [ installed, setInstalled ] = useState< Any >();
	const upload = async () => {
		const body = new FormData();
		body.append( 'file', file! );
		await request( 'wob/v1/package', { method: 'POST', body } ).then( setAbout, fail );
	};
	const install = async () => {
		const answer = await act( 'package-install', { file: about!.file, ...options, home: options.publish && options.home } );
		if ( answer ) {
			setAbout( undefined );
			setFile( undefined );
			setInstalled( answer );
		}
	};
	const option = ( key: 'publish' | 'home' | 'trust', label: string, help: string ) => <p><label><input type="checkbox" checked={ options[ key ] } onChange={ ( event ) => setOptions( ( old ) => ( { ...old, [ key ]: event.target.checked } ) ) } /> { label }</label><br /><small>{ help }</small></p>;
	return (
		<div className="wob-columns">
			<section className="wob-box">
				<h2>{ t( 'Take this site to a file' ) }</h2>
				<p>{ t( 'Pages, templates, popups, components, global design, menus and images. It never has users, submissions or keys.' ) }</p>
				<p><label><input type="checkbox" checked={ mine } onChange={ ( event ) => setMine( event.target.checked ) } /> { t( 'Include the addresses that the forms send to' ) }</label><br /><small>{ t( 'Only if the file is for you.' ) }</small></p>
				<Do className="button button-primary" run={ async () => { const answer = await act( 'package-export', { private: mine } ); if ( answer ) { setMade( answer ); } } }>{ t( 'Create the file' ) }</Do>
				{ made && <p className="wob-good"><Icon name="circle-check" /> <a href={ made.url }>{ t( 'Download' ) }</a> { t( '(%1$s entries, %2$s images, %3$s MB)', number( made.entries ), number( made.media ), number( Math.round( made.size / 104858 ) / 10 ) ) } <br /><small>{ t( 'It is deleted from the server after one day.' ) }</small></p> }
			</section>
			<section className="wob-box">
				<h2>{ t( 'Bring a site or designs from a file' ) }</h2>
				{ installed ? (
					<>
						<p className="wob-good"><Icon name="circle-check" /> { t( 'Installed.' ) }</p>
						<ul>{ ( installed.pages ?? [] ).map( ( entry: Any ) => <li key={ entry.id }><a href={ `${ data.admin }admin.php?page=wob-editor&id=${ entry.id }` }>{ entry.title }</a></li> ) }</ul>
						{ installed.problems?.length > 0 && <Problems list={ installed.problems } /> }
						<p className="wob-line">
							<button type="button" className="button" onClick={ () => setInstalled( undefined ) }>{ t( 'Install another one' ) }</button>
							{ installed.activity_id && <Do run={ () => undo( installed.activity_id, () => setInstalled( undefined ) ) }>{ t( 'Undo the whole installation' ) }</Do> }
						</p>
					</>
				) : about ? (
					<>
						<h3>{ about.title }</h3>
						<p>{ t( 'It comes from %s.', about.from ) } { t( 'It has %1$s entries, %2$s images and %3$s menus.', number( about.entries.length ), number( about.media ), number( about.menus ) ) }</p>
						<details><summary>{ t( 'See what it has' ) }</summary><ul>{ about.entries.map( ( entry, i ) => <li key={ i }>{ entry.title }{ ! entry.known && ` · ${ t( 'this site does not have this type of content, so it will be skipped' ) }` }</li> ) }</ul></details>
						{ option( 'publish', t( 'Publish what was published' ), t( 'Otherwise everything arrives as a draft, so you can review it.' ) ) }
						{ options.publish && about.home && option( 'home', t( 'Use its home page as mine' ), t( 'You can change it later in the settings of WordPress.' ) ) }
						{ about.hasDesign && <p><label>{ t( 'Colors and fonts' ) } <select value={ options.design } onChange={ ( event ) => setOptions( ( old ) => ( { ...old, design: event.target.value } ) ) }><option value="keep">{ t( 'Keep mine' ) }</option><option value="replace">{ t( 'Use those of the file' ) }</option></select></label></p> }
						{ option( 'trust', t( 'I made this file' ), t( 'It keeps its scripts and where its forms send data. Do not check it if someone else gave it to you.' ) ) }
						<p className="wob-line"><Do className="button button-primary" run={ install }>{ t( 'Install' ) }</Do><button type="button" className="button" onClick={ () => setAbout( undefined ) }>{ t( 'Cancel' ) }</button></p>
					</>
				) : (
					<>
						<p>{ t( 'You will see what it has before installing it, and you can undo everything afterwards. Nothing that you already have is overwritten.' ) }</p>
						<p className="wob-line"><input type="file" accept=".zip,application/zip" aria-label={ t( 'File to install' ) } onChange={ ( event ) => setFile( event.target.files?.[ 0 ] ) } /><Do disabled={ ! file } run={ upload }>{ t( 'See what it has' ) }</Do></p>
					</>
				) }
			</section>
		</div>
	);
}

function Address() {
	const [ from, setFrom ] = useState( '' );
	const [ to, setTo ] = useState( data.home.replace( /\/$/, '' ) );
	const replace = async ( test: boolean ) => {
		let total = 0;
		for ( let more = true; more; ) {
			const answer = await act( 'url-replace', { from, to, dry_run: test } );
			if ( ! answer ) {
				return;
			}
			total += answer.changed.length;
			more = !! answer.more && ! test && answer.changed.length > 0;
			if ( test && answer.more ) {
				return tell( t( 'More than %s entries would change.', number( total ) ) );
			}
		}
		tell( test ? t( '%s entries would change.', number( total ) ) : t( '%s entries changed. You can undo it in the activity.', number( total ) ) );
	};
	return (
		<section className="wob-box is-narrow">
			<p>{ t( 'If your site moved to another domain, change the old address inside what you made with Open Builder: links, images and backgrounds.' ) }</p>
			<table className="form-table" role="presentation"><tbody>
				<Field label={ t( 'Old address' ) }>{ ( id ) => <input id={ id } type="url" className="regular-text" placeholder="https://" value={ from } onChange={ ( event ) => setFrom( event.target.value.trim() ) } /> }</Field>
				<Field label={ t( 'New address' ) }>{ ( id ) => <input id={ id } type="url" className="regular-text" value={ to } onChange={ ( event ) => setTo( event.target.value.trim() ) } /> }</Field>
			</tbody></table>
			<p className="wob-line"><Do disabled={ ! from || ! to } run={ () => replace( true ) }>{ t( 'Check first' ) }</Do><Do className="button button-primary" disabled={ ! from || ! to } run={ () => replace( false ) }>{ t( 'Replace' ) }</Do></p>
		</section>
	);
}

function Status() {
	const status = useRun< { plugin: string; checks: { label: string; value: string; good: boolean; help: string }[]; theme: string; plugins: string[]; ai: Any } >( 'system-status' );
	const text = status.value && [ `Open Builder ${ status.value.plugin }`, ...status.value.checks.map( ( one ) => `${ one.good ? '✓' : '✗' } ${ one.label }: ${ one.value }` ), `Theme: ${ status.value.theme }`, `Plugins: ${ status.value.plugins.join( ', ' ) }` ].join( '\n' );
	return (
		<Wait of={ status }>
			<Table head={ [ t( 'What' ), t( 'Value' ), t( 'State' ) ] } empty="">
				{ ( status.value?.checks ?? [] ).map( ( one ) => <tr key={ one.label }><td>{ one.label }</td><td>{ one.value }</td><td>{ one.good ? <span className="wob-good"><Icon name="circle-check" />{ t( 'Good' ) }</span> : <span className="wob-bad">{ one.help }</span> }</td></tr> ) }
			</Table>
			<p>{ t( 'Theme' ) }: { status.value?.theme }<br />{ t( 'Plugins' ) }: { status.value?.plugins.join( ', ' ) }</p>
			<p className="wob-line">
				<Do run={ async () => { await navigator.clipboard?.writeText( text ?? '' ); tell( t( 'Copied. It has no keys or personal data, so you can paste it when you ask for help.' ) ); } }>{ t( 'Copy to ask for help' ) }</Do>
				<Do run={ () => act( 'styles-rebuild', {}, t( 'Done. The styles are made again on the next visit.' ) ) }>{ t( 'Make the styles of the site again' ) }</Do>
			</p>
			<h2>{ t( 'If the site breaks because of a piece of code' ) }</h2>
			<p>{ t( 'Add this line to the file wp-config.php. It turns off all the advanced code without deleting it:' ) } <code>define( &apos;WOB_NO_CODE&apos;, true );</code></p>
		</Wait>
	);
}

/* Settings */

type Builder = { post_types: string[]; breakpoints: { tablet: number; mobile: number }; content_width: string; roles: Record< string, string >; submissions_days: number; code_enabled: boolean; delete_data: boolean };

export function SiteSettings() {
	const settings = useRun< { builder: Builder } >( 'settings-get' );
	return (
		<Tabs tabs={ [ [ 'general', t( 'General' ) ], [ 'email', t( 'Email services' ) ] ] }>
			{ ( tab ) => tab === 'email' ? <Services /> : <Wait of={ settings }>{ settings.value && <General start={ settings.value.builder } /> }</Wait> }
		</Tabs>
	);
}

function General( { start }: { start: Builder } ) {
	const [ value, setValue ] = useState( start );
	const [ saved, setSaved ] = useState( start );
	const put = ( change: Partial< Builder > ) => setValue( ( old ) => ( { ...old, ...change } ) );
	const dirty = JSON.stringify( value ) !== JSON.stringify( saved );
	useEffect( () => {
		const warn = ( event: BeforeUnloadEvent ) => dirty && event.preventDefault();
		addEventListener( 'beforeunload', warn );
		return () => removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );
	const save = async () => {
		const { post_types, breakpoints, content_width, roles, submissions_days, code_enabled, delete_data } = value;
		if ( code_enabled && ! saved.code_enabled && ! confirm( t( 'Turn on the advanced code? Whoever manages the site will be able to add PHP and JavaScript. A mistake there can break it.' ) ) ) {
			return;
		}
		if ( await act( 'settings-save', { builder: { post_types, breakpoints, content_width, roles, submissions_days, code_enabled, delete_data } }, t( 'Saved.' ) ) ) {
			setSaved( value );
			if ( code_enabled !== saved.code_enabled ) {
				location.reload();
			}
		}
	};
	const check = ( key: 'code_enabled' | 'delete_data', label: ReactNode ) => <label><input type="checkbox" checked={ value[ key ] } onChange={ ( event ) => put( { [ key ]: event.target.checked } ) } /> { label }</label>;
	return (
		<form onSubmit={ ( event ) => { event.preventDefault(); void save(); } }>
			<table className="form-table" role="presentation"><tbody>
				<tr>
					<th scope="row">{ t( 'Where you use it' ) }</th>
					<td><fieldset><legend className="screen-reader-text">{ t( 'Where you use it' ) }</legend>{ data.types.map( ( type ) => <p key={ type.value }><label><input type="checkbox" checked={ value.post_types.includes( type.value ) } onChange={ ( event ) => put( { post_types: event.target.checked ? [ ...value.post_types, type.value ] : value.post_types.filter( ( one ) => one !== type.value ) } ) } /> { type.label }</label></p> ) }</fieldset></td>
				</tr>
				<tr>
					<th scope="row">{ t( 'What each role can do' ) }</th>
					<td>
						{ data.roles.map( ( role ) => <p key={ role.value }><label>{ role.label } <select value={ value.roles[ role.value ] ?? 'none' } onChange={ ( event ) => put( { roles: { ...value.roles, [ role.value ]: event.target.value } } ) }><option value="full">{ t( 'Everything: content and design' ) }</option><option value="content">{ t( 'Only content: texts, images and links' ) }</option><option value="none">{ t( 'It cannot use the editor' ) }</option></select></label></p> ) }
						<p className="description">{ t( 'Administrators can always do everything. Each role still edits only what WordPress allows it to.' ) }</p>
					</td>
				</tr>
				<Field label={ t( 'Width of the content' ) } help={ t( 'For the new sections. For example 1200px.' ) }>{ ( id ) => <input id={ id } type="text" value={ value.content_width } onChange={ ( event ) => put( { content_width: event.target.value } ) } /> }</Field>
				<Field label={ t( 'Tablet: up to' ) } help={ t( 'In pixels. A change applies to the whole site.' ) }>{ ( id ) => <input id={ id } type="number" min={ 600 } max={ 1600 } value={ value.breakpoints.tablet } onChange={ ( event ) => put( { breakpoints: { ...value.breakpoints, tablet: Number( event.target.value ) } } ) } /> }</Field>
				<Field label={ t( 'Phone: up to' ) }>{ ( id ) => <input id={ id } type="number" min={ 300 } max={ 1000 } value={ value.breakpoints.mobile } onChange={ ( event ) => put( { breakpoints: { ...value.breakpoints, mobile: Number( event.target.value ) } } ) } /> }</Field>
				<Field label={ t( 'Days that the submissions are kept' ) } help={ t( 'Afterwards they are deleted on their own. Zero keeps them until you delete them.' ) }>{ ( id ) => <input id={ id } type="number" min={ 0 } max={ 3650 } value={ value.submissions_days } onChange={ ( event ) => put( { submissions_days: Number( event.target.value ) } ) } /> }</Field>
				<tr>
					<th scope="row">{ t( 'Advanced code' ) }</th>
					<td>{ check( 'code_enabled', t( 'Let administrators add PHP, JavaScript, CSS and HTML, and edit files of themes and plugins' ) ) }<p className="description">{ t( 'It is off because almost nobody needs it. An AI can only propose code: it always waits for your approval.' ) }</p></td>
				</tr>
				<tr>
					<th scope="row">{ t( 'If you delete the plugin' ) }</th>
					<td>{ check( 'delete_data', t( 'Also delete the templates, popups, components, global design, submissions and settings' ) ) }<p className="description">{ t( 'Your pages always stay, with their texts, images and links.' ) }</p></td>
				</tr>
			</tbody></table>
			<p className="submit"><button type="submit" className="button button-primary" disabled={ ! dirty }>{ t( 'Save changes' ) }</button></p>
		</form>
	);
}

function Services() {
	const list = useRun< { integrations: { id: string; label: string; fields: Record< string, string >; ready: boolean }[] } >( 'integration-list' );
	const [ values, setValues ] = useState< Record< string, Record< string, string > > >( {} );
	const save = async ( id: string, input: Record< string, string >, done: string ) => {
		const answer = await act( 'integration-save', { id, values: input }, done );
		if ( answer ) {
			list.setValue( answer );
			setValues( ( old ) => ( { ...old, [ id ]: {} } ) );
		}
	};
	return (
		<>
			<p className="wob-lead">{ t( 'Connect the service where you keep your contacts. Then, in each form, choose to which list it adds them. The keys are kept on your site and are not shown again.' ) }</p>
			<Wait of={ list }>
				<div className="wob-columns">
					{ list.value?.integrations.map( ( one ) => (
						<section key={ one.id } className="wob-box">
							<h2>{ one.label }</h2>
							{ one.ready ? (
								<p className="wob-line"><span className="wob-good"><Icon name="circle-check" />{ t( 'Connected' ) }</span><Do className="button-link button-link-delete" run={ () => save( one.id, {}, t( 'The key was deleted.' ) ) }>{ t( 'Disconnect' ) }</Do></p>
							) : (
								<form onSubmit={ ( event ) => event.preventDefault() }>
									{ Object.entries( one.fields ).map( ( [ key, label ] ) => <p key={ key }><label>{ label }<br /><input type={ key === 'url' ? 'url' : 'password' } autoComplete="off" className="regular-text" value={ values[ one.id ]?.[ key ] ?? '' } onChange={ ( event ) => setValues( ( old ) => ( { ...old, [ one.id ]: { ...old[ one.id ], [ key ]: event.target.value } } ) ) } /></label></p> ) }
									<Do type="submit" disabled={ Object.keys( one.fields ).some( ( key ) => ! values[ one.id ]?.[ key ]?.trim() ) } run={ () => save( one.id, values[ one.id ], t( 'Connected.' ) ) }>{ t( 'Connect' ) }</Do>
								</form>
							) }
						</section>
					) ) }
				</div>
			</Wait>
		</>
	);
}

/* Advanced code */

type Snippet = { id: number; title: string; kind: string; place: string; include: string[]; code: string; active: boolean; error: string };

export function AdvancedCode() {
	return (
		<>
			<div className="notice notice-warning inline"><p>{ t( 'What you write here runs on your site. Make a backup first, and do not paste code that you do not understand.' ) }</p></div>
			<Tabs tabs={ [ [ 'snippets', t( 'Pieces of code' ) ], ...( data.canFiles ? [ [ 'files', t( 'Files of themes and plugins' ) ] as [ string, string ] ] : [] ) ] }>
				{ ( tab ) => ( tab === 'files' ? <FileEditor /> : <Snippets /> ) }
			</Tabs>
		</>
	);
}

/** A text box for code: the Tab key writes a tab, and Escape gives the key back so nobody gets trapped. */
function CodeBox( { value, onChange, id }: { value: string; onChange: ( value: string ) => void; id: string } ) {
	const [ free, setFree ] = useState( false );
	return (
		<textarea
			id={ id }
			className="large-text code wob-code"
			rows={ 18 }
			spellCheck={ false }
			value={ value }
			onChange={ ( event ) => onChange( event.target.value ) }
			onBlur={ () => setFree( false ) }
			onKeyDown={ ( event ) => {
				if ( event.key === 'Escape' ) {
					setFree( true );
				} else if ( event.key === 'Tab' && ! event.shiftKey && ! free ) {
					event.preventDefault();
					document.execCommand( 'insertText', false, '\t' );
				}
			} }
		/>
	);
}

function Snippets() {
	const list = useRun< { snippets: Snippet[] } >( 'snippet-list' );
	const [ open, setOpen ] = useState< Omit< Snippet, 'id' | 'error' > & { id?: number } >();
	const places: Record< string, string > = { everywhere: t( 'The site and the dashboard' ), site: t( 'Only the site' ), admin: t( 'Only the dashboard' ), footer: t( 'At the end of the page' ), head: t( 'In the head of the page' ), body: t( 'At the beginning of the page' ) };
	const put = ( change: Partial< Snippet > ) => setOpen( ( old ) => old && { ...old, ...change } );
	const save = async () => {
		const { id, title, kind, place, include, code, active } = open!;
		if ( await act( 'snippet-save', { ...( id ? { id } : {} ), title: title.trim() || t( 'Code' ), kind, place, include: include.length ? include : [ 'all' ], code, active }, t( 'Saved.' ) ) ) {
			setOpen( undefined );
			await list.reload();
		}
	};
	if ( open ) {
		return (
			<form className="wob-box" onSubmit={ ( event ) => event.preventDefault() }>
				<table className="form-table" role="presentation"><tbody>
					<Field label={ t( 'Name' ) }>{ ( id ) => <input id={ id } type="text" className="regular-text" value={ open.title } onChange={ ( event ) => put( { title: event.target.value } ) } /> }</Field>
					<Field label={ t( 'Type' ) }>{ ( id ) => <select id={ id } value={ open.kind } onChange={ ( event ) => put( { kind: event.target.value, place: data.places[ event.target.value ][ 0 ] } ) }>{ Object.keys( data.places ).map( ( kind ) => <option key={ kind } value={ kind }>{ { php: 'PHP', js: 'JavaScript', css: 'CSS', html: 'HTML' }[ kind ] }</option> ) }</select> }</Field>
					<Field label={ t( 'Where it goes' ) }>{ ( id ) => <select id={ id } value={ open.place } onChange={ ( event ) => put( { place: event.target.value } ) }>{ data.places[ open.kind ].map( ( place ) => <option key={ place } value={ place }>{ places[ place ] }</option> ) }</select> }</Field>
					{ open.kind !== 'php' && <Field label={ t( 'On which pages' ) } help={ t( 'One per line: all, front_page, singular:page, post:12, archive, 404…' ) }>{ ( id ) => <textarea id={ id } rows={ 2 } className="regular-text code" value={ open.include.join( '\n' ) } onChange={ ( event ) => put( { include: event.target.value.split( '\n' ).map( ( line ) => line.trim() ) } ) } onBlur={ () => put( { include: open.include.filter( Boolean ) } ) } /> }</Field> }
					<Field label={ t( 'Code' ) } help={ open.kind === 'php' ? t( 'Without the opening <?php. If it breaks the site, it turns off on its own.' ) : t( 'Tab writes a tab. Press Escape first to leave the box with Tab.' ) }>{ ( id ) => <CodeBox id={ id } value={ open.code } onChange={ ( code ) => put( { code } ) } /> }</Field>
					<Field label={ t( 'Active' ) }>{ ( id ) => <input id={ id } type="checkbox" checked={ open.active } onChange={ ( event ) => put( { active: event.target.checked } ) } /> }</Field>
				</tbody></table>
				<p className="wob-line"><Do className="button button-primary" run={ save }>{ t( 'Save' ) }</Do><button type="button" className="button" onClick={ () => setOpen( undefined ) }>{ t( 'Cancel' ) }</button></p>
			</form>
		);
	}
	return (
		<Wait of={ list }>
			<p><button type="button" className="button button-primary" onClick={ () => setOpen( { title: '', kind: 'js', place: 'footer', include: [ 'all' ], code: '', active: true } ) }>{ t( 'Add code' ) }</button></p>
			<Table head={ [ t( 'Name' ), t( 'Type' ), t( 'Where it goes' ), t( 'State' ), '' ] } empty={ t( 'There is no code.' ) }>
				{ ( list.value?.snippets ?? [] ).map( ( one ) => (
					<tr key={ one.id }>
						<td><button type="button" className="button-link" onClick={ () => setOpen( one ) }><strong>{ one.title }</strong></button></td>
						<td>{ one.kind.toUpperCase() }</td>
						<td>{ places[ one.place ] }</td>
						<td>{ one.error ? <span className="wob-bad">{ t( 'It was turned off because it failed: %s', one.error ) }</span> : one.active ? t( 'Active' ) : t( 'Off' ) }</td>
						<td className="wob-actions">
							<Do className="button-link" run={ async () => { if ( await act( 'snippet-save', { id: one.id, active: ! one.active } ) ) { await list.reload(); } } }>{ one.active ? t( 'Turn off' ) : t( 'Turn on' ) }</Do>
							<Do className="button-link button-link-delete" run={ async () => { if ( confirm( t( 'Delete "%s"?', one.title ) ) && await act( 'snippet-delete', { id: one.id }, t( 'Deleted.' ) ) ) { await list.reload(); } } }>{ t( 'Delete' ) }</Do>
						</td>
					</tr>
				) ) }
			</Table>
		</Wait>
	);
}

function FileEditor() {
	const folders = useRun< { active: string; folders: string[] } >( 'file-list' );
	const [ folder, setFolder ] = useState( '' );
	const now = folder || folders.value?.active || '';
	const files = useRun< { files: string[] } >( 'file-list', { folder: now }, !! now );
	const [ open, setOpen ] = useState< { file: string; code: string; before: string } >();
	const read = async ( file: string ) => {
		if ( open && open.code !== open.before && ! confirm( t( 'Leave without saving the changes of this file?' ) ) ) {
			return;
		}
		const answer = await act( 'file-read', { file } );
		if ( answer ) {
			setOpen( { file, code: answer.code, before: answer.code } );
		}
	};
	return (
		<Wait of={ folders }>
			<p>{ t( 'An update of the theme or plugin erases what you change here. For something lasting, use a child theme or a piece of code.' ) }</p>
			<p><label>{ t( 'Theme or plugin' ) } <select value={ now } onChange={ ( event ) => setFolder( event.target.value ) }>{ folders.value?.folders.map( ( one ) => <option key={ one }>{ one }</option> ) }</select></label></p>
			<div className="wob-files">
				<ul aria-label={ t( 'Files' ) }>{ files.value?.files.map( ( file ) => <li key={ file }><button type="button" className="button-link" aria-current={ open?.file === file } onClick={ () => void read( file ) }>{ file.slice( now.length + 1 ) }</button></li> ) }</ul>
				{ open ? (
					<div>
						<label htmlFor="wob-file"><strong>{ open.file }</strong></label>
						<CodeBox id="wob-file" value={ open.code } onChange={ ( code ) => setOpen( { ...open, code } ) } />
						<p><Do className="button button-primary" disabled={ open.code === open.before } run={ async () => { if ( await act( 'file-write', { file: open.file, code: open.code }, t( 'Saved. If it had broken the site, WordPress would have gone back.' ) ) ) { setOpen( { ...open, before: open.code } ); } } }>{ t( 'Save the file' ) }</Do></p>
					</div>
				) : <p className="wob-empty">{ t( 'Choose a file.' ) }</p> }
			</div>
			<p><a href={ screen( 'wob-ai', 'activity' ) }>{ t( 'Undo a change' ) }</a></p>
		</Wait>
	);
}
