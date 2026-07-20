/**
 * TTHM Agent — general admin JS.
 *
 * Lead status changes and CSV export use standard form posts, so this file
 * stays intentionally small. It dismisses transient notices and is a hook
 * point for future REST-driven admin features (config in window.TTHMAgentAdmin).
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		// Placeholder for future enhancements. The object is available as
		// window.TTHMAgentAdmin ({ restUrl, nonce }) when REST calls are needed.
	} );
} )();
