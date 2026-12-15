( function ( $ ) {
	'use strict';

	var cfg = window.wcMultimail || {};
	var i18n = cfg.i18n || {};
	var editor = null;
	var $body = $( '#wc-multimail-body' );
	var $form = $( '#wc-multimail-edit' );

	// List screen: send a test of the saved email.
	$( '.wc-multimail-row-test' ).on( 'click', function () {
		var $btn = $( this );
		var $note = $btn.siblings( '.wc-multimail-row-feedback' );

		$btn.prop( 'disabled', true );
		$note.css( 'color', '' ).text( i18n.working );

		$.post( cfg.ajaxUrl, { action: 'wc_multimail_test', nonce: cfg.nonce, email_id: $btn.data( 'email' ), saved: 1 } )
			.done( function ( response ) {
				var ok = response && response.success;
				$note.css( 'color', ok ? '' : '#b32d2e' ).text( ( response && response.data && response.data.message ) || i18n.error );
			} )
			.fail( function () {
				$note.css( 'color', '#b32d2e' ).text( i18n.error );
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
			} );
	} );

	if ( ! $form.length ) {
		return;
	}

	if ( cfg.editorSettings && window.wp && wp.codeEditor ) {
		editor = wp.codeEditor.initialize( $body, cfg.editorSettings ).codemirror;
	}

	function getBody() {
		return editor ? editor.getValue() : $body.val();
	}

	function setBody( value ) {
		if ( editor ) {
			editor.setValue( value );
		} else {
			$body.val( value );
		}
	}

	function insertAtCursor( text ) {
		if ( editor ) {
			editor.replaceSelection( text );
			editor.focus();
			return;
		}

		var el = $body.get( 0 );
		var start = el.selectionStart || 0;
		var end = el.selectionEnd || 0;
		el.value = el.value.slice( 0, start ) + text + el.value.slice( end );
		el.selectionStart = el.selectionEnd = start + text.length;
		el.focus();
	}

	function feedback( text, isError ) {
		$( '#wc-multimail-feedback' ).text( text || '' ).css( 'color', isError ? '#b32d2e' : '' );
	}

	function payload( action ) {
		return {
			action: action,
			nonce: cfg.nonce,
			email_id: $form.data( 'email' ),
			subject: $( '#wc-multimail-subject' ).val(),
			heading: $( '#wc-multimail-heading' ).val(),
			layout: $( '#wc-multimail-layout' ).val(),
			body: getBody()
		};
	}

	function toggleHeading() {
		$( '.wc-multimail-heading-row' ).toggle( 'woo' === $( '#wc-multimail-layout' ).val() );
	}

	// The last focused field decides where a placeholder goes.
	var lastSubject = false;
	$( '#wc-multimail-subject' ).on( 'focus', function () { lastSubject = true; } );
	$( '#wc-multimail-heading' ).on( 'focus', function () { lastSubject = 'heading'; } );
	$body.on( 'focus', function () { lastSubject = false; } );
	if ( editor ) {
		editor.on( 'focus', function () { lastSubject = false; } );
	}

	$( '.wc-multimail-ph' ).on( 'click', function () {
		var ph = $( this ).data( 'ph' );
		var $target = false === lastSubject ? null : $( 'heading' === lastSubject ? '#wc-multimail-heading' : '#wc-multimail-subject' );

		if ( $target ) {
			var el = $target.get( 0 );
			var start = el.selectionStart || el.value.length;
			var end = el.selectionEnd || el.value.length;
			el.value = el.value.slice( 0, start ) + ph + el.value.slice( end );
			el.focus();
			el.selectionStart = el.selectionEnd = start + ph.length;
			return;
		}

		insertAtCursor( ph );
	} );

	$( '#wc-multimail-starter' ).on( 'click', function () {
		var hasContent = $.trim( getBody() ) || $.trim( $( '#wc-multimail-subject' ).val() );

		if ( hasContent && ! window.confirm( i18n.confirmStarter ) ) {
			return;
		}

		$( '#wc-multimail-subject' ).val( $( this ).data( 'subject' ) );
		setBody( String( $( this ).data( 'body' ) ) );

		if ( $( this ).data( 'layout' ) ) {
			$( '#wc-multimail-layout' ).val( String( $( this ).data( 'layout' ) ) ).trigger( 'change' );
		}
	} );

	$( '#wc-multimail-load-current' ).on( 'click', function () {
		var hasContent = $.trim( getBody() ) || $.trim( $( '#wc-multimail-subject' ).val() );

		if ( hasContent && ! window.confirm( i18n.confirmLoad ) ) {
			return;
		}

		feedback( i18n.working );

		$.post( cfg.ajaxUrl, { action: 'wc_multimail_load_current', nonce: cfg.nonce, email_id: $form.data( 'email' ) } )
			.done( function ( response ) {
				if ( ! response || ! response.success ) {
					feedback( ( response && response.data && response.data.message ) || i18n.error, true );
					return;
				}

				$( '#wc-multimail-subject' ).val( response.data.subject );
				setBody( response.data.body );
				$( '#wc-multimail-layout' ).val( response.data.layout ).trigger( 'change' );
				feedback( response.data.note || '' );
			} )
			.fail( function () {
				feedback( i18n.error, true );
			} );
	} );

	$( '#wc-multimail-reset' ).on( 'click', function ( event ) {
		if ( ! window.confirm( i18n.confirmReset ) ) {
			event.preventDefault();
		}
	} );

	$( '#wc-multimail-layout' ).on( 'change', toggleHeading );
	toggleHeading();

	function preview() {
		feedback( i18n.working );

		return $.post( cfg.ajaxUrl, payload( 'wc_multimail_preview' ) )
			.done( function ( response ) {
				if ( ! response || ! response.success ) {
					feedback( ( response && response.data && response.data.message ) || i18n.error, true );
					return;
				}

				$( '#wc-multimail-preview-subject' ).text( response.data.subject || '—' );
				$( '#wc-multimail-preview' ).attr( 'srcdoc', response.data.html );
				feedback( '' );
			} )
			.fail( function () {
				feedback( i18n.error, true );
			} );
	}

	$( '#wc-multimail-preview-btn' ).on( 'click', function () {
		preview().done( function () {
			var frame = document.getElementById( 'wc-multimail-preview' );
			if ( frame && frame.scrollIntoView ) {
				frame.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			}
		} );
	} );

	$( '#wc-multimail-test-btn' ).on( 'click', function () {
		feedback( i18n.working );

		$.post( cfg.ajaxUrl, payload( 'wc_multimail_test' ) )
			.done( function ( response ) {
				var ok = response && response.success;
				feedback( ( response && response.data && response.data.message ) || i18n.error, ! ok );
			} )
			.fail( function () {
				feedback( i18n.error, true );
			} );
	} );

	// Keep the textarea in sync for the normal form post.
	$form.on( 'submit', function () {
		if ( editor ) {
			editor.save();
		}
	} );
}( jQuery ) );
