/* F11: the daily charts of a finished test (SPEC §8 F11). Inline SVG, no library; the numbers come from POST /tests/<id>/chart. */
( function () {
	const api = window.wp && window.wp.apiFetch;
	const config = window.perftitleScreen || {};
	const SVG = 'http://www.w3.org/2000/svg';
	const COUNTED = '#2271b1';
	const GREY = '#dcdcde';
	const WIDTH = 600;
	const HEIGHT = 160;
	const CAPTION =
		'Daily numbers as Search Console reports them. ' +
		'The days between the two periods are not counted. ' +
		'Google chooses the title it shows in results and may have shown another.';

	function el( name, attrs, text ) {
		const node = document.createElementNS( SVG, name );
		Object.keys( attrs ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function html( name, text ) {
		const node = document.createElement( name );
		node.textContent = text || '';
		return node;
	}

	function greyRuns( days ) {
		const out = [];
		days.forEach( function ( day, index ) {
			if ( day.counted ) {
				return;
			}
			const last = out[ out.length - 1 ];
			if ( last && last.end === index - 1 ) {
				last.end = index;
			} else {
				out.push( { start: index, end: index } );
			}
		} );
		return out;
	}

	function describe( days ) {
		const grey = days.filter( function ( day ) {
			return ! day.counted;
		} );
		let text = 'Daily click-through rate from ' + days[ 0 ].date;
		text += ' to ' + days[ days.length - 1 ].date;
		if ( grey.length ) {
			text += '; the days from ' + grey[ 0 ].date;
			text += ' to ' + grey[ grey.length - 1 ].date + ' are not counted';
		}
		return text;
	}

	function bars( svg, days, key ) {
		const step = WIDTH / days.length;
		const rates = days.map( function ( day ) {
			return day[ key ].ctr || 0;
		} );
		const max = Math.max( 0, ...rates );
		days.forEach( function ( day, index ) {
			if ( ! day[ key ].impressions || ! max ) {
				return;
			}
			const height = ( day[ key ].ctr / max ) * ( HEIGHT - 40 );
			svg.appendChild(
				el( 'rect', {
					x: index * step + 1,
					y: HEIGHT - 20 - height,
					width: Math.max( step - 2, 1 ),
					height,
					fill: COUNTED,
				} )
			);
		} );
	}

	function drawing( days, key, heading ) {
		const svg = el( 'svg', {
			role: 'img',
			viewBox: '0 0 ' + WIDTH + ' ' + HEIGHT,
			width: '100%',
		} );
		svg.appendChild( el( 'title', {}, heading ) );
		svg.appendChild( el( 'desc', {}, describe( days ) ) );
		const step = WIDTH / days.length;
		greyRuns( days ).forEach( function ( run ) {
			svg.appendChild(
				el( 'rect', {
					x: run.start * step,
					y: 0,
					width: ( run.end - run.start + 1 ) * step,
					height: HEIGHT - 20,
					fill: GREY,
				} )
			);
			const label = { x: run.start * step + 4, y: 14, fill: '#1d2327' };
			svg.appendChild( el( 'text', label, 'not counted' ) );
		} );
		bars( svg, days, key );
		return svg;
	}

	function cells( parent, tag, values ) {
		const row = html( 'tr' );
		values.forEach( function ( value ) {
			row.appendChild( html( tag, String( value ) ) );
		} );
		parent.appendChild( row );
	}

	function table( days, key ) {
		const details = html( 'details' );
		details.appendChild( html( 'summary', 'Numbers' ) );
		const tbl = html( 'table' );
		tbl.className = 'widefat striped';
		const head = html( 'thead' );
		cells( head, 'th', [ 'Day', 'Clicks', 'Impressions' ] );
		tbl.appendChild( head );
		const body = html( 'tbody' );
		days.forEach( function ( day ) {
			const numbers = day[ key ];
			cells( body, 'td', [
				day.date,
				numbers.clicks,
				numbers.impressions,
			] );
		} );
		tbl.appendChild( body );
		details.appendChild( tbl );
		return details;
	}

	function show( area, series ) {
		area.textContent = '';
		area.appendChild( html( 'p', CAPTION ) );
		const charts = [
			[ 'page', 'This page: daily click-through rate' ],
			[ 'rest', 'Rest of the site: daily click-through rate' ],
		];
		charts.forEach( function ( chart ) {
			area.appendChild( html( 'h3', chart[ 1 ] ) );
			area.appendChild( drawing( series.days, chart[ 0 ], chart[ 1 ] ) );
			area.appendChild( table( series.days, chart[ 0 ] ) );
		} );
	}

	function fail( area, button, error ) {
		let box = area.querySelector( '.notice-error' );
		if ( ! box ) {
			box = html( 'div' );
			box.className = 'notice notice-error inline';
			box.appendChild( html( 'p' ) );
			area.appendChild( box );
		}
		box.querySelector( 'p' ).textContent =
			( error && error.message ) || config.error;
		button.disabled = false;
		button.textContent = 'Show daily numbers';
	}

	document.addEventListener( 'click', function ( event ) {
		const target = event.target;
		const button =
			target.closest && target.closest( '[data-perftitle-chart-button]' );
		if ( ! button || ! api ) {
			return;
		}
		const area = button.closest( '[data-perftitle-chart]' );
		button.disabled = true;
		button.textContent = 'Loading…';
		api( {
			path: '/performant-title/v1/tests/' + area.dataset.id + '/chart',
			method: 'POST',
		} )
			.then( function ( series ) {
				show( area, series );
			} )
			.catch( function ( error ) {
				fail( area, button, error );
			} );
	} );
} )();
