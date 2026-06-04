( function ( $, window, document ) {
	'use strict';

	const state = {
		page: 1,
		exportJobId: '',
		importJobId: '',
	};

	function toast( message ) {
		const $toast = $( '#upe-toast' );

		$toast.text( message ).prop( 'hidden', false ).addClass( 'is-visible' );

		window.clearTimeout( $toast.data( 'timer' ) );

		$toast.data(
			'timer',
			window.setTimeout( function () {
				$toast.removeClass( 'is-visible' );
				window.setTimeout( function () {
					$toast.prop( 'hidden', true );
				}, 200 );
			}, 1800 )
		);
	}

	function request( action, data, options ) {
		const settings = $.extend(
			{
				url: upeAdmin.ajaxUrl,
				method: 'POST',
				data: $.extend(
					{
						action: action,
						nonce: upeAdmin.nonce,
					},
					data || {}
				),
			},
			options || {}
		);

		return $.ajax( settings );
	}

	function currentFilters() {
		return {
			post_type: $( '#upe-post-type' ).val(),
			category: $( '#upe-category' ).val(),
			tag: $( '#upe-tag' ).val(),
			author: $( '#upe-author' ).val(),
			status: $( '#upe-status' ).val(),
			date_from: $( '#upe-date-from' ).val(),
			date_to: $( '#upe-date-to' ).val(),
			custom_taxonomy: $( '#upe-custom-taxonomy' ).val(),
			custom_tax_value: $( '#upe-custom-tax-value' ).val(),
			search: $( '#upe-search' ).val(),
			paged: state.page,
		};
	}

	function updateTaxonomySelect() {
		const postType = $( '#upe-post-type' ).val();
		const taxonomies = upeAdmin.taxonomyMap[ postType ] || [];
		const $select = $( '#upe-custom-taxonomy' );

		$select.empty().append( $( '<option />', { value: '', text: 'None' } ) );

		taxonomies.forEach( function ( taxonomy ) {
			$select.append( $( '<option />', { value: taxonomy.name, text: taxonomy.label } ) );
		} );
	}

	function refreshListing() {
		request( 'upe_list_posts', currentFilters() ).done( function ( response ) {
			if ( response.success ) {
				$( '#upe-export-table' ).html( response.data.html );
			}
		} ).fail( function () {
			toast( upeAdmin.strings.requestFailed );
		} );
	}

	function selectedIds() {
		return $( '.upe-row-select:checked' ).map( function () {
			return $( this ).val();
		} ).get();
	}

	function setProgress( type, percent, text ) {
		$( '.upe-' + type + '-progress' ).prop( 'hidden', false );
		$( '#upe-' + type + '-progress-bar' ).css( 'width', percent + '%' );
		$( '#upe-' + type + '-progress-text' ).text( text );
	}

	function processExport() {
		request( 'upe_process_export', { job_id: state.exportJobId } ).done( function ( response ) {
			if ( ! response.success ) {
				toast( upeAdmin.strings.requestFailed );
				return;
			}

			const data = response.data;
			setProgress( 'export', data.percentage, data.processed + ' / ' + data.total );

			if ( data.processing ) {
				window.setTimeout( processExport, 180 );
				return;
			}

			const downloadUrl = data.download_action_url || data.download_url;

			$( '#upe-export-result' ).html(
				'<a class="button button-primary" href="' + downloadUrl + '">' + data.download_name + '</a>' +
				( data.file_size ? '<span class="upe-inline-meta">' + data.file_size + '</span>' : '' )
			);

			if ( downloadUrl ) {
				window.location.href = downloadUrl;
			}

			toast( upeAdmin.strings.exportDone );
		} ).fail( function () {
			toast( upeAdmin.strings.requestFailed );
		} );
	}

	function startExport( payload ) {
		request( 'upe_start_export', payload ).done( function ( response ) {
			if ( ! response.success ) {
				toast( upeAdmin.strings.requestFailed );
				return;
			}

			state.exportJobId = response.data.job_id;
			setProgress( 'export', 0, '0 / ' + response.data.total );
			processExport();
		} ).fail( function () {
			toast( upeAdmin.strings.requestFailed );
		} );
	}

	function startImportUpload() {
		const fileInput = $( '#upe-import-file' )[0];

		if ( ! fileInput.files.length ) {
			return;
		}

		const formData = new window.FormData();
		formData.append( 'action', 'upe_start_import_upload' );
		formData.append( 'nonce', upeAdmin.nonce );
		formData.append( 'file', fileInput.files[0] );
		formData.append( 'dry_run', $( '#upe-dry-run' ).is( ':checked' ) ? 1 : 0 );
		formData.append( 'update_existing', $( '#upe-update-existing' ).is( ':checked' ) ? 1 : 0 );
		formData.append( 'skip_duplicates', $( '#upe-skip-duplicates' ).is( ':checked' ) ? 1 : 0 );
		formData.append( 'create_new', $( '#upe-create-new' ).is( ':checked' ) ? 1 : 0 );

		request( 'upe_start_import_upload', {}, {
			data: formData,
			contentType: false,
			processData: false,
		} ).done( handleImportPreview ).fail( function () {
			toast( upeAdmin.strings.requestFailed );
		} );
	}

	function startImportUrl() {
		request( 'upe_start_import_url', {
			remote_url: $( '#upe-remote-url' ).val(),
			dry_run: $( '#upe-dry-run' ).is( ':checked' ) ? 1 : 0,
			update_existing: $( '#upe-update-existing' ).is( ':checked' ) ? 1 : 0,
			skip_duplicates: $( '#upe-skip-duplicates' ).is( ':checked' ) ? 1 : 0,
			create_new: $( '#upe-create-new' ).is( ':checked' ) ? 1 : 0,
		} ).done( handleImportPreview ).fail( function () {
			toast( upeAdmin.strings.requestFailed );
		} );
	}

	function handleImportPreview( response ) {
		if ( ! response.success ) {
			toast( upeAdmin.strings.requestFailed );
			return;
		}

		state.importJobId = response.data.job_id;
		$( '#upe-import-preview' ).html( response.data.preview_html );
		$( '#upe-import-detected' ).text( response.data.detected ? 'Detected: ' + response.data.detected : 'Preview loaded. Review the detected rows below.' );
		$( '#upe-start-import' ).prop( 'disabled', false );
		$( '#upe-retry-failed' ).prop( 'hidden', true );
		toast( upeAdmin.strings.importReady );
	}

	function processImport() {
		request( 'upe_process_import', {
			job_id: state.importJobId,
			dry_run: $( '#upe-dry-run' ).is( ':checked' ) ? 1 : 0,
			update_existing: $( '#upe-update-existing' ).is( ':checked' ) ? 1 : 0,
			skip_duplicates: $( '#upe-skip-duplicates' ).is( ':checked' ) ? 1 : 0,
			create_new: $( '#upe-create-new' ).is( ':checked' ) ? 1 : 0,
		} ).done( function ( response ) {
			if ( ! response.success ) {
				toast( upeAdmin.strings.requestFailed );
				return;
			}

			const data = response.data;
			setProgress( 'import', data.percentage, data.processed + ' / ' + data.total );

			if ( data.processing ) {
				window.setTimeout( processImport, 220 );
				return;
			}

			$( '#upe-import-preview' ).append(
				'<div class="notice notice-success inline"><p>Created: ' + data.created + ' | Updated: ' + data.updated + ' | Skipped: ' + data.skipped + ' | Failed: ' + data.failed + '</p></div>'
			);

			$( '#upe-retry-failed' ).prop( 'hidden', ! data.failed );
			toast( upeAdmin.strings.importDone );
		} ).fail( function () {
			toast( upeAdmin.strings.requestFailed );
		} );
	}

	function savePreset() {
		request( 'upe_save_preset', $.extend( currentFilters(), {
			name: $( '#upe-preset-name' ).val(),
			format: $( '#upe-export-format' ).val(),
			schedule: $( '#upe-export-schedule' ).val(),
			migration_mode: $( '#upe-migration-mode' ).is( ':checked' ) ? 1 : 0,
		} ) ).done( function ( response ) {
			if ( response.success ) {
				$( '#upe-preset-list' ).html( response.data.html );
				toast( 'Preset saved.' );
			}
		} ).fail( function () {
			toast( upeAdmin.strings.requestFailed );
		} );
	}

	function retryFailedImport() {
		request( 'upe_retry_failed_import', { job_id: state.importJobId } ).done( handleImportPreview ).fail( function () {
			toast( upeAdmin.strings.requestFailed );
		} );
	}

	$( document ).on( 'click', '.upe-tabs .nav-tab', function ( event ) {
		event.preventDefault();

		const target = $( this ).attr( 'href' );

		$( '.upe-tabs .nav-tab' ).removeClass( 'nav-tab-active' );
		$( this ).addClass( 'nav-tab-active' );
		$( '.upe-tab-panel' ).removeClass( 'is-active' );
		$( target ).addClass( 'is-active' );
	} );

	$( document ).on( 'change', '#upe-post-type', function () {
		state.page = 1;
		updateTaxonomySelect();
		refreshListing();
	} );

	$( document ).on( 'input change', '#upe-category, #upe-tag, #upe-author, #upe-status, #upe-date-from, #upe-date-to, #upe-custom-taxonomy, #upe-custom-tax-value', function () {
		state.page = 1;
		refreshListing();
	} );

	$( document ).on( 'input', '#upe-search', function () {
		window.clearTimeout( $( this ).data( 'timer' ) );
		$( this ).data( 'timer', window.setTimeout( function () {
			state.page = 1;
			refreshListing();
		}, 180 ) );
	} );

	$( document ).on( 'click', '.upe-page-button', function () {
		const direction = $( this ).data( 'direction' );
		const $pagination = $( '.upe-pagination' );
		const maxPages = parseInt( $pagination.attr( 'data-max-pages' ), 10 ) || 1;
		state.page = direction === 'next' ? Math.min( maxPages, state.page + 1 ) : Math.max( 1, state.page - 1 );
		refreshListing();
	} );

	$( document ).on( 'change', '#upe-select-all-page', function () {
		$( '.upe-row-select' ).prop( 'checked', $( this ).is( ':checked' ) );
	} );

	$( document ).on( 'click', '#upe-start-export', function () {
		const scopeAll = $( '#upe-scope-all' ).is( ':checked' );
		const ids = selectedIds();

		if ( ! scopeAll && ! ids.length ) {
			toast( upeAdmin.strings.selectRows );
			return;
		}

		startExport( $.extend( currentFilters(), {
			scope: scopeAll ? 'all' : 'selected',
			selected_ids: ids,
			format: $( '#upe-export-format' ).val(),
			migration_mode: $( '#upe-migration-mode' ).is( ':checked' ) ? 1 : 0,
		} ) );
	} );

	$( document ).on( 'click', '.upe-quick-export', function () {
		startExport( $.extend( currentFilters(), {
			scope: 'single',
			selected_ids: [ $( this ).data( 'post-id' ) ],
			format: $( '#upe-export-format' ).val(),
			migration_mode: $( '#upe-migration-mode' ).is( ':checked' ) ? 1 : 0,
		} ) );
	} );

	$( document ).on( 'click', '#upe-save-preset', savePreset );
	$( document ).on( 'click', '.upe-delete-preset', function () {
		if ( ! window.confirm( upeAdmin.strings.deletePreset ) ) {
			return;
		}

		request( 'upe_delete_preset', { preset_id: $( this ).data( 'preset-id' ) } ).done( function ( response ) {
			if ( response.success ) {
				$( '#upe-preset-list' ).html( response.data.html );
			}
		} );
	} );

	$( document ).on( 'change', '#upe-import-file', startImportUpload );
	$( document ).on( 'click', '#upe-preview-remote', startImportUrl );
	$( document ).on( 'click', '#upe-start-import', processImport );
	$( document ).on( 'click', '#upe-retry-failed', retryFailedImport );

	$( document ).on( 'dragover', '#upe-dropzone', function ( event ) {
		event.preventDefault();
		$( this ).addClass( 'is-dragover' );
	} );

	$( document ).on( 'dragleave drop', '#upe-dropzone', function ( event ) {
		event.preventDefault();
		$( this ).removeClass( 'is-dragover' );
	} );

	$( document ).on( 'drop', '#upe-dropzone', function ( event ) {
		const files = event.originalEvent.dataTransfer.files;

		if ( files.length ) {
			$( '#upe-import-file' )[0].files = files;
			startImportUpload();
		}
	} );

	updateTaxonomySelect();
} )( jQuery, window, document );
