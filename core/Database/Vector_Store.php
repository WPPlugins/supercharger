<?php
/**
 * Vector Database Manager for Supercharger
 *
 * Handles CRUD operations for vector embeddings in the database.
 *
 * @package Supercharger\Core\Database
 */

declare(strict_types=1);

namespace Supercharger\Core\Database;

use WP_Post;

/**
 * Manages vector storage and retrieval operations.
 */
class Vector_Store {

	/**
	 * Store vector for a post chunk.
	 *
	 * Uses INSERT ON DUPLICATE KEY UPDATE to handle race conditions and re-indexing.
	 *
	 * @param int                  $post_id Post ID.
	 * @param string               $post_type Post type.
	 * @param string               $content_hash Content hash.
	 * @param array<float>         $embedding Vector embedding.
	 * @param array<string, mixed> $metadata Additional metadata.
	 * @return int|false Insert ID on success, false on failure.
	 */
	public function store_vector( int $post_id, string $post_type, string $content_hash, array $embedding, array $metadata = array() ): int|false {
		$table_name = supercharger_schema()->get_vectors_table_name();

		$embedding_json = wp_json_encode( $embedding );
		$model          = $metadata['model'] ?? 'text-embedding-3-large';
		$language       = $metadata['language'] ?? 'en';
		$chunk_index    = $metadata['chunk_index'] ?? 0;
		$total_chunks   = $metadata['total_chunks'] ?? 1;
		$token_count    = $metadata['token_count'] ?? 0;
		$current_time   = current_time( 'mysql' );

		// Use INSERT ... ON DUPLICATE KEY UPDATE to handle race conditions.
		// The unique key is on (post_id, chunk_index), so if this combination exists,
		// it will update instead of failing with duplicate entry error.
		$sql = supercharger_db()->wpdb()->prepare(
			"INSERT INTO `{$table_name}`
			(`post_id`, `post_type`, `content_hash`, `embedding`, `model`, `language`, `chunk_index`, `total_chunks`, `token_count`, `indexed_at`, `updated_at`)
			VALUES (%d, %s, %s, %s, %s, %s, %d, %d, %d, %s, %s)
			ON DUPLICATE KEY UPDATE
				`content_hash` = VALUES(`content_hash`),
				`embedding` = VALUES(`embedding`),
				`model` = VALUES(`model`),
				`language` = VALUES(`language`),
				`total_chunks` = VALUES(`total_chunks`),
				`token_count` = VALUES(`token_count`),
				`updated_at` = VALUES(`updated_at`)",
			$post_id,
			$post_type,
			$content_hash,
			$embedding_json,
			$model,
			$language,
			$chunk_index,
			$total_chunks,
			$token_count,
			$current_time,
			$current_time
		);

		$result = supercharger_db()->wpdb()->query( $sql );

		// Note: insert_id will be 0 on UPDATE, but we still return it for consistency
		return false !== $result ? supercharger_db()->wpdb()->insert_id : false;
	}

	/**
	 * Update existing vector.
	 *
	 * @param int                  $vector_id Vector ID.
	 * @param array<float>         $embedding New embedding.
	 * @param array<string, mixed> $metadata Additional metadata.
	 * @return bool True on success, false on failure.
	 */
	public function update_vector( int $vector_id, array $embedding, array $metadata = array() ): bool {
		$table_name = supercharger_schema()->get_vectors_table_name();

		$data = array(
			'embedding'  => wp_json_encode( $embedding ),
			'updated_at' => current_time( 'mysql' ),
		);

		$formats = array( '%s', '%s' );

		// Update optional metadata.
		if ( isset( $metadata['model'] ) ) {
			$data['model'] = $metadata['model'];
			$formats[]     = '%s';
		}

		if ( isset( $metadata['token_count'] ) ) {
			$data['token_count'] = $metadata['token_count'];
			$formats[]           = '%d';
		}

		$result = supercharger_db()->wpdb()->update(
			$table_name,
			$data,
			array( 'id' => $vector_id ),
			$formats,
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get vectors for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<array<string, mixed>> Array of vectors with metadata.
	 */
	public function get_post_vectors( int $post_id ): array {
		$table_name = supercharger_schema()->get_vectors_table_name();

		$results = supercharger_db()->wpdb()->get_results(
			supercharger_db()->wpdb()->prepare(
				"SELECT * FROM `{$table_name}` WHERE post_id = %d ORDER BY chunk_index ASC",
				$post_id
			),
			ARRAY_A
		);

		if ( empty( $results ) ) {
			return array();
		}

		// Decode embeddings.
		foreach ( $results as &$result ) {
			$result['embedding'] = json_decode( $result['embedding'], true );
		}

		return $results;
	}

	/**
	 * Delete vectors for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool True on success, false on failure.
	 */
	public function delete_post_vectors( int $post_id ): bool {
		$table_name = supercharger_schema()->get_vectors_table_name();

		$result = supercharger_db()->wpdb()->delete(
			$table_name,
			array( 'post_id' => $post_id ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Check if post has vectors.
	 *
	 * @param int $post_id Post ID.
	 * @return bool True if post has vectors, false otherwise.
	 */
	public function post_has_vectors( int $post_id ): bool {
		$table_name = supercharger_schema()->get_vectors_table_name();

		$count = supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT COUNT(*) FROM `{$table_name}` WHERE post_id = %d",
				$post_id
			)
		);

		return $count > 0;
	}

	/**
	 * Get vector by content hash.
	 *
	 * @param string $content_hash Content hash.
	 * @return array<string, mixed>|null Vector data or null if not found.
	 */
	public function get_vector_by_hash( string $content_hash ): ?array {
		$table_name = supercharger_schema()->get_vectors_table_name();

		$result = supercharger_db()->wpdb()->get_row(
			supercharger_db()->wpdb()->prepare(
				"SELECT * FROM `{$table_name}` WHERE content_hash = %s LIMIT 1",
				$content_hash
			),
			ARRAY_A
		);

		if ( empty( $result ) ) {
			return null;
		}

		// Decode embedding.
		$result['embedding'] = json_decode( $result['embedding'], true );

		return $result;
	}

	/**
	 * Find similar vectors using cosine similarity.
	 *
	 * Note: This is a basic implementation. For production, consider using
	 * specialized vector databases or database extensions like pgvector.
	 *
	 * @param array<float> $query_vector Query vector.
	 * @param int          $limit Maximum number of results.
	 * @param array<int>   $exclude_post_ids Post IDs to exclude.
	 * @param string       $post_type Post type filter.
	 * @param string       $language Language filter (empty = any language).
	 * @return array<array<string, mixed>> Similar vectors with similarity scores.
	 */
	public function find_similar_vectors( array $query_vector, int $limit = 10, array $exclude_post_ids = array(), string $post_type = '', string $language = '' ): array {
		$table_name = supercharger_schema()->get_vectors_table_name();

		// Build WHERE clause.
		$where_conditions = array();
		$prepare_values   = array();

		if ( ! empty( $exclude_post_ids ) ) {
			$placeholders       = str_repeat( '%d,', count( $exclude_post_ids ) );
			$placeholders       = rtrim( $placeholders, ',' );
			$where_conditions[] = "post_id NOT IN ({$placeholders})";
			$prepare_values     = array_merge( $prepare_values, $exclude_post_ids );
		}

		if ( ! empty( $post_type ) ) {
			$where_conditions[] = 'post_type = %s';
			$prepare_values[]   = $post_type;
		}

		if ( '' !== $language ) {
			$where_conditions[] = 'language = %s';
			$prepare_values[]   = $language;
		}

		$where_clause = ! empty( $where_conditions ) ? 'WHERE ' . implode( ' AND ', $where_conditions ) : '';

		// Get all vectors (in production, this should be optimized).
		$sql = "SELECT * FROM `{$table_name}` {$where_clause}";

		if ( ! empty( $prepare_values ) ) {
			$sql = supercharger_db()->wpdb()->prepare( $sql, $prepare_values );
		}

		$results = supercharger_db()->wpdb()->get_results( $sql, ARRAY_A );

		if ( empty( $results ) ) {
			return array();
		}

		$similarities = array();

		foreach ( $results as $result ) {
			$stored_vector = json_decode( $result['embedding'], true );

			if ( empty( $stored_vector ) ) {
				continue;
			}

			$similarity = $this->cosine_similarity( $query_vector, $stored_vector );

			$similarities[] = array_merge( $result, array( 'similarity' => $similarity ) );
		}

		// Sort by similarity (highest first).
		usort(
			$similarities,
			function ( $a, $b ) {
				return $b['similarity'] <=> $a['similarity'];
			}
		);

		// Return top results.
		return array_slice( $similarities, 0, $limit );
	}

	/**
	 * Get indexing statistics.
	 *
	 * @return array<string, mixed> Statistics array.
	 */
	public function get_stats(): array {
		$vectors_table = supercharger_schema()->get_vectors_table_name();

		$total_vectors = supercharger_db()->wpdb()->get_var( "SELECT COUNT(*) FROM `{$vectors_table}`" );

		$total_posts = supercharger_db()->wpdb()->get_var( "SELECT COUNT(DISTINCT post_id) FROM `{$vectors_table}`" );

		return array(
			'total_vectors' => (int) $total_vectors,
			'total_posts'   => (int) $total_posts,
			'last_updated'  => current_time( 'mysql' ),
		);
	}

	/**
	 * Calculate cosine similarity between two vectors.
	 *
	 * @param array<float> $vector1 First vector.
	 * @param array<float> $vector2 Second vector.
	 * @return float Similarity score between -1 and 1.
	 */
	private function cosine_similarity( array $vector1, array $vector2 ): float {
		if ( count( $vector1 ) !== count( $vector2 ) ) {
			return 0.0;
		}

		$dot_product   = 0.0;
		$magnitude1    = 0.0;
		$magnitude2    = 0.0;
		$vector_length = count( $vector1 );

		for ( $i = 0; $i < $vector_length; $i++ ) {
			$dot_product += $vector1[ $i ] * $vector2[ $i ];
			$magnitude1  += $vector1[ $i ] * $vector1[ $i ];
			$magnitude2  += $vector2[ $i ] * $vector2[ $i ];
		}

		$magnitude1 = sqrt( $magnitude1 );
		$magnitude2 = sqrt( $magnitude2 );

		if ( 0.0 === $magnitude1 || 0.0 === $magnitude2 ) {
			return 0.0;
		}

		return $dot_product / ( $magnitude1 * $magnitude2 );
	}

	/**
	 * Cleanup old or orphaned vectors.
	 *
	 * @param int $days Delete vectors older than this many days.
	 * @return int Number of vectors deleted.
	 */
	public function cleanup_vectors( int $days = 30 ): int {
		$table_name = supercharger_schema()->get_vectors_table_name();

		// Delete vectors for non-existent posts.
		$orphaned_count = supercharger_db()->wpdb()->query(
			"DELETE v FROM `{$table_name}` v LEFT JOIN {supercharger_db()->wpdb()->posts} p ON v.post_id = p.ID WHERE p.ID IS NULL"
		);

		// Delete old vectors if specified.
		$old_count = 0;
		if ( $days > 0 ) {
			$old_count = supercharger_db()->wpdb()->query(
				supercharger_db()->wpdb()->prepare(
					"DELETE FROM `{$table_name}` WHERE updated_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
					$days
				)
			);
		}

		return ( false !== $orphaned_count ? $orphaned_count : 0 ) + ( false !== $old_count ? $old_count : 0 );
	}
}
