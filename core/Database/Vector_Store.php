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
	 * Rows read per query when scanning the index for similar vectors.
	 */
	private const SCAN_BATCH_SIZE = 100;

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
	 * Scans the vectors table in small batches and keeps only the best matches,
	 * so memory stays flat however large the index grows. Each row holds a full
	 * embedding (about 40 KB of JSON for a 3072-dimension model): loading the
	 * whole table at once exhausts the PHP memory limit on sites with a few
	 * thousand indexed posts.
	 *
	 * This is still a full scan of the index, so callers on the front end should
	 * go through Indexing::get_similar_posts(), which caches the result per post.
	 *
	 * @param array<float>         $query_vector Query vector.
	 * @param int                  $limit Maximum number of results.
	 * @param array<int>           $exclude_post_ids Post IDs to exclude.
	 * @param string|array<string> $post_type Post type filter: one type or a list (empty = any type).
	 * @param string               $language Language filter (empty = any language).
	 * @return array<array{post_id: string, similarity: float}> Matching chunks, best first.
	 */
	public function find_similar_vectors( array $query_vector, int $limit = 10, array $exclude_post_ids = array(), string|array $post_type = '', string $language = '' ): array {
		if ( $limit <= 0 || empty( $query_vector ) ) {
			return array();
		}

		$table_name = supercharger_schema()->get_vectors_table_name();

		// The query vector's magnitude is the same for every row: compute it once.
		$query_vector    = array_values( $query_vector );
		$query_magnitude = $this->magnitude( $query_vector );

		// Build WHERE clause (the batch cursor comes first).
		$where_conditions = array( 'id > %d' );
		$prepare_values   = array();

		if ( ! empty( $exclude_post_ids ) ) {
			$placeholders       = str_repeat( '%d,', count( $exclude_post_ids ) );
			$placeholders       = rtrim( $placeholders, ',' );
			$where_conditions[] = "post_id NOT IN ({$placeholders})";
			$prepare_values     = array_merge( $prepare_values, array_values( $exclude_post_ids ) );
		}

		$post_types = array_values( array_unique( array_filter( array_map( 'strval', (array) $post_type ) ) ) );
		if ( ! empty( $post_types ) ) {
			$placeholders       = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
			$where_conditions[] = "post_type IN ({$placeholders})";
			$prepare_values     = array_merge( $prepare_values, $post_types );
		}

		if ( '' !== $language ) {
			$where_conditions[] = 'language = %s';
			$prepare_values[]   = $language;
		}

		$sql = "SELECT id, post_id, embedding FROM `{$table_name}` WHERE " . implode( ' AND ', $where_conditions ) . ' ORDER BY id ASC LIMIT %d';

		// Keep at most this many candidates between batches.
		$keep    = max( $limit * 2, 200 );
		$matches = array();
		$last_id = 0;

		do {
			$rows = supercharger_db()->wpdb()->get_results(
				supercharger_db()->wpdb()->prepare( $sql, array_merge( array( $last_id ), $prepare_values, array( self::SCAN_BATCH_SIZE ) ) ),
				ARRAY_A
			);

			// Release wpdb's own copy of the batch before reading the next one.
			supercharger_db()->wpdb()->flush();

			$fetched = is_array( $rows ) ? count( $rows ) : 0;

			for ( $i = 0; $i < $fetched; $i++ ) {
				$last_id       = (int) $rows[ $i ]['id'];
				$stored_vector = json_decode( $rows[ $i ]['embedding'], true );

				if ( empty( $stored_vector ) || ! is_array( $stored_vector ) ) {
					continue;
				}

				$matches[] = array(
					'post_id'    => $rows[ $i ]['post_id'],
					'similarity' => $this->cosine_similarity( $query_vector, $query_magnitude, $stored_vector ),
				);
			}

			unset( $rows, $stored_vector );

			if ( count( $matches ) > $keep * 2 ) {
				$matches = $this->top_matches( $matches, $keep );
			}
		} while ( self::SCAN_BATCH_SIZE === $fetched );

		return $this->top_matches( $matches, $limit );
	}

	/**
	 * Get the first chunk of a post without its embedding.
	 *
	 * Cheap to call on every page view: the embedding column is not read.
	 *
	 * @param int $post_id Post ID.
	 * @return array{content_hash: string, model: string, language: string}|null Null when the post has no vectors.
	 */
	public function get_post_vector_signature( int $post_id ): ?array {
		$table_name = supercharger_schema()->get_vectors_table_name();

		$row = supercharger_db()->wpdb()->get_row(
			supercharger_db()->wpdb()->prepare(
				"SELECT content_hash, model, language FROM `{$table_name}` WHERE post_id = %d ORDER BY chunk_index ASC LIMIT 1",
				$post_id
			),
			ARRAY_A
		);

		if ( empty( $row ) ) {
			return null;
		}

		return array(
			'content_hash' => (string) $row['content_hash'],
			'model'        => (string) $row['model'],
			'language'     => (string) $row['language'],
		);
	}

	/**
	 * Get the embedding of a post's first chunk.
	 *
	 * @param int $post_id Post ID.
	 * @return array<float> Embedding, or an empty array when the post has none.
	 */
	public function get_first_post_embedding( int $post_id ): array {
		$table_name = supercharger_schema()->get_vectors_table_name();

		$embedding = supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT embedding FROM `{$table_name}` WHERE post_id = %d ORDER BY chunk_index ASC LIMIT 1",
				$post_id
			)
		);

		if ( ! is_string( $embedding ) || '' === $embedding ) {
			return array();
		}

		$decoded = json_decode( $embedding, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Keep only the post IDs that still have vectors.
	 *
	 * @param array<int|string> $post_ids Post IDs.
	 * @return array<int> The post IDs from the list that have at least one vector.
	 */
	public function filter_post_ids_with_vectors( array $post_ids ): array {
		$post_ids = array_values( array_unique( array_map( 'intval', $post_ids ) ) );

		if ( empty( $post_ids ) ) {
			return array();
		}

		$table_name   = supercharger_schema()->get_vectors_table_name();
		$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );

		$found = supercharger_db()->wpdb()->get_col(
			supercharger_db()->wpdb()->prepare(
				"SELECT DISTINCT post_id FROM `{$table_name}` WHERE post_id IN ({$placeholders})",
				$post_ids
			)
		);

		return array_map( 'intval', (array) $found );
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
	 * Calculate cosine similarity between the query vector and a stored vector.
	 *
	 * @param array<float> $query_vector    Query vector (a list).
	 * @param float        $query_magnitude Magnitude of the query vector.
	 * @param array<float> $vector          Stored vector (a list).
	 * @return float Similarity score between -1 and 1.
	 */
	private function cosine_similarity( array $query_vector, float $query_magnitude, array $vector ): float {
		if ( count( $query_vector ) !== count( $vector ) || 0.0 === $query_magnitude ) {
			return 0.0;
		}

		$dot_product = 0.0;
		$magnitude   = 0.0;

		foreach ( $vector as $i => $value ) {
			$dot_product += $value * $query_vector[ $i ];
			$magnitude   += $value * $value;
		}

		$magnitude = sqrt( $magnitude );

		if ( 0.0 === $magnitude ) {
			return 0.0;
		}

		return $dot_product / ( $query_magnitude * $magnitude );
	}

	/**
	 * Calculate the magnitude (L2 norm) of a vector.
	 *
	 * @param array<float> $vector Vector.
	 * @return float Magnitude.
	 */
	private function magnitude( array $vector ): float {
		$sum = 0.0;

		foreach ( $vector as $value ) {
			$sum += $value * $value;
		}

		return sqrt( $sum );
	}

	/**
	 * Sort matches by similarity (highest first) and keep the best ones.
	 *
	 * The sort is stable, so equal scores keep the table order, as before.
	 *
	 * @param array<array{post_id: string, similarity: float}> $matches Matches.
	 * @param int                                              $limit   How many to keep.
	 * @return array<array{post_id: string, similarity: float}>
	 */
	private function top_matches( array $matches, int $limit ): array {
		usort(
			$matches,
			function ( $a, $b ) {
				return $b['similarity'] <=> $a['similarity'];
			}
		);

		return array_slice( $matches, 0, $limit );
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
