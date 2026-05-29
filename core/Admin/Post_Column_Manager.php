<?php
/**
 * Post Column Manager
 *
 * Adds SUPERCHARGER status column to post list tables.
 *
 * @package Supercharger\Core\Admin
 * @since 1.0.0
 */

declare(strict_types=1);

namespace Supercharger\Core\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Post_Column_Manager
 *
 * Manages the SUPERCHARGER status column in WordPress post list tables.
 */
class Post_Column_Manager {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Post Status Provider instance.
	 *
	 * @var Post_Status_Provider
	 */
	private Post_Status_Provider $status_provider;

	/**
	 * Column ID.
	 *
	 * @var string
	 */
	private const COLUMN_ID = 'supercharger_status';

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor for singleton pattern.
	 */
	private function __construct() {
		$this->status_provider = Post_Status_Provider::instance();
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		// Only run in admin.
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( $this, 'register_column_hooks' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_footer', array( $this, 'add_popup_html' ) );
	}

	/**
	 * Register and enqueue column styles and popup script on post-list screens.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! $this->is_supported_screen() ) {
			return;
		}

		wp_enqueue_style(
			'supercharger-post-column',
			SUPERCHARGER_PLUGIN_URL . 'assets/admin/post-column.css',
			array(),
			SUPERCHARGER_VERSION
		);

		wp_enqueue_script(
			'supercharger-post-column',
			SUPERCHARGER_PLUGIN_URL . 'assets/admin/post-column.js',
			array(),
			SUPERCHARGER_VERSION,
			true
		);
		wp_add_inline_script(
			'supercharger-post-column',
			sprintf(
				'window.superchargerPostColumn = %s;',
				wp_json_encode( $this->get_script_config() )
			),
			'before'
		);
	}

	/**
	 * Whether the current screen is a supported post list screen.
	 *
	 * @return bool
	 */
	private function is_supported_screen(): bool {
		$screen = get_current_screen();

		if ( ! $screen || 'edit' !== $screen->base ) {
			return false;
		}

		if ( ! in_array( $screen->post_type, $this->get_enabled_post_types(), true ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Register column hooks for enabled post types.
	 *
	 * @return void
	 */
	public function register_column_hooks(): void {
		// Check if column is enabled.
		if ( ! $this->is_column_enabled() ) {
			return;
		}

		$post_types = $this->get_enabled_post_types();

		foreach ( $post_types as $post_type ) {
			// Add column.
			add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_column' ) );

			// Render column content.
			add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );

			// Make column sortable (optional, for future).
			// add_filter( "manage_edit-{$post_type}_sortable_columns", array( $this, 'make_sortable' ) );
		}
	}

	/**
	 * Check if column is enabled in settings.
	 *
	 * @return bool
	 */
	private function is_column_enabled(): bool {
		return (bool) supercharger_get_setting( 'admin_show_status_column', true );
	}

	/**
	 * Get post types where column should be shown.
	 * Uses content_types from Content Selection settings.
	 *
	 * @return array<string>
	 */
	private function get_enabled_post_types(): array {
		$configured = supercharger_get_setting( 'content_types', array( 'post' ) );

		if ( ! is_array( $configured ) ) {
			return array( 'post' );
		}

		return $configured;
	}

	/**
	 * Add SUPERCHARGER column to posts list.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		// Add column at the end of the table.
		$columns[ self::COLUMN_ID ] = '<span class="supercharger-column-header" title="' . esc_attr__( 'Supercharger Status', 'supercharger' ) . '">SUPERCHARGER</span>';

		return $columns;
	}

	/**
	 * Render column content.
	 *
	 * @param string $column_name Column name.
	 * @param int    $post_id     Post ID.
	 * @return void
	 */
	public function render_column( string $column_name, int $post_id ): void {
		if ( self::COLUMN_ID !== $column_name ) {
			return;
		}

		$status = $this->status_provider->get_post_status( $post_id );

		call_user_func( 'printf', '%s', $this->render_status_indicator( $status, $post_id ) );
	}

	/**
	 * Render status indicator HTML.
	 *
	 * @param array $status  Full status array from Post_Status_Provider.
	 * @param int   $post_id Post ID for popup data.
	 * @return string HTML output.
	 */
	private function render_status_indicator( array $status, int $post_id ): string {
		$overall = $status['overall_status'];
		$tooltip = $this->build_tooltip( $status );

		$label_map = array(
			'complete'         => __( 'Complete', 'supercharger' ),
			'override'         => __( 'Override', 'supercharger' ),
			'partial'          => __( 'Partial', 'supercharger' ),
			'pending'          => __( 'Pending', 'supercharger' ),
			'excluded'         => __( 'Excluded', 'supercharger' ),
			'partial_excluded' => __( 'Partially Excluded', 'supercharger' ),
			'skipped'          => __( 'Skipped', 'supercharger' ),
		);

		$label = $label_map[ $overall ] ?? $label_map['pending'];
		$class = 'supercharger-status--' . Status_Icons::get_class( $overall );

		// Prepare data for popup.
		$popup_data = wp_json_encode(
			array(
				'postId'     => $post_id,
				'indexing'   => $status['indexing'],
				'generation' => $status['generation'],
				'excluded'   => $status['excluded'],
				'overall'    => $overall,
			)
		);

		return sprintf(
			'<span class="supercharger-status-indicator supercharger-status-clickable %s" title="%s" aria-label="%s" data-supercharger-status="%s" role="button" tabindex="0">%s</span>',
			esc_attr( $class ),
			esc_attr( $tooltip ),
			esc_attr( $label ),
			esc_attr( $popup_data ),
			Status_Icons::get_svg( $overall )
		);
	}

	/**
	 * Build tooltip text from status.
	 *
	 * @param array $status Full status array.
	 * @return string Tooltip text.
	 */
	private function build_tooltip( array $status ): string {
		$lines = array();

		// Exclusion info.
		if ( $status['excluded']['indexing'] ) {
			$lines[] = Status_Icons::get_symbol( 'excluded' ) . ' ' . __( 'Excluded from indexing', 'supercharger' );
		}
		if ( $status['excluded']['generation'] ) {
			$lines[] = Status_Icons::get_symbol( 'excluded' ) . ' ' . __( 'Excluded from generation', 'supercharger' );
		}

		// Indexing status.
		if ( ! $status['excluded']['indexing'] ) {
			$indexing = $status['indexing'];
			$icon     = Status_Icons::get_symbol( $indexing['status'] );
			$lines[]  = sprintf( '%s %s: %s', $icon, __( 'Indexing', 'supercharger' ), $indexing['message'] );
		}

		// Generation status.
		if ( ! $status['excluded']['generation'] ) {
			$generation = $status['generation'];
			if ( 'none' !== $generation['status'] && 'unavailable' !== $generation['status'] ) {
				$icon    = Status_Icons::get_symbol( $generation['status'] );
				$lines[] = sprintf( '%s %s: %s', $icon, __( 'Generation', 'supercharger' ), $generation['message'] );

				// Add task details if partial.
				if ( 'partial' === $generation['status'] || 'pending' === $generation['status'] ) {
					foreach ( $generation['tasks'] as $task ) {
						if ( 'pending' === $task['status'] || 'skipped' === $task['status'] ) {
							$task_icon = Status_Icons::get_symbol( $task['status'] );
							$lines[]   = sprintf( '  %s %s', $task_icon, $task['title'] );
						}
					}
				}
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Render popup container in the admin footer.
	 *
	 * @return void
	 */
	public function add_popup_html(): void {
		if ( ! $this->is_supported_screen() ) {
			return;
		}

		?>
		<!-- SUPERCHARGER Status Popup -->
		<div id="supercharger-status-popup" class="supercharger-popup">
			<div class="supercharger-popup-content">
				<button type="button" class="supercharger-popup-close" aria-label="<?php esc_attr_e( 'Close', 'supercharger' ); ?>">&times;</button>
				<h3 class="supercharger-popup-title"><?php esc_html_e( 'SUPERCHARGER Status', 'supercharger' ); ?></h3>

				<div class="supercharger-popup-section">
					<h4><?php esc_html_e( 'Indexing', 'supercharger' ); ?></h4>
					<div id="supercharger-popup-indexing"></div>
				</div>

				<div class="supercharger-popup-section">
					<h4><?php esc_html_e( 'Generation', 'supercharger' ); ?></h4>
					<div id="supercharger-popup-generation"></div>
				</div>

				<div class="supercharger-popup-section">
					<h4><?php esc_html_e( 'Exclusions', 'supercharger' ); ?></h4>
					<div id="supercharger-popup-exclusions"></div>
				</div>

				<div class="supercharger-popup-actions">
					<button type="button" class="button" id="supercharger-popup-edit"><?php esc_html_e( 'Edit Post', 'supercharger' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}


	/**
	 * Configuration data exposed to assets/admin/post-column.js via
	 * window.superchargerPostColumn (printed inline before the script loads).
	 *
	 * @return array<string, mixed>
	 */
	private function get_script_config(): array {
		return array(
			'icons'       => json_decode( Status_Icons::get_js_config(), true ),
			'editPostUrl' => admin_url( 'post.php' ),
			'i18n'        => array(
				'override'               => __( 'Override', 'supercharger' ),
				'excludedFromIndexing'   => __( 'Excluded from indexing', 'supercharger' ),
				'excludedFromGeneration' => __( 'Excluded from generation', 'supercharger' ),
				'noExclusions'           => __( 'No exclusions', 'supercharger' ),
			),
		);
	}
}
