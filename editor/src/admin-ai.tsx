// Connections, approvals and activity of the assistants.
import { useState } from 'react';
import { act, type Any, Copy, data, date, Do, Field, screen, Table, Tabs, tell, undo, useRun, Wait } from './admin-kit';
import { t } from './i18n';
import { Icon } from './ui';

type Connection = { id: number; name: string; user: string; kind: string; level: string; status: string; created: string; expires: string | null; last_used: string | null; cautious: boolean };
type Approval = { id: number; operation: string; label: string; summary: string; reason: string; status: string; created: string; expires: string; connection: string; level: string; input: Record< string, unknown >; decided_by: string; result: { error?: string } | null };

const LEVELS = (): Record< string, [ string, string ] > => ( {
	read: [ t( 'Only read' ), t( 'It looks at the site and answers questions. It cannot change anything.' ) ],
	draft: [ t( 'Drafts' ), t( 'It prepares pages and changes that nobody sees until you publish them.' ) ],
	publish: [ t( 'Publish' ), t( 'It also changes what visitors see: pages, templates, menus, colors and products.' ) ],
	admin: [ t( 'Manage' ), t( 'It can also ask for changes in settings, users, plugins and themes. Each one waits for your approval.' ) ],
} );

export function Assistants() {
	return (
		<Tabs tabs={ [ [ 'connections', t( 'Connections' ) ], ...( data.canManage ? [ [ 'approvals', t( 'Approvals' ) ], [ 'activity', t( 'Activity' ) ], [ 'others', t( 'Other plugins' ) ] ] as [ string, string ][] : [] ) ] }>
			{ ( tab ) => ( { approvals: <Approvals />, activity: <Activity />, others: <Others /> }[ tab ] ?? <Connections /> ) }
		</Tabs>
	);
}

/* Connections */

function Connections() {
	const [ on, setOn ] = useState( data.aiOn && data.aiReady );
	const list = useRun< { connections: Connection[]; paused?: boolean; destinations?: string[] } >( 'connection-list' );
	const alive = list.value?.connections.filter( ( one ) => one.status !== 'revoked' ) ?? [];
	const change = async ( one: Connection, status: string, done: string ) => {
		if ( await act( 'connection-update', { id: one.id, status }, done ) ) {
			await list.reload();
		}
	};
	if ( ! on ) {
		return (
			<section className="wob-box is-narrow">
				<h2>{ t( 'Make your site with Claude or ChatGPT' ) }</h2>
				<p>{ t( 'Ask for a page, a change or a menu in your own words, and see it on your site. You use your own account of Claude or ChatGPT: this plugin does not charge you or send data to anyone.' ) }</p>
				<ul className="wob-points">
					<li><Icon name="shield-check" />{ t( 'You choose what each connection can do, from only reading to managing.' ) }</li>
					<li><Icon name="hand" />{ t( 'What is delicate always waits for your approval here.' ) }</li>
					<li><Icon name="undo-2" />{ t( 'Every change is written down and can be undone.' ) }</li>
				</ul>
				{ data.canManage ? (
					<>
						<Do className="button button-primary button-hero" run={ async () => { if ( await act( 'ai-setup', { on: true }, t( 'Done. Now connect your assistant.' ) ) ) { setOn( true ); await list.reload(); } } }>{ t( 'Turn on' ) }</Do>
						{ ! data.aiReady && <p className="description">{ t( 'It installs MCP Adapter, the official free plugin of WordPress for this, from WordPress.org.' ) }</p> }
					</>
				) : <p>{ t( 'An administrator has to turn it on first.' ) }</p> }
			</section>
		);
	}
	return (
		<>
			{ list.value?.paused && <div className="notice notice-warning inline"><p>{ t( 'Every AI is paused.' ) } <Do run={ async () => { if ( await act( 'ai-pause', { paused: false }, t( 'They can work again.' ) ) ) { await list.reload(); } } }>{ t( 'Let them work again' ) }</Do></p></div> }
			<Connect />
			<h2>{ t( 'Your connections' ) }</h2>
			<Wait of={ list }>
				<Table head={ [ t( 'Name' ), t( 'What it can do' ), t( 'State' ), t( 'Last use' ), '' ] } empty={ t( 'Nobody has connected yet.' ) }>
					{ alive.map( ( one ) => (
						<tr key={ one.id }>
							<td><strong>{ one.name }</strong><br /><small>{ one.user }</small></td>
							<td>{ LEVELS()[ one.level ]?.[ 0 ] ?? one.level }</td>
							<td>
								{ { active: t( 'Active' ), paused: t( 'Paused' ), expired: t( 'Expired' ) }[ one.status ] ?? one.status }
								{ one.status !== 'expired' && one.expires && <><br /><small>{ t( 'Until %s', date( one.expires ) ) }</small></> }
								{ one.cautious && <><br /><small>{ t( 'It read text of strangers: for a while, what it publishes needs approval' ) }</small></> }
							</td>
							<td>{ date( one.last_used ) }</td>
							<td className="wob-actions">
								{ one.status === 'active' && <Do className="button-link" run={ () => change( one, 'paused', t( 'Paused.' ) ) }>{ t( 'Pause' ) }</Do> }
								{ one.status === 'paused' && <Do className="button-link" run={ () => change( one, 'active', t( 'It can work again.' ) ) }>{ t( 'Resume' ) }</Do> }
								<Do className="button-link button-link-delete" run={ async () => { if ( confirm( t( 'Disconnect "%s"? To use it again you will have to connect it again.', one.name ) ) ) { await change( one, 'revoked', t( 'Disconnected.' ) ); } } }>{ t( 'Disconnect' ) }</Do>
							</td>
						</tr>
					) ) }
				</Table>
				{ data.canManage && list.value?.destinations && list.value.destinations.length > 0 && (
					<>
						<h2>{ t( 'Where an AI can send data without asking' ) }</h2>
						<ul className="wob-tags">
							{ list.value.destinations.map( ( one ) => <li key={ one }>{ one } <Do className="button-link button-link-delete" aria-label={ t( 'Remove %s', one ) } run={ async () => { if ( await act( 'destination-remove', { destination: one }, t( 'From now on it will ask again.' ) ) ) { await list.reload(); } } }>{ t( 'Remove' ) }</Do></li> ) }
						</ul>
					</>
				) }
				{ data.canManage && (
					<p className="wob-line">
						{ ! list.value?.paused && alive.length > 0 && <Do run={ async () => { if ( await act( 'ai-pause', { paused: true }, t( 'Every AI is paused.' ) ) ) { await list.reload(); } } }>{ t( 'Pause every AI now' ) }</Do> }
						<Do run={ async () => { if ( confirm( t( 'Turn off the control by AI? The connections are kept, but none will work.' ) ) && await act( 'ai-setup', { on: false }, t( 'It is off.' ) ) ) { setOn( false ); } } }>{ t( 'Turn off' ) }</Do>
					</p>
				) }
			</Wait>
		</>
	);
}

const APPS = (): Record< string, [ string, string[], string? ] > => ( {
	claude: [ 'Claude', [ t( 'In Claude, open Settings and then Connectors.' ), t( 'Choose "Add custom connector" and paste this address.' ), t( 'Press Connect. You will come back here to choose what it can do.' ) ] ],
	chatgpt: [ 'ChatGPT', [ t( 'In ChatGPT, open Settings, Apps and connectors, and turn on the developer mode in the advanced options.' ), t( 'Create a connector, paste this address and choose OAuth.' ), t( 'Press Connect. You will come back here to choose what it can do.' ) ] ],
	code: [ 'Claude Code', [ t( 'Run this in your terminal, and then write /mcp to connect.' ) ], `claude mcp add --transport http ${ location.hostname.replace( /\W/g, '-' ) } ${ data.aiUrl }` ],
	codex: [ 'Codex', [ t( 'Run these two lines in your terminal.' ) ], `codex mcp add ${ location.hostname.replace( /\W/g, '-' ) } --url ${ data.aiUrl } && codex mcp login ${ location.hostname.replace( /\W/g, '-' ) }` ],
	cursor: [ 'Cursor', [ t( 'Add this to the file mcp.json of Cursor.' ) ], JSON.stringify( { mcpServers: { [ location.hostname ]: { url: data.aiUrl } } } ) ],
} );

function Connect() {
	const [ app, setApp ] = useState( 'claude' );
	const check = useRun< { local: boolean; checks: { id: string; ok: boolean; text: string; fix: string }[] } >( 'ai-check', {}, data.canManage );
	const [ , steps, command ] = APPS()[ app ];
	const bad = check.value?.checks.filter( ( one ) => ! one.ok ) ?? [];
	return (
		<section className="wob-box">
			<h2>{ t( 'Connect an assistant' ) }</h2>
			<div className="wob-line" role="group" aria-label={ t( 'Which one do you use?' ) }>
				{ Object.entries( APPS() ).map( ( [ id, [ label ] ] ) => <button key={ id } type="button" className={ `button${ id === app ? ' button-primary' : '' }` } aria-pressed={ id === app } onClick={ () => setApp( id ) }>{ label }</button> ) }
			</div>
			<ol>{ steps.map( ( step ) => <li key={ step }>{ step }</li> ) }</ol>
			<Copy key={ app } text={ command ?? data.aiUrl } label={ command ? t( 'What to copy' ) : t( 'Address of your site for the AI' ) } />
			{ check.error && <p className="wob-bad">{ check.error }</p> }
			{ data.canManage && ! check.value && ! check.error && <p role="status">{ t( 'Checking that your hosting allows it…' ) }</p> }
			{ check.value && ! bad.length && <p className="wob-good"><Icon name="circle-check" />{ t( 'Your hosting is ready.' ) }</p> }
			{ bad.map( ( one ) => <div key={ one.id } className="notice notice-warning inline"><p>{ one.fix }</p></div> ) }
			{ bad.length > 0 && <Do run={ check.reload }>{ t( 'Check again' ) }</Do> }
			<details>
				<summary>{ t( 'My tool cannot connect with a button' ) }</summary>
				<Password />
			</details>
		</section>
	);
}

function Password() {
	const [ name, setName ] = useState( '' );
	const [ level, setLevel ] = useState( '' );
	const [ days, setDays ] = useState( '90' );
	const [ made, setMade ] = useState< { user: string; password: string; url: string } >();
	if ( made ) {
		return (
			<>
				<p>{ t( 'Copy it now: it will not be shown again. It only works for the address of the AI, not to enter WordPress.' ) }</p>
				<Copy text={ made.url } label={ t( 'Address' ) } />
				<Copy text={ made.user } label={ t( 'User' ) } />
				<Copy text={ made.password } label={ t( 'Password' ) } />
				<button type="button" className="button" onClick={ () => setMade( undefined ) }>{ t( 'I have copied it' ) }</button>
			</>
		);
	}
	return (
		<>
			<p>{ t( 'Create a password only for that tool.' ) }</p>
			<table className="form-table" role="presentation"><tbody>
				<Field label={ t( 'Name of the tool' ) }>{ ( id ) => <input id={ id } type="text" className="regular-text" maxLength={ 80 } value={ name } onChange={ ( event ) => setName( event.target.value ) } /> }</Field>
				<Field label={ t( 'What it can do' ) } help={ LEVELS()[ level ]?.[ 1 ] }>{ ( id ) => <select id={ id } value={ level } onChange={ ( event ) => setLevel( event.target.value ) }><option value="">{ t( 'Choose…' ) }</option>{ data.levels.map( ( one ) => <option key={ one } value={ one }>{ LEVELS()[ one ][ 0 ] }</option> ) }</select> }</Field>
				<Field label={ t( 'For how long' ) }>{ ( id ) => <select id={ id } value={ days } onChange={ ( event ) => setDays( event.target.value ) }><option value="30">{ t( '30 days' ) }</option><option value="90">{ t( '90 days' ) }</option><option value="365">{ t( 'One year' ) }</option><option value="0">{ t( 'Until I disconnect it' ) }</option></select> }</Field>
			</tbody></table>
			<Do disabled={ ! name.trim() || ! level } run={ async () => { const answer = await act( 'password-create', { name: name.trim(), level, days: Number( days ) } ); if ( answer ) { setMade( answer ); } } }>{ t( 'Create the password' ) }</Do>
		</>
	);
}

/* Approvals */

const REASONS = (): Record< string, string > => ( {
	sensitive: t( 'It is a delicate action, so it always needs a person.' ),
	new_destination: t( 'It would send data to an address that you have not used before.' ),
	cautious: t( 'The AI has just read text written by strangers, which could try to deceive it.' ),
} );

/** Exactly what was asked, without hiding anything. */
function Asked( { input }: { input: Record< string, unknown > } ) {
	return (
		<dl className="wob-asked">
			{ Object.entries( input ).map( ( [ key, value ] ) => (
				<div key={ key }>
					<dt><code>{ key }</code></dt>
					<dd><pre>{ typeof value === 'string' ? value : JSON.stringify( value, null, 2 ) }</pre></dd>
				</div>
			) ) }
		</dl>
	);
}

function Approvals() {
	const list = useRun< { approvals: Approval[] } >( 'approval-list' );
	const decide = async ( one: Approval, approve: boolean ) => {
		const answer: Any = await act( 'approval-decide', { id: one.id, approve } );
		if ( answer ) {
			tell( answer.status === 'failed' ? t( 'Approved, but it could not be done: %s', answer.result?.error ?? '' ) : approve ? t( 'Done. The AI will see the result.' ) : t( 'Rejected. Nothing changed.' ) );
			await list.reload();
		}
	};
	const waiting = list.value?.approvals.filter( ( one ) => one.status === 'pending' ) ?? [];
	const past = list.value?.approvals.filter( ( one ) => one.status !== 'pending' ) ?? [];
	const states: Record< string, string > = { done: t( 'Approved and done' ), failed: t( 'Approved, but it failed' ), approved: t( 'Approved' ), rejected: t( 'Rejected' ), expired: t( 'Expired' ) };
	return (
		<Wait of={ list }>
			{ ! waiting.length && <p className="wob-empty">{ t( 'Nothing is waiting for you.' ) }</p> }
			{ waiting.map( ( one ) => (
				<article key={ one.id } className="wob-box wob-approval">
					<h2>{ one.summary || one.label }</h2>
					<p>{ t( '"%s" asked for it on %s.', one.connection, date( one.created ) ) } { REASONS()[ one.reason ] }</p>
					<details open={ Object.keys( one.input ).length <= 4 }>
						<summary>{ t( 'See exactly what it will do' ) }</summary>
						<Asked input={ one.input } />
					</details>
					<p className="wob-line">
						<Do className="button button-primary" run={ () => decide( one, true ) }>{ t( 'Approve' ) }</Do>
						<Do run={ () => decide( one, false ) }>{ t( 'Reject' ) }</Do>
						<small>{ t( 'If you did not ask for this, reject it. It expires on %s.', date( one.expires ) ) }</small>
					</p>
				</article>
			) ) }
			{ past.length > 0 && (
				<>
					<h2>{ t( 'Decided' ) }</h2>
					<Table head={ [ t( 'What' ), t( 'Who asked' ), t( 'Decision' ), t( 'Date' ) ] } empty="">
						{ past.map( ( one ) => <tr key={ one.id }><td>{ one.summary || one.label }{ one.result?.error && <><br /><small>{ one.result.error }</small></> }</td><td>{ one.connection }</td><td>{ states[ one.status ] ?? one.status }{ one.decided_by && <><br /><small>{ one.decided_by }</small></> }</td><td>{ date( one.created ) }</td></tr> ) }
					</Table>
				</>
			) }
		</Wait>
	);
}

/* Activity */

type Row = { id: number; created: string; operation: string; status: string; summary: string; undone: string | null; can_undo: boolean; user: string; connection: string };

function Activity() {
	const [ connection, setConnection ] = useState( 0 );
	const [ page, setPage ] = useState( 1 );
	const list = useRun< { activity: Row[] } >( 'activity-list', { connection, page } );
	const connections = useRun< { connections: Connection[] } >( 'connection-list' );
	const rows = list.value?.activity ?? [];
	return (
		<>
			<p className="wob-lead">{ t( 'Everything that people and assistants did with Open Builder.' ) }</p>
			<p className="wob-line">
				<label>{ t( 'Show' ) } <select value={ connection } onChange={ ( event ) => ( setConnection( Number( event.target.value ) ), setPage( 1 ) ) }><option value={ 0 }>{ t( 'Everything' ) }</option>{ connections.value?.connections.map( ( one ) => <option key={ one.id } value={ one.id }>{ one.name } · { one.user }</option> ) }</select></label>
			</p>
			<Wait of={ list }>
				<Table head={ [ t( 'What' ), t( 'Who' ), t( 'Date' ), '' ] } empty={ t( 'There is nothing here yet.' ) }>
					{ rows.map( ( row ) => (
						<tr key={ row.id }>
							<td>{ row.status === 'failed' && <strong className="wob-bad">{ t( 'It failed' ) }: </strong> }{ row.summary || row.operation }</td>
							<td>{ row.connection ? <><strong>{ row.connection }</strong><br /><small>{ t( 'connected by %s', row.user ) }</small></> : row.user }</td>
							<td>{ date( row.created ) }</td>
							<td className="wob-actions">{ row.undone ? t( 'Undone' ) : row.can_undo && <Do className="button-link" aria-label={ t( 'Undo: %s', row.summary ) } run={ () => undo( row.id, () => void list.reload() ) }>{ t( 'Undo' ) }</Do> }</td>
						</tr>
					) ) }
				</Table>
				<Pages page={ page } more={ rows.length === 50 } onChange={ setPage } />
			</Wait>
		</>
	);
}

export function Pages( { page, more, onChange }: { page: number; more: boolean; onChange: ( page: number ) => void } ) {
	return page > 1 || more ? (
		<p className="wob-line">
			<button type="button" className="button" disabled={ page < 2 } onClick={ () => onChange( page - 1 ) }>{ t( 'Newer' ) }</button>
			<button type="button" className="button" disabled={ ! more } onClick={ () => onChange( page + 1 ) }>{ t( 'Older' ) }</button>
		</p>
	) : null;
}

/* Abilities of other plugins */

function Others() {
	const list = useRun< { capabilities: { name: string; label: string; description: string; readonly: boolean; enabled: boolean }[] } >( 'capability-list' );
	const all = list.value?.capabilities ?? [];
	const toggle = async ( name: string, enabled: boolean ) => {
		const answer = await act( 'capability-enable', { names: all.filter( ( one ) => ( one.name === name ? enabled : one.enabled ) ).map( ( one ) => one.name ) }, t( 'Saved.' ) );
		if ( answer ) {
			list.setValue( answer );
		}
	};
	return (
		<>
			<p className="wob-lead">{ t( 'Other plugins can also offer actions for an AI. They are all off: turn on only the ones that you need. Those that change something always wait for your approval.' ) } <a href={ screen( 'wob-ai', 'approvals' ) }>{ t( 'Approvals' ) }</a></p>
			<Wait of={ list }>
				<Table head={ [ t( 'Allow' ), t( 'What it does' ), t( 'Type' ) ] } empty={ t( 'No other plugin offers any.' ) }>
					{ all.map( ( one ) => (
						<tr key={ one.name }>
							<td><input type="checkbox" checked={ one.enabled } aria-label={ one.label } onChange={ ( event ) => void toggle( one.name, event.target.checked ) } /></td>
							<td><strong>{ one.label }</strong> <code>{ one.name }</code><br />{ one.description }</td>
							<td>{ one.readonly ? t( 'It only reads' ) : t( 'It can change things' ) }</td>
						</tr>
					) ) }
				</Table>
			</Wait>
		</>
	);
}
