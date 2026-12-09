/* LogsPress admin: "Send test alert" button. */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var button = document.getElementById( 'logspress-test-alert' );
		var output = document.getElementById( 'logspress-test-result' );

		if ( ! button || ! output || ! window.LogsPress ) {
			return;
		}

		var i18n = window.LogsPress.i18n;

		button.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			button.disabled = true;
			output.textContent = i18n.sending;

			var body = new FormData();
			body.append( 'action', 'logspress_test_alert' );
			body.append( 'nonce', window.LogsPress.nonce );

			fetch( window.LogsPress.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( result ) {
					if ( ! result || ! result.success ) {
						throw new Error( 'failed' );
					}
					var data = result.data;
					var parts = [ data.email ? i18n.emailOk : i18n.emailFail ];

					if ( null === data.webhook ) {
						parts.push( i18n.webhookNone );
					} else {
						parts.push( data.webhook ? i18n.webhookOk : i18n.webhookFail );
					}
					output.textContent = parts.join( ' · ' );
				} )
				.catch( function () {
					output.textContent = i18n.failed;
				} )
				.then( function () {
					button.disabled = false;
				} );
		} );
	} );
} )();
