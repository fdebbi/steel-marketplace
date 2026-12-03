/**
 * SM Marketplace — front-end interactions (no dependencies).
 * Presentation behaviour only: no business rules, no calculations.
 */
( function () {
	'use strict';

	var cfg = window.smTheme || { i18n: {} };
	var $ = function ( s, c ) { return ( c || document ).querySelector( s ); };
	var $$ = function ( s, c ) { return Array.prototype.slice.call( ( c || document ).querySelectorAll( s ) ); };

	/*
	 * Fresh security code just before a form is sent (0.28.1): a page kept by a page
	 * cache, or left open for hours, would otherwise be refused as "expired".
	 * Runs after the form's own handlers (bubble phase on document) and lets the form
	 * go as it is if the request fails.
	 */
	var loadedAt = Date.now();
	function oldPage( form ) {
		var ts = form.querySelector( 'input[name="sm_ts"]' ), made = ts ? parseInt( ts.value, 10 ) * 1000 : 0;
		// Open for more than 10 minutes, or made more than 30 minutes before it was opened (page cache).
		return Date.now() - loadedAt > 600000 || ( made > 0 && loadedAt - made > 1800000 );
	}
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target, nonce = form.querySelector( 'input[name="_sm_nonce"]' ), act = form.querySelector( 'input[name="action"]' );
		if ( e.defaultPrevented || ! nonce || ! act || form.dataset.smFresh || ! window.fetch || -1 === ( form.getAttribute( 'action' ) || '' ).indexOf( 'admin-post.php' ) || ! oldPage( form ) ) {
			return;
		}
		e.preventDefault();
		var submitter = e.submitter || null;
		var u = new URL( form.getAttribute( 'action' ), window.location.href );
		u.pathname = u.pathname.replace( 'admin-post.php', 'admin-ajax.php' );
		u.search = '?action=sm_nonce&form=' + encodeURIComponent( act.value );
		var url = u.toString();
		var go = function () {
			form.dataset.smFresh = '1';
			if ( form.requestSubmit ) { form.requestSubmit( submitter && submitter.form === form ? submitter : undefined ); } else { form.submit(); }
		};
		fetch( url, { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( r ) { return r.ok ? r.json() : null; } )
			.then( function ( j ) { if ( j && j.success && j.data && j.data.nonce ) { nonce.value = j.data.nonce; } go(); } )
			.catch( go );
	} );

	function toast( msg ) {
		var t = $( '[data-sm-toast]' );
		if ( ! t ) { return; }
		t.textContent = msg;
		t.hidden = false;
		clearTimeout( t._timer );
		t._timer = setTimeout( function () { t.hidden = true; }, 2600 );
	}

	/* ---- A card picture that fails to load leaves the steel ground, not a broken icon */
	document.addEventListener( 'error', function ( e ) {
		var img = e.target;
		if ( img && img.tagName === 'IMG' && img.closest && img.closest( '.sm-card__media' ) ) { img.style.visibility = 'hidden'; }
	}, true );
	$$( '.sm-card__media img' ).forEach( function ( img ) {
		if ( img.complete && ! img.naturalWidth ) { img.style.visibility = 'hidden'; }
	} );

	/* ---- Account menu: rail on computers, sliding panel on phones -------- */
	$$( '[data-sm-dash]' ).forEach( function ( dash ) {
		var root = document.documentElement, side = $( '#sm-dash-nav', dash ), scrim = $( '.sm-dash__scrim', dash );
		var collapse = $( '[data-sm-nav-collapse]', dash ), opener = $( '[data-sm-nav-open]', dash ), lastFocus = null;
		function syncCollapse() {
			if ( ! collapse ) { return; }
			var mini = root.getAttribute( 'data-sm-nav' ) === 'mini';
			collapse.setAttribute( 'aria-expanded', mini ? 'false' : 'true' );
			collapse.setAttribute( 'aria-label', collapse.getAttribute( mini ? 'data-label-expand' : 'data-label-collapse' ) );
		}
		syncCollapse();
		if ( collapse ) {
			collapse.addEventListener( 'click', function () {
				var mini = root.getAttribute( 'data-sm-nav' ) !== 'mini';
				if ( mini ) { root.setAttribute( 'data-sm-nav', 'mini' ); } else { root.removeAttribute( 'data-sm-nav' ); }
				try { localStorage.setItem( 'sm-nav', mini ? 'mini' : 'full' ); } catch ( e ) {}
				syncCollapse();
			} );
		}
		function open() {
			lastFocus = document.activeElement;
			dash.setAttribute( 'data-nav-open', '' );
			if ( scrim ) { scrim.hidden = false; }
			root.classList.add( 'sm-nav-lock' );
			if ( opener ) { opener.setAttribute( 'aria-expanded', 'true' ); }
			var first = $( 'a, button', side );
			if ( first ) { setTimeout( function () { first.focus(); }, 60 ); }
		}
		function close() {
			if ( ! dash.hasAttribute( 'data-nav-open' ) ) { return; }
			dash.removeAttribute( 'data-nav-open' );
			if ( scrim ) { scrim.hidden = true; }
			root.classList.remove( 'sm-nav-lock' );
			if ( opener ) { opener.setAttribute( 'aria-expanded', 'false' ); }
			if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
		}
		if ( opener ) { opener.addEventListener( 'click', open ); }
		$$( '[data-sm-nav-close]', dash ).forEach( function ( el ) { el.addEventListener( 'click', close ); } );
		document.addEventListener( 'keydown', function ( e ) { if ( 'Escape' === e.key ) { close(); } } );
		window.addEventListener( 'resize', function () { if ( window.innerWidth >= 1024 ) { close(); } } );
	} );

	/* ---- Account dark mode: remembered in this browser ------------------ */
	$$( '[data-sm-theme-toggle]' ).forEach( function ( btn ) {
		var root = document.documentElement;
		function sync() { btn.setAttribute( 'aria-pressed', root.getAttribute( 'data-sm-theme' ) === 'dark' ? 'true' : 'false' ); }
		sync();
		btn.addEventListener( 'click', function () {
			var dark = root.getAttribute( 'data-sm-theme' ) !== 'dark';
			if ( dark ) { root.setAttribute( 'data-sm-theme', 'dark' ); } else { root.removeAttribute( 'data-sm-theme' ); }
			try { localStorage.setItem( 'sm-theme', dark ? 'dark' : 'light' ); } catch ( e ) {}
			sync();
		} );
	} );

	/* ---- Dashboard tabs: keep the current tab in view on small screens --- */
	$$( '.sm-dash__tabs' ).forEach( function ( bar ) {
		var cur = $( '[aria-current]', bar );
		if ( cur && bar.scrollWidth > bar.clientWidth ) {
			var start = document.documentElement.dir === 'rtl' ? bar.getBoundingClientRect().right - cur.getBoundingClientRect().right : cur.getBoundingClientRect().left - bar.getBoundingClientRect().left;
			bar.scrollLeft += ( document.documentElement.dir === 'rtl' ? -1 : 1 ) * Math.max( 0, start - 24 );
		}
	} );

	/* ---- Mobile drawer -------------------------------------------------- */
	var drawer = $( '[data-sm-drawer]' );
	var opener = $( '[data-sm-drawer-open]' );
	var calm = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	function setDrawer( open ) {
		if ( ! drawer ) { return; }
		if ( ! open && ! drawer.hidden && ! calm ) {
			// Let the panel slide out before hiding it.
			drawer.classList.add( 'is-leaving' );
			setTimeout( function () { drawer.hidden = true; drawer.classList.remove( 'is-leaving' ); }, 180 );
		} else {
			drawer.classList.remove( 'is-leaving' );
			drawer.hidden = ! open;
		}
		document.body.classList.toggle( 'sm-no-scroll', open );
		if ( opener ) { opener.setAttribute( 'aria-expanded', String( open ) ); }
		if ( open ) {
			var first = $( '.sm-drawer__panel a, .sm-drawer__panel button', drawer );
			if ( first ) { first.focus(); }
		} else if ( opener ) {
			opener.focus();
		}
	}
	if ( opener ) { opener.addEventListener( 'click', function () { setDrawer( true ); } ); }
	$$( '[data-sm-drawer-close]' ).forEach( function ( el ) { el.addEventListener( 'click', function () { setDrawer( false ); } ); } );

	/* ---- Mega menu (click/keyboard, closes on outside click and Esc) ----- */
	var megaButtons = $$( '[data-sm-mega]' );
	function closeMegas( except ) {
		megaButtons.forEach( function ( b ) {
			if ( b === except ) { return; }
			b.setAttribute( 'aria-expanded', 'false' );
			var panel = document.getElementById( b.getAttribute( 'aria-controls' ) );
			if ( panel ) { panel.hidden = true; }
		} );
	}
	megaButtons.forEach( function ( btn ) {
		btn.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			var open = btn.getAttribute( 'aria-expanded' ) !== 'true';
			closeMegas( btn );
			btn.setAttribute( 'aria-expanded', String( open ) );
			var panel = document.getElementById( btn.getAttribute( 'aria-controls' ) );
			if ( panel ) { panel.hidden = ! open; }
		} );
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target.closest( '.sm-mega' ) ) { closeMegas(); }
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key !== 'Escape' ) { return; }
		closeMegas();
		if ( drawer && ! drawer.hidden ) { setDrawer( false ); }
		setFilters( false );
	} );

	/* ---- Filters sheet --------------------------------------------------- */
	var filters = $( '[data-sm-filters]' );
	var filtersOpen = $( '[data-sm-filters-open]' );
	function setFilters( open ) {
		if ( ! filters ) { return; }
		filters.classList.toggle( 'is-open', open );
		if ( window.matchMedia( '(max-width: 1023px)' ).matches ) {
			document.body.classList.toggle( 'sm-no-scroll', open );
		}
		if ( filtersOpen ) { filtersOpen.setAttribute( 'aria-expanded', String( open ) ); }
	}
	if ( filtersOpen ) { filtersOpen.addEventListener( 'click', function () { setFilters( true ); } ); }
	$$( '[data-sm-filters-close]' ).forEach( function ( b ) { b.addEventListener( 'click', function () { setFilters( false ); } ); } );
	if ( filters ) {
		filters.addEventListener( 'click', function ( e ) { if ( e.target === filters ) { setFilters( false ); } } );
	}
	/* Page of every market (0.54.0): choosing a market opens its page, with its types and filters. */
	$$( 'input[data-sm-market-page]' ).forEach( function ( r ) {
		r.addEventListener( 'change', function () {
			if ( ! r.checked ) { return; }
			var form = r.form, u = new URL( r.getAttribute( 'data-sm-market-page' ), window.location.href );
			[ 'q', 'wilaya', 'price_min', 'price_max', 'sale', 'verified', 'lang', 'sort', 'display' ].forEach( function ( k ) {
				var f = form && form.elements[ k ];
				var v = f ? ( f.type === 'checkbox' ? ( f.checked ? f.value : '' ) : ( f.value !== undefined ? f.value : '' ) ) : '';
				if ( v ) { u.searchParams.set( k, v ); }
			} );
			window.location.href = u.toString();
		} );
	} );
	/* Live count of the filter panel; empty fields left out of the address (0.24.0). */
	$$( 'form[data-sm-count]' ).forEach( function ( form ) {
		var btn = form.querySelector( '[data-sm-count-label]' );
		var timer = null;
		var seq = 0;
		function params() {
			var out = new URLSearchParams();
			new FormData( form ).forEach( function ( v, k ) { if ( String( v ).trim() !== '' ) { out.append( k, v ); } } );
			return out;
		}
		function refresh() {
			if ( ! btn || ! window.fetch ) { return; }
			var mine = ++seq;
			btn.classList.add( 'is-loading' );
			fetch( form.getAttribute( 'data-sm-count' ) + '&' + params().toString(), { credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( j ) { if ( mine === seq && j && j.success ) { btn.textContent = j.data.label; } } )
				.catch( function () {} )
				.then( function () { if ( mine === seq ) { btn.classList.remove( 'is-loading' ); } } );
		}
		form.addEventListener( 'change', refresh );
		form.addEventListener( 'input', function ( e ) {
			if ( e.target.type === 'radio' || e.target.type === 'checkbox' || e.target.tagName === 'SELECT' ) { return; }
			clearTimeout( timer );
			timer = setTimeout( refresh, 400 );
		} );
		form.addEventListener( 'submit', function () {
			Array.prototype.forEach.call( form.elements, function ( el ) {
				if ( el.name && ( el.type === 'search' || el.type === 'number' || el.type === 'text' || el.tagName === 'SELECT' || ( el.type === 'radio' && el.checked ) ) && String( el.value ).trim() === '' ) { el.disabled = true; }
			} );
		} );
	} );
	/* Filters (0.25.0): designations of the chosen family only. */
	$$( '[data-sm-family]' ).forEach( function ( set ) {
		var form = set.closest( 'form' );
		var sel = form && form.querySelector( '[data-sm-designation]' );
		if ( ! sel ) { return; }
		function narrow() {
			var fam = ( set.querySelector( 'input:checked' ) || {} ).value || '';
			Array.prototype.forEach.call( sel.options, function ( o ) {
				if ( ! o.value ) { return; }
				var ok = ! fam || o.value.indexOf( fam + ' ' ) === 0 || o.value === fam;
				o.hidden = ! ok;
				o.disabled = ! ok;
				if ( ! ok && o.selected ) { sel.value = ''; }
			} );
		}
		set.addEventListener( 'change', narrow );
		narrow();
	} );

	/* Study request (0.28.0): one or more services; ticking a service ticks all its prestations. */
	$$( '[data-sm-svc]' ).forEach( function ( box ) {
		var toggle = box.querySelector( '[data-sm-svc-toggle]' ), items = box.querySelector( '[data-sm-svc-items]' );
		if ( ! toggle ) { return; } // Follow-up and expertise (0.39.0): their single service is always on.
		function show( fresh ) {
			box.classList.toggle( 'is-on', toggle.checked );
			if ( ! items ) { return; }
			items.hidden = ! toggle.checked;
			$$( 'input', items ).forEach( function ( i ) {
				i.disabled = ! toggle.checked;
				if ( fresh && toggle.checked ) { i.checked = true; }
			} );
		}
		toggle.addEventListener( 'change', function () { show( true ); } );
		show( false );
	} );

	/* Buy / make an offer on a listing (0.24.0). */
	var buyPanel = $( '[data-sm-buy-panel]' );
	var buyForm = $( '[data-sm-buy-form]' );
	function buyUpdate() {
		if ( ! buyForm ) { return; }
		var kindEl = buyForm.querySelector( 'input[name="kind"]:checked' );
		var offer = kindEl && kindEl.value === 'offer';
		var modeEl = buyForm.querySelector( 'input[name="mode"]:checked' ) || buyForm.querySelector( 'input[name="mode"]' );
		var lot = modeEl && modeEl.value === 'lot';
		buyForm.classList.toggle( 'is-offer', offer );
		buyForm.classList.toggle( 'is-lot', lot );
		var total = 0;
		var pick = buyForm.querySelector( '[data-sm-buy-pick]' );
		var lang0 = document.documentElement.lang || 'fr';
		var nf = function ( v, d ) { return new Intl.NumberFormat( lang0.indexOf( 'ar' ) === 0 ? 'ar-DZ' : 'fr-FR', { maximumFractionDigits: d || 0 } ).format( v ); };
		var num = function ( v ) { return parseFloat( String( v || '' ).replace( /[\s\u00a0\u202f]/g, '' ).replace( ',', '.' ) ) || 0; };
		var kg = 0, pieces = 0;
		// Whole bars (0.34.0): the quantity is a number of bars; its weight is known.
		var barsIn = buyForm.querySelector( '[name="quantity"][data-kg]' );
		var perKg = ! lot && ( !! pick || ( !! barsIn && !! buyForm.querySelector( '[data-sm-buy-offerkg]' ) ) );
		buyForm.classList.toggle( 'is-pick', perKg );
		if ( lot ) {
			total = parseFloat( modeEl.getAttribute( 'data-total' ) || '0' );
		} else if ( pick ) {
			// Buildings by element (0.33.0): pieces of the inventory, weight from the section tables.
			Array.prototype.forEach.call( pick.querySelectorAll( 'input[type="number"]' ), function ( inp ) {
				var n = Math.max( 0, Math.min( parseInt( inp.value, 10 ) || 0, parseInt( inp.max, 10 ) || 0 ) );
				inp.closest( '[data-sm-buy-line]' ).classList.toggle( 'is-on', n > 0 );
				pieces += n;
				kg += n * parseFloat( inp.getAttribute( 'data-kg' ) || '0' );
			} );
			total = kg * parseFloat( pick.getAttribute( 'data-unit-price' ) || '0' );
		} else {
			var q = buyForm.querySelector( '[name="quantity"]' );
			if ( q && barsIn ) {
				pieces = Math.max( 0, Math.min( parseInt( q.value, 10 ) || 0, parseInt( q.max, 10 ) || 0 ) );
				kg = pieces * parseFloat( q.getAttribute( 'data-kg' ) || '0' );
				total = pieces * parseFloat( q.getAttribute( 'data-unit-price' ) || '0' );
			} else if ( q ) { total = ( parseFloat( String( q.value ).replace( ',', '.' ) ) || 0 ) * parseFloat( q.getAttribute( 'data-unit-price' ) || '0' ); }
		}
		var out = buyForm.querySelector( '[data-sm-buy-total]' );
		if ( out ) {
			var lang = document.documentElement.lang || 'fr';
			out.textContent = total > 0 ? new Intl.NumberFormat( lang.indexOf( 'ar' ) === 0 ? 'ar-DZ' : 'fr-FR', { maximumFractionDigits: 0 } ).format( Math.round( total ) ) + '\u00a0' + ( out.getAttribute( 'data-currency' ) || 'DA' ) : '—';
		}
		// Buildings: what is bought, its weight, and what the offer comes to.
		var what = buyForm.querySelector( '[data-sm-buy-what]' );
		var kgOut = buyForm.querySelector( '[data-sm-buy-kg]' );
		if ( what && kgOut ) {
			var lotKg = parseFloat( kgOut.getAttribute( 'data-lot-kg' ) || '0' );
			var w = lot ? lotKg : kg;
			what.textContent = lot ? what.getAttribute( 'data-lot' ) : nf( pieces ) + ' ' + what.getAttribute( 'data-pieces' );
			kgOut.textContent = w > 0 ? nf( Math.round( w ) ) + '\u00a0kg' : '—';
			var eq = buyForm.querySelector( '[data-sm-buy-eq]' );
			var eqLabel = buyForm.querySelector( '[data-sm-buy-eqlabel]' );
			if ( eq && eqLabel ) {
				var cur = eq.getAttribute( 'data-currency' ) || 'DA';
				if ( perKg ) {
					var per = num( ( buyForm.querySelector( '[name="amount_kg"]' ) || {} ).value );
					eqLabel.textContent = eqLabel.getAttribute( 'data-total' );
					eq.textContent = per > 0 && kg > 0 ? nf( Math.round( per * kg ) ) + '\u00a0' + cur : '—';
				} else {
					var amt = num( ( buyForm.querySelector( '[name="amount"]' ) || {} ).value );
					eqLabel.textContent = eqLabel.getAttribute( 'data-kg' );
					eq.textContent = amt > 0 && w > 0 ? nf( amt / w, 1 ) + '\u00a0' + cur + '/kg' : '—';
				}
			}
		}
		var btn = buyForm.querySelector( '[data-sm-buy-submit] span' );
		if ( btn ) { btn.textContent = buyForm.querySelector( '[data-sm-buy-submit]' ).getAttribute( offer ? 'data-offer' : 'data-order' ); }
	}
	if ( buyForm ) {
		buyForm.addEventListener( 'change', buyUpdate );
		buyForm.addEventListener( 'input', buyUpdate );
		buyForm.addEventListener( 'click', function ( e ) {
			var b = e.target.closest ? e.target.closest( '[data-sm-buy-step]' ) : null;
			if ( ! b ) { return; }
			var inp = b.parentNode.querySelector( 'input' );
			var v = ( parseInt( inp.value, 10 ) || 0 ) + parseInt( b.getAttribute( 'data-sm-buy-step' ), 10 );
			inp.value = Math.max( parseInt( inp.min, 10 ) || 0, Math.min( v, parseInt( inp.max, 10 ) || 0 ) );
			buyUpdate();
		} );
		buyUpdate();
	}
	// 0.38.0: reuse in several lengths: one row per chosen length, "+ Add another length"
	// offers the others, each number capped at the stock of its length.
	var addPick = buyForm ? buyForm.querySelector( '[data-sm-pick-add]' ) : null;
	if ( addPick ) {
		var lines = Array.prototype.slice.call( addPick.querySelectorAll( '[data-sm-buy-line]' ) );
		var adder = addPick.querySelector( '[data-sm-pick-adder]' );
		var sel = addPick.querySelector( '[data-sm-pick-select]' );
		var maxNote = addPick.querySelector( '[data-sm-pick-max]' );
		var first = sel.options[0].cloneNode( true );
		var input = function ( l ) { return l.querySelector( 'input[type="number"]' ); };
		var refresh = function () {
			var shown = lines.filter( function ( l ) { return ! l.hidden; } );
			shown.forEach( function ( l ) { var x = input( l ); if ( ( parseInt( x.value, 10 ) || 0 ) > ( parseInt( x.max, 10 ) || 0 ) ) { x.value = x.max; } } );
			lines.forEach( function ( l ) { var b = l.querySelector( '[data-sm-pick-remove]' ); if ( b ) { b.hidden = shown.length < 2; } } );
			sel.innerHTML = '';
			sel.appendChild( first.cloneNode( true ) );
			lines.forEach( function ( l, i ) {
				if ( ! l.hidden ) { return; }
				var o = document.createElement( 'option' );
				o.value = String( i );
				o.textContent = l.getAttribute( 'data-sm-pick-label' );
				sel.appendChild( o );
			} );
			adder.hidden = sel.options.length < 2;
			var full = shown.filter( function ( l ) { var x = input( l ); return ( parseInt( x.value, 10 ) || 0 ) >= ( parseInt( x.max, 10 ) || 0 ); } )[0];
			if ( maxNote ) {
				maxNote.hidden = ! full;
				if ( full ) { var x = input( full ); maxNote.textContent = maxNote.getAttribute( 'data-text' ).replace( '%1$s', x.max ).replace( '%2$s', ( full.getAttribute( 'data-sm-pick-label' ) || '' ).split( ' (' )[0] ); }
			}
		};
		var any = lines.some( function ( l ) { return ( parseInt( input( l ).value, 10 ) || 0 ) > 0; } );
		lines.forEach( function ( l, i ) {
			l.hidden = any ? ( parseInt( input( l ).value, 10 ) || 0 ) < 1 : i > 0;
			input( l ).min = '0';
			if ( ! any && 0 === i ) { input( l ).value = '1'; }
		} );
		sel.addEventListener( 'change', function () {
			var l = lines[ parseInt( sel.value, 10 ) ];
			if ( ! l ) { return; }
			l.hidden = false;
			input( l ).value = '1';
			refresh(); buyUpdate();
			input( l ).focus();
		} );
		addPick.addEventListener( 'click', function ( e ) {
			var b = e.target.closest ? e.target.closest( '[data-sm-pick-remove]' ) : null;
			if ( ! b ) { return; }
			var l = b.closest( '[data-sm-buy-line]' );
			input( l ).value = '0';
			l.hidden = true;
			refresh(); buyUpdate();
		} );
		// Not on the select itself: rebuilding its options would lose the choice.
		addPick.addEventListener( 'input', function ( e ) { if ( e.target !== sel ) { refresh(); } } );
		addPick.addEventListener( 'click', function ( e ) { if ( e.target !== sel && ! sel.contains( e.target ) ) { setTimeout( refresh, 0 ); } } );
		refresh(); buyUpdate();
	}
	$$( '[data-sm-buy]' ).forEach( function ( a ) {
		a.addEventListener( 'click', function ( e ) {
			if ( ! buyPanel ) { return; }
			e.preventDefault();
			buyPanel.hidden = false;
			var want = a.getAttribute( 'data-sm-buy' );
			var r = buyForm && buyForm.querySelector( 'input[name="kind"][value="' + want + '"]' );
			var wantMode = a.getAttribute( 'data-sm-buy-mode' );
			var rm = wantMode && buyForm ? buyForm.querySelector( 'input[type="radio"][name="mode"][value="' + wantMode + '"]' ) : null;
			if ( rm ) { rm.checked = true; }
			if ( r ) { r.checked = true; buyUpdate(); }
			buyPanel.scrollIntoView( { behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'start' } );
			var first = buyPanel.querySelector( want === 'offer' ? '#buy-amount' : '#buy-qty' ) || buyPanel.querySelector( 'input:not([type=hidden]),a.sm-btn' );
			if ( first ) { setTimeout( function () { first.focus( { preventScroll: true } ); }, 300 ); }
		} );
	} );
	$$( '[data-sm-autosubmit]' ).forEach( function ( s ) { s.addEventListener( 'change', function () { s.form.submit(); } ); } );

	/*
	 * ---- Saved listings (0.68.0) -----------------------------------------
	 * A visitor's ♥ stays in this browser (localStorage). A member's ♥ is kept in his
	 * account (SM Core, admin-ajax.php?action=sm_saved): the list is asked after the
	 * page (pages are cached for everybody), and a visitor's list is added to the
	 * account once, then emptied here.
	 */
	( function () {
		var btns = $$( '[data-sm-save]' );
		var local = {
			get: function () { try { return JSON.parse( localStorage.getItem( 'sm_saved' ) || '[]' ).map( String ); } catch ( e ) { return []; } },
			set: function ( v ) { try { if ( v.length ) { localStorage.setItem( 'sm_saved', JSON.stringify( v ) ); } else { localStorage.removeItem( 'sm_saved' ); } } catch ( e ) {} }
		};
		var member = /(?:^|;\s*)sm_in=1(?:;|$)/.test( document.cookie ) && !! cfg.ajax && !! window.fetch && !! window.FormData;
		var nonce = '', saved = local.get(), ready = ! member;
		function paint() {
			btns.forEach( function ( b ) { b.setAttribute( 'aria-pressed', String( saved.indexOf( b.getAttribute( 'data-sm-save' ) ) > -1 ) ); } );
		}
		function ask( data ) {
			var f = new FormData();
			f.append( 'action', 'sm_saved' );
			Object.keys( data ).forEach( function ( k ) { f.append( k, data[ k ] ); } );
			if ( nonce ) { f.append( 'nonce', nonce ); }
			return fetch( cfg.ajax, { method: 'POST', body: f, credentials: 'same-origin', cache: 'no-store' } ).then( function ( r ) { return r.json(); } );
		}
		function use( res ) {
			var d = res && res.data;
			if ( d && d.ids ) { saved = d.ids.map( String ); paint(); }
			return d;
		}
		paint();
		if ( member && ( btns.length || saved.length ) ) {
			ask( { op: 'list' } ).then( function ( res ) {
				var d = res && res.success ? res.data : null;
				if ( ! d || ! d.in ) { member = false; ready = true; return; } // The cookie was late: still a visitor.
				nonce = d.nonce;
				var mine = local.get();
				use( res );
				ready = true;
				if ( mine.length ) {
					ask( { op: 'merge', ids: mine.join( ',' ) } ).then( function ( r2 ) { if ( r2 && r2.success ) { use( r2 ); local.set( [] ); } } ).catch( function () {} );
				}
			} ).catch( function () { member = false; ready = true; } );
		}
		btns.forEach( function ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				if ( ! ready ) { return; }
				var id = btn.getAttribute( 'data-sm-save' );
				var on = saved.indexOf( id ) === -1;
				if ( on ) { saved.push( id ); } else { saved.splice( saved.indexOf( id ), 1 ); }
				paint();
				toast( on ? cfg.i18n.saved : cfg.i18n.removed );
				var card = btn.closest( '[data-sm-saved-item]' );
				if ( card ) { card.classList.toggle( 'is-removed', ! on ); }
				if ( ! member ) { local.set( saved ); return; }
				ask( { op: on ? 'add' : 'remove', id: id } ).then( function ( res ) {
					var d = use( res );
					if ( res && ! res.success && d && 'unavailable' === d.code ) { toast( cfg.i18n.savedGone ); }
				} ).catch( function () {} );
			} );
		} );
	}() );

	/* ---- Share ----------------------------------------------------------- */
	$$( '[data-sm-share]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			if ( navigator.share ) { navigator.share( { title: document.title, url: location.href } ).catch( function () {} ); return; }
			if ( navigator.clipboard ) { navigator.clipboard.writeText( location.href ).then( function () { toast( location.href ); } ); }
		} );
	} );

	/* ---- Gallery --------------------------------------------------------- */
	$$( '[data-sm-gallery]' ).forEach( function ( g ) {
		var main = $( '[data-sm-gallery-main]', g );
		var fig = $( '[data-sm-gallery-figure]', g );
		var sheet = $( '[data-sm-gallery-sheet]', g );
		$$( '.sm-gallery__thumb', g ).forEach( function ( t ) {
			t.addEventListener( 'click', function () {
				main.src = t.getAttribute( 'data-src' );
				// 0.34.0: the drawing of the section is one slide among the photos, with its sheet.
				if ( fig ) {
					fig.classList.toggle( 'is-drawing', t.hasAttribute( 'data-drawing' ) || ( ! sheet && fig.classList.contains( 'is-drawing' ) ) );
					fig.classList.toggle( 'has-sheet', t.hasAttribute( 'data-sheet' ) );
				}
				if ( sheet ) { sheet.hidden = ! t.hasAttribute( 'data-sheet' ); }
				$$( '.sm-gallery__thumb', g ).forEach( function ( o ) { o.setAttribute( 'aria-pressed', String( o === t ) ); } );
			} );
		} );
	} );

	/* ---- Password visibility -------------------------------------------- */
	$$( '[data-sm-password]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var input = document.getElementById( btn.getAttribute( 'aria-controls' ) );
			var show = input.type === 'password';
			input.type = show ? 'text' : 'password';
			var label = $( '.screen-reader-text', btn );
			if ( label ) { label.textContent = show ? cfg.i18n.hide : cfg.i18n.show; }
		} );
	} );

	/* ---- Register: show fields for the chosen account class -------------- */
	$$( '[data-sm-register]' ).forEach( function ( form ) {
		function sync() {
			var checked = $( 'input[name="account_class"]:checked', form );
			var cls = checked ? checked.value : 'company';
			$$( '[data-sm-show-for]', form ).forEach( function ( el ) {
				// One or more classes, separated by spaces.
				var on = el.getAttribute( 'data-sm-show-for' ).split( ' ' ).indexOf( cls ) !== -1;
				el.hidden = ! on;
				$$( 'input,select', el ).forEach( function ( i ) {
					// A field inside a visible block that is itself hidden for this class stays disabled.
					var own = i.closest( '[data-sm-show-for]' );
					i.disabled = ! on || ( own && own !== el && own.getAttribute( 'data-sm-show-for' ).split( ' ' ).indexOf( cls ) === -1 );
				} );
			} );
		}
		$$( 'input[name="account_class"]', form ).forEach( function ( r ) { r.addEventListener( 'change', sync ); } );
		sync();
	} );

	/* ---- Publish stepper -------------------------------------------------- */
	$$( '[data-sm-stepper]' ).forEach( function ( form ) {
		var steps = $$( '.sm-step', form );
		var labels = $$( '[data-step-label]', form );
		var prev = $( '[data-sm-prev]', form );
		var next = $( '[data-sm-next]', form );
		var submit = $( '[data-sm-submit]', form );
		var current = 0;

		function show( i, initial ) {
			current = Math.max( 0, Math.min( steps.length - 1, i ) );
			steps.forEach( function ( s, n ) { s.hidden = n !== current; } );
			labels.forEach( function ( l, n ) {
				if ( n === current ) { l.setAttribute( 'aria-current', 'step' ); } else { l.removeAttribute( 'aria-current' ); }
				l.classList.toggle( 'is-done', n < current );
			} );
			prev.hidden = current === 0;
			next.hidden = current === steps.length - 1;
			submit.hidden = current !== steps.length - 1;
			if ( initial ) { return; }
			var title = $( '.sm-panel__title', steps[ current ] );
			if ( title ) { title.setAttribute( 'tabindex', '-1' ); title.focus( { preventScroll: true } ); }
			form.scrollIntoView( { block: 'start', behavior: 'smooth' } );
		}
		next.addEventListener( 'click', function () { show( current + 1 ); } );
		prev.addEventListener( 'click', function () { show( current - 1 ); } );

		function syncMarket() {
			var m = $( '[data-sm-market]:checked', form );
			var market = m ? m.value : 'products';
			$$( '[data-sm-for-market]', form ).forEach( function ( el ) {
				var on = el.getAttribute( 'data-sm-for-market' ).split( ' ' ).indexOf( market ) > -1;
				el.hidden = ! on;
				if ( el.tagName === 'SELECT' ) { el.disabled = ! on; }
			} );
		}
		$$( '[data-sm-market]', form ).forEach( function ( r ) { r.addEventListener( 'change', syncMarket ); } );
		syncMarket();

		function syncWeight() {
			var w = $( '[data-sm-weight-source]:checked', form );
			var box = $( '[data-sm-actual-weight]', form );
			if ( box ) { box.hidden = ! w || w.value !== 'actual'; }
		}
		$$( '[data-sm-weight-source]', form ).forEach( function ( r ) { r.addEventListener( 'change', syncWeight ); } );
		syncWeight();

		function syncMode() {
			var mode = $( '[data-sm-mode]:checked', form );
			var inv = $( '[data-sm-inventory]', form );
			if ( inv ) { inv.hidden = ! mode || mode.value !== 'dismantled'; }
		}
		$$( '[data-sm-mode]', form ).forEach( function ( r ) { r.addEventListener( 'change', syncMode ); } );
		syncMode();

		var rows = $( '[data-sm-rows]', form );
		var add = $( '[data-sm-row-add]', form );
		if ( rows && add ) {
			add.addEventListener( 'click', function () {
				var clone = rows.rows[ 0 ].cloneNode( true );
				$$( 'input', clone ).forEach( function ( i ) { i.value = ''; } );
				rows.appendChild( clone );
				$( 'input', clone ).focus();
			} );
			rows.addEventListener( 'click', function ( e ) {
				var rm = e.target.closest( '[data-sm-row-remove]' );
				if ( rm && rows.rows.length > 1 ) { rm.closest( 'tr' ).remove(); }
			} );
		}
		show( 0, true );
	} );

	/* ---- Photo previews --------------------------------------------------- */
	/* ---- Bell (0.16.0): floating panel of the latest notifications. ------ */
	function bindNotif( box ) {
		var btn = $( '[data-sm-notif-toggle]', box );
		var panel = $( '[data-sm-notif-panel]', box );
		if ( ! btn || ! panel ) { return; }
		function set( open ) {
			panel.hidden = ! open;
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			if ( open ) { var first = $( 'a, button', panel ); if ( first ) { first.focus(); } }
		}
		btn.addEventListener( 'click', function ( e ) { e.preventDefault(); set( panel.hidden ); } );
		document.addEventListener( 'click', function ( e ) { if ( ! panel.hidden && ! box.contains( e.target ) ) { set( false ); } } );
		document.addEventListener( 'keydown', function ( e ) { if ( 'Escape' === e.key && ! panel.hidden ) { set( false ); btn.focus(); } } );
	}
	$$( '[data-sm-notif]' ).forEach( bindNotif );

	/*
	 * ---- Menu of the right person (0.30.1) --------------------------------
	 * A page cache can hand a page made for a visitor to a signed-in member (or the
	 * reverse). The page says how it was made (data-sm-user), the sm_in cookie says
	 * whether this browser is signed in: when they differ, the header actions and
	 * the foot of the mobile menu are asked again, outside any cache.
	 */
	( function () {
		var made = document.body.getAttribute( 'data-sm-user' );
		if ( null === made || ! cfg.ajax || ! window.fetch || ! window.FormData ) { return; }
		var now = /(?:^|;\s*)sm_in=1(?:;|$)/.test( document.cookie ) ? '1' : '0';
		if ( made === now ) { return; }
		var data = new FormData();
		data.append( 'action', 'sm_user_nav' );
		data.append( 'sm_lang', cfg.lang || '' );
		fetch( cfg.ajax, { method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				var d = res && res.success ? res.data : null;
				if ( ! d || ( d.in ? '1' : '0' ) === made ) { return; } // The page was right: only the cookie was late.
				var head = $( '[data-sm-usernav="head"]' ), foot = $( '[data-sm-usernav="drawer"]' );
				if ( head ) { head.innerHTML = d.head; $$( '[data-sm-notif]', head ).forEach( bindNotif ); }
				if ( foot ) { foot.innerHTML = d.drawer; }
				document.body.setAttribute( 'data-sm-user', d.in ? '1' : '0' );
				document.body.classList.toggle( 'logged-in', !! d.in );
			} )
			.catch( function () {} );
	}() );

	/* ---- Service form (0.15.2): "Other" shows the name field. ---------- */
	$$( '[data-sms-category]' ).forEach( function ( sel ) {
		var box = sel.form && $( '[data-sms-custom]', sel.form );
		if ( ! box ) { return; }
		var other = sel.options[ sel.options.length - 1 ].value;
		function upd() {
			var on = sel.value === other;
			box.hidden = ! on;
			var input = $( 'input', box );
			if ( input ) { input.required = on; if ( on && document.activeElement === sel ) { input.focus(); } }
		}
		sel.addEventListener( 'change', upd );
		upd();
	} );

	/* ---- Company page (0.14.0): request dialogs, phone, copy link -------- */
	$$( '[data-smc-open]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var dlg = document.getElementById( btn.getAttribute( 'data-smc-open' ) );
			if ( ! dlg || typeof dlg.showModal !== 'function' ) { return; }
			var sel = $( '[data-smc-service-select]', dlg );
			if ( sel && btn.hasAttribute( 'data-smc-service' ) ) { sel.value = btn.getAttribute( 'data-smc-service' ); }
			dlg.showModal();
			var first = $( 'textarea, input:not([type=hidden]), select', dlg );
			if ( first ) { first.focus(); }
		} );
	} );
	$$( 'dialog.smc-dialog' ).forEach( function ( dlg ) {
		$$( '[data-smc-close]', dlg ).forEach( function ( b ) { b.addEventListener( 'click', function () { dlg.close(); } ); } );
		dlg.addEventListener( 'click', function ( e ) { if ( e.target === dlg ) { dlg.close(); } } );
	} );
	/* 0.41.0: commune lists follow their wilaya; the chosen commune moves the map of the form. */
	( function () {
		var data = null;
		var all = function () {
			if ( null === data ) {
				var el = document.getElementById( 'sm-communes-data' );
				try { data = el ? JSON.parse( el.textContent ) : {}; } catch ( e ) { data = {}; }
			}
			return data;
		};
		var tell = function ( sel, user ) {
			var o = sel.options[ sel.selectedIndex ];
			if ( ! o || ! o.getAttribute( 'data-lat' ) ) { return; }
			window.dispatchEvent( new CustomEvent( 'sm-commune', { detail: { lat: +o.getAttribute( 'data-lat' ), lng: +o.getAttribute( 'data-lng' ), wilaya: sel.getAttribute( 'data-wilaya-select' ), user: !! user } } ) );
		};
		document.querySelectorAll( 'select[data-sm-commune]' ).forEach( function ( sel ) {
			var wil = document.querySelector( sel.getAttribute( 'data-wilaya-select' ) || '#none' );
			sel.addEventListener( 'change', function () { tell( sel, true ); } );
			if ( wil ) {
				wil.addEventListener( 'change', function () {
					var list = all()[ wil.value ] || [];
					sel.innerHTML = '';
					var first = document.createElement( 'option' );
					first.value = '';
					first.textContent = wil.value ? sel.getAttribute( 'data-empty' ) : sel.getAttribute( 'data-first' );
					sel.appendChild( first );
					list.forEach( function ( c ) {
						var o = document.createElement( 'option' );
						o.value = c[ 0 ];
						o.textContent = c[ 1 ];
						if ( null !== c[ 2 ] ) { o.setAttribute( 'data-lat', c[ 2 ] ); o.setAttribute( 'data-lng', c[ 3 ] ); }
						sel.appendChild( o );
					} );
				} );
			}
			if ( sel.value ) { setTimeout( function () { tell( sel, false ); }, 0 ); } // Map opens on the saved commune.
		} );
	} )();

	/* 0.38.0: the contact window opens again after a failed send, or after signing in (#id). */
	( function () {
		var dlg = $( 'dialog.smc-dialog[data-smc-autoopen]' );
		if ( ! dlg && location.hash && /^#[\w-]+$/.test( location.hash ) && document.body.classList.contains( 'logged-in' ) ) {
			var d = document.getElementById( location.hash.slice( 1 ) );
			if ( d && d.matches( 'dialog.smc-dialog' ) ) { dlg = d; }
		}
		if ( dlg && typeof dlg.showModal === 'function' ) { dlg.showModal(); }
	} )();
	$$( '[data-smc-reveal]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var li = btn.closest( 'li' );
			var link = $( '[data-smc-phone]', li );
			var mask = $( '[data-smc-phone-mask]', li );
			if ( link ) { link.hidden = false; link.focus(); }
			if ( mask ) { mask.hidden = true; }
			btn.hidden = true;
		} );
	} );
	$$( '[data-smc-copy]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var url = btn.getAttribute( 'data-smc-copy' );
			if ( navigator.clipboard ) { navigator.clipboard.writeText( url ).then( function () { toast( btn.getAttribute( 'data-smc-copied' ) || url ); } ); }
		} );
	} );

	/* ---- File fields (0.15.0): every chosen file is listed with its name,
	   size and "Uploaded ✓"; it can be removed, and more can be added before
	   the form is saved (the input keeps the whole list). ------------------- */
	function fmtSize( b ) {
		var mb = b >= 1048576;
		var v = String( mb ? ( b / 1048576 ).toFixed( 1 ) : Math.max( 1, Math.round( b / 1024 ) ) );
		if ( 'ar' !== cfg.lang ) { v = v.replace( '.', ',' ); }
		return v + ( 'ar' === cfg.lang ? ( mb ? ' MB' : ' KB' ) : ( mb ? ' Mo' : ' Ko' ) );
	}
	var canSet = ( function () { try { return !! new DataTransfer(); } catch ( e ) { return false; } } )();
	$$( 'input[type="file"]:not([data-wz-file])' ).forEach( function ( input ) {
		if ( input.hasAttribute( 'data-sm-files-off' ) ) { return; }
		var box = input.closest( 'label' ) || input;
		var list = document.createElement( 'ul' );
		list.className = 'sm-files';
		list.setAttribute( 'role', 'list' );
		list.setAttribute( 'aria-live', 'polite' );
		box.insertAdjacentElement( 'afterend', list );
		var old = input.form && $( '[data-sm-previews]', input.form );
		if ( old ) { old.hidden = true; }
		var store = [];
		var label = box.querySelector && $( '[data-sm-filename-label]', box );
		var initial = label ? label.textContent : '';
		var max = parseInt( input.getAttribute( 'data-sm-max' ) || '0', 10 );
		function sync() {
			if ( canSet ) {
				var dt = new DataTransfer();
				store.forEach( function ( f ) { dt.items.add( f ); } );
				input.files = dt.files;
			}
			render();
		}
		function render() {
			list.innerHTML = '';
			store.forEach( function ( f, i ) {
				var li = document.createElement( 'li' );
				li.className = 'sm-files__item';
				var th = document.createElement( 'span' );
				th.className = 'sm-files__thumb';
				if ( /^image\//.test( f.type ) ) {
					var img = document.createElement( 'img' );
					img.alt = '';
					img.src = URL.createObjectURL( f );
					th.appendChild( img );
				} else {
					th.textContent = ( f.name.split( '.' ).pop() || '' ).toUpperCase().slice( 0, 4 );
				}
				var info = document.createElement( 'span' );
				info.className = 'sm-files__info';
				var nm = document.createElement( 'span' );
				nm.className = 'sm-files__name';
				nm.textContent = f.name;
				var meta = document.createElement( 'span' );
				meta.className = 'sm-files__meta';
				meta.textContent = fmtSize( f.size ) + ' · ';
				var ok = document.createElement( 'strong' );
				ok.textContent = ( cfg.i18n.uploaded || 'Uploaded' ) + ' ✓';
				meta.appendChild( ok );
				info.appendChild( nm );
				info.appendChild( meta );
				li.appendChild( th );
				li.appendChild( info );
				if ( canSet ) {
					var rm = document.createElement( 'button' );
					rm.type = 'button';
					rm.className = 'sm-files__remove';
					rm.setAttribute( 'aria-label', ( cfg.i18n.removeFile || 'Remove %s' ).replace( '%s', f.name ) );
					rm.textContent = '×';
					rm.addEventListener( 'click', function () { store.splice( i, 1 ); sync(); input.focus(); } );
					li.appendChild( rm );
				}
				list.appendChild( li );
			} );
			if ( label ) { label.textContent = store.length ? store.map( function ( f ) { return f.name; } ).join( ', ' ) : initial; }
			if ( box.classList ) { box.classList.toggle( 'has-file', store.length > 0 ); }
			var more = box.querySelector && $( 'strong', box );
			if ( more && input.multiple ) {
				if ( ! more.hasAttribute( 'data-sm-initial' ) ) { more.setAttribute( 'data-sm-initial', more.innerHTML ); }
				if ( store.length ) { more.textContent = cfg.i18n.addMore || 'Add other files'; } else { more.innerHTML = more.getAttribute( 'data-sm-initial' ); }
			}
		}
		function add( picked ) {
			if ( ! input.multiple || ! canSet ) {
				store = picked;
			} else {
				picked.forEach( function ( f ) {
					var dup = store.some( function ( g ) { return g.name === f.name && g.size === f.size; } );
					if ( ! dup ) { store.push( f ); }
				} );
				if ( max && store.length > max ) { store = store.slice( 0, max ); toast( cfg.i18n.tooMany ); }
			}
			sync();
		}
		input.addEventListener( 'change', function () { add( Array.prototype.slice.call( input.files || [] ) ); } );
		// 0.66.2: « Take a photo » on a phone adds its photo to this field.
		var choice = box.querySelector && $( '[data-sm-photo-choice]', box );
		var cam = choice && $( '[data-sm-camera]', choice );
		var touch = window.matchMedia && window.matchMedia( '(pointer: coarse)' ).matches;
		if ( cam && canSet && touch ) {
			choice.hidden = false;
			box.classList.add( 'has-choice' );
			cam.addEventListener( 'click', function ( e ) { e.stopPropagation(); } );
			cam.addEventListener( 'change', function () {
				var shot = Array.prototype.slice.call( cam.files || [] ).map( function ( f ) {
					// Phones name every photo "image.jpg": give it a unique name so it is not taken for a duplicate.
					try { return new File( [ f ], 'photo-' + Date.now() + '-' + Math.floor( Math.random() * 1000 ) + '.' + ( ( f.name.split( '.' ).pop() || 'jpg' ).toLowerCase() ), { type: f.type, lastModified: f.lastModified } ); } catch ( err ) { return f; }
				} );
				add( input.multiple ? shot : shot.slice( 0, 1 ) );
				cam.value = '';
			} );
		}
	} );

	/* Files already saved: Replace / Delete (undo until the form is saved). */
	$$( '[data-sm-saved]' ).forEach( function ( list ) {
		var mode = list.getAttribute( 'data-sm-saved-mode' );
		var field = list.getAttribute( 'data-sm-saved-field' );
		list.classList.add( 'is-enhanced' );
		$$( '.sm-saved__item', list ).forEach( function ( li ) {
			var cb = $( 'input[type="checkbox"]', li );
			var actions = $( '[data-sm-saved-actions]', li );
			var state = $( '[data-sm-saved-state]', li );
			var initialState = state ? state.textContent : '';
			var del = $( '[data-sm-saved-delete]', li );
			var rep = $( '[data-sm-saved-replace]', li );
			if ( actions ) { actions.hidden = false; }
			function set( deleted, text ) {
				cb.checked = 'keep' === mode ? ! deleted : deleted;
				li.classList.toggle( 'is-deleted', deleted );
				if ( state ) { state.textContent = deleted ? text : initialState; }
				if ( del ) { $( 'span', del ).textContent = deleted ? cfg.i18n.undo : cfg.i18n.delete; }
			}
			if ( del ) { del.addEventListener( 'click', function () { set( ! li.classList.contains( 'is-deleted' ), cfg.i18n.toDelete ); } ); }
			if ( rep ) {
				rep.addEventListener( 'click', function () {
					var input = li.closest( 'form' ) && li.closest( 'form' ).querySelector( 'input[type="file"][name="' + field + '"]' );
					if ( ! input ) { return; }
					set( true, cfg.i18n.toReplace );
					input.click();
				} );
			}
		} );
	} );

	/* ---- Photo viewer (data-sm-lightbox="group"): click a photo to see it large. */
	( function () {
		var links = $$( 'a[data-sm-lightbox]' );
		if ( ! links.length ) { return; }
		var dlg = document.createElement( 'dialog' );
		dlg.className = 'sm-lightbox';
		dlg.innerHTML = '<div class="sm-lightbox__bar"><p class="sm-lightbox__cap"></p><span class="sm-lightbox__pos"></span><a class="sm-lightbox__orig" target="_blank" rel="noopener"></a><button type="button" class="sm-lightbox__close">×</button></div>' +
			'<div class="sm-lightbox__stage"><button type="button" class="sm-lightbox__nav sm-lightbox__nav--prev">‹</button><img alt=""><button type="button" class="sm-lightbox__nav sm-lightbox__nav--next">›</button></div>';
		document.body.appendChild( dlg );
		var img = $( 'img', dlg ), cap = $( '.sm-lightbox__cap', dlg ), pos = $( '.sm-lightbox__pos', dlg ), orig = $( '.sm-lightbox__orig', dlg );
		var prev = $( '.sm-lightbox__nav--prev', dlg ), next = $( '.sm-lightbox__nav--next', dlg ), close = $( '.sm-lightbox__close', dlg );
		close.setAttribute( 'aria-label', cfg.i18n.close || 'Close' );
		prev.setAttribute( 'aria-label', cfg.i18n.prev || 'Previous' );
		next.setAttribute( 'aria-label', cfg.i18n.next || 'Next' );
		orig.textContent = ( cfg.i18n.original || 'Original size' ) + ' ↗';
		var group = [], idx = 0, opener = null;
		function show( i ) {
			idx = ( i + group.length ) % group.length;
			var a = group[ idx ];
			img.src = a.href;
			img.alt = a.getAttribute( 'data-sm-caption' ) || '';
			cap.textContent = a.getAttribute( 'data-sm-caption' ) || '';
			pos.textContent = group.length > 1 ? ( idx + 1 ) + ' / ' + group.length : '';
			orig.href = a.href;
			prev.hidden = next.hidden = group.length < 2;
		}
		links.forEach( function ( a ) {
			a.addEventListener( 'click', function ( e ) {
				if ( typeof dlg.showModal !== 'function' || e.ctrlKey || e.metaKey ) { return; }
				e.preventDefault();
				opener = a;
				group = links.filter( function ( l ) { return l.getAttribute( 'data-sm-lightbox' ) === a.getAttribute( 'data-sm-lightbox' ); } );
				show( group.indexOf( a ) );
				dlg.showModal();
				close.focus();
			} );
		} );
		var rtl = document.documentElement.dir === 'rtl';
		prev.addEventListener( 'click', function () { show( idx - 1 ); } );
		next.addEventListener( 'click', function () { show( idx + 1 ); } );
		close.addEventListener( 'click', function () { dlg.close(); } );
		dlg.addEventListener( 'close', function () { if ( opener ) { opener.focus(); } } );
		dlg.addEventListener( 'click', function ( e ) { if ( e.target === dlg || e.target.classList.contains( 'sm-lightbox__stage' ) ) { dlg.close(); } } );
		dlg.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) { e.preventDefault(); dlg.close(); return; }
			if ( 'ArrowLeft' === e.key ) { show( idx + ( rtl ? 1 : -1 ) ); }
			if ( 'ArrowRight' === e.key ) { show( idx + ( rtl ? -1 : 1 ) ); }
		} );
		var x0 = null;
		dlg.addEventListener( 'touchstart', function ( e ) { x0 = e.touches[0].clientX; }, { passive: true } );
		dlg.addEventListener( 'touchend', function ( e ) {
			if ( null === x0 ) { return; }
			var dx = e.changedTouches[0].clientX - x0;
			if ( Math.abs( dx ) > 50 ) { show( idx + ( ( dx < 0 ) !== rtl ? 1 : -1 ) ); }
			x0 = null;
		} );
	} )();

	/* ---- Demo forms: no submission until the plugins handle them ---------- */
	$$( '[data-sm-demo-form]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			toast( form.getAttribute( 'data-sm-demo-message' ) || '✓' );
		} );
	} );
	/* Confirm destructive buttons (data-sm-confirm="question"): centred dialog of SM Core (0.43.0);
	   the browser's window only when SM Core is not there. */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest && e.target.closest( '[data-sm-confirm]' );
		if ( btn && ! window.smDialog && ! window.confirm( btn.getAttribute( 'data-sm-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	/* Long requests (AI assistant): disable the button and say it is working (data-sm-busy="label"). */
	document.querySelectorAll( 'form[data-sm-busy]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function () {
			var btn = form.querySelector( 'button[type="submit"]' );
			form.setAttribute( 'aria-busy', 'true' );
			if ( btn ) {
				btn.disabled = true;
				btn.classList.add( 'is-busy' );
				var label = btn.querySelector( '[data-sm-busy-label]' ) || btn;
				label.textContent = form.getAttribute( 'data-sm-busy' );
			}
		} );
	} );

	/*
	 * Waiting for the AI (0.51.0): forms [data-sm-ai-wait="title"] cover their tool (or
	 * [data-sm-ai-scope] selector) with a common screen: animated mark, title, sub-title,
	 * file name and seconds; the buttons are blocked (one credit).
	 * 0.56.0: one circle (mauve ring that turns, ✦ that grows and shrinks), no bar; in
	 * a low zone (search bar, button of a form) the circle and the text sit side by side
	 * inside it (.is-compact), so nothing spills over the page.
	 */
	window.smAiWait = function ( scope, title, sub, slow, file ) {
		if ( ! scope ) { return function () {}; }
		var box = document.createElement( 'div' );
		box.className = 'sm-aiwait';
		box.setAttribute( 'role', 'status' );
		box.setAttribute( 'aria-live', 'polite' );
		box.innerHTML = '<div class="sm-aiwait__in"><span class="sm-aiwait__orb" aria-hidden="true"><span>✦</span></span><span class="sm-aiwait__txt"><span class="sm-aiwait__t"></span><span class="sm-aiwait__s"></span><span class="sm-aiwait__c"></span></span></div>';
		if ( scope.getBoundingClientRect().height < 200 ) { box.classList.add( 'is-compact' ); }
		box.querySelector( '.sm-aiwait__t' ).textContent = title;
		box.querySelector( '.sm-aiwait__s' ).textContent = sub || '';
		if ( 'static' === getComputedStyle( scope ).position ) { scope.style.position = 'relative'; }
		scope.classList.add( 'is-ai-waiting' );
		scope.appendChild( box );
		var t0 = Date.now(), c = box.querySelector( '.sm-aiwait__c' ), s = box.querySelector( '.sm-aiwait__s' );
		var tick = function () {
			var n = Math.round( ( Date.now() - t0 ) / 1000 );
			c.textContent = ( file ? '« ' + file + ' » · ' : '' ) + n + ' s';
			if ( n >= 60 && slow ) { s.textContent = slow; }
		};
		tick();
		var timer = setInterval( tick, 1000 );
		return function () { clearInterval( timer ); box.remove(); scope.classList.remove( 'is-ai-waiting' ); };
	};
	document.querySelectorAll( 'form[data-sm-ai-wait]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( ev ) {
			if ( form.getAttribute( 'aria-busy' ) === 'true' ) { ev.preventDefault(); return; } // Never twice.
			form.setAttribute( 'aria-busy', 'true' );
			var sel = form.getAttribute( 'data-sm-ai-scope' );
			var scope = ( sel && document.querySelector( sel ) ) || form.closest( '.sm-panel, section' ) || form;
			var file = '';
			form.querySelectorAll( 'input[type="file"]' ).forEach( function ( f ) { if ( f.files && f.files[0] ) { file = f.files[0].name; } } );
			if ( form.id ) {
				document.querySelectorAll( 'input[type="file"][form="' + form.id + '"]' ).forEach( function ( f ) { if ( f.files && f.files[0] ) { file = f.files[0].name; } } );
				document.querySelectorAll( 'button[form="' + form.id + '"]' ).forEach( function ( b ) { b.disabled = true; } );
			}
			form.querySelectorAll( 'button[type="submit"]' ).forEach( function ( b ) { b.disabled = true; } );
			window.smAiWait( scope, form.getAttribute( 'data-sm-ai-wait' ), form.getAttribute( 'data-sm-ai-sub' ), form.getAttribute( 'data-sm-ai-slow' ), file );
		} );
	} );
	// Back from the history (bfcache): no waiting screen left.
	window.addEventListener( 'pageshow', function ( e ) {
		if ( e.persisted ) {
			document.querySelectorAll( '.sm-aiwait' ).forEach( function ( b ) { b.remove(); } );
			document.querySelectorAll( 'form[data-sm-ai-wait]' ).forEach( function ( f ) { f.removeAttribute( 'aria-busy' ); f.querySelectorAll( 'button' ).forEach( function ( b ) { b.disabled = false; } ); } );
		}
	} );

	/* Simple tabs (pricing page): buttons [data-sm-tab] show the panel #plans-{key}. */
	document.querySelectorAll( '[role="tablist"]' ).forEach( function ( list ) {
		var tabs = list.querySelectorAll( '[data-sm-tab]' );
		if ( ! tabs.length ) {
			return;
		}
		function show( tab ) {
			tabs.forEach( function ( t ) {
				var on = t === tab;
				t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				t.tabIndex = on ? 0 : -1;
				var panel = document.getElementById( t.getAttribute( 'aria-controls' ) );
				if ( panel ) {
					panel.hidden = ! on;
				}
			} );
		}
		tabs.forEach( function ( t, i ) {
			t.tabIndex = 'true' === t.getAttribute( 'aria-selected' ) ? 0 : -1;
			t.addEventListener( 'click', function () {
				show( t );
			} );
			t.addEventListener( 'keydown', function ( e ) {
				var rtl = 'rtl' === document.documentElement.dir;
				var next = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[ e.key ];
				if ( next ) {
					var n = tabs[ ( i + next + tabs.length ) % tabs.length ];
					n.focus();
					show( n );
					e.preventDefault();
				}
			} );
		} );
	} );

	/*
	 * ---- Cover photo (0.69.0) ----------------------------------------------
	 * Preview of the cover in « My company »: chosen photo, part to keep, removal.
	 */
	document.querySelectorAll( '[data-sm-cover]' ).forEach( function ( box ) {
		var preview = box.querySelector( '[data-sm-cover-preview]' );
		var input   = box.querySelector( '[data-sm-cover-input]' );
		var remove  = box.querySelector( '[data-sm-cover-remove]' );
		var shown   = preview ? preview.style.getPropertyValue( '--smc-cover' ) : '';
		var pos     = { top: 'center top', center: 'center', bottom: 'center bottom' };
		if ( ! preview ) {
			return;
		}
		box.querySelectorAll( '[data-sm-cover-pos]' ).forEach( function ( r ) {
			r.addEventListener( 'change', function () {
				preview.style.setProperty( '--smc-cover-pos', pos[ r.value ] || 'center' );
			} );
		} );
		if ( input ) {
			input.addEventListener( 'change', function () {
				var f = input.files && input.files[ 0 ];
				if ( ! f || ! window.FileReader ) {
					return;
				}
				var reader = new FileReader();
				reader.onload = function () {
					shown = 'url("' + reader.result + '")';
					preview.style.setProperty( '--smc-cover', shown );
					if ( remove ) {
						remove.checked = false;
					}
				};
				reader.readAsDataURL( f );
			} );
		}
		if ( remove ) {
			remove.addEventListener( 'change', function () {
				preview.style.setProperty( '--smc-cover', remove.checked ? 'url("' + box.getAttribute( 'data-default' ) + '")' : shown );
			} );
		}
	} );

}() );
