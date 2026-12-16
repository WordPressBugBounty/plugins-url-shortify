/**
 * URL Shortify: "Short link" button for the Classic Editor (TinyMCE).
 *
 * Opens the shared picker (url-shortify-link-picker.js). Selected text becomes
 * the link text; with nothing selected, the short link's title is inserted.
 *
 * @since 2.8.0
 */
/* global tinymce */
( function () {
	'use strict';

	if ( 'undefined' === typeof tinymce ) {
		return;
	}

	tinymce.PluginManager.add( 'kc_us_short_link', function ( editor ) {
		var __ = window.wp && window.wp.i18n ? window.wp.i18n.__ : function ( text ) {
			return text;
		};

		function openPicker() {
			var picker = window.kcUsShortLinkPickerUI;

			if ( ! picker ) {
				return;
			}

			var bookmark = editor.selection.getBookmark( 2, true );
			var isCollapsed = editor.selection.isCollapsed();
			var selected = isCollapsed ? '' : editor.selection.getContent( { format: 'text' } ).trim();
			var isUrl = /^https?:\/\/\S+$/i.test( selected );

			picker.open( {
				initialUrl: isUrl ? selected : '',
				initialTitle: isUrl ? '' : selected,
				onSelect: function ( link ) {
					editor.focus();
					editor.selection.moveToBookmark( bookmark );

					if ( isCollapsed || isUrl ) {
						editor.insertContent( picker.anchorHtml( link, '' ) );
					} else {
						var attrs = { href: link.short_url };

						if ( link.rel ) {
							attrs.rel = link.rel;
						}

						// Wraps the selection, keeping any formatting inside it.
						editor.execCommand( 'mceInsertLink', false, attrs );
					}

					editor.undoManager.add();
				}
			} );
		}

		editor.addButton( 'kc_us_short_link', {
			icon: 'dashicon dashicons-admin-links',
			tooltip: __( 'Insert a short link', 'url-shortify' ),
			onclick: openPicker
		} );

		editor.addCommand( 'kcUsShortLink', openPicker );
	} );
}() );
