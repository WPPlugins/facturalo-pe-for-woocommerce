/**
 * "Issue now" button in the Facturalo.pe box of the order screen.
 */
( function () {
	const button = document.getElementById( 'facturalo-wc-retry' );
	const config = window.facturaloWcOrder;

	if ( ! button || ! config ) {
		return;
	}

	const label = button.textContent;

	button.addEventListener( 'click', function () {
		const data = new FormData();
		data.append( 'action', 'facturalo_wc_retry' );
		data.append( 'order', button.dataset.order );
		data.append( 'nonce', button.dataset.nonce );

		button.disabled = true;
		button.textContent = config.i18n.working;

		fetch( config.ajaxUrl, {
			method: 'POST',
			body: data,
			credentials: 'same-origin',
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				window.alert( result && result.data ? result.data : config.i18n.done );
				window.location.reload();
			} )
			.catch( function () {
				button.disabled = false;
				button.textContent = label;
				window.alert( config.i18n.failed );
			} );
	} );
} )();
