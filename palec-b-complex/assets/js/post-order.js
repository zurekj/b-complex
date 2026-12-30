/**
 * Drag and drop order in the list of posts.
 */
jQuery( function ( $ ) {
	var list = $( '#the-list' );
	var data = window.palecPostOrder;

	if ( list.children( 'tr[id^="post-"]' ).length < 2 ) {
		return;
	}

	list.addClass( 'palec-sortable' ).sortable( {
		items: '> tr[id^="post-"]',
		axis: 'y',
		distance: 5,
		cancel: 'a,button,input,select,textarea,label,.inline-edit-row',
		placeholder: 'palec-placeholder',
		// Keep the column widths of the dragged row.
		helper: function ( event, row ) {
			row.children().each( function () {
				$( this ).width( $( this ).width() );
			} );
			return row;
		},
		update: function () {
			var ids = list.children( 'tr[id^="post-"]' ).map( function () {
				return this.id.replace( 'post-', '' );
			} ).get();
			list.sortable( 'disable' ).css( 'opacity', 0.6 );
			$.post( window.ajaxurl, { action: 'palec_post_order', _ajax_nonce: data.nonce, type: data.type, ids: ids } )
				.fail( function () {
					window.alert( data.error );
				} )
				.always( function () {
					list.sortable( 'enable' ).css( 'opacity', '' );
				} );
		}
	} );
} );
