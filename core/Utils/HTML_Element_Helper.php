<?php
/**
 * HTML Element Helper Utility
 *
 * Universal helper for working with HTML elements in content.
 * Supports paragraphs, headings, lists, blockquotes, and other block-level elements.
 *
 * @package Supercharger\Core\Utils
 */

declare(strict_types=1);

namespace Supercharger\Core\Utils;

/**
 * HTML Element Helper class for working with various HTML elements
 */
class HTML_Element_Helper {

	/**
	 * Get all top-level elements of specified tags from HTML content
	 *
	 * @param string       $html HTML content.
	 * @param string|array $tags Tag name(s) to find (e.g., 'p', ['p', 'h2', 'h3'], 'h1,h2,h3').
	 * @return array Array of element data with 'tag', 'content', 'start_pos', 'end_pos', 'opening_tag', 'inner', 'hash'.
	 */
	public static function get_elements( string $html, $tags = 'p' ): array {
		// Normalize tags to array.
		if ( is_string( $tags ) ) {
			$tags = array_map( 'trim', explode( ',', $tags ) );
		}
		$tags = array_map( 'strtolower', (array) $tags );

		$elements  = array();
		$offset    = 0;
		$length    = strlen( $html );
		$tag_depth = 0; // Track nesting depth.

		// HTML5 void elements that don't need closing tags.
		$void_elements = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

		while ( $offset < $length ) {
			// Find next tag.
			$next_tag_pos = strpos( $html, '<', $offset );
			if ( false === $next_tag_pos ) {
				break;
			}

			// Get tag content.
			$tag_end = strpos( $html, '>', $next_tag_pos );
			if ( false === $tag_end ) {
				break;
			}

			$tag_content = substr( $html, $next_tag_pos, $tag_end - $next_tag_pos + 1 );

			// Check if it's a closing tag.
			if ( preg_match( '/^<\/([a-z][a-z0-9]*)/i', $tag_content, $matches ) ) {
				// Closing tag - decrease depth.
				$tag_depth = max( 0, $tag_depth - 1 );
				$offset    = $tag_end + 1;
			} elseif ( preg_match( '/^<([a-z][a-z0-9]*)/i', $tag_content, $matches ) ) {
				$tag_name = strtolower( $matches[1] );

				// Check if it's one of our target tags at top level.
				if ( in_array( $tag_name, $tags, true ) && 0 === $tag_depth ) {
					// Find closing tag.
					$close_tag = '</' . $tag_name . '>';
					$close_pos = stripos( $html, $close_tag, $tag_end );
					if ( false === $close_pos ) {
						// No closing tag found, skip this element.
						$offset = $tag_end + 1;
						continue;
					}

					// Extract parts.
					$opening_tag   = $tag_content;
					$inner_content = substr( $html, $tag_end + 1, $close_pos - $tag_end - 1 );
					$full_content  = substr( $html, $next_tag_pos, $close_pos - $next_tag_pos + strlen( $close_tag ) );

					// Calculate hash.
					$hash = self::get_element_hash( $inner_content );

					$elements[] = array(
						'tag'         => $tag_name,
						'content'     => $full_content,
						'start_pos'   => $next_tag_pos,
						'end_pos'     => $close_pos + strlen( $close_tag ),
						'opening_tag' => $opening_tag,
						'inner'       => $inner_content,
						'hash'        => $hash,
					);

					$offset = $close_pos + strlen( $close_tag );
				} else {
					// Check if it's a self-closing tag (ends with />) or a void element.
					$is_self_closing = ( '/' === substr( trim( $tag_content ), -2, 1 ) ) || in_array( $tag_name, $void_elements, true );

					if ( ! $is_self_closing ) {
						// Opening tag - increase depth.
						++$tag_depth;
					}

					$offset = $tag_end + 1;
				}
			} else {
				// Not a valid tag, skip.
				$offset = $next_tag_pos + 1;
			}
		}

		return $elements;
	}

	/**
	 * Get unique hash for element content
	 *
	 * @param string $element_content Element inner content.
	 * @return string 8-character hash.
	 */
	public static function get_element_hash( string $element_content ): string {
		$clean_text = trim( wp_strip_all_tags( $element_content ) );
		return substr( md5( $clean_text ), 0, 8 );
	}

	/**
	 * Build element list with hashes for AI prompt
	 *
	 * @param array $elements Array of elements from get_elements().
	 * @return array Associative array [hash => preview].
	 */
	public static function build_element_list( array $elements ): array {
		$list = array();

		foreach ( $elements as $element ) {
			$preview                  = wp_trim_words( wp_strip_all_tags( $element['inner'] ), 10 );
			$list[ $element['hash'] ] = $preview;
		}

		return $list;
	}

	/**
	 * Format element list as text for AI prompt
	 *
	 * @param array $element_list Associative array [hash => preview].
	 * @return string Formatted list.
	 */
	public static function format_element_list( array $element_list ): string {
		$text = '';

		foreach ( $element_list as $hash => $preview ) {
			$text .= "- {$hash}: \"{$preview}\"\n";
		}

		return $text;
	}

	/**
	 * Get dummy element hashes (evenly distributed)
	 *
	 * Filters out empty elements and duplicates to ensure unique, meaningful selections.
	 *
	 * @param array $elements Array of elements from get_elements().
	 * @param int   $count    Number of hashes to return.
	 * @return array Array of unique hashes.
	 */
	public static function get_dummy_hashes( array $elements, int $count ): array {
		// Filter out empty elements (hash of empty string is d41d8cd9).
		$empty_hash         = substr( md5( '' ), 0, 8 );
		$valid_elements     = array();
		$seen_hashes        = array();

		foreach ( $elements as $element ) {
			$hash = $element['hash'];
			// Skip empty elements and duplicates.
			if ( $hash === $empty_hash || isset( $seen_hashes[ $hash ] ) ) {
				continue;
			}
			$seen_hashes[ $hash ] = true;
			$valid_elements[]     = $element;
		}

		$total = count( $valid_elements );

		if ( 0 === $total ) {
			return array();
		}

		// Limit count to available unique elements.
		$count = min( $count, $total );

		// Calculate step for even distribution.
		$step   = max( 1, (int) floor( $total / $count ) );
		$hashes = array();

		for ( $i = 0; $i < $count && $i * $step < $total; $i++ ) {
			$hashes[] = $valid_elements[ $i * $step ]['hash'];
		}

		return $hashes;
	}

	/**
	 * Find element numbers by hashes
	 *
	 * @param string       $html   HTML content.
	 * @param array        $hashes Array of element hashes.
	 * @param string|array $tags   Tag name(s) to search (default 'p').
	 * @return array Array of element numbers (1-indexed).
	 */
	public static function find_elements_by_hash( string $html, array $hashes, $tags = 'p' ): array {
		$elements = self::get_elements( $html, $tags );
		$numbers  = array();

		foreach ( $elements as $index => $element ) {
			if ( in_array( $element['hash'], $hashes, true ) ) {
				$numbers[] = $index + 1;
			}
		}

		return $numbers;
	}

	/**
	 * Insert content after a specific element
	 *
	 * @param string       $html        HTML content.
	 * @param string       $insert_html HTML to insert.
	 * @param int          $element_num Element number (1-based).
	 * @param string|array $tags        Tag name(s) to search (default 'p').
	 * @return string Modified HTML.
	 */
	public static function insert_after_element( string $html, string $insert_html, int $element_num, $tags = 'p' ): string {
		if ( $element_num < 1 ) {
			return $html;
		}

		$elements = self::get_elements( $html, $tags );

		if ( ! isset( $elements[ $element_num - 1 ] ) ) {
			return $html;
		}

		$target_element = $elements[ $element_num - 1 ];
		$insert_pos     = $target_element['end_pos'];

		return substr( $html, 0, $insert_pos ) . $insert_html . substr( $html, $insert_pos );
	}

	/**
	 * Add class to specific elements
	 *
	 * @param string       $html         HTML content.
	 * @param array        $element_nums Array of element numbers (1-indexed).
	 * @param string       $class_name   Class name to add.
	 * @param string|array $tags         Tag name(s) to search (default 'p').
	 * @return string Modified HTML.
	 */
	public static function add_class_to_elements( string $html, array $element_nums, string $class_name, $tags = 'p' ): string {
		if ( empty( $element_nums ) || empty( $class_name ) ) {
			return $html;
		}

		$elements = self::get_elements( $html, $tags );
		$result   = $html;

		// Sort in reverse order to process from end to start (avoids position shifts).
		rsort( $element_nums );

		foreach ( $element_nums as $element_num ) {
			$index = $element_num - 1;

			if ( ! isset( $elements[ $index ] ) ) {
				continue;
			}

			$element     = $elements[ $index ];
			$opening_tag = $element['opening_tag'];
			$tag_name    = $element['tag'];
			$new_tag     = $opening_tag;

			// Check if class attribute already exists.
			if ( preg_match( '/class=(["\'])([^"\']*)\1/i', $opening_tag, $matches ) ) {
				$quote   = $matches[1];
				$classes = $matches[2];

				// Check if class already present.
				$class_array = preg_split( '/\s+/', trim( $classes ) );
				if ( in_array( $class_name, $class_array, true ) ) {
					continue;
				}

				// Add class to existing ones.
				$new_classes = trim( $classes . ' ' . $class_name );
				$new_tag     = preg_replace(
					'/class=(["\'])[^"\']*\1/i',
					'class=' . $quote . $new_classes . $quote,
					$opening_tag,
					1
				);
			} else {
				// Add new class attribute.
				$new_tag = preg_replace( '/(<' . preg_quote( $tag_name, '/' ) . '\b)/i', '$1 class="' . esc_attr( $class_name ) . '"', $opening_tag, 1 );
			}

			// Replace in result string using position.
			$result = substr_replace( $result, $new_tag, $element['start_pos'], strlen( $opening_tag ) );
		}

		return $result;
	}

	/**
	 * Add attributes to specific elements by their numbers
	 *
	 * @param string       $html         HTML content.
	 * @param array        $element_nums Array of element numbers (1-indexed).
	 * @param array        $attributes   Associative array of attributes [name => value].
	 * @param string|array $tags         Tag name(s) to search (default 'p').
	 * @return string Modified HTML.
	 */
	public static function add_attributes_to_elements( string $html, array $element_nums, array $attributes, $tags = 'p' ): string {
		if ( empty( $element_nums ) || empty( $attributes ) ) {
			return $html;
		}

		$elements = self::get_elements( $html, $tags );
		$result   = $html;

		// Sort in reverse order to process from end to start (avoids position shifts).
		rsort( $element_nums );

		foreach ( $element_nums as $element_num ) {
			$index = $element_num - 1;

			if ( ! isset( $elements[ $index ] ) ) {
				continue;
			}

			$element     = $elements[ $index ];
			$opening_tag = $element['opening_tag'];
			$tag_name    = $element['tag'];
			$new_tag     = $opening_tag;

			foreach ( $attributes as $attr_name => $attr_value ) {
				$attr_name = trim( $attr_name );
				if ( '' === $attr_name ) {
					continue;
				}

				$escaped = esc_attr( $attr_value );

				// Check if attribute already exists.
				if ( preg_match( '/\s' . preg_quote( $attr_name, '/' ) . '=(["\'])[^"\']*\1/i', $new_tag ) ) {
					// Update existing attribute.
					$new_tag = preg_replace(
						'/\s' . preg_quote( $attr_name, '/' ) . '=(["\'])[^"\']*\1/i',
						' ' . $attr_name . '="' . $escaped . '"',
						$new_tag,
						1
					);
				} elseif ( preg_match( '/^<' . preg_quote( $tag_name, '/' ) . '\s/i', $new_tag ) ) {
					// Tag has attributes, insert after tag name and first space.
					$new_tag = preg_replace(
						'/^(<' . preg_quote( $tag_name, '/' ) . ')(\s)/i',
						'$1 ' . $attr_name . '="' . $escaped . '"$2',
						$new_tag,
						1
					);
				} else {
					// Tag has no attributes, insert before closing > or />.
					$new_tag = preg_replace(
						'/^(<' . preg_quote( $tag_name, '/' ) . ')(>|\/)/i',
						'$1 ' . $attr_name . '="' . $escaped . '"$2',
						$new_tag,
						1
					);
				}
			}

			// Replace in result string using position.
			$result = substr_replace( $result, $new_tag, $element['start_pos'], strlen( $opening_tag ) );
		}

		return $result;
	}

	/**
	 * Add data attribute with element hash to each element in HTML
	 *
	 * @param string       $html          HTML content.
	 * @param string|array $tags          Tag name(s) to process (default 'p').
	 * @param string       $attribute_key Attribute key for the hash (default data-ai-hash).
	 * @return string Modified HTML with attributes.
	 */
	public static function add_hash_attribute_to_elements( string $html, $tags = 'p', string $attribute_key = 'data-ai-hash' ): string {
		$attribute_key = trim( $attribute_key );
		if ( '' === $attribute_key ) {
			return $html;
		}

		$elements = self::get_elements( $html, $tags );
		if ( empty( $elements ) ) {
			return $html;
		}

		$result = $html;

		// Process from last to first to avoid position shifts.
		$reversed = array_reverse( $elements );

		foreach ( $reversed as $element ) {
			$opening_tag = $element['opening_tag'];
			$tag_name    = $element['tag'];
			$hash        = $element['hash'];
			$escaped     = esc_attr( $hash );

			// Check if attribute already exists.
			if ( preg_match( '/\s' . preg_quote( $attribute_key, '/' ) . '=(["\'])[^"\']*\1/i', $opening_tag ) ) {
				// Update existing attribute.
				$new_tag = preg_replace(
					'/\s' . preg_quote( $attribute_key, '/' ) . '=(["\'])[^"\']*\1/i',
					' ' . $attribute_key . '="' . $escaped . '"',
					$opening_tag,
					1
				);
			} elseif ( preg_match( '/^<' . preg_quote( $tag_name, '/' ) . '\s/i', $opening_tag ) ) {
				// Tag has attributes, insert after tag name and first space.
				$new_tag = preg_replace(
					'/^(<' . preg_quote( $tag_name, '/' ) . ')(\s)/i',
					'$1 ' . $attribute_key . '="' . $escaped . '"$2',
					$opening_tag,
					1
				);
			} else {
				// Tag has no attributes, insert before closing > or />.
				$new_tag = preg_replace(
					'/^(<' . preg_quote( $tag_name, '/' ) . ')(>|\/)/i',
					'$1 ' . $attribute_key . '="' . $escaped . '"$2',
					$opening_tag,
					1
				);
			}

			// Replace in result.
			$result = substr_replace( $result, $new_tag, $element['start_pos'], strlen( $opening_tag ) );
		}

		return $result;
	}

	/**
	 * Add custom data attribute to elements by hash
	 *
	 * @param string       $html          HTML content.
	 * @param array        $hash_mapping  Associative array [hash => attribute_value].
	 * @param string       $attribute_key Attribute name (e.g., 'data-ai-target').
	 * @param string|array $tags          Tag name(s) to process.
	 * @return string Modified HTML.
	 */
	public static function add_data_attribute_by_hash( string $html, array $hash_mapping, string $attribute_key = 'data-ai-target', $tags = 'p' ): string {
		$attribute_key = trim( $attribute_key );
		if ( '' === $attribute_key || empty( $hash_mapping ) ) {
			return $html;
		}

		$elements = self::get_elements( $html, $tags );
		if ( empty( $elements ) ) {
			return $html;
		}

		$result = $html;

		// Process from last to first to avoid position shifts.
		// Build a mapping of hash => array of attribute values for cases where multiple keys map to same hash.
		$hash_to_values = array();
		foreach ( $hash_mapping as $hash => $value ) {
			if ( ! isset( $hash_to_values[ $hash ] ) ) {
				$hash_to_values[ $hash ] = array();
			}
			$hash_to_values[ $hash ][] = $value;
		}

		$reversed = array_reverse( $elements );

		foreach ( $reversed as $element ) {
			// Check if this element's hash is in our mapping.
			if ( ! isset( $hash_to_values[ $element['hash'] ] ) ) {
				continue;
			}

			$opening_tag = $element['opening_tag'];
			$tag_name    = $element['tag'];
			// If multiple values map to this hash, join them with space (for multiple anchor IDs).
			$attr_value = implode( ' ', $hash_to_values[ $element['hash'] ] );
			$escaped    = esc_attr( $attr_value );

			// Check if attribute already exists.
			if ( preg_match( '/\s' . preg_quote( $attribute_key, '/' ) . '=(["\'])[^"\']*\1/i', $opening_tag ) ) {
				// Update existing attribute.
				$new_tag = preg_replace(
					'/\s' . preg_quote( $attribute_key, '/' ) . '=(["\'])[^"\']*\1/i',
					' ' . $attribute_key . '="' . $escaped . '"',
					$opening_tag,
					1
				);
			} elseif ( preg_match( '/^<' . preg_quote( $tag_name, '/' ) . '\s/i', $opening_tag ) ) {
				// Tag has attributes, insert after tag name and first space.
				$new_tag = preg_replace(
					'/^(<' . preg_quote( $tag_name, '/' ) . ')(\s)/i',
					'$1 ' . $attribute_key . '="' . $escaped . '"$2',
					$opening_tag,
					1
				);
			} else {
				// Tag has no attributes, insert before closing > or />.
				$new_tag = preg_replace(
					'/^(<' . preg_quote( $tag_name, '/' ) . ')(>|\/)/i',
					'$1 ' . $attribute_key . '="' . $escaped . '"$2',
					$opening_tag,
					1
				);
			}

			// Replace in result.
			$result = substr_replace( $result, $new_tag, $element['start_pos'], strlen( $opening_tag ) );
		}       return $result;
	}
}
