/**
 * Tabs and search on the B-Complex settings page. Without JavaScript all tabs stay visible.
 */
( function () {
	var nav = document.getElementById( 'palec-tabs' );
	var search = document.getElementById( 'palec-search' );
	if ( ! nav || ! search ) {
		return;
	}

	var KEY = 'palecTab';
	var tabs = Array.prototype.slice.call( nav.querySelectorAll( '[data-tab]' ) );
	var panels = Array.prototype.slice.call( document.querySelectorAll( '.palec-panel' ) );
	var save = document.querySelector( '.palec-save' );
	var status = document.getElementById( 'palec-search-status' );
	var current = 'security';

	function fold( text ) {
		return text.toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
	}

	function open( name ) {
		current = name;
		panels.forEach( function ( panel ) {
			panel.classList.toggle( 'is-open', panel.id === 'karta-' + name );
		} );
		tabs.forEach( function ( tab ) {
			var active = tab.dataset.tab === name;
			tab.classList.toggle( 'nav-tab-active', active );
			if ( active ) {
				tab.setAttribute( 'aria-current', 'page' );
			} else {
				tab.removeAttribute( 'aria-current' );
			}
		} );
		save.hidden = 'tools' === name;
		try {
			window.sessionStorage.setItem( KEY, name );
		} catch ( e ) {} // Storage can be blocked; the tabs work without it.
	}

	// The hash is either a tab or an element inside one, e.g. #palec-update.
	function openHash() {
		var target = window.location.hash.length > 1 && document.getElementById( window.location.hash.slice( 1 ) );
		var panel = target && target.closest( '.palec-panel' );
		if ( ! panel ) {
			return false;
		}
		clearSearch();
		open( panel.id.replace( 'karta-', '' ) );
		if ( target === panel ) {
			window.scrollTo( 0, 0 );
		} else {
			target.scrollIntoView();
		}
		return true;
	}

	function rows() {
		return document.querySelectorAll( '.palec-panel tr, .palec-panel .palec-tools-block' );
	}

	function clearSearch() {
		search.value = '';
		status.textContent = '';
		document.querySelectorAll( '.palec-panel [hidden]' ).forEach( function ( element ) {
			element.hidden = false;
		} );
	}

	function find() {
		var words = fold( search.value ).split( /\s+/ ).filter( Boolean );
		var count = 0;
		if ( ! words.length ) {
			clearSearch();
			open( current );
			return;
		}

		rows().forEach( function ( row ) {
			var text = fold( row.textContent );
			row.hidden = ! words.every( function ( word ) {
				return text.indexOf( word ) !== -1;
			} );
			count += row.hidden ? 0 : 1;
		} );

		// Hide headings and texts of sections without a match.
		panels.forEach( function ( panel ) {
			panel.classList.add( 'is-open' );
			var visible = false;
			Array.prototype.slice.call( panel.children ).reverse().forEach( function ( child ) {
				if ( child.matches( 'table, .palec-tools' ) ) {
					visible = !! child.querySelector( 'tr:not([hidden]), .palec-tools-block:not([hidden])' );
					child.hidden = ! visible;
				} else if ( child.matches( '.palec-admin-intro' ) ) {
					visible = false;
					child.hidden = true;
				} else {
					child.hidden = ! visible;
				}
			} );
		} );
		save.hidden = false;
		status.textContent = count ? 'Nalezeno: ' + count : 'Nic takového tu není.';
	}

	document.documentElement.classList.add( 'palec-js' );

	tabs.forEach( function ( tab ) {
		tab.addEventListener( 'click', function ( event ) {
			if ( event.ctrlKey || event.metaKey || event.shiftKey ) {
				return;
			}
			event.preventDefault();
			window.history.replaceState( null, '', '#karta-' + tab.dataset.tab );
			clearSearch();
			open( tab.dataset.tab );
		} );
	} );
	window.addEventListener( 'hashchange', openHash );
	search.addEventListener( 'input', find );

	// An invalid field on a closed tab would block saving without any message.
	document.getElementById( 'palec-form' ).addEventListener( 'invalid', function ( event ) {
		var panel = event.target.closest( '.palec-panel' );
		if ( panel && ! panel.classList.contains( 'is-open' ) ) {
			clearSearch();
			open( panel.id.replace( 'karta-', '' ) );
		}
	}, true );

	if ( ! openHash() ) {
		var stored = '';
		try {
			stored = window.sessionStorage.getItem( KEY );
		} catch ( e ) {}
		open( document.getElementById( 'karta-' + stored ) ? stored : current );
	}
}() );
