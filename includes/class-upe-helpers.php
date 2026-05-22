<?php
/**
 * Shared helpers.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared helper methods.
 */
class UPE_Helpers {

	/**
	 * Get plugin-managed upload directories.
	 *
	 * @return array
	 */
	public static function get_upload_paths() {
		$upload_dir = wp_upload_dir();
		$base_dir   = trailingslashit( $upload_dir['basedir'] ) . 'universal-post-import-export';
		$base_url   = trailingslashit( $upload_dir['baseurl'] ) . 'universal-post-import-export';

		return array(
			'base_dir'    => $base_dir,
			'base_url'    => $base_url,
			'exports_dir' => $base_dir . '/exports',
			'exports_url' => $base_url . '/exports',
			'temp_dir'    => $base_dir . '/temp',
			'temp_url'    => $base_url . '/temp',
		);
	}

	/**
	 * Ensure all required directories exist.
	 *
	 * @return void
	 */
	public static function ensure_directories() {
		$paths = self::get_upload_paths();

		wp_mkdir_p( $paths['base_dir'] );
		wp_mkdir_p( $paths['exports_dir'] );
		wp_mkdir_p( $paths['temp_dir'] );
	}

	/**
	 * Create a unique job directory.
	 *
	 * @param string $type Job type.
	 * @return array
	 */
	public static function create_job_directory( $type ) {
		self::ensure_directories();

		$paths   = self::get_upload_paths();
		$job_id  = wp_generate_password( 12, false, false );
		$job_dir = trailingslashit( $paths['temp_dir'] ) . sanitize_key( $type ) . '-' . $job_id;

		wp_mkdir_p( $job_dir );

		return array(
			'job_id'  => $job_id,
			'job_dir' => $job_dir,
		);
	}

	/**
	 * Get supported post types.
	 *
	 * @return array
	 */
	public static function get_supported_post_types() {
		$post_types = get_post_types(
			array(
				'show_ui' => true,
			),
			'objects'
		);

		unset( $post_types['attachment'], $post_types['revision'], $post_types['nav_menu_item'], $post_types['custom_css'], $post_types['customize_changeset'] );

		return $post_types;
	}

	/**
	 * Get post statuses for filters.
	 *
	 * @return array
	 */
	public static function get_post_statuses() {
		return get_post_stati( array( 'internal' => false ), 'objects' );
	}

	/**
	 * Get authors list.
	 *
	 * @return WP_User[]
	 */
	public static function get_authors() {
		return get_users(
			array(
				'who'    => 'authors',
				'fields' => array( 'ID', 'display_name' ),
				'orderby'=> 'display_name',
			)
		);
	}

	/**
	 * Get taxonomy objects for a post type.
	 *
	 * @param string $post_type Post type.
	 * @return array
	 */
	public static function get_filterable_taxonomies( $post_type ) {
		$taxonomies = get_object_taxonomies( $post_type, 'objects' );

		return array_filter(
			(array) $taxonomies,
			static function ( $taxonomy ) {
				return ! empty( $taxonomy->show_ui );
			}
		);
	}

	/**
	 * Get terms for taxonomy filter.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return WP_Term[]
	 */
	public static function get_terms_for_taxonomy( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Sanitize request filter values.
	 *
	 * @param array $args Raw request data.
	 * @return array
	 */
	public static function sanitize_filters( $args ) {
		$filters = array(
			'post_type'        => isset( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : 'post',
			'category'         => isset( $args['category'] ) ? sanitize_text_field( $args['category'] ) : '',
			'tag'              => isset( $args['tag'] ) ? sanitize_text_field( $args['tag'] ) : '',
			'author'           => isset( $args['author'] ) ? absint( $args['author'] ) : 0,
			'status'           => isset( $args['status'] ) ? sanitize_key( $args['status'] ) : '',
			'search'           => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
			'date_from'        => isset( $args['date_from'] ) ? sanitize_text_field( $args['date_from'] ) : '',
			'date_to'          => isset( $args['date_to'] ) ? sanitize_text_field( $args['date_to'] ) : '',
			'custom_taxonomy'  => isset( $args['custom_taxonomy'] ) ? sanitize_key( $args['custom_taxonomy'] ) : '',
			'custom_tax_value' => isset( $args['custom_tax_value'] ) ? sanitize_text_field( $args['custom_tax_value'] ) : '',
			'paged'            => isset( $args['paged'] ) ? max( 1, absint( $args['paged'] ) ) : 1,
			'per_page'         => isset( $args['per_page'] ) ? max( 1, min( 100, absint( $args['per_page'] ) ) ) : 20,
		);

		if ( empty( self::get_supported_post_types()[ $filters['post_type'] ] ) ) {
			$types               = array_keys( self::get_supported_post_types() );
			$filters['post_type'] = ! empty( $types ) ? $types[0] : 'post';
		}

		return $filters;
	}

	/**
	 * Build a WP_Query argument array from filters.
	 *
	 * @param array $filters Sanitized filters.
	 * @param bool  $ids_only Return IDs only.
	 * @return array
	 */
	public static function build_query_args( $filters, $ids_only = false ) {
		$args = array(
			'post_type'           => $filters['post_type'],
			'post_status'         => $filters['status'] ? $filters['status'] : 'any',
			'posts_per_page'      => $filters['per_page'],
			'paged'               => $filters['paged'],
			's'                   => $filters['search'],
			'orderby'             => 'date',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
		);

		if ( $ids_only ) {
			$args['fields'] = 'ids';
		}

		if ( $filters['author'] ) {
			$args['author'] = $filters['author'];
		}

		if ( $filters['date_from'] || $filters['date_to'] ) {
			$args['date_query'] = array(
				array_filter(
					array(
						'after'     => $filters['date_from'] ? $filters['date_from'] : null,
						'before'    => $filters['date_to'] ? $filters['date_to'] : null,
						'inclusive' => true,
					)
				),
			);
		}

		$tax_query = array();

		if ( $filters['category'] ) {
			$tax_query[] = array(
				'taxonomy' => 'category',
				'field'    => is_numeric( $filters['category'] ) ? 'term_id' : 'slug',
				'terms'    => $filters['category'],
			);
		}

		if ( $filters['tag'] ) {
			$tax_query[] = array(
				'taxonomy' => 'post_tag',
				'field'    => is_numeric( $filters['tag'] ) ? 'term_id' : 'slug',
				'terms'    => $filters['tag'],
			);
		}

		if ( $filters['custom_taxonomy'] && $filters['custom_tax_value'] ) {
			$tax_query[] = array(
				'taxonomy' => $filters['custom_taxonomy'],
				'field'    => is_numeric( $filters['custom_tax_value'] ) ? 'term_id' : 'slug',
				'terms'    => $filters['custom_tax_value'],
			);
		}

		if ( ! empty( $tax_query ) ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		return $args;
	}

	/**
	 * Get serializable post meta.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_serializable_post_meta( $post_id ) {
		$meta       = get_post_meta( $post_id );
		$normalized = array();

		foreach ( $meta as $key => $values ) {
			if ( in_array( $key, array( '_edit_lock', '_edit_last' ), true ) ) {
				continue;
			}

			$normalized[ $key ] = array_map( 'maybe_unserialize', $values );
		}

		return $normalized;
	}

	/**
	 * Get taxonomy payload for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_taxonomy_payload( $post_id ) {
		$payload    = array();
		$taxonomies = get_object_taxonomies( get_post_type( $post_id ), 'names' );

		foreach ( $taxonomies as $taxonomy ) {
			$terms = wp_get_post_terms( $post_id, $taxonomy );

			if ( is_wp_error( $terms ) ) {
				continue;
			}

			$payload[ $taxonomy ] = array();

			foreach ( $terms as $term ) {
				$payload[ $taxonomy ][] = array(
					'term_id'     => (int) $term->term_id,
					'name'        => $term->name,
					'slug'        => $term->slug,
					'description' => $term->description,
					'parent'      => (int) $term->parent,
				);
			}
		}

		return $payload;
	}

	/**
	 * Get attachment payload for export.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|null
	 */
	public static function get_attachment_payload( $attachment_id ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return null;
		}

		$file = get_attached_file( $attachment_id );

		return array(
			'id'          => $attachment_id,
			'title'       => get_the_title( $attachment_id ),
			'caption'     => wp_get_attachment_caption( $attachment_id ),
			'description' => get_post_field( 'post_content', $attachment_id ),
			'alt'         => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'mime_type'   => get_post_mime_type( $attachment_id ),
			'url'         => wp_get_attachment_url( $attachment_id ),
			'file'        => $file ? wp_normalize_path( $file ) : '',
			'meta'        => self::get_serializable_post_meta( $attachment_id ),
		);
	}

	/**
	 * Extract gallery attachment IDs from supported sources.
	 *
	 * @param int $post_id Post ID.
	 * @return int[]
	 */
	public static function get_gallery_attachment_ids( $post_id ) {
		$ids            = array();
		$product_gallery = get_post_meta( $post_id, '_product_image_gallery', true );

		if ( $product_gallery ) {
			$ids = array_merge( $ids, array_map( 'absint', explode( ',', $product_gallery ) ) );
		}

		$content = get_post_field( 'post_content', $post_id );

		if ( preg_match_all( '/\[gallery[^\]]*ids="([^"]+)"/', (string) $content, $matches ) ) {
			foreach ( $matches[1] as $match ) {
				$ids = array_merge( $ids, array_map( 'absint', explode( ',', $match ) ) );
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Save a job record.
	 *
	 * @param string $type Job type.
	 * @param string $job_id Job ID.
	 * @param array  $job Job payload.
	 * @return void
	 */
	public static function save_job( $type, $job_id, $job ) {
		set_transient( 'upe_' . sanitize_key( $type ) . '_job_' . sanitize_key( $job_id ), $job, DAY_IN_SECONDS );
	}

	/**
	 * Read a job record.
	 *
	 * @param string $type Job type.
	 * @param string $job_id Job ID.
	 * @return array|false
	 */
	public static function get_job( $type, $job_id ) {
		return get_transient( 'upe_' . sanitize_key( $type ) . '_job_' . sanitize_key( $job_id ) );
	}

	/**
	 * Delete a job record.
	 *
	 * @param string $type Job type.
	 * @param string $job_id Job ID.
	 * @return void
	 */
	public static function delete_job( $type, $job_id ) {
		delete_transient( 'upe_' . sanitize_key( $type ) . '_job_' . sanitize_key( $job_id ) );
	}

	/**
	 * Convert bytes to a display size.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function format_bytes( $bytes ) {
		$bytes = (int) $bytes;

		if ( $bytes < 1024 ) {
			return $bytes . ' B';
		}

		$units = array( 'KB', 'MB', 'GB', 'TB' );
		$power = floor( log( $bytes, 1024 ) );

		return number_format_i18n( $bytes / pow( 1024, $power ), 2 ) . ' ' . $units[ $power - 1 ];
	}
}
