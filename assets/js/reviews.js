/**
 * Front-end behaviour for All Product Reviews: filter auto-submit and the
 * "load more" AJAX pagination.
 */

( function () {
	'use strict';

	var settings = window.tillaprData || {};

	/**
	 * Resetters registered by the widgets below, run when the page is restored
	 * from the back/forward cache.
	 *
	 * A control that entered its loading state and was then frozen by the
	 * browser would otherwise come back still disabled or still reading
	 * "Loading…" — a button that appears to do nothing. The fetch that set the
	 * state has already been abandoned when the page is frozen, so no request
	 * is in flight when this runs.
	 *
	 * @type {Function[]}
	 */
	var busyResets = [];

	/**
	 * Counter used to give each AJAX list a unique id on the page.
	 *
	 * Several `[all_reviews]` shortcodes can render on one page, so the id
	 * cannot be a fixed string and the server template does not know the
	 * instance. The script derives one once per list.
	 *
	 * @type {number}
	 */
	var listCount = 0;

	/**
	 * Keep the control's no-JavaScript fallback pointing at the next page.
	 *
	 * After an AJAX append the link still points at page 2. The next response
	 * can differ in page size (the AJAX endpoint caps public requests at the
	 * saved setting), and the mismatch branch then navigates to `button.href`:
	 * a stale href would fetch page 2 again. Move it forward with the button.
	 *
	 * @param {Element} button Load-more link.
	 * @param {number}  page   Next page number.
	 */
	function updateNextPageUrl( button, page ) {
		var href = button.getAttribute( 'href' );
		var URLCtor = window.URL || window.webkitURL;

		if ( ! href || ! URLCtor || ! page ) {
			return;
		}

		try {
			var url = new URLCtor( href, window.location.href );

			url.searchParams.set( 'tillapr_page', String( page ) );
			button.setAttribute( 'href', url.toString() );
		} catch ( error ) {
			// A non-standard href is left as-is; the AJAX path still works.
			if ( window.console && window.console.warn ) {
				window.console.warn( 'AWR: could not update the pagination fallback URL', error );
			}
		}
	}

	/**
	 * Return every in-progress control to its resting state.
	 */
	function resetBusyStates() {
		busyResets.forEach( function ( reset ) {
			try {
				reset();
			} catch ( error ) {
				if ( window.console && window.console.warn ) {
					window.console.warn( 'AWR: could not reset a loading state', error );
				}
			}
		} );
	}

	/**
	 * Write a message into the region screen readers watch.
	 *
	 * @param {Element} root    Wrapper.
	 * @param {string}  message Message.
	 */
	function announce( root, message ) {
		var region = root.querySelector( '[data-awr-status]' );

		if ( region && message ) {
			region.textContent = message;
		}
	}

	/**
	 * Translated string lookup.
	 *
	 * @param {string} key      String key.
	 * @param {string} fallback Fallback text.
	 * @return {string} Text.
	 */
	function text( key, fallback ) {
		return settings.i18n && settings.i18n[ key ] ? settings.i18n[ key ] : fallback;
	}

	/**
	 * Whether the visitor asked the operating system to reduce motion.
	 *
	 * CSS already stills the plugin's transitions under this preference, but a
	 * video that starts itself is the one motion source CSS cannot switch off.
	 * Falls back to "no preference" when matchMedia is unavailable or throws.
	 *
	 * @return {boolean} True when motion should be avoided.
	 */
	function prefersReducedMotion() {
		if ( ! window.matchMedia ) {
			return false;
		}

		try {
			return window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		} catch ( error ) {
			if ( window.console && window.console.warn ) {
				window.console.warn( 'AWR: could not read reduced-motion preference', error );
			}
			return false;
		}
	}

	/**
	 * Append server-rendered markup without reaching for innerHTML.
	 *
	 * The markup is produced by the plugin's own templates, but it is still
	 * parsed into an inert document first and imported node by node, so a
	 * malformed or unexpected payload cannot become live markup in this
	 * document. Scripts in a DOMParser document are inert.
	 *
	 * @param {Element} target Where to append.
	 * @param {*}       html   Candidate markup from the AJAX response.
	 * @return {boolean} Whether any node was appended.
	 */
	function appendServerHtml( target, html ) {
		var parsed;
		var appended = false;

		if ( ! target || 'string' !== typeof html || '' === html ) {
			return false;
		}

		try {
			parsed = new window.DOMParser().parseFromString( html, 'text/html' );
		} catch ( error ) {
			if ( window.console && window.console.warn ) {
				window.console.warn( 'AWR: could not parse response markup', error );
			}
			return false;
		}

		if ( ! parsed || ! parsed.body ) {
			return false;
		}

		while ( parsed.body.firstChild ) {
			var node = parsed.body.firstChild;

			parsed.body.removeChild( node );
			target.appendChild( document.importNode( node, true ) );
			appended = true;
		}

		return appended;
	}

	/**
	 * Whether a media URL may be handed to an <img>, <video> or <iframe>.
	 *
	 * The payload comes from the server, but "from the server" is not the same
	 * as "safe to trust": an attachment or third-party photo-review row could
	 * carry a `javascript:` or `data:` URL that would execute or smuggle markup
	 * once it reaches a src attribute. Only absolute http(s) and
	 * protocol-relative URLs are accepted.
	 *
	 * @param {*} value Candidate URL.
	 * @return {boolean} True when the URL is safe to load.
	 */
	function isSafeMediaUrl( value ) {
		if ( 'string' !== typeof value || '' === value ) {
			return false;
		}

		var normalized = value.replace( /^\s+/, '' ).toLowerCase();

		return 0 === normalized.indexOf( 'https://' ) ||
			0 === normalized.indexOf( 'http://' ) ||
			0 === normalized.indexOf( '//' );
	}

	/**
	 * Keep only media items the lightbox knows how to render.
	 *
	 * The payload is read from a data attribute, but its shape is never
	 * assumed: an unknown type or a missing source is dropped rather than
	 * handed to `createElement`.
	 *
	 * @param {*} raw Parsed JSON value.
	 * @return {Object[]} Safe media items.
	 */
	function normalizeGalleryItems( raw ) {
		if ( ! Array.isArray( raw ) ) {
			return [];
		}

		return raw.filter( function ( item ) {
			if ( ! item || 'object' !== typeof item ) {
				return false;
			}

			if ( ! isSafeMediaUrl( item.src ) ) {
				return false;
			}

			return -1 !== [ 'image', 'video', 'embed' ].indexOf( item.type );
		} ).map( function ( item ) {
			return {
				type: item.type,
				src: item.src,
				alt: 'string' === typeof item.alt ? item.alt : ''
			};
		} );
	}

	/**
	 * Localised number.
	 *
	 * @param {number} value Number.
	 * @return {string} Formatted number.
	 */
	function formatNumber( value ) {
		try {
			return Number( value ).toLocaleString();
		} catch ( error ) {
			// toLocaleString can throw on exotic locales; the raw value is a safe fallback.
			if ( window.console && window.console.warn ) {
				window.console.warn( 'AWR: could not format number', error );
			}
			return String( value );
		}
	}

	/**
	 * Update the "showing x–y of z" counter.
	 *
	 * In load-more mode the list grows in place, so the counter stays cumulative
	 * ("showing 1–8 of 8") instead of describing the last appended page.
	 *
	 * @param {Element} root    Wrapper element.
	 * @param {Element} counter Counter element.
	 * @param {Object}  result  AJAX result.
	 */
	function updateCounter( root, counter, result ) {
		if ( ! counter ) {
			return;
		}

		var total = parseInt( result.total, 10 ) || 0;
		var perPage = parseInt( result.per_page, 10 ) || 0;
		var page = parseInt( result.page, 10 ) || 1;
		var loadMore = 'loadmore' === root.getAttribute( 'data-awr-mode' );
		var from = loadMore ? 1 : ( total ? ( ( page - 1 ) * perPage ) + 1 : 0 );
		var to = Math.min( total, page * perPage );
		var template = settings.countTemplate || 'Showing %1$s\u2013%2$s of %3$s reviews';

		counter.textContent = template
			.replace( '%1$s', formatNumber( from ) )
			.replace( '%2$s', formatNumber( to ) )
			.replace( '%3$s', formatNumber( total ) );
	}

	/**
	 * Wire up the load more button of a single shortcode instance.
	 *
	 * @param {Element} root Wrapper element.
	 */
	function initLoadMore( root ) {
		var button = root.querySelector( '[data-awr-load-more]' );
		var list = root.querySelector( '[data-awr-list]' );
		var counter = root.querySelector( '[data-awr-count]' );
		var done = root.querySelector( '.awr-loadmore__done' );

		if ( ! button || ! list || ! window.fetch ) {
			return;
		}

		/*
		 * The control and the list it grows are a pair. Give the list a stable
		 * id (the server does not print one, because several shortcodes can
		 * share a page) and point the control at it, so a screen reader can
		 * move from "Load more reviews" to the content it appends.
		 */
		if ( ! list.id ) {
			list.id = 'awr-review-list-' + String( ++listCount );
		}

		if ( ! button.getAttribute( 'aria-controls' ) ) {
			button.setAttribute( 'aria-controls', list.id );
		}

		var originalLabel = button.textContent;
		var expectedPerPage = parseInt( button.getAttribute( 'data-per-page' ), 10 ) || 0;

		busyResets.push( function () {
			if ( ! button.isConnected ) {
				return;
			}

			button.removeAttribute( 'aria-disabled' );
			button.removeAttribute( 'aria-busy' );
			list.removeAttribute( 'aria-busy' );
			button.textContent = originalLabel;
		} );

		button.addEventListener( 'click', function ( event ) {
			/*
			 * The control is a link to the next page so it still pages without
			 * JavaScript; once this listener runs the click becomes an AJAX
			 * append instead.
			 */
			if ( event && typeof event.preventDefault === 'function' ) {
				event.preventDefault();
			}

			if ( 'true' === button.getAttribute( 'aria-disabled' ) ) {
				return;
			}

			var page = parseInt( button.getAttribute( 'data-page' ), 10 ) || 1;
			var body = new URLSearchParams();

			body.append( 'action', settings.action || 'tillapr_load_more' );
			body.append( 'nonce', settings.nonce || '' );
			body.append( 'page', String( page ) );
			body.append( 'args', button.getAttribute( 'data-args' ) || '{}' );
			body.append( 'show_product', button.getAttribute( 'data-show-product' ) || 'yes' );
			body.append( 'show_avatar', button.getAttribute( 'data-show-avatar' ) || 'yes' );
			body.append( 'show_date', button.getAttribute( 'data-show-date' ) || 'yes' );
			body.append( 'layout', button.getAttribute( 'data-layout' ) || 'list' );
			body.append( 'columns', button.getAttribute( 'data-columns' ) || '3' );
			body.append( 'show_rating', button.getAttribute( 'data-show-rating' ) || 'yes' );
			body.append( 'show_content', button.getAttribute( 'data-show-content' ) || 'yes' );
			body.append( 'show_photos', button.getAttribute( 'data-show-photos' ) || 'yes' );
			body.append( 'show_verified', button.getAttribute( 'data-show-verified' ) || 'yes' );
			body.append( 'show_permalink', button.getAttribute( 'data-show-permalink' ) || 'yes' );

			button.setAttribute( 'aria-disabled', 'true' );
			button.setAttribute( 'aria-busy', 'true' );
			button.textContent = text( 'loading', 'Loading\u2026' );
			list.setAttribute( 'aria-busy', 'true' );
			announce( root, text( 'loading', 'Loading\u2026' ) );

			window.fetch( settings.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			} ).then( function ( response ) {
				return response.json();
			} ).then( function ( payload ) {
				if ( ! payload || ! payload.success || ! payload.data || 'object' !== typeof payload.data ) {
					throw new Error( 'tillapr_failed' );
				}

				var result = payload.data;
				var responsePerPage = parseInt( result.per_page, 10 ) || 0;

				/*
				 * The endpoint caps a public page at the site's saved setting, which
				 * can be smaller (or larger) than the per_page this shortcode
				 * rendered. Appending a differently sized page would repeat some
				 * reviews and skip others, and the counter would describe a page
				 * size the visitor never saw. The control is a real link to the
				 * next page, so use it: the server renders that page with this
				 * instance's own page size.
				 */
				if ( expectedPerPage && responsePerPage && responsePerPage !== expectedPerPage ) {
					button.removeAttribute( 'aria-disabled' );
					button.removeAttribute( 'aria-busy' );
					list.removeAttribute( 'aria-busy' );
					button.textContent = originalLabel;
					window.location.assign( button.href );
					return;
				}

				var appended = appendServerHtml( list, result.html );

				updateCounter( root, counter, result );

				list.removeAttribute( 'aria-busy' );
				button.removeAttribute( 'aria-busy' );

				if ( result.has_more ) {
					// A page that claims more but returns nothing would leave a
					// button that silently does nothing on the next click.
					if ( ! appended ) {
						throw new Error( 'tillapr_empty_page' );
					}

					announce( root, text( 'loaded', 'More reviews loaded.' ) );

					var nextPage = ( parseInt( result.page, 10 ) || page ) + 1;

					button.setAttribute( 'data-page', String( nextPage ) );
					updateNextPageUrl( button, nextPage );
					button.removeAttribute( 'aria-disabled' );
					button.textContent = originalLabel;
					return;
				}

				announce( root, appended ? text( 'loaded', 'More reviews loaded.' ) : text( 'noMore', 'No more reviews to load.' ) );

				/*
				 * The button is the element the keyboard user just activated, so
				 * removing it would drop focus back to <body>. Hand focus to the
				 * "no more" message instead, which is announced in the same step.
				 */
				var hadFocus = document.activeElement === button;

				button.parentNode.removeChild( button );

				if ( done ) {
					done.hidden = false;

					if ( hadFocus ) {
						done.setAttribute( 'tabindex', '-1' );
						done.focus();
					}
				}
			} ).catch( function () {
				button.removeAttribute( 'aria-disabled' );
				button.removeAttribute( 'aria-busy' );
				list.removeAttribute( 'aria-busy' );

				/*
				 * Put the resting label back straight away. The error belongs in
				 * the polite status region, not in the button: a full sentence
				 * inside a control overflows at phone widths, reads like an
				 * action, and would leave the visitor waiting for a label that
				 * changes back on its own. The control itself is immediately
				 * usable again, which is what makes a retry possible.
				 */
				button.textContent = originalLabel;
				announce( root, text( 'error', 'Reviews could not be loaded. Please try again.' ) );
			} );
		} );
	}

	var lightbox = null;
	var lightboxItems = [];
	var lightboxIndex = 0;
	var lastFocused = null;

	/**
	 * Create the shared lightbox element once.
	 *
	 * @return {Element} The overlay.
	 */
	function getLightbox() {
		if ( lightbox ) {
			return lightbox;
		}

		lightbox = document.createElement( 'div' );
		lightbox.className = 'awr-lightbox';
		lightbox.hidden = true;
		lightbox.setAttribute( 'role', 'dialog' );
		lightbox.setAttribute( 'aria-modal', 'true' );
		lightbox.setAttribute( 'aria-label', text( 'gallery', 'Customer photos' ) );
		lightbox.innerHTML =
			'<span class="awr-lightbox__backdrop" data-awr-close="1"></span>' +
			'<div class="awr-lightbox__panel">' +
			'<button type="button" class="awr-lightbox__close" data-awr-close="1">\u00d7</button>' +
			'<button type="button" class="awr-lightbox__nav awr-lightbox__nav--prev" data-awr-step="-1">\u2039</button>' +
			'<button type="button" class="awr-lightbox__nav awr-lightbox__nav--next" data-awr-step="1">\u203a</button>' +
			'<div class="awr-lightbox__stage"></div>' +
			'<p class="awr-lightbox__caption"></p>' +
			'</div>';

		lightbox.querySelector( '.awr-lightbox__close' ).setAttribute( 'aria-label', text( 'close', 'Close' ) );
		lightbox.querySelector( '.awr-lightbox__nav--prev' ).setAttribute( 'aria-label', text( 'previous', 'Previous photo' ) );
		lightbox.querySelector( '.awr-lightbox__nav--next' ).setAttribute( 'aria-label', text( 'next', 'Next photo' ) );

		lightbox.addEventListener( 'click', function ( event ) {
			if ( event.target.hasAttribute( 'data-awr-close' ) ) {
				closeLightbox();
				return;
			}

			var stepButton = event.target.closest( '[data-awr-step]' );

			if ( stepButton ) {
				stepLightbox( parseInt( stepButton.getAttribute( 'data-awr-step' ), 10 ) );
			}
		} );

		/*
		 * Touch swipe navigation for the gallery. touch-action is left at its
		 * default so the browser's own pinch-to-zoom keeps working.
		 */
		var swipeStartX = null;
		var swipeStartY = null;

		lightbox.addEventListener( 'touchstart', function ( event ) {
			if ( 1 !== event.touches.length ) {
				swipeStartX = null;
				return;
			}

			swipeStartX = event.touches[0].clientX;
			swipeStartY = event.touches[0].clientY;
		}, { passive: true } );

		lightbox.addEventListener( 'touchend', function ( event ) {
			if ( null === swipeStartX || ! event.changedTouches.length ) {
				return;
			}

			var deltaX = event.changedTouches[0].clientX - swipeStartX;
			var deltaY = event.changedTouches[0].clientY - swipeStartY;

			swipeStartX = null;
			swipeStartY = null;

			// Ignore taps, and gestures that are mostly vertical.
			if ( Math.abs( deltaX ) < 40 || Math.abs( deltaX ) < Math.abs( deltaY ) ) {
				return;
			}

			stepLightbox( deltaX < 0 ? 1 : -1 );
		}, { passive: true } );

		document.body.appendChild( lightbox );

		return lightbox;
	}

	/**
	 * Replace the stage contents with a readable error state.
	 *
	 * A full-size photo or video can fail even when its thumbnail rendered: an
	 * attachment removed from uploads, or media that never made it across an
	 * import. Without this the loading dim simply clears on an empty stage and
	 * the visitor is shown a blank box. Say what happened instead, and leave the
	 * close and paging controls in place so the gallery stays usable.
	 *
	 * @param {Element} stage Stage element.
	 */
	function showLightboxError( stage ) {
		var message = document.createElement( 'p' );

		stage.innerHTML = '';
		stage.classList.remove( 'is-loading' );
		message.className = 'awr-lightbox__error';
		message.setAttribute( 'role', 'status' );
		message.textContent = text( 'mediaError', 'This photo or video could not be loaded.' );
		stage.appendChild( message );
	}

	/**
	 * Render the current item in the lightbox stage.
	 */
	function renderLightboxItem() {
		var stage = lightbox.querySelector( '.awr-lightbox__stage' );
		var caption = lightbox.querySelector( '.awr-lightbox__caption' );
		var item = lightboxItems[ lightboxIndex ];
		var total = lightboxItems.length;
		var media;

		if ( ! item ) {
			return;
		}

		stage.innerHTML = '';
		stage.classList.add( 'is-loading' );

		if ( 'video' === item.type ) {
			media = document.createElement( 'video' );
			media.className = 'awr-lightbox__media';
			media.src = item.src;
			media.controls = true;
			// Auto-playing video is a strong motion source. When the visitor
			// has asked for reduced motion, load it paused and let them press
			// play; controls stay visible either way.
			media.autoplay = ! prefersReducedMotion();
			media.setAttribute( 'playsinline', 'playsinline' );
			media.addEventListener( 'error', function () {
				showLightboxError( stage );
			} );
			stage.appendChild( media );
			stage.classList.remove( 'is-loading' );
		} else if ( 'embed' === item.type ) {
			media = document.createElement( 'iframe' );
			media.className = 'awr-lightbox__media awr-lightbox__media--embed';
			media.src = item.src;
			// The provider runs in the store's origin, so sandbox it to the
			// smallest allow-list a player needs to play and go fullscreen.
			media.setAttribute( 'sandbox', 'allow-scripts allow-same-origin allow-presentation' );
			media.setAttribute( 'allow', 'fullscreen' );
			media.setAttribute( 'allowfullscreen', 'allowfullscreen' );
			media.setAttribute( 'title', item.alt || '' );
			stage.appendChild( media );
			stage.classList.remove( 'is-loading' );
		} else {
			media = document.createElement( 'img' );
			media.className = 'awr-lightbox__media';
			media.alt = item.alt || '';
			media.addEventListener( 'load', function () {
				stage.classList.remove( 'is-loading' );
			} );
			media.addEventListener( 'error', function () {
				showLightboxError( stage );
			} );
			media.src = item.src;
			stage.appendChild( media );
		}

		if ( total > 1 ) {
			caption.textContent = text( 'photoOf', 'Photo %1$s of %2$s' )
				.replace( '%1$s', String( lightboxIndex + 1 ) )
				.replace( '%2$s', String( total ) );
			caption.hidden = false;
		} else {
			caption.textContent = '';
			caption.hidden = true;
		}

		lightbox.classList.toggle( 'is-single', total < 2 );
	}

	/**
	 * Open the lightbox.
	 *
	 * @param {Object[]} items   Media items.
	 * @param {number}   index   Item to show.
	 * @param {Element}  trigger Element that opened it, for focus restore.
	 */
	function openLightbox( items, index, trigger ) {
		if ( ! items.length ) {
			return;
		}

		getLightbox();

		lightboxItems = items;
		lightboxIndex = Math.min( Math.max( index, 0 ), items.length - 1 );
		lastFocused = trigger || document.activeElement;

		renderLightboxItem();
		lightbox.hidden = false;
		document.body.classList.add( 'awr-lightbox-open' );
		lightbox.querySelector( '.awr-lightbox__close' ).focus();
	}

	/**
	 * Close the lightbox and restore focus.
	 */
	function closeLightbox() {
		if ( ! lightbox || lightbox.hidden ) {
			return;
		}

		lightbox.hidden = true;
		lightbox.querySelector( '.awr-lightbox__stage' ).innerHTML = '';
		lightboxItems = [];
		document.body.classList.remove( 'awr-lightbox-open' );

		if ( lastFocused && lastFocused.focus ) {
			lastFocused.focus();
		}
	}

	/**
	 * Move to the next or previous item.
	 *
	 * @param {number} direction +1 or -1.
	 */
	function stepLightbox( direction ) {
		if ( lightboxItems.length < 2 ) {
			return;
		}

		lightboxIndex = ( lightboxIndex + direction + lightboxItems.length ) % lightboxItems.length;
		renderLightboxItem();
	}

	/**
	 * Visible focusable controls inside the open lightbox.
	 *
	 * @return {Element[]} Focusable elements.
	 */
	function lightboxFocusables() {
		var nodes = lightbox.querySelectorAll(
			'button, a[href], input, select, textarea, video[controls], iframe, [tabindex]:not([tabindex="-1"])'
		);

		return Array.prototype.filter.call( nodes, function ( node ) {
			return !!( node.offsetWidth || node.offsetHeight || node.getClientRects().length );
		} );
	}

	document.addEventListener( 'keydown', function ( event ) {
		if ( ! lightbox || lightbox.hidden ) {
			return;
		}

		/*
		 * aria-modal="true" promises the dialog owns the keyboard, so keep Tab
		 * inside it instead of letting focus wander onto the page behind.
		 */
		if ( 'Tab' === event.key ) {
			var focusable = lightboxFocusables();

			if ( ! focusable.length ) {
				return;
			}

			var first = focusable[ 0 ];
			var last = focusable[ focusable.length - 1 ];

			if ( event.shiftKey && document.activeElement === first ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && document.activeElement === last ) {
				event.preventDefault();
				first.focus();
			}

			return;
		}

		if ( 'Escape' === event.key ) {
			event.preventDefault();
			closeLightbox();
		} else if ( 'ArrowLeft' === event.key ) {
			event.preventDefault();
			stepLightbox( -1 );
		} else if ( 'ArrowRight' === event.key ) {
			event.preventDefault();
			stepLightbox( 1 );
		}
	} );

	/**
	 * Wire up review galleries.
	 *
	 * Listening on the wrapper (instead of on each gallery) means reviews added
	 * later by the AJAX "load more" button keep working.
	 *
	 * @param {Element} root Wrapper element.
	 */
	function initLightbox( root ) {
		root.addEventListener( 'click', function ( event ) {
			var trigger = event.target.closest ? event.target.closest( '[data-awr-photo]' ) : null;
			var gallery;
			var items;

			if ( ! trigger || ! root.contains( trigger ) ) {
				return;
			}

			gallery = trigger.closest( '[data-awr-gallery]' );

			if ( ! gallery ) {
				return;
			}

			try {
				items = JSON.parse( gallery.getAttribute( 'data-awr-gallery' ) || '[]' );
			} catch ( error ) {
				// Malformed gallery payload: fall back to an empty lightbox.
				if ( window.console && window.console.warn ) {
					window.console.warn( 'AWR: invalid gallery data', error );
				}
				items = [];
			}

			items = normalizeGalleryItems( items );

			if ( ! items.length ) {
				return;
			}

			event.preventDefault();
			openLightbox( items, parseInt( trigger.getAttribute( 'data-awr-photo' ), 10 ) || 0, trigger );
		} );
	}

	/**
	 * Auto-submit selects and checkboxes in the filter form.
	 *
	 * The form always renders an "Apply filters" button, so it works without
	 * JavaScript; the convenience of applying a select change immediately is
	 * added by this class.
	 *
	 * @param {Element} root Wrapper element.
	 */
	function initFilters( root ) {
		var form = root.querySelector( '[data-awr-filters]' );
		var submit;
		var submitLabel = '';

		if ( form ) {
			submit = form.querySelector( '[type="submit"]' );
			submitLabel = submit ? submit.textContent : '';

			// A filter submit reloads the page, so give instant feedback and
			// block a second submit while it happens.
			form.addEventListener( 'submit', function () {
				form.setAttribute( 'aria-busy', 'true' );

				if ( submit ) {
					submit.disabled = true;
					submit.textContent = text( 'loading', 'Loading\u2026' );
				}

				announce( root, text( 'loading', 'Loading\u2026' ) );
			} );

			busyResets.push( function () {
				form.removeAttribute( 'aria-busy' );

				if ( submit ) {
					submit.disabled = false;
					submit.textContent = submitLabel;
				}
			} );
		}

		if ( ! form ) {
			return;
		}

		form.classList.add( 'awr-js' );

		form.addEventListener( 'change', function ( event ) {
			if ( ! event.target.hasAttribute( 'data-awr-autosubmit' ) ) {
				return;
			}

			if ( typeof form.requestSubmit === 'function' ) {
				form.requestSubmit();
				return;
			}

			/*
			 * form.submit() bypasses the submit event (and native validation),
			 * so the loading state above would never run. Click the submit
			 * button instead, which fires submit the normal way.
			 */
			var fallback = form.querySelector( '[type="submit"]' );

			if ( fallback ) {
				fallback.click();
			} else {
				form.submit();
			}
		} );
	}

	/*
	 * The browser restores a page from the back/forward cache exactly as it was
	 * frozen — including any control left mid-load. Reset those states so a
	 * visitor who navigates back always finds working controls.
	 */
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			resetBusyStates();
		}
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		var roots = document.querySelectorAll( '[data-awr-root]' );

		Array.prototype.forEach.call( roots, function ( root ) {
			initLoadMore( root );
			initFilters( root );
			initLightbox( root );
		} );
	} );
}() );
