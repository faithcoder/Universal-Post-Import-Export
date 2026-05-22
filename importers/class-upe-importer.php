<?php
/**
 * Import engine.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles preview and batched imports.
 */
class UPE_Importer {

	/**
	 * Create an import job.
	 *
	 * @param array $args Import args.
	 * @return array
	 */
	public function create_import_job( $args ) {
		$job_data  = UPE_Helpers::create_job_directory( 'import' );
		$job_dir   = $job_data['job_dir'];
		$source    = $this->resolve_source_file( $args, $job_dir );
		$items     = $this->parse_import_source( $source );
		$items_file = trailingslashit( $job_dir ) . 'items.json';

		file_put_contents( $items_file, wp_json_encode( $items, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$job = array(
			'job_id'            => $job_data['job_id'],
			'type'              => 'import',
			'job_dir'           => $job_dir,
			'items_file'        => $items_file,
			'source_path'       => $source['path'],
			'source_type'       => $source['type'],
			'total'             => count( $items ),
			'processed'         => 0,
			'failed'            => array(),
			'created'           => 0,
			'updated'           => 0,
			'skipped'           => 0,
			'dry_run'           => ! empty( $args['dry_run'] ),
			'mode'              => isset( $args['mode'] ) ? sanitize_key( $args['mode'] ) : 'create',
			'update_existing'   => ! empty( $args['update_existing'] ),
			'skip_duplicates'   => ! empty( $args['skip_duplicates'] ),
			'create_new'        => ! isset( $args['create_new'] ) || ! empty( $args['create_new'] ),
			'batch_size'        => isset( $args['batch_size'] ) ? max( 5, min( 50, absint( $args['batch_size'] ) ) ) : 10,
			'status'            => 'ready',
			'detected_post_type'=> $this->detect_primary_post_type( $items ),
			'preview'           => array_slice( $items, 0, 5 ),
			'id_map'            => array(),
			'media_dir'         => isset( $source['media_dir'] ) ? $source['media_dir'] : '',
		);

		UPE_Helpers::save_job( 'import', $job['job_id'], $job );
		UPE_Logger::add( 'import', 'Import job created.', array( 'job_id' => $job['job_id'], 'total' => $job['total'] ) );

		return $job;
	}

	/**
	 * Process the next batch for an import job.
	 *
	 * @param string $job_id Job ID.
	 * @return array
	 */
	public function process_import_job( $job_id ) {
		$job = UPE_Helpers::get_job( 'import', $job_id );

		if ( ! is_array( $job ) ) {
			return array( 'error' => __( 'Import job not found.', 'universal-post-import-export' ) );
		}

		$items = $this->get_job_items( $job );

		if ( $job['processed'] >= $job['total'] ) {
			$job['status'] = 'completed';
			UPE_Helpers::save_job( 'import', $job['job_id'], $job );

			return array(
				'job_id'      => $job['job_id'],
				'processing'  => false,
				'status'      => $job['status'],
				'processed'   => $job['processed'],
				'total'       => $job['total'],
				'percentage'  => 100,
				'created'     => $job['created'],
				'updated'     => $job['updated'],
				'skipped'     => $job['skipped'],
				'failed'      => count( $job['failed'] ),
			);
		}

		$batch = array_slice( $items, $job['processed'], $job['batch_size'] );

		foreach ( $batch as $index => $item ) {
			$result = $this->import_item( $item, $job );

			if ( is_wp_error( $result ) ) {
				$job['failed'][] = array(
					'offset'  => $job['processed'] + $index,
					'message' => $result->get_error_message(),
					'item'    => $item,
				);
				continue;
			}

			if ( 'created' === $result['action'] ) {
				++$job['created'];
			} elseif ( 'updated' === $result['action'] ) {
				++$job['updated'];
			} else {
				++$job['skipped'];
			}

			if ( ! empty( $result['source_id'] ) && ! empty( $result['post_id'] ) ) {
				$job['id_map'][ $result['source_id'] ] = $result['post_id'];
			}
		}

		$job['processed'] += count( $batch );
		$job['status']     = $job['processed'] >= $job['total'] ? 'completed' : 'processing';

		$this->persist_failed_items( $job );
		UPE_Helpers::save_job( 'import', $job['job_id'], $job );

		if ( 'completed' === $job['status'] ) {
			UPE_Logger::add( 'import', 'Import completed.', array( 'job_id' => $job['job_id'], 'failed' => count( $job['failed'] ) ) );
		}

		return array(
			'job_id'      => $job['job_id'],
			'processing'  => 'completed' !== $job['status'],
			'status'      => $job['status'],
			'processed'   => $job['processed'],
			'total'       => $job['total'],
			'percentage'  => $this->get_progress_percentage( $job['processed'], $job['total'] ),
			'created'     => $job['created'],
			'updated'     => $job['updated'],
			'skipped'     => $job['skipped'],
			'failed'      => count( $job['failed'] ),
		);
	}

	/**
	 * Retry failed items from a prior import.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	public function retry_failed_import( $job_id ) {
		$job = UPE_Helpers::get_job( 'import', $job_id );

		if ( empty( $job['job_dir'] ) ) {
			return new WP_Error( 'missing_job', __( 'Import job not found.', 'universal-post-import-export' ) );
		}

		$failed_file = trailingslashit( $job['job_dir'] ) . 'failed-items.json';

		if ( ! file_exists( $failed_file ) ) {
			return new WP_Error( 'no_failed_items', __( 'There are no failed items to retry.', 'universal-post-import-export' ) );
		}

		return $this->create_import_job(
			array(
				'source_path'     => $failed_file,
				'mode'            => $job['mode'],
				'dry_run'         => $job['dry_run'],
				'update_existing' => $job['update_existing'],
				'skip_duplicates' => false,
				'create_new'      => $job['create_new'],
			)
		);
	}

	/**
	 * Get a job status.
	 *
	 * @param string $job_id Job ID.
	 * @return array
	 */
	public function get_job_status( $job_id ) {
		$job = UPE_Helpers::get_job( 'import', $job_id );

		return is_array( $job ) ? $job : array();
	}

	/**
	 * Import one normalized item.
	 *
	 * @param array $item Item payload.
	 * @param array $job Job payload.
	 * @return array|WP_Error
	 */
	private function import_item( $item, $job ) {
		$post_payload = isset( $item['post'] ) ? $item['post'] : array();
		$post_type    = ! empty( $post_payload['post_type'] ) ? sanitize_key( $post_payload['post_type'] ) : 'post';
		$source_id    = ! empty( $post_payload['id'] ) ? absint( $post_payload['id'] ) : 0;
		$existing_id  = $this->find_existing_post( $post_payload, $post_type, $source_id );
		$action       = 'skipped';

		if ( $existing_id && $job['skip_duplicates'] && ! $job['update_existing'] ) {
			return array(
				'action'    => 'skipped',
				'post_id'   => $existing_id,
				'source_id' => $source_id,
			);
		}

		$postarr = array(
			'post_type'      => post_type_exists( $post_type ) ? $post_type : 'post',
			'post_status'    => ! empty( $post_payload['post_status'] ) ? $post_payload['post_status'] : 'draft',
			'post_title'     => ! empty( $post_payload['post_title'] ) ? $post_payload['post_title'] : '',
			'post_name'      => ! empty( $post_payload['post_name'] ) ? $post_payload['post_name'] : '',
			'post_excerpt'   => ! empty( $post_payload['post_excerpt'] ) ? $post_payload['post_excerpt'] : '',
			'post_content'   => ! empty( $post_payload['post_content'] ) ? $post_payload['post_content'] : '',
			'post_parent'    => $this->resolve_parent_id( $post_payload, $job ),
			'menu_order'     => ! empty( $post_payload['menu_order'] ) ? (int) $post_payload['menu_order'] : 0,
			'comment_status' => ! empty( $post_payload['comment_status'] ) ? $post_payload['comment_status'] : 'closed',
			'ping_status'    => ! empty( $post_payload['ping_status'] ) ? $post_payload['ping_status'] : 'closed',
		);

		if ( $existing_id && $job['update_existing'] ) {
			$postarr['ID'] = $existing_id;
			$action        = 'updated';
		} elseif ( $job['create_new'] ) {
			$action = 'created';
		} else {
			return array(
				'action'    => 'skipped',
				'post_id'   => $existing_id,
				'source_id' => $source_id,
			);
		}

		if ( ! empty( $job['dry_run'] ) ) {
			return array(
				'action'    => $action,
				'post_id'   => $existing_id ? $existing_id : 0,
				'source_id' => $source_id,
			);
		}

		$post_id = wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, '_upe_source_post_id', $source_id );
		update_post_meta( $post_id, '_upe_source_site_url', isset( $item['source']['site_url'] ) ? esc_url_raw( $item['source']['site_url'] ) : '' );

		$this->import_taxonomies( $post_id, isset( $item['taxonomies'] ) ? $item['taxonomies'] : array() );
		$this->import_meta( $post_id, isset( $item['meta'] ) ? $item['meta'] : array() );
		$this->import_media( $post_id, $item, $job );

		return array(
			'action'    => $action,
			'post_id'   => $post_id,
			'source_id' => $source_id,
		);
	}

	/**
	 * Resolve the source file.
	 *
	 * @param array  $args Import args.
	 * @param string $job_dir Job directory.
	 * @return array
	 */
	private function resolve_source_file( $args, $job_dir ) {
		if ( ! empty( $args['source_path'] ) ) {
			return array(
				'path' => wp_normalize_path( $args['source_path'] ),
				'type' => 'local',
			);
		}

		if ( ! empty( $args['remote_url'] ) ) {
			$response = wp_remote_get( esc_url_raw( $args['remote_url'] ), array( 'timeout' => 30 ) );

			if ( is_wp_error( $response ) ) {
				wp_die( esc_html( $response->get_error_message() ) );
			}

			$extension = pathinfo( wp_parse_url( $args['remote_url'], PHP_URL_PATH ), PATHINFO_EXTENSION );
			$file_path = trailingslashit( $job_dir ) . 'remote-import.' . ( $extension ? sanitize_key( $extension ) : 'json' );

			file_put_contents( $file_path, wp_remote_retrieve_body( $response ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

			return array(
				'path' => $file_path,
				'type' => 'remote',
			);
		}

		if ( empty( $_FILES['file']['tmp_name'] ) ) {
			wp_die( esc_html__( 'No import file found.', 'universal-post-import-export' ) );
		}

		$uploaded = wp_handle_upload(
			$_FILES['file'],
			array(
				'test_form' => false,
				'mimes'     => array(
					'json' => 'application/json',
					'csv'  => 'text/csv',
					'xml'  => 'application/xml',
					'zip'  => 'application/zip',
				),
			)
		);

		if ( ! empty( $uploaded['error'] ) ) {
			wp_die( esc_html( $uploaded['error'] ) );
		}

		return array(
			'path' => $uploaded['file'],
			'type' => 'upload',
		);
	}

	/**
	 * Parse importable items from source.
	 *
	 * @param array $source Source payload.
	 * @return array
	 */
	private function parse_import_source( &$source ) {
		$extension = strtolower( pathinfo( $source['path'], PATHINFO_EXTENSION ) );

		switch ( $extension ) {
			case 'csv':
				return $this->parse_csv_file( $source['path'] );

			case 'xml':
				return $this->parse_xml_file( $source['path'] );

			case 'zip':
				return $this->parse_zip_file( $source['path'], $source );

			case 'json':
			default:
				return $this->parse_json_file( $source['path'] );
		}
	}

	/**
	 * Parse JSON file.
	 *
	 * @param string $file_path File path.
	 * @return array
	 */
	private function parse_json_file( $file_path ) {
		$content = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data    = json_decode( $content, true );

		if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
			return $data['items'];
		}

		if ( is_array( $data ) && isset( $data[0]['item'] ) ) {
			return array_map(
				static function ( $failed_row ) {
					return $failed_row['item'];
				},
				$data
			);
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Parse CSV file.
	 *
	 * @param string $file_path File path.
	 * @return array
	 */
	private function parse_csv_file( $file_path ) {
		$rows   = array();
		$handle = fopen( $file_path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( ! $handle ) {
			return $rows;
		}

		$header = fgetcsv( $handle );

		while ( ( $row = fgetcsv( $handle ) ) !== false ) {
			$row = array_combine( $header, $row );

			$rows[] = array(
				'post' => array(
					'id'          => ! empty( $row['id'] ) ? absint( $row['id'] ) : 0,
					'post_type'   => $row['post_type'],
					'post_title'  => $row['title'],
					'post_name'   => $row['slug'],
					'post_status' => $row['status'],
					'post_author' => ! empty( $row['author'] ) ? $row['author'] : 0,
					'post_excerpt'=> $row['excerpt'],
					'post_content'=> $row['content'],
					'date'        => $row['date'],
				),
				'meta'          => json_decode( $row['meta'], true ),
				'taxonomies'    => json_decode( $row['taxonomies'], true ),
				'featured_image'=> json_decode( $row['featured_image'], true ),
				'gallery_images'=> json_decode( $row['gallery_images'], true ),
				'attachments'   => json_decode( $row['attachments'], true ),
			);
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $rows;
	}

	/**
	 * Parse XML file.
	 *
	 * @param string $file_path File path.
	 * @return array
	 */
	private function parse_xml_file( $file_path ) {
		$xml = simplexml_load_file( $file_path );

		if ( ! $xml ) {
			return array();
		}

		$items = array();

		foreach ( $xml->item as $node ) {
			$items[] = array(
				'post' => array(
					'post_type'   => (string) $node->post_type,
					'post_title'  => (string) $node->title,
					'post_name'   => (string) $node->slug,
					'post_status' => (string) $node->status,
					'post_author' => (string) $node->author,
					'post_content'=> (string) $node->content,
					'date'        => (string) $node->date,
				),
				'meta'       => json_decode( (string) $node->meta, true ),
				'taxonomies' => json_decode( (string) $node->taxonomies, true ),
			);
		}

		return $items;
	}

	/**
	 * Parse ZIP file.
	 *
	 * @param string $file_path ZIP path.
	 * @param array  $source Source payload.
	 * @return array
	 */
	private function parse_zip_file( $file_path, &$source ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return array();
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $file_path ) ) {
			return array();
		}

		$extract_dir = trailingslashit( dirname( $file_path ) ) . 'extracted';
		wp_mkdir_p( $extract_dir );
		$zip->extractTo( $extract_dir );
		$zip->close();

		$source['media_dir'] = trailingslashit( $extract_dir ) . 'media';

		return $this->parse_json_file( trailingslashit( $extract_dir ) . 'manifest.json' );
	}

	/**
	 * Get all job items.
	 *
	 * @param array $job Job payload.
	 * @return array
	 */
	private function get_job_items( $job ) {
		if ( ! file_exists( $job['items_file'] ) ) {
			return array();
		}

		$content = file_get_contents( $job['items_file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$items   = json_decode( $content, true );

		return is_array( $items ) ? $items : array();
	}

	/**
	 * Detect the main post type in the import file.
	 *
	 * @param array $items Parsed items.
	 * @return string
	 */
	private function detect_primary_post_type( $items ) {
		if ( empty( $items[0]['post']['post_type'] ) ) {
			return '';
		}

		return sanitize_key( $items[0]['post']['post_type'] );
	}

	/**
	 * Find an existing post to update or skip.
	 *
	 * @param array  $post_payload Post data.
	 * @param string $post_type Post type.
	 * @param int    $source_id Source ID.
	 * @return int
	 */
	private function find_existing_post( $post_payload, $post_type, $source_id ) {
		if ( $source_id ) {
			$posts = get_posts(
				array(
					'post_type'      => $post_type,
					'posts_per_page' => 1,
					'post_status'    => 'any',
					'fields'         => 'ids',
					'meta_key'       => '_upe_source_post_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => $source_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);

			if ( ! empty( $posts[0] ) ) {
				return (int) $posts[0];
			}
		}

		if ( ! empty( $post_payload['post_name'] ) ) {
			$existing = get_page_by_path( $post_payload['post_name'], OBJECT, $post_type );

			if ( $existing instanceof WP_Post ) {
				return (int) $existing->ID;
			}
		}

		if ( ! empty( $post_payload['post_title'] ) ) {
			$posts = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'any',
					's'              => $post_payload['post_title'],
					'posts_per_page' => 10,
				)
			);

			foreach ( $posts as $post ) {
				if ( $post instanceof WP_Post && $post->post_title === $post_payload['post_title'] ) {
					return (int) $post->ID;
				}
			}
		}

		return 0;
	}

	/**
	 * Resolve a parent post ID from the mapping.
	 *
	 * @param array $post_payload Post payload.
	 * @param array $job Job payload.
	 * @return int
	 */
	private function resolve_parent_id( $post_payload, $job ) {
		if ( empty( $post_payload['post_parent'] ) ) {
			return 0;
		}

		$source_parent = absint( $post_payload['post_parent'] );

		return ! empty( $job['id_map'][ $source_parent ] ) ? (int) $job['id_map'][ $source_parent ] : 0;
	}

	/**
	 * Import taxonomy relationships.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $taxonomies Taxonomies payload.
	 * @return void
	 */
	private function import_taxonomies( $post_id, $taxonomies ) {
		foreach ( (array) $taxonomies as $taxonomy => $terms ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$term_names = array();

			foreach ( (array) $terms as $term ) {
				$name = isset( $term['name'] ) ? sanitize_text_field( $term['name'] ) : '';

				if ( $name ) {
					$term_names[] = $name;
				}
			}

			if ( ! empty( $term_names ) ) {
				wp_set_object_terms( $post_id, $term_names, $taxonomy, false );
			}
		}
	}

	/**
	 * Import post meta.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $meta Meta payload.
	 * @return void
	 */
	private function import_meta( $post_id, $meta ) {
		foreach ( (array) $meta as $key => $values ) {
			delete_post_meta( $post_id, $key );

			foreach ( (array) $values as $value ) {
				add_post_meta( $post_id, $key, maybe_unserialize( $value ) );
			}
		}
	}

	/**
	 * Import media attachments and featured image.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $item Item payload.
	 * @param array $job Job payload.
	 * @return void
	 */
	private function import_media( $post_id, $item, $job ) {
		if ( empty( $job['media_dir'] ) || ! is_dir( $job['media_dir'] ) ) {
			return;
		}

		$featured_id = $this->import_media_item( $post_id, isset( $item['featured_image'] ) ? $item['featured_image'] : array(), $job['media_dir'] );

		if ( $featured_id ) {
			set_post_thumbnail( $post_id, $featured_id );
		}

		$gallery_ids = array();

		foreach ( (array) $item['gallery_images'] as $gallery_image ) {
			$attachment_id = $this->import_media_item( $post_id, $gallery_image, $job['media_dir'] );

			if ( $attachment_id ) {
				$gallery_ids[] = $attachment_id;
			}
		}

		if ( ! empty( $gallery_ids ) ) {
			update_post_meta( $post_id, '_product_image_gallery', implode( ',', $gallery_ids ) );
		}
	}

	/**
	 * Import a single media item from the extracted ZIP payload.
	 *
	 * @param int    $post_id Post ID.
	 * @param array  $media_item Media payload.
	 * @param string $media_dir Media directory.
	 * @return int
	 */
	private function import_media_item( $post_id, $media_item, $media_dir ) {
		if ( empty( $media_item['file'] ) ) {
			return 0;
		}

		$file_name = wp_basename( $media_item['file'] );
		$file_path = trailingslashit( $media_dir ) . $file_name;

		if ( ! file_exists( $file_path ) ) {
			return 0;
		}

		$existing = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_upe_source_attachment_file', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $file_name, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		if ( ! empty( $existing[0] ) ) {
			return (int) $existing[0];
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$file_array = array(
			'name'     => $file_name,
			'tmp_name' => $file_path,
		);

		$attachment_id = media_handle_sideload( $file_array, $post_id, ! empty( $media_item['title'] ) ? $media_item['title'] : '' );

		if ( is_wp_error( $attachment_id ) ) {
			return 0;
		}

		update_post_meta( $attachment_id, '_upe_source_attachment_file', $file_name );

		return $attachment_id;
	}

	/**
	 * Persist failed items for retry.
	 *
	 * @param array $job Job payload.
	 * @return void
	 */
	private function persist_failed_items( $job ) {
		$failed_file = trailingslashit( $job['job_dir'] ) . 'failed-items.json';

		file_put_contents( $failed_file, wp_json_encode( $job['failed'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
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
