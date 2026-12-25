// Text with bold, italics and links, in the panel and in the page.
import { useEffect, useRef } from 'react';
import { t } from './i18n';
import { IconButton } from './ui';

const INLINE = [ 'B', 'STRONG', 'I', 'EM', 'U', 'S', 'A', 'BR', 'SPAN', 'MARK', 'SMALL', 'SUB', 'SUP', 'CODE' ];
const BLOCK = [ ...INLINE, 'P', 'UL', 'OL', 'LI', 'H2', 'H3', 'H4', 'H5', 'H6', 'BLOCKQUOTE', 'PRE', 'HR', 'IMG', 'FIGURE', 'FIGCAPTION', 'TABLE', 'THEAD', 'TBODY', 'TR', 'TH', 'TD' ];
const ATTRS = [ 'href', 'target', 'rel', 'src', 'alt', 'width', 'height', 'class', 'colspan', 'rowspan', 'start' ];

/** Leaves only simple formats. The server checks it again: this keeps the text tidy and the editor safe. */
export function clean( html: string, block = false ): string {
	const doc = new DOMParser().parseFromString( html, 'text/html' );
	const allowed = block ? BLOCK : INLINE;
	doc.querySelectorAll( 'script,style,iframe,object,embed,template,svg,math,title,noscript' ).forEach( ( bad ) => bad.remove() );
	for ( const element of [ ...doc.body.querySelectorAll( '*' ) ].reverse() ) {
		if ( ! allowed.includes( element.tagName ) ) {
			if ( ! block && [ 'P', 'DIV', 'LI' ].includes( element.tagName ) && element.nextSibling ) {
				element.append( doc.createElement( 'br' ) );
			}
			element.replaceWith( ...element.childNodes );
			continue;
		}
		for ( const { name, value } of [ ...element.attributes ] ) {
			if ( ! ATTRS.includes( name ) || ( [ 'href', 'src' ].includes( name ) && /^\s*(javascript|vbscript|data(?!:image\/(png|jpe?g|gif|webp)))\s*:/i.test( value ) ) ) {
				element.removeAttribute( name );
			}
		}
		if ( element.tagName === 'SPAN' && ! element.attributes.length ) {
			element.replaceWith( ...element.childNodes );
		}
	}
	return doc.body.innerHTML.replace( /(<br>|&nbsp;|\s)+$/, '' );
}

/** Buttons for the text being written. They work on the document that has the cursor. */
export function Formats( { doc, block, onLink }: { doc: () => Document; block?: boolean; onLink?: ( open: boolean ) => void } ) {
	const run = ( command: string, value?: string ) => {
		doc().execCommand( 'styleWithCSS', false, 'false' );
		doc().execCommand( command, false, value );
	};
	const link = () => {
		const selection = doc().getSelection();
		if ( ! selection?.rangeCount ) {
			return;
		}
		const range = selection.getRangeAt( 0 );
		const old = ( selection.anchorNode instanceof ( doc().defaultView as unknown as typeof globalThis ).Element ? selection.anchorNode : selection.anchorNode?.parentElement )?.closest( 'a' );
		onLink?.( true );
		// eslint-disable-next-line no-alert -- One short answer. It does not lose the selection.
		const url = window.prompt( t( 'Address of the link. Leave it empty to remove the link.' ), old?.getAttribute( 'href' ) ?? 'https://' );
		onLink?.( false );
		if ( url === null ) {
			return;
		}
		if ( old ) {
			range.selectNodeContents( old );
		}
		selection.removeAllRanges();
		selection.addRange( range );
		run( url.trim() && url !== 'https://' ? 'createLink' : 'link-off', url.trim() );
	};
	const button = ( icon: string, label: string, action: () => void, keys?: string ) => <IconButton icon={ icon } label={ label } keys={ keys } onMouseDown={ ( event ) => event.preventDefault() } onClick={ action } />;
	return (
		<div className="wob-formats" role="toolbar" aria-label={ t( 'Text format' ) }>
			{ button( 'letter-b', t( 'Bold' ), () => run( 'bold' ), 'Ctrl+B' ) }
			{ button( 'italic', t( 'Italics' ), () => run( 'italic' ), 'Ctrl+I' ) }
			{ button( 'link', t( 'Link' ), link ) }
			{ block && button( 'heading-2', t( 'Subtitle' ), () => run( 'formatBlock', 'h2' ) ) }
			{ block && button( 'pilcrow', t( 'Paragraph' ), () => run( 'formatBlock', 'p' ) ) }
			{ block && button( 'list', t( 'List' ), () => run( 'insertUnorderedList' ) ) }
			{ block && button( 'list-ordered', t( 'Numbered list' ), () => run( 'insertOrderedList' ) ) }
			{ button( 'remove-formatting', t( 'Remove format' ), () => run( 'removeFormat' ) ) }
		</div>
	);
}

/** Pastes without the styles of the page where the text comes from. */
export function pasteClean( event: ClipboardEvent, doc: Document, block: boolean ) {
	event.preventDefault();
	const html = event.clipboardData?.getData( 'text/html' );
	const text = event.clipboardData?.getData( 'text/plain' ) ?? '';
	if ( html ) {
		doc.execCommand( 'insertHTML', false, clean( html, block ) );
	} else {
		doc.execCommand( 'insertText', false, text );
	}
}

export function RichText( { id, value, block, onChange, label }: { id?: string; value: string; block?: boolean; onChange: ( value: string ) => void; label: string } ) {
	const box = useRef< HTMLDivElement >( null );
	useEffect( () => {
		if ( box.current && document.activeElement !== box.current && clean( box.current.innerHTML, block ) !== clean( value, block ) ) {
			box.current.innerHTML = clean( value, block );
		}
	}, [ value, block ] );
	return (
		<div className="wob-rich">
			<Formats doc={ () => document } block={ block } />
			<div
				ref={ box }
				id={ id }
				role="textbox"
				aria-label={ label }
				aria-multiline
				contentEditable
				suppressContentEditableWarning
				className={ `wob-input${ block ? ' is-block' : '' }` }
				onFocus={ () => document.execCommand( 'defaultParagraphSeparator', false, 'p' ) }
				onInput={ ( event ) => onChange( clean( event.currentTarget.innerHTML, block ) ) }
				onPaste={ ( event ) => pasteClean( event.nativeEvent, document, !! block ) }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' && ! block ) {
						event.preventDefault();
						document.execCommand( 'insertLineBreak' );
					}
				} }
			/>
		</div>
	);
}
