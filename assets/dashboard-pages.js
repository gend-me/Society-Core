/* GenD Society - Dashboard pages panel (inc/dashboard-pages.php).
   Wallet, Projects and Store My Account in the same layout as Group/Profile Pages (assets/social-pages.js,
   whose styles it reuses): 1) the page layouts, with Edit in the GenD Builder; 2) each dashboard's tabs -
   order, names and which ones show; 3) the look (presets, colours). */
( function () {
	'use strict';
	window.gsStudioPanels = window.gsStudioPanels || {};
	var __ = window.wp && wp.i18n ? wp.i18n.__ : function ( s ) {
		return s;
	};
	var sprintf = window.wp && wp.i18n ? wp.i18n.sprintf : function ( s ) {
		return s;
	};

	window.gsStudioPanels[ 'dashboard-pages' ] = function ( hit, kit ) {
		var h = kit.h;
		var icon = kit.icon;
		var area = hit.item.area;
		var D = null;
		var drawer = null;

		function fail( e ) {
			kit.toast( kit.errMsg( e ), 'error' );
		}

		// One slide-down editor at a time, under the card that opened it (as on Group/Profile Pages).
		function openDrawer( anchor, key, label, url ) {
			if ( drawer && drawer.key === key ) {
				drawer.close();
				return;
			}
			if ( drawer ) {
				drawer.close( true );
			}
			var frame = h( 'iframe', { class: 'gs-sp-frame', src: url, title: label, allow: 'clipboard-read; clipboard-write' } );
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
				// Owner 2026-12-01: only a real Close refreshes the panel. Swapping to another editor (quick) must not:
				// the refresh redrew the rows and dropped the editor that was just opening under the next one.
				if ( ! quick ) {
					load();
				}
			};
			el.appendChild( h( 'div', { class: 'gs-sp-drawer-bar' },
				h( 'span', { class: 'gs-sp-drawer-title' }, icon( 'edit' ), label ),
				h( 'span', { class: 'gs-st-muted' }, __( 'Changes save with the editor’s Save button.', 'gend-society' ) ),
				h( 'a', { class: 'gs-st-btn is-ghost is-sm', href: ( function ( u ) { u = u.replace( /([?&])gs_studio_embed=1&?/, '$1' ).replace( /[?&]$/, '' ); return u + ( u.indexOf( '?' ) === -1 ? '?' : '&' ) + 'gs_return=' + encodeURIComponent( location.href ); } )( url ) }, icon( 'external' ), __( 'Full screen', 'gend-society' ) ), // Same tab; the builder's back arrow returns here (gs_return, owner 2026-11-30).
				h( 'button', { type: 'button', class: 'gs-st-btn is-sm', onclick: function () {
					close();
				} }, icon( 'arrow-up-alt2' ), __( 'Close', 'gend-society' ) ) ) );
			el.appendChild( h( 'div', { class: 'gs-sp-drawer-body' }, loader, frame ) );
			anchor.parentNode.insertBefore( el, anchor.nextSibling );
			drawer = { el: el, key: key, close: close, at: Date.now() };
			requestAnimationFrame( function () {
				requestAnimationFrame( function () {
					el.classList.add( 'is-open' );
					setTimeout( function () {
						anchor.scrollIntoView( { behavior: 'smooth', block: 'start' } );
					}, 120 );
				} );
			} );
		}

		function section( n, title, blurb, body, actions ) {
			return h( 'section', { class: 'gs-sp-section' },
				h( 'header', { class: 'gs-sp-sec-head' },
					h( 'span', { class: 'gs-sp-sec-n' }, String( n ) ),
					h( 'div', null, h( 'h2', null, title ), h( 'p', { class: 'gs-st-muted' }, blurb ) ),
					actions ? h( 'div', { class: 'gs-sp-sec-actions' }, actions ) : null ),
				body );
		}

		/* ── 1. Pages ──────────────────────────────────────────────────── */
		function pagesSection( num ) {
			var list = h( 'div', { class: 'gs-sp-cards' } );
			D.pages.forEach( function ( p ) {
				var used = p.usedBy || [];
				var card = h( 'div', { class: 'gs-sp-card' + ( p.customised ? ' is-default' : '' ) },
					h( 'div', { class: 'gs-sp-card-main' },
						h( 'span', { class: 'gs-sp-card-ico' }, icon( 'layout' ) ),
						h( 'div', null, h( 'strong', null, p.title ),
							h( 'div', { class: 'gs-sp-tags' },
								h( 'span', { class: 'gs-st-badge' + ( p.customised ? ' is-custom' : '' ) }, p.customised ? __( 'Customised', 'gend-society' ) : __( 'Standard', 'gend-society' ) ),
								h( 'span', { class: 'gs-st-badge' }, used.length ? sprintf( __( 'Used on %d page(s)', 'gend-society' ), used.length ) : __( 'Not used on a page yet', 'gend-society' ) ) ) ) ),
					h( 'div', { class: 'gs-sp-card-actions' },
						h( 'a', { class: 'gs-st-btn is-ghost is-sm', href: p.previewUrl, target: '_blank', rel: 'noopener' }, icon( 'visibility' ), __( 'Preview', 'gend-society' ) ),
						h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
							openDrawer( card, 'tpl-' + p.slug, p.title, p.editUrl );
						} }, icon( 'edit' ), __( 'Edit', 'gend-society' ) ) ) );
				list.appendChild( card );
				if ( used.length ) {
					list.appendChild( h( 'div', { class: 'gs-dp-used' }, h( 'span', { class: 'gs-st-muted' }, __( 'Pages using it:', 'gend-society' ) ),
						used.map( function ( u ) {
							return h( 'a', { class: 'gs-sp-pill', href: u.url, target: '_blank', rel: 'noopener' }, u.title || __( '(no title)', 'gend-society' ) );
						} ) ) );
				}
			} );
			( D.links || [] ).forEach( function ( l ) {
				list.appendChild( h( 'div', { class: 'gs-sp-card' },
					h( 'div', { class: 'gs-sp-card-main' }, h( 'span', { class: 'gs-sp-card-ico' }, icon( 'admin-generic' ) ), h( 'div', null, h( 'strong', null, l.title ), h( 'p', { class: 'gs-st-muted' }, l.blurb ) ) ),
					h( 'div', { class: 'gs-sp-card-actions' }, h( 'a', { class: 'gs-st-btn is-sm', href: l.url }, icon( 'external' ), __( 'Open', 'gend-society' ) ) ) ) );
			} );
			return section( num, __( 'Page layouts', 'gend-society' ),
				__( 'The layout every page with this dashboard uses. Edit opens it in the visual builder: every part, including the live dashboard, has its own settings there.', 'gend-society' ), list );
		}

		/* ── Custom team dashboards (Projects, chat onboarding) in the builder ── */
		function teamDashSection( num ) {
			var list = h( 'div', { class: 'gs-sp-cards' } );
			var edit = function ( d, card, btn ) {
				if ( d.inBuilder && d.editUrl ) {
					openDrawer( card, 'dash-' + d.id, d.title, d.editUrl );
					return;
				}
				btn.disabled = true;
				kit.api( { path: '/gend-society/v1/team-dashboards/' + encodeURIComponent( d.id ) + '/edit', method: 'POST' } ).then( function ( r ) {
					btn.disabled = false;
					d.inBuilder = true;
					d.canUndo = true;
					d.editUrl = r.editUrl;
					kit.toast( __( 'Turned into builder blocks. Its old sections are kept: Undo puts them back.', 'gend-society' ), 'ok' );
					openDrawer( card, 'dash-' + d.id, d.title, r.editUrl );
				}, function ( e ) {
					btn.disabled = false;
					fail( e );
				} );
			};
			D.teamDashboards.forEach( function ( d ) {
				var btn = h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm' }, icon( 'edit' ), __( 'Edit', 'gend-society' ) );
				var card = h( 'div', { class: 'gs-sp-card' + ( d.inBuilder ? ' is-default' : '' ) },
					h( 'div', { class: 'gs-sp-card-main' },
						h( 'span', { class: 'gs-sp-card-ico' }, icon( 'chart-area' ) ),
						h( 'div', null, h( 'strong', null, d.title || d.id ),
							d.description ? h( 'p', { class: 'gs-st-muted' }, d.description ) : null,
							h( 'div', { class: 'gs-sp-tags' },
								h( 'span', { class: 'gs-st-badge' + ( d.inBuilder ? ' is-custom' : '' ) }, d.inBuilder ? __( 'Builder blocks', 'gend-society' ) : sprintf( __( '%d section(s)', 'gend-society' ), d.sections ) ),
								h( 'span', { class: 'gs-st-badge' }, d.fromChat ? __( 'Built in chat onboarding', 'gend-society' ) : __( 'Built in Projects', 'gend-society' ) ),
								d.onDashboard ? h( 'span', { class: 'gs-st-badge' }, __( 'Tab on the Projects dashboard', 'gend-society' ) ) : null ) ) ),
					h( 'div', { class: 'gs-sp-card-actions' },
						d.canUndo ? h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
							if ( ! window.confirm( __( 'Put this dashboard’s old sections back? Changes made in the builder stay saved in its page but stop showing.', 'gend-society' ) ) ) {
								return;
							}
							kit.api( { path: '/gend-society/v1/team-dashboards/' + encodeURIComponent( d.id ) + '/undo', method: 'POST' } ).then( function () {
								kit.toast( __( 'Old sections restored.', 'gend-society' ), 'ok' );
								load();
							}, fail );
						} }, icon( 'undo' ), __( 'Undo', 'gend-society' ) ) : null,
						btn ) );
				btn.addEventListener( 'click', function () {
					edit( d, card, btn );
				} );
				list.appendChild( card );
			} );
			if ( ! D.teamDashboards.length ) {
				list.appendChild( h( 'p', { class: 'gs-st-muted' }, __( 'No custom dashboards yet. Make one here, or ask the chat to build one.', 'gend-society' ) ) );
			}
			var name = h( 'input', { type: 'text', class: 'gs-st-input', placeholder: __( 'New dashboard name, e.g. Warehouse', 'gend-society' ), maxlength: 80 } );
			// Starting point and audience (2026-12-01): contracts & payments, projects, sales, sequences, member home…
			var tplSel = h( 'select', { class: 'gs-st-input', 'aria-label': __( 'Start from', 'gend-society' ) }, ( D.dashTemplates || [] ).map( function ( t ) {
				return h( 'option', { value: t.key, title: t.about }, t.label );
			} ) );
			var audSel = h( 'select', { class: 'gs-st-input', 'aria-label': __( 'Who sees it', 'gend-society' ) }, ( D.dashAudiences || [] ).map( function ( a ) {
				return h( 'option', { value: a.key }, a.label );
			} ) );
			var tplAbout = h( 'span', { class: 'gs-st-muted gs-dp-tplabout' } );
			var syncAbout = function () {
				var t = ( D.dashTemplates || [] ).filter( function ( x ) {
					return x.key === tplSel.value;
				} )[ 0 ];
				tplAbout.textContent = t ? t.about : '';
			};
			tplSel.addEventListener( 'change', syncAbout );
			syncAbout();
			var add = h( 'button', { type: 'button', class: 'gs-st-btn is-sm', onclick: function () {
				var title = name.value.trim();
				if ( ! title ) {
					name.focus();
					return;
				}
				add.disabled = true;
				kit.api( { path: '/gend-society/v1/team-dashboards', method: 'POST', data: { title: title, template: tplSel.value, audience: audSel.value } } ).then( function ( r ) {
					add.disabled = false;
					D.teamDashboards = r.dashboards || D.teamDashboards;
					draw();
					var card = null;
					wrap.querySelectorAll( '.gs-dp-teamdash .gs-sp-card strong' ).forEach( function ( s ) {
						if ( s.textContent === title ) {
							card = s.closest( '.gs-sp-card' );
						}
					} );
					kit.toast( __( 'Dashboard made. Add blocks from Sales, Projects, Warehouse and HR data in the builder.', 'gend-society' ), 'ok' );
					if ( card ) {
						openDrawer( card, 'dash-' + r.id, title, r.editUrl );
					}
				}, function ( e ) {
					add.disabled = false;
					fail( e );
				} );
			} }, icon( 'plus-alt2' ), __( 'New dashboard', 'gend-society' ) );
			var sec = section( num, __( 'Custom dashboards', 'gend-society' ),
				__( 'Dashboards made for your team, including the ones the chat onboarding builds. Edit opens one in the visual builder; the first time, its sections become blocks you can restyle and add to (live data, sales, projects, warehouse, HR).', 'gend-society' ),
				list, h( 'div', { class: 'gs-dp-newdash', style: 'flex-wrap:wrap' }, name, D.dashTemplates && D.dashTemplates.length ? tplSel : null, D.dashAudiences && D.dashAudiences.length ? audSel : null, add, tplAbout ) );
			sec.classList.add( 'gs-dp-teamdash' );
			return sec;
		}

		/* ── Popups (workspace, task) ──────────────────────────────────── */
		function popupSection( num ) {
			var list = h( 'div', { class: 'gs-dp-popups' } );
			var fieldsFor = {
				background: [ __( 'Background', 'gend-society' ), 'color' ],
				accent: [ __( 'Accent', 'gend-society' ), 'color' ],
				radius: [ __( 'Corners (px)', 'gend-society' ), 'number', 0, 40 ],
				width: [ __( 'Width (px)', 'gend-society' ), 'number', 360, 1800 ],
				backdrop: [ __( 'Backdrop darkness (%)', 'gend-society' ), 'number', 0, 99 ],
				blur: [ __( 'Backdrop blur (px)', 'gend-society' ), 'number', 0, 40 ],
				animation: [ __( 'Opening animation', 'gend-society' ), 'select' ]
			};
			var anims = [ [ '', __( 'Standard', 'gend-society' ) ], [ 'none', __( 'None', 'gend-society' ) ], [ 'fade', __( 'Fade', 'gend-society' ) ], [ 'rise', __( 'Rise', 'gend-society' ) ], [ 'zoom', __( 'Zoom', 'gend-society' ) ], [ 'slide', __( 'Slide in', 'gend-society' ) ] ];
			D.popups.forEach( function ( p ) {
				var vals = Object.assign( {}, p.values || {} );
				var save = kit.debounce( function () {
					kit.api( { path: '/gend-society/v1/dashboard-pages/popups', method: 'POST', data: { key: p.key, values: vals } } ).then( function () {
						kit.toast( sprintf( __( '%s saved.', 'gend-society' ), p.title ), 'ok' );
					}, fail );
				}, 600 );
				var grid = h( 'div', { class: 'gs-dp-fields gs-dp-popup-fields' } );
				Object.keys( fieldsFor ).forEach( function ( k ) {
					var f = fieldsFor[ k ];
					var set = function ( v ) {
						if ( v === '' ) {
							delete vals[ k ];
						} else {
							vals[ k ] = v;
						}
						save();
					};
					var input;
					if ( f[ 1 ] === 'select' ) {
						input = h( 'select', { class: 'gs-st-input', onchange: function ( e ) {
							set( e.target.value );
						} }, anims.map( function ( o ) {
							return h( 'option', { value: o[ 0 ], selected: ( vals[ k ] || '' ) === o[ 0 ] ? true : null }, o[ 1 ] );
						} ) );
					} else if ( f[ 1 ] === 'color' ) {
						var txt = h( 'input', { type: 'text', class: 'gs-st-input', value: vals[ k ] || '', placeholder: __( 'Standard', 'gend-society' ), oninput: function ( e ) {
							set( e.target.value.trim() );
						} } );
						var pick = h( 'input', { type: 'color', value: /^#[0-9a-f]{6}$/i.test( vals[ k ] || '' ) ? vals[ k ] : '#7c5cff', oninput: function ( e ) {
							txt.value = e.target.value;
							set( e.target.value );
						} } );
						input = h( 'span', { class: 'gs-dp-color' }, pick, txt );
					} else {
						input = h( 'input', { type: 'number', class: 'gs-st-input', min: f[ 2 ], max: f[ 3 ], value: vals[ k ] || '', placeholder: __( 'Standard', 'gend-society' ), oninput: function ( e ) {
							set( e.target.value.trim() );
						} } );
					}
					grid.appendChild( h( 'label', { class: 'gs-dp-field' }, h( 'span', null, f[ 0 ] ), input ) );
				} );
				list.appendChild( h( 'div', { class: 'gs-sp-card gs-dp-popup' },
					h( 'div', { class: 'gs-sp-card-main' }, h( 'span', { class: 'gs-sp-card-ico' }, icon( 'welcome-widgets-menus' ) ), h( 'div', null, h( 'strong', null, p.title ), h( 'p', { class: 'gs-st-muted' }, p.about ) ) ),
					grid ) );
			} );
			return section( num, __( 'Popups', 'gend-society' ),
				__( 'How the project workspace and task popups look when they open: background, accent, corners, width, the backdrop behind them and the opening animation. Leave a field empty for the standard look.', 'gend-society' ), list );
		}

		/* ── 2. Tabs (a dashboard's tabs, or My Account's menu) ────────── */
		function tabRows( tag, rows, withEdit, noPages ) {
			var list = h( 'div', { class: 'gs-sp-menu' } );
			var save = kit.debounce( function () {
				kit.api( { path: '/gend-society/v1/dashboard-pages/tabs', method: 'POST', data: { tag: tag, tabs: rows.map( function ( r ) {
					return { key: r.key, label: r.label, hidden: r.hidden };
				} ) } } ).then( function () {
					kit.toast( __( 'Saved.', 'gend-society' ), 'ok' );
				}, fail );
			}, 500 );
			var draw = function () {
				list.textContent = '';
				rows.forEach( function ( r, i ) {
					var row = h( 'div', { class: 'gs-sp-row gs-dp-row' + ( r.hidden ? ' is-hidden' : '' ) },
						h( 'div', { class: 'gs-dp-move' },
							h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', disabled: i === 0 ? true : null, 'aria-label': __( 'Move up', 'gend-society' ), onclick: function () {
								rows.splice( i - 1, 0, rows.splice( i, 1 )[ 0 ] );
								draw();
								save();
							} }, icon( 'arrow-up-alt2' ) ),
							h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', disabled: i === rows.length - 1 ? true : null, 'aria-label': __( 'Move down', 'gend-society' ), onclick: function () {
								rows.splice( i + 1, 0, rows.splice( i, 1 )[ 0 ] );
								draw();
								save();
							} }, icon( 'arrow-down-alt2' ) ) ),
						h( 'input', { type: 'text', class: 'gs-st-input gs-sp-title', value: r.label, placeholder: r.defaultLabel, 'aria-label': sprintf( __( 'Name of %s', 'gend-society' ), r.defaultLabel ), oninput: function ( e ) {
							r.label = e.target.value.trim() === r.defaultLabel ? '' : e.target.value.trim();
							save();
						} } ),
						h( 'span', { class: 'gs-dp-key' }, '/' + r.key ),
						withEdit && r.canEdit ? h( 'button', { type: 'button', class: 'gs-st-btn is-sm' + ( r.customised ? ' is-primary' : '' ), onclick: function () {
							var anchor = row;
							( r.editUrl ? Promise.resolve( { editUrl: r.editUrl } ) : kit.api( { path: '/gend-society/v1/studio/wc-account-endpoints', method: 'POST', data: { action: 'create', endpoint: r.key, label: r.label || r.defaultLabel } } ) ).then( function ( res ) {
								var url = ( res && ( res.editUrl || ( res.endpoint && res.endpoint.editUrl ) ) ) || '';
								if ( ! url ) {
									load();
									return;
								}
								r.editUrl = url;
								r.customised = true;
								openDrawer( anchor, 'ep-' + r.key, r.label || r.defaultLabel, url );
							}, fail );
						} }, icon( 'edit' ), r.customised ? __( 'Edit page', 'gend-society' ) : __( 'Design page', 'gend-society' ) ) : null,
						// 2026-12-01 (owner): every dashboard tab gets its own editable page.
						! withEdit && ! noPages ? h( 'button', { type: 'button', class: 'gs-st-btn is-sm' + ( r.pageId ? ' is-primary' : '' ), onclick: function () {
							var anchor = row;
							if ( r._busy || ( drawer && drawer.key === 'tab-' + tag + '-' + r.key && Date.now() - ( drawer.at || 0 ) < 4000 ) ) {
								return; // Owner 2026-12-01: a second click while it opened closed the editor.
							}
							r._busy = true;
							setTimeout( function () {
								r._busy = false;
							}, 4000 );
							// Always asks: a page still holding only the starting block is split into parts first.
							kit.api( { path: '/gend-society/v1/dashboard-tab-page', method: 'POST', data: { tag: tag, tab: r.key } } ).then( function ( res ) {
								r.pageUrl = res.editUrl;
								r.pageId = res.pageId || r.pageId;
								openDrawer( anchor, 'tab-' + tag + '-' + r.key, r.label || r.defaultLabel, res.editUrl );
							}, fail );
						} }, icon( 'edit' ), r.pageId ? __( 'Edit page', 'gend-society' ) : __( 'Edit', 'gend-society' ) ) : null,
						r.locked ? h( 'span', { class: 'gs-st-muted' }, __( 'Always shown', 'gend-society' ) ) : h( 'button', { type: 'button', class: 'gs-sp-eye', 'aria-pressed': r.hidden ? 'false' : 'true', title: r.hidden ? __( 'Hidden: click to show', 'gend-society' ) : __( 'Shown: click to hide', 'gend-society' ), onclick: function () {
							r.hidden = ! r.hidden;
							draw();
							save();
						} }, icon( r.hidden ? 'hidden' : 'visibility' ) ) );
					list.appendChild( row );
					if ( ! withEdit && ! noPages && D.audienceOptions ) {
						list.appendChild( variantsBox( tag, r ) );
					}
				} );
			};
			draw();
			return list;
		}

		/* Pages per audience (owner 2026-12-01: "the different menu pages by user"): a tab can show a different page
		   to signed-out visitors, a site role (vendor, customer...) or a member type; the first that matches shows. */
		function variantsBox( tag, r ) {
			var O = D.audienceOptions || { roles: {}, memberTypes: {} };
			r.variants = r.variants || [];
			var box = h( 'div', { class: 'gs-dp-variants' } );
			var paint = function () {
				box.textContent = '';
				r.variants.forEach( function ( v, i ) {
					var line = h( 'div', { class: 'gs-dp-variant' },
						h( 'span', { class: 'gs-st-badge is-custom' }, __( 'Page for', 'gend-society' ) ),
						h( 'strong', null, v.label ),
						i > 0 ? h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', title: __( 'Checked earlier', 'gend-society' ), onclick: function () {
							r.variants.splice( i - 1, 0, r.variants.splice( i, 1 )[ 0 ] );
							r.variants.forEach( function ( x, k ) {
								kit.api( { path: '/gend-society/v1/dashboard-tab-page/' + x.id, method: 'POST', data: { order: k } } );
							} );
							paint();
						} }, icon( 'arrow-up-alt2' ) ) : null,
						h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
							openDrawer( line, 'tabv-' + v.id, ( r.label || r.defaultLabel ) + ' — ' + v.label, v.editUrl );
						} }, icon( 'edit' ), __( 'Edit page', 'gend-society' ) ),
						h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
							if ( ! window.confirm( sprintf( __( 'Delete the page for %s? They will see the tab’s main page again.', 'gend-society' ), v.label ) ) ) {
								return;
							}
							kit.api( { path: '/gend-society/v1/dashboard-tab-page/' + v.id, method: 'DELETE' } ).then( function () {
								r.variants.splice( i, 1 );
								paint();
							}, fail );
						} }, icon( 'trash' ) ) );
					box.appendChild( line );
				} );
				var opt = function ( map ) {
					return Object.keys( map ).map( function ( k ) {
						return h( 'option', { value: k }, map[ k ] );
					} );
				};
				var who = h( 'select', { class: 'gs-st-input' }, h( 'option', { value: 'in' }, __( 'Signed-in members', 'gend-society' ) ), h( 'option', { value: 'out' }, __( 'Signed-out visitors', 'gend-society' ) ) );
				var role = h( 'select', { class: 'gs-st-input' }, [ h( 'option', { value: '' }, __( 'Any site role', 'gend-society' ) ) ].concat( opt( O.roles || {} ) ) );
				var type = h( 'select', { class: 'gs-st-input' }, [ h( 'option', { value: '' }, __( 'Any member type', 'gend-society' ) ) ].concat( opt( O.memberTypes || {} ) ) );
				who.addEventListener( 'change', function () {
					role.disabled = type.disabled = who.value === 'out';
				} );
				var add = h( 'button', { type: 'button', class: 'gs-st-btn is-sm', onclick: function () {
					var aud = { who: who.value, roles: role.value && who.value !== 'out' ? [ role.value ] : [], memberTypes: type.value && who.value !== 'out' ? [ type.value ] : [] };
					if ( aud.who === 'in' && ! aud.roles.length && ! aud.memberTypes.length && ! window.confirm( __( 'A page for every signed-in member replaces the main page for all of them. Continue?', 'gend-society' ) ) ) {
						return;
					}
					add.disabled = true;
					kit.api( { path: '/gend-society/v1/dashboard-tab-page', method: 'POST', data: { tag: tag, tab: r.key, audience: aud } } ).then( function ( v ) {
						r.variants.push( v );
						paint();
						var last = box.querySelectorAll( '.gs-dp-variant' );
						openDrawer( last[ last.length - 1 ], 'tabv-' + v.id, ( r.label || r.defaultLabel ) + ' — ' + v.label, v.editUrl );
						kit.toast( __( 'Page made from the tab’s main page. Change it for this audience and save.', 'gend-society' ), 'ok' );
					}, function ( e ) {
						add.disabled = false;
						fail( e );
					} );
				} }, icon( 'plus-alt2' ), __( 'Add page', 'gend-society' ) );
				box.appendChild( h( 'div', { class: 'gs-dp-variant-new' }, h( 'span', { class: 'gs-st-muted' }, __( 'Different page for', 'gend-society' ) ), who, role, type, add ) );
			};
			paint();
			return box;
		}

		/* ── 3. Look ───────────────────────────────────────────────────── */
		function lookSection( n ) {
			var body = h( 'div', { class: 'gs-sp-cards' } );
			if ( D.look && kit.scxCard ) {
				body.appendChild( kit.scxCard( D.look ) );
			}
			return body.childNodes.length ? section( n, __( 'Look', 'gend-society' ), __( 'Colours and sections for the whole area. Each block in the builder can still have its own.', 'gend-society' ), body ) : null;
		}

		if ( ! document.getElementById( 'gs-dp-variants-css' ) ) {
			document.head.appendChild( h( 'style', { id: 'gs-dp-variants-css' }, '.gs-dp-variants{display:grid;gap:6px;margin:-2px 0 10px 44px;padding:8px 12px;border-left:2px solid rgba(255,255,255,.1)}.gs-dp-variant,.gs-dp-variant-new{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.gs-dp-variant strong{margin-right:auto}.gs-dp-variant-new .gs-st-input{width:auto;min-width:150px}.gs-dp-pm{display:grid;gap:18px}.gs-dp-sub h3{margin:0 0 4px;font-size:16px}.gs-dp-sub>p{margin:0 0 10px}details.gs-dp-sub>summary{cursor:pointer;font-weight:600;padding:10px 0}' ) );
		}
		var content = h( 'div', { class: 'gs-sp-sections' }, kit.loadingView() );
		var wrap = h( 'div', { class: 'gs-st-pad gs-sp' }, kit.crumbs( hit ), h( 'h1', { class: 'gs-st-title' }, hit.item.label ), h( 'p', { class: 'gs-st-intro gs-dp-intro' } ), content );

		function draw() {
			content.textContent = '';
			wrap.querySelector( '.gs-dp-intro' ).textContent = D.intro || '';
			var n = 1;
			var grid = D.presets && kit.presetGrid ? kit.presetGrid( D.presets ) : null;
			if ( grid ) {
				content.appendChild( section( n++, __( 'Style', 'gend-society' ), __( 'A ready-made look for every part of this dashboard, applied in one click. Colours and sections can still be set per block in the builder.', 'gend-society' ), grid ) );
			}
			var ps = pagesSection( n++ );
			if ( D.applyLayout ) {
				// 2026-12-01 (owner): the apply page every posting uses (/apply/<posting>/), designed once.
				var AL = D.applyLayout;
				var acard = h( 'div', { class: 'gs-sp-card' + ( AL.pageId ? ' is-default' : '' ) },
					h( 'div', { class: 'gs-sp-card-main' }, h( 'span', { class: 'gs-sp-card-ico' }, icon( 'id-alt' ) ),
						h( 'div', null, h( 'strong', null, __( 'Apply page', 'gend-society' ) ),
							h( 'p', { class: 'gs-st-muted' }, __( 'The page every posting opens at /apply/<posting>/: its layout around the posting and its form, the agreement and anything you add. Each posting’s own text and form fill the Apply Posting block.', 'gend-society' ) ),
							h( 'div', { class: 'gs-sp-tags' }, h( 'span', { class: 'gs-st-badge' + ( AL.pageId ? ' is-custom' : '' ) }, AL.pageId ? __( 'Designed', 'gend-society' ) : __( 'Standard', 'gend-society' ) ) ) ) ),
					h( 'div', { class: 'gs-sp-card-actions' },
						AL.pageId ? h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
							if ( ! window.confirm( __( 'Go back to the standard apply page? The layout is moved to the trash.', 'gend-society' ) ) ) {
								return;
							}
							kit.api( { path: '/gend-society/v1/apply-layout', method: 'POST', data: { remove: 1 } } ).then( load, fail );
						} }, icon( 'image-rotate' ), __( 'Standard', 'gend-society' ) ) : null,
						h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
							( AL.editUrl ? Promise.resolve( { editUrl: AL.editUrl } ) : kit.api( { path: '/gend-society/v1/apply-layout', method: 'POST' } ) ).then( function ( r ) {
								AL.editUrl = r.editUrl;
								AL.pageId = r.pageId || AL.pageId;
								openDrawer( acard, 'apply-layout', __( 'Apply page', 'gend-society' ), r.editUrl );
							}, fail );
						} }, icon( 'edit' ), AL.pageId ? __( 'Edit layout', 'gend-society' ) : __( 'Design the apply page', 'gend-society' ) ) ) );
				content.appendChild( section( n++, __( 'Apply page', 'gend-society' ), __( 'What people see when they open a posting to apply.', 'gend-society' ), h( 'div', { class: 'gs-sp-cards' }, acard ) ) );
			}
			if ( D.teamDashboards ) {
				var ts = teamDashSection( 0 );
				var tsAct = ts.querySelector( '.gs-sp-sec-actions' );
				[].slice.call( ts.children ).forEach( function ( c ) {
					if ( ! c.classList.contains( 'gs-sp-sec-head' ) ) {
						ps.appendChild( c );
					}
				} );
				if ( tsAct ) {
					ps.querySelector( '.gs-sp-sec-head' ).appendChild( tsAct );
				}
				ps.classList.add( 'gs-dp-teamdash' );
				ps.querySelector( '.gs-sp-sec-head h2' ).textContent = __( 'Dashboards & page layouts', 'gend-society' );
				ps.querySelector( '.gs-sp-sec-head p' ).textContent = __( 'The dashboard pages and your team’s own dashboards (including the ones the chat onboarding builds). Edit opens one in the visual builder: every part, including the live dashboard, has its own settings there. New dashboard makes another.', 'gend-society' );
			}
			content.appendChild( ps );
			if ( D.pmLayouts && D.pmLayouts.length ) {
				// 2026-12-01 (owner): the project workspace (sidebar popup) and the task popup, designed in the builder.
				var pmList = h( 'div', { class: 'gs-sp-cards' } );
				D.pmLayouts.forEach( function ( L ) {
					var card = h( 'div', { class: 'gs-sp-card' + ( L.designed ? ' is-default' : '' ) },
						h( 'div', { class: 'gs-sp-card-main' }, h( 'span', { class: 'gs-sp-card-ico' }, icon( L.kind === 'task' ? 'yes-alt' : 'index-card' ) ),
							h( 'div', null, h( 'strong', null, L.title ), h( 'p', { class: 'gs-st-muted' }, L.about ),
								h( 'div', { class: 'gs-sp-tags' }, h( 'span', { class: 'gs-st-badge' + ( L.designed ? ' is-custom' : '' ) }, L.designed ? __( 'Designed', 'gend-society' ) : __( 'Standard layout', 'gend-society' ) ) ) ) ),
						h( 'div', { class: 'gs-sp-card-actions' },
							L.designed ? h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
								if ( ! window.confirm( __( 'Go back to the standard layout? Your design for this popup is replaced.', 'gend-society' ) ) ) {
									return;
								}
								kit.api( { path: '/gend-society/v1/pm-popup-page', method: 'POST', data: { kind: L.kind, reset: 1 } } ).then( load, fail );
							} }, icon( 'image-rotate' ), __( 'Standard layout', 'gend-society' ) ) : null,
							h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
								( L.editUrl ? Promise.resolve( { editUrl: L.editUrl } ) : kit.api( { path: '/gend-society/v1/pm-popup-page', method: 'POST', data: { kind: L.kind } } ) ).then( function ( res ) {
									L.editUrl = res.editUrl;
									openDrawer( card, 'pmp-' + L.kind, L.title, res.editUrl );
								}, fail );
							} }, icon( 'edit' ), __( 'Edit layout', 'gend-society' ) ) ) );
					pmList.appendChild( card );
				} );
				// One place for the popups (owner 2026-12-01: "popups is showing two stylings"): their layouts, their
				// quick style (colours, width, animation) and the workspace's tabs.
				var pmBody = h( 'div', { class: 'gs-dp-pm' }, pmList );
				if ( D.popups && D.popups.length ) {
					var qs = popupSection( 0 );
					var qsBody = h( 'div', null );
					[].slice.call( qs.children ).forEach( function ( c ) {
						if ( ! c.classList.contains( 'gs-sp-sec-head' ) ) {
							qsBody.appendChild( c );
						}
					} );
					pmBody.appendChild( h( 'details', { class: 'gs-dp-sub' }, h( 'summary', null, __( 'Quick style: colours, width, corners, backdrop and opening animation', 'gend-society' ) ), qsBody ) );
				}
				( D.dashboards || [] ).forEach( function ( d ) {
					if ( d.tag === 'psoo_pm_workspace' ) {
						pmBody.appendChild( h( 'div', { class: 'gs-dp-sub' }, h( 'h3', null, __( 'Workspace tabs', 'gend-society' ) ), h( 'p', { class: 'gs-st-muted' }, __( 'The tabs inside the project sidebar: rename, reorder and hide them.', 'gend-society' ) ), tabRows( d.tag, d.tabs, false, true ) ) );
					}
				} );
				content.appendChild( section( n++, __( 'Workspace & task popups', 'gend-society' ), __( 'The sidebar that opens with a project and the popup that opens with a task. Edit layout opens each in the visual builder: move, restyle or remove its parts and add your own blocks.', 'gend-society' ), pmBody ) );
				// The sequence builder (inc/sequence-builder.php, owner 2026-12-01): one style for the sequence cards and
				// every sequence popup, wherever sequences show.
				if ( D.sequences && kit.scxCard ) {
					content.appendChild( section( n++, __( 'Sequence builder', 'gend-society' ), __( 'The sequence cards and the New sequence, Manage and task popups, on every dashboard and group page: colours, parts to hide and wording. Width, corners and opening animation are with the popups’ quick style above; the Sequences block puts a group’s board on any page.', 'gend-society' ), kit.scxCard( D.sequences ) ) );
				}
			} else if ( D.popups && D.popups.length ) {
				content.appendChild( popupSection( n++ ) );
			}
			( D.dashboards || [] ).forEach( function ( d ) {
				if ( d.tag === 'psoo_pm_workspace' && D.pmLayouts && D.pmLayouts.length ) {
					return; // Shown with the popups.
				}
				content.appendChild( section( n++, d.title, __( 'Move tabs into order, rename them and hide the ones you don’t need. It applies wherever this dashboard shows.', 'gend-society' ), tabRows( d.tag, d.tabs, false, d.noPages ) ) );
			} );
			if ( D.blocks && D.blocks.length ) {
				var bl = h( 'div', { class: 'gs-sp-cards' } );
				D.blocks.forEach( function ( b ) {
					var editBox = h( 'div', { class: 'gs-dp-blockedit', hidden: true } );
					var openEdit = function () {
						if ( ! editBox.hidden ) {
							editBox.hidden = true;
							editBox.textContent = '';
							return;
						}
						editBox.hidden = false;
						editBox.textContent = '';
						editBox.appendChild( kit.loadingView() );
						kit.api( { path: '/gend-society/v1/live-blocks/defaults?tag=' + encodeURIComponent( b.tag ) } ).then( function ( d ) {
							var vals = Object.assign( {}, d.values || {} );
							var base = ( window.gsStudio && window.gsStudio.homeUrl ) || '/';
							var frame = h( 'iframe', { class: 'gs-dp-preview', title: b.title } );
							var paint = kit.debounce( function () {
								frame.src = base + ( base.indexOf( '?' ) === -1 ? '?' : '&' ) + 'gs_studio_shortcode=' + encodeURIComponent( b.tag ) + '&gs_live_block=' + encodeURIComponent( JSON.stringify( { atts: vals } ) );
							}, 400 );
							window.addEventListener( 'message', function ( e ) {
								if ( e.source === frame.contentWindow && e.data && e.data.gsPreviewHeight ) {
									frame.style.height = Math.max( 120, Math.min( 2400, e.data.gsPreviewHeight ) ) + 'px';
								}
							} );
							var nice = function ( n ) {
								return n.replace( /[_-]+/g, ' ' ).replace( /^\w/, function ( c ) {
									return c.toUpperCase();
								} );
							};
							var fields = h( 'div', { class: 'gs-dp-fields' } );
							( d.atts || [] ).forEach( function ( at ) {
								var def = String( at.default || '' );
								var cur = vals[ at.name ] !== undefined ? String( vals[ at.name ] ) : '';
								var set = function ( v ) {
									if ( v === '' || v === def ) {
										delete vals[ at.name ];
									} else {
										vals[ at.name ] = v;
									}
									paint();
								};
								var input;
								if ( at.options && at.options.length ) {
									input = h( 'select', { class: 'gs-st-input', onchange: function ( e ) {
										set( e.target.value );
									} }, at.options.map( function ( o ) {
										return h( 'option', { value: o[ 0 ], selected: ( cur || def ) === o[ 0 ] ? true : null }, o[ 1 ] );
									} ) );
								} else if ( [ 'yes', 'no' ].indexOf( def ) !== -1 ) {
									input = h( 'input', { type: 'checkbox', checked: ( cur || def ) === 'yes' ? true : null, onchange: function ( e ) {
										set( e.target.checked ? 'yes' : 'no' );
									} } );
								} else {
									input = h( 'input', { type: 'text', class: 'gs-st-input', value: cur, placeholder: def, oninput: function ( e ) {
										set( e.target.value.trim() );
									} } );
								}
								fields.appendChild( h( 'label', { class: 'gs-dp-field' }, h( 'span', null, nice( at.name ) ), input ) );
							} );
							var save = h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
								save.disabled = true;
								kit.api( { path: '/gend-society/v1/live-blocks/defaults', method: 'POST', data: { tag: b.tag, values: vals } } ).then( function () {
									save.disabled = false;
									kit.toast( sprintf( __( '%s saved: every place it shows uses these unless a block sets its own.', 'gend-society' ), b.title ), 'ok' );
								}, function ( e ) {
									save.disabled = false;
									fail( e );
								} );
							} }, icon( 'saved' ), __( 'Save for the whole site', 'gend-society' ) );
							editBox.textContent = '';
							editBox.appendChild( h( 'div', { class: 'gs-dp-blockedit-grid' },
								h( 'div', null, h( 'h4', null, __( 'Options', 'gend-society' ) ), fields, h( 'div', { class: 'gs-st-row' }, save ) ),
								h( 'div', null, h( 'h4', null, __( 'Preview', 'gend-society' ) ), frame ) ) );
							if ( kit.scxCard ) {
								editBox.appendChild( h( 'h4', null, __( 'Colours & wording', 'gend-society' ) ) );
								editBox.appendChild( kit.scxCard( b.tag ) );
							}
							paint();
						}, function ( e ) {
							editBox.textContent = kit.errMsg( e );
						} );
					};
					bl.appendChild( h( 'div', { class: 'gs-sp-card' },
						h( 'div', { class: 'gs-sp-card-main' }, h( 'span', { class: 'gs-sp-card-ico' }, icon( 'screenoptions' ) ), h( 'div', null, h( 'strong', null, b.title ), h( 'p', { class: 'gs-st-muted' }, b.about ) ) ),
						h( 'div', { class: 'gs-sp-card-actions' }, h( 'button', { type: 'button', class: 'gs-st-btn is-ghost is-sm', onclick: function () {
							var code = '<!-- wp:' + b.block + ' /-->';
							var done = function () {
								kit.toast( sprintf( __( '“%s” copied: paste it into any page or template, or add it from the builder’s widget library.', 'gend-society' ), b.title ), 'ok' );
							};
							if ( navigator.clipboard ) {
								navigator.clipboard.writeText( code ).then( done, done );
							} else {
								done();
							}
						} }, icon( 'admin-page' ), __( 'Copy block', 'gend-society' ) ),
						h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: openEdit }, icon( 'edit' ), __( 'Edit', 'gend-society' ) ) ) ) );
					bl.appendChild( editBox );
				} );
				content.appendChild( section( n++, __( 'Blocks', 'gend-society' ), __( 'The parts you can place in the page layouts above (or any page). In the builder each has its own settings: what it shows, its look - card, corners, hover - and an entrance animation.', 'gend-society' ), bl ) );
			}
			if ( D.wcMenu ) {
				if ( D.accountLayout ) {
					// 2026-12-01 (owner): one layout for every tab - the menu (horizontal / vertical, tabs or buttons), the frame
					// and the tab content (page loads or no reload).
					var L = D.accountLayout;
					var lcard = h( 'div', { class: 'gs-sp-card' + ( L.pageId ? ' is-default' : '' ) },
						h( 'div', { class: 'gs-sp-card-main' }, h( 'span', { class: 'gs-sp-card-ico' }, icon( 'layout' ) ),
							h( 'div', null, h( 'strong', null, __( 'Account layout', 'gend-society' ) ),
								h( 'p', { class: 'gs-st-muted' }, L.pageId
									? __( 'The menu and frame every My Account tab shows in. Select the Account Menu for horizontal or vertical, pills, tabs or underline, or Make it editable for one button per item; select the Account Tab Content to switch tabs with or without reloading.', 'gend-society' )
									: __( 'Design the menu and frame once, for every tab. This also takes the menu copy out of each tab page below (their previous versions are kept).', 'gend-society' ) ) ) ),
						h( 'div', { class: 'gs-sp-card-actions' }, h( 'button', { type: 'button', class: 'gs-st-btn is-primary is-sm', onclick: function () {
							if ( ! L.pageId && ! window.confirm( __( 'Make the account layout? Each tab page’s own copy of the menu is removed (a revision of every page is kept).', 'gend-society' ) ) ) {
								return;
							}
							( L.editUrl ? Promise.resolve( { editUrl: L.editUrl } ) : kit.api( { path: '/gend-society/v1/account-layout', method: 'POST' } ) ).then( function ( r ) {
								if ( ! L.pageId && r.stripped ) {
									kit.toast( sprintf( __( 'Account layout made. The menu was taken out of %d tab pages.', 'gend-society' ), r.stripped.length ), 'ok' );
								}
								L.pageId = r.pageId || L.pageId;
								L.editUrl = r.editUrl;
								openDrawer( lcard, 'acct-layout', __( 'Account layout', 'gend-society' ), r.editUrl );
							}, fail );
						} }, icon( 'edit' ), L.pageId ? __( 'Edit layout', 'gend-society' ) : __( 'Design the account layout', 'gend-society' ) ) ) );
					content.appendChild( section( n++, __( 'Account layout', 'gend-society' ), __( 'One design for the menu and frame around every tab.', 'gend-society' ), h( 'div', { class: 'gs-sp-cards' }, lcard ) ) );
				}
				content.appendChild( section( n++, __( 'Menu & pages', 'gend-society' ), __( 'Move menu pages into order, rename them and hide the ones you don’t need. Design page opens a page’s own layout in the visual builder.', 'gend-society' ), tabRows( 'woocommerce_my_account', D.wcMenu, true ) ) );
			}
			var look = lookSection( n );
			if ( look ) {
				content.appendChild( look );
			}
		}

		function load() {
			return kit.api( { path: '/gend-society/v1/dashboard-pages/' + area } ).then( function ( d ) {
				D = d;
				draw();
			}, function ( e ) {
				content.textContent = kit.errMsg( e );
			} );
		}
		load();
		return wrap;
	};
}() );
