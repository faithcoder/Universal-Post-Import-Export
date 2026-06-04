<?php
/**
 * Admin UI.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the plugin admin screens.
 */
class UPE_Admin {

	/**
	 * Menu slug.
	 */
	const PAGE_SLUG = 'universal-post-import-export';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the top-level menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Import Export Manager', 'universal-post-import-export' ),
			__( 'Import Export Manager', 'universal-post-import-export' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' ),
			'dashicons-migrate',
			58
		);
	}

	/**
	 * Enqueue assets.
	 *
	 * @param string $hook_suffix Current screen.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		$post_types    = UPE_Helpers::get_supported_post_types();
		$default_type  = ! empty( $post_types ) ? array_key_first( $post_types ) : 'post';
		$taxonomy_map  = array();

		foreach ( $post_types as $post_type => $object ) {
			$taxonomy_map[ $post_type ] = array();

			foreach ( UPE_Helpers::get_filterable_taxonomies( $post_type ) as $taxonomy ) {
				$taxonomy_map[ $post_type ][] = array(
					'name'  => $taxonomy->name,
					'label' => $taxonomy->label,
				);
			}
		}

		wp_enqueue_style( 'upe-admin', UPE_PLUGIN_URL . 'assets/css/admin.css', array(), UPE_VERSION );
		wp_enqueue_script( 'upe-admin', UPE_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), UPE_VERSION, true );

		wp_localize_script(
			'upe-admin',
			'upeAdmin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'upe_admin_nonce' ),
				'pageSlug'     => self::PAGE_SLUG,
				'defaultType'  => $default_type,
				'taxonomyMap'  => $taxonomy_map,
				'strings'      => array(
					'selectRows'     => __( 'Select at least one row or use "All filtered posts".', 'universal-post-import-export' ),
					'exportDone'     => __( 'Export ready.', 'universal-post-import-export' ),
					'importReady'    => __( 'Preview loaded. Review options and start import.', 'universal-post-import-export' ),
					'importDone'     => __( 'Import completed.', 'universal-post-import-export' ),
					'requestFailed'  => __( 'Request failed. Please try again.', 'universal-post-import-export' ),
					'deletePreset'   => __( 'Delete this export preset?', 'universal-post-import-export' ),
					'dropPrompt'     => __( 'Drop a JSON, CSV, XML, or ZIP file here.', 'universal-post-import-export' ),
				),
			)
		);
	}

	/**
	 * Render the admin screen.
	 *
	 * @return void
	 */
	public function render_page() {
		$post_types   = UPE_Helpers::get_supported_post_types();
		$default_type = ! empty( $post_types ) ? array_key_first( $post_types ) : 'post';
		$filters      = UPE_Helpers::sanitize_filters( array( 'post_type' => $default_type ) );
		$listing      = ( new UPE_Exporter() )->get_listing_data( $filters );
		$presets      = UPE_Presets::get_presets();
		$logs         = array_reverse( UPE_Logger::get_logs() );
		$statuses     = UPE_Helpers::get_post_statuses();
		$authors      = UPE_Helpers::get_authors();
		$categories   = taxonomy_exists( 'category' ) ? UPE_Helpers::get_terms_for_taxonomy( 'category' ) : array();
		$tags         = taxonomy_exists( 'post_tag' ) ? UPE_Helpers::get_terms_for_taxonomy( 'post_tag' ) : array();
		?>
		<div class="wrap upe-admin">
			<h1><?php esc_html_e( 'Import Export Manager', 'universal-post-import-export' ); ?></h1>

			<div class="upe-hero">
				<div>
					<h2><?php esc_html_e( 'Selective content export and import', 'universal-post-import-export' ); ?></h2>
					<p><?php esc_html_e( 'Export posts, pages, WooCommerce content, and custom post types in batches, then import them with preview, duplicate handling, logs, and media packaging.', 'universal-post-import-export' ); ?></p>
				</div>
				<div class="upe-hero-actions">
					<span class="upe-shortcut"><?php esc_html_e( 'Tip: use presets for scheduled exports.', 'universal-post-import-export' ); ?></span>
				</div>
			</div>

			<nav class="nav-tab-wrapper upe-tabs" aria-label="<?php esc_attr_e( 'Plugin sections', 'universal-post-import-export' ); ?>">
				<a href="#upe-tab-export" class="nav-tab nav-tab-active"><?php esc_html_e( 'Export', 'universal-post-import-export' ); ?></a>
				<a href="#upe-tab-import" class="nav-tab"><?php esc_html_e( 'Import', 'universal-post-import-export' ); ?></a>
				<a href="#upe-tab-presets" class="nav-tab"><?php esc_html_e( 'Presets', 'universal-post-import-export' ); ?></a>
				<a href="#upe-tab-logs" class="nav-tab"><?php esc_html_e( 'Logs', 'universal-post-import-export' ); ?></a>
			</nav>

			<div id="upe-tab-export" class="upe-tab-panel is-active">
				<div class="upe-export-shell">
					<div class="upe-export-main">
						<div class="upe-card upe-export-card">
							<div class="upe-section-heading">
								<div>
									<span class="upe-kicker"><?php esc_html_e( 'Filter', 'universal-post-import-export' ); ?></span>
									<h2><?php esc_html_e( 'Find content to export', 'universal-post-import-export' ); ?></h2>
								</div>
								<span class="upe-format-pill"><?php esc_html_e( 'Live results', 'universal-post-import-export' ); ?></span>
							</div>

							<div class="upe-filter-highlight">
								<label for="upe-search"><?php esc_html_e( 'Search Keyword', 'universal-post-import-export' ); ?></label>
								<input id="upe-search" type="search" placeholder="<?php echo esc_attr__( 'Search title, content, excerpt, slug…', 'universal-post-import-export' ); ?>" />
							</div>

							<div class="upe-grid upe-grid-filters">
								<div>
									<label for="upe-post-type"><?php esc_html_e( 'Post Type', 'universal-post-import-export' ); ?></label>
									<select id="upe-post-type">
										<?php foreach ( $post_types as $post_type => $object ) : ?>
											<option value="<?php echo esc_attr( $post_type ); ?>" <?php selected( $post_type, $default_type ); ?>><?php echo esc_html( $object->labels->singular_name ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div>
									<label for="upe-category"><?php esc_html_e( 'Category', 'universal-post-import-export' ); ?></label>
									<select id="upe-category">
										<option value=""><?php esc_html_e( 'All categories', 'universal-post-import-export' ); ?></option>
										<?php foreach ( $categories as $term ) : ?>
											<option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div>
									<label for="upe-tag"><?php esc_html_e( 'Tag', 'universal-post-import-export' ); ?></label>
									<select id="upe-tag">
										<option value=""><?php esc_html_e( 'All tags', 'universal-post-import-export' ); ?></option>
										<?php foreach ( $tags as $term ) : ?>
											<option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div>
									<label for="upe-author"><?php esc_html_e( 'Author', 'universal-post-import-export' ); ?></label>
									<select id="upe-author">
										<option value=""><?php esc_html_e( 'All authors', 'universal-post-import-export' ); ?></option>
										<?php foreach ( $authors as $author ) : ?>
											<option value="<?php echo esc_attr( $author->ID ); ?>"><?php echo esc_html( $author->display_name ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div>
									<label for="upe-status"><?php esc_html_e( 'Status', 'universal-post-import-export' ); ?></label>
									<select id="upe-status">
										<option value=""><?php esc_html_e( 'Any status', 'universal-post-import-export' ); ?></option>
										<?php foreach ( $statuses as $status ) : ?>
											<option value="<?php echo esc_attr( $status->name ); ?>"><?php echo esc_html( $status->label ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div>
									<label for="upe-date-from"><?php esc_html_e( 'Date From', 'universal-post-import-export' ); ?></label>
									<input id="upe-date-from" type="date" />
								</div>
								<div>
									<label for="upe-date-to"><?php esc_html_e( 'Date To', 'universal-post-import-export' ); ?></label>
									<input id="upe-date-to" type="date" />
								</div>
								<div>
									<label for="upe-custom-taxonomy"><?php esc_html_e( 'Custom Taxonomy', 'universal-post-import-export' ); ?></label>
									<select id="upe-custom-taxonomy"></select>
								</div>
								<div class="upe-grow">
									<label for="upe-custom-tax-value"><?php esc_html_e( 'Custom Term Slug', 'universal-post-import-export' ); ?></label>
									<input id="upe-custom-tax-value" type="text" placeholder="<?php echo esc_attr__( 'e.g. premium', 'universal-post-import-export' ); ?>" />
								</div>
							</div>
						</div>

						<div class="upe-card upe-export-results-card">
							<div class="upe-section-heading">
								<div>
									<span class="upe-kicker"><?php esc_html_e( 'Content', 'universal-post-import-export' ); ?></span>
									<h2><?php esc_html_e( 'Select export rows', 'universal-post-import-export' ); ?></h2>
								</div>
								<div class="upe-export-selection">
									<label><input id="upe-select-all-page" type="checkbox" /> <?php esc_html_e( 'Visible rows', 'universal-post-import-export' ); ?></label>
									<label><input id="upe-scope-all" type="checkbox" /> <?php esc_html_e( 'All filtered posts', 'universal-post-import-export' ); ?></label>
								</div>
							</div>

							<div id="upe-export-table" class="upe-table-wrap"><?php echo wp_kses_post( self::render_listing_table( $listing ) ); ?></div>
						</div>
					</div>

					<aside class="upe-card upe-export-sidebar">
						<div class="upe-section-heading">
							<div>
								<span class="upe-kicker"><?php esc_html_e( 'Export', 'universal-post-import-export' ); ?></span>
								<h2><?php esc_html_e( 'Package settings', 'universal-post-import-export' ); ?></h2>
							</div>
						</div>

						<div class="upe-export-controls">
							<div>
								<label for="upe-export-format"><?php esc_html_e( 'File format', 'universal-post-import-export' ); ?></label>
								<select id="upe-export-format">
									<option value="json">JSON</option>
									<option value="csv">CSV</option>
									<option value="xml">XML</option>
									<option value="zip">ZIP</option>
								</select>
							</div>
							<div>
								<label for="upe-export-schedule"><?php esc_html_e( 'Schedule', 'universal-post-import-export' ); ?></label>
								<select id="upe-export-schedule">
									<option value=""><?php esc_html_e( 'No schedule', 'universal-post-import-export' ); ?></option>
									<option value="hourly"><?php esc_html_e( 'Hourly', 'universal-post-import-export' ); ?></option>
									<option value="twicedaily"><?php esc_html_e( 'Twice Daily', 'universal-post-import-export' ); ?></option>
									<option value="daily"><?php esc_html_e( 'Daily', 'universal-post-import-export' ); ?></option>
									<option value="upe_weekly"><?php esc_html_e( 'Weekly', 'universal-post-import-export' ); ?></option>
								</select>
							</div>
							<div>
								<label for="upe-preset-name"><?php esc_html_e( 'Preset name', 'universal-post-import-export' ); ?></label>
								<input id="upe-preset-name" type="text" placeholder="<?php echo esc_attr__( 'Optional preset name', 'universal-post-import-export' ); ?>" />
							</div>
							<label class="upe-option-card upe-export-mode">
								<input id="upe-migration-mode" type="checkbox" />
								<span>
									<strong><?php esc_html_e( 'Migration mode', 'universal-post-import-export' ); ?></strong>
									<small><?php esc_html_e( 'Package related data for moving content between sites.', 'universal-post-import-export' ); ?></small>
								</span>
							</label>
						</div>

						<div class="upe-progress-wrap upe-export-progress" hidden>
							<div class="upe-progress"><span id="upe-export-progress-bar"></span></div>
							<p id="upe-export-progress-text"></p>
						</div>

						<div id="upe-export-result" class="upe-inline-result"></div>

						<div class="upe-export-actions">
							<button type="button" class="button" id="upe-save-preset"><?php esc_html_e( 'Save Preset', 'universal-post-import-export' ); ?></button>
							<button type="button" class="button button-primary button-hero" id="upe-start-export"><?php esc_html_e( 'Start Export', 'universal-post-import-export' ); ?></button>
						</div>
					</aside>
				</div>
			</div>

			<div id="upe-tab-import" class="upe-tab-panel">
				<div class="upe-import-shell">
					<div class="upe-import-main">
						<div class="upe-card upe-import-card">
							<div class="upe-section-heading">
								<div>
									<span class="upe-kicker"><?php esc_html_e( 'Step 1', 'universal-post-import-export' ); ?></span>
									<h2><?php esc_html_e( 'Choose an import source', 'universal-post-import-export' ); ?></h2>
								</div>
								<span class="upe-format-pill"><?php esc_html_e( 'JSON, CSV, XML, ZIP', 'universal-post-import-export' ); ?></span>
							</div>

							<div class="upe-source-grid">
								<div id="upe-dropzone" class="upe-dropzone">
									<input id="upe-import-file" type="file" accept=".json,.csv,.xml,.zip" />
									<span class="dashicons dashicons-upload upe-source-icon" aria-hidden="true"></span>
									<strong><?php esc_html_e( 'Drop an export file here', 'universal-post-import-export' ); ?></strong>
									<p><?php esc_html_e( 'or click to browse from your computer.', 'universal-post-import-export' ); ?></p>
								</div>

								<div class="upe-remote-panel">
									<div class="upe-source-icon-wrap">
										<span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
									</div>
									<div class="upe-remote-copy">
										<h3><?php esc_html_e( 'Import from URL', 'universal-post-import-export' ); ?></h3>
										<p><?php esc_html_e( 'Preview a hosted export package before importing it.', 'universal-post-import-export' ); ?></p>
									</div>
									<label for="upe-remote-url"><?php esc_html_e( 'Remote Import URL', 'universal-post-import-export' ); ?></label>
									<div class="upe-remote-control">
										<input id="upe-remote-url" type="url" placeholder="https://example.com/export.zip" />
										<button type="button" class="button" id="upe-preview-remote"><?php esc_html_e( 'Preview', 'universal-post-import-export' ); ?></button>
									</div>
								</div>
							</div>
						</div>

						<div class="upe-card upe-import-card">
							<div class="upe-section-heading">
								<div>
									<span class="upe-kicker"><?php esc_html_e( 'Step 2', 'universal-post-import-export' ); ?></span>
									<h2><?php esc_html_e( 'Set import behavior', 'universal-post-import-export' ); ?></h2>
								</div>
							</div>

							<div class="upe-grid upe-grid-options upe-option-grid">
								<label class="upe-option-card">
									<input id="upe-update-existing" type="checkbox" />
									<span>
										<strong><?php esc_html_e( 'Update existing posts', 'universal-post-import-export' ); ?></strong>
										<small><?php esc_html_e( 'Match records and refresh their stored content.', 'universal-post-import-export' ); ?></small>
									</span>
								</label>
								<label class="upe-option-card">
									<input id="upe-skip-duplicates" type="checkbox" checked="checked" />
									<span>
										<strong><?php esc_html_e( 'Skip duplicates', 'universal-post-import-export' ); ?></strong>
										<small><?php esc_html_e( 'Avoid creating items that already exist.', 'universal-post-import-export' ); ?></small>
									</span>
								</label>
								<label class="upe-option-card">
									<input id="upe-create-new" type="checkbox" checked="checked" />
									<span>
										<strong><?php esc_html_e( 'Create new items', 'universal-post-import-export' ); ?></strong>
										<small><?php esc_html_e( 'Add records that are not already present.', 'universal-post-import-export' ); ?></small>
									</span>
								</label>
								<label class="upe-option-card">
									<input id="upe-dry-run" type="checkbox" />
									<span>
										<strong><?php esc_html_e( 'Dry run only', 'universal-post-import-export' ); ?></strong>
										<small><?php esc_html_e( 'Validate the file without changing content.', 'universal-post-import-export' ); ?></small>
									</span>
								</label>
							</div>
						</div>
					</div>

					<aside class="upe-card upe-import-sidebar">
						<div class="upe-section-heading">
							<div>
								<span class="upe-kicker"><?php esc_html_e( 'Step 3', 'universal-post-import-export' ); ?></span>
								<h2><?php esc_html_e( 'Review and run', 'universal-post-import-export' ); ?></h2>
							</div>
						</div>

						<div class="upe-import-status">
							<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
							<span id="upe-import-detected" class="upe-muted"><?php esc_html_e( 'Preview a source to detect its contents.', 'universal-post-import-export' ); ?></span>
						</div>

						<div class="upe-progress-wrap upe-import-progress" hidden>
							<div class="upe-progress"><span id="upe-import-progress-bar"></span></div>
							<p id="upe-import-progress-text"></p>
						</div>

						<div class="upe-import-actions">
							<button type="button" class="button button-primary button-hero" id="upe-start-import" disabled="disabled"><?php esc_html_e( 'Start Import', 'universal-post-import-export' ); ?></button>
							<button type="button" class="button" id="upe-retry-failed" hidden><?php esc_html_e( 'Retry Failed Items', 'universal-post-import-export' ); ?></button>
						</div>

						<div id="upe-import-preview" class="upe-import-preview"></div>
					</aside>
				</div>
			</div>

			<div id="upe-tab-presets" class="upe-tab-panel">
				<div class="upe-card">
					<h2><?php esc_html_e( 'Export Presets', 'universal-post-import-export' ); ?></h2>
					<div id="upe-preset-list"><?php echo wp_kses_post( self::render_presets_list( $presets ) ); ?></div>
				</div>
			</div>

			<div id="upe-tab-logs" class="upe-tab-panel">
				<div class="upe-card">
					<h2><?php esc_html_e( 'Activity Logs', 'universal-post-import-export' ); ?></h2>
					<div id="upe-log-list"><?php echo wp_kses_post( self::render_logs_table( $logs ) ); ?></div>
				</div>
			</div>

			<div id="upe-toast" class="upe-toast" hidden></div>
		</div>
		<?php
	}

	/**
	 * Render the AJAX listing table.
	 *
	 * @param array $listing Listing payload.
	 * @return string
	 */
	public static function render_listing_table( $listing ) {
		ob_start();
		?>
		<table class="widefat striped upe-table">
			<thead>
				<tr>
					<th class="check-column"><input type="checkbox" disabled="disabled" /></th>
					<th><?php esc_html_e( 'Title', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Type', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Author', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Status', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Date', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'universal-post-import-export' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $listing['rows'] ) ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No content matched the current filters.', 'universal-post-import-export' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $listing['rows'] as $row ) : ?>
						<tr>
							<td><input type="checkbox" class="upe-row-select" value="<?php echo esc_attr( $row['id'] ); ?>" /></td>
							<td>
								<strong><?php echo esc_html( $row['title'] ); ?></strong>
							</td>
							<td><?php echo esc_html( $row['post_type'] ); ?></td>
							<td><?php echo esc_html( $row['author'] ); ?></td>
							<td><?php echo esc_html( $row['status'] ); ?></td>
							<td><?php echo esc_html( $row['date'] ); ?></td>
							<td>
								<div class="upe-row-actions">
									<a class="button button-small" href="<?php echo esc_url( $row['edit_link'] ); ?>"><?php esc_html_e( 'Edit', 'universal-post-import-export' ); ?></a>
									<button type="button" class="button button-small upe-quick-export" data-post-id="<?php echo esc_attr( $row['id'] ); ?>"><?php esc_html_e( 'Export', 'universal-post-import-export' ); ?></button>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<div class="tablenav bottom upe-pagination" data-page="<?php echo esc_attr( $listing['current_page'] ); ?>" data-max-pages="<?php echo esc_attr( $listing['max_pages'] ); ?>">
			<div class="displaying-num">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: result count */
						_n( '%d item', '%d items', $listing['found_posts'], 'universal-post-import-export' ),
						$listing['found_posts']
					)
				);
				?>
			</div>
			<div class="tablenav-pages">
				<button type="button" class="button upe-page-button" data-direction="prev" <?php disabled( $listing['current_page'] <= 1 ); ?>><?php esc_html_e( 'Previous', 'universal-post-import-export' ); ?></button>
				<span class="paging-input"><?php echo esc_html( $listing['current_page'] . ' / ' . max( 1, $listing['max_pages'] ) ); ?></span>
				<button type="button" class="button upe-page-button" data-direction="next" <?php disabled( $listing['current_page'] >= $listing['max_pages'] ); ?>><?php esc_html_e( 'Next', 'universal-post-import-export' ); ?></button>
			</div>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Render import preview rows.
	 *
	 * @param array $job Import job.
	 * @return string
	 */
	public static function render_import_preview( $job ) {
		ob_start();
		?>
		<div class="upe-preview-meta">
			<span><?php echo esc_html( sprintf( __( 'Detected post type: %s', 'universal-post-import-export' ), $job['detected_post_type'] ? $job['detected_post_type'] : __( 'Mixed', 'universal-post-import-export' ) ) ); ?></span>
			<span><?php echo esc_html( sprintf( __( 'Items: %d', 'universal-post-import-export' ), $job['total'] ) ); ?></span>
		</div>
		<table class="widefat striped upe-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Type', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Title', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Slug', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Status', 'universal-post-import-export' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( (array) $job['preview'] as $item ) : ?>
					<tr>
						<td><?php echo esc_html( isset( $item['post']['post_type'] ) ? $item['post']['post_type'] : '' ); ?></td>
						<td><?php echo esc_html( isset( $item['post']['post_title'] ) ? $item['post']['post_title'] : '' ); ?></td>
						<td><?php echo esc_html( isset( $item['post']['post_name'] ) ? $item['post']['post_name'] : '' ); ?></td>
						<td><?php echo esc_html( isset( $item['post']['post_status'] ) ? $item['post']['post_status'] : '' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Render presets.
	 *
	 * @param array $presets Preset payloads.
	 * @return string
	 */
	public static function render_presets_list( $presets ) {
		if ( empty( $presets ) ) {
			return '<p>' . esc_html__( 'No presets saved yet.', 'universal-post-import-export' ) . '</p>';
		}

		ob_start();
		?>
		<div class="upe-preset-grid">
			<?php foreach ( $presets as $preset ) : ?>
				<div class="upe-preset-card">
					<h3><?php echo esc_html( $preset['name'] ); ?></h3>
					<p><?php echo esc_html( isset( $preset['selection']['post_type'] ) ? $preset['selection']['post_type'] : '' ); ?> - <?php echo esc_html( isset( $preset['selection']['format'] ) ? strtoupper( $preset['selection']['format'] ) : 'JSON' ); ?></p>
					<p class="upe-muted"><?php echo esc_html( ! empty( $preset['schedule'] ) ? $preset['schedule'] : __( 'No schedule', 'universal-post-import-export' ) ); ?></p>
					<button type="button" class="button upe-delete-preset" data-preset-id="<?php echo esc_attr( $preset['id'] ); ?>"><?php esc_html_e( 'Delete', 'universal-post-import-export' ); ?></button>
				</div>
			<?php endforeach; ?>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Render logs.
	 *
	 * @param array $logs Log entries.
	 * @return string
	 */
	public static function render_logs_table( $logs ) {
		ob_start();
		?>
		<table class="widefat striped upe-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Time', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Action', 'universal-post-import-export' ); ?></th>
					<th><?php esc_html_e( 'Message', 'universal-post-import-export' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $logs ) ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'No activity logged yet.', 'universal-post-import-export' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $logs as $log ) : ?>
						<tr>
							<td><?php echo esc_html( $log['timestamp'] ); ?></td>
							<td><?php echo esc_html( $log['action'] ); ?></td>
							<td><?php echo esc_html( $log['message'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php

		return (string) ob_get_clean();
	}
}
