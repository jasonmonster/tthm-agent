/**
 * TTHM Agent — internal Sales Tool.
 *
 * Talks to /wp-json/tthm-agent/v1/internal/query via wp.apiFetch, keeping a
 * session token for multi-turn continuity. Two modes: "ask" and "draft".
 */
( function () {
	'use strict';

	var cfg = window.TTHMAgentSalesTool || {};
	var sessionToken = '';

	function el( id ) {
		return document.getElementById( id );
	}

	function currentMode() {
		var checked = document.querySelector( 'input[name="tthm_mode"]:checked' );
		return checked ? checked.value : 'ask';
	}

	function scrollThread( thread ) {
		thread.scrollTop = thread.scrollHeight;
		window.scrollTo( { top: document.body.scrollHeight, behavior: 'smooth' } );
	}

	function appendEntry( thread, cls, label, text ) {
		var entry = document.createElement( 'div' );
		entry.className = 'tthm-tool-entry ' + cls;

		var lab = document.createElement( 'div' );
		lab.className = 'tthm-tool-label';
		lab.textContent = label;
		entry.appendChild( lab );

		var body = document.createElement( 'div' );
		body.className = 'tthm-tool-answer';
		body.textContent = text;
		entry.appendChild( body );

		thread.appendChild( entry );
		return entry;
	}

	function send() {
		var input = el( 'tthm_tool_input' );
		var thread = el( 'tthm_tool_thread' );
		var spinner = el( 'tthm_tool_spinner' );
		var button = el( 'tthm_tool_send' );

		var message = ( input.value || '' ).trim();
		if ( ! message ) {
			input.focus();
			return;
		}
		var mode = currentMode();

		appendEntry(
			thread,
			'tthm-tool-q',
			mode === 'draft' ? 'Prospect question' : 'Your question',
			message
		);
		input.value = '';
		spinner.classList.add( 'is-active' );
		button.disabled = true;

		if ( ! window.wp || ! window.wp.apiFetch ) {
			appendEntry( thread, 'is-error', 'Error', 'apiFetch is unavailable.' );
			spinner.classList.remove( 'is-active' );
			button.disabled = false;
			return;
		}

		window.wp.apiFetch( {
			url: cfg.restUrl,
			method: 'POST',
			headers: { 'X-WP-Nonce': cfg.nonce },
			data: {
				message: message,
				mode: mode,
				session_token: sessionToken
			}
		} ).then( function ( res ) {
			if ( res && res.session_token ) {
				sessionToken = res.session_token;
			}
			var cls = res && res.error ? 'is-error' : '';
			appendEntry( thread, cls, mode === 'draft' ? 'Suggested reply' : 'Answer', ( res && res.reply ) || 'No response.' );
			scrollThread( thread );
		} ).catch( function ( err ) {
			var msg = ( err && err.message ) ? err.message : 'Request failed.';
			appendEntry( thread, 'is-error', 'Error', msg );
		} ).finally( function () {
			spinner.classList.remove( 'is-active' );
			button.disabled = false;
			input.focus();
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var button = el( 'tthm_tool_send' );
		var reset = el( 'tthm_tool_new' );
		var input = el( 'tthm_tool_input' );
		if ( ! button || ! input ) {
			return;
		}

		button.addEventListener( 'click', send );

		// Cmd/Ctrl+Enter to send.
		input.addEventListener( 'keydown', function ( e ) {
			if ( ( e.metaKey || e.ctrlKey ) && e.key === 'Enter' ) {
				e.preventDefault();
				send();
			}
		} );

		if ( reset ) {
			reset.addEventListener( 'click', function () {
				sessionToken = '';
				el( 'tthm_tool_thread' ).innerHTML = '';
				input.value = '';
				input.focus();
			} );
		}
	} );
} )();
