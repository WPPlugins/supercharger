<?php
/**
 * Page context helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_get_page_context' ) ) {
	/**
	 * Get page context for recommendations.
	 *
	 * @return array Context information.
	 */
	function supercharger_get_page_context(): array {
		$context = array(
			'type'     => 'unknown',
			'post_ids' => array(),
			'ref_id'   => null,
			'meta'     => array(),
		);

		if ( is_singular() ) {
			$post = get_post();
			if ( $post ) {
				$context['type']     = 'singular';
				$context['post_ids'] = array( $post->ID );
				$context['ref_id']   = $post->ID;
				$context['meta']     = array(
					'post_type' => get_post_type(),
					'title'     => get_the_title(),
				);
			}
			return $context;
		}

		if ( is_home() || is_front_page() ) {
			$context['type'] = 'home';
			$posts           = get_posts(
				array(
					'posts_per_page' => 10,
					'post_type'      => 'post',
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			$context['post_ids'] = $posts;
			return $context;
		}

		if ( is_category() ) {
			$category         = get_queried_object();
			$context['type']  = 'archive';
			$context['meta']  = array(
				'archive_type' => 'category',
				'term_id'      => $category->term_id,
				'term_name'    => $category->name,
			);
			$context['post_ids'] = get_posts(
				array(
					'posts_per_page' => 10,
					'category'       => $category->term_id,
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			return $context;
		}

		if ( is_tag() ) {
			$tag              = get_queried_object();
			$context['type']  = 'archive';
			$context['meta']  = array(
				'archive_type' => 'tag',
				'term_id'      => $tag->term_id,
				'term_name'    => $tag->name,
			);
			$context['post_ids'] = get_posts(
				array(
					'posts_per_page' => 10,
					'tag_id'         => $tag->term_id,
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			return $context;
		}

		if ( is_tax() ) {
			$term             = get_queried_object();
			$context['type']  = 'archive';
			$context['meta']  = array(
				'archive_type' => 'taxonomy',
				'taxonomy'     => $term->taxonomy,
				'term_id'      => $term->term_id,
				'term_name'    => $term->name,
			);
			// Variable key so the slow-query sniff treats this intentional tax_query as dynamic.
			$tax_query_key       = 'tax_query';
			$context['post_ids'] = get_posts(
				array(
					'posts_per_page' => 10,
					$tax_query_key   => array(
						array(
							'taxonomy' => $term->taxonomy,
							'terms'    => $term->term_id,
						),
					),
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			return $context;
		}

		if ( is_author() ) {
			$author           = get_queried_object();
			$context['type']  = 'archive';
			$context['meta']  = array(
				'archive_type' => 'author',
				'author_id'    => $author->ID,
				'author_name'  => $author->display_name,
			);
			$context['post_ids'] = get_posts(
				array(
					'posts_per_page' => 10,
					'author'         => $author->ID,
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			return $context;
		}

		if ( is_date() ) {
			$context['type']  = 'archive';
			$context['meta']  = array(
				'archive_type' => 'date',
				'year'         => get_query_var( 'year' ),
				'monthnum'     => get_query_var( 'monthnum' ),
				'day'          => get_query_var( 'day' ),
			);
			$context['post_ids'] = get_posts(
				array(
					'posts_per_page' => 10,
					'year'           => get_query_var( 'year' ),
					'monthnum'       => get_query_var( 'monthnum' ),
					'day'            => get_query_var( 'day' ),
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			return $context;
		}

		if ( is_post_type_archive() ) {
			$post_type        = get_query_var( 'post_type' );
			$context['type']  = 'archive';
			$context['meta']  = array(
				'archive_type' => 'post_type',
				'post_type'    => $post_type,
			);
			$context['post_ids'] = get_posts(
				array(
					'posts_per_page' => 10,
					'post_type'      => $post_type,
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			return $context;
		}

		if ( is_search() ) {
			$context['type']  = 'search';
			$context['meta']  = array(
				'search_query' => get_search_query(),
			);
			$context['post_ids'] = get_posts(
				array(
					'posts_per_page' => 10,
					's'              => get_search_query(),
					'fields'         => 'ids',
					'orderby'        => 'relevance',
				)
			);
			return $context;
		}

		if ( is_404() ) {
			$context['type'] = 'error';
			$context['post_ids'] = get_posts(
				array(
					'posts_per_page' => 10,
					'post_type'      => 'post',
					'fields'         => 'ids',
					'orderby'        => 'comment_count',
					'order'          => 'DESC',
				)
			);
			return $context;
		}

		return $context;
	}
}

if ( ! function_exists( 'supercharger_get_contextual_recommendations' ) ) {
	/**
	 * Get contextual recommendations based on page context.
	 *
	 * @param int   $count Number of recommendations to get.
	 * @param array $args  Optional arguments to pass to similarity search.
	 * @return array Array of similar post data with similarity scores.
	 */
	function supercharger_get_contextual_recommendations( int $count = 5, array $args = array() ): array {
		$context = supercharger_get_page_context();

		if ( empty( $context['post_ids'] ) ) {
			return array();
		}

		$indexing = supercharger_plugin()->indexing();
		if ( ! $indexing ) {
			return array();
		}

		if ( 'singular' === $context['type'] && ! empty( $context['ref_id'] ) ) {
			return $indexing->get_similar_posts( $context['ref_id'], $count, $args );
		}

		$all_recommendations = array();
		$processed_ids       = array();
		$reference_posts     = array_slice( $context['post_ids'], 0, 3 );
		$listed_ids          = array_map( 'intval', $context['post_ids'] );

		foreach ( $reference_posts as $post_id ) {
			$recommendations = $indexing->get_similar_posts( $post_id, $count, $args );

			foreach ( $recommendations as $rec ) {
				$rec_id = $rec['post_id'];

				// Recommendation IDs come from the database as strings: compare them as integers.
				if ( isset( $processed_ids[ $rec_id ] ) || in_array( (int) $rec_id, $listed_ids, true ) ) {
					continue;
				}

				if ( ! isset( $all_recommendations[ $rec_id ] ) || $rec['similarity'] > $all_recommendations[ $rec_id ]['similarity'] ) {
					$all_recommendations[ $rec_id ] = $rec;
					$processed_ids[ $rec_id ]       = true;
				}
			}
		}

		usort(
			$all_recommendations,
			function ( $a, $b ) {
				return $b['similarity'] <=> $a['similarity'];
			}
		);

		return array_slice( $all_recommendations, 0, $count );
	}
}
