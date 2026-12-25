// The browser moves the slides; this only adds the buttons and the automatic movement.
const calm = matchMedia( '(prefers-reduced-motion: reduce)' );
for ( const carousel of document.querySelectorAll( '.wob-carousel' ) ) {
	const track = carousel.querySelector( ':scope > .wob-track' );
	const slides = [ ...track.children ];
	const dots = [ ...carousel.querySelectorAll( ':scope > .wob-carousel-tools .wob-dot' ) ];
	let now = 0;
	const go = ( to ) => {
		const end = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;
		now = to >= slides.length || ( to > now && end ) ? 0 : ( to < 0 ? slides.length - 1 : to );
		track.scrollTo( { left: slides[ now ].offsetLeft - slides[ 0 ].offsetLeft, behavior: calm.matches ? 'instant' : 'smooth' } );
	};
	carousel.addEventListener( 'click', ( event ) => {
		const arrow = event.target.closest( '.wob-arrow' );
		if ( arrow ) {
			go( now + Number( arrow.dataset.move ) );
		} else if ( dots.includes( event.target ) ) {
			go( dots.indexOf( event.target ) );
		}
	} );
	new IntersectionObserver( () => {
		const start = track.getBoundingClientRect().left;
		now = slides.reduce( ( best, slide, i ) => Math.abs( slide.getBoundingClientRect().left - start ) < Math.abs( slides[ best ].getBoundingClientRect().left - start ) ? i : best, 0 );
		dots.forEach( ( dot, i ) => i === now ? dot.setAttribute( 'aria-current', 'true' ) : dot.removeAttribute( 'aria-current' ) );
	}, { root: track, threshold: [ 0.5, 0.95 ] } ).observe( slides[ 0 ] ?? track );
	track.addEventListener( 'scrollend', () => {
		const start = track.getBoundingClientRect().left;
		now = slides.reduce( ( best, slide, i ) => Math.abs( slide.getBoundingClientRect().left - start ) < Math.abs( slides[ best ].getBoundingClientRect().left - start ) ? i : best, 0 );
		dots.forEach( ( dot, i ) => i === now ? dot.setAttribute( 'aria-current', 'true' ) : dot.removeAttribute( 'aria-current' ) );
	} );
	if ( carousel.dataset.autoplay && ! calm.matches ) {
		let busy = false;
		for ( const [ name, value ] of [ [ 'pointerenter', true ], [ 'pointerleave', false ], [ 'focusin', true ], [ 'focusout', false ] ] ) {
			carousel.addEventListener( name, () => ( busy = value ) );
		}
		setInterval( () => busy || document.hidden || go( now + 1 ), carousel.dataset.autoplay * 1000 );
	}
}
