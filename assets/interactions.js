// "When this happens, do that", as it was chosen in the editor.
const act = ( source, { do: action, target, class: name, delay } ) => setTimeout( () => {
	if ( action === 'open-popup' || action === 'close-popup' ) {
		const inside = source.closest( '.wob-popup' )?.id.slice( 6 );
		document.dispatchEvent( new CustomEvent( 'wob-popup', { detail: { name: target || inside, open: action === 'open-popup' } } ) );
		return;
	}
	const element = target ? document.querySelector( `[data-wob-ref="${ CSS.escape( target ) }"]` ) : source;
	if ( ! element ) {
		return;
	}
	const [ verb, kind ] = action.split( '-' );
	if ( action === 'scroll-to' ) {
		element.scrollIntoView( { behavior: matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
	} else if ( kind === 'class' ) {
		element.classList[ verb ]( name );
	} else {
		// "Hidden" is the state that screen readers also understand.
		const hide = verb === 'toggle' ? ! element.hidden && getComputedStyle( element ).display !== 'none' : verb === 'hide';
		element.hidden = hide;
		element.style.display = hide ? 'none' : ( getComputedStyle( element ).display === 'none' ? 'revert' : '' );
	}
}, delay ?? 0 );
for ( const element of document.querySelectorAll( '[data-wob-on]' ) ) {
	for ( const item of JSON.parse( element.dataset.wobOn ) ) {
		const run = () => act( element, item );
		if ( item.on === 'click' ) {
			element.addEventListener( 'click', run );
			if ( ! element.matches( 'a, button' ) ) {
				element.tabIndex = 0;
				element.setAttribute( 'role', 'button' );
				element.addEventListener( 'keydown', ( event ) => event.target === element && [ 'Enter', ' ' ].includes( event.key ) && ( event.preventDefault(), run() ) );
			}
		} else if ( item.on === 'hover' ) {
			element.addEventListener( 'pointerenter', run );
			element.addEventListener( 'focusin', run );
		} else if ( item.on === 'exit' ) {
			element.addEventListener( 'pointerleave', run );
		} else if ( item.on === 'enter' ) {
			const seen = new IntersectionObserver( ( [ entry ] ) => entry.isIntersecting && ( seen.disconnect(), run() ), { threshold: 0.25 } );
			seen.observe( element );
		} else {
			run();
		}
	}
}
