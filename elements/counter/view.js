// The final number is already in the page. This only animates it.
if ( ! matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
	const seen = new IntersectionObserver( ( entries ) => {
		for ( const { target, isIntersecting } of entries ) {
			if ( ! isIntersecting ) {
				continue;
			}
			seen.unobserve( target );
			const end = Number( target.dataset.number );
			const final = target.textContent;
			const start = performance.now();
			const step = ( now ) => {
				const part = Math.min( 1, ( now - start ) / 1200 );
				target.textContent = part < 1 ? Math.round( end * ( 1 - ( 1 - part ) ** 3 ) ).toLocaleString( document.documentElement.lang || undefined ) : final;
				if ( part < 1 ) {
					requestAnimationFrame( step );
				}
			};
			requestAnimationFrame( step );
		}
	} );
	document.querySelectorAll( '.wob-counter [data-number]' ).forEach( ( number ) => seen.observe( number ) );
}
