// Names, devices, movement, conditions, interactions and code of an element.
import { type ReactNode } from 'react';
import { t } from './i18n';
import { data, name, setAttrs, use } from './store';
import { index } from './tree';
import type { Attrs, Device, Node } from './types';
import { Icon, IconButton, Row, Section, Select, TextInput, Toggle } from './ui';
import { Terms } from './controls';

const DEVICES = (): [ Device, string, string ][] => [ [ 'base', t( 'Computer' ), 'monitor' ], [ 'tablet', t( 'Tablet' ), 'tablet' ], [ 'mobile', t( 'Phone' ), 'smartphone' ] ];

const without = ( object: Attrs ) => {
	const left = Object.fromEntries( Object.entries( object ).filter( ( [ , value ] ) => value !== '' && value !== undefined && value !== false && value !== 0 ) );
	return Object.keys( left ).length ? left : undefined;
};

/** A list where each row has several fields. */
function List< T extends Attrs >( { items, onChange, empty, add, children }: { items: T[]; onChange: ( items: T[] | undefined ) => void; empty: T; add: string; children: ( item: T, put: ( change: Partial< T > ) => void ) => ReactNode } ) {
	return (
		<>
			{ items.map( ( item, i ) => (
				<div className="wob-card" key={ i }>
					<IconButton icon="x" label={ t( 'Remove' ) } onClick={ () => onChange( items.length > 1 ? items.toSpliced( i, 1 ) : undefined ) } />
					{ children( item, ( change ) => onChange( items.map( ( old, at ) => ( at === i ? { ...old, ...change } : old ) ) ) ) }
				</div>
			) ) }
			<button type="button" className="wob-button" onClick={ () => onChange( [ ...items, empty ] ) }><Icon name="plus" /> { add }</button>
		</>
	);
}

const CONDITIONS = (): Record< string, string > => ( {
	logged_in: t( 'The visitor is signed in' ),
	role: t( 'The visitor has the role' ),
	date_from: t( 'From the date' ),
	date_to: t( 'Until the date' ),
	weekday: t( 'Days of the week' ),
	post_type: t( 'The type of content is' ),
	has_term: t( 'The entry has the category or tag' ),
	has_image: t( 'The entry has a featured image' ),
	front_page: t( 'It is the home page' ),
	url_param: t( 'The address has the parameter' ),
	locale: t( 'The language is' ),
} );
const YES = (): [ string, string ][] => [ [ '', t( 'Yes' ) ], [ 'no', t( 'No' ) ] ];
type Rule = { type: string; value?: string; not?: boolean };
function RuleValue( { rule, put }: { rule: Rule; put: ( change: Partial< Rule > ) => void } ) {
	const value = rule.value ?? '';
	const set = ( next: string ) => put( { value: next } );
	const label = CONDITIONS()[ rule.type ] ?? rule.type;
	switch ( rule.type ) {
		case 'logged_in':
		case 'has_image':
		case 'front_page':
			return <Select aria-label={ label } value={ value } onChange={ set } options={ YES() } />;
		case 'role':
		case 'post_type':
			return <Select aria-label={ label } value={ value } onChange={ set } options={ [ [ '', t( 'Choose…' ) ], ...data.lists[ rule.type ].map( ( item ) => [ String( item.value ), item.label ] as const ) ] } />;
		case 'date_from':
		case 'date_to':
			return <TextInput aria-label={ label } type="datetime-local" value={ value } onChange={ set } />;
		case 'weekday': {
			const days = value.split( ',' ).filter( Boolean );
			return (
				<div className="wob-checks is-row">
					{ [ 1, 2, 3, 4, 5, 6, 7 ].map( ( day ) => {
						const key = String( day );
						return <label key={ key }><input type="checkbox" checked={ days.includes( key ) } onChange={ () => set( ( days.includes( key ) ? days.filter( ( other ) => other !== key ) : [ ...days, key ].sort() ).join() ) } /> { new Date( 2024, 0, day ).toLocaleDateString( document.documentElement.lang || undefined, { weekday: 'short' } ) }</label>;
					} ) }
				</div>
			);
		}
		case 'has_term':
			return <Terms id="" single value={ value ? [ value ] : [] } onChange={ ( [ term ] ) => set( term ?? '' ) } />;
		case 'url_param':
			return <TextInput aria-label={ label } value={ value } placeholder="ref=email" onChange={ set } />;
		case 'locale':
			return <TextInput aria-label={ label } value={ value } placeholder="es" onChange={ set } />;
	}
	return <TextInput aria-label={ label } value={ value } onChange={ set } />;
}

const ENTRANCES = (): Record< string, string > => ( { fade: t( 'Appear' ), 'fade-up': t( 'From below' ), 'fade-down': t( 'From above' ), 'fade-left': t( 'From the left' ), 'fade-right': t( 'From the right' ), 'zoom-in': t( 'Grow' ), 'zoom-out': t( 'Shrink' ), flip: t( 'Turn' ), blur: t( 'Come into focus' ) } );
const TRIGGERS = (): Record< string, string > => ( { click: t( 'It is pressed' ), hover: t( 'The mouse is over it' ), enter: t( 'It comes into view' ), load: t( 'The page loads' ), exit: t( 'The visitor is about to leave' ) } );
const ACTIONS = (): Record< string, string > => ( { show: t( 'Show' ), hide: t( 'Hide' ), toggle: t( 'Show or hide' ), 'add-class': t( 'Add a CSS class' ), 'remove-class': t( 'Remove a CSS class' ), 'toggle-class': t( 'Add or remove a CSS class' ), 'scroll-to': t( 'Go to' ), 'open-popup': t( 'Open the popup' ), 'close-popup': t( 'Close the popup' ) } );

export function AdvancedTab( { node }: { node: Node } ) {
	const { attrs } = node;
	const put = ( change: Attrs, key?: string ) => setAttrs( node.id, change, key );
	const nodes = use( ( state ) => state.nodes );
	const hide: Device[] = attrs.hide ?? [];
	const others = [ ...index( nodes ).values() ].map( ( item ) => [ item.node.id, `${ '· '.repeat( item.depth ) }${ name( item.node ) }` ] as const );
	const effects: Attrs = attrs.effects ?? {};
	const custom = Object.entries( attrs.attributes ?? {} ).filter( ( [ key ] ) => key !== 'id' ) as [ string, string ][];
	const setAttributes = ( list: [ string, string ][] ) => put( { attributes: without( { ...( attrs.attributes?.id ? { id: attrs.attributes.id } : {} ), ...Object.fromEntries( list ) } ) }, 'attributes' );
	const effect = ( key: string, label: string, min: number, max: number ) => (
		<Row label={ label } own={ !! effects[ key ] } onReset={ () => put( { effects: without( { ...effects, [ key ]: 0 } ) } ) }>
			{ ( id ) => <input id={ id } type="range" min={ min } max={ max } value={ effects[ key ] ?? ( key === 'scale' ? 100 : 0 ) } onChange={ ( event ) => put( { effects: without( { ...effects, [ key ]: Number( event.target.value ) === ( key === 'scale' ? 100 : 0 ) ? 0 : Number( event.target.value ) } ) }, `effect:${ key }` ) } /> }
		</Row>
	);
	return (
		<div>
			<Row label={ t( 'Name in Layers' ) } stacked>{ ( id ) => <TextInput id={ id } value={ attrs.label ?? '' } placeholder={ name( { ...node, attrs: {} } ) } onChange={ ( label ) => put( { label: label || undefined } ) } /> }</Row>
			<Section title={ t( 'Where it is seen' ) } open mark={ hide.length > 0 || !! attrs.conditions?.rules?.length }>
				<div className="wob-checks" role="group" aria-label={ t( 'Devices' ) }>
					{ DEVICES().map( ( [ device, label, icon ] ) => (
						<label key={ device }><input type="checkbox" checked={ ! hide.includes( device ) } onChange={ ( event ) => { const next = event.target.checked ? hide.filter( ( other ) => other !== device ) : [ ...hide, device ]; put( { hide: next.length ? next : undefined } ); } } /> <Icon name={ icon } /> { label }</label>
					) ) }
				</div>
				<h4>{ t( 'Only when' ) }</h4>
				{ ( attrs.conditions?.rules?.length ?? 0 ) > 1 && <Select aria-label={ t( 'How the conditions are combined' ) } value={ attrs.conditions.match ?? 'all' } onChange={ ( match ) => put( { conditions: { ...attrs.conditions, match } } ) } options={ [ [ 'all', t( 'All of them are met' ) ], [ 'any', t( 'At least one is met' ) ] ] } /> }
				<List< Rule > items={ attrs.conditions?.rules ?? [] } add={ t( 'Add a condition' ) } empty={ { type: 'logged_in' } } onChange={ ( rules ) => put( { conditions: rules ? { match: 'all', ...attrs.conditions, rules } : undefined }, 'conditions' ) }>
					{ ( rule, change ) => (
						<>
							<Select aria-label={ t( 'Condition' ) } value={ rule.type } onChange={ ( type ) => change( { type, value: '' } ) } options={ data.conditions.map( ( type ) => [ type, CONDITIONS()[ type ] ?? type ] as const ) } />
							<RuleValue rule={ rule } put={ change } />
							<label className="wob-check"><input type="checkbox" checked={ !! rule.not } onChange={ ( event ) => change( { not: event.target.checked } ) } /> { t( 'The opposite' ) }</label>
						</>
					) }
				</List>
				<p className="wob-help">{ t( 'In the editor it is always seen. On sites with page cache, conditions about the visitor may not work: this only affects the pages kept in the cache.' ) }</p>
			</Section>
			<Section title={ t( 'Movement' ) } mark={ !! attrs.animation || !! attrs.effects }>
				<Row label={ t( 'Entrance' ) }>{ ( id ) => <Select id={ id } value={ attrs.animation?.name ?? '' } onChange={ ( entrance ) => put( { animation: entrance ? { ...attrs.animation, name: entrance } : undefined } ) } options={ [ [ '', t( 'None' ) ], ...Object.keys( data.entrances ).map( ( key ) => [ key, ENTRANCES()[ key ] ?? key ] as const ) ] } /> }</Row>
				{ attrs.animation && <Row label={ t( 'Wait' ) }>{ ( id ) => <input id={ id } type="range" min={ 0 } max={ 60 } value={ attrs.animation.delay ?? 0 } onChange={ ( event ) => put( { animation: { ...attrs.animation, delay: Number( event.target.value ) } }, 'delay' ) } /> }</Row> }
				<h4>{ t( 'While scrolling' ) }</h4>
				{ effect( 'parallax', t( 'Moves at another speed' ), -200, 200 ) }
				{ effect( 'rotate', t( 'Turns' ), -90, 90 ) }
				{ effect( 'scale', t( 'Starts with another size' ), 50, 150 ) }
				<Row label={ t( 'Fades in' ) }>{ ( id ) => <Toggle id={ id } checked={ !! effects.fade } onChange={ ( fade ) => put( { effects: without( { ...effects, fade } ) } ) } /> }</Row>
				<p className="wob-help">{ t( 'Visitors who ask their device for less movement do not see any of this.' ) }</p>
			</Section>
			<Section title={ t( 'Interactions' ) } mark={ !! attrs.interactions?.length }>
				<List items={ attrs.interactions ?? [] } add={ t( 'Add an interaction' ) } empty={ { on: 'click', do: 'toggle', target: '' } as Attrs } onChange={ ( interactions ) => put( { interactions }, 'interactions' ) }>
					{ ( item, change ) => (
						<>
							<label>{ t( 'When' ) }<Select value={ item.on } onChange={ ( on ) => change( { on } ) } options={ data.triggers.map( ( key ) => [ key, TRIGGERS()[ key ] ?? key ] as const ) } /></label>
							<label>{ t( 'Do' ) }<Select value={ item.do } onChange={ ( action ) => change( { do: action, target: '' } ) } options={ data.actions.map( ( key ) => [ key, ACTIONS()[ key ] ?? key ] as const ) } /></label>
							{ item.do !== 'close-popup' && <label>{ t( 'On' ) }<Select value={ item.target ?? '' } onChange={ ( target ) => change( { target } ) } options={ item.do === 'open-popup' ? [ [ '', t( 'Choose…' ) ], ...data.lists.popup.map( ( popup ) => [ String( popup.value ), popup.label ] as const ) ] : [ [ '', t( 'This element' ) ], ...others ] } /></label> }
							{ String( item.do ).includes( 'class' ) && <label>{ t( 'CSS class' ) }<TextInput value={ item.class ?? '' } onChange={ ( value ) => change( { class: value } ) } /></label> }
						</>
					) }
				</List>
			</Section>
			<Section title={ t( 'Code' ) } mark={ !! attrs.css || !! attrs.cssClass || !! attrs.attributes }>
				<Row label={ t( 'Id, for links such as #contact' ) } stacked>{ ( id ) => <TextInput id={ id } value={ attrs.attributes?.id ?? '' } onChange={ ( value ) => put( { attributes: without( { ...attrs.attributes, id: value.replace( /\s+/g, '-' ) } ) }, 'id' ) } /> }</Row>
				<Row label={ t( 'CSS classes' ) } stacked>{ ( id ) => <TextInput id={ id } value={ attrs.cssClass ?? '' } onChange={ ( cssClass ) => put( { cssClass: cssClass || undefined } ) } /> }</Row>
				<Row label={ t( 'Own CSS' ) } stacked>{ ( id ) => <TextInput id={ id } multiline className="is-code" spellCheck={ false } placeholder={ 'selector:hover { … }' } value={ attrs.css ?? '' } onChange={ ( css ) => put( { css: css || undefined } ) } /> }</Row>
				<p className="wob-help">{ t( 'Write "selector" to talk about this element.' ) }</p>
				<h4>{ t( 'HTML attributes' ) }</h4>
				{ custom.map( ( [ key, value ], i ) => (
					<div className="wob-inline" key={ i }>
						<TextInput aria-label={ t( 'Name' ) } value={ key } placeholder="aria-label" onChange={ ( next ) => setAttributes( custom.map( ( item, at ) => ( at === i ? [ next, value ] : item ) ) ) } />
						<TextInput aria-label={ t( 'Value' ) } value={ value } onChange={ ( next ) => setAttributes( custom.map( ( item, at ) => ( at === i ? [ key, next || ' ' ] : item ) ) ) } />
						<IconButton icon="x" label={ t( 'Remove' ) } onClick={ () => setAttributes( custom.toSpliced( i, 1 ) ) } />
					</div>
				) ) }
				<button type="button" className="wob-button" onClick={ () => setAttributes( [ ...custom, [ 'data-name', ' ' ] ] ) }><Icon name="plus" /> { t( 'Add an attribute' ) }</button>
			</Section>
		</div>
	);
}
