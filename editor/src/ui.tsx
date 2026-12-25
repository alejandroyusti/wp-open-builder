// Small pieces that every panel shares.
import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { t } from './i18n';

type Icons = Record< string, [ string, string ] >;
let icons: Icons = {};
let loading: Promise< Icons > | undefined;
export const loadIcons = () => ( loading ??= fetch( window.wobData.icons ).then( ( answer ) => answer.json() ).then( ( all: Icons ) => ( icons = all ) ) );

/** An icon of Lucide. The drawings are ours, made by "npm run build". */
export function Icon( { name }: { name: string } ) {
	const [ , ready ] = useState( 0 );
	useEffect( () => {
		if ( ! icons[ name ] ) {
			void loadIcons().then( () => ready( 1 ) );
		}
	}, [ name ] );
	return <svg className="wob-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" dangerouslySetInnerHTML={ { __html: icons[ name ]?.[ 0 ] ?? '' } } />;
}

export function IconButton( { icon, label, keys, className = '', ...rest }: { icon: string; label: string; keys?: string } & React.ButtonHTMLAttributes< HTMLButtonElement > ) {
	return (
		<button type="button" className={ `wob-ib ${ className }` } aria-label={ label } title={ keys ? `${ label } (${ keys })` : label } { ...rest }>
			<Icon name={ icon } />
		</button>
	);
}

/** A label with its control. */
export function Row( { label, children, own, from, onReset, stacked, extra }: { label: string; children: ( id: string ) => ReactNode; own?: boolean; from?: string; onReset?: () => void; stacked?: boolean; extra?: ReactNode } ) {
	const id = useId();
	return (
		<div className={ `wob-row${ stacked ? ' is-stacked' : '' }` }>
			<div className="wob-row-label">
				<label htmlFor={ id }>{ label }</label>
				{ own && onReset && <button type="button" className="wob-dot" onClick={ onReset } aria-label={ t( 'Remove this change: %s', label ) } title={ t( 'Changed here. Click to remove the change.' ) } /> }
				{ ! own && from && <span className="wob-from" title={ t( 'Comes from: %s', from ) } /> }
				{ extra }
			</div>
			<div className="wob-row-control">{ children( id ) }</div>
		</div>
	);
}

/** Text that tells its changes while writing, and does not lose the cursor when the value comes back. */
export function TextInput( { value, onChange, multiline, ...rest }: { value: string; onChange: ( value: string ) => void; multiline?: boolean } & Omit< React.InputHTMLAttributes< HTMLInputElement >, 'value' | 'onChange' > ) {
	const props = { ...rest, value, onChange: ( event: { target: { value: string } } ) => onChange( event.target.value ), className: `wob-input ${ rest.className ?? '' }` };
	return multiline ? <textarea { ...( props as object ) } rows={ 3 } /> : <input type="text" { ...props } />;
}

export function Select( { value, onChange, options, ...rest }: { value: string; onChange: ( value: string ) => void; options: ( readonly [ string, string ] )[] } & Omit< React.SelectHTMLAttributes< HTMLSelectElement >, 'value' | 'onChange' > ) {
	return (
		<select className="wob-input" { ...rest } value={ value } onChange={ ( event ) => onChange( event.target.value ) }>
			{ options.some( ( [ key ] ) => key === value ) ? null : <option value={ value }>{ value || '—' }</option> }
			{ options.map( ( [ key, label ] ) => (
				<option key={ key } value={ key }>
					{ label }
				</option>
			) ) }
		</select>
	);
}

export function Toggle( { id, checked, onChange }: { id?: string; checked: boolean; onChange: ( value: boolean ) => void } ) {
	return <input id={ id } type="checkbox" role="switch" className="wob-switch" checked={ checked } onChange={ ( event ) => onChange( event.target.checked ) } />;
}

/** Several choices at sight, for short lists. */
export function Segments( { label, value, options, onChange }: { label: string; value: string; options: { value: string; label: string; icon?: string }[]; onChange: ( value: string ) => void } ) {
	return (
		<div className="wob-segments" role="group" aria-label={ label }>
			{ options.map( ( option ) => (
				<button key={ option.value } type="button" aria-pressed={ option.value === value } aria-label={ option.label } title={ option.label } onClick={ () => onChange( option.value === value ? '' : option.value ) }>
					{ option.icon ? <Icon name={ option.icon } /> : option.label }
				</button>
			) ) }
		</div>
	);
}

export function Section( { title, children, open = false, mark }: { title: string; children: ReactNode; open?: boolean; mark?: boolean } ) {
	const [ isOpen, setOpen ] = useState( open );
	return (
		<details className="wob-section" open={ isOpen } onToggle={ ( event ) => setOpen( event.currentTarget.open ) }>
			<summary>
				{ title }
				{ mark && <span className="wob-mark" title={ t( 'Has changes' ) } /> }
			</summary>
			{ isOpen && <div className="wob-section-body">{ children }</div> }
		</details>
	);
}

/** A window over the editor. The browser takes care of the focus and of Escape. */
export function Dialog( { title, onClose, children, className = '' }: { title: string; onClose: () => void; children: ReactNode; className?: string } ) {
	const ref = useRef< HTMLDialogElement >( null );
	useEffect( () => {
		const dialog = ref.current!;
		dialog.showModal();
		// The first field, or the first answer: not the button that closes.
		dialog.querySelector< HTMLElement >( 'input,select,textarea,.wob-dialog-box > :not(header) button' )?.focus();
		return () => dialog.close();
	}, [] );
	return (
		<dialog ref={ ref } className={ `wob-dialog ${ className }` } aria-label={ title } onCancel={ ( event ) => { event.preventDefault(); onClose(); } } onClick={ ( event ) => event.target === event.currentTarget && onClose() }>
			<div className="wob-dialog-box">
				<header>
					<h2>{ title }</h2>
					<IconButton icon="x" label={ t( 'Close' ) } onClick={ onClose } />
				</header>
				{ children }
			</div>
		</dialog>
	);
}

/** A button that opens a small box next to it. Uses the popover of the browser. */
export function Popover( { label, button, children, className = '' }: { label: string; button: ReactNode; children: ( close: () => void ) => ReactNode; className?: string } ) {
	const id = useId();
	const box = useRef< HTMLDivElement >( null );
	const trigger = useRef< HTMLButtonElement >( null );
	const [ open, setOpen ] = useState( false );
	const place = () => {
		const from = trigger.current!.getBoundingClientRect();
		const { style, offsetWidth, offsetHeight } = box.current!;
		style.left = `${ Math.max( 8, Math.min( from.left, innerWidth - offsetWidth - 8 ) ) }px`;
		style.top = `${ from.bottom + offsetHeight + 8 > innerHeight ? Math.max( 8, from.top - offsetHeight - 4 ) : from.bottom + 4 }px`;
	};
	return (
		<>
			<button ref={ trigger } type="button" className={ className } popoverTarget={ id } aria-label={ label } title={ label } aria-expanded={ open }>
				{ button }
			</button>
			<div
				ref={ box }
				id={ id }
				popover="auto"
				className="wob-popover"
				role="dialog"
				aria-label={ label }
				onToggle={ ( event ) => {
					const isOpen = ( event.nativeEvent as ToggleEvent ).newState === 'open';
					setOpen( isOpen );
					if ( isOpen ) {
						requestAnimationFrame( place );
					}
				} }
			>
				{ open && children( () => box.current?.hidePopover() ) }
			</div>
		</>
	);
}

/** Runs a slow question only when the person stops writing. */
export function useSearch< T >( text: string, ask: ( text: string ) => Promise< T >, initial: T ): [ T, string ] {
	const [ found, setFound ] = useState( initial );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		let current = true;
		const timer = setTimeout( () => {
			ask( text ).then(
				( answer ) => current && ( setFound( answer ), setError( '' ) ),
				( problem: Error ) => current && setError( problem.message )
			);
		}, 250 );
		return () => {
			current = false;
			clearTimeout( timer );
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- The question is the same while the text is.
	}, [ text ] );
	return [ found, error ];
}
