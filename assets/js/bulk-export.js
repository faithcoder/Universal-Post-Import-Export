( function ( $, window, document ) {
	'use strict';

	let applyTarget = 'action';

	function getSelectedAction() {
		return $( 'select[name="' + applyTarget + '"]' ).val();
	}

	function getSelectedPostIds() {
		return $( '#posts-filter input[name="post[]"]:checked' ).map( function () {
			return $( this ).val();
		} ).get();
	}

	function getDownloadFrame() {
		let $frame = $( '#upe-bulk-export-frame' );

		if ( ! $frame.length ) {
			$frame = $( '<iframe />', {
				id: 'upe-bulk-export-frame',
				name: 'upe-bulk-export-frame',
			} ).css( 'display', 'none' ).appendTo( 'body' );
		}

		return $frame;
	}

	function submitBulkExport( postIds ) {
		const $form = $( '<form />', {
			method: 'post',
			action: upeBulkExport.url,
			target: 'upe-bulk-export-frame',
		} ).css( 'display', 'none' );

		$form.append( $( '<input />', { type: 'hidden', name: 'action', value: upeBulkExport.action } ) );
		$form.append( $( '<input />', { type: 'hidden', name: 'upe_export_nonce', value: upeBulkExport.nonce } ) );
		$form.append( $( '<input />', { type: 'hidden', name: 'format', value: upeBulkExport.format } ) );

		postIds.forEach( function ( postId ) {
			$form.append( $( '<input />', { type: 'hidden', name: 'post_ids[]', value: postId } ) );
		} );

		$( 'body' ).append( $form );
		getDownloadFrame();
		$form.trigger( 'submit' );
		window.setTimeout( function () {
			$form.remove();
		}, 1000 );
	}

	$( document ).on( 'submit', '#posts-filter', function ( event ) {
		if ( ! window.upeBulkExport || upeBulkExport.bulkAction !== getSelectedAction() ) {
			return;
		}

		const postIds = getSelectedPostIds();

		if ( ! postIds.length ) {
			return;
		}

		event.preventDefault();
		submitBulkExport( postIds );
	} );

	$( document ).on( 'click', '#doaction, #doaction2', function () {
		applyTarget = 'doaction2' === this.id ? 'action2' : 'action';
	} );
}( jQuery, window, document ) );
