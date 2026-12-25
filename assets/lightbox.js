// Opens the images of the page large, with arrows to see the next one.
const images = [ ...document.querySelectorAll( '.wob-zoom' ) ];
const box = document.createElement( 'dialog' );
box.className = 'wob-lightbox';
box.innerHTML = '<img alt=""><form method="dialog"><button aria-label="×">×</button></form>';
box.style.cssText = 'padding:0;border:0;background:none;max-width:96vw;max-height:96vh;margin:auto;overflow:visible';
box.querySelector( 'img' ).style.cssText = 'display:block;max-width:96vw;max-height:92vh;width:auto;height:auto';
box.querySelector( 'button' ).style.cssText = 'position:fixed;top:1rem;right:1rem;width:2.75rem;height:2.75rem;border:0;border-radius:50%;background:#fff;color:#111;font-size:1.5rem;cursor:pointer';
document.body.append( box );
let now = 0;
const show = ( to ) => {
	now = ( to + images.length ) % images.length;
	const image = box.querySelector( 'img' );
	image.src = images[ now ].dataset.full;
	image.alt = images[ now ].querySelector( 'img' )?.alt ?? '';
};
document.addEventListener( 'click', ( event ) => {
	const button = event.target.closest( '.wob-zoom' );
	if ( button ) {
		show( images.indexOf( button ) );
		box.showModal();
	} else if ( event.target === box ) {
		box.close();
	}
} );
box.addEventListener( 'keydown', ( event ) => {
	const move = { ArrowRight: 1, ArrowLeft: -1 }[ event.key ];
	if ( move ) {
		show( now + move );
	}
} );
