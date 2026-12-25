// Loads a video or a map from another company only when the visitor asks for it.
document.addEventListener( 'click', ( event ) => {
	const link = event.target.closest( 'a[data-wob-embed]' );
	if ( ! link || event.ctrlKey || event.metaKey ) {
		return;
	}
	event.preventDefault();
	const frame = document.createElement( 'iframe' );
	frame.src = link.dataset.wobEmbed;
	frame.title = link.getAttribute( 'aria-label' ) || link.textContent.trim();
	frame.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
	frame.allowFullscreen = true;
	const box = document.createElement( 'div' );
	box.className = link.className;
	box.append( frame );
	link.replaceWith( box );
	frame.focus();
} );
