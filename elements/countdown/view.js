for ( const timer of document.querySelectorAll( '.wob-countdown' ) ) {
	const numbers = timer.querySelectorAll( 'b' );
	const tick = () => {
		const left = Math.max( 0, Math.floor( timer.dataset.end - Date.now() / 1000 ) );
		if ( ! left && timer.dataset.done ) {
			timer.textContent = timer.dataset.done;
		}
		[ Math.floor( left / 86400 ), Math.floor( left / 3600 ) % 24, Math.floor( left / 60 ) % 60, left % 60 ].forEach( ( value, i ) => {
			if ( numbers[ i ] ) {
				numbers[ i ].textContent = String( value ).padStart( 2, '0' );
			}
		} );
		if ( ! left ) {
			clearInterval( clock );
		}
	};
	const clock = setInterval( tick, 1000 );
	tick();
}
