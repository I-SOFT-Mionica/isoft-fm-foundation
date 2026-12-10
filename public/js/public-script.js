/* I-Soft File Manager: Foundation — Public JS */
( function () {
	'use strict';

	// -------------------------------------------------------------------------
	// Defeat theme-level click interceptors on download links.
	//
	// Themes that use ajax navigation libraries (djax / pjax / swup /
	// hotwire-turbo / instantclick) attach click handlers that intercept
	// every <a> click, XHR-fetch the URL, and try to swap in the response
	// as HTML. For a download URL the response is a binary file (PDF, ZIP)
	// — jQuery's HTML parser explodes on bytes like "%PDF-1.7" and the
	// download silently fails.
	//
	// Capture-phase listener runs BEFORE the theme's bubble-phase handler.
	// stopImmediatePropagation() prevents any other click handler on the
	// document from firing. We do NOT preventDefault — the browser still
	// performs its native link navigation, sees Content-Disposition:
	// attachment, and triggers the download manager.
	//
	// Skip links inside the agreement modal flow; those have their own
	// handler that pops a modal first then navigates via window.location.
	// That includes the modal's own Download link: it carries the
	// download-btn class for styling, and stopping its click here kept its
	// handler from ever running, so agreeing never started the download.
	// -------------------------------------------------------------------------
	document.addEventListener(
		'click',
		function ( e ) {
			var btn = e.target.closest( '.isoft-fmf-download-btn' );
			if ( ! btn || btn.classList.contains( 'isoft-fmf-requires-agree' ) || btn.closest( '#isoft-fmf-agree-overlay' ) ) {
				return;
			}
			e.stopImmediatePropagation();
		},
		true // capture phase — beats theme handlers attached in bubble phase
	);

	var overlay = document.getElementById( 'isoft-fmf-agree-overlay' );
	if ( ! overlay ) {
		return;
	}

	var title       = document.getElementById( 'isoft-fmf-agree-title' );
	var body        = document.getElementById( 'isoft-fmf-agree-body' );
	var checkbox    = document.getElementById( 'isoft-fmf-agree-checkbox' );
	var proceed     = document.getElementById( 'isoft-fmf-agree-proceed' );
	var cancel      = document.getElementById( 'isoft-fmf-agree-cancel' );
	var pendingHref = '';
	var pendingTarget = '';

	// Opened from an Elementor Pro popup: have the popup ignore clicks on the
	// dialog, as Elementor Pro does for its own date picker. Otherwise its
	// outside-click handler (window, capture phase) closes the popup on every
	// click in the dialog, which sits outside the popup at the end of <body>.
	// Every step is guarded, so without Elementor Pro this does nothing.
	function ignoreInPopup( btn ) {
		var popup = btn.closest( '.elementor-popup-modal' );
		var doc   = popup && popup.querySelector( '[data-elementor-type="popup"]' );
		var front = window.elementorFrontend;
		var docs  = front && front.documentsManager && front.documentsManager.documents;
		var entry = doc && docs && docs[ doc.getAttribute( 'data-elementor-id' ) ];
		var modal = entry && entry.getModal && entry.getModal();
		var hide  = modal && modal.getSettings && modal.getSettings( 'hide' );
		if ( hide && ( hide.ignore || '' ).indexOf( '#isoft-fmf-agree-overlay' ) < 0 ) {
			hide.ignore = ( hide.ignore ? hide.ignore + ', ' : '' ) + '#isoft-fmf-agree-overlay';
		}
	}

	// Escape inside the dialog closes only the dialog, not a popup underneath
	// (Elementor closes popups on keyup at window).
	[ 'keydown', 'keyup' ].forEach(
		function ( type ) {
			overlay.addEventListener(
				type,
				function ( e ) {
					if ( 'Escape' === e.key ) {
						e.stopPropagation();
						if ( 'keydown' === type ) {
							closeModal();
						}
					}
				}
			);
		}
	);

	// -------------------------------------------------------------------------
	// Intercept clicks on buttons that require agreement
	// -------------------------------------------------------------------------
	document.addEventListener(
		'click',
		function ( e ) {
			var btn = e.target.closest( '.isoft-fmf-requires-agree' );
			if ( ! btn ) {
				return;
			}

			e.preventDefault();

			pendingHref   = btn.getAttribute( 'href' );
			pendingTarget = btn.getAttribute( 'target' ) || '';

			// Populate modal
			title.textContent = btn.getAttribute( 'data-agree-title' ) || '';

			var contentEl  = document.querySelector( btn.getAttribute( 'data-agree-content' ) );
			body.innerHTML = contentEl ? contentEl.innerHTML : '';

			// Reset state
			checkbox.checked = false;
			proceed.setAttribute( 'aria-disabled', 'true' );
			proceed.style.opacity       = '0.5';
			proceed.style.pointerEvents = 'none';

			// Show. Move the overlay to the end of <body> first, so it sits
			// above anything appended later with the same z-index, such as
			// a page builder popup the button was clicked in.
			ignoreInPopup( btn );
			if ( overlay.parentNode !== document.body || document.body.lastElementChild !== overlay ) {
				document.body.appendChild( overlay );
			}
			overlay.classList.add( 'is-open' );
			checkbox.focus();
		}
	);

	// -------------------------------------------------------------------------
	// Checkbox enables the proceed button
	// -------------------------------------------------------------------------
	checkbox.addEventListener(
		'change',
		function () {
			if ( checkbox.checked ) {
				proceed.removeAttribute( 'aria-disabled' );
				proceed.style.opacity       = '';
				proceed.style.pointerEvents = '';
			} else {
				proceed.setAttribute( 'aria-disabled', 'true' );
				proceed.style.opacity       = '0.5';
				proceed.style.pointerEvents = 'none';
			}
		}
	);

	// -------------------------------------------------------------------------
	// Proceed — navigate to the download URL
	// -------------------------------------------------------------------------
	proceed.addEventListener(
		'click',
		function ( e ) {
			e.preventDefault();
			if ( proceed.getAttribute( 'aria-disabled' ) === 'true' ) {
				return;
			}
			// closeModal() clears pendingHref, so read it first.
			var href   = pendingHref;
			var target = pendingTarget;
			closeModal();
			// An outside link set to open in a new tab keeps doing so after
			// agreeing (still inside the click, so no popup blocker objects).
			if ( '_blank' === target ) {
				window.open( href, '_blank', 'noopener' );
				return;
			}
			window.location.href = href;
		}
	);

	// -------------------------------------------------------------------------
	// Cancel / close
	// -------------------------------------------------------------------------
	cancel.addEventListener( 'click', closeModal );

	overlay.addEventListener(
		'click',
		function ( e ) {
			if ( e.target === overlay ) {
				closeModal();
			}
		}
	);

	document.addEventListener(
		'keydown',
		function ( e ) {
			if ( 'Escape' === e.key && overlay.classList.contains( 'is-open' ) ) {
				closeModal();
			}
		}
	);

	function closeModal() {
		overlay.classList.remove( 'is-open' );
		pendingHref      = '';
		pendingTarget    = '';
		checkbox.checked = false;
	}

} )();
