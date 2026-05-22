<?php
/**
 * Native post editor and list screen export actions.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds export actions to post, page, and CPT screens.
 */
class UPE_Post_Export_Admin {

	/**
	 * Admin action slug.
	 */
	const ACTION = 'upe_export_content';

	/**
	 * Export download action slug.
	 */
	const DOWNLOAD_ACTION = 'upe_download_export';

	/**
	 * Shared nonce action.
	 */
	const NONCE_ACTION = 'upe_export_posts';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'post_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'register_bulk_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_list_screen_assets' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'render_submitbox_action' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_export_request' ) );
		add_action( 'admin_post_' . self::DOWNLOAD_ACTION, array( $this, 'handle_download_request' ) );
	}

	/**
	 * Register bulk export actions for each supported post type screen.
	 *
	 * @return void
	 */
	public function register_bulk_actions() {
		foreach ( array_keys( UPE_Helpers::get_supported_post_types() ) as $post_type ) {
			add_filter( 'bulk_actions-edit-' . $post_type, array( $this, 'add_bulk_action' ) );
			add_filter( 'handle_bulk_actions-edit-' . $post_type, array( $this, 'handle_bulk_action_redirect' ), 10, 3 );
		}
	}

	/**
	 * Enqueue list-screen assets for bulk export downloads.
	 *
	 * @param string $hook_suffix Current admin screen suffix.
	 * @return void
	 */
	public function enqueue_list_screen_assets( $hook_suffix ) {
		if ( 'edit.php' !== $hook_suffix ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || empty( UPE_Helpers::get_supported_post_types()[ $screen->post_type ] ) ) {
			return;
		}

		if ( ! current_user_can( 'export' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_script(
			'upe-bulk-export',
			UPE_PLUGIN_URL . 'assets/js/bulk-export.js',
			array( 'jquery' ),
			UPE_VERSION,
			true
		);

		wp_localize_script(
			'upe-bulk-export',
			'upeBulkExport',
			array(
				'action' => self::ACTION,
				'nonce'  => wp_create_nonce( self::NONCE_ACTION ),
				'url'    => admin_url( 'admin-post.php' ),
				'bulkAction' => 'upe_export_selected',
				'format' => 'json',
			)
		);
	}

	/**
	 * Add a direct export link to list table rows.
	 *
	 * @param array   $actions Existing row actions.
	 * @param WP_Post $post    Current post object.
	 * @return array
	 */
	public function add_row_action( $actions, $post ) {
		if ( ! $this->can_export_post( $post ) ) {
			return $actions;
		}

		$actions['upe_export'] = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( $this->get_export_url( $post->ID, 'json' ) ),
			esc_html__( 'Export JSON', 'universal-post-import-export' )
		);

		return $actions;
	}

	/**
	 * Add a bulk action to export selected rows as JSON.
	 *
	 * @param array $actions Existing bulk actions.
	 * @return array
	 */
	public function add_bulk_action( $actions ) {
		$actions['upe_export_selected'] = __( 'Export selected (JSON)', 'universal-post-import-export' );

		return $actions;
	}

	/**
	 * Redirect bulk exports to the shared admin-post download handler.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Current bulk action.
	 * @param array  $post_ids    Selected post IDs.
	 * @return string
	 */
	public function handle_bulk_action_redirect( $redirect_to, $action, $post_ids ) {
		if ( 'upe_export_selected' !== $action ) {
			return $redirect_to;
		}

		return self::add_nonce_to_url(
			add_query_arg(
				array(
					'action'   => self::ACTION,
					'post_ids' => array_values( array_map( 'absint', (array) $post_ids ) ),
					'format'   => 'json',
				),
				admin_url( 'admin-post.php' )
			)
		);
	}

	/**
	 * Stream a previously generated export file by job ID.
	 *
	 * @return void
	 */
	public function handle_download_request() {
		$this->verify_nonce();

		if ( ! current_user_can( 'export' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to download this export.', 'universal-post-import-export' ) );
		}

		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_key( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$job    = UPE_Helpers::get_job( 'export', $job_id );

		if ( empty( $job['download_path'] ) || ! file_exists( $job['download_path'] ) ) {
			wp_die( esc_html__( 'The export file is no longer available.', 'universal-post-import-export' ) );
		}

		$this->stream_download( $job['download_path'] );
	}

	/**
	 * Build a signed forced-download URL for an export job.
	 *
	 * @param string $job_id Export job ID.
	 * @return string
	 */
	public static function get_job_download_url( $job_id ) {
		return self::add_nonce_to_url(
			add_query_arg(
				array(
					'action' => self::DOWNLOAD_ACTION,
					'job_id' => sanitize_key( $job_id ),
				),
				admin_url( 'admin-post.php' )
			)
		);
	}

	/**
	 * Attach a raw nonce parameter to an admin URL.
	 *
	 * @param string $url Base URL.
	 * @return string
	 */
	private static function add_nonce_to_url( $url ) {
		return add_query_arg(
			array(
				'_wpnonce' => wp_create_nonce( self::NONCE_ACTION ),
			),
			$url
		);
	}

	/**
	 * Render a submit box section on the post editor.
	 *
	 * @return void
	 */
	public function render_submitbox_action() {
		global $post;

		if ( ! $this->can_export_post( $post ) ) {
			return;
		}
		?>
		<div class="misc-pub-section">
			<label for="upe-export-format">
				<strong><?php esc_html_e( 'Export this item', 'universal-post-import-export' ); ?></strong>
			</label>
			<select name="upe_export_format" id="upe-export-format" class="widefat">
				<?php foreach ( $this->get_export_formats() as $format => $label ) : ?>
					<option value="<?php echo esc_attr( $format ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="hidden" name="post_id" value="<?php echo esc_attr( $post->ID ); ?>" />
			<?php wp_nonce_field( self::NONCE_ACTION, 'upe_export_nonce' ); ?>
			<p class="howto"><?php esc_html_e( 'Download just this post, page, or custom content item.', 'universal-post-import-export' ); ?></p>
			<button
				type="submit"
				class="button button-secondary"
				formaction="<?php echo esc_url( admin_url( 'admin-post.php?action=' . self::ACTION ) ); ?>"
				formmethod="post"
				formnovalidate
			>
				<?php esc_html_e( 'Export Now', 'universal-post-import-export' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Generate and stream an export file for the requested post.
	 *
	 * @return void
	 */
	public function handle_export_request() {
		$post_ids = $this->get_requested_post_ids();

		if ( empty( $post_ids ) ) {
			wp_die( esc_html__( 'No content item was selected for export.', 'universal-post-import-export' ) );
		}

		$this->verify_nonce();

		$posts = array();

		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );

			if ( ! $this->can_export_post( $post ) ) {
				wp_die( esc_html__( 'You are not allowed to export that content item.', 'universal-post-import-export' ) );
			}

			$posts[] = $post;
		}

		$format   = $this->sanitize_format( isset( $_REQUEST['upe_export_format'] ) ? wp_unslash( $_REQUEST['upe_export_format'] ) : ( isset( $_REQUEST['format'] ) ? wp_unslash( $_REQUEST['format'] ) : 'json' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$exporter = new UPE_Exporter();
		$job      = $exporter->create_export_job(
			array(
				'post_type'    => $posts[0]->post_type,
				'scope'        => 1 === count( $post_ids ) ? 'single' : 'selected',
				'selected_ids' => $post_ids,
				'format'       => $format,
			)
		);

		do {
			$result = $exporter->process_export_job( $job['job_id'] );
		} while ( ! empty( $result['processing'] ) );

		$job_state = UPE_Helpers::get_job( 'export', $job['job_id'] );

		if ( empty( $job_state['download_path'] ) || ! file_exists( $job_state['download_path'] ) ) {
			wp_die( esc_html__( 'The export file could not be generated.', 'universal-post-import-export' ) );
		}

		UPE_Logger::add(
			'export',
			'Native screen export downloaded.',
			array(
				'job_id'   => $job['job_id'],
				'post_ids' => $post_ids,
				'format'   => $format,
			)
		);

		$this->stream_download( $job_state['download_path'] );
	}

	/**
	 * Return the available export formats.
	 *
	 * @return array
	 */
	private function get_export_formats() {
		return array(
			'json' => __( 'JSON', 'universal-post-import-export' ),
			'csv'  => __( 'CSV', 'universal-post-import-export' ),
			'xml'  => __( 'XML', 'universal-post-import-export' ),
			'zip'  => __( 'ZIP', 'universal-post-import-export' ),
		);
	}

	/**
	 * Check whether a post can be exported from native screens.
	 *
	 * @param WP_Post|null $post Post object.
	 * @return bool
	 */
	private function can_export_post( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		$supported_post_types = UPE_Helpers::get_supported_post_types();

		if ( empty( $supported_post_types[ $post->post_type ] ) ) {
			return false;
		}

		if ( 'auto-draft' === $post->post_status ) {
			return false;
		}

		if ( ! current_user_can( 'export' ) && ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Build a signed export URL for a single post row action.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $format  Export format.
	 * @return string
	 */
	private function get_export_url( $post_id, $format ) {
		return self::add_nonce_to_url(
			add_query_arg(
				array(
					'action'  => self::ACTION,
					'post_id' => absint( $post_id ),
					'format'  => $this->sanitize_format( $format ),
				),
				admin_url( 'admin-post.php' )
			)
		);
	}

	/**
	 * Read requested post IDs from the current request.
	 *
	 * @return int[]
	 */
	private function get_requested_post_ids() {
		if ( isset( $_REQUEST['post_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post_id = absint( wp_unslash( $_REQUEST['post_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			return $post_id ? array( $post_id ) : array();
		}

		if ( empty( $_REQUEST['post_ids'] ) || ! is_array( $_REQUEST['post_ids'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return array();
		}

		return array_values(
			array_filter(
				array_map( 'absint', wp_unslash( $_REQUEST['post_ids'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);
	}

	/**
	 * Verify the request nonce.
	 *
	 * @return void
	 */
	private function verify_nonce() {
		$nonce = '';

		if ( isset( $_REQUEST['upe_export_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['upe_export_nonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( isset( $_REQUEST['_wpnonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( ! $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'The export request is invalid or has expired.', 'universal-post-import-export' ) );
		}
	}

	/**
	 * Sanitize the requested export format.
	 *
	 * @param string $format Requested format.
	 * @return string
	 */
	private function sanitize_format( $format ) {
		$format  = sanitize_key( $format );
		$formats = $this->get_export_formats();

		return isset( $formats[ $format ] ) ? $format : 'json';
	}

	/**
	 * Stream a generated export file to the browser.
	 *
	 * @param string $file_path Absolute file path.
	 * @return void
	 */
	private function stream_download( $file_path ) {
		$filename      = wp_basename( $file_path );
		$wp_filetype   = wp_check_filetype( $filename );
		$content_type  = ! empty( $wp_filetype['type'] ) ? $wp_filetype['type'] : 'application/octet-stream';
		$content_length = filesize( $file_path );

		nocache_headers();
		header( 'Content-Description: File Transfer' );
		header( 'Content-Type: ' . $content_type );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		if ( false !== $content_length ) {
			header( 'Content-Length: ' . (string) $content_length );
		}

		readfile( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
