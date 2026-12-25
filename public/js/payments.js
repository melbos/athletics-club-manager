/**
 * Payments screen: choosing a member fills in the amount of their fee.
 */
( () => {
	const member = document.getElementById( 'athclub-user' );
	const amount = document.getElementById( 'athclub-amount' );
	if ( ! member || ! amount ) {
		return;
	}
	member.addEventListener( 'change', () => {
		const fee = member.selectedOptions[ 0 ]?.dataset.fee;
		if ( fee ) {
			amount.value = Number( fee ).toFixed( 2 ).replace( '.', ',' );
		}
	} );
} )();
