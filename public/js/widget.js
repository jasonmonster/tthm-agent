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
	var STORE_NONCE = 'tthm_agent_nonce';

	var root = document.getElementById( 'tthm-agent-root' );
	if ( ! root ) {
		return;
	}

	var state = {
		open: false,
		sending: false,
		token: '',
		// The nonce printed into the page is only good until the page's cached
		// HTML outlives it. Prefer one the server minted for this session.
		nonce: '',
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
	function storeRemove( key ) {
		try {
			window.sessionStorage.removeItem( key );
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
	function svgRestart() {
		return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5V1.5L7.5 6 12 10.5V7a5 5 0 1 1-5 5H5a7 7 0 1 0 7-7z"/></svg>';
	}

	/**
	 * Read a localized string, falling back to English.
	 *
	 * Keeps the widget working if a browser has cached localize data from a
	 * build that predates a newly added string.
	 *
	 * @param {string} key      Key in cfg.strings.
	 * @param {string} fallback Default copy.
	 * @return {string}
	 */
	function str( key, fallback ) {
		return ( cfg.strings && cfg.strings[ key ] ) ? cfg.strings[ key ] : fallback;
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

		var actions = document.createElement( 'div' );
		actions.className = 'tthm-agent-header-actions';

		// Restart. Hidden until there is a conversation worth discarding.
		els.restart = document.createElement( 'button' );
		els.restart.type = 'button';
		els.restart.className = 'tthm-agent-iconbtn tthm-agent-restart';
		els.restart.setAttribute( 'aria-label', str( 'restart', 'Start a new chat' ) );
		els.restart.setAttribute( 'title', str( 'restart', 'Start a new chat' ) );
		els.restart.innerHTML = svgRestart();
		els.restart.hidden = true;
		els.restart.addEventListener( 'click', askRestart );

		var closeBtn = document.createElement( 'button' );
		closeBtn.type = 'button';
		closeBtn.className = 'tthm-agent-iconbtn tthm-agent-close';
		closeBtn.setAttribute( 'aria-label', cfg.strings.close );
		closeBtn.innerHTML = svgClose();
		closeBtn.addEventListener( 'click', close );

		actions.appendChild( els.restart );
		actions.appendChild( closeBtn );
		header.appendChild( h2 );
		header.appendChild( actions );

		// Messages.
		els.messages = document.createElement( 'div' );
		els.messages.className = 'tthm-agent-messages';
		els.messages.setAttribute( 'role', 'log' );
		els.messages.setAttribute( 'aria-live', 'polite' );
		els.messages.setAttribute( 'aria-atomic', 'false' );

		// Restart confirmation. Inline rather than a browser confirm() dialog,
		// which would block the page and read badly on mobile.
		els.confirm = document.createElement( 'div' );
		els.confirm.className = 'tthm-agent-confirm';
		els.confirm.hidden = true;

		var confirmText = document.createElement( 'p' );
		confirmText.className = 'tthm-agent-confirm-text';
		confirmText.textContent = str( 'restartConfirm', 'Start a new chat? This clears the conversation above.' );

		var confirmActions = document.createElement( 'div' );
		confirmActions.className = 'tthm-agent-confirm-actions';

		els.confirmCancel = document.createElement( 'button' );
		els.confirmCancel.type = 'button';
		els.confirmCancel.className = 'tthm-agent-btn tthm-agent-btn-ghost';
		els.confirmCancel.textContent = str( 'cancel', 'Cancel' );
		els.confirmCancel.addEventListener( 'click', hideRestartConfirm );

		els.confirmGo = document.createElement( 'button' );
		els.confirmGo.type = 'button';
		els.confirmGo.className = 'tthm-agent-btn tthm-agent-btn-solid';
		els.confirmGo.textContent = str( 'restartGo', 'Start new chat' );
		els.confirmGo.addEventListener( 'click', doRestart );

		confirmActions.appendChild( els.confirmCancel );
		confirmActions.appendChild( els.confirmGo );
		els.confirm.appendChild( confirmText );
		els.confirm.appendChild( confirmActions );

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
		els.panel.appendChild( els.confirm );
		els.panel.appendChild( composer );
		els.panel.appendChild( foot );

		root.appendChild( els.panel );
		root.appendChild( els.launcher );

		// Global escape handling. Escape backs out of the restart prompt first.
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' !== e.key || ! state.open ) {
				return;
			}
			if ( els.confirm && ! els.confirm.hidden ) {
				hideRestartConfirm();
				return;
			}
			close();
		} );

		// Basic focus trap inside the panel.
		els.panel.addEventListener( 'keydown', trapFocus );
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Recognizes markdown links, **bold**, bare URLs, and US-style phone
	 * numbers in a plain-text reply and turns them into real elements.
	 *
	 * Deliberately not innerHTML with a regex-built string: every fragment is
	 * appended as a text node, and only the specific tokens matched below ever
	 * become an element, with href/textContent set as properties rather than
	 * parsed markup. That keeps this exactly as safe against injection as the
	 * plain textContent it replaces, from either the model or the visitor's
	 * own typed text.
	 *
	 * @param {HTMLElement} container Element to fill.
	 * @param {string}      text      Raw message text.
	 */
	var RICH_TEXT_RE = /\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)|\*\*([^*\n]+)\*\*|(https?:\/\/[^\s<>"')\]]+)|(\(?\d{3}\)?[-.\s]\d{3}[-.\s]\d{4})/g;

	function appendLink( container, label, url ) {
		var a = document.createElement( 'a' );
		a.href = url;
		a.target = '_blank';
		a.rel = 'noopener noreferrer';
		a.textContent = label;
		container.appendChild( a );
	}

	function appendPhoneLink( container, phone ) {
		var a = document.createElement( 'a' );
		a.href = 'tel:' + phone.replace( /[^\d+]/g, '' );
		a.textContent = phone;
		container.appendChild( a );
	}

	function renderRichText( container, text ) {
		RICH_TEXT_RE.lastIndex = 0;
		var lastIndex = 0;
		var match;
		while ( ( match = RICH_TEXT_RE.exec( text ) ) !== null ) {
			if ( match.index > lastIndex ) {
				container.appendChild( document.createTextNode( text.slice( lastIndex, match.index ) ) );
			}
			if ( undefined !== match[ 1 ] ) {
				appendLink( container, match[ 1 ], match[ 2 ] );
			} else if ( undefined !== match[ 3 ] ) {
				var strong = document.createElement( 'strong' );
				strong.textContent = match[ 3 ];
				container.appendChild( strong );
			} else if ( undefined !== match[ 4 ] ) {
				appendLink( container, match[ 4 ], match[ 4 ] );
			} else if ( undefined !== match[ 5 ] ) {
				appendPhoneLink( container, match[ 5 ] );
			}
			lastIndex = RICH_TEXT_RE.lastIndex;
		}
		if ( lastIndex < text.length ) {
			container.appendChild( document.createTextNode( text.slice( lastIndex ) ) );
		}
	}

	function addMessage( role, text, persist ) {
		var div = document.createElement( 'div' );
		div.className = 'tthm-agent-msg ' + ( 'user' === role ? 'tthm-agent-msg-user' : 'tthm-agent-msg-bot' );
		renderRichText( div, text );
		els.messages.appendChild( div );
		els.messages.scrollTop = els.messages.scrollHeight;

		if ( persist !== false ) {
			var log = loadLog();
			log.push( { role: role, text: text } );
			saveLog( log );
		}

		syncRestart();
	}

	/**
	 * Show the restart control only once the visitor has actually said something.
	 * A greeting on its own is not a conversation worth offering to discard.
	 */
	function syncRestart() {
		if ( ! els.restart ) {
			return;
		}
		var hasTurn = loadLog().some( function ( m ) {
			return 'user' === m.role;
		} );
		els.restart.hidden = ! hasTurn;
		if ( ! hasTurn ) {
			hideRestartConfirm();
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
		// Hidden while the panel is open, not just re-styled: below the mobile
		// breakpoint the fullscreen panel and the fixed-position launcher used
		// to occupy the same corner, with the launcher pinned on top and
		// partly covering Send. There's no reason to show "open chat" while
		// chat is already open, on any viewport.
		els.launcher.hidden = true;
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
		if ( els.confirm ) {
			els.confirm.hidden = true;
		}
		els.launcher.hidden = false;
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
		state.nonce = storeGet( STORE_NONCE ) || '';
		syncRestart();
	}

	/* ------------------------------------------------------------------ */
	/* Restart                                                            */
	/* ------------------------------------------------------------------ */

	function askRestart() {
		if ( state.sending ) {
			return;
		}
		els.confirm.hidden = false;
		els.confirmGo.focus();
	}

	function hideRestartConfirm() {
		if ( ! els.confirm || els.confirm.hidden ) {
			return;
		}
		els.confirm.hidden = true;
		els.input.focus();
	}

	/**
	 * Drop the stored transcript and session token and start over.
	 *
	 * No page reload and no /session call here: the next message lazily creates
	 * the conversation, so abandoning a restart costs nothing server-side and
	 * does not spend one of the per-IP daily conversations.
	 */
	function doRestart() {
		storeRemove( STORE_TOKEN );
		storeRemove( STORE_LOG );
		storeRemove( STORE_NONCE );

		state.token = '';
		state.nonce = '';
		state.sending = false;

		hideTyping();
		els.confirm.hidden = true;
		els.send.disabled = false;
		els.input.value = '';
		autoGrow();

		while ( els.messages.firstChild ) {
			els.messages.removeChild( els.messages.firstChild );
		}

		if ( cfg.greeting ) {
			addMessage( 'bot', cfg.greeting, true );
		}

		syncRestart();
		els.input.focus();
	}

	/* ------------------------------------------------------------------ */
	/* Transport                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Report a failure to the console.
	 *
	 * Without this every failure looks identical in the UI: a nonce rejection, a
	 * rate limit, and a dead API all render the same sentence. The status and
	 * payload are what tell them apart.
	 *
	 * @param {string} what Short label.
	 * @param {*}      detail Anything worth seeing.
	 */
	function report( what, detail ) {
		if ( window.console && window.console.error ) {
			window.console.error( '[TTHM Agent] ' + what, detail );
		}
	}

	/**
	 * POST JSON and resolve with both the status and the parsed body.
	 *
	 * fetch().then( r => r.json() ) throws away the status, which is the single
	 * most useful thing when the server rejects a request.
	 *
	 * @param {string} path    Route path, e.g. '/chat'.
	 * @param {Object} payload Request body.
	 * @return {Promise<{status:number,body:Object}>}
	 */
	function currentNonce() {
		return state.nonce || cfg.nonce || '';
	}

	function setNonce( value ) {
		if ( ! value ) {
			return;
		}
		state.nonce = value;
		storeSet( STORE_NONCE, value );
	}

	function postJSON( path, payload ) {
		return fetch( cfg.restBase + path, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': currentNonce()
			},
			body: JSON.stringify( payload || {} )
		} ).then( function ( r ) {
			return r.json().catch( function () {
				return {};
			} ).then( function ( body ) {
				return { status: r.status, body: body || {} };
			} );
		} );
	}

	/**
	 * Fetch a fresh nonce without disturbing the conversation.
	 *
	 * @return {Promise}
	 */
	function refreshNonce() {
		return fetch( cfg.restBase + '/nonce', {
			method: 'GET',
			headers: { 'Content-Type': 'application/json' }
		} ).then( function ( r ) {
			return r.json().catch( function () {
				return {};
			} );
		} ).then( function ( body ) {
			setNonce( body && body.nonce );
		} ).catch( function ( err ) {
			report( 'could not refresh the nonce', err );
		} );
	}

	function ensureSession() {
		if ( state.token ) {
			return Promise.resolve( state.token );
		}
		return postJSON( '/session', {} ).then( function ( res ) {
			if ( res.body.session_token ) {
				state.token = res.body.session_token;
				storeSet( STORE_TOKEN, state.token );
				setNonce( res.body.nonce );
				return state.token;
			}
			report( 'could not start a session', res );
			var err = new Error( 'no-session' );
			// Carried through to the bubble so the visitor sees the real reason
			// (rate limited, nonce rejected) rather than a generic apology.
			err.tthmMessage = res.body.message || '';
			throw err;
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

		if ( els.confirm ) {
			els.confirm.hidden = true;
		}

		addMessage( 'user', text, true );
		els.input.value = '';
		autoGrow();
		state.sending = true;
		els.send.disabled = true;
		showTyping();

		ensureSession().then( function ( token ) {
			return postJSON( '/chat', { session_token: token, message: text } );
		} ).then( function ( res ) {
			// A rejected nonce almost always means this page came from a cache
			// and its nonce aged out inside the stored HTML. Take a fresh one and
			// send again, keeping the conversation rather than starting over.
			if ( 'tthm_bad_nonce' !== res.body.code ) {
				return res;
			}
			report( 'nonce rejected, refreshing it', res );
			return refreshNonce().then( function () {
				return postJSON( '/chat', { session_token: state.token, message: text } );
			} );
		} ).then( function ( res ) {
			// The conversation row this token pointed at is gone (purged table,
			// stale tab). Drop the token, take a fresh one, and send once more
			// so the visitor never has to know it happened.
			if ( 'tthm_no_session' !== res.body.code ) {
				return res;
			}
			report( 'session no longer valid, retrying with a new one', res );
			storeRemove( STORE_TOKEN );
			state.token = '';
			return ensureSession().then( function ( token ) {
				return postJSON( '/chat', { session_token: token, message: text } );
			} );
		} ).then( function ( res ) {
			hideTyping();
			if ( res.body.reply ) {
				addMessage( 'bot', res.body.reply, true );
				return;
			}
			report( 'chat request failed', res );
			addMessage( 'bot', res.body.message || cfg.strings.error, true );
		} ).catch( function ( err ) {
			hideTyping();
			report( 'chat request threw', err );
			addMessage( 'bot', ( err && err.tthmMessage ) || cfg.strings.error, true );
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
		// Hidden controls (restart, the confirm row) must not anchor the trap.
		var focusable = Array.prototype.filter.call(
			els.panel.querySelectorAll( 'button, textarea, [href], input, select, [tabindex]:not([tabindex="-1"])' ),
			function ( el ) {
				return ! el.disabled && el.getClientRects().length > 0;
			}
		);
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
