<?php
/**
 * Post Status Provider
 *
 * Centralized class for getting SUPERCHARGER status data for a post.
 *
 * @package Supercharger\Core\Admin
 * @since 1.0.0
 */

declare(strict_types=1);

namespace Supercharger\Core\Admin;

/**
 * Class Post_Status_Provider
 *
 * Provides SUPERCHARGER status information for posts.
 */
class Post_Status_Provider {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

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
	private function __construct() {}

	/**
	 * Get full status for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{
	 *     indexing: array{status: string, message: string, timestamp: int|null},
	 *     generation: array{status: string, message: string, tasks: array, completed: int, total: int},
	 *     excluded: array{indexing: bool, generation: bool},
	 *     auto_insert: array<int, array{slug:string,title:string,has_block:bool,global_enabled:bool,override:string}>,
	 *     overall_status: string
	 * }
	 */
	public function get_post_status( int $post_id ): array {
		$indexing_status   = $this->get_indexing_status( $post_id );
		$generation_status = $this->get_generation_status( $post_id );
		$excluded          = $this->get_exclusion_status( $post_id );

		// Determine overall status.
		$overall_status = $this->determine_overall_status( $indexing_status, $generation_status, $excluded );

		return array(
			'indexing'       => $indexing_status,
			'generation'     => $generation_status,
			'excluded'       => $excluded,
			'auto_insert'    => $this->get_auto_insert_status( $post_id ),
			'overall_status' => $overall_status,
		);
	}

	/**
	 * Get indexing status for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{status: string, message: string, timestamp: int|null, skip_reason: string|null}
	 */
	public function get_indexing_status( int $post_id ): array {
		// Check if excluded.
		if ( $this->is_excluded_from_indexing( $post_id ) ) {
			return array(
				'status'      => 'excluded',
				'message'     => __( 'Excluded from indexing', 'supercharger' ),
				'timestamp'   => null,
				'skip_reason' => null,
			);
		}

		$indexing = supercharger_plugin()->indexing();
		if ( ! $indexing ) {
			return array(
				'status'      => 'unavailable',
				'message'     => __( 'Indexing system not available', 'supercharger' ),
				'timestamp'   => null,
				'skip_reason' => null,
			);
		}

		// Check if indexed.
		if ( $indexing->is_post_indexed( $post_id ) ) {
			$hash = get_post_meta( $post_id, '_supercharger_content_hash', true );
			return array(
				'status'      => 'indexed',
				'message'     => __( 'Indexed', 'supercharger' ),
				'timestamp'   => null, // Could add timestamp tracking later.
				'skip_reason' => null,
				'hash'        => $hash,
			);
		}

		// Check if skipped.
		$status = get_post_meta( $post_id, '_supercharger_index_status', true );
		if ( 'skipped' === $status ) {
			$skip_reason = get_post_meta( $post_id, '_supercharger_index_skip_reason', true );
			return array(
				'status'      => 'skipped',
				'message'     => supercharger_get_skip_reason_message( $skip_reason, 'indexing' ),
				'timestamp'   => (int) get_post_meta( $post_id, '_supercharger_index_skip_timestamp', true ) ?: null,
				'skip_reason' => $skip_reason ?: null,
			);
		}

		// Not yet processed.
		return array(
			'status'      => 'pending',
			'message'     => __( 'Not indexed', 'supercharger' ),
			'timestamp'   => null,
			'skip_reason' => null,
		);
	}

	/**
	 * Get generation status for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{status: string, message: string, tasks: array, completed: int, total: int}
	 */
	public function get_generation_status( int $post_id ): array {
		// Check if excluded.
		if ( $this->is_excluded_from_generation( $post_id ) ) {
			return array(
				'status'    => 'excluded',
				'message'   => __( 'Excluded from generation', 'supercharger' ),
				'tasks'     => array(),
				'completed' => 0,
				'total'     => 0,
			);
		}

		$generator = supercharger_content_generator();
		if ( ! $generator ) {
			return array(
				'status'    => 'unavailable',
				'message'   => __( 'Generation system not available', 'supercharger' ),
				'tasks'     => array(),
				'completed' => 0,
				'total'     => 0,
			);
		}

		$all_tasks       = $generator->get_registered_tasks();
		$task_statuses   = array();
		$completed_count = 0;
		$total_count     = 0;

		foreach ( $all_tasks as $module_slug => $tasks ) {
			foreach ( $tasks as $task ) {
				++$total_count;

				$task_status = $this->get_task_status( $post_id, $task );
				$task_statuses[] = $task_status;

				if ( in_array( $task_status['status'], array( 'generated', 'override' ), true ) ) {
					++$completed_count;
				}
			}
		}

		// Determine overall generation status.
		if ( 0 === $total_count ) {
			$status  = 'none';
			$message = __( 'No generation tasks', 'supercharger' );
		} elseif ( $completed_count === $total_count ) {
			$status  = 'complete';
			$message = __( 'All tasks complete', 'supercharger' );
		} elseif ( $completed_count > 0 ) {
			$status  = 'partial';
			$message = sprintf(
				/* translators: %1$d: completed count, %2$d: total count */
				__( '%1$d of %2$d tasks complete', 'supercharger' ),
				$completed_count,
				$total_count
			);
		} else {
			$status  = 'pending';
			$message = __( 'No tasks complete', 'supercharger' );
		}

		return array(
			'status'    => $status,
			'message'   => $message,
			'tasks'     => $task_statuses,
			'completed' => $completed_count,
			'total'     => $total_count,
		);
	}

	/**
	 * Get status for a specific generation task.
	 *
	 * @param int                                                           $post_id Post ID.
	 * @param \Supercharger\Core\ContentGeneration\Abstract_Generation_Task $task    Task instance.
	 * @return array{module: string, task_id: string, title: string, status: string, message: string, has_override: bool, use_override: bool}
	 */
	private function get_task_status( int $post_id, $task ): array {
		$module_slug = $task->get_module_slug();
		$task_id     = $task->get_id();
		$title       = $task->get_title();

		// Check override status.
		$has_override = $task->supports_override() && ! empty( $task->get_override_content( $post_id ) );
		$use_override = $task->has_override_enabled( $post_id );

		if ( $use_override && $has_override ) {
			return array(
				'module'       => $module_slug,
				'task_id'      => $task_id,
				'title'        => $title,
				'status'       => 'override',
				'message'      => __( 'Using manual override', 'supercharger' ),
				'has_override' => $has_override,
				'use_override' => $use_override,
			);
		}

		// Check if AI content exists.
		$ai_content = $task->get_ai_content( $post_id );
		if ( ! empty( $ai_content ) ) {
			return array(
				'module'       => $module_slug,
				'task_id'      => $task_id,
				'title'        => $title,
				'status'       => 'generated',
				'message'      => __( 'Generated', 'supercharger' ),
				'has_override' => $has_override,
				'use_override' => $use_override,
			);
		}

		// Check if skipped.
		$status_meta = get_post_meta( $post_id, "_supercharger_{$module_slug}_{$task_id}_status", true );
		if ( 'skipped' === $status_meta ) {
			$skip_reason = get_post_meta( $post_id, "_supercharger_{$module_slug}_{$task_id}_skip_reason", true );
			return array(
				'module'       => $module_slug,
				'task_id'      => $task_id,
				'title'        => $title,
				'status'       => 'skipped',
				'message'      => supercharger_get_skip_reason_message( $skip_reason, 'generation' ),
				'has_override' => $has_override,
				'use_override' => $use_override,
			);
		}

		// Pending.
		return array(
			'module'       => $module_slug,
			'task_id'      => $task_id,
			'title'        => $title,
			'status'       => 'pending',
			'message'      => __( 'Not generated', 'supercharger' ),
			'has_override' => $has_override,
			'use_override' => $use_override,
		);
	}

	/**
	 * Get exclusion status for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{indexing: bool, generation: bool}
	 */
	public function get_exclusion_status( int $post_id ): array {
		return array(
			'indexing'   => $this->is_excluded_from_indexing( $post_id ),
			'generation' => $this->is_excluded_from_generation( $post_id ),
		);
	}

	/**
	 * Check if post is excluded from indexing.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function is_excluded_from_indexing( int $post_id ): bool {
		return (bool) get_post_meta( $post_id, '_supercharger_post_excluded_indexing', true );
	}

	/**
	 * Check if post is excluded from generation.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function is_excluded_from_generation( int $post_id ): bool {
		return (bool) get_post_meta( $post_id, '_supercharger_post_excluded_generation', true );
	}

	/**
	 * Set exclusion status for a post.
	 *
	 * @param int  $post_id   Post ID.
	 * @param bool $indexing  Exclude from indexing.
	 * @param bool $generation Exclude from generation.
	 * @return void
	 */
	public function set_exclusion( int $post_id, bool $indexing, bool $generation ): void {
		if ( $indexing ) {
			update_post_meta( $post_id, '_supercharger_post_excluded_indexing', '1' );
		} else {
			delete_post_meta( $post_id, '_supercharger_post_excluded_indexing' );
		}

		if ( $generation ) {
			update_post_meta( $post_id, '_supercharger_post_excluded_generation', '1' );
		} else {
			delete_post_meta( $post_id, '_supercharger_post_excluded_generation' );
		}
	}

	/**
	 * Get per-post auto-insert status for all auto-insert-capable modules.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int, array{slug:string,title:string,has_block:bool,global_enabled:bool,override:string}>
	 */
	public function get_auto_insert_status( int $post_id ): array {
		$overrides = get_post_meta( $post_id, '_supercharger_auto_insert_overrides', true );
		$overrides = is_array( $overrides ) ? $overrides : array();

		$result = array();
		foreach ( supercharger_plugin()->modules()->get_enabled_modules() as $slug => $module ) {
			if ( ! method_exists( $module, 'supports_auto_insert' ) || ! $module->supports_auto_insert() ) {
				continue;
			}

			$path      = $module->get_path();
			$has_block = $path && is_dir( $path . '/blocks' );

			$result[] = array(
				'slug'           => $slug,
				'title'          => $module->get_title(),
				'has_block'      => (bool) $has_block,
				'global_enabled' => (bool) supercharger_get_module_setting( $slug, 'enable_auto_insert', true ),
				'override'       => isset( $overrides[ $slug ] ) ? (string) $overrides[ $slug ] : 'inherit',
			);
		}

		return $result;
	}

	/**
	 * Set or clear a per-post auto-insert override for a module.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $slug    Module slug.
	 * @param string $value   'on' | 'off' | anything else (treated as 'inherit' => removed).
	 * @return void
	 */
	public function set_auto_insert_override( int $post_id, string $slug, string $value ): void {
		$overrides = get_post_meta( $post_id, '_supercharger_auto_insert_overrides', true );
		$overrides = is_array( $overrides ) ? $overrides : array();

		if ( in_array( $value, array( 'on', 'off' ), true ) ) {
			$overrides[ $slug ] = $value;
		} else {
			unset( $overrides[ $slug ] );
		}

		if ( empty( $overrides ) ) {
			delete_post_meta( $post_id, '_supercharger_auto_insert_overrides' );
		} else {
			update_post_meta( $post_id, '_supercharger_auto_insert_overrides', $overrides );
		}
	}

	/**
	 * Determine overall status for column display.
	 *
	 * @param array $indexing_status   Indexing status array.
	 * @param array $generation_status Generation status array.
	 * @param array $excluded          Exclusion status array.
	 * @return string 'complete'|'partial'|'pending'|'excluded'|'skipped'|'override'
	 */
	private function determine_overall_status( array $indexing_status, array $generation_status, array $excluded ): string {
		// If both excluded.
		if ( $excluded['indexing'] && $excluded['generation'] ) {
			return 'excluded';
		}

		// If partially excluded.
		if ( $excluded['indexing'] || $excluded['generation'] ) {
			return 'partial_excluded';
		}

		// If indexing skipped.
		if ( 'skipped' === $indexing_status['status'] ) {
			return 'skipped';
		}

		// Check generation tasks for any skipped or any override.
		$has_skipped  = false;
		$has_override = false;
		foreach ( $generation_status['tasks'] as $task ) {
			if ( 'skipped' === $task['status'] ) {
				$has_skipped = true;
			}
			if ( ! empty( $task['use_override'] ) ) {
				$has_override = true;
			}
		}

		if ( $has_skipped ) {
			return 'skipped';
		}

		// If all complete.
		$indexing_complete   = in_array( $indexing_status['status'], array( 'indexed', 'unavailable' ), true );
		$generation_complete = in_array( $generation_status['status'], array( 'complete', 'none', 'unavailable' ), true );

		if ( $indexing_complete && $generation_complete ) {
			// If has overrides, show override status (blue) instead of complete (green).
			if ( $has_override ) {
				return 'override';
			}
			return 'complete';
		}

		// If partially complete (one system done, or generation partially done).
		$generation_has_progress = in_array( $generation_status['status'], array( 'complete', 'partial' ), true );
		if ( $indexing_complete || $generation_has_progress ) {
			return 'partial';
		}

		return 'pending';
	}
}
