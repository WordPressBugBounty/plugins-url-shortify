/**
 * URL Shortify: short link picker for the Classic Editor.
 *
 * A small modal used by the TinyMCE "Short link" button and the Text tab's
 * "short link" quicktag: search existing short links or create one, then hand
 * the chosen link back to the caller.
 *
 * Exposes window.kcUsShortLinkPickerUI.open( { initialUrl, initialTitle, onSelect } ).
 *
 * @since 2.8.0
 */
( function ( window, document, wp, config ) {
	'use strict';

	if ( ! wp || ! wp.apiFetch || ! config ) {
		return;
	}

	var __ = wp.i18n.__;
	var apiFetch = wp.apiFetch;

	var state = {
		root: null,
		onSelect: null,
		timer: null,
		request: 0,
		lastFocus: null
	};

	function make( tag, attrs, children ) {
		var node = document.createElement( tag );

		Object.keys( attrs || {} ).forEach( function ( key ) {
			if ( 'text' === key ) {
				node.textContent = attrs[ key ];
			} else if ( 'className' === key ) {
				node.className = attrs[ key ];
			} else {
				node.setAttribute( key, attrs[ key ] );
			}
		} );

		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( child );
			}
		} );

		return node;
	}

	function errorMessage( error ) {
		return ( error && error.message ) ? error.message : __( 'Something went wrong. Please try again.', 'url-shortify' );
	}

	function setError( message ) {
		var box = state.root.querySelector( '.kc-us-slp__error' );
		box.textContent = message || '';
		box.hidden = ! message;
	}

	function previewText( slug ) {
		return config.blogUrl + ( config.prefix ? config.prefix + '/' : '' ) + ( slug || __( '(random)', 'url-shortify' ) );
	}

	function renderResults( links, search ) {
		var list = state.root.querySelector( '.kc-us-slp__results' );

		while ( list.firstChild ) {
			list.removeChild( list.firstChild );
		}

		if ( ! links.length ) {
			list.appendChild( make( 'li', {
				className: 'kc-us-slp__empty',
				text: search ? __( 'No short links match your search.', 'url-shortify' ) : __( 'No short links yet.', 'url-shortify' )
			} ) );
			return;
		}

		links.forEach( function ( link ) {
			var button = make( 'button', { type: 'button', className: 'kc-us-slp__result' }, [
				make( 'strong', { text: link.title || link.short_url } ),
				make( 'code', { text: link.short_url } ),
				make( 'span', { text: link.url } )
			] );

			button.addEventListener( 'click', function () {
				choose( link );
			} );

			list.appendChild( make( 'li', {}, [ button ] ) );
		} );
	}

	function runSearch( search ) {
		var requestId = ++state.request;
		var list = state.root.querySelector( '.kc-us-slp__results' );

		list.setAttribute( 'aria-busy', 'true' );

		apiFetch( { path: config.path + '?search=' + encodeURIComponent( search ) } )
			.then( function ( links ) {
				if ( requestId === state.request && state.root ) {
					renderResults( links || [], search );
				}
			} )
			.catch( function ( error ) {
				if ( requestId === state.request && state.root ) {
					setError( errorMessage( error ) );
				}
			} )
			.finally( function () {
				if ( state.root ) {
					list.removeAttribute( 'aria-busy' );
				}
			} );
	}

	function choose( link ) {
		var onSelect = state.onSelect;
		close();

		if ( onSelect ) {
			onSelect( link );
		}
	}

	function create( initialTitle ) {
		var urlInput = state.root.querySelector( '.kc-us-slp__url' );
		var slugInput = state.root.querySelector( '.kc-us-slp__slug' );
		var button = state.root.querySelector( '.kc-us-slp__create' );

		if ( ! urlInput.value.trim() ) {
			setError( __( 'Please enter a valid target URL.', 'url-shortify' ) );
			urlInput.focus();
			return;
		}

		setError( '' );
		button.disabled = true;
		button.textContent = __( 'Creating…', 'url-shortify' );

		apiFetch( {
			path: config.path,
			method: 'POST',
			data: { url: urlInput.value.trim(), slug: slugInput.value.trim(), title: initialTitle || '' }
		} )
			.then( choose )
			.catch( function ( error ) {
				if ( state.root ) {
					setError( errorMessage( error ) );
					button.disabled = false;
					button.textContent = __( 'Create and insert', 'url-shortify' );
				}
			} );
	}

	function onKeydown( event ) {
		if ( 'Escape' === event.key ) {
			event.preventDefault();
			close();
		}
	}

	function close() {
		if ( ! state.root ) {
			return;
		}

		clearTimeout( state.timer );
		document.removeEventListener( 'keydown', onKeydown, true );
		state.root.parentNode.removeChild( state.root );
		state.root = null;
		state.onSelect = null;

		if ( state.lastFocus && state.lastFocus.focus ) {
			state.lastFocus.focus();
		}
	}

	function open( options ) {
		options = options || {};

		close();

		state.onSelect = options.onSelect;
		state.lastFocus = document.activeElement;

		var search = make( 'input', {
			type: 'search',
			className: 'kc-us-slp__search',
			placeholder: __( 'Search by title, short URL or target URL', 'url-shortify' ),
			'aria-label': __( 'Search short links', 'url-shortify' )
		} );

		var closeButton = make( 'button', {
			type: 'button',
			className: 'kc-us-slp__close',
			'aria-label': __( 'Close', 'url-shortify' ),
			text: '×'
		} );

		var createSection = null;

		if ( config.canCreate ) {
			var slugInput = make( 'input', { type: 'text', className: 'kc-us-slp__slug' } );
			var slugPreview = make( 'p', { className: 'kc-us-slp__help', text: previewText( '' ) } );
			var createButton = make( 'button', {
				type: 'button',
				className: 'button button-primary kc-us-slp__create',
				text: __( 'Create and insert', 'url-shortify' )
			} );

			slugInput.addEventListener( 'input', function () {
				slugPreview.textContent = previewText( slugInput.value.trim() );
			} );

			createButton.addEventListener( 'click', function () {
				create( options.initialTitle );
			} );

			createSection = make( 'div', { className: 'kc-us-slp__create-section' }, [
				make( 'h3', { text: __( 'Create a new short link', 'url-shortify' ) } ),
				make( 'label', {}, [
					make( 'span', { text: __( 'Target URL', 'url-shortify' ) } ),
					make( 'input', { type: 'url', className: 'kc-us-slp__url', placeholder: 'https://' } )
				] ),
				make( 'label', {}, [
					make( 'span', { text: __( 'Short URL (optional)', 'url-shortify' ) } ),
					slugInput
				] ),
				slugPreview,
				createButton
			] );
		}

		var dialog = make( 'div', {
			className: 'kc-us-slp__dialog',
			role: 'dialog',
			'aria-modal': 'true',
			'aria-labelledby': 'kc-us-slp-title'
		}, [
			make( 'div', { className: 'kc-us-slp__header' }, [
				make( 'h2', { id: 'kc-us-slp-title', text: __( 'Insert a short link', 'url-shortify' ) } ),
				closeButton
			] ),
			make( 'p', { className: 'kc-us-slp__error notice notice-error' } ),
			search,
			make( 'ul', { className: 'kc-us-slp__results' } ),
			createSection
		] );

		state.root = make( 'div', { className: 'kc-us-slp' }, [ dialog ] );
		document.body.appendChild( state.root );

		setError( '' );

		if ( config.canCreate && options.initialUrl ) {
			state.root.querySelector( '.kc-us-slp__url' ).value = options.initialUrl;
		}

		closeButton.addEventListener( 'click', close );

		state.root.addEventListener( 'mousedown', function ( event ) {
			if ( event.target === state.root ) {
				close();
			}
		} );

		document.addEventListener( 'keydown', onKeydown, true );

		search.addEventListener( 'input', function () {
			clearTimeout( state.timer );
			state.timer = setTimeout( function () {
				runSearch( search.value.trim() );
			}, 300 );
		} );

		runSearch( '' );
		search.focus();
	}

	/**
	 * Build the anchor markup for a chosen link.
	 */
	function anchorHtml( link, text ) {
		var anchor = document.createElement( 'a' );
		anchor.setAttribute( 'href', link.short_url );

		if ( link.rel ) {
			anchor.setAttribute( 'rel', link.rel );
		}

		anchor.textContent = text || link.title || link.short_url;

		return anchor.outerHTML;
	}

	window.kcUsShortLinkPickerUI = {
		open: open,
		close: close,
		anchorHtml: anchorHtml
	};

	/*
	 * Text tab: a "short link" quicktag that wraps the selected text, or inserts
	 * the link's title when nothing is selected.
	 */
	if ( window.QTags ) {
		window.QTags.addButton( 'kc_us_short_link', __( 'short link', 'url-shortify' ), function ( button, textarea ) {
			var start = textarea.selectionStart;
			var end = textarea.selectionEnd;
			var selected = textarea.value.substring( start, end );
			var isUrl = /^https?:\/\/\S+$/i.test( selected.trim() );

			open( {
				initialUrl: isUrl ? selected.trim() : '',
				initialTitle: isUrl ? '' : selected.trim(),
				onSelect: function ( link ) {
					var text = selected && ! isUrl ? selected : '';
					var html = anchorHtml( link, text );

					textarea.focus();
					textarea.value = textarea.value.substring( 0, start ) + html + textarea.value.substring( end );
					textarea.selectionStart = textarea.selectionEnd = start + html.length;
					textarea.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				}
			} );
		}, '', '', __( 'Insert a short link', 'url-shortify' ), 31 );
	}
}( window, document, window.wp, window.kcUsShortLinkPicker ) );
