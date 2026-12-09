/* global wfjdlSettings */
( function () {
	'use strict';

	var button = document.getElementById( 'wfjdl-test-connection' );
	var result = document.getElementById( 'wfjdl-test-connection-result' );

	if ( ! button || ! result || 'undefined' === typeof wfjdlSettings ) {
		return;
	}

	button.addEventListener( 'click', function () {
		var body = new FormData();
		body.append( 'action', wfjdlSettings.action );
		body.append( 'nonce', wfjdlSettings.nonce );

		button.disabled = true;
		result.textContent = wfjdlSettings.testing;
		result.style.color = '';

		fetch( wfjdlSettings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				result.textContent = json && json.data && json.data.message ? json.data.message : wfjdlSettings.failed;
				result.style.color = json && json.success ? '#007017' : '#b32d2e';
			} )
			.catch( function () {
				result.textContent = wfjdlSettings.failed;
				result.style.color = '#b32d2e';
			} )
			.finally( function () {
				button.disabled = false;
			} );
	} );
}() );
