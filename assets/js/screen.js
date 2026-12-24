/* The Tests screen (SPEC §8 F2, F6): calls the REST routes and reloads. Everything shown is rendered by the server. */
( function () {
	const config = window.perftitleScreen || {};
	const api = window.wp && window.wp.apiFetch;
	const NS = '/performant-title/v1';

	function message( error ) {
		const text = ( error && error.message ) || config.error;
		const fix = error && error.data && error.data.fix;
		return fix ? text + ' ' + fix : text;
	}

	function showError( box, error ) {
		if ( ! box ) {
			return;
		}
		box.querySelector( 'p' ).textContent = error ? message( error ) : '';
		box.hidden = ! error;
	}

	function setBusy( buttons, busy ) {
		buttons.forEach( function ( button ) {
			if ( button ) {
				button.disabled = busy;
			}
		} );
	}

	function setHidden( elements, hidden ) {
		elements.forEach( function ( element ) {
			if ( element ) {
				element.hidden = hidden;
			}
		} );
	}

	function post( path, data ) {
		return api( { path: NS + path, method: 'POST', data } );
	}

	function initForm( form ) {
		const field = ( selector ) => form.querySelector( selector );
		const page = field( '#perftitle-page' );
		const title = field( '#perftitle-title' );
		const check = field( '[data-perftitle-check]' );
		const start = field( '[data-perftitle-start]' );
		const blocked = field( '[data-perftitle-start-blocked]' );
		const original = field( '[data-perftitle-original]' );
		const numbers = field( '[data-perftitle-numbers]' );
		const unlikely = field( '[data-perftitle-unlikely]' );
		const errorBox = field( '[data-perftitle-notice]' );
		const radios = form.querySelectorAll( 'input[name="perftitle-days"]' );
		let checked = '';
		let found = null;

		// Fills %s, %1$d, %2$s ... from the values, in order.
		const fill = ( template, ...values ) =>
			template.replace( /%(?:(\d)\$)?[ds]/g, ( match, index ) =>
				String( values[ index ? index - 1 : 0 ] )
			);

		const days = () =>
			field( 'input[name="perftitle-days"]:checked' ).value;

		function reset() {
			checked = '';
			found = null;
			setHidden( [ original, start, blocked, numbers, unlikely ], true );
		}

		// The numbers and the "unlikely" line follow the length radio without a new request.
		function showNumbers() {
			setHidden( [ numbers, unlikely ], true );
			if ( ! found ) {
				return;
			}
			if ( found.numbers_error ) {
				numbers.textContent = fill(
					config.noNums,
					found.numbers_error
				);
				setHidden( [ numbers ], false );
				return;
			}
			if ( ! found.numbers ) {
				return;
			}
			numbers.textContent = '';
			[ 14, 28 ].forEach( function ( n ) {
				const line = document.createElement( 'span' );
				line.style.display = 'block';
				line.textContent = fill(
					config.last,
					n,
					found.numbers[ n ].clicks.toLocaleString(),
					found.numbers[ n ].impressions.toLocaleString()
				);
				numbers.appendChild( line );
			} );
			setHidden( [ numbers ], false );
			const n = parseInt( days(), 10 );
			const clicks = found.numbers[ n ].clicks;
			if ( clicks < 10 ) {
				unlikely.textContent = fill(
					config.unlikely,
					clicks.toLocaleString(),
					n
				);
				setHidden( [ unlikely ], false );
			}
		}

		function showDays() {
			document
				.querySelectorAll( '[data-perftitle-days]' )
				.forEach( function ( element ) {
					element.textContent = days();
				} );
			showNumbers();
		}

		form.hidden = false;
		page.addEventListener( 'input', reset );
		radios.forEach( ( radio ) =>
			radio.addEventListener( 'change', showDays )
		);
		form.addEventListener( 'submit', ( event ) => event.preventDefault() );

		check.addEventListener( 'click', function () {
			const address = page.value.trim();
			showError( errorBox, null );
			reset();
			setBusy( [ check, start ], true );
			post( '/tests/preview', { page: address } )
				.then( function ( result ) {
					checked = address;
					original.textContent = result.original_title;
					found = result;
					setHidden( [ original, start, blocked ], false );
					showNumbers();
				} )
				.catch( ( error ) => showError( errorBox, error ) )
				.then( () => setBusy( [ check, start ], false ) );
		} );

		if ( start ) {
			start.addEventListener( 'click', function () {
				if ( page.value.trim() !== checked ) {
					reset();
					return;
				}
				showError( errorBox, null );
				setBusy( [ check, start ], true );
				post( '/tests', {
					page: checked,
					title: title.value,
					days: parseInt( days(), 10 ),
				} )
					.then( function () {
						window.location.href = config.listUrl;
					} )
					.catch( function ( error ) {
						showError( errorBox, error );
						setBusy( [ check, start ], false );
					} );
			} );
		}
	}

	function selectText( text ) {
		const field = document.createElement( 'textarea' );
		field.value = text;
		document.body.appendChild( field );
		field.select();
		try {
			document.execCommand( 'copy' );
		} catch {
			// The text stays selected for the owner to copy.
		}
	}

	function copyText( text, button ) {
		const done = () => {
			button.textContent = config.copied;
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard
				.writeText( text )
				.then( done, () => selectText( text ) );
		} else {
			selectText( text );
		}
	}

	function initAction( button ) {
		button.addEventListener( 'click', function () {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( button.getAttribute( 'data-confirm' ) ) ) {
				return;
			}
			const action = button.getAttribute( 'data-perftitle-action' );
			const id = button.getAttribute( 'data-id' );
			const box = button.closest( 'p' ).nextElementSibling;
			const buttons = Array.from(
				document.querySelectorAll( '[data-perftitle-action]' )
			);
			const path = NS + '/tests/' + id;
			showError( box, null );
			setBusy( buttons, true );
			const request =
				'delete' === action
					? { path, method: 'DELETE' }
					: { path: path + '/' + action, method: 'POST' };
			api( request )
				.then( function () {
					window.location.href = config.listUrl;
				} )
				.catch( function ( error ) {
					showError( box, error );
					setBusy( buttons, false );
				} );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		const form = document.getElementById( 'perftitle-form' );
		if ( form && api ) {
			initForm( form );
		}
		document
			.querySelectorAll( '[data-perftitle-action]' )
			.forEach( initAction );
		document
			.querySelectorAll( '[data-perftitle-copy]' )
			.forEach( function ( button ) {
				button.addEventListener( 'click', function () {
					copyText(
						button.getAttribute( 'data-perftitle-copy' ),
						button
					);
				} );
			} );
	} );
} )();
