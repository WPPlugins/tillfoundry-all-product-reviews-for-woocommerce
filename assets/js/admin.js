/**
 * Admin behaviour for the "All Reviews" screen.
 */

( function () {
	'use strict';

	var strings = ( window.tillaprAdmin && window.tillaprAdmin.i18n ) || {};

	/**
	 * Translated string lookup.
	 *
	 * @param {string} key      String key.
	 * @param {string} fallback Fallback text.
	 * @return {string} Text.
	 */
	function text( key, fallback ) {
		return strings[ key ] || fallback;
	}

	document.addEventListener( 'change', function ( event ) {
		var toggle = event.target;

		if ( ! toggle.hasAttribute || ! toggle.hasAttribute( 'data-awr-select-all' ) ) {
			return;
		}

		var form = toggle.closest( 'form' );

		if ( ! form ) {
			return;
		}

		Array.prototype.forEach.call( form.querySelectorAll( 'input[name="reviews[]"]' ), function ( checkbox ) {
			checkbox.checked = toggle.checked;
		} );

		/*
		 * There can be two select-all controls: the table header one and the
		 * compact one shown beside the bulk-action select at phone widths,
		 * where the header is hidden. Keep both in step with the control the
		 * user actually clicked.
		 */
		Array.prototype.forEach.call( form.querySelectorAll( '[data-awr-select-all]' ), function ( box ) {
			box.checked = toggle.checked;
			box.indeterminate = false;
		} );
	} );

	/*
	 * Keep the "select all" checkbox honest: after a row is ticked or unticked
	 * by hand it shows the mixed (indeterminate) state instead of claiming that
	 * every row is selected when only some are, or that none are when some are.
	 */
	document.addEventListener( 'change', function ( event ) {
		var input = event.target;

		if ( ! input || 'checkbox' !== input.type || 'reviews[]' !== input.name ) {
			return;
		}

		var form = input.closest( 'form' );

		if ( ! form ) {
			return;
		}

		var toggle = form.querySelector( '[data-awr-select-all]' );

		if ( ! toggle ) {
			return;
		}

		var boxes = form.querySelectorAll( 'input[name="reviews[]"]' );
		var checked = 0;

		Array.prototype.forEach.call( boxes, function ( checkbox ) {
			if ( checkbox.checked ) {
				checked += 1;
			}
		} );

		Array.prototype.forEach.call( form.querySelectorAll( '[data-awr-select-all]' ), function ( box ) {
			box.checked = boxes.length > 0 && checked === boxes.length;
			box.indeterminate = checked > 0 && checked < boxes.length;
		} );
	} );

	/*
	 * Core reveals row actions only on `tr:hover`, which leaves a store owner
	 * scanning the list with no visible moderation control. The per-row
	 * "Actions" button opens the toolbar and keeps it open; a second click
	 * closes it and suppresses the hover reveal so the toolbar actually
	 * disappears under the pointer. On touch and phone widths the button is
	 * hidden because the toolbar is already permanent there.
	 */
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-awr-actions-toggle]' ) : null;

		if ( ! button ) {
			return;
		}

		var row = button.closest( 'tr' );

		if ( ! row || ! row.querySelector( '.row-actions' ) ) {
			return;
		}

		var open = 'true' !== button.getAttribute( 'aria-expanded' );

		button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		row.classList.toggle( 'awr-actions-open', open );
		row.classList.toggle( 'awr-actions-closed', ! open );
	} );

	/*
	 * Review Page settings: move the selected highlight with the radio the user
	 * picks. The highlight is rendered server side on load, so without this the
	 * card would only change after the form is saved and the page reloads.
	 */
	document.addEventListener( 'change', function ( event ) {
		var input = event.target;

		if ( ! input || 'radio' !== input.type || ! input.closest ) {
			return;
		}

		var label = input.closest( '.awr-layout' );
		var group = label ? label.closest( '.awr-layouts' ) : null;

		if ( ! group ) {
			return;
		}

		Array.prototype.forEach.call( group.querySelectorAll( '.awr-layout' ), function ( item ) {
			item.classList.toggle( 'is-selected', item === label );
		} );
	} );

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;

		if ( ! form.id || 'awr-bulk-form' !== form.id ) {
			return;
		}

		var select = form.querySelector( 'select[name="tillapr_bulk_action"]' );

		if ( ! select || '-1' === select.value ) {
			event.preventDefault();
			window.alert( form.getAttribute( 'data-awr-no-action' ) || text( 'noAction', 'Please select a bulk action first.' ) );
			return;
		}

		var checked = form.querySelectorAll( 'input[name="reviews[]"]:checked' );

		if ( ! checked.length ) {
			event.preventDefault();
			window.alert( form.getAttribute( 'data-awr-no-selection' ) || text( 'noSelection', 'Please select at least one review.' ) );
			return;
		}

		/*
		 * Permanent deletion has no undo, and the option sits directly under
		 * "Restore from trash" in the same dropdown. Confirm it before the
		 * form submits — unless this form posts to the server-rendered
		 * confirmation screen, which must not be preceded by the same
		 * window.confirm() question a second time.
		 */
		if ( 'delete' === select.value && '1' !== form.getAttribute( 'data-awr-server-confirm' ) ) {
			var message = form.getAttribute( 'data-awr-confirm-delete' ) || text( 'confirmDelete', 'Delete the selected reviews permanently? This cannot be undone.' );

			if ( ! window.confirm( message ) ) {
				event.preventDefault();
			}
		}
	} );

	/*
	 * Row actions carrying data-awr-confirm ask before the destructive
	 * navigation, matching the bulk form guard. A link marked
	 * data-awr-server-confirm already leads to its own confirmation screen, so
	 * asking here too would make the user confirm the same delete twice.
	 */
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( '[data-awr-confirm]' ) : null;

		if ( ! link || '1' === link.getAttribute( 'data-awr-server-confirm' ) ) {
			return;
		}

		if ( ! window.confirm( link.getAttribute( 'data-awr-confirm' ) || text( 'confirm', 'Are you sure?' ) ) ) {
			event.preventDefault();
		}
	} );

	/*
	 * Review Page settings: acknowledge the click immediately. The page still
	 * reloads on success, so this is not AJAX, but a full page navigation is
	 * not instant and a Save button that looks unchanged invites a second
	 * click. Mirrors the front-end filter form's busy state.
	 */
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;

		if ( ! form.hasAttribute || ! form.hasAttribute( 'data-awr-save-form' ) ) {
			return;
		}

		if ( 'true' === form.getAttribute( 'aria-busy' ) ) {
			event.preventDefault();
			return;
		}

		var buttons = form.querySelectorAll( '[type="submit"]' );

		if ( ! buttons.length ) {
			return;
		}

		form.setAttribute( 'aria-busy', 'true' );

		Array.prototype.forEach.call( buttons, function ( button ) {
			button.setAttribute( 'data-awr-label', button.textContent );
			button.disabled = true;
			button.textContent = text( 'saving', 'Saving…' );
		} );
	} );

	/*
	 * A settings page restored from the back/forward cache would otherwise come
	 * back with its Save button still disabled and reading "Saving…".
	 */
	window.addEventListener( 'pageshow', function ( event ) {
		if ( ! event.persisted ) {
			return;
		}

		Array.prototype.forEach.call( document.querySelectorAll( 'form[data-awr-save-form][aria-busy]' ), function ( form ) {
			form.removeAttribute( 'aria-busy' );

			Array.prototype.forEach.call( form.querySelectorAll( '[type="submit"]' ), function ( button ) {
				var original = button.getAttribute( 'data-awr-label' );

				button.disabled = false;

				if ( null !== original ) {
					button.textContent = original;
					button.removeAttribute( 'data-awr-label' );
				}
			} );
		} );
	} );

	/*
	 * Review Page settings: warn before leaving with unsaved changes. This is a
	 * guard, not a save mechanism: the form still posts normally. The submit
	 * flag suppresses the prompt once the browser is actually sending it.
	 */
	Array.prototype.forEach.call( document.querySelectorAll( 'form[data-awr-save-form]' ), function ( form ) {
		var dirty = false;
		var submitting = false;

		form.addEventListener( 'input', function () {
			dirty = true;
		} );

		form.addEventListener( 'change', function () {
			dirty = true;
		} );

		form.addEventListener( 'submit', function () {
			submitting = true;
		} );

		window.addEventListener( 'beforeunload', function ( event ) {
			if ( ! dirty || submitting ) {
				return;
			}

			var message = text( 'unsaved', 'You have unsaved changes on this page. If you leave now, your changes will be lost.' );

			event.preventDefault();
			event.returnValue = message;

			return message;
		} );

		/*
		 * A page restored from the back/forward cache still has the submit flag
		 * set, because the form was submitted just before the browser froze it.
		 * Left alone, that flag would suppress the unsaved-changes prompt for
		 * every later edit on this restored page. The values on screen are still
		 * unsaved, so keep `dirty` and clear only the in-flight marker.
		 */
		window.addEventListener( 'pageshow', function ( event ) {
			if ( event.persisted ) {
				submitting = false;
			}
		} );
	} );

	/*
	 * Review Page settings: keep the filter-dependent controls in step with the
	 * filter-bar switch without a reload. The server already renders the correct
	 * disabled state (and the hidden preserve field) so the no-JS path is
	 * unchanged; this only updates it live.
	 */
	function syncFilterDependents( form ) {
		var filterToggle = form.querySelector( '[data-awr-filters-toggle]' );
		var on = filterToggle ? filterToggle.checked : true;

		Array.prototype.forEach.call( form.querySelectorAll( '[data-awr-depends="filters"]' ), function ( box ) {
			var field = box.getAttribute( 'data-awr-field' );
			var preserve = field ? form.querySelector( '[data-awr-preserve="' + field + '"]' ) : null;

			box.disabled = ! on;

			if ( preserve ) {
				/*
				 * The disabled checkbox is not submitted, so the preserve field
				 * carries its value. Copy the box's current checked state rather
				 * than leaving the last saved value: an owner who clears a switch
				 * and then turns the filter bar off must not have that edit
				 * silently revert when they save. Enabling the checkbox must let
				 * the unticked state save "no" too, so the field is inert then.
				 */
				preserve.value = box.checked ? 'yes' : 'no';
				preserve.disabled = on;
			}

			/*
			 * A disabled control is skipped by keyboard tabbing, so the only
			 * explanation of why it is unavailable has to sit in its
			 * programmatic description. Keep aria-describedby in step with the
			 * hint's hidden state; a hidden node must not stay referenced.
			 */
			var hint = field ? form.querySelector( '[data-awr-hint-for="' + field + '"]' ) : null;

			if ( hint && hint.id ) {
				if ( on ) {
					box.removeAttribute( 'aria-describedby' );
				} else {
					box.setAttribute( 'aria-describedby', hint.id );
				}
			}
		} );

		/*
		 * The explanation belongs to the disabled state, not to the first page
		 * load. Toggle it here too, or turning the filter bar off would leave
		 * the switches disabled with no reason beside them.
		 */
		Array.prototype.forEach.call( form.querySelectorAll( '[data-awr-filter-hint]' ), function ( hint ) {
			hint.hidden = on;
		} );
	}

	document.addEventListener( 'change', function ( event ) {
		var input = event.target;

		if ( ! input || ! input.hasAttribute || ! input.hasAttribute( 'data-awr-filters-toggle' ) ) {
			return;
		}

		var form = input.closest( 'form' );

		if ( form ) {
			syncFilterDependents( form );
		}
	} );

	Array.prototype.forEach.call( document.querySelectorAll( 'form[data-awr-save-form]' ), function ( form ) {
		syncFilterDependents( form );
	} );

	/*
	 * Review Page settings: the colour swatch and the editable hex field are the
	 * same value, so move whichever one the user changes into the other. Only a
	 * full six-digit hex updates the swatch, because the native colour input
	 * rejects shorthand.
	 */
	document.addEventListener( 'input', function ( event ) {
		var picker = event.target;

		if ( ! picker || ! picker.hasAttribute || ! picker.hasAttribute( 'data-awr-accent-picker' ) ) {
			return;
		}

		var hex = document.getElementById( picker.getAttribute( 'data-awr-accent-picker' ) );

		if ( hex ) {
			hex.value = picker.value;
		}
	} );

	document.addEventListener( 'change', function ( event ) {
		var hex = event.target;

		if ( ! hex || ! hex.hasAttribute || ! hex.hasAttribute( 'data-awr-accent-hex' ) ) {
			return;
		}

		var picker = document.getElementById( hex.getAttribute( 'data-awr-accent-hex' ) );

		if ( picker && /^#[0-9a-fA-F]{6}$/.test( hex.value ) ) {
			picker.value = hex.value;
		}
	} );

	/*
	 * The filter card is a native <details> so it works without JavaScript.
	 * It is authored open; on a phone with no active filter, close it once on
	 * load so the review list is not pushed two viewports down. When a filter
	 * is active the summary states the count and the form stays open.
	 */
	function syncFilterDisclosure() {
		var disclosure = document.querySelector( '[data-awr-filters-disclosure]' );

		if ( ! disclosure ) {
			return;
		}

		var active = '1' === disclosure.getAttribute( 'data-awr-filters-active' );

		if ( window.matchMedia && window.matchMedia( '(max-width: 782px)' ).matches && ! active ) {
			disclosure.open = false;
		}
	}

	/*
	 * The moderation table is the page's only horizontal scroll container in
	 * the 601-1259px band. A keyboard user cannot pan a scroll container that
	 * cannot receive focus, so the server renders the wrapper as a named
	 * region with tabindex="0". Once this script runs, drop that extra tab stop
	 * when the wrapper does not actually overflow (at >=1260px, where every
	 * column fits) and restore it if the viewport later narrows.
	 */
	function syncTableScrollRegion() {
		Array.prototype.forEach.call( document.querySelectorAll( '.awr-table-wrap' ), function ( wrap ) {
			var scrollable = wrap.scrollWidth > wrap.clientWidth + 1;
			var hint = wrap.querySelector( '.awr-table-scroll-hint' );

			wrap.classList.toggle( 'is-scrollable', scrollable );

			if ( scrollable ) {
				wrap.setAttribute( 'tabindex', '0' );

				/*
				 * The hint is display:none at widths where the table fits, but a
				 * hidden node still referenced by aria-describedby can be read
				 * out. Describe the region only while the advice is true and the
				 * hint is on screen.
				 */
				if ( hint && hint.id ) {
					wrap.setAttribute( 'aria-describedby', hint.id );
				}
			} else {
				wrap.removeAttribute( 'tabindex' );
				wrap.removeAttribute( 'aria-describedby' );
			}
		} );
	}

	window.addEventListener( 'resize', syncTableScrollRegion );

	/*
	 * The viewport can change while the page is frozen in the back/forward
	 * cache. On restore, the server-rendered tab stop and description may
	 * describe a width that no longer applies: a stale tabindex adds a keyboard
	 * stop to a table that now fits, and a missing one strands a keyboard user
	 * on a table that now overflows. Re-measure once after the restore.
	 */
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			syncTableScrollRegion();
		}
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', syncTableScrollRegion );
	}

	syncFilterDisclosure();
	syncTableScrollRegion();
}() );
