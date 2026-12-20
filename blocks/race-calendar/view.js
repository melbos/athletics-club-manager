/**
 * Race calendar on the website: filters (search, month, open registration, my races) and the
 * member's "I'm going" button, which calls the REST API (POST/DELETE /races/<id>/signup).
 */
( () => {
	const norm = ( s ) => s.toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).replace( /đ/g, 'd' );

	// Texts come from data attributes on the calendar, translated in PHP.
	const fill = ( text, value ) => text.replace( /%[sd]/, value );
	const clubLine = ( root, race ) => {
		const labels = root.dataset;
		if ( ! race.club_count ) {
			return '';
		}
		if ( race.club_members?.length ) {
			return fill( labels.labelMembers, race.club_members.map( ( m ) => m.name + ( m.distance ? ` (${ m.distance })` : '' ) ).join( ', ' ) );
		}
		return fill( race.club_count === 1 ? labels.labelOne : labels.labelMany, race.club_count );
	};

	const init = ( root ) => {
		const races = [ ...root.querySelectorAll( '.js-race' ) ];
		const search = root.querySelector( '.js-race-search' );
		const month = root.querySelector( '.js-race-month' );
		const open = root.querySelector( '.js-race-open' );
		const mine = root.querySelector( '.js-race-mine' );
		const count = root.querySelector( '.js-race-count' );
		const none = root.querySelector( '.js-race-none' );

		const filter = () => {
			const q = norm( search?.value.trim() || '' );
			let shown = 0;
			races.forEach( ( li ) => {
				const section = li.closest( '.js-race-section' );
				const ok =
					( ! q || li.dataset.search.includes( q ) ) &&
					( ! month?.value || section.dataset.month === month.value ) &&
					( ! open?.checked || li.dataset.status === 'open' ) &&
					( ! mine?.checked || li.classList.contains( 'is-going' ) );
				li.hidden = ! ok;
				shown += ok ? 1 : 0;
			} );
			root.querySelectorAll( '.js-race-section' ).forEach( ( s ) => {
				s.hidden = ! s.querySelector( '.js-race:not([hidden])' );
			} );
			if ( count ) {
				count.textContent = shown;
			}
			if ( none ) {
				none.hidden = shown > 0;
			}
		};
		[ search, month, open, mine ].forEach( ( el ) => el?.addEventListener( 'input', filter ) );

		root.addEventListener( 'click', async ( event ) => {
			const button = event.target.closest( '.js-race-go' );
			if ( ! button ) {
				return;
			}
			const li = button.closest( '.js-race' );
			const going = button.getAttribute( 'aria-pressed' ) === 'true';
			const distance = li.querySelector( '.js-race-distance' )?.value || li.querySelector( '.c-race-calendar__distance' )?.textContent || '';
			button.disabled = true;
			try {
				const response = await fetch( root.dataset.api + li.dataset.id + '/signup', {
					method: going ? 'DELETE' : 'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': root.dataset.nonce },
					credentials: 'same-origin',
					body: going ? undefined : JSON.stringify( { distance } ),
				} );
				const race = await response.json();
				if ( ! response.ok ) {
					throw new Error( race.message || response.statusText );
				}
				const now = !! race.my_signup;
				button.setAttribute( 'aria-pressed', now ? 'true' : 'false' );
				button.textContent = now ? button.dataset.labelGoing : button.dataset.labelGo;
				li.classList.toggle( 'is-going', now );
				const club = li.querySelector( '.js-race-club' );
				club.textContent = clubLine( root, race );
				club.hidden = ! race.club_count;
			} catch ( error ) {
				// eslint-disable-next-line no-alert -- the member must know it did not work.
				window.alert( fill( root.dataset.labelError, error.message ) );
			} finally {
				button.disabled = false;
			}
		} );
	};

	const start = () => document.querySelectorAll( '.js-race-calendar' ).forEach( init );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
