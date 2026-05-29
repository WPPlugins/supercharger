"use strict";

/**
 * AI Visual Factory - Excerpt Wrapper
 *
 * Handles wrapping of AI excerpts that arrive via AJAX/REST.
 * Uses MutationObserver to detect new content and wraps excerpts
 * that contain invisible placeholder markers.
 *
 * @package AiVisualFactory
 */

(function () {
  'use strict';

  // Invisible Unicode markers (must match PHP constants)
  var PLACEHOLDER_START = "\u200B\uFEFF";
  var PLACEHOLDER_END = "\uFEFF\u200B";

  // CSS classes for the wrapper
  var WRAPPER_CLASSES = 'aivf-module ai-excerpt ai-excerpts-enabled';

  /**
   * Check if text contains our start marker
   * @param {string} text
   * @returns {boolean}
   */
  function hasStartMarker(text) {
    return text.includes(PLACEHOLDER_START);
  }

  /**
   * Process a text node and wrap content between markers
   * @param {Text} textNode
   */
  function processTextNode(textNode) {
    var text = textNode.textContent;
    if (!hasStartMarker(text)) {
      return;
    }

    // Find start marker position
    var startIdx = text.indexOf(PLACEHOLDER_START);
    if (startIdx === -1) {
      return;
    }

    // Find end marker (may not exist if text was truncated)
    var endIdx = text.indexOf(PLACEHOLDER_END, startIdx);
    var hasEndMarker = endIdx !== -1;

    // If no end marker, wrap until end of text
    if (!hasEndMarker) {
      endIdx = text.length;
    }

    // Extract parts
    var before = text.substring(0, startIdx);
    var content = text.substring(startIdx + PLACEHOLDER_START.length, hasEndMarker ? endIdx : endIdx);
    var after = hasEndMarker ? text.substring(endIdx + PLACEHOLDER_END.length) : '';

    // Create wrapper span
    var wrapper = document.createElement('span');
    wrapper.className = WRAPPER_CLASSES;
    wrapper.setAttribute('data-aivf-module', 'ai-excerpts');
    wrapper.textContent = content;

    // Replace text node with before + wrapper + after
    var fragment = document.createDocumentFragment();
    if (before) {
      fragment.appendChild(document.createTextNode(before));
    }
    fragment.appendChild(wrapper);
    if (after) {
      fragment.appendChild(document.createTextNode(after));
    }
    textNode.parentNode.replaceChild(fragment, textNode);
  }

  /**
   * Process all text nodes in an element
   * @param {Element} element
   */
  function processElement(element) {
    // Skip if already processed or is our wrapper
    if (element.classList && element.classList.contains('ai-excerpt')) {
      return;
    }

    // Get all text nodes
    var walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT, {
      acceptNode: function acceptNode(node) {
        // Skip empty or whitespace-only nodes
        if (!node.textContent.trim()) {
          return NodeFilter.FILTER_REJECT;
        }
        // Skip nodes inside our wrappers
        if (node.parentElement.closest('.ai-excerpt')) {
          return NodeFilter.FILTER_REJECT;
        }
        // Only accept if contains our marker
        if (hasStartMarker(node.textContent)) {
          return NodeFilter.FILTER_ACCEPT;
        }
        return NodeFilter.FILTER_REJECT;
      }
    }, false);
    var textNodes = [];
    var node;
    while (node = walker.nextNode()) {
      textNodes.push(node);
    }

    // Process each text node (in reverse to avoid index issues)
    textNodes.reverse().forEach(processTextNode);
  }

  /**
   * Initialize MutationObserver for AJAX content
   */
  function initObserver() {
    // Process existing content first
    processElement(document.body);

    // Watch for new content
    var observer = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        mutation.addedNodes.forEach(function (node) {
          if (node.nodeType === Node.ELEMENT_NODE) {
            processElement(node);
          } else if (node.nodeType === Node.TEXT_NODE && hasStartMarker(node.textContent)) {
            processTextNode(node);
          }
        });
      });
    });
    observer.observe(document.body, {
      childList: true,
      subtree: true
    });
  }

  /**
   * Initialize
   */
  function init() {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initObserver);
    } else {
      initObserver();
    }
  }
  init();
})();
//# sourceMappingURL=excerpt-wrapper.js.map
