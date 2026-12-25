// Counts views and goals of an A/B test. It sends the version and nothing about the visitor.
const send = ( { test, url }, version, event ) => {
	const key = `wob-${ event }-${ test }`;
	try {
		// Once per visit.
		if ( sessionStorage[ key ] ) {
			return;
		}
		sessionStorage[ key ] = '1';
	} catch {}
	navigator.sendBeacon( url, new Blob( [ JSON.stringify( { test, version, event } ) ], { type: 'application/json' } ) );
};
const pending = () => {
	try {
		return JSON.parse( localStorage[ 'wob-pages' ] ?? '[]' );
	} catch {
		return [];
	}
};
for ( const element of document.querySelectorAll( '.wob-test[data-test]' ) ) {
	const { test, url, goal, page, shown } = element.dataset;
	new IntersectionObserver( ( [ entry ], watcher ) => {
		if ( entry.isIntersecting ) {
			watcher.disconnect();
			send( { test, url }, shown, 'views' );
			if ( goal === 'page' && page ) {
				try {
					localStorage[ 'wob-pages' ] = JSON.stringify( [ ...pending().filter( ( item ) => item.test !== test ), { test, url, shown, page } ] );
				} catch {}
			}
		}
	} ).observe( element );
	if ( goal === 'click' ) {
		element.addEventListener( 'click', ( event ) => event.target.closest( 'a, button' ) && send( { test, url }, shown, 'goals' ) );
	} else if ( goal === 'form' ) {
		document.addEventListener( 'wob-sent', () => send( { test, url }, shown, 'goals' ) );
	}
}
for ( const item of pending() ) {
	if ( new URL( item.page, location.href ).pathname === location.pathname ) {
		send( item, item.shown, 'goals' );
	}
}
