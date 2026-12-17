/**
 * The page lock in the block editor.
 *
 * Administrators get a Locked switch in the page tab. Everyone else, on a
 * locked page, sees a plain line saying what they can still change, and the
 * page structure panel opens so they can jump to any section. Once the page
 * has its layout, the settings sidebar of a Spectra block is hidden for them
 * too, apart from a toolbar button to show or hide it: its colours, spacing, fonts and
 * layout would be refused by the server.
 * Plain JavaScript on the React WordPress already loads: no build step.
 */
( function () {
	'use strict';

	if ( ! window.wp || ! window.blueworxPageLock ) {
		return;
	}

	var config = window.blueworxPageLock;
	var h = wp.element.createElement;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );

	if ( ! Panel || ! wp.plugins || ! wp.data ) {
		return;
	}

	var panelName = 'blueworx-page-lock/blueworx-page-lock';

	// Panels and the structure list live in core/editor from WordPress 6.5 and
	// in core/edit-post before it. Finds whichever one has the function wanted.
	function call( from, name, value ) {
		var stores = [ 'core/editor', 'core/edit-post' ];
		for ( var i = 0; i < stores.length; i++ ) {
			var store = from( stores[ i ] );
			if ( store && typeof store[ name ] === 'function' ) {
				return store[ name ]( value );
			}
		}
	}

	// Whether a block is one of the blocks whose style the lock keeps as built.
	function keepsStyle( name ) {
		var namespace = String( name || '' ).split( '/' )[ 0 ];
		return ( config.styleBlocks || [] ).indexOf( namespace ) !== -1;
	}

	// While one of those blocks is selected, the body says so, and the sheet
	// the server adds hides the block's settings sidebar. The server refuses
	// what those controls change, so there is nothing to offer.
	var hidingStyles = !! config.hideStyles;
	var styleClass = 'blueworx-page-lock-hide-styles';

	// Whether the site lets clients choose a width.
	var widthIsContent = ( config.contentAttrs || [] ).indexOf( 'align' ) !== -1;

	function watchSelection() {
		if ( ! hidingStyles ) {
			return;
		}
		// Spectra's own toolbar buttons for turning text into a heading, for the
		// layout of a container and for its width, named in the person's
		// language. The server keeps all three as built, unless the site lets
		// clients choose a width.
		if ( wp.i18n ) {
			var __ = wp.i18n.__;
			var buttons = document.createElement( 'style' );
			buttons.textContent = [
				__( 'Change HTML tag', 'spectra-blocks' ),
				__( 'Change Layout', 'spectra-blocks' ),
				widthIsContent ? '' : __( 'Align', 'spectra-blocks' ),
			].filter( Boolean ).map( function ( label ) {
				return 'body.' + styleClass + ' .block-editor-block-toolbar [aria-label=' + JSON.stringify( label ) + ']';
			} ).join( ',' ) + '{display:none!important}';
			document.head.appendChild( buttons );
		}
		var last = null;
		wp.data.subscribe( function () {
			var blockEditor = wp.data.select( 'core/block-editor' );
			var id = blockEditor.getSelectedBlockClientId();
			var name = id ? blockEditor.getBlockName( id ) : '';
			var hide = keepsStyle( name );
			if ( hide !== last ) {
				last = hide;
				document.body.classList.toggle( styleClass, hide );
			}
		} );
	}

	// Showing and hiding a block is still theirs to change, so a button in the
	// block's own toolbar offers it while the rest of the sidebar is hidden.
	// Spectra 3 keeps it in responsiveConditions; its older blocks in three
	// flags of their own.
	function VisibilityControl( props ) {
		var legacy = String( props.name ).split( '/' )[ 0 ] === 'uagb';
		var rows = [
			[ 'hideOnDesktop', 'UAGHideDesktop', config.copy.hideDesktop ],
			[ 'hideOnTablet', 'UAGHideTab', config.copy.hideTablet ],
			[ 'hideOnMobile', 'UAGHideMob', config.copy.hideMobile ],
		];
		var current = props.attributes.responsiveConditions || {};
		return h(
			wp.blockEditor.BlockControls,
			{ group: 'other' },
			h( wp.components.Dropdown, {
				className: 'blueworx-page-lock-visibility',
				popoverProps: { placement: 'bottom-start' },
				renderToggle: function ( state ) {
					return h( wp.components.ToolbarButton, {
						icon: 'visibility',
						label: config.copy.visibility,
						onClick: state.onToggle,
						isPressed: state.isOpen,
						'aria-expanded': state.isOpen,
					} );
				},
				renderContent: function () {
					return h(
						'div',
						{ className: 'blueworx-page-lock-visibility__content', style: { padding: '12px', minWidth: '220px' } },
						rows.map( function ( row ) {
							return h( wp.components.ToggleControl, {
								key: row[ 0 ],
								__nextHasNoMarginBottom: true,
								label: row[ 2 ],
								checked: !! ( legacy ? props.attributes[ row[ 1 ] ] : current[ row[ 0 ] ] ),
								onChange: function ( value ) {
									var next = {};
									if ( legacy ) {
										next[ row[ 1 ] ] = !! value;
									} else {
										next.responsiveConditions = Object.assign( {}, current );
										next.responsiveConditions[ row[ 0 ] ] = !! value;
									}
									props.setAttributes( next );
								},
							} );
						} )
					);
				},
			} )
		);
	}

	// Opening a page, Spectra makes a container full width if it was saved without
	// its root flag. The server does not keep that, so the editor does not show it.
	// Spectra does it once, so it is undone once, and a width a person picks stays.
	function KeepWidth( props ) {
		var built = wp.element.useRef( ! props.attributes.align && ! props.attributes.isBlockRootParent );
		var align = props.attributes.align;
		wp.element.useEffect( function () {
			if ( built.current && 'full' === align ) {
				built.current = false;
				var editor = wp.data.dispatch( 'core/block-editor' );
				editor.__unstableMarkNextChangeAsNotPersistent();
				editor.updateBlockAttributes( props.clientId, { align: undefined } );
			}
		}, [ align ] );
		return null;
	}

	// The settings that name a block for screen readers where nothing on the page
	// shows them: a button that is only an icon, or an icon that is not decoration.
	// Spectra reads out such a button's own text unless it has a label setting, or
	// a label written into its HTML attributes, which is not the client's to change.
	// Its plain button has to be a link for that, and Pro's form button never does it.
	function labelSettings( props ) {
		var a = props.attributes;
		var type = wp.blocks && wp.blocks.getBlockType( props.name );
		var has = ( type && type.attributes ) || {};
		var written = ( Array.isArray( a.htmlAttributes ) ? a.htmlAttributes : [] ).some( function ( row ) {
			return row && 'aria-label' === String( row.attribute || '' ).trim().toLowerCase() && String( row.value || '' ).trim();
		} );
		var out = [];
		if ( has.showText && ! a.showText ) {
			if ( has.ariaLabel ) {
				out.push( 'ariaLabel' );
			} else if ( has.text && ! written && 'spectra-pro/form-button' !== props.name && ( 'spectra/button' !== props.name || a.linkURL ) ) {
				out.push( 'text' );
			}
			if ( has.hoverIconAriaLabel && a.showIconOnHover && a.hoverIcon ) {
				out.push( 'hoverIconAriaLabel' );
			}
		}
		if ( has.accessibilityLabel && ( 'svg' === a.accessibilityMode || 'image' === a.accessibilityMode ) ) {
			out.push( 'accessibilityLabel' );
		}
		return out;
	}

	// A label is kept as HTML: angle brackets are stored as entities, or WordPress
	// would take the words in them out. A button's text can have formatting too,
	// which nobody hears, so only its words are shown.
	function labelWords( setting, value ) {
		var box = document.createElement( 'text' === setting ? 'template' : 'textarea' );
		box.innerHTML = value || '';
		return 'text' === setting ? box.content.textContent : box.value;
	}
	function labelHtml( words ) {
		return words.replace( /&(?=[#a-z0-9])/gi, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
	}

	// One line of content that Spectra offers only in the sidebar, such as a map's address.
	function TextControl( props ) {
		return h(
			wp.blockEditor.BlockControls,
			{ group: 'other' },
			h( wp.components.Dropdown, {
				popoverProps: { placement: 'bottom-start' },
				renderToggle: function ( state ) {
					return h( wp.components.ToolbarButton, {
						icon: props.icon,
						label: props.label,
						onClick: state.onToggle,
						isPressed: state.isOpen,
						'aria-expanded': state.isOpen,
					} );
				},
				renderContent: function () {
					return h(
						'div',
						{ style: { padding: '12px', minWidth: '260px' } },
						h( wp.components.TextControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: props.label,
							value: props.isLabel ? labelWords( props.setting, props.block.attributes[ props.setting ] ) : props.block.attributes[ props.setting ] || '',
							onChange: function ( value ) {
								var next = {};
								next[ props.setting ] = props.isLabel ? labelHtml( value ) : value;
								props.block.setAttributes( next );
							},
						} )
					);
				},
			} )
		);
	}

	if ( wp.hooks && wp.blockEditor && wp.blockEditor.BlockControls ) {
		wp.hooks.addFilter( 'editor.BlockEdit', 'blueworx-page-lock/visibility', function ( BlockEdit ) {
			return function ( props ) {
				if ( ! hidingStyles || ! keepsStyle( props.name ) ) {
					return h( BlockEdit, props );
				}
				var labels = props.isSelected ? labelSettings( props ) : [];
				return h(
					wp.element.Fragment,
					null,
					h( BlockEdit, props ),
					'spectra/container' === props.name ? h( KeepWidth, props ) : null,
					props.isSelected && /\/google-map$/.test( props.name ) ? h( TextControl, { block: props, setting: 'address', icon: 'location', label: config.copy.address } ) : null,
					labels.map( function ( setting ) {
						var hover = 'hoverIconAriaLabel' === setting;
						return h( TextControl, { key: setting, isLabel: true, block: props, setting: setting, icon: hover ? 'universal-access' : 'universal-access-alt', label: hover ? config.copy.hoverLabel : config.copy.readerLabel } );
					} ),
					props.isSelected ? h( VisibilityControl, props ) : null
				);
			};
		} );
	}

	// What the server does on the next load of a page that has its layout.
	function lockEditor() {
		wp.data.dispatch( 'core/editor' ).updateEditorSettings( { templateLock: 'all' } );
		var style = document.createElement( 'style' );
		style.textContent = config.noAddButton + config.hideStylesCss;
		document.head.appendChild( style );
		if ( ! hidingStyles ) {
			hidingStyles = true;
			watchSelection();
		}
	}

	watchSelection();

	function PageLockPanel() {
		var meta = wp.data.useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		}, [] );
		var isOpen = wp.data.useSelect( function ( select ) {
			return !! call( select, 'isEditorPanelOpened', panelName );
		}, [] );
		// The page as last saved, not as it is being edited.
		var layoutSaved = wp.data.useSelect( function ( select ) {
			return /<!--\s+wp:/.test( select( 'core/editor' ).getCurrentPostAttribute( 'content' ) || '' );
		}, [] );
		var editor = wp.data.useDispatch( 'core/editor' );
		var locked = !! meta[ config.metaKey ];

		// The structure panel opens once, when the editor first draws. Closing
		// it afterwards is the person's choice and is left alone.
		wp.element.useEffect( function () {
			if ( config.openListView ) {
				call( wp.data.dispatch, 'setIsListViewOpened', true );
			}
		}, [] );

		// The server fixes the sections as soon as the first layout is saved, so
		// the open editor stops offering to change them at the same moment.
		wp.element.useEffect( function () {
			if ( config.lockOnSave && layoutSaved ) {
				lockEditor();
			}
		}, [ layoutSaved ] );

		// A locked page's notice has to be readable without a click.
		wp.element.useEffect( function () {
			if ( locked && ! isOpen ) {
				call( wp.data.dispatch, 'toggleEditorPanelOpened', panelName );
			}
		}, [ locked ] );

		var body;
		if ( config.canManage ) {
			body = h( wp.components.ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: config.copy.label,
				help: locked ? config.copy.help : config.copy.unlocked,
				checked: locked,
				onChange: function ( value ) {
					var next = {};
					next[ config.metaKey ] = !! value;
					editor.editPost( { meta: next } );
				},
			} );
		} else if ( locked ) {
			body = h( wp.components.Notice, { status: 'info', isDismissible: false }, config.copy.locked );
		} else {
			return null;
		}

		return h( Panel, { name: 'blueworx-page-lock', title: config.copy.title, className: 'blueworx-page-lock' }, body );
	}

	wp.plugins.registerPlugin( 'blueworx-page-lock', {
		render: PageLockPanel,
		icon: null,
	} );
}() );
