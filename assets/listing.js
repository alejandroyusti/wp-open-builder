// Changes page or filter without loading everything again. If something fails, the link works as always.
const load = async ( url, id, more ) => {
	// What comes back goes into this page, so it can only come from this site.
	if ( new URL( url, location.href ).origin !== location.origin ) {
		location.href = url;
		return;
	}
	const find = ( root ) => root.querySelector( `[data-wob-listing="${ CSS.escape( id ) }"]` );
	const old = find( document );
	old.setAttribute( 'aria-busy', 'true' );
	try {
		const response = await fetch( url );
		// A redirect or an uploaded file is not a page of this site.
		if ( new URL( response.url ).origin !== location.origin || ! response.headers.get( 'content-type' )?.startsWith( 'text/html' ) ) {
			throw new Error( 'not a page' );
		}
		const page = new DOMParser().parseFromString( await response.text(), 'text/html' );
		const fresh = find( page );
		if ( ! response.ok || ! fresh ) {
			throw new Error( 'no listing' );
		}
		if ( more ) {
			const first = fresh.querySelector( '.wob-item' );
			old.querySelector( '.wob-items' ).append( ...fresh.querySelectorAll( '.wob-items > .wob-item' ) );
			old.querySelector( '.wob-pages' ).replaceWith( fresh.querySelector( '.wob-pages' ) ?? '' );
			first?.querySelector( 'a, button' )?.focus( { preventScroll: true } );
		} else {
			old.replaceWith( fresh );
			history.pushState( null, '', url );
			fresh.scrollIntoView( { block: 'nearest' } );
		}
		for ( const filter of document.querySelectorAll( `[data-wob-query="${ CSS.escape( id ) }"]` ) ) {
			const next = [ ...page.querySelectorAll( `[data-wob-query="${ CSS.escape( id ) }"]` ) ].find( ( other ) => other.className === filter.className );
			if ( next && ! more ) {
				filter.innerHTML = next.innerHTML;
			}
		}
		old.removeAttribute( 'aria-busy' );
	} catch {
		location.href = url;
	}
};
document.addEventListener( 'click', ( event ) => {
	const link = event.target.closest( '.wob-pages a, nav[data-wob-query] a' );
	if ( ! link || event.ctrlKey || event.metaKey || event.shiftKey ) {
		return;
	}
	const id = link.closest( '[data-wob-query]' )?.dataset.wobQuery ?? link.closest( '[data-wob-listing]' )?.dataset.wobListing;
	if ( id ) {
		event.preventDefault();
		load( link.href, id, 'wobMore' in link.dataset );
	}
} );
document.addEventListener( 'change', ( event ) => {
	const form = event.target.closest( 'form[data-wob-query]' );
	if ( form ) {
		const url = new URL( form.getAttribute( 'action' ), location.href );
		for ( const [ name, value ] of new FormData( form ) ) {
			if ( value ) {
				url.searchParams.append( name, value );
			}
		}
		load( url.href, form.dataset.wobQuery, false );
	}
} );
addEventListener( 'popstate', () => location.reload() );
