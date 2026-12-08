/* GenD Society - Design Studio › App › Popups (inc/popups.php).
   Every popup on the site: make one (from a starting design), edit its design in the GenD Builder, set how it
   looks and when, where and to whom it opens, copy its link (#popup-<slug>), turn it on or off. */
( function () {
	'use strict';
	window.gsStudioPanels = window.gsStudioPanels || {};
	var __ = window.wp && wp.i18n ? wp.i18n.__ : function ( s ) {
		return s;
	};
	var sprintf = window.wp && wp.i18n ? wp.i18n.sprintf : function ( s ) {
		return s;
	};

	window.gsStudioPanels.popups = function ( hit, kit ) {
		var h = kit.h;
		var icon = kit.icon;
		var D = null;
		var drawer = null;
		var openSettings = null;

		function fail( e ) {
			kit.toast( kit.errMsg( e ), 'error' );
		}

		function section( n, title, blurb, body, actions ) {
			return h( 'section', { class: 'gs-sp-section' },
				h( 'header', { class: 'gs-sp-sec-head' },
					h( 'span', { class: 'gs-sp-sec-n' }, String( n ) ),
					h( 'div', null, h( 'h2', null, title ), h( 'p', { class: 'gs-st-muted' }, blurb ) ),
					actions ? h( 'div', { class: 'gs-sp-sec-actions' }, actions ) : null ),
				body );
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
			var full = url.replace( /([?&])gs_studio_embed=1&?/, '$1' ).replace( /[?&]$/, '' );
			full += ( full.indexOf( '?' ) === -1 ? '?' : '&' ) + 'gs_return=' + encodeURIComponent( location.href );
			el.appendChild( h( 'div', { class: 'gs-sp-drawer-bar' },
				h( 'span', { class: 'gs-sp-drawer-title' }, icon( 'edit' ), label ),
				h( 'span', { class: 'gs-st-muted' }, __( 'Changes save with the editor’s Save button.', 'gend-society' ) ),
				h( 'a', { class: 'gs-st-btn is-ghost is-sm', href: full }, icon( 'external' ), __( 'Full screen', 'gend-society' ) ),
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

		var LABELS = {
			trigger: { click: __( 'When its link is clicked', 'gend-society' ), load: __( 'After the page opens', 'gend-society' ), scroll: __( 'When the visitor scrolls', 'gend-society' ), exit: __( 'When the visitor is about to leave', 'gend-society' ) },
			pages: { all: __( 'Every page', 'gend-society' ), only: __( 'Only on chosen pages', 'gend-society' ), except: __( 'Every page except chosen ones', 'gend-society' ) },
			audience: { all: __( 'Everyone', 'gend-society' ), in: __( 'Signed-in members', 'gend-society' ), out: __( 'Visitors not signed in', 'gend-society' ) }
		};

		function summary( s ) {
			var t = LABELS.trigger[ s.trigger ] || '';
			if ( s.trigger === 'load' ) {
				t = sprintf( __( '%d s after the page opens', 'gend-society' ), s.delay );
			} else if ( s.trigger === 'scroll' ) {
				t = sprintf( __( 'At %d%% scrolled', 'gend-society' ), s.scroll );
			}
			return [ t, LABELS.pages[ s.pages ], LABELS.audience[ s.audience ] ];
		}

		/* ── Settings form ─────────────────────────────────────────────── */
		function settingsForm( p, card ) {
			var s = JSON.parse( JSON.stringify( p.settings ) );
			var meta = { title: p.title, slug: p.slug };
			var box = h( 'div', { class: 'gs-dp-blockedit gs-pop-settings' } );
			var field = function ( label, input, hint ) {
				return h( 'label', { class: 'gs-dp-field' }, h( 'span', null, label ), input, hint ? h( 'small', { class: 'gs-st-muted' }, hint ) : null );
			};
			var num = function ( k, min, max ) {
				return h( 'input', { type: 'number', class: 'gs-st-input', min: min, max: max, value: s[ k ], oninput: function ( e ) {
					s[ k ] = e.target.value;
				} } );
			};
			var sel = function ( k, opts, after ) {
				return h( 'select', { class: 'gs-st-input', onchange: function ( e ) {
					s[ k ] = e.target.value;
					if ( after ) {
						after();
					}
				} }, opts.map( function ( o ) {
					return h( 'option', { value: o[ 0 ], selected: String( s[ k ] ) === String( o[ 0 ] ) ? true : null }, o[ 1 ] );
				} ) );
			};
			var yes = function ( k ) {
				return h( 'input', { type: 'checkbox', checked: s[ k ] === 'yes' ? true : null, onchange: function ( e ) {
					s[ k ] = e.target.checked ? 'yes' : 'no';
				} } );
			};
			var color = function ( k, ph ) {
				var txt = h( 'input', { type: 'text', class: 'gs-st-input', value: s[ k ] || '', placeholder: ph || __( 'Standard', 'gend-society' ), oninput: function ( e ) {
					s[ k ] = e.target.value.trim();
				} } );
				var pick = h( 'input', { type: 'color', value: /^#[0-9a-f]{6}$/i.test( s[ k ] || '' ) ? s[ k ] : '#0f1220', oninput: function ( e ) {
					txt.value = e.target.value;
					s[ k ] = e.target.value;
				} } );
				return h( 'span', { class: 'gs-dp-color' }, pick, txt );
			};
			var group = function ( title, fields ) {
				return h( 'div', { class: 'gs-pop-group' }, h( 'h4', null, title ), h( 'div', { class: 'gs-dp-fields gs-dp-popup-fields' }, fields ) );
			};

			// When: shows the delay or scroll field for the chosen trigger.
			var whenExtra = h( 'span' );
			var drawWhen = function () {
				whenExtra.textContent = '';
				if ( s.trigger === 'load' ) {
					whenExtra.appendChild( field( __( 'Seconds after the page opens', 'gend-society' ), num( 'delay', 0, 600 ) ) );
				} else if ( s.trigger === 'scroll' ) {
					whenExtra.appendChild( field( __( 'Percent of the page scrolled', 'gend-society' ), num( 'scroll', 0, 100 ) ) );
				}
			};
			drawWhen();
			var daysBox = h( 'span' );
			var drawDays = function () {
				daysBox.textContent = '';
				if ( s.frequency === 'days' ) {
					daysBox.appendChild( field( __( 'Days before showing again', 'gend-society' ), num( 'days', 1, 365 ) ) );
				}
			};
			drawDays();

			// Where: a searchable checklist of pages.
			var pagesBox = h( 'div', { class: 'gs-pop-pages' } );
			var drawPages = function () {
				pagesBox.textContent = '';
				if ( s.pages === 'all' ) {
					return;
				}
				var q = '';
				var list = h( 'div', { class: 'gs-pop-pagelist' } );
				var fill = function () {
					list.textContent = '';
					( D.pages || [] ).filter( function ( pg ) {
						return ! q || pg[ 1 ].toLowerCase().indexOf( q ) !== -1 || s.page_ids.indexOf( pg[ 0 ] ) !== -1;
					} ).slice( 0, 80 ).forEach( function ( pg ) {
						list.appendChild( h( 'label', { class: 'gs-pop-check' }, h( 'input', { type: 'checkbox', checked: s.page_ids.indexOf( pg[ 0 ] ) !== -1 ? true : null, onchange: function ( e ) {
							s.page_ids = s.page_ids.filter( function ( x ) {
								return x !== pg[ 0 ];
							} );
							if ( e.target.checked ) {
								s.page_ids.push( pg[ 0 ] );
							}
						} } ), pg[ 1 ] ) );
					} );
				};
				pagesBox.appendChild( h( 'input', { type: 'search', class: 'gs-st-input', placeholder: __( 'Find a page…', 'gend-society' ), oninput: function ( e ) {
					q = e.target.value.trim().toLowerCase();
					fill();
				} } ) );
				pagesBox.appendChild( list );
				pagesBox.appendChild( field( __( 'Or addresses (one per line, * for any)', 'gend-society' ), h( 'textarea', { class: 'gs-st-input', rows: 3, placeholder: '/shop/*\n/pricing', oninput: function ( e ) {
					s.paths = e.target.value;
				} }, s.paths || '' ) ) );
				fill();
			};
			drawPages();

			var roles = h( 'div', { class: 'gs-pop-pagelist gs-pop-roles' }, ( D.roles || [] ).map( function ( r ) {
				return h( 'label', { class: 'gs-pop-check' }, h( 'input', { type: 'checkbox', checked: s.roles.indexOf( r[ 0 ] ) !== -1 ? true : null, onchange: function ( e ) {
					s.roles = s.roles.filter( function ( x ) {
						return x !== r[ 0 ];
					} );
					if ( e.target.checked ) {
						s.roles.push( r[ 0 ] );
					}
				} } ), r[ 1 ] );
			} ) );

			box.appendChild( group( __( 'Name & link', 'gend-society' ), [
				field( __( 'Name', 'gend-society' ), h( 'input', { type: 'text', class: 'gs-st-input', value: meta.title, oninput: function ( e ) {
					meta.title = e.target.value;
				} } ) ),
				field( __( 'Link name', 'gend-society' ), h( 'input', { type: 'text', class: 'gs-st-input', value: meta.slug, oninput: function ( e ) {
					meta.slug = e.target.value.toLowerCase().replace( /[^a-z0-9-]+/g, '-' );
				} } ), __( 'Links to #popup-<link name> open it.', 'gend-society' ) )
			] ) );
			box.appendChild( group( __( 'Size & place', 'gend-society' ), [
				field( __( 'Width (px)', 'gend-society' ), num( 'width', 240, 1600 ) ),
				field( __( 'Max height (% of screen)', 'gend-society' ), num( 'max_height', 20, 100 ) ),
				field( __( 'Position', 'gend-society' ), sel( 'position', [ [ 'center', __( 'Centre', 'gend-society' ) ], [ 'top', __( 'Top', 'gend-society' ) ], [ 'bottom', __( 'Bottom', 'gend-society' ) ], [ 'left', __( 'Left side', 'gend-society' ) ], [ 'right', __( 'Right side', 'gend-society' ) ], [ 'top-left', __( 'Top left', 'gend-society' ) ], [ 'top-right', __( 'Top right', 'gend-society' ) ], [ 'bottom-left', __( 'Bottom left', 'gend-society' ) ], [ 'bottom-right', __( 'Bottom right', 'gend-society' ) ] ] ) ),
				field( __( 'Padding (px)', 'gend-society' ), num( 'padding', 0, 120 ) ),
				field( __( 'Corners (px)', 'gend-society' ), num( 'radius', 0, 60 ) ),
				field( __( 'Shadow', 'gend-society' ), sel( 'shadow', [ [ 'none', __( 'None', 'gend-society' ) ], [ 'soft', __( 'Soft', 'gend-society' ) ], [ 'strong', __( 'Strong', 'gend-society' ) ] ] ) )
			] ) );
			box.appendChild( group( __( 'Colours & backdrop', 'gend-society' ), [
				field( __( 'Background', 'gend-society' ), color( 'background' ) ),
				field( __( 'Text', 'gend-society' ), color( 'text' ) ),
				field( __( 'Backdrop colour', 'gend-society' ), color( 'overlay_color', '#05070f' ) ),
				field( __( 'Backdrop darkness (%)', 'gend-society' ), num( 'overlay_opacity', 0, 100 ) ),
				field( __( 'Backdrop blur (px)', 'gend-society' ), num( 'overlay_blur', 0, 30 ) )
			] ) );
			box.appendChild( group( __( 'Opening & closing', 'gend-society' ), [
				field( __( 'Animation', 'gend-society' ), sel( 'animation', [ [ 'zoom', __( 'Zoom', 'gend-society' ) ], [ 'fade', __( 'Fade', 'gend-society' ) ], [ 'slide-up', __( 'Slide up', 'gend-society' ) ], [ 'slide-down', __( 'Slide down', 'gend-society' ) ], [ 'slide-left', __( 'Slide in from the right', 'gend-society' ) ], [ 'slide-right', __( 'Slide in from the left', 'gend-society' ) ], [ 'none', __( 'None', 'gend-society' ) ] ] ) ),
				field( __( 'Speed (ms)', 'gend-society' ), num( 'duration', 0, 2000 ) ),
				field( __( 'Close button', 'gend-society' ), yes( 'close_button' ) ),
				field( __( 'Close by clicking the backdrop', 'gend-society' ), yes( 'close_on_overlay' ) ),
				field( __( 'Close with the Esc key', 'gend-society' ), yes( 'close_on_esc' ) )
			] ) );
			box.appendChild( group( __( 'When it opens', 'gend-society' ), [
				field( __( 'Opens', 'gend-society' ), sel( 'trigger', Object.keys( LABELS.trigger ).map( function ( k ) {
					return [ k, LABELS.trigger[ k ] ];
				} ), drawWhen ), __( 'Its link always opens it too.', 'gend-society' ) ),
				whenExtra,
				field( __( 'How often', 'gend-society' ), sel( 'frequency', [ [ 'session', __( 'Once per visit', 'gend-society' ) ], [ 'days', __( 'Once every few days', 'gend-society' ) ], [ 'once', __( 'Only once ever', 'gend-society' ) ], [ 'always', __( 'Every time', 'gend-society' ) ] ], drawDays ), __( 'For popups that open by themselves.', 'gend-society' ) ),
				daysBox,
				field( __( 'Devices', 'gend-society' ), sel( 'devices', [ [ 'all', __( 'All', 'gend-society' ) ], [ 'desktop', __( 'Desktop only', 'gend-society' ) ], [ 'mobile', __( 'Phones only', 'gend-society' ) ] ] ) )
			] ) );
			box.appendChild( group( __( 'Where & who', 'gend-society' ), [
				field( __( 'Pages', 'gend-society' ), sel( 'pages', Object.keys( LABELS.pages ).map( function ( k ) {
					return [ k, LABELS.pages[ k ] ];
				} ), drawPages ) ),
				field( __( 'Who sees it', 'gend-society' ), sel( 'audience', Object.keys( LABELS.audience ).map( function ( k ) {
					return [ k, LABELS.audience[ k ] ];
				} ) ) ),
				field( __( 'Only these roles (none = all)', 'gend-society' ), roles )
			] ) );
			box.appendChild( pagesBox );
			var save = h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
				save.disabled = true;
				kit.api( { path: '/gend-society/v1/popups/' + p.id, method: 'POST', data: { title: meta.title, slug: meta.slug, settings: s } } ).then( function ( r ) {
					save.disabled = false;
					Object.assign( p, r.popup );
					kit.toast( __( 'Popup saved.', 'gend-society' ), 'ok' );
					draw();
				}, function ( e ) {
					save.disabled = false;
					fail( e );
				} );
			} }, icon( 'saved' ), __( 'Save settings', 'gend-society' ) );
			box.appendChild( h( 'div', { class: 'gs-st-row' }, save ) );
			return box;
		}

		/* ── List ──────────────────────────────────────────────────────── */
		function popupCard( p ) {
			var link = '#popup-' + p.slug;
			var live = p.status === 'publish';
			var card = h( 'div', { class: 'gs-sp-card' + ( live ? ' is-default' : '' ) },
				h( 'div', { class: 'gs-sp-card-main' },
					h( 'span', { class: 'gs-sp-card-ico' }, icon( 'welcome-widgets-menus' ) ),
					h( 'div', null, h( 'strong', null, p.title || p.slug ),
						h( 'div', { class: 'gs-sp-tags' },
							h( 'span', { class: 'gs-st-badge' + ( live ? ' is-custom' : '' ) }, live ? __( 'On', 'gend-society' ) : __( 'Off (draft)', 'gend-society' ) ),
							summary( p.settings ).map( function ( t ) {
								return h( 'span', { class: 'gs-st-badge' }, t );
							} ),
							h( 'button', { type: 'button', class: 'gs-sp-pill', title: __( 'Copy the link', 'gend-society' ), onclick: function () {
								( navigator.clipboard ? navigator.clipboard.writeText( link ) : Promise.reject() ).then( function () {
									kit.toast( sprintf( __( 'Copied %s - use it as any button or link’s address.', 'gend-society' ), link ), 'ok' );
								}, function () {
									kit.toast( link, 'ok' );
								} );
							} }, icon( 'admin-links' ), link ) ) ) ),
				h( 'div', { class: 'gs-sp-card-actions' },
					h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
						kit.api( { path: '/gend-society/v1/popups/' + p.id, method: 'POST', data: { status: live ? 'draft' : 'publish' } } ).then( function ( r ) {
							Object.assign( p, r.popup );
							kit.toast( live ? __( 'Popup turned off.', 'gend-society' ) : __( 'Popup is on.', 'gend-society' ), 'ok' );
							draw();
						}, fail );
					} }, icon( live ? 'hidden' : 'visibility' ), live ? __( 'Turn off', 'gend-society' ) : __( 'Turn on', 'gend-society' ) ),
					live ? h( 'a', { class: 'gs-st-btn is-ghost is-sm', href: ( D.siteUrl || '/' ) + '?popup=' + p.slug, target: '_blank', rel: 'noopener' }, icon( 'external' ), __( 'Preview', 'gend-society' ) ) : null,
					h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
						kit.api( { path: '/gend-society/v1/popups/' + p.id + '/duplicate', method: 'POST' } ).then( function ( r ) {
							D.popups = r.popups;
							kit.toast( __( 'Copy made (off until you turn it on).', 'gend-society' ), 'ok' );
							draw();
						}, fail );
					} }, icon( 'admin-page' ), __( 'Duplicate', 'gend-society' ) ),
					h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
						if ( ! window.confirm( sprintf( __( 'Delete the popup “%s”? Links to it stop opening anything.', 'gend-society' ), p.title ) ) ) {
							return;
						}
						kit.api( { path: '/gend-society/v1/popups/' + p.id, method: 'DELETE' } ).then( function () {
							D.popups = D.popups.filter( function ( x ) {
								return x.id !== p.id;
							} );
							draw();
						}, fail );
					} }, icon( 'trash' ), __( 'Delete', 'gend-society' ) ),
					h( 'button', { type: 'button', class: 'gs-st-btn is-sm', onclick: function () {
						openSettings = openSettings === p.id ? null : p.id;
						draw();
					} }, icon( 'admin-generic' ), __( 'Settings', 'gend-society' ) ),
					h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
						openDrawer( card, 'pop-' + p.id, p.title, p.editUrl );
					} }, icon( 'edit' ), __( 'Edit design', 'gend-society' ) ) ) );
			return card;
		}

		var content = h( 'div', { class: 'gs-sp-sections' }, kit.loadingView() );
		var wrap = h( 'div', { class: 'gs-st-pad gs-sp' }, kit.crumbs( hit ), h( 'h1', { class: 'gs-st-title' }, hit.item.label ),
			h( 'p', { class: 'gs-st-intro' }, __( 'Every popup on the site, built in the visual builder: offers, sign-ups, announcements, forms and chat. Set how each looks, when it opens and for whom, and link to it from any button with its link.', 'gend-society' ) ), content );

		function draw() {
			content.textContent = '';
			var name = h( 'input', { type: 'text', class: 'gs-st-input', placeholder: __( 'New popup name, e.g. Spring offer', 'gend-society' ), maxlength: 80 } );
			var tpl = h( 'select', { class: 'gs-st-input' }, [
				[ 'blank', __( 'Blank', 'gend-society' ) ], [ 'newsletter', __( 'Newsletter sign-up', 'gend-society' ) ], [ 'announcement', __( 'Announcement', 'gend-society' ) ], [ 'offer', __( 'Offer with a code', 'gend-society' ) ], [ 'contact', __( 'Chat / contact', 'gend-society' ) ]
			].map( function ( o ) {
				return h( 'option', { value: o[ 0 ] }, o[ 1 ] );
			} ) );
			var add = h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
				var title = name.value.trim();
				if ( ! title ) {
					name.focus();
					return;
				}
				add.disabled = true;
				kit.api( { path: '/gend-society/v1/popups', method: 'POST', data: { title: title, template: tpl.value } } ).then( function ( r ) {
					add.disabled = false;
					D.popups = r.popups;
					draw();
					kit.toast( __( 'Popup made. Design it, then turn it on.', 'gend-society' ), 'ok' );
					var first = content.querySelector( '.gs-pop-list .gs-sp-card' );
					if ( first ) {
						openDrawer( first, 'pop-' + r.popup.id, r.popup.title, r.popup.editUrl );
					}
				}, function ( e ) {
					add.disabled = false;
					fail( e );
				} );
			} }, icon( 'plus-alt2' ), __( 'New popup', 'gend-society' ) );
			var list = h( 'div', { class: 'gs-sp-cards gs-pop-list' } );
			( D.popups || [] ).forEach( function ( p ) {
				var card = popupCard( p );
				list.appendChild( card );
				if ( openSettings === p.id ) {
					list.appendChild( settingsForm( p, card ) );
				}
			} );
			if ( ! ( D.popups || [] ).length ) {
				list.appendChild( h( 'p', { class: 'gs-st-muted' }, __( 'No popups yet. Name one above and pick a starting design.', 'gend-society' ) ) );
			}
			content.appendChild( section( 1, __( 'Popups', 'gend-society' ), __( 'Edit design opens a popup in the visual builder, at its real size. Settings holds its size, look, backdrop, animation and when, where and to whom it opens.', 'gend-society' ), list, h( 'div', { class: 'gs-dp-newdash' }, name, tpl, add ) ) );
			content.appendChild( section( 2, __( 'Linking to a popup', 'gend-society' ), __( 'Any button or link whose address is #popup-<link name> opens that popup - in the builder, pick it under Open a popup in a button’s settings. A link to #close-popup inside a popup closes it. Popups that open by themselves still open from their link.', 'gend-society' ), h( 'div' ) ) );
		}

		kit.api( { path: '/gend-society/v1/popups' } ).then( function ( d ) {
			D = d;
			draw();
		}, function ( e ) {
			content.textContent = kit.errMsg( e );
		} );
		return wrap;
	};
}() );
