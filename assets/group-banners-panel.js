/* GenD Society - Design Studio › Social › Group Banners (inc/group-banners.php).
   The banners at the top of group headers: the built-in ones (on/off, editable copy) and your own, with who sees
   them, when, dates, priority and whether they can be dismissed. */
( function () {
	'use strict';
	window.gsStudioPanels = window.gsStudioPanels || {};
	var __ = window.wp && wp.i18n ? wp.i18n.__ : function ( s ) {
		return s;
	};
	var sprintf = window.wp && wp.i18n ? wp.i18n.sprintf : function ( s ) {
		return s;
	};

	window.gsStudioPanels[ 'group-banners' ] = function ( hit, kit ) {
		return manager( hit, kit, 'group', false );
	};
	// Owner 2026-12-01: banners are managed inside Group Pages and Profile Pages (social-pages.js embeds this).
	window.gsBannerManager = function ( kit, scope ) {
		return manager( null, kit, scope === 'profile' ? 'profile' : 'group', true );
	};

	function manager( hit, kit, scope, embedded ) {
		var isProfile = scope === 'profile';
		var h = kit.h;
		var icon = kit.icon;
		var D = null;
		var drawer = null;
		var openSettings = null;
		var WHO = isProfile ? { owner: __( 'The member, on their own profile', 'gend-society' ), others: __( 'Signed-in members viewing someone else’s profile', 'gend-society' ), visitors: __( 'Signed-out visitors', 'gend-society' ), everyone: __( 'Everyone', 'gend-society' ) } : { managers: __( 'Group organizers', 'gend-society' ), members: __( 'Group members', 'gend-society' ), nonmembers: __( 'Signed-in non-members', 'gend-society' ), visitors: __( 'Signed-out visitors', 'gend-society' ), everyone: __( 'Everyone', 'gend-society' ) };
		var WHEN = isProfile ? { always: __( 'Always', 'gend-society' ), has_app: __( 'The member runs a web app', 'gend-society' ), no_app: __( 'The member has no web app yet', 'gend-society' ) } : { always: __( 'Always', 'gend-society' ), needs_migration: __( 'Web app should move to its own storage', 'gend-society' ), payments_off: __( 'Payments not switched on yet', 'gend-society' ), payments_on: __( 'Payments are on', 'gend-society' ), migrated: __( 'Web app has its own storage', 'gend-society' ), has_app: __( 'Group has a web app', 'gend-society' ), no_app: __( 'Group has no web app', 'gend-society' ) };

		function fail( e ) {
			kit.toast( kit.errMsg( e ), 'error' );
		}
		function section( n, title, blurb, body, actions ) {
			if ( embedded ) {
				return h( 'div', { class: 'gs-gb-sub' },
					h( 'div', { class: 'gs-gb-sub-head' }, h( 'div', null, h( 'h3', null, title ), h( 'p', { class: 'gs-st-muted' }, blurb ) ), actions || null ), body );
			}
			return h( 'section', { class: 'gs-sp-section' },
				h( 'header', { class: 'gs-sp-sec-head' }, h( 'span', { class: 'gs-sp-sec-n' }, String( n ) ),
					h( 'div', null, h( 'h2', null, title ), h( 'p', { class: 'gs-st-muted' }, blurb ) ),
					actions ? h( 'div', { class: 'gs-sp-sec-actions' }, actions ) : null ), body );
		}
		function openDrawer( anchor, key, label, url ) {
			if ( drawer && drawer.key === key ) {
				drawer.close();
				return;
			}
			if ( drawer ) {
				drawer.close( true );
			}
			var frame = h( 'iframe', { class: 'gs-sp-frame', src: url, title: label } );
			var loader = h( 'div', { class: 'gs-sp-frame-loader' }, h( 'span', { class: 'gs-st-spinner' } ), __( 'Opening the editor…', 'gend-society' ) );
			frame.addEventListener( 'load', function () {
				loader.classList.add( 'is-done' );
			} );
			var el = h( 'div', { class: 'gs-sp-drawer', role: 'region', 'aria-label': label } );
			var close = function ( quick ) {
				if ( ! drawer || drawer.el !== el ) {
					return;
				}
				drawer = null;
				el.classList.remove( 'is-open' );
				setTimeout( function () {
					el.remove();
				}, quick ? 0 : 450 );
			};
			el.appendChild( h( 'div', { class: 'gs-sp-drawer-bar' }, h( 'span', { class: 'gs-sp-drawer-title' }, icon( 'edit' ), label ),
				h( 'span', { class: 'gs-st-muted' }, __( 'Changes save with the editor’s Save button. Turn the banner on to show it.', 'gend-society' ) ),
				h( 'button', { type: 'button', class: 'gs-st-btn is-sm', onclick: function () {
					close();
				} }, icon( 'arrow-up-alt2' ), __( 'Close', 'gend-society' ) ) ) );
			el.appendChild( h( 'div', { class: 'gs-sp-drawer-body' }, loader, frame ) );
			anchor.parentNode.insertBefore( el, anchor.nextSibling );
			drawer = { el: el, key: key, close: close };
			requestAnimationFrame( function () {
				requestAnimationFrame( function () {
					el.classList.add( 'is-open' );
				} );
			} );
		}

		function settingsForm( b ) {
			var s = JSON.parse( JSON.stringify( b.settings ) );
			var title = b.title;
			var field = function ( label, input ) {
				return h( 'label', { class: 'gs-dp-field' }, h( 'span', null, label ), input );
			};
			var sel = function ( k, map ) {
				return h( 'select', { class: 'gs-st-input', onchange: function ( e ) {
					s[ k ] = e.target.value;
				} }, Object.keys( map ).map( function ( v ) {
					return h( 'option', { value: v, selected: s[ k ] === v ? true : null }, map[ v ] );
				} ) );
			};
			var date = function ( k ) {
				return h( 'input', { type: 'date', class: 'gs-st-input', value: s[ k ] || '', onchange: function ( e ) {
					s[ k ] = e.target.value;
				} } );
			};
			var box = h( 'div', { class: 'gs-dp-blockedit gs-pop-settings' },
				h( 'div', { class: 'gs-dp-fields gs-dp-popup-fields' },
					field( __( 'Name', 'gend-society' ), h( 'input', { type: 'text', class: 'gs-st-input', value: title, oninput: function ( e ) {
						title = e.target.value;
					} } ) ),
					field( __( 'Who sees it', 'gend-society' ), sel( 'who', WHO ) ),
					field( __( 'When it shows', 'gend-society' ), sel( 'when', WHEN ) ),
					field( __( 'From (optional)', 'gend-society' ), date( 'start' ) ),
					field( __( 'Until (optional)', 'gend-society' ), date( 'end' ) ),
					field( __( 'Priority (lower shows first)', 'gend-society' ), h( 'input', { type: 'number', class: 'gs-st-input', min: 0, max: 99, value: s.priority, oninput: function ( e ) {
						s.priority = e.target.value;
					} } ) ),
					field( __( 'Visitors can dismiss it', 'gend-society' ), h( 'input', { type: 'checkbox', checked: s.dismissible === 'yes' ? true : null, onchange: function ( e ) {
						s.dismissible = e.target.checked ? 'yes' : 'no';
					} } ) ) ) );
			var save = h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
				save.disabled = true;
				kit.api( { path: '/gend-society/v1/group-banners/' + b.id, method: 'POST', data: { title: title, settings: s } } ).then( function ( r ) {
					Object.assign( b, r.banner );
					kit.toast( __( 'Banner saved.', 'gend-society' ), 'ok' );
					draw();
				}, function ( e ) {
					save.disabled = false;
					fail( e );
				} );
			} }, icon( 'saved' ), __( 'Save settings', 'gend-society' ) );
			box.appendChild( h( 'div', { class: 'gs-st-row' }, save ) );
			return box;
		}

		function bannerCard( b ) {
			var live = b.status === 'publish';
			var card = h( 'div', { class: 'gs-sp-card' + ( live ? ' is-default' : '' ) },
				h( 'div', { class: 'gs-sp-card-main' }, h( 'span', { class: 'gs-sp-card-ico' }, icon( 'megaphone' ) ),
					h( 'div', null, h( 'strong', null, b.title ),
						h( 'div', { class: 'gs-sp-tags' },
							h( 'span', { class: 'gs-st-badge' + ( live ? ' is-custom' : '' ) }, live ? __( 'On', 'gend-society' ) : __( 'Off (draft)', 'gend-society' ) ),
							h( 'span', { class: 'gs-st-badge' }, WHO[ b.settings.who ] ),
							h( 'span', { class: 'gs-st-badge' }, WHEN[ b.settings.when ] ),
							b.settings.kind !== 'custom' ? h( 'span', { class: 'gs-st-badge' }, __( 'Replaces a built-in banner', 'gend-society' ) ) : null ) ) ),
				h( 'div', { class: 'gs-sp-card-actions' },
					h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
						kit.api( { path: '/gend-society/v1/group-banners/' + b.id, method: 'POST', data: { status: live ? 'draft' : 'publish' } } ).then( function ( r ) {
							Object.assign( b, r.banner );
							draw();
						}, fail );
					} }, icon( live ? 'hidden' : 'visibility' ), live ? __( 'Turn off', 'gend-society' ) : __( 'Turn on', 'gend-society' ) ),
					h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
						if ( ! window.confirm( sprintf( __( 'Delete the banner “%s”?', 'gend-society' ), b.title ) ) ) {
							return;
						}
						kit.api( { path: '/gend-society/v1/group-banners/' + b.id, method: 'DELETE' } ).then( function () {
							D.banners = D.banners.filter( function ( x ) {
								return x.id !== b.id;
							} );
							draw();
						}, fail );
					} }, icon( 'trash' ), __( 'Delete', 'gend-society' ) ),
					h( 'button', { type: 'button', class: 'gs-st-btn is-sm', onclick: function () {
						openSettings = openSettings === b.id ? null : b.id;
						draw();
					} }, icon( 'admin-generic' ), __( 'Rules', 'gend-society' ) ),
					h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
						openDrawer( card, 'gb-' + b.id, b.title, b.editUrl );
					} }, icon( 'edit' ), __( 'Edit design', 'gend-society' ) ) ) );
			return card;
		}

		function create( data, anchorSel ) {
			data.scope = scope;
			return kit.api( { path: '/gend-society/v1/group-banners', method: 'POST', data: data } ).then( function ( r ) {
				D.banners = r.banners;
				D.builtins = r.builtins;
				draw();
				var first = content.querySelector( '.gs-gb-list .gs-sp-card' );
				if ( first ) {
					openDrawer( first, 'gb-' + r.banner.id, r.banner.title, r.banner.editUrl );
				}
				kit.toast( __( 'Banner made (off until you turn it on). Design it, then turn it on.', 'gend-society' ), 'ok' );
			}, fail );
		}

		var content = h( 'div', { class: embedded ? 'gs-gb-embed' : 'gs-sp-sections' }, kit.loadingView() );
		var wrap = embedded ? content : h( 'div', { class: 'gs-st-pad gs-sp' }, kit.crumbs( hit ), h( 'h1', { class: 'gs-st-title' }, hit.item.label ),
			h( 'p', { class: 'gs-st-intro' }, __( 'The banners at the top of every group header: the built-in ones (moving to its own storage, switching on payments, the group token) and your own announcements. One shows at a time: yours first by priority, then the built-in one that applies. A migration in progress always shows its progress.', 'gend-society' ) ), content );

		function draw() {
			content.textContent = '';
			if ( embedded && ! document.getElementById( 'gs-gb-embed-css' ) ) {
				document.head.appendChild( h( 'style', { id: 'gs-gb-embed-css' }, '.gs-gb-embed{display:grid;gap:22px}.gs-gb-sub-head{display:flex;gap:16px;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;margin:0 0 10px}.gs-gb-sub-head h3{margin:0 0 4px;font-size:16px}.gs-gb-sub-head p{margin:0}' ) );
			}
			var bi = h( 'div', { class: 'gs-sp-cards' } );
			( D.builtins || [] ).forEach( function ( x ) {
				bi.appendChild( h( 'div', { class: 'gs-sp-card' + ( x.off ? '' : ' is-default' ) },
					h( 'div', { class: 'gs-sp-card-main' }, h( 'span', { class: 'gs-sp-card-ico' }, icon( 'flag' ) ),
						h( 'div', null, h( 'strong', null, x.title ), h( 'p', { class: 'gs-st-muted' }, x.about ),
							h( 'div', { class: 'gs-sp-tags' }, h( 'span', { class: 'gs-st-badge' + ( x.off ? '' : ' is-custom' ) }, x.off ? __( 'Off', 'gend-society' ) : __( 'On', 'gend-society' ) ) ) ) ),
					h( 'div', { class: 'gs-sp-card-actions' },
						h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
							kit.api( { path: '/gend-society/v1/group-banners/builtin', method: 'POST', data: { kind: x.kind, off: ! x.off } } ).then( function ( r ) {
								D.builtins = r.builtins;
								draw();
							}, fail );
						} }, icon( x.off ? 'visibility' : 'hidden' ), x.off ? __( 'Turn on', 'gend-society' ) : __( 'Turn off', 'gend-society' ) ),
						h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
							create( { kind: x.kind } );
						} }, icon( 'edit' ), __( 'Edit design', 'gend-society' ) ) ) ) );
			} );
			if ( ! isProfile ) content.appendChild( section( 1, __( 'Built-in banners', 'gend-society' ), __( 'Shown automatically when they apply. Edit design makes your own copy with the same rules (its buttons keep working); turn the copy on and it shows instead.', 'gend-society' ), bi ) );

			var name = h( 'input', { type: 'text', class: 'gs-st-input', placeholder: __( 'New banner name, e.g. Holiday hours', 'gend-society' ), maxlength: 80 } );
			var add = h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
				if ( ! name.value.trim() ) {
					name.focus();
					return;
				}
				create( { title: name.value.trim(), kind: 'custom' } );
			} }, icon( 'plus-alt2' ), __( 'New banner', 'gend-society' ) );
			var list = h( 'div', { class: 'gs-sp-cards gs-gb-list' } );
			( D.banners || [] ).forEach( function ( b ) {
				list.appendChild( bannerCard( b ) );
				if ( openSettings === b.id ) {
					list.appendChild( settingsForm( b ) );
				}
			} );
			if ( ! ( D.banners || [] ).length ) {
				list.appendChild( h( 'p', { class: 'gs-st-muted' }, __( 'No banners of your own yet.', 'gend-society' ) ) );
			}
			content.appendChild( section( isProfile ? 1 : 2, isProfile ? __( 'Profile banners', 'gend-society' ) : __( 'Your banners', 'gend-society' ), isProfile ? __( 'Shown above the profile header. Design each in the visual builder; Rules sets who sees it (the member on their own profile, other members, visitors), when, between which dates, its priority and whether it can be dismissed. One shows at a time, lowest priority first.', 'gend-society' ) : __( 'Design each in the visual builder; Rules sets who sees it, when, between which dates, its priority and whether it can be dismissed.', 'gend-society' ), list, h( 'div', { class: 'gs-dp-newdash' }, name, add ) ) );
		}

		kit.api( { path: '/gend-society/v1/group-banners?scope=' + scope } ).then( function ( d ) {
			D = d;
			draw();
		}, function ( e ) {
			content.textContent = kit.errMsg( e );
		} );
		return wrap;
	}
}() );
