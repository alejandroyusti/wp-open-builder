// Tabs that also work with the arrow keys.
for ( const tabs of document.querySelectorAll( '.wob-tabs' ) ) {
	const list = tabs.querySelector( ':scope > [role=tablist]' );
	const buttons = [ ...list.children ];
	const show = ( button, focus = false ) => {
		for ( const other of buttons ) {
			const active = other === button;
			other.setAttribute( 'aria-selected', active );
			other.tabIndex = active ? 0 : -1;
			document.getElementById( other.getAttribute( 'aria-controls' ) )?.toggleAttribute( 'hidden', ! active );
		}
		if ( focus ) {
			button.focus();
		}
	};
	list.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[role=tab]' );
		if ( button ) {
			show( button );
		}
	} );
	list.addEventListener( 'keydown', ( event ) => {
		const now = buttons.indexOf( document.activeElement );
		const next = { ArrowRight: now + 1, ArrowDown: now + 1, ArrowLeft: now - 1, ArrowUp: now - 1, Home: 0, End: buttons.length - 1 }[ event.key ];
		if ( next !== undefined && now >= 0 ) {
			event.preventDefault();
			show( buttons[ ( next + buttons.length ) % buttons.length ], true );
		}
	} );
	// The browser found a word inside a hidden panel, or a link points to it.
	for ( const button of buttons ) {
		document.getElementById( button.getAttribute( 'aria-controls' ) )?.addEventListener( 'beforematch', () => show( button ) );
		if ( location.hash === '#' + button.getAttribute( 'aria-controls' ) ) {
			show( button );
		}
	}
}
