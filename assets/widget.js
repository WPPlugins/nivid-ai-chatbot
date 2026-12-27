/* Nivid AI Chatbot widget. No dependencies. */
( function () {
	'use strict';
	var C = window.NividAIChat;
	if ( ! C ) {
		return;
	}
	var T = C.i18n;
	var history = [];
	var busy = false;

	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( text ) {
			e.textContent = text;
		}
		return e;
	}

	var root = el( 'div', 'sa-root sa-' + ( C.position === 'left' ? 'left' : 'right' ) + ( C.hideMobile ? ' sa-hide-mobile' : '' ) );
	root.style.setProperty( '--sa-accent', C.accent );
	root.style.setProperty( '--sa-ink', C.accentInk );

	var launcher = el( 'button', 'sa-launcher' );
	launcher.type = 'button';
	launcher.setAttribute( 'aria-label', T.open );
	launcher.setAttribute( 'aria-expanded', 'false' );
	launcher.innerHTML = '<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true"><path fill="currentColor" d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H8l-4 4V6a2 2 0 0 1 2-2z"/></svg>';

	var panel = el( 'div', 'sa-panel' );
	panel.setAttribute( 'role', 'dialog' );
	panel.setAttribute( 'aria-label', C.botName );
	panel.hidden = true;

	var head = el( 'div', 'sa-head' );
	head.appendChild( el( 'span', 'sa-title', C.botName ) );
	var closeBtn = el( 'button', 'sa-close', '×' );
	closeBtn.type = 'button';
	closeBtn.setAttribute( 'aria-label', T.close );
	head.appendChild( closeBtn );

	var log = el( 'div', 'sa-log' );
	log.setAttribute( 'aria-live', 'polite' );

	var form = el( 'form', 'sa-form' );
	var input = el( 'input', 'sa-input' );
	input.type = 'text';
	input.maxLength = 500;
	input.placeholder = T.placeholder;
	input.setAttribute( 'aria-label', T.placeholder );
	var send = el( 'button', 'sa-send', T.send );
	send.type = 'submit';
	form.appendChild( input );
	form.appendChild( send );

	panel.appendChild( head );
	panel.appendChild( log );
	if ( C.hasAI ) {
		panel.appendChild( form );
	}
	if ( C.whatsapp ) {
		panel.appendChild( waButton( C.whatsapp, 'sa-wa-footer' ) );
	}
	if ( C.credit ) {
		panel.appendChild( el( 'div', 'sa-credit', T.credit ) );
	}
	root.appendChild( panel );
	root.appendChild( launcher );
	document.body.appendChild( root );

	addBot( C.greeting );

	function waButton( href, cls ) {
		var a = el( 'a', 'sa-wa ' + ( cls || '' ), T.whatsapp );
		a.href = href;
		a.target = '_blank';
		a.rel = 'noopener';
		return a;
	}

	function scroll() {
		log.scrollTop = log.scrollHeight;
	}

	function addUser( text ) {
		log.appendChild( el( 'div', 'sa-msg sa-user', text ) );
		scroll();
	}

	function addBot( text, data ) {
		var m = el( 'div', 'sa-msg sa-bot' );
		m.appendChild( el( 'div', 'sa-text', text ) );
		if ( data && data.sources && data.sources.length ) {
			var src = el( 'div', 'sa-sources', T.sources + ' ' );
			data.sources.forEach( function ( s, i ) {
				var a = el( 'a', '', s.title );
				a.href = s.url;
				src.appendChild( a );
				if ( i < data.sources.length - 1 ) {
					src.appendChild( document.createTextNode( ', ' ) );
				}
			} );
			m.appendChild( src );
		}
		if ( data && ! data.answered && data.whatsapp ) {
			m.appendChild( waButton( data.whatsapp ) );
		}
		log.appendChild( m );
		scroll();
		if ( data ) {
			// Lets add-ons (such as the Pro lead form) react to each reply.
			document.dispatchEvent( new CustomEvent( 'nividai:reply', { detail: { data: data, el: m, scroll: scroll } } ) );
		}
		return m;
	}

	function toggle( open ) {
		panel.hidden = ! open;
		launcher.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( open && C.hasAI ) {
			input.focus();
		}
	}

	launcher.addEventListener( 'click', function () {
		toggle( panel.hidden );
	} );
	closeBtn.addEventListener( 'click', function () {
		toggle( false );
		launcher.focus();
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' && ! panel.hidden ) {
			toggle( false );
		}
	} );

	form.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		var q = input.value.trim();
		if ( ! q || busy ) {
			return;
		}
		busy = true;
		send.disabled = true;
		input.value = '';
		addUser( q );
		var wait = addBot( T.thinking );
		wait.classList.add( 'sa-wait' );

		fetch( C.endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.nonce },
			body: JSON.stringify( { message: q, history: history } ),
		} )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( data ) {
				wait.remove();
				if ( ! data || typeof data.answer !== 'string' ) {
					throw new Error( 'bad response' );
				}
				addBot( data.answer, data );
				history.push( { role: 'user', content: q } );
				history.push( { role: 'assistant', content: data.answer } );
				history = history.slice( -6 );
			} )
			.catch( function () {
				wait.remove();
				addBot( T.error, { answered: false, whatsapp: C.whatsapp } );
			} )
			.finally( function () {
				busy = false;
				send.disabled = false;
			} );
	} );
} )();
