/**
 * Photo review submission form: progressive enhancement only.
 *
 * The form works without JavaScript. This script adds a live list of the files
 * that will actually upload, a warning when a selection exceeds the server
 * limit, a local block when a photo is over the size limit, and a submit busy
 * state so a slow upload cannot be started twice.
 */
( function () {
	'use strict';

	/**
	 * Translated string lookup.
	 *
	 * @param {Object} data     Localised data.
	 * @param {string} key      String key.
	 * @param {string} fallback Fallback text.
	 * @return {string} Text.
	 */
	function text( data, key, fallback ) {
		return data.i18n && data.i18n[ key ] ? data.i18n[ key ] : fallback;
	}

	/**
	 * Find one field inside a form, whether or not its id carries an instance
	 * suffix.
	 *
	 * A page can hold more than one submission form, so the server appends
	 * `-2`, `-3`… to the ids of every form after the first to keep them unique.
	 * Look the field up by name first (stable across instances), then fall back
	 * to the historical plain id used by the first form and by the tests.
	 *
	 * @param {Element} form Form element.
	 * @param {string}  name Field name attribute.
	 * @param {string}  id   Historical id.
	 * @return {Element|null} Field, or null.
	 */
	function findField( form, name, id ) {
		if ( ! form ) {
			return null;
		}

		return form.querySelector( '[name="' + name + '"]' ) ||
			form.querySelector( '[id="' + id + '"]' ) ||
			form.querySelector( '[id^="' + id + '-"]' );
	}

	/**
	 * Ask the server for a fresh policy token for one form.
	 *
	 * A form restored from the back/forward cache still carries the token it
	 * was frozen with. If the product's policy record has aged out since, that
	 * token is refused as expired. Fetching a token signed from the live record
	 * avoids the dead end without making the visitor reload.
	 *
	 * When the request cannot be made or fails, the stale token is removed
	 * rather than posted: a tokenless post is resolved from the stored product
	 * record, which is the same authority the token would have been checked
	 * against, while an expired token is guaranteed to be refused.
	 *
	 * @param {Element} form Submission form.
	 */
	function refreshFormToken( form ) {
		var data = window.tillaprSubmission || {};
		var field = data.tokenField ? form.querySelector( 'input[name="' + data.tokenField + '"]' ) : null;
		var product = form.querySelector( 'input[name="tillapr_product_id"]' );

		if ( ! field || ! product ) {
			return;
		}

		if ( ! data.tokenUrl || ! data.tokenAction || 'function' !== typeof window.fetch ) {
			if ( field.parentNode ) {
				field.parentNode.removeChild( field );
			}

			return;
		}

		var body = 'action=' + encodeURIComponent( data.tokenAction ) +
			'&nonce=' + encodeURIComponent( data.tokenNonce || '' ) +
			'&product_id=' + encodeURIComponent( product.value );

		window.fetch( data.tokenUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body
		} ).then( function ( response ) {
			return response.json();
		} ).then( function ( result ) {
			if ( result && result.success && result.data && result.data.token ) {
				field.value = result.data.token;
				return;
			}

			if ( field.parentNode ) {
				field.parentNode.removeChild( field );
			}
		} ).catch( function () {
			if ( field.parentNode ) {
				field.parentNode.removeChild( field );
			}
		} );
	}

	/**
	 * Return every in-progress form to its resting state.
	 *
	 * A form restored from the back/forward cache would otherwise come back with
	 * its submit button still disabled and reading "Submitting…". The request
	 * that set the state has already been abandoned when the page is frozen.
	 */
	function resetBusyStates() {
		Array.prototype.forEach.call( document.querySelectorAll( 'form.awr-submission__form[aria-busy]' ), function ( form ) {
			var submit = form.querySelector( 'button[type="submit"]' );

			form.removeAttribute( 'aria-busy' );

			if ( ! submit ) {
				return;
			}

			submit.disabled = false;

			var original = submit.getAttribute( 'data-awr-label' );

			if ( null !== original ) {
				submit.textContent = original;
				submit.removeAttribute( 'data-awr-label' );
			}
		} );
	}

	/**
	 * Session-storage key for one form's in-progress draft.
	 *
	 * The draft never leaves the browser: it is the visitor's own text kept
	 * for the length of the tab so a refused photo can be corrected without
	 * retyping the review. Nothing is sent to the server and nothing is
	 * written for a visitor who typed nothing.
	 *
	 * @param {Element} form Submission form.
	 * @return {string} Storage key.
	 */
	function draftKey( form ) {
		var product = form.querySelector( 'input[name="tillapr_product_id"]' );

		return draftKeyForProduct( product ? product.value : '0' );
	}

	/**
	 * Storage key for a product id.
	 *
	 * The success state prints no form, so the product id comes from the
	 * wrapper there rather than from a hidden field that no longer exists.
	 *
	 * @param {string} productId Product id.
	 * @return {string} Storage key.
	 */
	function draftKeyForProduct( productId ) {
		return 'tillaprDraft:' + productId;
	}

	/**
	 * Read a stored draft, tolerating disabled or full storage.
	 *
	 * @param {string} key Storage key.
	 * @return {Object|null} Draft, or null.
	 */
	function readDraft( key ) {
		try {
			var raw = window.sessionStorage.getItem( key );

			return raw ? JSON.parse( raw ) : null;
		} catch {
			return null;
		}
	}

	/**
	 * Persist a draft, silently doing nothing when storage is unavailable.
	 *
	 * @param {string} key   Storage key.
	 * @param {Object} draft Draft values.
	 */
	function writeDraft( key, draft ) {
		try {
			window.sessionStorage.setItem( key, JSON.stringify( draft ) );
		} catch {
			// Private mode or a full quota: the form still works without it.
		}
	}

	/**
	 * Forget a stored draft.
	 *
	 * @param {string} key Storage key.
	 */
	function clearDraft( key ) {
		try {
			window.sessionStorage.removeItem( key );
		} catch {
			// Nothing to clean up when storage is unavailable.
		}
	}

	/**
	 * The field a failed submission should return the visitor to.
	 *
	 * The handler answers with a short reason code instead of re-rendering the
	 * form. The click still has to land in the field that needs correcting,
	 * even though the server has already prefilled the review from the
	 * one-time draft it kept for this page.
	 *
	 * @param {string}  reason Reason code from the redirect.
	 * @param {Element} form   Submission form.
	 * @return {Element|null} Field to focus, or null for a message-only error.
	 */
	function reasonField( reason, form ) {
		if ( ! form ) {
			return null;
		}

		switch ( reason ) {
			case 'content':
				return findField( form, 'tillapr_content', 'tillapr-content' );
			case 'author':
				return findField( form, 'tillapr_author', 'tillapr-author' ) || findField( form, 'tillapr_email', 'tillapr-email' );
			case 'photos':
			case 'photo_type':
			case 'photo_size':
				return findField( form, 'tillapr_photos[]', 'tillapr-photos' );
			default:
				return null;
		}
	}

	/**
	 * Move focus to the one-shot status message, or to the field it names.
	 *
	 * A fresh page load does not announce a server-rendered role="status" the
	 * way it announces a node inserted later, and the message can sit far above
	 * the visitor's viewport when the form is placed part-way down a page. Both
	 * are why a visitor could miss a refused submission and immediately retry
	 * into the cooldown. Focus is only moved when the handler actually sent a
	 * message, so an ordinary page load is untouched.
	 */
	function focusStatus() {
		var message = document.querySelector( '.awr-submission__message' );

		if ( ! message ) {
			return;
		}

		var form = message.parentNode ? message.parentNode.querySelector( 'form.awr-submission__form' ) : null;
		var isError = message.classList.contains( 'awr-submission__message--error' );
		var reason = '';

		if ( ! message.id ) {
			var id = 'tillapr-submission-status';
			var suffix = 1;

			/*
			 * A page can hold more than one submission form, and the handler's
			 * status is shared by the request, so every form may render the
			 * same message. Give each node a unique id rather than emitting a
			 * duplicate id that would make the aria-describedby ambiguous.
			 */
			while ( document.getElementById( id ) ) {
				suffix += 1;
				id = 'tillapr-submission-status-' + suffix;
			}

			message.id = id;
		}

		message.setAttribute( 'tabindex', '-1' );

		if ( isError && window.URLSearchParams ) {
			reason = new window.URLSearchParams( window.location.search ).get( 'tillapr_reason' ) || '';
		}

		var target = reasonField( reason, form ) || message;

		if ( target !== message ) {
			var described = ( target.getAttribute( 'aria-describedby' ) || '' ).split( /\s+/ ).filter( Boolean );

			target.setAttribute( 'aria-invalid', 'true' );

			if ( -1 === described.indexOf( message.id ) ) {
				described.push( message.id );
				target.setAttribute( 'aria-describedby', described.join( ' ' ) );
			}
		}

		target.focus();
	}

	/**
	 * Enhance a single submission form.
	 *
	 * @param {Element} form Form element.
	 */
	function init( form ) {
		var input = form.querySelector( 'input[type="file"][name="tillapr_photos[]"]' );
		var output = form.querySelector( '.awr-submission__files' );
		var submit = form.querySelector( 'button[type="submit"]' );
		var data = window.tillaprSubmission || {};
		var max = parseInt( input && input.getAttribute( 'data-max' ), 10 ) || data.maxPhotos || 4;
		var maxSize = parseInt( input && input.getAttribute( 'data-max-size' ), 10 ) || parseInt( data.maxFileSize, 10 ) || 0;

		if ( ! input || ! output ) {
			return;
		}

		/*
		 * Keep the typed fields in sessionStorage so a refused photo does not
		 * cost the visitor their review. Restoring only happens on the error
		 * rendering of the page, and the draft is dropped as soon as the
		 * success message arrives. No file input is ever stored.
		 */
		var key = draftKey( form );
		var content = findField( form, 'tillapr_content', 'tillapr-content' );
		var author = findField( form, 'tillapr_author', 'tillapr-author' );
		var email = findField( form, 'tillapr_email', 'tillapr-email' );
		var ratings = form.querySelectorAll( 'input[name="tillapr_rating"]' );
		var saveTimer = 0;

		/*
		 * Scope the result to this form's own wrapper, not the document. A page
		 * can hold a submission form for more than one product, and a success
		 * message beside one form must not clear the draft kept for another.
		 */
		var wrapper = form.parentNode;
		var message = wrapper ? wrapper.querySelector( '.awr-submission__message' ) : null;

		if ( message && message.classList.contains( 'awr-submission__message--success' ) ) {
			clearDraft( key );
		}

		if ( message && message.classList.contains( 'awr-submission__message--error' ) ) {
			var saved = readDraft( key );
			var restored = false;

			if ( saved ) {
				if ( content && ! content.value ) {
					content.value = saved.content || '';

					if ( content.value ) {
						restored = true;
					}
				}

				if ( author && ! author.value ) {
					author.value = saved.author || '';

					if ( author.value ) {
						restored = true;
					}
				}

				if ( email && ! email.value ) {
					email.value = saved.email || '';

					if ( email.value ) {
						restored = true;
					}
				}

				if ( saved.rating && ! form.querySelector( 'input[name="tillapr_rating"]:checked' ) ) {
					Array.prototype.forEach.call( ratings, function ( radio ) {
						if ( radio.value === saved.rating ) {
							radio.checked = true;
							restored = true;
						}
					} );
				}
			}

			/*
			 * The server can only describe what it kept. When one of the
			 * "nothing was kept" expired states is on screen but this browser
			 * still held the visitor's draft, the form below is no longer
			 * empty: repeating "please write it again" would invite them to
			 * overwrite text that was just recovered. Say the review is kept
			 * instead, so the notice matches the form in front of them.
			 */
			var reason = '';

			if ( window.URLSearchParams ) {
				reason = new window.URLSearchParams( window.location.search ).get( 'tillapr_reason' ) || '';
			}

			if ( restored && [ 'expired', 'expired_no_draft', 'expired_reload' ].indexOf( reason ) !== -1 ) {
				message.textContent = text( data, 'kept', 'Your review has been kept below. Please submit it again, and choose your photos again.' );
			}
		}

		/**
		 * Read the form's current values into a draft record.
		 *
		 * @return {Object} Draft values.
		 */
		function currentDraft() {
			var checked = form.querySelector( 'input[name="tillapr_rating"]:checked' );

			return {
				content: content ? content.value : '',
				author: author ? author.value : '',
				email: email ? email.value : '',
				rating: checked ? checked.value : ''
			};
		}

		/**
		 * Persist now, or forget the draft when every field is empty.
		 */
		function persistDraft() {
			var draft = currentDraft();

			if ( ! draft.content && ! draft.author && ! draft.email && ! draft.rating ) {
				clearDraft( key );
				return;
			}

			writeDraft( key, draft );
		}

		function saveDraft() {
			window.clearTimeout( saveTimer );
			saveTimer = window.setTimeout( persistDraft, 300 );
		}

		/*
		 * The handler has already prefilled the form from its one-time server
		 * draft, and that transient is deleted as it is read. Seed the browser
		 * copy from those values so the copy that says "your review has been
		 * kept" stays true across a reload of this same error URL.
		 */
		if ( message && message.classList.contains( 'awr-submission__message--error' ) ) {
			persistDraft();
		}

		[ content, author, email ].forEach( function ( field ) {
			if ( field ) {
				field.addEventListener( 'input', saveDraft );
			}
		} );

		Array.prototype.forEach.call( ratings, function ( radio ) {
			radio.addEventListener( 'change', saveDraft );
		} );

		/**
		 * Add one warning line below the file list.
		 *
		 * A span (not a text node) lets the existing stylesheet give it its own
		 * line and colour, and keeps it inside the aria-live region so a screen
		 * reader hears the reason without moving focus.
		 *
		 * @param {string} message Warning text.
		 */
		function appendWarning( message ) {
			var warning = document.createElement( 'span' );

			warning.className = 'awr-submission__files-warning';
			warning.textContent = message;
			output.appendChild( warning );
		}

		/**
		 * Put the native "this file is too large" state on the file input.
		 *
		 * The warning below the field is announced, but the form can still be
		 * submitted and the whole upload is refused on the server after the
		 * round trip. Native constraint validation stops the request locally,
		 * and `aria-invalid` gives the same failure a non-colour cue and a
		 * reason for assistive technology. Both are cleared as soon as the
		 * selection is within the limit, so a corrected pick can submit.
		 *
		 * @param {boolean} invalid Whether the current selection is over limit.
		 * @param {string}  message Translated reason.
		 */
		function setSizeValidity( invalid, message ) {
			if ( 'function' === typeof input.setCustomValidity ) {
				input.setCustomValidity( invalid ? message : '' );
			}

			if ( invalid ) {
				input.setAttribute( 'aria-invalid', 'true' );
			} else {
				input.removeAttribute( 'aria-invalid' );
			}
		}

		function render() {
			var files = input.files ? Array.prototype.slice.call( input.files ) : [];
			var kept = files.slice( 0, max );
			var oversize = maxSize > 0 && kept.some( function ( file ) {
				return file.size > maxSize;
			} );

			setSizeValidity( oversize, text( data, 'tooBig', 'One of those photos is too large.' ) );
			output.textContent = '';

			if ( ! files.length ) {
				return;
			}

			output.textContent = kept.map( function ( file ) {
				return file.name;
			} ).join( ', ' );

			/*
			 * The handler uploads at most `max` files. Name the ones that will be
			 * kept and add the warning as its own node, so the visitor is never
			 * told a file was included when it would be silently dropped.
			 */
			if ( files.length > max ) {
				appendWarning( text( data, 'tooMany', 'You can add fewer photos.' ) );
			}

			/*
			 * The handler refuses a photo over the size limit after the whole
			 * upload has been sent. Warn before the attempt so the visitor can
			 * choose a smaller file instead of losing the round trip. `maxSize`
			 * is 0 when the server did not expose a limit, in which case the
			 * server-side refusal remains the only check.
			 */
			if ( oversize ) {
				appendWarning( text( data, 'tooBig', 'One of those photos is too large.' ) );
			}
		}

		input.addEventListener( 'change', render );

		if ( ! submit ) {
			return;
		}

		/*
		 * The form posts multipart data and navigates away, so the button would
		 * otherwise stay live and unchanged for the length of the upload. Disable
		 * it and say so, the way the plugin's other forms do. Native validation
		 * has already passed by the time a submit event fires, so this cannot
		 * hide a validation error.
		 */
		form.addEventListener( 'submit', function () {
			if ( submit.disabled ) {
				return;
			}

			form.setAttribute( 'aria-busy', 'true' );
			submit.setAttribute( 'data-awr-label', submit.textContent );
			submit.disabled = true;
			submit.textContent = text( data, 'submitting', submit.textContent );
		} );
	}

	/**
	 * Forget the browser draft for a form that already succeeded.
	 *
	 * The success state deliberately prints no form, so init() never runs for
	 * it and cannot clear the copy kept while the visitor was typing. Without
	 * this the old text survived in sessionStorage for the rest of the tab,
	 * even though the confirmation says the review was received.
	 */
	function clearSuccessfulDrafts() {
		var successes = document.querySelectorAll( '.awr-submission__message--success' );

		/*
		 * The handler's status is request-wide, so a legacy response can print
		 * one success message beside every form on a multi-product page. There
		 * is no way to tell which product actually succeeded then, and clearing
		 * all of them would wipe a draft the visitor was still typing in
		 * another form. Leave the copies alone in that ambiguous case; the
		 * normal one-form page clears deterministically below.
		 */
		if ( successes.length > 1 ) {
			return;
		}

		Array.prototype.forEach.call( document.querySelectorAll( '.awr-submission' ), function ( wrapper ) {
			if ( ! wrapper.querySelector( '.awr-submission__message--success' ) ) {
				return;
			}

			var product = wrapper.getAttribute( 'data-awr-submission-product' );
			var hidden = wrapper.querySelector( 'input[name="tillapr_product_id"]' );

			if ( ! product && hidden ) {
				product = hidden.value;
			}

			if ( product ) {
				clearDraft( draftKeyForProduct( product ) );
			}
		} );
	}

	/**
	 * Enhance every submission form on the page.
	 */
	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '.awr-submission__form' ), init );
		clearSuccessfulDrafts();
		focusStatus();
	}

	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			resetBusyStates();

			Array.prototype.forEach.call( document.querySelectorAll( 'form.awr-submission__form' ), refreshFormToken );
		}
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
