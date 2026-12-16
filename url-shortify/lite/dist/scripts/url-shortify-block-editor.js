/**
 * URL Shortify: "Short link" button for the block editor.
 *
 * Adds a button to the rich-text toolbar (under the "More" arrow) that opens a
 * picker: search existing short links, or create one, then insert it as a normal
 * link carrying the short link's nofollow / sponsored rel attributes.
 *
 * Plain wp.* globals, no build step.
 *
 * @since 2.8.0
 */
( function ( wp, config ) {
	'use strict';

	if ( ! wp || ! wp.richText || ! wp.blockEditor || ! config ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var apiFetch = wp.apiFetch;
	var addQueryArgs = wp.url.addQueryArgs;
	var richText = wp.richText;
	var components = wp.components;
	var RichTextToolbarButton = wp.blockEditor.RichTextToolbarButton;

	var FORMAT_NAME = 'url-shortify/short-link';

	function errorMessage( error ) {
		return ( error && error.message ) ? error.message : __( 'Something went wrong. Please try again.', 'url-shortify' );
	}

	/**
	 * One search result.
	 */
	function ResultItem( props ) {
		var link = props.link;

		return el(
			'li',
			{ style: { margin: 0, borderBottom: '1px solid #f0f0f0' } },
			el(
				components.Button,
				{
					onClick: function () {
						props.onSelect( link );
					},
					style: { display: 'block', width: '100%', height: 'auto', textAlign: 'left', padding: '8px 4px' }
				},
				el( 'strong', { style: { display: 'block' } }, link.title || link.short_url ),
				el( 'code', { style: { display: 'block', fontSize: '12px', marginTop: '2px' } }, link.short_url ),
				el( 'span', { style: { display: 'block', fontSize: '12px', color: '#757575', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }, link.url )
			)
		);
	}

	/**
	 * The picker inside the modal.
	 */
	function Picker( props ) {
		var searchState = useState( '' );
		var search = searchState[ 0 ];
		var setSearch = searchState[ 1 ];

		var resultsState = useState( [] );
		var results = resultsState[ 0 ];
		var setResults = resultsState[ 1 ];

		var loadingState = useState( true );
		var isLoading = loadingState[ 0 ];
		var setLoading = loadingState[ 1 ];

		var urlState = useState( props.initialUrl || '' );
		var targetUrl = urlState[ 0 ];
		var setTargetUrl = urlState[ 1 ];

		var slugState = useState( '' );
		var slug = slugState[ 0 ];
		var setSlug = slugState[ 1 ];

		var busyState = useState( false );
		var isCreating = busyState[ 0 ];
		var setCreating = busyState[ 1 ];

		var errorState = useState( '' );
		var error = errorState[ 0 ];
		var setError = errorState[ 1 ];

		useEffect( function () {
			var cancelled = false;
			setLoading( true );

			var timer = setTimeout( function () {
				apiFetch( { path: addQueryArgs( config.path, { search: search } ) } )
					.then( function ( links ) {
						if ( ! cancelled ) {
							setResults( links || [] );
						}
					} )
					.catch( function ( err ) {
						if ( ! cancelled ) {
							setError( errorMessage( err ) );
						}
					} )
					.finally( function () {
						if ( ! cancelled ) {
							setLoading( false );
						}
					} );
			}, search ? 300 : 0 );

			return function () {
				cancelled = true;
				clearTimeout( timer );
			};
		}, [ search ] );

		function create() {
			setError( '' );
			setCreating( true );

			apiFetch( {
				path: config.path,
				method: 'POST',
				data: { url: targetUrl, slug: slug, title: props.initialTitle || '' }
			} )
				.then( function ( link ) {
					props.onSelect( link );
				} )
				.catch( function ( err ) {
					setError( errorMessage( err ) );
					setCreating( false );
				} );
		}

		var list;
		if ( isLoading ) {
			list = el( components.Spinner );
		} else if ( ! results.length ) {
			list = el( 'p', { style: { color: '#757575' } }, search ? __( 'No short links match your search.', 'url-shortify' ) : __( 'No short links yet.', 'url-shortify' ) );
		} else {
			list = el(
				'ul',
				{ style: { margin: 0, maxHeight: '260px', overflowY: 'auto' } },
				results.map( function ( link ) {
					return el( ResultItem, { key: link.id, link: link, onSelect: props.onSelect } );
				} )
			);
		}

		var createSection = null;
		if ( config.canCreate ) {
			createSection = el(
				'div',
				{ style: { marginTop: '20px', paddingTop: '16px', borderTop: '1px solid #ddd' } },
				el( 'h2', { style: { fontSize: '14px', margin: '0 0 12px' } }, __( 'Create a new short link', 'url-shortify' ) ),
				el( components.TextControl, {
					label: __( 'Target URL', 'url-shortify' ),
					type: 'url',
					value: targetUrl,
					placeholder: 'https://',
					onChange: setTargetUrl,
					__nextHasNoMarginBottom: true
				} ),
				el( 'div', { style: { height: '12px' } } ),
				el( components.TextControl, {
					label: __( 'Short URL (optional)', 'url-shortify' ),
					help: config.blogUrl + ( config.prefix ? config.prefix + '/' : '' ) + ( slug || __( '(random)', 'url-shortify' ) ),
					value: slug,
					onChange: setSlug,
					__nextHasNoMarginBottom: true
				} ),
				el( 'div', { style: { height: '12px' } } ),
				el(
					components.Button,
					{
						variant: 'primary',
						isBusy: isCreating,
						disabled: isCreating || ! targetUrl,
						onClick: create
					},
					__( 'Create and insert', 'url-shortify' )
				)
			);
		}

		return el(
			'div',
			{ className: 'kc-us-short-link-picker' },
			error ? el( components.Notice, { status: 'error', isDismissible: false }, error ) : null,
			el( components.SearchControl, {
				label: __( 'Search short links', 'url-shortify' ),
				placeholder: __( 'Search by title, short URL or target URL', 'url-shortify' ),
				value: search,
				onChange: setSearch,
				__nextHasNoMarginBottom: true
			} ),
			el( 'div', { style: { marginTop: '8px' } }, list ),
			createSection
		);
	}

	/**
	 * The format's edit component: the toolbar button plus the modal.
	 */
	function Edit( props ) {
		var openState = useState( false );
		var isOpen = openState[ 0 ];
		var setOpen = openState[ 1 ];

		var value = props.value;
		var selectedText = richText.isCollapsed( value ) ? '' : richText.getTextContent( richText.slice( value ) );
		var looksLikeUrl = /^https?:\/\/\S+$/i.test( selectedText.trim() );

		function insertLink( link ) {
			var format = {
				type: 'core/link',
				attributes: { url: link.short_url }
			};

			if ( link.rel ) {
				format.attributes.rel = link.rel;
			}

			var next;

			if ( richText.isCollapsed( value ) ) {
				var text = link.title || link.short_url;
				var linked = richText.applyFormat( richText.create( { text: text } ), format, 0, text.length );
				next = richText.insert( value, linked );
			} else {
				next = richText.applyFormat( value, format );
			}

			props.onChange( next );
			setOpen( false );
			props.onFocus();
		}

		return el(
			Fragment,
			null,
			el( RichTextToolbarButton, {
				icon: 'admin-links',
				title: __( 'URL Shortify link', 'url-shortify' ),
				onClick: function () {
					setOpen( true );
				},
				isActive: props.isActive
			} ),
			isOpen ? el(
				components.Modal,
				{
					title: __( 'Insert a short link', 'url-shortify' ),
					// Put the cursor in the search box, not on the close button.
					focusOnMount: 'firstContentElement',
					onRequestClose: function () {
						setOpen( false );
						props.onFocus();
					},
					style: { maxWidth: '560px', width: '100%' }
				},
				el( Picker, {
					initialUrl: looksLikeUrl ? selectedText.trim() : '',
					initialTitle: looksLikeUrl ? '' : selectedText.trim(),
					onSelect: insertLink
				} )
			) : null
		);
	}

	richText.registerFormatType( FORMAT_NAME, {
		title: __( 'URL Shortify link', 'url-shortify' ),
		// Never applied: the button inserts a core/link format. The tag and class
		// only have to be unique so this type does not claim ordinary links.
		tagName: 'span',
		className: 'kc-us-short-link-picker-format',
		edit: Edit
	} );
}( window.wp, window.kcUsShortLinkPicker ) );
