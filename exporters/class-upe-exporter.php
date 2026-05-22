<?php
/**
 * Export engine.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles export jobs and file generation.
 */
class UPE_Exporter {

	/**
	 * Constructor.
	 */
	public function __construct() {
	}

	/**
	 * Create an export job.
	 *
	 * @param array $args Export args.
	 * @return array
	 */
	public function create_export_job( $args ) {
		$filters       = UPE_Helpers::sanitize_filters( $args );
		$format        = isset( $args['format'] ) ? sanitize_key( $args['format'] ) : 'json';
		$scope         = isset( $args['scope'] ) ? sanitize_key( $args['scope'] ) : 'selected';
		$selected_ids  = ! empty( $args['selected_ids'] ) ? array_values( array_filter( array_map( 'absint', (array) $args['selected_ids'] ) ) ) : array();
		$batch_size    = isset( $args['batch_size'] ) ? max( 5, min( 100, absint( $args['batch_size'] ) ) ) : 15;
		$job_data      = UPE_Helpers::create_job_directory( 'export' );
		$resolved_ids  = $this->resolve_export_ids( $scope, $selected_ids, $filters );
		$manifest_file = trailingslashit( $job_data['job_dir'] ) . 'items.jsonl';

		$job = array(
			'job_id'         => $job_data['job_id'],
			'type'           => 'export',
			'job_dir'        => $job_data['job_dir'],
			'format'         => in_array( $format, array( 'json', 'csv', 'xml', 'zip' ), true ) ? $format : 'json',
			'filters'        => $filters,
			'scope'          => $scope,
			'selected_ids'   => $selected_ids,
			'ids'            => $resolved_ids,
			'total'          => count( $resolved_ids ),
			'processed'      => 0,
			'batch_size'     => $batch_size,
			'manifest_file'  => $manifest_file,
			'media_index'    => array(),
			'created_at'     => current_time( 'mysql' ),
			'status'         => 'queued',
			'download_path'  => '',
			'download_url'   => '',
			'migration_mode' => ! empty( $args['migration_mode'] ),
		);

		file_put_contents( $manifest_file, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		UPE_Helpers::save_job( 'export', $job['job_id'], $job );
		UPE_Logger::add( 'export', 'Export job created.', array( 'job_id' => $job['job_id'], 'total' => $job['total'] ) );

		return $job;
	}

	/**
	 * Process the next batch for an export job.
	 *
	 * @param string $job_id Job ID.
	 * @return array
	 */
	public function process_export_job( $job_id ) {
		$job = UPE_Helpers::get_job( 'export', $job_id );

		if ( ! is_array( $job ) ) {
			return array(
				'error' => __( 'Export job not found.', 'universal-post-import-export' ),
			);
		}

		if ( $job['processed'] >= $job['total'] ) {
			return $this->finalize_export_job( $job );
		}

		$job['status'] = 'processing';
		$batch_ids     = array_slice( $job['ids'], $job['processed'], $job['batch_size'] );
		$lines         = array();

		foreach ( $batch_ids as $post_id ) {
			$item = $this->get_post_export_data( $post_id );

			if ( empty( $item ) ) {
				continue;
			}

			$lines[] = wp_json_encode( $item );
		}

		if ( ! empty( $lines ) ) {
			file_put_contents( $job['manifest_file'], implode( PHP_EOL, $lines ) . PHP_EOL, FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$job['processed'] += count( $batch_ids );

		UPE_Helpers::save_job( 'export', $job['job_id'], $job );

		if ( $job['processed'] >= $job['total'] ) {
			return $this->finalize_export_job( $job );
		}

		return array(
			'job_id'      => $job['job_id'],
			'processing'  => true,
			'status'      => $job['status'],
			'processed'   => $job['processed'],
			'total'       => $job['total'],
			'percentage'  => $this->get_progress_percentage( $job['processed'], $job['total'] ),
			'download_url'=> '',
		);
	}

	/**
	 * Get job status payload.
	 *
	 * @param string $job_id Job ID.
	 * @return array
	 */
	public function get_job_status( $job_id ) {
		$job = UPE_Helpers::get_job( 'export', $job_id );

		return is_array( $job ) ? $job : array();
	}

	/**
	 * Build export data for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public function get_post_export_data( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return array();
		}

		$featured_image_id = get_post_thumbnail_id( $post_id );
		$gallery_ids       = UPE_Helpers::get_gallery_attachment_ids( $post_id );
		$attachments       = get_attached_media( '', $post_id );
		$attachment_items  = array();

		foreach ( $attachments as $attachment ) {
			$payload = UPE_Helpers::get_attachment_payload( $attachment->ID );

			if ( $payload ) {
				$attachment_items[] = $payload;
			}
		}

		$gallery_items = array();

		foreach ( $gallery_ids as $gallery_id ) {
			$payload = UPE_Helpers::get_attachment_payload( $gallery_id );

			if ( $payload ) {
				$gallery_items[] = $payload;
			}
		}

		return array(
			'source' => array(
				'site_url'     => home_url(),
				'blog_name'    => get_bloginfo( 'name' ),
				'exported_at'  => current_time( 'mysql' ),
				'plugin_ver'   => UPE_VERSION,
			),
			'post' => array(
				'id'            => (int) $post->ID,
				'post_type'     => $post->post_type,
				'post_status'   => $post->post_status,
				'post_author'   => (int) $post->post_author,
				'post_title'    => $post->post_title,
				'post_name'     => $post->post_name,
				'post_excerpt'  => $post->post_excerpt,
				'post_content'  => $post->post_content,
				'post_parent'   => (int) $post->post_parent,
				'menu_order'    => (int) $post->menu_order,
				'comment_status'=> $post->comment_status,
				'ping_status'   => $post->ping_status,
				'date'          => $post->post_date,
				'date_gmt'      => $post->post_date_gmt,
				'modified'      => $post->post_modified,
				'modified_gmt'  => $post->post_modified_gmt,
				'guid'          => $post->guid,
			),
			'taxonomies' => UPE_Helpers::get_taxonomy_payload( $post_id ),
			'meta'       => UPE_Helpers::get_serializable_post_meta( $post_id ),
			'featured_image' => $featured_image_id ? UPE_Helpers::get_attachment_payload( $featured_image_id ) : null,
			'gallery_images' => $gallery_items,
			'attachments'    => $attachment_items,
			'relationships'  => array(
				'children' => get_posts(
					array(
						'post_type'      => 'any',
						'post_parent'    => $post_id,
						'posts_per_page' => -1,
						'fields'         => 'ids',
					)
				),
			),
		);
	}

	/**
	 * Render content rows for AJAX listing.
	 *
	 * @param array $filters Query filters.
	 * @return array
	 */
	public function get_listing_data( $filters ) {
		$query = new WP_Query( UPE_Helpers::build_query_args( $filters ) );
		$rows  = array();

		foreach ( $query->posts as $post ) {
			$rows[] = array(
				'id'         => $post->ID,
				'title'      => $post->post_title ? $post->post_title : __( '(no title)', 'universal-post-import-export' ),
				'status'     => $post->post_status,
				'date'       => get_the_date( '', $post ),
				'author'     => get_the_author_meta( 'display_name', (int) $post->post_author ),
				'post_type'  => $post->post_type,
				'edit_link'  => get_edit_post_link( $post->ID, '' ),
			);
		}

		return array(
			'rows'         => $rows,
			'found_posts'  => (int) $query->found_posts,
			'max_pages'    => (int) $query->max_num_pages,
			'current_page' => (int) $filters['paged'],
		);
	}

	/**
	 * Finalize export file generation.
	 *
	 * @param array $job Export job.
	 * @return array
	 */
	private function finalize_export_job( $job ) {
		$paths     = UPE_Helpers::get_upload_paths();
		$timestamp = gmdate( 'Ymd-His' );
		$base_name = 'upe-export-' . sanitize_key( $job['filters']['post_type'] ) . '-' . $timestamp;
		$items     = $this->read_items_from_manifest( $job['manifest_file'] );

		switch ( $job['format'] ) {
			case 'csv':
				$file_path = trailingslashit( $paths['exports_dir'] ) . $base_name . '.csv';
				$this->write_csv_file( $items, $file_path );
				break;

			case 'xml':
				$file_path = trailingslashit( $paths['exports_dir'] ) . $base_name . '.xml';
				$this->write_xml_file( $items, $file_path );
				break;

			case 'zip':
				if ( class_exists( 'ZipArchive' ) ) {
					$file_path = trailingslashit( $paths['exports_dir'] ) . $base_name . '.zip';
					$this->write_zip_file( $items, $file_path );
				} else {
					$file_path = trailingslashit( $paths['exports_dir'] ) . $base_name . '.json';
					$this->write_json_file( $items, $file_path );
				}
				break;

			case 'json':
			default:
				$file_path = trailingslashit( $paths['exports_dir'] ) . $base_name . '.json';
				$this->write_json_file( $items, $file_path );
				break;
		}

		$job['status']        = 'completed';
		$job['processed']     = $job['total'];
		$job['download_path'] = $file_path;
		$job['download_url']  = trailingslashit( $paths['exports_url'] ) . wp_basename( $file_path );

		UPE_Helpers::save_job( 'export', $job['job_id'], $job );
		UPE_Logger::add( 'export', 'Export completed.', array( 'job_id' => $job['job_id'], 'file' => $job['download_path'] ) );

		return array(
			'job_id'       => $job['job_id'],
			'processing'   => false,
			'status'       => $job['status'],
			'processed'    => $job['processed'],
			'total'        => $job['total'],
			'percentage'   => 100,
			'download_url' => $job['download_url'],
			'download_action_url' => class_exists( 'UPE_Post_Export_Admin' ) ? UPE_Post_Export_Admin::get_job_download_url( $job['job_id'] ) : $job['download_url'],
			'download_name'=> wp_basename( $file_path ),
			'file_size'    => file_exists( $file_path ) ? UPE_Helpers::format_bytes( filesize( $file_path ) ) : '',
		);
	}

	/**
	 * Resolve export IDs for the chosen scope.
	 *
	 * @param string $scope Export scope.
	 * @param array  $selected_ids Selected IDs.
	 * @param array  $filters Sanitized filters.
	 * @return array
	 */
	private function resolve_export_ids( $scope, $selected_ids, $filters ) {
		if ( 'single' === $scope && ! empty( $selected_ids[0] ) ) {
			return array( absint( $selected_ids[0] ) );
		}

		if ( 'selected' === $scope && ! empty( $selected_ids ) ) {
			return $selected_ids;
		}

		$query_args                 = UPE_Helpers::build_query_args( $filters, true );
		$query_args['posts_per_page'] = -1;
		$query_args['paged']          = 1;

		return get_posts( $query_args );
	}

	/**
	 * Read items from the manifest file.
	 *
	 * @param string $manifest_file Manifest path.
	 * @return array
	 */
	private function read_items_from_manifest( $manifest_file ) {
		if ( ! file_exists( $manifest_file ) ) {
			return array();
		}

		$lines = file( $manifest_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file
		$items = array();

		foreach ( $lines as $line ) {
			$item = json_decode( $line, true );

			if ( is_array( $item ) ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Write a JSON export.
	 *
	 * @param array  $items Export items.
	 * @param string $file_path Destination path.
	 * @return void
	 */
	private function write_json_file( $items, $file_path ) {
		$payload = array(
			'plugin'      => 'Universal Post Import Export',
			'version'     => UPE_VERSION,
			'site_url'    => home_url(),
			'exported_at' => current_time( 'mysql' ),
			'items'       => $items,
		);

		file_put_contents( $file_path, wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Write a CSV export.
	 *
	 * @param array  $items Export items.
	 * @param string $file_path Destination path.
	 * @return void
	 */
	private function write_csv_file( $items, $file_path ) {
		$handle = fopen( $file_path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( ! $handle ) {
			return;
		}

		fputcsv( $handle, array( 'id', 'post_type', 'title', 'slug', 'status', 'author', 'date', 'excerpt', 'content', 'meta', 'taxonomies', 'featured_image', 'gallery_images', 'attachments' ) );

		foreach ( $items as $item ) {
			$post = $item['post'];

			fputcsv(
				$handle,
				array(
					$post['id'],
					$post['post_type'],
					$post['post_title'],
					$post['post_name'],
					$post['post_status'],
					$post['post_author'],
					$post['date'],
					$post['post_excerpt'],
					wp_strip_all_tags( $post['post_content'] ),
					wp_json_encode( $item['meta'] ),
					wp_json_encode( $item['taxonomies'] ),
					wp_json_encode( $item['featured_image'] ),
					wp_json_encode( $item['gallery_images'] ),
					wp_json_encode( $item['attachments'] ),
				)
			);
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Write an XML export.
	 *
	 * @param array  $items Export items.
	 * @param string $file_path Destination path.
	 * @return void
	 */
	private function write_xml_file( $items, $file_path ) {
		$dom                     = new DOMDocument( '1.0', 'UTF-8' );
		$dom->formatOutput       = true;
		$root                    = $dom->createElement( 'upe_export' );
		$root->setAttribute( 'version', UPE_VERSION );
		$root->setAttribute( 'site_url', home_url() );
		$root->setAttribute( 'exported_at', current_time( 'mysql' ) );
		$root                    = $dom->appendChild( $root );

		foreach ( $items as $item ) {
			$item_node = $root->appendChild( $dom->createElement( 'item' ) );
			$item_node->appendChild( $dom->createElement( 'post_type', $item['post']['post_type'] ) );
			$item_node->appendChild( $dom->createElement( 'title', $item['post']['post_title'] ) );
			$item_node->appendChild( $dom->createElement( 'slug', $item['post']['post_name'] ) );
			$item_node->appendChild( $dom->createElement( 'status', $item['post']['post_status'] ) );
			$item_node->appendChild( $dom->createElement( 'author', (string) $item['post']['post_author'] ) );
			$item_node->appendChild( $dom->createElement( 'date', $item['post']['date'] ) );

			$content = $dom->createElement( 'content' );
			$content->appendChild( $dom->createCDATASection( $item['post']['post_content'] ) );
			$item_node->appendChild( $content );

			$meta = $dom->createElement( 'meta' );
			$meta->appendChild( $dom->createCDATASection( wp_json_encode( $item['meta'] ) ) );
			$item_node->appendChild( $meta );

			$taxonomies = $dom->createElement( 'taxonomies' );
			$taxonomies->appendChild( $dom->createCDATASection( wp_json_encode( $item['taxonomies'] ) ) );
			$item_node->appendChild( $taxonomies );
		}

		$dom->save( $file_path );
	}

	/**
	 * Write a ZIP package with data and media files.
	 *
	 * @param array  $items Export items.
	 * @param string $file_path Destination path.
	 * @return void
	 */
	private function write_zip_file( $items, $file_path ) {
		$zip = new ZipArchive();

		if ( true !== $zip->open( $file_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return;
		}

		$zip->addFromString(
			'manifest.json',
			wp_json_encode(
				array(
					'plugin'      => 'Universal Post Import Export',
					'version'     => UPE_VERSION,
					'site_url'    => home_url(),
					'exported_at' => current_time( 'mysql' ),
					'items'       => $items,
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			)
		);

		$added_media = array();

		foreach ( $items as $item ) {
			$media_sets = array_filter(
				array(
					$item['featured_image'],
					...$item['gallery_images'],
					...$item['attachments'],
				)
			);

			foreach ( $media_sets as $media_item ) {
				$this->add_media_to_zip( $zip, $media_item, $added_media );
			}
		}

		$zip->close();
	}

	/**
	 * Add a media file to the ZIP package.
	 *
	 * @param ZipArchive $zip ZIP archive.
	 * @param array      $media_item Attachment payload.
	 * @param array      $added_media Added media tracker.
	 * @return void
	 */
	private function add_media_to_zip( $zip, $media_item, &$added_media ) {
		if ( empty( $media_item['file'] ) || ! file_exists( $media_item['file'] ) ) {
			return;
		}

		$key = md5( $media_item['file'] );

		if ( isset( $added_media[ $key ] ) ) {
			return;
		}

		$path = 'media/' . wp_basename( $media_item['file'] );
		$zip->addFile( $media_item['file'], $path );
		$added_media[ $key ] = true;
	}

	/**
	 * Calculate progress percentage.
	 *
	 * @param int $processed Processed count.
	 * @param int $total Total count.
	 * @return int
	 */
	private function get_progress_percentage( $processed, $total ) {
		if ( $total < 1 ) {
			return 100;
		}

		return (int) round( ( $processed / $total ) * 100 );
	}
}
