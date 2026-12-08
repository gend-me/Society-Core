/* GenD Society - Live blocks (inc/live-blocks.php).
   Every live-data feature as a block with the same settings: Content, Layout
   (the feature's own options), Sections, Colours, Visibility, Empty state and
   Advanced CSS; Style (colours, type, border, shadow) comes from block supports.
   Also gives the Sales blocks these settings. Live preview in the canvas. */
( function ( wp ) {
	'use strict';
	var cfg = window.gsLiveBlocks;
	if ( ! wp || ! wp.blocks || ! cfg ) {
		return;
	}
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var C = wp.components;

	var texts = {}; // tag => promise of the feature's texts

	function loadTexts( tag ) {
		if ( ! texts[ tag ] ) {
			texts[ tag ] = wp.apiFetch( { path: '/gend-society/v1/studio/shortcode-custom?tag=' + encodeURIComponent( tag ) } ).then( function ( r ) {
				return r.texts || [];
			}, function () {
				return [];
			} );
		}
		return texts[ tag ];
	}

	// What the preview needs: every setting except the Style supports (the canvas applies those to the wrapper).
	function previewAttrs( a ) {
		return {
			custom: a.custom || {},
			atts: a.atts || {},
			visibility: a.visibility || {},
			heading: a.heading || '',
			headingLevel: a.headingLevel || 2,
			emptyMessage: a.emptyMessage || '',
		};
	}

	function previewSrc( tag, attrs ) {
		return cfg.previewUrl + ( cfg.previewUrl.indexOf( '?' ) === -1 ? '?' : '&' ) + 'gs_studio_shortcode=' + encodeURIComponent( tag ) + '&gs_live_block=' + encodeURIComponent( JSON.stringify( attrs ) );
	}

	// The feature, live; the preview page posts its height.
	function Preview( props ) {
		var ref = useRef( null );
		var h = useState( 280 );
		var key = JSON.stringify( props.attrs );
		var src = useState( previewSrc( props.tag, props.attrs ) );
		useEffect( function () {
			var t = setTimeout( function () {
				src[ 1 ]( previewSrc( props.tag, props.attrs ) );
			}, 500 );
			return function () {
				clearTimeout( t );
			};
		}, [ key ] );
		useEffect( function () {
			var f = ref.current;
			var win = f && f.ownerDocument.defaultView;
			if ( ! win ) {
				return undefined;
			}
			var onMsg = function ( e ) {
				if ( e.source === f.contentWindow && e.data && e.data.gsPreviewHeight ) {
					h[ 1 ]( Math.max( 80, Math.min( 6000, e.data.gsPreviewHeight ) ) );
				}
			};
			win.addEventListener( 'message', onMsg );
			return function () {
				win.removeEventListener( 'message', onMsg );
			};
		}, [] );
		return el( 'iframe', { ref: ref, src: src[ 0 ], title: props.title, tabIndex: -1, style: { display: 'block', width: '100%', height: h[ 0 ] + 'px', border: 0, borderRadius: 'inherit', pointerEvents: 'none', background: 'transparent' } } );
	}

	function Wording( props ) {
		var list = useState( null );
		useEffect( function () {
			loadTexts( props.tag ).then( list[ 1 ] );
		}, [ props.tag ] );
		if ( ! list[ 0 ] ) {
			return el( C.Spinner );
		}
		if ( ! list[ 0 ].length ) {
			return el( 'p', { className: 'components-base-control__help' }, __( 'No headings or buttons to rename.', 'gend-society' ) );
		}
		var cur = props.custom.texts || {};
		return list[ 0 ].map( function ( t ) {
			return el( C.TextControl, { key: t, label: t, value: cur[ t ] || '', placeholder: t, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, onChange: function ( v ) {
				var next = Object.assign( {}, cur );
				if ( v.trim() ) {
					next[ t ] = v;
				} else {
					delete next[ t ];
				}
				props.set( { texts: next } );
			} } );
		} );
	}

	var BOOLS = [ 'yes', 'no', 'true', 'false', 'on', 'off', '1', '0' ];
	function nice( name ) {
		return name.replace( /[_-]+/g, ' ' ).replace( /^\w/, function ( c ) {
			return c.toUpperCase();
		} );
	}

	// The feature's own options, as its code reads them (shortcode attributes).
	function Layout( props ) {
		var atts = props.b.atts || [];
		if ( ! atts.length ) {
			return el( 'p', { className: 'components-base-control__help' }, __( 'This feature has no layout options of its own. Use the Style tab for its look.', 'gend-society' ) );
		}
		var cur = props.value || {};
		var set = function ( k, v ) {
			var next = Object.assign( {}, cur );
			if ( v === '' || v === undefined || v === null ) {
				delete next[ k ];
			} else {
				next[ k ] = v;
			}
			props.onChange( next );
		};
		return atts.map( function ( a ) {
			var def = String( a.default || '' ).replace( /^['"]|['"]$/g, '' );
			var val = cur[ a.name ] !== undefined ? String( cur[ a.name ] ) : '';
			if ( BOOLS.indexOf( def.toLowerCase() ) !== -1 ) {
				var on = def.toLowerCase();
				var yes = { yes: 'yes', no: 'yes', true: 'true', false: 'true', on: 'on', off: 'on', 1: '1', 0: '1' }[ on ];
				var no = { yes: 'no', no: 'no', true: 'false', false: 'false', on: 'off', off: 'off', 1: '0', 0: '0' }[ on ];
				var checked = ( val || on ) === yes;
				return el( C.ToggleControl, { key: a.name, label: nice( a.name ), checked: checked, __nextHasNoMarginBottom: true, onChange: function ( v ) {
					var next = v ? yes : no;
					set( a.name, next === on ? '' : next );
				} } );
			}
			if ( a.options && a.options.length ) {
				return el( C.SelectControl, { key: a.name, label: nice( a.name ), value: val || def, options: a.options.map( function ( o ) {
					return { value: o[ 0 ], label: o[ 1 ] };
				} ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, onChange: function ( v ) {
					set( a.name, v === def ? '' : v );
				} } );
			}
			var isNum = /^-?\d+(\.\d+)?$/.test( def );
			return el( C.TextControl, { key: a.name, label: nice( a.name ), type: isNum ? 'number' : 'text', value: val, placeholder: def, help: def ? __( 'Default:', 'gend-society' ) + ' ' + def : '', __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, onChange: function ( v ) {
				set( a.name, v );
			} } );
		} );
	}

	function Visibility( props ) {
		var v = props.value || {};
		var set = function ( patch ) {
			props.onChange( Object.assign( {}, v, patch ) );
		};
		var roles = v.roles || [];
		return [
			el( C.SelectControl, { key: 'who', label: __( 'Who sees this block', 'gend-society' ), value: v.who || 'all', __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, options: [
				{ value: 'all', label: __( 'Everyone', 'gend-society' ) },
				{ value: 'in', label: __( 'Signed-in members only', 'gend-society' ) },
				{ value: 'out', label: __( 'Visitors only (signed out)', 'gend-society' ) },
			], onChange: function ( x ) {
				set( { who: x } );
			} } ),
			v.who === 'out' ? null : el( C.BaseControl, { key: 'roles', label: __( 'Only these member roles (none ticked = all)', 'gend-society' ), __nextHasNoMarginBottom: true },
				( cfg.roles || [] ).map( function ( r ) {
					return el( C.CheckboxControl, { key: r.value, label: r.label, checked: roles.indexOf( r.value ) !== -1, __nextHasNoMarginBottom: true, onChange: function ( on ) {
						var next = roles.filter( function ( x ) {
							return x !== r.value;
						} );
						if ( on ) {
							next.push( r.value );
						}
						set( { roles: next } );
					} } );
				} )
			),
		];
	}

	function edit( b, name ) {
		return function ( props ) {
			var a = props.attributes;
			var custom = a.custom || {};
			var setCustom = function ( patch ) {
				props.setAttributes( { custom: Object.assign( {}, custom, patch ) } );
			};
			var palette = be.useSettings ? be.useSettings( 'color.palette' )[ 0 ] : [];
			var colors = custom.colors || {};
			var hide = custom.ownHide ? custom.hide || [] : null;
			var blockProps = be.useBlockProps( { className: name.indexOf( '/sales-' ) !== -1 ? 'gs-sales-block gs-live-block' : 'gs-live-block' } );
			var P = C.PanelBody;
			var inspector = el( be.InspectorControls, null,
				el( P, { title: __( 'Content', 'gend-society' ) },
					el( C.TextControl, { label: __( 'Heading above it', 'gend-society' ), value: a.heading || '', __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, onChange: function ( v ) {
						props.setAttributes( { heading: v } );
					} } ),
					a.heading ? el( C.SelectControl, { label: __( 'Heading level', 'gend-society' ), value: String( a.headingLevel || 2 ), options: [ 1, 2, 3, 4, 5, 6 ].map( function ( n ) {
						return { value: String( n ), label: 'H' + n };
					} ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, onChange: function ( v ) {
						props.setAttributes( { headingLevel: parseInt( v, 10 ) } );
					} } ) : null,
					el( 'p', { className: 'components-base-control__help' }, __( 'Rename its headings and buttons below. Changes apply to this block only, on top of the site-wide look.', 'gend-society' ) ),
					el( Wording, { tag: b.tag, custom: custom, set: setCustom } )
				),
				el( P, { title: __( 'Layout', 'gend-society' ), initialOpen: false },
					el( Layout, { b: b, value: a.atts, onChange: function ( v ) {
						props.setAttributes( { atts: v } );
					} } )
				),
				b.sections.length ? el( P, { title: __( 'Sections shown', 'gend-society' ), initialOpen: false },
					el( 'p', { className: 'components-base-control__help' }, hide ? __( 'This block shows only the ticked sections.', 'gend-society' ) : __( 'Using the site-wide choice. Change any to set this block’s own.', 'gend-society' ) ),
					b.sections.map( function ( s ) {
						return el( C.ToggleControl, { key: s.key, label: s.label, checked: hide ? hide.indexOf( s.key ) === -1 : true, __nextHasNoMarginBottom: true, onChange: function ( on ) {
							var next = ( hide || [] ).filter( function ( k ) {
								return k !== s.key;
							} );
							if ( ! on ) {
								next.push( s.key );
							}
							setCustom( { hide: next, ownHide: true } );
						} } );
					} ),
					hide ? el( C.Button, { variant: 'link', onClick: function () {
						setCustom( { hide: [], ownHide: false } );
					} }, __( 'Use the site-wide choice', 'gend-society' ) ) : null
				) : null,
				b.colors.length ? el( P, { title: __( 'Colours', 'gend-society' ), initialOpen: false }, b.colors.map( function ( c ) {
					return el( C.BaseControl, { key: c.key, label: c.label, __nextHasNoMarginBottom: true },
						el( C.ColorPalette, { colors: palette || [], value: colors[ c.key ] || undefined, disableCustomColors: false, enableAlpha: false, clearable: true, onChange: function ( v ) {
							var next = Object.assign( {}, colors );
							if ( v && /^#[0-9a-f]{6}$/i.test( v ) ) {
								next[ c.key ] = v;
							} else {
								delete next[ c.key ];
							}
							setCustom( { colors: next } );
						} } )
					);
				} ) ) : null,
				el( P, { title: __( 'Visibility', 'gend-society' ), initialOpen: false },
					el( Visibility, { value: a.visibility, onChange: function ( v ) {
						props.setAttributes( { visibility: v } );
					} } )
				),
				el( P, { title: __( 'Empty state', 'gend-society' ), initialOpen: false },
					el( C.TextareaControl, { label: __( 'Message when there is nothing to show', 'gend-society' ), help: __( 'Leave empty to show nothing.', 'gend-society' ), value: a.emptyMessage || '', rows: 3, __nextHasNoMarginBottom: true, onChange: function ( v ) {
						props.setAttributes( { emptyMessage: v } );
					} } )
				),
				el( P, { title: __( 'Advanced', 'gend-society' ), initialOpen: false },
					el( C.TextareaControl, { label: __( 'Extra CSS for this block only', 'gend-society' ), value: custom.css || '', rows: 6, __nextHasNoMarginBottom: true, onChange: function ( v ) {
						setCustom( { css: v } );
					} } ),
					el( C.ExternalLink, { href: cfg.studioUrl }, __( 'Site-wide look: Design Studio', 'gend-society' ) )
				)
			);
			return el( 'div', blockProps, inspector, el( Preview, { tag: b.tag, attrs: previewAttrs( a ), title: b.title } ) );
		};
	}

	// The points plugin's own blocks register in the browser too: keep them out of the inserter (the live blocks replace them).
	function hideOld( settings, name ) {
		if ( name.indexOf( 'mycred-' ) === 0 ) {
			settings.supports = Object.assign( {}, settings.supports, { inserter: false } );
		}
		return settings;
	}
	if ( wp.hooks ) {
		wp.hooks.addFilter( 'blocks.registerBlockType', 'gend-society/live-blocks/hide-old', hideOld );
	}
	wp.domReady && wp.domReady( function () {
		wp.blocks.getBlockTypes().forEach( function ( t ) {
			if ( t.name.indexOf( 'mycred-' ) === 0 && ! ( t.supports && t.supports.inserter === false ) ) {
				var s = Object.assign( {}, t );
				wp.blocks.unregisterBlockType( t.name );
				wp.blocks.registerBlockType( t.name, hideOld( s, t.name ) );
			}
		} );
	} );

	// Existing social and group blocks (inc/live-blocks-site.php): the same settings in their sidebar, beside their own.
	if ( wp.hooks && wp.compose && wp.compose.createHigherOrderComponent ) {
		wp.hooks.addFilter( 'editor.BlockEdit', 'gend-society/live-extend', wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
			return function ( props ) {
				var b = cfg.blocks[ props.name ];
				if ( ! b || ! b.extend ) {
					return el( BlockEdit, props );
				}
				var a = props.attributes;
				var custom = a.custom || {};
				var colors = custom.colors || {};
				var setCustom = function ( patch ) {
					props.setAttributes( { custom: Object.assign( {}, custom, patch ) } );
				};
				var palette = be.useSettings ? be.useSettings( 'color.palette' )[ 0 ] : [];
				var P = C.PanelBody;
				return el( wp.element.Fragment, null,
					el( BlockEdit, props ),
					el( be.InspectorControls, null,
						el( P, { title: __( 'Live settings', 'gend-society' ), initialOpen: false },
							el( C.TextControl, { label: __( 'Heading above it', 'gend-society' ), value: a.heading || '', __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, onChange: function ( v ) {
								props.setAttributes( { heading: v } );
							} } ),
							el( C.TextareaControl, { label: __( 'Message when there is nothing to show', 'gend-society' ), value: a.emptyMessage || '', rows: 2, __nextHasNoMarginBottom: true, onChange: function ( v ) {
								props.setAttributes( { emptyMessage: v } );
							} } )
						),
						b.colors.length ? el( P, { title: __( 'Live colours', 'gend-society' ), initialOpen: false }, b.colors.map( function ( c ) {
							return el( C.BaseControl, { key: c.key, label: c.label, __nextHasNoMarginBottom: true },
								el( C.ColorPalette, { colors: palette || [], value: colors[ c.key ] || undefined, clearable: true, onChange: function ( v ) {
									var next = Object.assign( {}, colors );
									if ( v && /^#[0-9a-f]{6}$/i.test( v ) ) {
										next[ c.key ] = v;
									} else {
										delete next[ c.key ];
									}
									setCustom( { colors: next } );
								} } )
							);
						} ) ) : null,
						el( P, { title: __( 'Visibility', 'gend-society' ), initialOpen: false },
							el( Visibility, { value: a.visibility, onChange: function ( v ) {
								props.setAttributes( { visibility: v } );
							} } )
						),
						el( P, { title: __( 'Extra CSS', 'gend-society' ), initialOpen: false },
							el( C.TextareaControl, { label: __( 'For this block only', 'gend-society' ), value: custom.css || '', rows: 5, __nextHasNoMarginBottom: true, onChange: function ( v ) {
								setCustom( { css: v } );
							} } )
						)
					)
				);
			};
		}, 'withGsLiveExtend' ) );
	}

	Object.keys( cfg.blocks ).forEach( function ( name ) {
		var type = wp.blocks.getBlockType( name );
		if ( cfg.blocks[ name ].extend ) {
			return; // Their own editor; the panel above adds the settings.
		}
		if ( type && type.edit ) {
			return;
		}
		var b = cfg.blocks[ name ];
		// Attributes and supports come from the server registration.
		wp.blocks.registerBlockType( name, {
			apiVersion: 3,
			title: b.title,
			icon: b.icon,
			category: b.category,
			edit: edit( b, name ),
			save: function () {
				return null;
			},
		} );
	} );
}( window.wp ) );
