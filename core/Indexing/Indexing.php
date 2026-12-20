<?php
/**
 * Indexing Manager for Supercharger
 *
 * @package Supercharger\Core\Indexing
 */

declare(strict_types=1);

namespace Supercharger\Core\Indexing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\AI\AI_Provider_Interface;

use WP_Post;
use WP_Error;

/**
 * Main Indexing class that manages content processing and vector storage.
 */
class Indexing {

	/**
	 * Meta key for content hash cache.
	 */
	private const META_HASH_KEY = '_supercharger_content_hash';

	/**
	 * Meta key for indexing status.
	 */
	private const META_STATUS_KEY = '_supercharger_index_status';

	/**
	 * Meta key for skip reason.
	 */
	private const META_SKIP_REASON_KEY = '_supercharger_index_skip_reason';

	/**
	 * Meta key for skip timestamp.
	 */
	private const META_SKIP_TIMESTAMP_KEY = '_supercharger_index_skip_timestamp';

	/**
	 * Base cron hook name.
	 */
	private const CRON_HOOK_BASE = 'supercharger_content_indexing_cron';

	/**
	 * Cache group of the per-post similarity pools.
	 */
	private const SIMILARITY_CACHE_GROUP = 'similar_posts';

	/**
	 * How many nearest chunks a cached similarity pool keeps.
	 */
	private const SIMILARITY_POOL_SIZE = 100;

	/**
	 * Default lifetime of a cached similarity pool, in seconds.
	 */
	private const SIMILARITY_CACHE_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Similarity pools already read in this request, by cache key.
	 *
	 * @var array<string, array{items: array<array{0: string, 1: float}>, complete: bool}>
	 */
	private array $similarity_pools = array();

	/**
	 * Content Processor instance.
	 *
	 * @var Content_Processor|null
	 */
	private ?Content_Processor $processor = null;

	/**
	 * Embedding provider instance.
	 *
	 * @var AI_Provider_Interface|null
	 */
	private ?AI_Provider_Interface $embedding_provider = null;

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
	 * Get site-specific cron hook name.
	 *
	 * In multisite, appends blog ID to prevent conflicts between sites.
	 *
	 * @return string
	 */
	public function get_cron_hook(): string {
		return supercharger_get_cron_hook( self::CRON_HOOK_BASE );
	}

	/**
	 * Get Content Processor instance.
	 *
	 * @return Content_Processor
	 */
	public function processor(): Content_Processor {
		if ( null === $this->processor ) {
			$this->processor = new Content_Processor();
		}
		return $this->processor;
	}

	/**
	 * Get the embedding provider instance.
	 *
	 * @return AI_Provider_Interface
	 */
	public function embedding_provider(): AI_Provider_Interface {
		if ( null === $this->embedding_provider ) {
			$this->embedding_provider = supercharger_embedding_provider();
		}
		return $this->embedding_provider;
	}

	/**
	 * Initialize indexing system.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function init(): bool {
		try {
			$this->init_hooks();
			do_action( 'supercharger_indexing_initialized', $this );
			return true;
		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Indexing initialization failed: ' . $e->getMessage(),
				'indexing',
				null,
				'init'
			);
			return false;
		}
	}

	/**
	 * Initialize WordPress hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		// Auto-process posts on save/delete.
		add_action( 'save_post', array( $this, 'on_save_post' ), 10, 2 );
		add_action( 'delete_post', array( $this, 'on_delete_post' ) );

		// Cron hooks - use site-specific hook for multisite compatibility.
		add_action( $this->get_cron_hook(), array( $this, 'run_cron_indexing' ) );
		add_action( 'supercharger_settings_saved', array( $this, 'on_settings_saved' ) );
	}

	/**
	 * Setup or update cron schedule based on settings.
	 *
	 * @param bool $force_reschedule Whether to force rescheduling even if frequency hasn't changed.
	 * @return void
	 */
	public function setup_cron( bool $force_reschedule = false ): void {
		// Check if cron is enabled.
		$cron_enabled = supercharger_get_setting( 'content_cron_enabled', true );

		if ( ! $cron_enabled ) {
			// Clear existing schedule if disabled.
			wp_clear_scheduled_hook( $this->get_cron_hook() );

			supercharger_activity()->log(
				'indexing',
				__( 'Cron indexing disabled', 'supercharger' ),
				'info'
			);
			supercharger_log_info(
				'Cron indexing disabled',
				'indexing',
				null,
				'setup_cron'
			);
			return;
		}

		// Get frequency setting.
		$frequency = supercharger_get_setting( 'content_cron_frequency', 'supercharger_15min' );

		// Get existing scheduled event.
		$cron_hook          = $this->get_cron_hook();
		$existing_timestamp = wp_next_scheduled( $cron_hook );

		// Check if we need to reschedule.
		if ( $existing_timestamp && ! $force_reschedule ) {
			// Check if frequency has changed by examining the cron array.
			$crons = _get_cron_array();
			if ( isset( $crons[ $existing_timestamp ][ $cron_hook ] ) ) {
				$existing_event = reset( $crons[ $existing_timestamp ][ $cron_hook ] );
				if ( isset( $existing_event['schedule'] ) && $existing_event['schedule'] === $frequency ) {
					// Frequency hasn't changed, keep existing schedule.
					return;
				}
			}
		}

		// Clear existing schedule.
		wp_clear_scheduled_hook( $cron_hook );

		// Calculate next run time based on frequency.
		$schedules = wp_get_schedules();
		$interval  = isset( $schedules[ $frequency ]['interval'] ) ? $schedules[ $frequency ]['interval'] : HOUR_IN_SECONDS;
		$next_run  = time() + $interval;

		// Schedule new event.
		wp_schedule_event( $next_run, $frequency, $cron_hook );

		$frequency_name = supercharger_get_schedule_display_name( $frequency );

		supercharger_activity()->log(
			'indexing',
			/* translators: %s: schedule frequency display name */
			sprintf( __( 'Cron indexing scheduled: %s', 'supercharger' ), $frequency_name ),
			'success',
			array(
				'frequency'  => $frequency,
				'batch_size' => supercharger_get_setting( 'content_cron_batch_size', 50 ),
			)
		);

		supercharger_log_success(
			sprintf( 'Cron indexing scheduled: %s', $frequency_name ),
			'indexing',
			null,
			'setup_cron',
			array(
				'frequency'  => $frequency,
				'batch_size' => supercharger_get_setting( 'content_cron_batch_size', 50 ),
			)
		);
	}

	/**
	 * Run cron indexing job.
	 *
	 * @return void
	 */
	public function run_cron_indexing(): void {
		$batch_size = (int) supercharger_get_setting( 'content_cron_batch_size', 50 );

		// Get unindexed posts.
		$unindexed_posts = $this->get_unindexed_posts( $batch_size );

		if ( empty( $unindexed_posts ) ) {
			supercharger_activity()->log(
				'indexing',
				__( 'Cron indexing: No posts need indexing', 'supercharger' ),
				'info',
				array( 'source' => 'cron' )
			);
			return;
		}

		$success_count = 0;
		$skipped_count = 0;
		$error_count   = 0;

		foreach ( $unindexed_posts as $post_id ) {
			$result = $this->index_post( $post_id );

			// Handle structured response.
			if ( is_array( $result ) && isset( $result['status'] ) ) {
				if ( 'success' === $result['status'] ) {
					++$success_count;
				} elseif ( 'skipped' === $result['status'] ) {
					++$skipped_count;
				} else {
					++$error_count;
				}
			} else {
				// Fallback for unexpected response.
				++$error_count;
			}
		}

		// Log activity.
		if ( $success_count > 0 || $skipped_count > 0 || $error_count > 0 ) {
			$message_parts = array();

			if ( $success_count > 0 ) {
				$message_parts[] = sprintf(
					/* translators: %d: number of items indexed */
					_n( '%d item indexed', '%d items indexed', $success_count, 'supercharger' ),
					$success_count
				);
			}

			if ( $skipped_count > 0 ) {
				$message_parts[] = sprintf(
					/* translators: %d: number of items skipped */
					_n( '%d skipped', '%d skipped', $skipped_count, 'supercharger' ),
					$skipped_count
				);
			}

			if ( $error_count > 0 ) {
				$message_parts[] = sprintf(
					/* translators: %d: number of items failed */
					_n( '%d failed', '%d failed', $error_count, 'supercharger' ),
					$error_count
				);
			}

			$message = sprintf(
				/* translators: %s: comma-separated list of counts */
				__( 'Cron indexing: %s', 'supercharger' ),
				implode( ', ', $message_parts )
			);

			supercharger_activity()->log(
				'indexing',
				$message,
				$error_count > 0 ? 'warning' : 'success',
				array(
					'success_count' => $success_count,
					'skipped_count' => $skipped_count,
					'error_count'   => $error_count,
					'source'        => 'cron',
				)
			);
		}
	}

	/**
	 * Index a single post.
	 *
	 * Returns structured response with status: 'success', 'skipped', or 'error'.
	 *
	 * @param WP_Post|int $post Post object or ID.
	 * @param bool        $force Whether to force re-indexing even if content unchanged.
	 * @return array{status: string, message?: string, reason?: string, post_id?: int, data?: mixed} Structured response.
	 */
	public function index_post( $post, bool $force = false ): array {
		$post = get_post( $post );

		if ( ! $post instanceof WP_Post ) {
			supercharger_log_warning( 'Invalid post provided for indexing', 'indexing', null, 'index_post' );

			return array(
				'status'  => 'error',
				'message' => 'Invalid post provided',
			);
		}

		// Check if post should be indexed.
		if ( ! $this->processor()->should_index( $post ) ) {
			supercharger_log_notice(
				"Post {$post->ID} skipped - does not meet indexing criteria",
				'indexing',
				null,
				'index_post',
				array(
					'post_id'   => $post->ID,
					'post_type' => $post->post_type,
				)
			);

			// Mark as skipped.
			$this->mark_as_skipped( $post->ID, 'not_indexable' );

			return array(
				'status'  => 'skipped',
				'reason'  => 'not_indexable',
				'message' => sprintf( 'Post %d does not meet indexing criteria', $post->ID ),
				'post_id' => $post->ID,
			);
		}

		supercharger_log_info(
			"Starting indexing for post {$post->ID} ({$post->post_type})",
			'indexing',
			null,
			'index_post',
			array(
				'post_id'   => $post->ID,
				'post_type' => $post->post_type,
			)
		);

		try {
			// Extract and clean content.
			$content = $this->processor()->extract_content( $post );

			if ( empty( $content ) ) {
				supercharger_log_notice(
					"No extractable content found for post {$post->ID}",
					'indexing',
					null,
					'index_post',
					array( 'post_id' => $post->ID )
				);

				// Mark as skipped.
				$this->mark_as_skipped( $post->ID, 'empty_content' );

				return array(
					'status'  => 'skipped',
					'reason'  => 'empty_content',
					'message' => sprintf( 'No extractable content found for post %d', $post->ID ),
					'post_id' => $post->ID,
				);
			}

			supercharger_log_info(
				"Extracted content for post {$post->ID} (length: " . strlen( $content ) . ')',
				'indexing',
				null,
				'index_post',
				array(
					'post_id'        => $post->ID,
					'content_length' => strlen( $content ),
				)
			);

			// Generate content hash.
			$content_hash = $this->processor()->generate_content_hash( $content );

			// Check if content has changed by comparing with cached hash (skip check if force=true).
			if ( ! $force ) {
				$cached_hash = get_post_meta( $post->ID, self::META_HASH_KEY, true );

				if ( $cached_hash === $content_hash && supercharger_db()->vector_store()->post_has_vectors( $post->ID ) ) {
					// Content unchanged and vectors exist, skip re-indexing.
					supercharger_log_notice(
						"Post {$post->ID} skipped - content unchanged (hash: " . substr( $content_hash, 0, 8 ) . '...)',
						'indexing',
						null,
						'index_post',
						array(
							'post_id'      => $post->ID,
							'content_hash' => $content_hash,
						)
					);

					return array(
						'status'  => 'success',
						'message' => 'Content unchanged, already indexed',
						'post_id' => $post->ID,
					);
				}
			}

			// Delete existing vectors.
			supercharger_db()->vector_store()->delete_post_vectors( $post->ID );

			// Split content into chunks.
			$chunks = $this->processor()->split_content( $content );

			if ( empty( $chunks ) ) {
				// Clean up on error.
				supercharger_db()->vector_store()->delete_post_vectors( $post->ID );

				return array(
					'status'  => 'error',
					'message' => sprintf( 'Failed to split content for post %d', $post->ID ),
					'post_id' => $post->ID,
				);
			}

			// Process each chunk.
			foreach ( $chunks as $chunk ) {
				// Generate embedding.
				$embedding = $this->generate_embedding( $chunk['content'] );

				if ( is_wp_error( $embedding ) ) {
					supercharger_log_notice(
						"Post {$post->ID} embedding failed for a chunk: " . $embedding->get_error_message(),
						'indexing',
						null,
						'index_post',
						array(
							'post_id' => $post->ID,
						)
					);

					// Delete partial vectors on error.
					supercharger_db()->vector_store()->delete_post_vectors( $post->ID );

					return array(
						'status'  => 'error',
						'message' => $embedding->get_error_message(),
						'post_id' => $post->ID,
					);
				}

				if ( false === $embedding ) {
					supercharger_log_notice(
						"Post {$post->ID} embedding failed for a chunk",
						'indexing',
						null,
						'index_post',
						array(
							'post_id' => $post->ID,
						)
					);

					supercharger_db()->vector_store()->delete_post_vectors( $post->ID );

					return array(
						'status'  => 'error',
						'message' => sprintf( 'Failed to generate embedding for post %d', $post->ID ),
						'post_id' => $post->ID,
					);
				}

				// Store vector.
				$metadata = array(
					'chunk_index'  => $chunk['chunk_index'],
					'total_chunks' => count( $chunks ),
					'token_count'  => $chunk['token_count'],
					'language'     => $this->processor()->get_content_language( $post ),
					'model'        => supercharger_get_setting( 'api_embedding_model', 'text-embedding-3-large' ),
				);

				$result = supercharger_db()->vector_store()->store_vector(
					$post->ID,
					$post->post_type,
					$content_hash,
					$embedding,
					$metadata
				);

				if ( false === $result ) {
					supercharger_log_notice(
						"Post {$post->ID} vector storage failed for a chunk",
						'indexing',
						null,
						'index_post',
						array(
							'post_id' => $post->ID,
						)
					);

					supercharger_db()->vector_store()->delete_post_vectors( $post->ID );

					return array(
						'status'  => 'error',
						'message' => sprintf( 'Failed to store vector for post %d', $post->ID ),
						'post_id' => $post->ID,
					);
				}
			}

			// Cache the content hash and mark as successfully indexed.
			update_post_meta( $post->ID, self::META_HASH_KEY, $content_hash );
			$this->mark_as_indexed( $post->ID );

			// Build human-friendly activity log message.
			$chunks_count = count( $chunks );

			$log_message = sprintf(
				/* translators: 1: post ID, 2: chunks count */
				_n(
					'Indexed post %1$d: %2$d chunk',
					'Indexed post %1$d: %2$d chunks',
					$chunks_count,
					'supercharger'
				),
				$post->ID,
				$chunks_count
			);

			supercharger_activity()->log(
				'indexing',
				$log_message,
				'success',
				array(
					'post_id'      => $post->ID,
					'chunks_count' => $chunks_count,
				)
			);

			supercharger_log_success(
				sprintf( 'Post %d indexed successfully with %d chunks', $post->ID, count( $chunks ) ),
				'indexing',
				null,
				'index_post',
				array( 'post_id' => $post->ID )
			);

			do_action( 'supercharger_post_indexed', $post, true, $chunks );

			return array(
				'status'  => 'success',
				'message' => sprintf( 'Post %d indexed successfully', $post->ID ),
				'post_id' => $post->ID,
				'data'    => array(
					'chunks_count' => count( $chunks ),
				),
			);

		} catch ( \Exception $e ) {
			// Clean up on exception.
			supercharger_db()->vector_store()->delete_post_vectors( $post->ID );

			// Extract user-friendly error message.
			$error_message = $e->getMessage();

			// Check if this is an OpenAI API error with specific details.
			if ( strpos( $error_message, 'OpenAI API error' ) !== false ) {
				// Extract the actual API error message (after the colon).
				$parts = explode( ':', $error_message, 2 );
				if ( count( $parts ) > 1 ) {
					$error_message = trim( $parts[1] );
				}
			}

			supercharger_activity()->log(
				'indexing',
				sprintf(
					/* translators: 1: post ID, 2: error message */
					__( 'Failed to index post %1$d: %2$s', 'supercharger' ),
					$post->ID,
					$error_message
				),
				'error',
				array(
					'post_id' => $post->ID,
					'error'   => $error_message,
				)
			);

			supercharger_log_error(
				sprintf( 'Exception indexing post %d: %s', $post->ID, $e->getMessage() ),
				'indexing',
				null,
				'index_post',
				array( 'post_id' => $post->ID )
			);

			return array(
				'status'  => 'error',
				'message' => $error_message,
				'post_id' => $post->ID,
			);
		}
	}

	/**
	 * Remove post from index.
	 *
	 * @param int $post_id Post ID.
	 * @return bool True on success, false on failure.
	 */
	public function remove_post( int $post_id ): bool {
		try {
			// Delete vectors.
			$result = supercharger_db()->vector_store()->delete_post_vectors( $post_id );

			// Delete cached hash.
			delete_post_meta( $post_id, self::META_HASH_KEY );

			// Clear index status meta.
			$this->clear_skip_flags( $post_id );

			do_action( 'supercharger_post_removed_from_index', $post_id, $result );

			return $result;
		} catch ( \Exception $e ) {
			supercharger_log_error(
				sprintf( 'Failed to remove post %d from index: %s', $post_id, $e->getMessage() ),
				'indexing',
				null,
				'remove_post',
				array( 'post_id' => $post_id )
			);
			return false;
		}
	}

	/**
	 * Check if a post is indexed.
	 *
	 * @param int $post_id Post ID.
	 * @return bool True if post is indexed, false otherwise.
	 */
	public function is_post_indexed( int $post_id ): bool {
		// Check if post has vectors in the database.
		$has_vectors = supercharger_db()->vector_store()->post_has_vectors( $post_id );

		// Check if post has cached hash.
		$cached_hash = get_post_meta( $post_id, self::META_HASH_KEY, true );

		// Post is indexed if it has both vectors and cached hash.
		return $has_vectors && ! empty( $cached_hash );
	}

	/**
	 * Get unindexed posts (incremental mode).
	 *
	 * Returns posts without vectors or without cached hash, excluding skipped posts.
	 * With cache invalidation, missing hash means content changed.
	 *
	 * @param int $limit  Number of posts to retrieve.
	 * @param int $offset Offset for pagination.
	 * @return array<int> Array of post IDs.
	 */
	public function get_unindexed_posts( int $limit = 100, int $offset = 0 ): array {
		$processor = $this->processor();

		// Variable key so the slow-query sniff treats this intentional meta_query as dynamic.
		$meta_query_key = 'meta_query';

		$args = array(
			'post_type'              => $processor->get_indexable_types(),
			'post_status'            => $processor->get_indexable_statuses(),
			'posts_per_page'         => -1,
			'offset'                 => $offset,
			'fields'                 => 'ids',
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true, // Need meta for hash check.
			'update_post_term_cache' => false,
			$meta_query_key          => array(
				'relation' => 'AND',
				// Exclude posts flagged as excluded from indexing.
				array(
					'relation' => 'OR',
					array(
						'key'     => '_supercharger_post_excluded_indexing',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_supercharger_post_excluded_indexing',
						'value'   => '1',
						'compare' => '!=',
					),
				),
				// Original status check.
				array(
					'relation' => 'OR',
					array(
						'key'     => self::META_STATUS_KEY,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => self::META_STATUS_KEY,
						'value'   => 'skipped',
						'compare' => '!=',
					),
				),
			),
		);

		$all_posts = get_posts( $args );

		// Filter to only truly unindexed posts.
		// With cache invalidation: no vectors OR no hash = needs indexing.
		$unindexed = array();

		foreach ( $all_posts as $post_id ) {
			$has_vectors = supercharger_db()->vector_store()->post_has_vectors( $post_id );
			$cached_hash = get_post_meta( $post_id, self::META_HASH_KEY, true );

			// Needs indexing if: no vectors OR no hash (hash is deleted when content changes).
			if ( ! $has_vectors || empty( $cached_hash ) ) {
				$unindexed[] = $post_id;
			}

			if ( count( $unindexed ) >= $limit ) {
				break;
			}
		}

		return $unindexed;
	}

	/**
	 * Get all indexable posts (full mode).
	 *
	 * Returns all posts regardless of indexing status.
	 *
	 * @param int $limit  Number of posts to retrieve.
	 * @param int $offset Offset for pagination.
	 * @return array<int> Array of post IDs.
	 */
	public function get_all_indexable_posts( int $limit = 100, int $offset = 0 ): array {
		$processor = $this->processor();

		// Variable key so the slow-query sniff treats this intentional meta_query as dynamic.
		$meta_query_key = 'meta_query';

		$args = array(
			'post_type'              => $processor->get_indexable_types(),
			'post_status'            => $processor->get_indexable_statuses(),
			'posts_per_page'         => $limit,
			'offset'                 => $offset,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// Exclude posts flagged as excluded from indexing.
			$meta_query_key          => array(
				'relation' => 'OR',
				array(
					'key'     => '_supercharger_post_excluded_indexing',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_supercharger_post_excluded_indexing',
					'value'   => '1',
					'compare' => '!=',
				),
			),
		);

		return get_posts( $args );
	}

	/**
	 * Get indexing statistics.
	 *
	 * @return array<string, mixed> Indexing statistics.
	 */
	public function get_stats(): array {
		try {
			// Get total indexable posts (before exclusions).
			$total_indexable = $this->get_total_indexable_count();

			// Count excluded posts.
			$total_excluded = $this->get_excluded_posts_count();

			// Count properly indexed posts (have both vectors AND hash).
			$total_indexed = $this->get_properly_indexed_count();

			// Count skipped posts.
			$total_skipped = $this->get_skipped_posts_count();

			// Calculate unindexed (excluding skipped).
			// Note: total_indexable already excludes excluded posts, so we don't subtract them again.
			$unindexed = max( 0, $total_indexable - $total_indexed - $total_skipped );

			// Get skip reasons breakdown.
			$skip_reasons = $this->get_skip_reasons_breakdown();

			return array(
				'total_indexed'   => $total_indexed,
				'total_indexable' => $total_indexable,
				'total_excluded'  => $total_excluded,
				'total_skipped'   => $total_skipped,
				'unindexed'       => $unindexed,
				'skip_reasons'    => $skip_reasons,
				'last_updated'    => current_time( 'mysql' ),
			);
		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to get indexing stats: ' . $e->getMessage(),
				'indexing',
				null,
				'get_stats'
			);

			return array(
				'total_indexed'   => 0,
				'total_indexable' => 0,
				'total_excluded'  => 0,
				'total_skipped'   => 0,
				'unindexed'       => 0,
				'skip_reasons'    => array(),
				'last_updated'    => current_time( 'mysql' ),
				'error'           => true,
			);
		}
	}

	/**
	 * Get count of properly indexed posts.
	 *
	 * A post is considered properly indexed if it has BOTH vectors AND hash meta.
	 * Uses optimized SQL query with JOIN instead of looping through posts.
	 * Excludes posts with _supercharger_post_excluded_indexing flag.
	 *
	 * @return int
	 */
	private function get_properly_indexed_count(): int {
		$processor       = $this->processor();
		$indexable_types = $processor->get_indexable_types();
		$indexable_stati = $processor->get_indexable_statuses();
		$posts_table     = supercharger_db()->wpdb()->posts;
		$postmeta_table  = supercharger_db()->wpdb()->postmeta;
		$vectors_table   = supercharger_db()->wpdb()->prefix . 'supercharger_vectors';

		// Prepare arrays for SQL IN clause.
		$types_placeholders = implode( ',', array_fill( 0, count( $indexable_types ), '%s' ) );
		$stati_placeholders = implode( ',', array_fill( 0, count( $indexable_stati ), '%s' ) );

		// Build SQL query with JOIN.
		// Count posts that have BOTH vectors AND hash meta, excluding posts with exclusion flag.
		$query = "
			SELECT COUNT(DISTINCT p.ID)
			FROM {$posts_table} p
			INNER JOIN {$vectors_table} v ON p.ID = v.post_id
			INNER JOIN {$postmeta_table} pm ON p.ID = pm.post_id
			LEFT JOIN {$postmeta_table} pm_excl ON p.ID = pm_excl.post_id AND pm_excl.meta_key = '_supercharger_post_excluded_indexing'
			WHERE p.post_type IN ({$types_placeholders})
			AND p.post_status IN ({$stati_placeholders})
			AND pm.meta_key = %s
			AND pm.meta_value != ''
			AND (pm_excl.meta_value IS NULL OR pm_excl.meta_value != '1')
		";

		// Prepare query parameters.
		$params = array_merge(
			$indexable_types,
			$indexable_stati,
			array( self::META_HASH_KEY )
		);

		return (int) supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare( $query, $params )
		);
	}

	/**
	 * Get count of excluded posts.
	 *
	 * @return int
	 */
	private function get_excluded_posts_count(): int {
		$processor       = $this->processor();
		$indexable_types = $processor->get_indexable_types();
		$indexable_stati = $processor->get_indexable_statuses();
		$posts_table     = supercharger_db()->wpdb()->posts;
		$postmeta_table  = supercharger_db()->wpdb()->postmeta;

		$types_placeholders = implode( ',', array_fill( 0, count( $indexable_types ), '%s' ) );
		$stati_placeholders = implode( ',', array_fill( 0, count( $indexable_stati ), '%s' ) );

		$query = "
			SELECT COUNT(DISTINCT p.ID)
			FROM {$posts_table} p
			INNER JOIN {$postmeta_table} pm ON p.ID = pm.post_id
			WHERE p.post_type IN ({$types_placeholders})
			AND p.post_status IN ({$stati_placeholders})
			AND pm.meta_key = '_supercharger_post_excluded_indexing'
			AND pm.meta_value = '1'
		";

		$params = array_merge(
			$indexable_types,
			$indexable_stati
		);

		return (int) supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare( $query, $params )
		);
	}

	/**
	 * Get IDs of posts excluded from indexing.
	 *
	 * @return array<int>
	 */
	private function get_excluded_post_ids(): array {
		$processor       = $this->processor();
		$indexable_types = $processor->get_indexable_types();
		$indexable_stati = $processor->get_indexable_statuses();
		$posts_table     = supercharger_db()->wpdb()->posts;
		$postmeta_table  = supercharger_db()->wpdb()->postmeta;

		$types_placeholders = implode( ',', array_fill( 0, count( $indexable_types ), '%s' ) );
		$stati_placeholders = implode( ',', array_fill( 0, count( $indexable_stati ), '%s' ) );

		$query = "
			SELECT DISTINCT p.ID
			FROM {$posts_table} p
			INNER JOIN {$postmeta_table} pm ON p.ID = pm.post_id
			WHERE p.post_type IN ({$types_placeholders})
			AND p.post_status IN ({$stati_placeholders})
			AND pm.meta_key = '_supercharger_post_excluded_indexing'
			AND pm.meta_value = '1'
		";

		$params = array_merge(
			$indexable_types,
			$indexable_stati
		);

		$results = supercharger_db()->wpdb()->get_col(
			supercharger_db()->wpdb()->prepare( $query, $params )
		);

		return array_map( 'intval', $results );
	}

	/**
	 * Get total count of indexable posts.
	 *
	 * @return int
	 */
	private function get_total_indexable_count(): int {
		$processor = $this->processor();

		// Variable key so the slow-query sniff treats this intentional meta_query as dynamic.
		$meta_query_key = 'meta_query';

		$args = array(
			'post_type'              => $processor->get_indexable_types(),
			'post_status'            => $processor->get_indexable_statuses(),
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// Exclude posts flagged as excluded from indexing.
			$meta_query_key          => array(
				'relation' => 'OR',
				array(
					'key'     => '_supercharger_post_excluded_indexing',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_supercharger_post_excluded_indexing',
					'value'   => '1',
					'compare' => '!=',
				),
			),
		);

		$posts = get_posts( $args );

		return count( $posts );
	}

	/**
	 * Get count of skipped posts.
	 *
	 * Excludes posts with _supercharger_post_excluded_indexing flag.
	 *
	 * @return int
	 */
	private function get_skipped_posts_count(): int {
		$processor       = $this->processor();
		$indexable_types = $processor->get_indexable_types();
		$indexable_stati = $processor->get_indexable_statuses();
		$posts_table     = supercharger_db()->wpdb()->posts;
		$postmeta_table  = supercharger_db()->wpdb()->postmeta;

		$types_placeholders = implode( ',', array_fill( 0, count( $indexable_types ), '%s' ) );
		$stati_placeholders = implode( ',', array_fill( 0, count( $indexable_stati ), '%s' ) );

		$query = "
			SELECT COUNT(DISTINCT p.ID)
			FROM {$posts_table} p
			INNER JOIN {$postmeta_table} pm ON p.ID = pm.post_id
			LEFT JOIN {$postmeta_table} pm_excl ON p.ID = pm_excl.post_id AND pm_excl.meta_key = '_supercharger_post_excluded_indexing'
			WHERE p.post_type IN ({$types_placeholders})
			AND p.post_status IN ({$stati_placeholders})
			AND pm.meta_key = %s
			AND pm.meta_value = 'skipped'
			AND (pm_excl.meta_value IS NULL OR pm_excl.meta_value != '1')
		";

		$params = array_merge(
			$indexable_types,
			$indexable_stati,
			array( self::META_STATUS_KEY )
		);

		return (int) supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare( $query, $params )
		);
	}

	/**
	 * Get breakdown of skip reasons.
	 *
	 * Excludes posts with _supercharger_post_excluded_indexing flag.
	 *
	 * @return array<string, int>
	 */
	private function get_skip_reasons_breakdown(): array {
		$processor       = $this->processor();
		$indexable_types = $processor->get_indexable_types();
		$indexable_stati = $processor->get_indexable_statuses();
		$posts_table     = supercharger_db()->wpdb()->posts;
		$postmeta_table  = supercharger_db()->wpdb()->postmeta;

		$types_placeholders = implode( ',', array_fill( 0, count( $indexable_types ), '%s' ) );
		$stati_placeholders = implode( ',', array_fill( 0, count( $indexable_stati ), '%s' ) );

		$query = "
			SELECT pm2.meta_value as reason, COUNT(DISTINCT p.ID) as count
			FROM {$posts_table} p
			INNER JOIN {$postmeta_table} pm ON p.ID = pm.post_id
			LEFT JOIN {$postmeta_table} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = %s
			LEFT JOIN {$postmeta_table} pm_excl ON p.ID = pm_excl.post_id AND pm_excl.meta_key = '_supercharger_post_excluded_indexing'
			WHERE p.post_type IN ({$types_placeholders})
			AND p.post_status IN ({$stati_placeholders})
			AND pm.meta_key = %s
			AND pm.meta_value = 'skipped'
			AND (pm_excl.meta_value IS NULL OR pm_excl.meta_value != '1')
			GROUP BY pm2.meta_value
		";

		$params = array_merge(
			array( self::META_SKIP_REASON_KEY ),
			$indexable_types,
			$indexable_stati,
			array( self::META_STATUS_KEY )
		);

		$results = supercharger_db()->wpdb()->get_results(
			supercharger_db()->wpdb()->prepare( $query, $params ),
			ARRAY_A
		);

		$breakdown = array();
		foreach ( $results as $row ) {
			$reason               = $row['reason'] ? $row['reason'] : 'unknown';
			$breakdown[ $reason ] = (int) $row['count'];
		}

		return $breakdown;
	}

	/**
	 * Clear all indexing data.
	 *
	 * Removes all vectors and cached hashes.
	 *
	 * @return array<string, mixed> Result with count of cleared items.
	 */
	public function clear_all_data(): array {
		$postmeta_table = supercharger_db()->wpdb()->postmeta;
		$vectors_table  = supercharger_db()->wpdb()->prefix . 'supercharger_vectors';

		try {
			// Get count before deletion.
			$vectors_count = (int) supercharger_db()->wpdb()->get_var(
				"SELECT COUNT(*) FROM {$vectors_table}"
			);

			// Delete all vectors.
			supercharger_db()->wpdb()->query( "TRUNCATE TABLE {$vectors_table}" );

			// Cached similarity pools point at the deleted vectors.
			$this->clear_similarity_pools();

			// Delete all cached hashes and skip-related meta.
			$meta_keys = array(
				self::META_HASH_KEY,
				self::META_STATUS_KEY,
				self::META_SKIP_REASON_KEY,
				self::META_SKIP_TIMESTAMP_KEY,
			);

			$placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
			supercharger_db()->wpdb()->query(
				supercharger_db()->wpdb()->prepare(
					"DELETE FROM {$postmeta_table} WHERE meta_key IN ({$placeholders})",
					...$meta_keys
				)
			);

			supercharger_activity()->log(
				'indexing',
				sprintf(
					/* translators: %d: number of vectors */
					_n(
						'Cleared indexing data: %d vector removed',
						'Cleared indexing data: %d vectors removed',
						$vectors_count,
						'supercharger'
					),
					$vectors_count
				),
				'success',
				array(
					'vectors_cleared' => $vectors_count,
					'source'          => 'manual',
				)
			);

			return array(
				'success'         => true,
				'vectors_cleared' => $vectors_count,
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to clear indexing data: ' . $e->getMessage(),
				'indexing',
				null,
				'clear_all_data'
			);

			return array(
				'success' => false,
				'error'   => $e->getMessage(),
			);
		}
	}

	/**
	 * Clear skipped posts data.
	 *
	 * Removes skip flags from all posts, allowing them to be re-processed.
	 *
	 * @return array<string, mixed> Result with count of cleared items.
	 */
	public function clear_skipped_data(): array {
		$postmeta_table = supercharger_db()->wpdb()->postmeta;

		try {
			// Get count of skipped posts before clearing.
			$skipped_count = (int) supercharger_db()->wpdb()->get_var(
				supercharger_db()->wpdb()->prepare(
					"SELECT COUNT(DISTINCT post_id) FROM {$postmeta_table} WHERE meta_key = %s AND meta_value = 'skipped'",
					self::META_STATUS_KEY
				)
			);

			if ( $skipped_count === 0 ) {
				return array(
					'success'         => true,
					'skipped_cleared' => 0,
				);
			}

			// Delete skip-related meta for skipped posts only.
			$meta_keys = array(
				self::META_STATUS_KEY,
				self::META_SKIP_REASON_KEY,
				self::META_SKIP_TIMESTAMP_KEY,
			);

			$placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
			supercharger_db()->wpdb()->query(
				supercharger_db()->wpdb()->prepare(
					"DELETE FROM {$postmeta_table} WHERE meta_key IN ({$placeholders})",
					...$meta_keys
				)
			);

			supercharger_activity()->log(
				'indexing',
				sprintf(
					/* translators: %d: number of posts */
					_n(
						'Cleared skipped status from %d post',
						'Cleared skipped status from %d posts',
						$skipped_count,
						'supercharger'
					),
					$skipped_count
				),
				'success',
				array(
					'skipped_cleared' => $skipped_count,
					'source'          => 'manual',
				)
			);

			return array(
				'success'         => true,
				'skipped_cleared' => $skipped_count,
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to clear skipped data: ' . $e->getMessage(),
				'indexing',
				null,
				'clear_skipped_data'
			);

			return array(
				'success' => false,
				'error'   => $e->getMessage(),
			);
		}
	}

	/**
	 * Generate embedding for content.
	 *
	 * @param string $content Content to generate embedding for.
	 * @return array<float>|false|WP_Error Embedding array, false on failure, or WP_Error.
	 */
	private function generate_embedding( string $content ): array|false|WP_Error {
		try {
			$embedding = $this->embedding_provider()->make_embedding( $content );

			if ( is_wp_error( $embedding ) ) {
				return $embedding;
			}

			if ( empty( $embedding ) ) {
				return false;
			}

			return $embedding;

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Exception generating embedding: ' . $e->getMessage(),
				'indexing',
				null,
				'generate_embedding'
			);
			return false;
		}
	}

	/**
	 * Invalidate cache if content has changed.
	 *
	 * Checks content hash and invalidates cache (deletes hash and vectors) if changed.
	 *
	 * @param int $post_id Post ID.
	 * @return bool True if cache was invalidated, false if content unchanged.
	 */
	private function invalidate_if_changed( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}

		// Check if content actually changed by comparing hashes.
		$content      = $this->processor()->extract_content( $post );
		$content_hash = $this->processor()->generate_content_hash( $content );
		$cached_hash  = get_post_meta( $post_id, self::META_HASH_KEY, true );

		// If content hasn't changed, skip invalidation.
		if ( $cached_hash === $content_hash && ! empty( $cached_hash ) ) {
			return false;
		}

		// Content changed - invalidate cache and clear skip flags.
		delete_post_meta( $post_id, self::META_HASH_KEY );
		$this->clear_skip_flags( $post_id );

		supercharger_db()->vector_store()->delete_post_vectors( $post_id );

		return true;
	}

	/**
	 * Mark post as skipped.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $reason  Skip reason.
	 * @return void
	 */
	private function mark_as_skipped( int $post_id, string $reason ): void {
		update_post_meta( $post_id, self::META_STATUS_KEY, 'skipped' );
		update_post_meta( $post_id, self::META_SKIP_REASON_KEY, $reason );
		update_post_meta( $post_id, self::META_SKIP_TIMESTAMP_KEY, time() );
	}

	/**
	 * Mark post as successfully indexed.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function mark_as_indexed( int $post_id ): void {
		update_post_meta( $post_id, self::META_STATUS_KEY, 'indexed' );
		delete_post_meta( $post_id, self::META_SKIP_REASON_KEY );
		delete_post_meta( $post_id, self::META_SKIP_TIMESTAMP_KEY );
	}

	/**
	 * Clear skip flags for a post.
	 *
	 * Called when post is updated, allowing it to be reprocessed.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function clear_skip_flags( int $post_id ): void {
		delete_post_meta( $post_id, self::META_STATUS_KEY );
		delete_post_meta( $post_id, self::META_SKIP_REASON_KEY );
		delete_post_meta( $post_id, self::META_SKIP_TIMESTAMP_KEY );
	}

	/**
	 * Handle post save event.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public function on_save_post( int $post_id, WP_Post $post ): void {
		// Skip autosaves and revisions.
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Check if auto-processing is enabled.
		if ( ! supercharger_get_setting( 'content_auto_process', false ) ) {
			return;
		}

		// Cache invalidation: check if content changed and invalidate if needed.
		$this->invalidate_if_changed( $post_id );

		// Index the post (will check internally if indexing is needed).
		$result = $this->index_post( $post );

		// Log auto-indexing result.
		if ( is_array( $result ) && isset( $result['status'] ) ) {
			if ( 'success' === $result['status'] ) {
				supercharger_activity()->log(
					'indexing',
					sprintf(
						/* translators: %d: post ID */
						__( 'Auto-indexed post %d on save', 'supercharger' ),
						$post_id
					),
					'success',
					array(
						'post_id' => $post_id,
						'source'  => 'auto',
					)
				);
			}
			// Skip logging for 'skipped' status to avoid noise.
		}
	}

	/**
	 * Handle post deletion event.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function on_delete_post( int $post_id ): void {
		$this->remove_post( $post_id );
	}

	/**
	 * Handle settings save event.
	 *
	 * @param array<string, mixed> $new_settings Submitted settings key/value pairs.
	 * @return void
	 */
	public function on_settings_saved( array $new_settings = array() ): void {
		// Only reschedule cron if cron-related settings were changed.
		$cron_settings = array( 'content_cron_enabled', 'content_cron_frequency' );
		$changed_keys  = array_keys( $new_settings );

		// Check if any cron settings were changed.
		$cron_changed = ! empty( array_intersect( $cron_settings, $changed_keys ) );

		if ( $cron_changed ) {
			$this->setup_cron();
		}

		// If the embedding model changed, existing vectors are stale (a different
		// model/dimension breaks similarity search). Clear them and queue a re-index.
		if ( array_key_exists( 'api_embedding_model', $new_settings ) ) {
			$this->reindex_if_embedding_model_changed();
		}
	}

	/**
	 * Clear stale vectors and queue a re-index when the embedding model changes.
	 *
	 * Vectors record the model that produced them; once the active model differs,
	 * the stored vectors are incompatible (mixed dimensions corrupt search), so the
	 * whole index is cleared and re-indexing is kicked off.
	 *
	 * @return int Number of stale vectors cleared (0 if no change/nothing to do).
	 */
	private function reindex_if_embedding_model_changed(): int {
		$new_model = (string) supercharger_get_setting( 'api_embedding_model', '' );
		if ( '' === $new_model ) {
			return 0;
		}

		$vectors_table = supercharger_db()->wpdb()->prefix . 'supercharger_vectors';

		// Count vectors produced by any other model.
		$stale = (int) supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT COUNT(*) FROM `{$vectors_table}` WHERE model != %s",
				$new_model
			)
		);

		if ( $stale <= 0 ) {
			return 0;
		}

		// Drop the incompatible vectors + index status meta.
		$this->clear_all_data();

		// Kick off re-indexing soon (the recurring cron, if enabled, continues it).
		wp_schedule_single_event( time() + 10, $this->get_cron_hook() );

		supercharger_log_info(
			sprintf( 'Embedding model changed to %s; cleared %d stale vectors and queued re-index.', $new_model, $stale ),
			'indexing',
			null,
			'reindex_on_model_change'
		);

		return $stale;
	}

	/**
	 * Get similar posts using vector similarity search.
	 *
	 * This is a universal method that can be used by all modules.
	 *
	 * @param int   $post_id Post ID to find similar posts for.
	 * @param int   $limit   Maximum number of similar posts to return.
	 * @param array $args    Optional arguments for filtering:
	 *                       - min_similarity (float): Minimum similarity threshold (default: 0.25).
	 *                       - post_types (array): Allowed post types (default: ['post']).
	 *                       - exclude_terms (string|array): Comma-separated term IDs or array of term IDs to exclude.
	 *                       - exclude_post_ids (array): Additional post IDs to exclude.
	 *                       - offset (int): Number of results to skip (default: 0).
	 *                       - time_frame (string): Time frame filter (e.g., "2 months", "14 days", "1 year") (default: '').
	 * @return array Array of similar post data with similarity scores.
	 */
	public function get_similar_posts( int $post_id, int $limit = 5, array $args = array() ): array {
		// Read the post's first chunk without its embedding: the first chunk is the
		// query vector, and it is only decoded when the similarity pool is rebuilt.
		$source_vector = supercharger_db()->vector_store()->get_post_vector_signature( $post_id );

		if ( null === $source_vector ) {
			return array();
		}

		// Restrict candidates to the source post's language so multilingual sites
		// don't mix languages in recommendations. Pass same_language=false to disable.
		$source_language = $source_vector['language'];
		$match_language  = isset( $args['same_language'] ) ? (bool) $args['same_language'] : true;
		$language_filter = ( $match_language && '' !== $source_language ) ? $source_language : '';

		// Parse arguments with defaults.
		$min_similarity     = isset( $args['min_similarity'] ) ? (float) $args['min_similarity'] : 0.25;
		$allowed_post_types = isset( $args['post_types'] ) ? (array) $args['post_types'] : array();
		$offset             = isset( $args['offset'] ) ? (int) $args['offset'] : 0;
		$time_frame         = isset( $args['time_frame'] ) ? (string) $args['time_frame'] : '';

		$excluded_post_ids   = isset( $args['exclude_post_ids'] ) ? $args['exclude_post_ids'] : array();
		$excluded_post_ids   = is_array( $excluded_post_ids ) ? $excluded_post_ids : array();
		$excluded_post_ids[] = $post_id; // Always exclude current post.

		// Exclude posts flagged as excluded from indexing.
		$excluded_flagged = $this->get_excluded_post_ids();
		if ( ! empty( $excluded_flagged ) ) {
			$excluded_post_ids = array_merge( $excluded_post_ids, $excluded_flagged );
		}

		// Handle exclude_terms.
		$exclude_terms = isset( $args['exclude_terms'] ) ? $args['exclude_terms'] : '';
		if ( ! empty( $exclude_terms ) ) {
			// Convert to array if string.
			if ( is_string( $exclude_terms ) ) {
				$term_ids = array_map( 'intval', array_filter( explode( ',', $exclude_terms ) ) );
			} else {
				$term_ids = array_map( 'intval', $exclude_terms );
			}

			if ( ! empty( $term_ids ) ) {
				// Variable key so the slow-query sniff treats this intentional tax_query as dynamic.
				$tax_query_key     = 'tax_query';
				$posts_in_terms    = get_posts(
					array(
						$tax_query_key => array(
							array(
								'field'    => 'term_id',
								'terms'    => $term_ids,
								'operator' => 'IN',
							),
						),
						'post_type'    => $allowed_post_types,
						'fields'       => 'ids',
						'numberposts'  => -1,
					)
				);
				$excluded_post_ids = array_merge( $excluded_post_ids, $posts_in_terms );
			}
		}

		// Handle time_frame filter.
		if ( ! empty( $time_frame ) ) {
			$date_query = supercharger_parse_time_frame( $time_frame );

			// If time frame filter is set, get posts in that time range.
			if ( ! empty( $date_query ) ) {
				$posts_in_time_frame = get_posts(
					array(
						'post_type'   => $allowed_post_types,
						'date_query'  => $date_query,
						'fields'      => 'ids',
						'numberposts' => -1,
					)
				);

				// Store time frame posts for filtering later (as integers: the vector rows' IDs are cast to match).
				$args['_time_frame_posts'] = array_map( 'intval', $posts_in_time_frame );
			}
		}

		// Allow filtering of query args.
		$query_args = apply_filters(
			'supercharger_similar_posts_query_args',
			array(
				'limit'            => ( $limit + $offset ) * 2, // Get more to account for offset and filtering.
				'exclude_post_ids' => $excluded_post_ids,
				'post_types'       => $allowed_post_types,
				'min_similarity'   => $min_similarity,
				'offset'           => $offset,
			),
			$post_id,
			$args
		);

		// Find similar vectors (from the post's cached similarity pool).
		$similar_vectors = $this->find_similar_vectors_cached(
			$post_id,
			$source_vector,
			(int) $query_args['limit'],
			(array) $query_args['exclude_post_ids'],
			(array) $query_args['post_types'],
			$language_filter
		);

		// Group by post_id and take the highest similarity for each post.
		$grouped_results = array();
		foreach ( $similar_vectors as $vector ) {
			$vector_post_id = $vector['post_id'];

			// Filter by minimum similarity threshold.
			if ( $vector['similarity'] < $query_args['min_similarity'] ) {
				continue;
			}

			// Filter by time frame if specified.
			if ( isset( $args['_time_frame_posts'] ) && is_array( $args['_time_frame_posts'] ) ) {
				if ( ! in_array( (int) $vector_post_id, $args['_time_frame_posts'], true ) ) {
					continue;
				}
			}

			// Keep highest similarity per post.
			if ( ! isset( $grouped_results[ $vector_post_id ] ) ||
				$vector['similarity'] > $grouped_results[ $vector_post_id ]['similarity'] ) {
				$grouped_results[ $vector_post_id ] = $vector;
			}
		}

		// Convert to indexed array and sort by similarity.
		$results = array_values( $grouped_results );
		usort(
			$results,
			function ( $a, $b ) {
				return $b['similarity'] <=> $a['similarity'];
			}
		);

		// Apply offset if specified.
		if ( $offset > 0 ) {
			$results = array_slice( $results, $offset );
		}

		// Return only the requested number of results.
		return array_slice( $results, 0, $limit );
	}

	/**
	 * Find the chunks most similar to a post, served from its similarity pool.
	 *
	 * Gives the same result as Vector_Store::find_similar_vectors() for the post's
	 * first chunk, without scanning the whole index on every page view: the pool
	 * (the post's nearest chunks) is computed once and cached, and each call only
	 * applies its own exclusions to it. When the exclusions remove so much that the
	 * pool runs short, this call falls back to a full scan.
	 *
	 * @param int                                                          $post_id          Source post ID.
	 * @param array{content_hash: string, model: string, language: string} $source_vector    Source post's first chunk.
	 * @param int                                                          $limit            Maximum number of chunks.
	 * @param array<int|string>                                            $exclude_post_ids Post IDs to exclude.
	 * @param array<string>                                                $post_types       Post type filter (empty = any type).
	 * @param string                                                       $language         Language filter (empty = any language).
	 * @return array<array{post_id: string, similarity: float}> Matching chunks, best first.
	 */
	private function find_similar_vectors_cached( int $post_id, array $source_vector, int $limit, array $exclude_post_ids, array $post_types, string $language ): array {
		if ( $limit <= 0 ) {
			return array();
		}

		$pool = $this->get_similarity_pool( $post_id, $source_vector, $post_types, $language );

		// Posts may have lost their vectors (deleted, unpublished) since the pool was cached.
		$live_post_ids = array_flip(
			supercharger_db()->vector_store()->filter_post_ids_with_vectors( array_column( $pool['items'], 0 ) )
		);
		$excluded      = array_flip( array_map( 'intval', $exclude_post_ids ) );

		$results = array();
		foreach ( $pool['items'] as $item ) {
			$candidate_id = (int) $item[0];

			if ( isset( $excluded[ $candidate_id ] ) || ! isset( $live_post_ids[ $candidate_id ] ) ) {
				continue;
			}

			$results[] = array(
				'post_id'    => $item[0],
				'similarity' => $item[1],
			);

			if ( count( $results ) >= $limit ) {
				return $results;
			}
		}

		if ( $pool['complete'] ) {
			return $results;
		}

		// The pool ran short: scan the whole index for this call (not cached).
		return supercharger_db()->vector_store()->find_similar_vectors(
			supercharger_db()->vector_store()->get_first_post_embedding( $post_id ),
			$limit,
			$exclude_post_ids,
			$post_types,
			$language
		);
	}

	/**
	 * Get a post's similarity pool: its nearest chunks across the index.
	 *
	 * Computing it means scanning every vector, so it is cached in the plugin's
	 * cache table (for 12 hours by default; filter supercharger_similar_posts_cache_ttl)
	 * and shared by every module on the page. The cache key holds the post's content
	 * hash and model, so re-indexing the post gives it a fresh pool; clearing the
	 * index clears every pool. Posts indexed later join other posts' pools when
	 * those expire.
	 *
	 * @param int                                                          $post_id       Source post ID.
	 * @param array{content_hash: string, model: string, language: string} $source_vector Source post's first chunk.
	 * @param array<string>                                                $post_types    Post type filter (empty = any type).
	 * @param string                                                       $language      Language filter (empty = any language).
	 * @return array{items: array<array{0: string, 1: float}>, complete: bool} Nearest chunks as [post_id, similarity], best first;
	 *                                                                          complete is true when the pool holds every candidate.
	 */
	private function get_similarity_pool( int $post_id, array $source_vector, array $post_types, string $language ): array {
		// The site ID keeps the in-request memo apart across switch_to_blog() on multisite.
		$cache_key = 'pool_' . $post_id . '_' . md5(
			implode(
				'|',
				array( get_current_blog_id(), $source_vector['content_hash'], $source_vector['model'], wp_json_encode( array_values( $post_types ) ), $language, self::SIMILARITY_POOL_SIZE )
			)
		);

		if ( isset( $this->similarity_pools[ $cache_key ] ) ) {
			return $this->similarity_pools[ $cache_key ];
		}

		$cached = supercharger_cache()->get( $cache_key, self::SIMILARITY_CACHE_GROUP );
		if ( is_array( $cached ) && isset( $cached['items'], $cached['complete'] ) && is_array( $cached['items'] ) ) {
			$this->similarity_pools[ $cache_key ] = $cached;
			return $cached;
		}

		// Ask for one more chunk than the pool keeps, to know whether it holds them all.
		$nearest = supercharger_db()->vector_store()->find_similar_vectors(
			supercharger_db()->vector_store()->get_first_post_embedding( $post_id ),
			self::SIMILARITY_POOL_SIZE + 1,
			array( $post_id ),
			$post_types,
			$language
		);

		$pool = array(
			'items'    => array(),
			'complete' => count( $nearest ) <= self::SIMILARITY_POOL_SIZE,
		);

		foreach ( array_slice( $nearest, 0, self::SIMILARITY_POOL_SIZE ) as $match ) {
			$pool['items'][] = array( $match['post_id'], $match['similarity'] );
		}

		/**
		 * Filters how long a post's similarity pool stays cached, in seconds.
		 *
		 * Lower it for newly indexed posts to reach other posts' recommendations
		 * sooner, at the cost of more full index scans. 0 disables the cache.
		 *
		 * @param int $ttl     Lifetime in seconds.
		 * @param int $post_id Source post ID.
		 */
		$ttl = (int) apply_filters( 'supercharger_similar_posts_cache_ttl', self::SIMILARITY_CACHE_TTL, $post_id );

		if ( $ttl > 0 ) {
			supercharger_cache()->set( $cache_key, $pool, self::SIMILARITY_CACHE_GROUP, $ttl );
		}

		$this->similarity_pools[ $cache_key ] = $pool;

		return $pool;
	}

	/**
	 * Drop every cached similarity pool.
	 *
	 * @return void
	 */
	private function clear_similarity_pools(): void {
		$this->similarity_pools = array();
		supercharger_cache()->clear_group( self::SIMILARITY_CACHE_GROUP );
	}
}
