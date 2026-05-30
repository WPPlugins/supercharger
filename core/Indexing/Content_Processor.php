<?php
/**
 * Content Processor for Supercharger
 *
 * Handles extraction, cleaning, and preparation of content for indexing.
 *
 * @package Supercharger\Core\Indexing
 */

declare(strict_types=1);

namespace Supercharger\Core\Indexing;

use WP_Post;

use Supercharger\Core\Utils\Content_Utils;

/**
 * Processes WordPress content for vector indexing.
 */
class Content_Processor {

	/**
	 * Maximum content length per chunk (in bytes).
	 * Optimized for embedding models with 8k token limits.
	 * Set to match MAX_TOKENS_PER_CHUNK * 3 for consistency.
	 */
	private const MAX_CHUNK_LENGTH = 18000;

	/**
	 * Overlap between chunks (in bytes).
	 * Minimal overlap to maintain context continuity.
	 */
	private const CHUNK_OVERLAP = 200;

	/**
	 * Minimum content length to be indexed (in bytes).
	 */
	private const MIN_CONTENT_LENGTH = 50;

	/**
	 * Minimum chunk size to be considered valid (in bytes).
	 * Chunks smaller than this will be filtered out to avoid
	 * creating numerous tiny overlap artifacts.
	 */
	private const MIN_CHUNK_SIZE = 1000;

	/**
	 * Maximum tokens per chunk for embedding models.
	 * OpenAI embedding models support up to 8191 tokens.
	 * Using 6000 (73% of limit) for optimal balance between
	 * chunk size and safety margin, works for all languages.
	 */
	private const MAX_TOKENS_PER_CHUNK = 6000;

	/**
	 * Meta fields to exclude from content extraction.
	 *
	 * @var array<string>
	 */
	private array $excluded_meta_fields = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_wp_old_date',
		'_wp_trash_meta_status',
		'_wp_trash_meta_time',
		'_thumbnail_id',
		'_wp_attached_file',
		'_wp_attachment_metadata',
		'_supercharger_indexed',
	);

	/**
	 * Constructor.
	 */
	public function __construct() {}

	/**
	 * Get indexable post types from settings.
	 *
	 * @return array<string>
	 */
	public function get_indexable_types(): array {
		$content_types = supercharger_get_setting( 'content_types', array( 'post' ) );

		/**
		 * Filters the indexable post types.
		 *
		 * @param array<string> $content_types Array of post types.
		 */
		return apply_filters( 'supercharger_indexable_post_types', $content_types );
	}

	/**
	 * Get indexable post statuses from settings.
	 *
	 * @return array<string>
	 */
	public function get_indexable_statuses(): array {
		$indexable_statuses = supercharger_get_setting( 'content_statuses', array( 'publish' ) );

		/**
		 * Filters the indexable post statuses.
		 *
		 * @param array<string> $indexable_statuses Array of post statuses.
		 */
		return apply_filters( 'supercharger_indexable_post_statuses', $indexable_statuses );
	}

	/**
	 * Check if a post should be indexed.
	 *
	 * @param WP_Post|int $post Post object or ID.
	 * @return bool True if post should be indexed, false otherwise.
	 */
	public function should_index( $post ): bool {
		$post = get_post( $post );

		if ( ! $post instanceof WP_Post ) {
			supercharger_log_debug( 'should_index: Invalid post object for post', 'indexing', null, 'should_index' );
			return false;
		}

		// Check post type.
		if ( ! in_array( $post->post_type, $this->get_indexable_types(), true ) ) {
			supercharger_log_debug(
				"should_index: Post {$post->ID} has invalid post_type: {$post->post_type}",
				'indexing',
				null,
				'should_index',
				array(
					'post_id'   => $post->ID,
					'post_type' => $post->post_type,
				)
			);
			return false;
		}

		// Check post status.
		if ( ! in_array( $post->post_status, $this->get_indexable_statuses(), true ) ) {
			supercharger_log_debug(
				"should_index: Post {$post->ID} has invalid post_status: {$post->post_status}",
				'indexing',
				null,
				'should_index',
				array(
					'post_id'     => $post->ID,
					'post_status' => $post->post_status,
				)
			);
			return false;
		}

		// Check if post is password protected.
		if ( ! empty( $post->post_password ) ) {
			supercharger_log_debug( "should_index: Post {$post->ID} is password protected", 'indexing', null, 'should_index', array( 'post_id' => $post->ID ) );
			return false;
		}

		// Check minimum content length.
		$content = $this->extract_raw_content( $post );
		if ( strlen( $content ) < self::MIN_CONTENT_LENGTH ) {
			supercharger_log_debug(
				"should_index: Post {$post->ID} content too short: " . strlen( $content ) . ' < ' . self::MIN_CONTENT_LENGTH,
				'indexing',
				null,
				'should_index',
				array(
					'post_id'        => $post->ID,
					'content_length' => strlen( $content ),
					'min_length'     => self::MIN_CONTENT_LENGTH,
				)
			);
			return false;
		}

		supercharger_log_debug(
			"should_index: Post {$post->ID} passed all checks",
			'indexing',
			null,
			'should_index',
			array(
				'post_id'        => $post->ID,
				'post_type'      => $post->post_type,
				'post_status'    => $post->post_status,
				'content_length' => strlen( $content ),
			)
		);

		/**
		 * Filters whether a post should be indexed.
		 *
		 * @param bool    $should_index Whether the post should be indexed.
		 * @param WP_Post $post         Post object.
		 */
		return apply_filters( 'supercharger_should_index_post', true, $post );
	}

	/**
	 * Extract clean content from a post for indexing.
	 *
	 * @param WP_Post|int $post Post object or ID.
	 * @return string Cleaned content ready for indexing.
	 */
	public function extract_content( $post ): string {
		$post = get_post( $post );

		if ( ! $post instanceof WP_Post ) {
			return '';
		}

		$content_parts = array();

		// Extract content.
		$content = $this->extract_post_content( $post );
		if ( ! empty( $content ) ) {
			$content_parts[] = $content;
		}

		// Extract meta fields (if enabled).
		$meta_content = $this->extract_meta_content( $post );
		if ( ! empty( $meta_content ) ) {
			$content_parts[] = $meta_content;
		}

		// Extract taxonomies (if enabled).
		$taxonomy_content = $this->extract_taxonomy_content( $post );
		if ( ! empty( $taxonomy_content ) ) {
			$content_parts[] = $taxonomy_content;
		}

		$full_content = implode( "\n\n", $content_parts );

		/**
		 * Filter extracted content before processing.
		 *
		 * @param string  $content Extracted content.
		 * @param WP_Post $post    Post object.
		 */
		return apply_filters( 'supercharger_extracted_content', $full_content, $post );
	}

	/**
	 * Split content into chunks for processing.
	 *
	 * @param string $content Content to split.
	 * @return array<array<string, mixed>> Array of chunks with metadata.
	 */
	public function split_content( string $content ): array {
		$content = trim( $content );

		if ( empty( $content ) ) {
			return array();
		}

		// Check if content is short enough for single chunk.
		$total_tokens = $this->estimate_token_count( $content );
		if ( $total_tokens <= self::MAX_TOKENS_PER_CHUNK && strlen( $content ) <= self::MAX_CHUNK_LENGTH ) {
			return array(
				array(
					'content'     => $content,
					'chunk_index' => 0,
					'token_count' => $total_tokens,
				),
			);
		}

		$chunks         = array();
		$chunk_index    = 0;
		$position       = 0;
		$content_length = strlen( $content );

		while ( $position < $content_length ) {
			// Start with character-based chunking.
			$chunk_end = $position + self::MAX_CHUNK_LENGTH;

			// If this is not the last chunk, try to find a good break point.
			if ( $chunk_end < $content_length ) {
				$chunk_end = $this->find_break_point( $content, $chunk_end );
			} else {
				$chunk_end = $content_length;
			}

			$chunk_content = substr( $content, $position, $chunk_end - $position );
			$chunk_content = trim( $chunk_content );

			if ( ! empty( $chunk_content ) ) {
				// Skip chunks that are too small (likely artifacts from overlap).
				if ( strlen( $chunk_content ) < self::MIN_CHUNK_SIZE ) {
					// Move position forward without creating a chunk.
					$position = max( $chunk_end - self::CHUNK_OVERLAP, $position + 1 );
					continue;
				}

				// Check if chunk exceeds token limit.
				$chunk_tokens = $this->estimate_token_count( $chunk_content );

				// If chunk is too long in tokens, split it further.
				if ( $chunk_tokens > self::MAX_TOKENS_PER_CHUNK ) {
					$sub_chunks   = $this->split_by_tokens( $chunk_content, $chunk_index );
					$chunks       = array_merge( $chunks, $sub_chunks );
					$chunk_index += count( $sub_chunks );
				} else {
					$chunks[] = array(
						'content'     => $chunk_content,
						'chunk_index' => $chunk_index,
						'token_count' => $chunk_tokens,
					);
					++$chunk_index;
				}
			}

			// Move position forward, accounting for overlap.
			$position = max( $chunk_end - self::CHUNK_OVERLAP, $position + 1 );
		}

		return $chunks;
	}

	/**
	 * Generate a hash for content to detect changes.
	 *
	 * Uses normalized content (stripped HTML, whitespace, etc.) for more reliable
	 * change detection that ignores formatting-only changes.
	 *
	 * @param string $content Content to hash.
	 * @return string SHA-256 hash of the normalized content.
	 */
	public function generate_content_hash( string $content ): string {
		$normalized = Content_Utils::normalize_for_hash( $content );

		return hash( 'sha256', $normalized );
	}

	/**
	 * Get content language.
	 *
	 * @param WP_Post|int $post Post object or ID.
	 * @return string Language code (ISO 639-1).
	 */
	public function get_content_language( $post ): string {
		$post = get_post( $post );

		if ( ! $post instanceof WP_Post ) {
			return 'en';
		}

		// Check if WPML is active.
		if ( function_exists( 'wpml_get_language_information' ) ) {
			$language_info = wpml_get_language_information( null, $post->ID );
			if ( ! empty( $language_info['locale'] ) ) {
				return substr( $language_info['locale'], 0, 2 );
			}
		}

		// Check if Polylang is active.
		if ( function_exists( 'pll_get_post_language' ) ) {
			$language = pll_get_post_language( $post->ID );
			if ( ! empty( $language ) ) {
				return $language;
			}
		}

		// A built-in generation task stores the AI-detected language on the post
		// (no extra API call — it rides along with content generation).
		$detected = get_post_meta( $post->ID, '_supercharger_content_language', true );
		if ( is_string( $detected ) && 1 === preg_match( '/^[a-z]{2}$/', $detected ) ) {
			return $detected;
		}

		// Default to site language.
		$locale = get_locale();
		return substr( $locale, 0, 2 );
	}

	/**
	 * Extract raw content from post without cleaning.
	 *
	 * @param WP_Post $post Post object.
	 * @return string Raw content.
	 */
	private function extract_raw_content( WP_Post $post ): string {
		return $post->post_content;
	}

	/**
	 * Extract and clean post content.
	 *
	 * @param WP_Post $post Post object.
	 * @return string Cleaned content.
	 */
	private function extract_post_content( WP_Post $post ): string {
		$content = $post->post_content;

		// Remove HTML tags.
		$content = wp_strip_all_tags( $content );

		// Clean text.
		$content = $this->clean_text( $content );

		return $content;
	}

	/**
	 * Extract content from post meta fields.
	 *
	 * @param WP_Post $post Post object.
	 * @return string Meta content.
	 */
	private function extract_meta_content( WP_Post $post ): string {
		/**
		 * Filter meta fields to include in indexing.
		 *
		 * @param array<string> $meta_fields Meta fields to include.
		 * @param WP_Post       $post        Post object.
		 */
		$included_meta_fields = apply_filters( 'supercharger_indexable_meta_fields', array(), $post );

		if ( empty( $included_meta_fields ) ) {
			return '';
		}

		$meta_content = array();

		foreach ( $included_meta_fields as $meta_key ) {
			$meta_value = get_post_meta( $post->ID, $meta_key, true );

			if ( ! empty( $meta_value ) && is_string( $meta_value ) ) {
				$cleaned_value = $this->clean_text( $meta_value );
				if ( ! empty( $cleaned_value ) ) {
					$meta_content[] = $cleaned_value;
				}
			}
		}

		return implode( ' ', $meta_content );
	}

	/**
	 * Extract content from post taxonomies.
	 *
	 * @param WP_Post $post Post object.
	 * @return string Taxonomy content.
	 */
	private function extract_taxonomy_content( WP_Post $post ): string {

		/**
		 * Filter taxonomies to include in indexing.
		 *
		 * @param array<string> $taxonomies Taxonomies to include.
		 * @param WP_Post       $post       Post object.
		 */
		$taxonomies = apply_filters( 'supercharger_indexable_taxonomies', array(), $post );

		if ( empty( $taxonomies ) ) {
			return '';
		}

		$taxonomy_content = array();

		foreach ( $taxonomies as $taxonomy ) {
			$terms = get_the_terms( $post->ID, $taxonomy );

			if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$taxonomy_content[] = $term->name;
					if ( ! empty( $term->description ) ) {
						$taxonomy_content[] = $this->clean_text( $term->description );
					}
				}
			}
		}

		return implode( ' ', $taxonomy_content );
	}

	/**
	 * Clean and normalize text content.
	 *
	 * @param string $text Text to clean.
	 * @return string Cleaned text.
	 */
	private function clean_text( string $text ): string {
		// Remove HTML entities.
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Remove extra whitespace.
		$text = preg_replace( '/\s+/', ' ', $text );

		// Trim.
		$text = trim( $text );

		return $text;
	}

	/**
	 * Find optimal break point for content chunking.
	 *
	 * @param string $content Content to analyze.
	 * @param int    $position Proposed break position.
	 * @return int Optimal break position.
	 */
	private function find_break_point( string $content, int $position ): int {
		$search_range = 200; // Look back up to 200 characters.
		$start_pos    = max( 0, $position - $search_range );

		// Look for sentence endings.
		$sentence_endings = array( '.', '!', '?' );
		for ( $i = $position; $i >= $start_pos; $i-- ) {
			if ( in_array( $content[ $i ], $sentence_endings, true ) ) {
				// Check if it's followed by whitespace or end of content.
				if ( $i + 1 >= strlen( $content ) || ctype_space( $content[ $i + 1 ] ) ) {
					return $i + 1;
				}
			}
		}

		// Look for paragraph breaks.
		$paragraph_pos = strrpos( substr( $content, $start_pos, $position - $start_pos ), "\n\n" );
		if ( false !== $paragraph_pos ) {
			return $start_pos + $paragraph_pos + 2;
		}

		// Look for line breaks.
		$line_pos = strrpos( substr( $content, $start_pos, $position - $start_pos ), "\n" );
		if ( false !== $line_pos ) {
			return $start_pos + $line_pos + 1;
		}

		// Look for word boundaries.
		for ( $i = $position; $i >= $start_pos; $i-- ) {
			if ( ctype_space( $content[ $i ] ) ) {
				return $i + 1;
			}
		}

		// If no good break point found, use original position.
		return $position;
	}

	/**
	 * Split content by token count when it exceeds limits.
	 *
	 * @param string $content     Content to split.
	 * @param int    $base_index  Base chunk index for numbering.
	 * @return array<array<string, mixed>> Array of chunks.
	 */
	private function split_by_tokens( string $content, int $base_index ): array {
		$chunks       = array();
		$words        = explode( ' ', $content );
		$current_text = '';
		$chunk_index  = $base_index;

		foreach ( $words as $word ) {
			$test_text = empty( $current_text ) ? $word : $current_text . ' ' . $word;

			if ( $this->estimate_token_count( $test_text ) > self::MAX_TOKENS_PER_CHUNK ) {
				// Current chunk is full, save it.
				if ( ! empty( $current_text ) ) {
					$chunks[] = array(
						'content'     => trim( $current_text ),
						'chunk_index' => $chunk_index,
						'token_count' => $this->estimate_token_count( $current_text ),
					);
					++$chunk_index;
				}

				// Start new chunk with current word.
				$current_text = $word;
			} else {
				$current_text = $test_text;
			}
		}

		// Add final chunk if there's remaining content.
		if ( ! empty( $current_text ) ) {
			$chunks[] = array(
				'content'     => trim( $current_text ),
				'chunk_index' => $chunk_index,
				'token_count' => $this->estimate_token_count( $current_text ),
			);
		}

		return $chunks;
	}

	/**
	 * Estimate token count for content.
	 *
	 * Universal formula based on UTF-8 byte count, which works consistently
	 * across all languages (Latin, Cyrillic, CJK, etc.).
	 * For accurate token counting, use tiktoken or similar library.
	 *
	 * @param string $content Content to estimate.
	 * @return int Estimated token count.
	 */
	public function estimate_token_count( string $content ): int {
		// Use strlen() for byte count instead of mb_strlen() for character count.
		// This provides more accurate estimation across different scripts:
		// - Latin (1 byte/char): ~4 bytes per token
		// - Cyrillic (2 bytes/char): ~4 bytes per token
		// - CJK (3 bytes/char): ~6 bytes per token
		// Average: ~1 token per 3 bytes provides good accuracy with safety margin.
		$byte_count = strlen( $content );
		return (int) ceil( $byte_count / 3 );
	}
}
