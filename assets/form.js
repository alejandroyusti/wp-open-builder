// Steps, fields that depend on others, and sending without leaving the page.
for ( const form of document.querySelectorAll( '.wob-form form' ) ) {
	const steps = [ ...form.querySelectorAll( '.wob-step' ) ];
	const answer = ( name ) => new FormData( form ).getAll( `fields[${ name }]` ).concat( new FormData( form ).getAll( `fields[${ name }][]` ) );
	const refresh = () => {
		for ( const field of form.querySelectorAll( '[data-if]' ) ) {
			const [ , name, sign, value ] = field.dataset.if.match( /^\s*([\w-]+)\s*(!?=)\s*(.*?)\s*$/u ) ?? [];
			const visible = ! name || answer( name ).includes( value ) === ( sign === '=' );
			field.hidden = ! visible;
			field.querySelectorAll( 'input, select, textarea' ).forEach( ( input ) => ( input.disabled = ! visible ) );
		}
	};
	let step = 0;
	const go = ( to ) => {
		step = to;
		steps.forEach( ( part, i ) => ( part.hidden = i !== step ) );
	};
	const valid = ( part ) => [ ...part.querySelectorAll( 'input, select, textarea' ) ].every( ( input ) => input.reportValidity() );
	if ( steps.length > 1 ) {
		go( 0 );
	}
	refresh();
	form.addEventListener( 'input', refresh );
	form.addEventListener( 'click', ( event ) => {
		const move = Number( event.target.closest( '[data-step]' )?.dataset.step ?? 0 );
		if ( move && ( move < 0 || valid( steps[ step ] ) ) ) {
			go( step + move );
			steps[ step ].querySelector( 'input, select, textarea' )?.focus();
		}
	} );
	// Enter in the middle of the steps goes on, it does not send.
	form.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Enter' && step < steps.length - 1 && event.target.matches( 'input' ) ) {
			event.preventDefault();
			steps[ step ].querySelector( '[data-step="1"]' ).click();
		}
	} );
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		const button = form.querySelector( '[type=submit]' );
		form.querySelector( '.wob-form-message' )?.remove();
		button.disabled = true;
		const message = document.createElement( 'p' );
		message.className = 'wob-form-message';
		try {
			const response = await fetch( form.action, { method: 'POST', body: new FormData( form ), headers: { Accept: 'application/json' } } );
			const result = await response.json();
			if ( result.redirect ) {
				location.href = result.redirect;
				return;
			}
			message.textContent = result.message;
			message.setAttribute( 'role', result.ok ? 'status' : 'alert' );
			if ( result.ok ) {
				form.dispatchEvent( new CustomEvent( 'wob-sent', { bubbles: true } ) );
				form.replaceWith( message );
				return;
			}
		} catch {
			message.textContent = document.documentElement.lang.startsWith( 'es' ) ? 'No se pudo enviar. Revisa tu conexión.' : 'It could not be sent. Check your connection.';
			message.setAttribute( 'role', 'alert' );
		}
		message.classList.add( 'is-error' );
		button.disabled = false;
		form.append( message );
	} );
}
