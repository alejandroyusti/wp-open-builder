// Every action with a key, in one place. The list of shortcuts and the command search read it too.
import { stopWriting, write, canvas } from './page';
import { t } from './i18n';
import { copy, data, duplicate, full, get, nudge, paste, redo, removeSelected, save, select, set, undo, wrap } from './store';
import { childrenOf, index } from './tree';

type Action = { id: string; label: string; keys: string; run: () => void; design?: boolean };
const step = ( by: number ) => {
	const ids = [ ...index( get().nodes ).keys() ];
	const at = ids.indexOf( get().selected[ 0 ] );
	const next = ids[ Math.max( 0, Math.min( ids.length - 1, at + by ) ) ];
	if ( next ) {
		select( [ next ] );
	}
};
const toggle = ( left: ReturnType< typeof get >[ 'left' ] ) => set( { left: get().left === left ? '' : left } );

export const actions = (): Action[] => [
	{ id: 'save', label: t( 'Save' ), keys: 'Mod+S', run: () => void save() },
	{ id: 'undo', label: t( 'Undo' ), keys: 'Mod+Z', run: undo },
	{ id: 'redo', label: t( 'Redo' ), keys: 'Mod+Shift+Z', run: redo },
	{ id: 'commands', label: t( 'Search for an action or element' ), keys: 'Mod+K', run: () => set( { dialog: 'commands' } ) },
	{ id: 'write', label: t( 'Write the text of the element' ), keys: 'Enter', run: () => write( canvas?.element( get().selected[ 0 ] )?.matches( '[data-wob-edit]' ) ? canvas.element( get().selected[ 0 ] ) : canvas?.element( get().selected[ 0 ] )?.querySelector< HTMLElement >( '[data-wob-edit]' ) ) },
	{ id: 'copy', label: t( 'Copy' ), keys: 'Mod+C', run: () => copy() },
	{ id: 'cut', label: t( 'Cut' ), keys: 'Mod+X', run: () => ( copy(), removeSelected() ), design: true },
	{ id: 'paste', label: t( 'Paste' ), keys: 'Mod+V', run: () => paste(), design: true },
	{ id: 'copy-styles', label: t( 'Copy styles' ), keys: 'Mod+Alt+C', run: () => copy( 'styles' ), design: true },
	{ id: 'paste-styles', label: t( 'Paste styles' ), keys: 'Mod+Alt+V', run: () => paste( 'styles' ), design: true },
	{ id: 'duplicate', label: t( 'Duplicate' ), keys: 'Mod+D', run: () => duplicate(), design: true },
	{ id: 'delete', label: t( 'Delete' ), keys: 'Delete', run: () => removeSelected(), design: true },
	{ id: 'wrap', label: t( 'Put inside a box' ), keys: 'Mod+G', run: wrap, design: true },
	{ id: 'up', label: t( 'Move up' ), keys: 'Alt+ArrowUp', run: () => nudge( 'up' ), design: true },
	{ id: 'down', label: t( 'Move down' ), keys: 'Alt+ArrowDown', run: () => nudge( 'down' ), design: true },
	{ id: 'out', label: t( 'Take out of its box' ), keys: 'Alt+ArrowLeft', run: () => nudge( 'out' ), design: true },
	{ id: 'in', label: t( 'Put into the previous box' ), keys: 'Alt+ArrowRight', run: () => nudge( 'in' ), design: true },
	{ id: 'previous', label: t( 'Previous element' ), keys: 'ArrowUp', run: () => step( -1 ) },
	{ id: 'next', label: t( 'Next element' ), keys: 'ArrowDown', run: () => step( 1 ) },
	{ id: 'parent', label: t( 'Select the box that contains it' ), keys: 'ArrowLeft', run: () => { const parent = index( get().nodes ).get( get().selected[ 0 ] )?.parent; if ( parent ) { select( [ parent ] ); } } },
	{ id: 'child', label: t( 'Select the first one inside' ), keys: 'ArrowRight', run: () => { const [ child ] = get().selected[ 0 ] ? childrenOf( get().nodes, get().selected[ 0 ] ) : get().nodes; if ( child ) { select( [ child.id ] ); } } },
	{ id: 'none', label: t( 'Select nothing' ), keys: 'Escape', run: () => ( stopWriting(), select( [] ) ) },
	{ id: 'add', label: t( 'Add elements' ), keys: 'A', run: () => toggle( 'add' ), design: true },
	{ id: 'layers', label: t( 'Layers' ), keys: 'L', run: () => toggle( 'layers' ) },
	{ id: 'design', label: t( 'Global design' ), keys: 'G', run: () => toggle( 'design' ), design: true },
	{ id: 'page', label: t( 'Page settings' ), keys: 'P', run: () => toggle( 'page' ) },
	{ id: 'history', label: t( 'Older versions' ), keys: 'H', run: () => toggle( 'history' ) },
	{ id: 'desktop', label: t( 'View as computer' ), keys: '1', run: () => set( { device: 'base' } ) },
	{ id: 'tablet', label: t( 'View as tablet' ), keys: '2', run: () => set( { device: 'tablet' } ) },
	{ id: 'mobile', label: t( 'View as phone' ), keys: '3', run: () => set( { device: 'mobile' } ) },
	{ id: 'keys', label: t( 'Keyboard shortcuts' ), keys: '?', run: () => set( { dialog: 'keys' } ) },
	{ id: 'safe', label: data.safe ? t( 'Leave safe mode' ) : t( 'Open in safe mode' ), keys: '', run: () => ( location.href = data.safeUrl ) },
].filter( ( action ) => full || ! action.design );

const mac = /Mac|iPhone|iPad/.test( navigator.platform );
export const showKeys = ( keys: string ) => keys.replace( 'Mod', mac ? '⌘' : 'Ctrl' ).replace( 'ArrowUp', '↑' ).replace( 'ArrowDown', '↓' ).replace( 'ArrowLeft', '←' ).replace( 'ArrowRight', '→' );

const pressed = ( event: KeyboardEvent ) => {
	const letter = event.key.length === 1;
	const command = event.ctrlKey || event.metaKey;
	// With Alt some keyboards write another character, so the physical key counts.
	const key = letter && event.altKey ? event.code.replace( /^(Key|Digit)/, '' ) : letter ? event.key.toUpperCase() : event.key === 'Backspace' ? 'Delete' : event.key;
	return [ command && 'Mod', event.altKey && 'Alt', event.shiftKey && ( ! letter || command ) && 'Shift', key ].filter( Boolean ).join( '+' );
};

export function onKey( event: KeyboardEvent ) {
	const target = event.target as HTMLElement;
	const inField = target.closest?.( 'input,textarea,select,[contenteditable]' );
	const keys = pressed( event );
	const alias = keys === 'Mod+Y' ? 'Mod+Shift+Z' : keys;
	const action = actions().find( ( item ) => item.keys === alias );
	if ( ! action || event.defaultPrevented || document.querySelector( 'dialog[open]' ) ) {
		return;
	}
	// Fields and buttons keep their own keys, except to save and to search.
	if ( ! [ 'save', 'commands' ].includes( action.id ) && ( inField || ( target.closest?.( 'button,a,summary,[role="treeitem"]' ) && /^(Enter|Arrow)/.test( alias ) ) ) ) {
		return;
	}
	if ( alias === 'Escape' && document.querySelector( ':popover-open' ) ) {
		return;
	}
	if ( action.id === 'copy' && target.ownerDocument.getSelection()?.toString() ) {
		return;
	}
	event.preventDefault();
	action.run();
}
