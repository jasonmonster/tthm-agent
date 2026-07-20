/**
 * TTHM Agent — public chat widget (vanilla JS, no build step).
 *
 * Server-side proxy handles all API calls; this file only renders the UI and
 * talks to /wp-json/tthm-agent/v1/{session,chat}. The session token lives in
 * sessionStorage so the conversation persists across page navigation and
 * resets when the tab closes, per spec.
 */
( function () {
	'use strict';

	var cfg = window.TTHMAgent;
	if ( ! cfg || ! cfg.restBase ) {
		return;
	}

	var STORE_TOKEN = 'tthm_agent_session';
	var STORE_LOG = 'tthm_agent_log';

	var root = document.getElementById( 'tthm-agent-root' );
	if ( ! root ) {
		return;
	}

	var state = {
		open: false,
		sending: false,
		token: '',
		started: false
	};

	var els = {};

	/* ------------------------------------------------------------------ */
	/* Storage helpers (fail-safe if storage is unavailable)              */
	/* ------------------------------------------------------------------ */

	function storeGet( key ) {
		try {
			return window.sessionStorage.getItem( key );
		} catch ( e ) {
			return null;
		}
	}
	function storeSet( key, val ) {
		try {
			window.sessionStorage.setItem( key, val );
		} catch ( e ) {}
	}

	function loadLog() {
		var raw = storeGet( STORE_LOG );
		if ( ! raw ) {
			return [];
		}
		try {
			var parsed = JSON.parse( raw );
			return Array.isArray( parsed ) ? parsed : [];
		} catch ( e ) {
			return [];
		}
	}
	function saveLog( log ) {
		storeSet( STORE_LOG, JSON.stringify( log.slice( -60 ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* DOM construction                                                   */
	/* ------------------------------------------------------------------ */

	function svgChat() {
		return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H8l-5 4V6a2 2 0 0 1 2-2z"/></svg>';
	}
	function svgClose() {
		return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18.3 5.71 12 12l6.3 6.29-1.42 1.42L10.59 13.4 4.29 19.7 2.88 18.3 9.17 12 2.88 5.71 4.29 4.29l6.3 6.3 6.29-6.3z"/></svg>';
	}

	function build() {
		if ( cfg.accent ) {
			root.style.setProperty( '--tthm-accent', cfg.accent );
		}

		// Launcher.
		els.launcher = document.createElement( 'button' );
		els.launcher.type = 'button';
		els.launcher.className = 'tthm-agent-launcher';
		els.launcher.setAttribute( 'aria-label', cfg.strings.launcher );
		els.launcher.setAttribute( 'aria-expanded', 'false' );
		els.launcher.innerHTML = svgChat();
		els.launcher.addEventListener( 'click', toggle );

		// Panel.
		els.panel = document.createElement( 'div' );
		els.panel.className = 'tthm-agent-panel';
		els.panel.setAttribute( 'role', 'dialog' );
		els.panel.setAttribute( 'aria-modal', 'false' );
		els.panel.setAttribute( 'aria-label', cfg.title || 'Chat' );
		els.panel.hidden = true;

		// Header.
		var header = document.createElement( 'div' );
		header.className = 'tthm-agent-header';
		var h2 = document.createElement( 'h2' );
		h2.textContent = cfg.title || 'Chat';
		var closeBtn = document.createElement( 'button' );
		closeBtn.type = 'button';
		closeBtn.className = 'tthm-agent-close';
		closeBtn.setAttribute( 'aria-label', cfg.strings.close );
		closeBtn.innerHTML = svgClose();
		closeBtn.addEventListener( 'click', close );
		header.appendChild( h2 );
		header.appendChild( closeBtn );

		// Messages.
		els.messages = document.createElement( 'div' );
		els.messages.className = 'tthm-agent-messages';
		els.messages.setAttribute( 'role', 'log' );
		els.messages.setAttribute( 'aria-live', 'polite' );
		els.messages.setAttribute( 'aria-atomic', 'false' );

		// Composer.
		var composer = document.createElement( 'form' );
		composer.className = 'tthm-agent-composer';
		composer.addEventListener( 'submit', onSubmit );

		els.input = document.createElement( 'textarea' );
		els.input.className = 'tthm-agent-input';
		els.input.rows = 1;
		els.input.setAttribute( 'aria-label', cfg.strings.inputLabel );
		els.input.placeholder = cfg.strings.placeholder;
		els.input.addEventListener( 'keydown', onInputKey );
		els.input.addEventListener( 'input', autoGrow );

		els.send = document.createElement( 'button' );
		els.send.type = 'submit';
		els.send.className = 'tthm-agent-send';
		els.send.textContent = cfg.strings.send;

		composer.appendChild( els.input );
		composer.appendChild( els.send );

		var foot = document.createElement( 'div' );
		foot.className = 'tthm-agent-footnote';
		foot.textContent = 'TTHM · 303.813.0800';

		els.panel.appendChild( header );
		els.panel.appendChild( els.messages );
		els.panel.appendChild( composer );
		els.panel.appendChild( foot );

		root.appendChild( els.panel );
		root.appendChild( els.launcher );

		// Global escape handling.
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && state.open ) {
				close();
			}
		} );

		// Basic focus trap inside the panel.
		els.panel.addEventListener( 'keydown', trapFocus );
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                          */
	/* ------------------------------------------------------------------ */

	function addMessage( role, text, persist ) {
		var div = document.createElement( 'div' );
		div.className = 'tthm-agent-msg ' + ( 'user' === role ? 'tthm-agent-msg-user' : 'tthm-agent-msg-bot' );
		div.textContent = text; // textContent prevents any HTML injection.
		els.messages.appendChild( div );
		els.messages.scrollTop = els.messages.scrollHeight;

		if ( persist !== false ) {
			var log = loadLog();
			log.push( { role: role, text: text } );
			saveLog( log );
		}
	}

	function showTyping() {
		hideTyping();
		els.typing = document.createElement( 'div' );
		els.typing.className = 'tthm-agent-typing';
		els.typing.setAttribute( 'aria-label', cfg.strings.typing );
		els.typing.innerHTML = '<span></span><span></span><span></span>';
		els.messages.appendChild( els.typing );
		els.messages.scrollTop = els.messages.scrollHeight;
	}
	function hideTyping() {
		if ( els.typing && els.typing.parentNode ) {
			els.typing.parentNode.removeChild( els.typing );
		}
		els.typing = null;
	}

	function autoGrow() {
		els.input.style.height = 'auto';
		els.input.style.height = Math.min( els.input.scrollHeight, 120 ) + 'px';
	}

	/* ------------------------------------------------------------------ */
	/* Behavior                                                           */
	/* ------------------------------------------------------------------ */

	function toggle() {
		state.open ? close() : open();
	}

	function open() {
		state.open = true;
		els.panel.hidden = false;
		els.launcher.setAttribute( 'aria-expanded', 'true' );

		if ( ! state.started ) {
			hydrate();
			state.started = true;
		}
		window.setTimeout( function () {
			els.input.focus();
		}, 30 );
	}

	function close() {
		state.open = false;
		els.panel.hidden = true;
		els.launcher.setAttribute( 'aria-expanded', 'false' );
		els.launcher.focus();
	}

	function hydrate() {
		var log = loadLog();
		if ( log.length ) {
			log.forEach( function ( m ) {
				addMessage( m.role, m.text, false );
			} );
		} else if ( cfg.greeting ) {
			addMessage( 'bot', cfg.greeting, true );
		}
		state.token = storeGet( STORE_TOKEN ) || '';
	}

	function ensureSession() {
		if ( state.token ) {
			return Promise.resolve( state.token );
		}
		return fetch( cfg.restBase + '/session', {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: '{}'
		} ).then( function ( r ) {
			return r.json();
		} ).then( function ( res ) {
			if ( res && res.session_token ) {
				state.token = res.session_token;
				storeSet( STORE_TOKEN, state.token );
			}
			return state.token;
		} );
	}

	function onSubmit( e ) {
		e.preventDefault();
		submit();
	}

	function onInputKey( e ) {
		if ( 'Enter' === e.key && ! e.shiftKey ) {
			e.preventDefault();
			submit();
		}
	}

	function submit() {
		if ( state.sending ) {
			return;
		}
		var text = ( els.input.value || '' ).trim();
		if ( ! text ) {
			return;
		}

		addMessage( 'user', text, true );
		els.input.value = '';
		autoGrow();
		state.sending = true;
		els.send.disabled = true;
		showTyping();

		ensureSession().then( function ( token ) {
			if ( ! token ) {
				throw new Error( 'no-session' );
			}
			return fetch( cfg.restBase + '/chat', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce
				},
				body: JSON.stringify( { session_token: token, message: text } )
			} );
		} ).then( function ( r ) {
			return r.json();
		} ).then( function ( res ) {
			hideTyping();
			var reply = ( res && res.reply ) ? res.reply : cfg.strings.error;
			addMessage( 'bot', reply, true );
		} ).catch( function () {
			hideTyping();
			addMessage( 'bot', cfg.strings.error, true );
		} ).finally( function () {
			state.sending = false;
			els.send.disabled = false;
			els.input.focus();
		} );
	}

	function trapFocus( e ) {
		if ( 'Tab' !== e.key ) {
			return;
		}
		var focusable = els.panel.querySelectorAll( 'button, textarea, [href], input, select, [tabindex]:not([tabindex="-1"])' );
		if ( ! focusable.length ) {
			return;
		}
		var first = focusable[ 0 ];
		var last = focusable[ focusable.length - 1 ];
		if ( e.shiftKey && document.activeElement === first ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && document.activeElement === last ) {
			e.preventDefault();
			first.focus();
		}
	}

	/* ------------------------------------------------------------------ */

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', build );
	} else {
		build();
	}
} )();
