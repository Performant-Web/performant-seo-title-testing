/* The screen (SPEC §8 F1, F2, F6): calls the REST routes and reloads. Everything shown is rendered by the server. */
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

		return reset;
	}

	// SPEC §8 F10: the pages with the most clicks. Nothing is stored; the button fills the form's address.
	function initFind( box, reset ) {
		const button = box.querySelector( '[data-perftitle-find-button]' );
		const notice = box.querySelector( '[data-perftitle-find-notice]' );
		const result = box.querySelector( '[data-perftitle-find-result]' );
		const address = document.getElementById( 'perftitle-page' );
		const text = ( tag, content ) => {
			const element = document.createElement( tag );
			element.textContent = content;
			return element;
		};

		function row( item ) {
			const tr = document.createElement( 'tr' );
			const link = text( 'a', item.headline );
			link.href = item.url;
			link.target = '_blank';
			link.rel = 'noopener';
			const use = text( 'button', config.usePage );
			use.type = 'button';
			use.className = 'button';
			use.addEventListener( 'click', function () {
				address.value = item.url;
				reset();
				address.focus();
			} );
			const cells = [
				link,
				item.clicks.toLocaleString(),
				item.impressions.toLocaleString(),
				use,
			];
			cells.forEach( function ( content ) {
				const td = document.createElement( 'td' );
				td.append( content );
				tr.append( td );
			} );
			return tr;
		}

		function show( found ) {
			if ( ! found.pages.length ) {
				const none = found.listed
					? config.findSome.replace( '%d', found.listed )
					: config.findNone;
				result.append( text( 'p', none ) );
				return;
			}
			const table = document.createElement( 'table' );
			table.className = 'widefat striped';
			const head = document.createElement( 'tr' );
			[ config.colPage, config.colClicks, config.colImpr, '' ].forEach(
				function ( label ) {
					head.append( text( 'th', label ) );
				}
			);
			const thead = document.createElement( 'thead' );
			thead.append( head );
			const tbody = document.createElement( 'tbody' );
			found.pages.forEach( ( item ) => tbody.append( row( item ) ) );
			table.append( thead, tbody );
			result.append( text( 'p', config.findIntro ), table );
		}

		button.addEventListener( 'click', function () {
			showError( notice, null );
			result.textContent = '';
			button.disabled = true;
			button.textContent = config.looking;
			post( '/pages/find', {} )
				.then( show )
				.catch( ( error ) => showError( notice, error ) )
				.finally( function () {
					button.disabled = false;
					button.textContent = config.findPages;
				} );
		} );
		box.hidden = false;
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

	// Check now / Check title (F4): start the run, poll /status every 2 seconds, reload when it ends.
	function initCheck( button ) {
		const wrap = button.parentNode;
		const progress = wrap.querySelector( '[data-perftitle-checking]' );
		if ( ! progress ) {
			// The form's "Check page" button: initForm owns it.
			return;
		}
		const cancel = wrap.querySelector( '[data-perftitle-cancel]' );
		const box = wrap.nextElementSibling;
		const reload = () => window.location.reload();
		const show = ( running ) => {
			button.disabled = running;
			progress.hidden = ! running;
		};
		function poll() {
			api( { path: NS + '/status' } )
				.then( function ( result ) {
					if ( result.check && result.check.running ) {
						window.setTimeout( poll, 2000 );
					} else {
						reload();
					}
				} )
				.catch( ( error ) => {
					show( false );
					showError( box, error );
				} );
		}
		button.addEventListener( 'click', function () {
			showError( box, null );
			show( true );
			post( '/check', {} )
				.then( poll )
				.catch( ( error ) => {
					show( false );
					showError( box, error );
				} );
		} );
		cancel.addEventListener( 'click', function () {
			post( '/check/cancel', {} )
				.then( reload )
				.catch( ( error ) => showError( box, error ) );
		} );
	}

	// The Google tab (F1): Connect, the pick, Retry and Disconnect. Each success reloads the tab.
	function initGoogle( root ) {
		const field = ( selector ) => root.querySelector( selector );
		const buttons = Array.from( root.querySelectorAll( 'button' ) );
		const reload = () => {
			window.location.href = config.googleUrl;
		};
		const fail = function ( button, error ) {
			const box = button.parentNode.querySelector(
				'[data-perftitle-google-error]'
			);
			box.textContent = message( error );
			setBusy( buttons, false );
		};
		const send = function ( button, request, after ) {
			setBusy( buttons, true );
			api( request )
				.then( reload )
				.catch( ( error ) =>
					after ? after() : fail( button, error )
				);
		};

		const connect = field( '[data-perftitle-connect]' );
		const file = field( '#perftitle-key-file' );
		let fileText = '';
		if ( file ) {
			file.addEventListener( 'change', function () {
				fileText = '';
				const chosen = file.files && file.files[ 0 ];
				if ( ! chosen ) {
					return;
				}
				if ( chosen.size > 16384 ) {
					fail( connect, { message: config.tooBig } );
					file.value = '';
					return;
				}
				const reader = new window.FileReader();
				reader.onload = () => {
					fileText = String( reader.result );
				};
				reader.readAsText( chosen );
			} );
		}
		if ( connect ) {
			connect.addEventListener( 'click', function () {
				const pasted = field( '#perftitle-key' ).value.trim();
				send( connect, {
					path: NS + '/google/key',
					method: 'POST',
					data: { key: pasted || fileText },
				} );
			} );
		}

		const use = field( '[data-perftitle-use]' );
		if ( use ) {
			use.addEventListener( 'click', function () {
				const site = field( 'input[name="perftitle-site"]:checked' );
				if ( site ) {
					send( use, {
						path: NS + '/google/property',
						method: 'POST',
						data: { siteUrl: site.value },
					} );
				}
			} );
		}

		const retry = field( '[data-perftitle-retry]' );
		if ( retry ) {
			// A failed step 4 is stored too, so the reloaded tab shows its message.
			retry.addEventListener( 'click', () =>
				send( retry, { path: NS + '/google/properties' }, reload )
			);
		}

		const disconnect = field( '[data-perftitle-disconnect]' );
		if ( disconnect ) {
			disconnect.addEventListener( 'click', function () {
				const question = disconnect.getAttribute( 'data-confirm' );
				// eslint-disable-next-line no-alert
				if ( question && ! window.confirm( question ) ) {
					return;
				}
				send( disconnect, {
					path: NS + '/google/key',
					method: 'DELETE',
				} );
			} );
		}
	}

	// A settings tickbox (Keep data, Email me): save on change; on failure show why and put the box back.
	function initSetting( box, key, saved, notice ) {
		box.addEventListener( 'change', function () {
			showError( notice, null );
			saved.hidden = true;
			api( {
				path: NS + '/settings',
				method: 'POST',
				data: { [ key ]: box.checked },
			} ).then(
				function () {
					saved.hidden = false;
				},
				function ( error ) {
					box.checked = ! box.checked;
					showError( notice, error );
				}
			);
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		const keep = document.querySelector( '[data-perftitle-keep]' );
		if ( keep && api ) {
			initSetting(
				keep,
				'keep_data',
				document.querySelector( '[data-perftitle-saved]' ),
				document.querySelector( '[data-perftitle-foot-notice]' )
			);
		}
		const email = document.querySelector( '[data-perftitle-email]' );
		if ( email && api ) {
			initSetting(
				email,
				'email_finished',
				document.querySelector( '[data-perftitle-email-saved]' ),
				document.querySelector( '[data-perftitle-email-notice]' )
			);
		}
		document
			.querySelectorAll( '[data-perftitle-copy-field]' )
			.forEach( function ( button ) {
				button.addEventListener( 'click', function () {
					const field = document.getElementById(
						button.getAttribute( 'data-perftitle-copy-field' )
					);
					field.select();
					copyText( field.value, button );
				} );
			} );
		const google = document.querySelector( '[data-perftitle-google]' );
		if ( google && api ) {
			initGoogle( google );
		}
		const form = document.getElementById( 'perftitle-form' );
		if ( form && api ) {
			const reset = initForm( form );
			const find = document.querySelector( '[data-perftitle-find]' );
			if ( find ) {
				initFind( find, reset );
			}
		}
		document
			.querySelectorAll( '[data-perftitle-action]' )
			.forEach( initAction );
		document
			.querySelectorAll( '[data-perftitle-check]' )
			.forEach( initCheck );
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
