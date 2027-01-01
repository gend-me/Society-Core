/*
 * GenD App (free build): the membership panel on the Connect page.
 *
 * While the page is open it asks this site (admin-ajax) whether gend.me reports a membership with dashboards.
 * When it does, and "Switch automatically" is on, it asks this site to install the full GenD Society plugin and
 * then opens the dashboard. With automatic switching off it only shows the "Install the full plugin" button.
 * It talks to this site only; this site talks to gend.me.
 */
( function () {
	'use strict';

	var cfg = window.gendSocietyApp || {};
	var root = document.querySelector( '[data-gend-app-upgrade]' );
	if ( ! root || ! cfg.ajax || ! cfg.nonce || ! cfg.connected ) {
		return;
	}

	var stateEl = root.querySelector( '[data-gend-app-state]' );
	var planEl = root.querySelector( '[data-gend-app-plan]' );
	var checkBtn = root.querySelector( '[data-gend-app-check]' );
	var installBtn = root.querySelector( '[data-gend-app-install]' );
	var chooseBtn = root.querySelector( '[data-gend-app-choose]' );
	var autoBox = root.querySelector( '[data-gend-app-auto]' );
	var i18n = cfg.i18n || {};
	var running = false;
	var stopped = false;
	var failed = false; // After a failed switch this page only offers the button: no second automatic download.
	var tries = 0;
	var timer = 0;

	function say( text, mode ) {
		if ( ! stateEl ) {
			return;
		}
		stateEl.textContent = text;
		stateEl.classList.toggle( 'is-busy', 'busy' === mode );
		stateEl.classList.toggle( 'is-good', 'good' === mode );
		stateEl.classList.toggle( 'is-error', 'error' === mode );
	}

	function post( action ) {
		var body = new URLSearchParams();
		body.set( 'action', action );
		body.set( 'nonce', cfg.nonce );
		return window
			.fetch( cfg.ajax, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString(),
			} )
			.then( function ( res ) {
				return res.json().catch( function () {
					return { success: false, data: { message: 'HTTP ' + res.status } };
				} );
			} );
	}

	function autoOn() {
		return autoBox ? autoBox.checked : !! cfg.auto;
	}

	function showInstall( on ) {
		if ( installBtn ) {
			installBtn.hidden = ! on;
		}
		if ( chooseBtn ) {
			chooseBtn.classList.toggle( 'gend-app-btn--primary', ! on );
		}
	}

	function install() {
		if ( running ) {
			return;
		}
		running = true;
		stopped = true;
		window.clearTimeout( timer );
		if ( installBtn ) {
			installBtn.disabled = true;
		}
		if ( checkBtn ) {
			checkBtn.disabled = true;
		}
		say( i18n.installing || 'Installing…', 'busy' );
		post( 'gend_society_app_upgrade_run' )
			.then( function ( json ) {
				var data = ( json && json.data ) || {};
				if ( json && json.success ) {
					say( i18n.done || 'Done.', 'good' );
					window.location.assign( data.redirect || window.location.href );
					return;
				}
				throw new Error( data.message || '' );
			} )
			.catch( function ( err ) {
				running = false;
				stopped = true;
				failed = true;
				if ( installBtn ) {
					installBtn.disabled = false;
				}
				if ( checkBtn ) {
					checkBtn.disabled = false;
				}
				say( ( ( i18n.failed || 'The switch did not finish:' ) + ' ' + ( ( err && err.message ) || '' ) ).trim(), 'error' );
				showInstall( true );
			} );
	}

	function check( manual ) {
		if ( running || ( stopped && ! ( manual && failed ) ) ) {
			return;
		}
		window.clearTimeout( timer );
		if ( manual ) {
			say( i18n.checking || 'Checking…', 'busy' );
		}
		post( 'gend_society_app_upgrade_check' )
			.then( function ( json ) {
				var data = ( json && json.data ) || {};
				if ( ! json || ! json.success ) {
					throw new Error( data.message || '' );
				}
				if ( planEl && data.plan ) {
					planEl.textContent = data.plan;
				}
				root.setAttribute( 'data-entitled', data.entitled ? '1' : '0' );
				if ( data.entitled ) {
					showInstall( true );
					if ( autoOn() && ! failed ) {
						install();
					} else {
						say( i18n.ready || '', 'good' );
					}
					return;
				}
				showInstall( false );
				if ( manual || tries > 0 ) {
					say( i18n.waiting || '', '' );
				}
				schedule();
			} )
			.catch( function () {
				schedule();
			} );
	}

	// Every 8 seconds for the first two minutes, then every 30 seconds; paused while the tab is hidden.
	function schedule() {
		if ( running || stopped ) {
			return;
		}
		tries += 1;
		timer = window.setTimeout( function () {
			if ( document.hidden ) {
				schedule();
				return;
			}
			check( false );
		}, tries < 15 ? 8000 : 30000 );
	}

	if ( checkBtn ) {
		checkBtn.addEventListener( 'click', function () {
			check( true );
		} );
	}
	if ( installBtn ) {
		installBtn.addEventListener( 'click', install );
	}
	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden ) {
			check( false );
		}
	} );

	if ( '1' === root.getAttribute( 'data-entitled' ) && autoOn() ) {
		install();
	} else {
		check( false );
	}
} )();
