(function () {
  'use strict';

  /**
   * AI Content Summarizer - Expand Handler
   *
   * collapse → loading → expand (with height animation)
   *
   * @package Supercharger\Modules\AiContentSummarizer
   */

  function initContentSummarizer() {
    var summarizer = document.querySelector('.ai-content-summarizer');
    if (!summarizer) {
      return;
    }
    var button = summarizer.querySelector('.ai-content-summarizer__initial-button');
    var content = summarizer.querySelector('.ai-content-summarizer__inner');
    if (!button || !content) {
      return;
    }
    var loadingDelay = parseInt(summarizer.dataset.loadingDelay, 10) || 0;
    var expandDuration = parseInt(summarizer.dataset.expandDuration, 10) || 400;
    var hasExpanded = false;
    var loadingTimeout = null;
    function setLoadingState() {
      summarizer.classList.add('loading');
      summarizer.setAttribute('aria-busy', 'true');
      summarizer.style.pointerEvents = 'none';
    }
    function clearLoadingState() {
      summarizer.classList.remove('loading');
      summarizer.removeAttribute('aria-busy');
      summarizer.style.pointerEvents = '';
    }
    function animateExpand() {
      // Ensure element starts from 0 height
      content.style.overflow = 'hidden';
      content.style.maxHeight = '0px';

      // Force reflow to ensure transition starts correctly
      content.offsetHeight;
      content.style.transition = "max-height ".concat(expandDuration, "ms ease");
      content.style.maxHeight = content.scrollHeight + 'px';

      // Cleanup after transition completes
      setTimeout(function () {
        content.style.maxHeight = '';
        content.style.transition = '';
        content.style.overflow = '';
      }, expandDuration);
    }
    function setExpandedState() {
      clearLoadingState();

      // Accessibility state updates
      button.setAttribute('aria-expanded', 'true');
      content.removeAttribute('hidden');
      summarizer.classList.add('expand');
      animateExpand();
    }
    function expand() {
      if (hasExpanded) {
        return;
      }
      hasExpanded = true;
      summarizer.classList.remove('collapse');
      setLoadingState();
      if (loadingTimeout) {
        clearTimeout(loadingTimeout);
      }
      loadingTimeout = setTimeout(function () {
        setExpandedState();
      }, loadingDelay);
    }
    function handleClick(e) {
      e.preventDefault();
      e.stopPropagation();
      expand();
    }
    button.addEventListener('click', handleClick);
  }

  /**
   * AI Content Summarizer Recirculation Module - Frontend JavaScript
   *
   * @package Supercharger\Modules\AiExitIntentRecirculation
   */


  // Initialize when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initContentSummarizer);
  } else {
    initContentSummarizer();
  }

})();


(function () {
  'use strict';

  /**
   * AI Excerpts - Excerpt Wrapper
   *
   * Handles wrapping of AI excerpts that arrive via AJAX/REST.
   * Uses MutationObserver to detect new content and wraps excerpts
   * that contain invisible placeholder markers.
   *
   * @package Supercharger\Modules\AiExcerpts
   */

  // Invisible Unicode markers (must match PHP constants)
  var PLACEHOLDER_START = "\u200B\uFEFF";
  var PLACEHOLDER_END = "\uFEFF\u200B";

  /**
   * Build wrapper classes dynamically from existing excerpt on page
   * Falls back to basic classes if no existing excerpt found
   * @returns {string}
   */
  function getWrapperClasses() {
    // Try to find an existing AI excerpt on the page to copy its classes
    var existingExcerpt = document.querySelector('.ai-excerpt[data-supercharger-module="ai-excerpts"]');
    if (existingExcerpt) {
      return existingExcerpt.className;
    }

    // Fallback: build classes manually matching PHP logic
    // Base classes that are always present
    return 'supercharger-module ai-excerpt ai-excerpt--structure ai-excerpt--standard';
  }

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
    wrapper.className = getWrapperClasses();
    wrapper.setAttribute('data-supercharger-module', 'ai-excerpts');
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
   * Initialize excerpt wrapper with MutationObserver
   */
  function initExcerptWrapper() {
    // Process existing content first
    processElement(document.body);

    // Watch for new content (AJAX/infinite scroll)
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
   * AI Excerpts Module - Frontend JavaScript
   *
   * @package Supercharger\Modules\AiExcerpts
   */


  // Initialize when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initExcerptWrapper);
  } else {
    initExcerptWrapper();
  }

})();


(function () {
  'use strict';

  /**
   * AI Exit-Intent Recirculation - Exit Intent Detection
   *
   * Detects when user intends to leave the page and shows recirculation bar.
   *
   * @package Supercharger\Modules\AiExitIntentRecirculation
   */

  function initExitIntent() {
    var bar = document.querySelector('.ai-exit-intent-recirculation');
    if (!bar) {
      return;
    }

    /**
     * Measure hidden exit-intent bar height and store it in CSS variable.
     *
     * In push-content mode the bar is rendered near the top of the page and
     * participates in document flow using `position: sticky`.
     *
     * Since the `hidden` attribute prevents layout calculation (`display: none`),
     * we temporarily reveal the bar using:
     *
     * - visibility: hidden
     * - pointer-events: none
     * - position: absolute
     *
     * This allows accurate height measurement without causing layout shift.
     *
     * After measurement completes, the original hidden state is restored and
     * the element position is switched back to `sticky`.
     *
     * @param {HTMLElement} bar Exit intent root element.
     * @param {HTMLElement} container Inner container element.
     */
    function setupBarHeightMeasurement(bar, container) {
      /**
       * Update CSS variable with current container height.
       */
      var updateBarHeight = function updateBarHeight() {
        container.style.setProperty('--sc-exit-bar-height', "".concat(container.getBoundingClientRect().height, "px"));
      };

      /**
       * Measure element even when initially hidden.
       */
      var measureHiddenBar = function measureHiddenBar() {
        var wasHidden = bar.hasAttribute('hidden');

        // Temporarily reveal for layout calculation.
        if (wasHidden) {
          bar.removeAttribute('hidden');

          // Prevent layout shift during measurement.
          bar.style.position = 'absolute';
          bar.style.visibility = 'hidden';
          bar.style.pointerEvents = 'none';
        }
        requestAnimationFrame(function () {
          requestAnimationFrame(function () {
            updateBarHeight();

            // Restore original hidden state.
            if (wasHidden) {
              bar.setAttribute('hidden', 'hidden');

              // Restore intended sticky behavior.
              bar.style.position = 'sticky';
              bar.style.removeProperty('visibility');
              bar.style.removeProperty('pointer-events');
            }
          });
        });
      };

      // Initial measurement.
      measureHiddenBar();

      // Recalculate on resize.
      window.addEventListener('resize', updateBarHeight);

      // Expose method for dynamic content updates if needed later.
      bar._updateExitBarHeight = measureHiddenBar;
    }
    var isPushContentMode = bar.dataset.pushContent === 'true';
    var container = bar.querySelector(':scope > .ai-exit-intent-recirculation__container');
    if (isPushContentMode && container) {
      setupBarHeightMeasurement(bar, container);
    }
    var autoHideDelay = parseInt(bar.dataset.autoHide, 10) || 7;
    var closeBtn = bar.querySelector('.ai-exit-intent-recirculation__close');
    var pill = bar.querySelector('.ai-exit-intent-recirculation__pill');
    var hasTriggeredExitIntent = false;
    var hideTimeout = null;
    var isMinimized = false;
    var isReopened = false;
    function showBar() {
      if (isMinimized) {
        isMinimized = false;
        bar.dataset.minimized = 'false';
        bar.dataset.visible = 'true';

        // Do NOT auto-hide if reopened manually
        if (!isReopened) {
          if (hideTimeout) {
            clearTimeout(hideTimeout);
          }
          hideTimeout = setTimeout(function () {
            minimizeBar();
          }, autoHideDelay * 1000);
        }
      }
    }
    function showBarFirstTime() {
      if (hasTriggeredExitIntent) {
        return;
      }
      hasTriggeredExitIntent = true;
      bar.removeAttribute('hidden');
      bar.dataset.minimized = 'false';
      requestAnimationFrame(function () {
        bar.dataset.visible = 'true';
      });

      // Always auto-hide on first show.
      hideTimeout = setTimeout(function () {
        minimizeBar();
      }, autoHideDelay * 1000);
    }
    function minimizeBar() {
      if (hideTimeout) {
        clearTimeout(hideTimeout);
      }
      isMinimized = true;
      bar.dataset.minimized = 'true';
    }
    function handleMouseLeave(e) {
      // Check if mouse is leaving from the top of the viewport.
      // Only trigger on first exit intent
      if (e.clientY <= 0 && !hasTriggeredExitIntent) {
        showBarFirstTime();
      }
    }
    function handleClose(e) {
      e.preventDefault();
      e.stopPropagation();
      minimizeBar();
    }
    function handlePillClick(e) {
      e.preventDefault();
      e.stopPropagation();
      isReopened = true;
      showBar();
    }

    // Detect exit intent on desktop.
    document.addEventListener('mouseout', function (e) {
      if (!e.relatedTarget && !e.toElement) {
        handleMouseLeave(e);
      }
    });

    // Close button.
    if (closeBtn) {
      closeBtn.addEventListener('click', handleClose);
    }

    // Pill button to reopen.
    if (pill) {
      pill.addEventListener('click', handlePillClick);
    }
  }

  /**
   * AI Exit-Intent Recirculation Module - Frontend JavaScript
   *
   * @package Supercharger\Modules\AiExitIntentRecirculation
   */


  // Initialize when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initExitIntent);
  } else {
    initExitIntent();
  }

})();


(function () {
  'use strict';

  /**
   * AI Footer Recirculation - Infinite Ticker
   *
   * Pure JS infinite scrolling ticker without external dependencies.
   * Uses requestAnimationFrame for smooth 60fps animation.
   *
   * @package Supercharger\Modules\AiFooterRecirculation
   */

  /**
   * Initialize ticker for a single module instance
   * @param {HTMLElement} module - The module container element
   */
  function initTicker(module) {
    var slider = module.querySelector('.ai-footer-recirculation__slider');
    var track = module.querySelector('.ai-footer-recirculation__track');
    if (!slider || !track) {
      return;
    }

    // Get configuration from data attributes
    // data-speed is in milliseconds for full cycle (e.g., 8000 = 8 seconds for full scroll)
    var cycleDuration = parseFloat(module.dataset.speed) || 15000;
    var pauseOnHover = module.dataset.pauseOnHover !== 'false';
    var autoplay = module.dataset.autoplay !== 'false';

    // If autoplay is disabled, don't animate
    if (!autoplay) {
      return;
    }

    // Clone slides for seamless loop
    var slides = track.querySelectorAll('.ai-footer-recirculation__slide');
    if (slides.length === 0) {
      return;
    }

    // Add initialized class
    slider.classList.add('ticker-initialized');

    // Clone all slides and append for seamless loop
    slides.forEach(function (slide) {
      var clone = slide.cloneNode(true);
      clone.setAttribute('aria-hidden', 'true');
      track.appendChild(clone);
    });

    // State
    var position = 0;
    var isPaused = false;
    var animationId = null;
    var lastTime = 0;
    var speed = 0; // Will be calculated based on content width

    // Get the width of original content (before clones)
    function getContentWidth() {
      var width = 0;
      var gap = parseFloat(getComputedStyle(track).gap) || 24;
      for (var i = 0; i < slides.length; i++) {
        width += slides[i].offsetWidth + gap;
      }
      return width;
    }
    var contentWidth = getContentWidth();

    // Calculate speed: pixels per second = contentWidth / (cycleDuration / 1000)
    function calculateSpeed() {
      speed = contentWidth / (cycleDuration / 1000);
    }
    calculateSpeed();

    // Animation loop
    function animate(currentTime) {
      if (!lastTime) {
        lastTime = currentTime;
      }
      var deltaTime = currentTime - lastTime;
      lastTime = currentTime;
      if (!isPaused && speed > 0) {
        // Move based on speed (pixels per second)
        position -= speed * deltaTime / 1000;

        // Reset position when first set of slides is fully scrolled
        if (Math.abs(position) >= contentWidth) {
          position = position + contentWidth;
        }
        track.style.transform = "translateX(".concat(position, "px)");
      }
      animationId = requestAnimationFrame(animate);
    }

    // Start animation
    function start() {
      if (!animationId) {
        lastTime = 0;
        animationId = requestAnimationFrame(animate);
      }
    }

    // Stop animation
    function stop() {
      if (animationId) {
        cancelAnimationFrame(animationId);
        animationId = null;
      }
    }

    // Pause/Resume handlers
    if (pauseOnHover) {
      slider.addEventListener('mouseenter', function () {
        isPaused = true;
      });
      slider.addEventListener('mouseleave', function () {
        isPaused = false;
      });
    }

    // Handle visibility change - pause when tab is hidden
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        isPaused = true;
      } else {
        isPaused = false;
        lastTime = 0; // Reset time to avoid jump
      }
    });

    // Recalculate on resize
    var resizeTimeout;
    window.addEventListener('resize', function () {
      clearTimeout(resizeTimeout);
      resizeTimeout = setTimeout(function () {
        contentWidth = getContentWidth();
        calculateSpeed();
        // Reset position if it's beyond new content width
        if (Math.abs(position) >= contentWidth) {
          position = 0;
        }
      }, 100);
    });

    // Start the ticker
    start();

    // Store cleanup function
    slider._tickerCleanup = function () {
      stop();
    };
  }

  /**
   * Initialize all footer recirculation modules on the page
   */
  function initFooterRecirculation() {
    var modules = document.querySelectorAll('.ai-footer-recirculation--slider-enabled');
    if (modules.length === 0) {
      return;
    }
    modules.forEach(function (module) {
      initTicker(module);
    });
  }

  /**
   * AI Footer Recirculation Module - Frontend JavaScript
   *
   * @package Supercharger\Modules\AiFooterRecirculation
   */


  // Initialize when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFooterRecirculation);
  } else {
    initFooterRecirculation();
  }

})();


(function () {
  'use strict';

  /**
   * AI Key Questions - Scroll Navigation
   *
   * Handles smooth scrolling to question answer anchors.
   *
   * @package Supercharger\Modules\AiKeyMoments
   */

  /**
   * Scroll to element with smooth behavior
   */
  function scrollToTarget(targetId) {
    // Find element where data-ai-key-moments-target contains the targetId (supports space-separated IDs)
    var elements = document.querySelectorAll('[data-ai-key-moments-target]');
    var target = null;
    for (var i = 0; i < elements.length; i++) {
      var targetIds = elements[i].getAttribute('data-ai-key-moments-target').split(' ');
      if (targetIds.includes(targetId)) {
        target = elements[i];
        break;
      }
    }
    if (!target) {
      return;
    }

    // Get offset for sticky headers
    var offset = getScrollOffset();
    var targetPosition = target.getBoundingClientRect().top + window.pageYOffset - offset;

    // Use smooth scroll with fallback for better browser support
    smoothScrollTo(targetPosition, 800);

    // Add focus for accessibility
    if (target.hasAttribute('tabindex')) {
      target.focus();
    } else {
      target.setAttribute('tabindex', '-1');
      target.focus();
      target.addEventListener('blur', function removeFocus() {
        target.removeAttribute('tabindex');
        target.removeEventListener('blur', removeFocus);
      });
    }
  }

  /**
   * Smooth scroll to position with easing
   */
  function smoothScrollTo(targetPosition, duration) {
    var startPosition = window.pageYOffset;
    var distance = targetPosition - startPosition;
    var startTime = null;
    function animation(currentTime) {
      if (startTime === null) {
        startTime = currentTime;
      }
      var timeElapsed = currentTime - startTime;
      var run = ease(timeElapsed, startPosition, distance, duration);
      window.scrollTo(0, run);
      if (timeElapsed < duration) {
        requestAnimationFrame(animation);
      }
    }

    // Easing function (ease in out quad)
    function ease(t, b, c, d) {
      t /= d / 2;
      if (t < 1) return c / 2 * t * t + b;
      t--;
      return -c / 2 * (t * (t - 2) - 1) + b;
    }
    requestAnimationFrame(animation);
  }

  /**
   * Get scroll offset for sticky headers
   */
  function getScrollOffset() {
    // Default offset for sticky headers
    var offset = 100;

    // Check for common sticky header selectors
    var stickySelectors = ['header[class*="sticky"]', '.sticky-header', '[class*="fixed-header"]', '.site-header'];
    for (var _i = 0, _stickySelectors = stickySelectors; _i < _stickySelectors.length; _i++) {
      var selector = _stickySelectors[_i];
      var stickyElement = document.querySelector(selector);
      if (stickyElement && window.getComputedStyle(stickyElement).position === 'fixed') {
        offset = stickyElement.offsetHeight + 20;
        break;
      }
    }
    return offset;
  }

  /**
   * Initialize question anchor navigation
   */
  function initWidget(widget) {
    var clickableElements = widget.querySelectorAll('[data-target]');
    if (!clickableElements.length) {
      return;
    }
    clickableElements.forEach(function (element) {
      element.addEventListener('click', function () {
        var targetId = element.getAttribute('data-target');
        if (targetId) {
          scrollToTarget(targetId);
        }
      });

      // Keyboard support (Enter/Space)
      element.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          element.click();
        }
      });
    });
  }

  /**
   * Module initialization
   */
  function initScrollNavigation() {
    var widgets = document.querySelectorAll('.ai-key-moments');
    if (!widgets.length) {
      return;
    }
    widgets.forEach(function (widget) {
      initWidget(widget);
    });
  }

  /**
   * AI Key Moments Module - Frontend JavaScript
   *
   * @package Supercharger\Modules\AiKeyMoments
   */


  // Initialize when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initScrollNavigation);
  } else {
    initScrollNavigation();
  }

})();


(function () {
  'use strict';

  /**
   * AI Key Questions - Scroll Navigation
   *
   * Handles smooth scrolling to question answer anchors.
   *
   * @package Supercharger\Modules\AiKeyQuestions
   */

  /**
   * Scroll to element with smooth behavior
   */
  function scrollToTarget(targetId) {
    // Find element where data-ai-key-questions-target contains the targetId (supports space-separated IDs)
    var elements = document.querySelectorAll('[data-ai-key-questions-target]');
    var target = null;
    for (var i = 0; i < elements.length; i++) {
      var targetIds = elements[i].getAttribute('data-ai-key-questions-target').split(' ');
      if (targetIds.includes(targetId)) {
        target = elements[i];
        break;
      }
    }
    if (!target) {
      return;
    }

    // Get offset for sticky headers
    var offset = getScrollOffset();
    var targetPosition = target.getBoundingClientRect().top + window.pageYOffset - offset;

    // Use smooth scroll with fallback for better browser support
    smoothScrollTo(targetPosition, 800);

    // Add focus for accessibility
    if (target.hasAttribute('tabindex')) {
      target.focus();
    } else {
      target.setAttribute('tabindex', '-1');
      target.focus();
      target.addEventListener('blur', function removeFocus() {
        target.removeAttribute('tabindex');
        target.removeEventListener('blur', removeFocus);
      });
    }
  }

  /**
   * Smooth scroll to position with easing
   */
  function smoothScrollTo(targetPosition, duration) {
    var startPosition = window.pageYOffset;
    var distance = targetPosition - startPosition;
    var startTime = null;
    function animation(currentTime) {
      if (startTime === null) {
        startTime = currentTime;
      }
      var timeElapsed = currentTime - startTime;
      var run = ease(timeElapsed, startPosition, distance, duration);
      window.scrollTo(0, run);
      if (timeElapsed < duration) {
        requestAnimationFrame(animation);
      }
    }

    // Easing function (ease in out quad)
    function ease(t, b, c, d) {
      t /= d / 2;
      if (t < 1) return c / 2 * t * t + b;
      t--;
      return -c / 2 * (t * (t - 2) - 1) + b;
    }
    requestAnimationFrame(animation);
  }

  /**
   * Get scroll offset for sticky headers
   */
  function getScrollOffset() {
    // Default offset for sticky headers
    var offset = 100;

    // Check for common sticky header selectors
    var stickySelectors = ['header[class*="sticky"]', '.sticky-header', '[class*="fixed-header"]', '.site-header'];
    for (var _i = 0, _stickySelectors = stickySelectors; _i < _stickySelectors.length; _i++) {
      var selector = _stickySelectors[_i];
      var stickyElement = document.querySelector(selector);
      if (stickyElement && window.getComputedStyle(stickyElement).position === 'fixed') {
        offset = stickyElement.offsetHeight + 20;
        break;
      }
    }
    return offset;
  }

  /**
   * Initialize question anchor navigation
   */
  function initWidget(widget) {
    var clickableElements = widget.querySelectorAll('[data-target]');
    if (!clickableElements.length) {
      return;
    }
    clickableElements.forEach(function (element) {
      element.addEventListener('click', function () {
        var targetId = element.getAttribute('data-target');
        if (targetId) {
          scrollToTarget(targetId);
        }
      });

      // Keyboard support (Enter/Space)
      element.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          element.click();
        }
      });
    });
  }

  /**
   * Module initialization
   */
  function initScrollNavigation() {
    var widgets = document.querySelectorAll('.ai-key-questions');
    if (!widgets.length) {
      return;
    }
    widgets.forEach(function (widget) {
      initWidget(widget);
    });
  }

  /**
   * AI Key Questions Module - Frontend JavaScript
   *
   * @package Supercharger\Modules\AiKeyQuestions
   */


  // Initialize when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initScrollNavigation);
  } else {
    initScrollNavigation();
  }

})();


(function () {
  'use strict';

  /**
   * AI Smart Up-Next - Scroll Threshold Widget
   *
   * Shows widget after scrolling past threshold percentage.
   * Hides only when footer is visible or user dismisses it.
   *
   * @package Supercharger\Modules\AiSmartUpNext
   */

  var FOOTER_SELECTOR = 'footer, .footer, #footer, [role="contentinfo"]';

  // A footer inside one of these belongs to a post, a comment, a widget or a dialog, not to the page.
  var NOT_PAGE_FOOTER_SELECTOR = ['article', 'aside', 'main', 'nav', 'dialog', '[role="dialog"]', '.comment', '.comments-area', '#comments', '.widget', '.wp-block-latest-comments'].join(', ');

  /**
   * Find the page's own footer: a rendered footer that is not part of a post, a comment or a widget.
   * The site footer (body > footer, #colophon, [role="contentinfo"]) wins; otherwise the last one on the page.
   *
   * @param {Element} widget The Up Next widget, never taken for the footer.
   * @return {Element|null} The page footer, or null when the page has none.
   */
  function findPageFooter(widget) {
    var candidates = Array.from(document.querySelectorAll(FOOTER_SELECTOR)).filter(function (el) {
      return !widget.contains(el) && !(el.parentElement && el.parentElement.closest(NOT_PAGE_FOOTER_SELECTOR)) && el.getClientRects().length > 0;
    });
    var siteFooter = candidates.find(function (el) {
      return el.matches('body > footer, #colophon, [role="contentinfo"]');
    });
    return siteFooter || candidates[candidates.length - 1] || null;
  }
  function initScrollThreshold() {
    var widget = document.querySelector('.ai-smart-up-next');
    if (!widget) {
      return;
    }
    var threshold = parseInt(widget.dataset.scrollThreshold, 10) || 80;
    var closeBtn = widget.querySelector('.ai-smart-up-next__close');
    var footer = findPageFooter(widget);
    var isVisible = false;
    var isDismissed = false;
    var scrollTicking = false;
    var showFrame = 0;
    var hideTimer = 0;
    function getScrollPercent() {
      var docHeight = document.documentElement.scrollHeight - window.innerHeight;
      return docHeight > 0 ? window.scrollY / docHeight * 100 : 0;
    }

    // The page footer is in view: up to 100 px of it (all of a shorter one) are above the viewport's bottom,
    // and it is not entirely above the viewport.
    function isFooterVisible() {
      if (!footer) {
        return false;
      }
      var footerRect = footer.getBoundingClientRect();
      return footerRect.top < window.innerHeight - Math.min(100, footerRect.height) && footerRect.bottom > 0;
    }

    // Longest transition on the widget, in ms (computed values are always in seconds).
    function getTransitionTime() {
      var style = window.getComputedStyle(widget);
      var durations = style.transitionDuration.split(',');
      var delays = style.transitionDelay.split(',');
      return durations.reduce(function (longest, duration, index) {
        var delay = delays[index % delays.length];
        return Math.max(longest, (parseFloat(duration) + parseFloat(delay)) * 1000 || 0);
      }, 0);
    }
    function showWidget() {
      if (isVisible || isDismissed) {
        return;
      }
      if (hideTimer) {
        clearTimeout(hideTimer);
        hideTimer = 0;
      }
      widget.removeAttribute('hidden');
      showFrame = requestAnimationFrame(function () {
        showFrame = requestAnimationFrame(function () {
          showFrame = 0;
          widget.dataset.visible = 'true';
        });
      });
      isVisible = true;
    }
    function hideWidget() {
      // A show still waiting for its frames must not reveal the widget after this hide:
      // the widget would stay on screen with isVisible false, and the close button would do nothing.
      if (showFrame) {
        cancelAnimationFrame(showFrame);
        showFrame = 0;
      }
      if (!isVisible) {
        return;
      }
      widget.dataset.visible = 'false';
      isVisible = false;
      // Once faded out, hide it for real: an invisible widget must not catch clicks or keep its links in the tab order.
      hideTimer = setTimeout(function () {
        hideTimer = 0;
        widget.setAttribute('hidden', 'hidden');
      }, getTransitionTime());
    }
    function updateVisibility() {
      scrollTicking = false;
      if (isDismissed) {
        return;
      }
      var scrollPercent = getScrollPercent();
      var footerVisible = isFooterVisible();

      // Hide when footer is visible
      if (footerVisible) {
        hideWidget();
        return;
      }

      // Show when scrolled past threshold, hide when scrolled back above it
      if (scrollPercent >= threshold) {
        showWidget();
      } else {
        hideWidget();
      }
    }
    function handleScroll() {
      if (!scrollTicking) {
        requestAnimationFrame(updateVisibility);
        scrollTicking = true;
      }
    }
    function handleClose(e) {
      e.preventDefault();
      e.stopPropagation();
      isDismissed = true;
      hideWidget();
    }
    if (closeBtn) {
      closeBtn.addEventListener('click', handleClose);
    }
    window.addEventListener('scroll', handleScroll, {
      passive: true
    });
  }

  /**
   * AI Smart Up-Next Module - Frontend JavaScript
   *
   * @package Supercharger\Modules\AiSmartUpNext
   */


  // Initialize when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initScrollThreshold);
  } else {
    initScrollThreshold();
  }

})();


//# sourceMappingURL=modules.js.map
