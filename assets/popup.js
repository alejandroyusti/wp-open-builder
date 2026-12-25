// Opens popups when their moment comes, and remembers in this browser which ones were closed.
const seen = ( popup ) => {
	const { frequency, days } = popup.dataset;
	const store = frequency === 'session' ? sessionStorage : localStorage;
	try {
		const last = Number( store[ popup.id ] ?? 0 );
		return frequency !== 'always' && last && ( frequency !== 'days' || Date.now() - last < days * 864e5 );
	} catch {
		return false;
	}
};
const open = ( popup, asked = false ) => {
	if ( popup.open || ( ! asked && ( seen( popup ) || document.querySelector( 'dialog[open]' ) ) ) ) {
		return;
	}
	if ( popup.dataset.modal === '1' ) {
		popup.showModal();
	} else {
		popup.show();
	}
};
for ( const popup of document.querySelectorAll( '.wob-popup' ) ) {
	popup.addEventListener( 'close', () => {
		try {
			( popup.dataset.frequency === 'session' ? sessionStorage : localStorage )[ popup.id ] = Date.now();
		} catch {}
	} );
	// A click outside also closes it.
	popup.addEventListener( 'click', ( event ) => event.target === popup && popup.close() );
	const value = Number( popup.dataset.value );
	switch ( popup.dataset.trigger ) {
		case 'load':
			setTimeout( () => open( popup ), value * 1000 );
			break;
		case 'scroll':
			addEventListener( 'scroll', function check() {
				if ( scrollY / ( document.documentElement.scrollHeight - innerHeight ) >= value / 100 ) {
					removeEventListener( 'scroll', check );
					open( popup );
				}
			}, { passive: true } );
			break;
		case 'exit':
			document.documentElement.addEventListener( 'mouseleave', ( event ) => event.clientY <= 0 && open( popup ) );
			break;
		case 'idle': {
			let timer;
			const wait = () => {
				clearTimeout( timer );
				timer = setTimeout( () => open( popup ), ( value || 30 ) * 1000 );
			};
			[ 'pointermove', 'keydown', 'scroll' ].forEach( ( name ) => addEventListener( name, wait, { passive: true } ) );
			wait();
		}
	}
}
document.addEventListener( 'click', ( event ) => {
	const link = event.target.closest( 'a[href^="#popup-"]' );
	const popup = link && document.getElementById( link.hash.slice( 1 ) );
	if ( popup ) {
		event.preventDefault();
		open( popup, true );
	}
} );
document.addEventListener( 'wob-popup', ( { detail } ) => {
	const popup = document.getElementById( 'popup-' + detail.name );
	if ( popup ) {
		detail.open ? open( popup, true ) : popup.close();
	}
} );
if ( location.hash.startsWith( '#popup-' ) ) {
	const popup = document.getElementById( location.hash.slice( 1 ) );
	popup && open( popup, true );
}
