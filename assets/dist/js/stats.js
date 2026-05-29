"use strict";

/**
 * Supercharger - Module Statistics Tracker
 *
 * Lightweight engagement tracking for AI modules.
 * Tracks: impressions, clicks, and read time.
 *
 * Features:
 * - localStorage-based deduplication (unique impressions per visitor per day)
 * - Visitor hash for unique visitor tracking
 * - Batched requests with debouncing
 * - Read time tracking via IntersectionObserver
 *
 * Usage:
 * - Add `data-supercharger-module="module-slug"` to any module container
 * - Clicks are tracked via event delegation on links/buttons
 * - Impressions are tracked when 50% of the module becomes visible
 * - Read time is tracked when module exits viewport or page unloads
 *
 * @package Supercharger
 */

(function () {
  'use strict';

  // Bail if we don't have the necessary API
  if (typeof window.superchargerStats === 'undefined') {
    return;
  }
  var config = window.superchargerStats;
  var apiUrl = config.apiUrl,
    nonce = config.nonce;

  // Storage keys
  var STORAGE_KEY = 'supercharger_stats';
  var VISITOR_KEY = 'supercharger_visitor';

  // Get today's date string (YYYY-MM-DD)
  var TODAY = new Date().toISOString().split('T')[0];

  /**
   * Generate a random UUID v4
   * @returns {string}
   */
  function generateUUID() {
    if (crypto && crypto.randomUUID) {
      return crypto.randomUUID();
    }
    // Fallback for older browsers
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = Math.random() * 16 | 0;
      var v = c === 'x' ? r : r & 0x3 | 0x8;
      return v.toString(16);
    });
  }

  /**
   * Get or create visitor hash (persists across sessions)
   * @returns {string}
   */
  function getVisitorHash() {
    try {
      var hash = localStorage.getItem(VISITOR_KEY);
      if (!hash) {
        hash = generateUUID();
        localStorage.setItem(VISITOR_KEY, hash);
      }
      return hash;
    } catch (_unused) {
      // localStorage unavailable, generate session-only hash
      return generateUUID();
    }
  }

  /**
   * Get tracking data from localStorage
   * @returns {{ date: string, impressions: string[] }}
   */
  function getTrackingData() {
    try {
      var data = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
      // Reset if different day
      if (data.date !== TODAY) {
        return {
          date: TODAY,
          impressions: []
        };
      }
      return {
        date: TODAY,
        impressions: data.impressions || []
      };
    } catch (_unused2) {
      return {
        date: TODAY,
        impressions: []
      };
    }
  }

  /**
   * Save tracking data to localStorage
   * @param {{ date: string, impressions: string[] }} data
   */
  function saveTrackingData(data) {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
    } catch (_unused3) {
      // Silent fail if localStorage unavailable
    }
  }

  /**
   * Check if impression was already tracked today for this visitor
   * @param {string} module
   * @returns {boolean}
   */
  function hasImpressionToday(module) {
    var data = getTrackingData();
    return data.impressions.includes(module);
  }

  /**
   * Mark impression as tracked for today
   * @param {string} module
   */
  function markImpression(module) {
    var data = getTrackingData();
    if (!data.impressions.includes(module)) {
      data.impressions.push(module);
      saveTrackingData(data);
    }
  }

  // Visitor hash (generated once, persists in localStorage)
  var visitorHash = getVisitorHash();

  // Track which modules have already registered an impression this page load
  var impressedThisSession = new Set();

  // Track read time: module slug -> timestamp when became visible
  var moduleVisibleSince = new Map();

  // Track which modules already sent read_time this session (to avoid duplicates)
  var readTimeSentThisSession = new Set();

  // Debounce tracking requests
  var pendingTracks = new Map();
  var flushTimeout = null;

  /**
   * Queue a tracking event (batches multiple events)
   *
   * @param {string} module - Module slug
   * @param {string} action - Action type: impression or click
   */
  function queueTrack(module, action) {
    var key = "".concat(module, ":").concat(action);

    // For impressions, check both session and localStorage
    if (action === 'impression') {
      // Already tracked this page load
      if (impressedThisSession.has(module)) {
        return;
      }
      // Already tracked today (localStorage)
      if (hasImpressionToday(module)) {
        impressedThisSession.add(module);
        return;
      }
      impressedThisSession.add(module);
      markImpression(module);
    }

    // Queue the event
    if (!pendingTracks.has(key)) {
      pendingTracks.set(key, {
        module: module,
        action: action,
        count: 0
      });
    }
    pendingTracks.get(key).count++;

    // Debounce flush
    if (flushTimeout) {
      clearTimeout(flushTimeout);
    }
    flushTimeout = setTimeout(flushPendingTracks, 100);
  }

  /**
   * Flush pending tracking events to server
   */
  function flushPendingTracks() {
    if (pendingTracks.size === 0) {
      return;
    }

    // Process each pending track
    pendingTracks.forEach(function (_ref) {
      var module = _ref.module,
        action = _ref.action;
      sendTrack(module, action);
    });
    pendingTracks.clear();
  }

  /**
   * Send tracking request to server
   *
   * @param {string} module - Module slug
   * @param {string} action - Action type
   * @param {number|null} duration - Duration in seconds (for read_time action)
   */
  function sendTrack(module, action) {
    var duration = arguments.length > 2 && arguments[2] !== undefined ? arguments[2] : null;
    // Use sendBeacon for reliability (works even on page unload)
    if (navigator.sendBeacon) {
      var formData = new FormData();
      formData.append('module', module);
      formData.append('action', action);
      formData.append('visitor', visitorHash);
      formData.append('_wpnonce', nonce);
      if (duration !== null) {
        formData.append('duration', String(duration));
      }
      navigator.sendBeacon("".concat(apiUrl, "/stats/track"), formData);
    } else {
      // Fallback to fetch
      var body = {
        module: module,
        action: action,
        visitor: visitorHash
      };
      if (duration !== null) {
        body.duration = duration;
      }
      fetch("".concat(apiUrl, "/stats/track"), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': nonce
        },
        body: JSON.stringify(body),
        keepalive: true
      })["catch"](function () {
        // Silent fail - stats are non-critical
      });
    }
  }

  /**
   * Send read time for a module
   *
   * @param {string} module - Module slug
   * @param {number} duration - Duration in seconds
   */
  function sendReadTime(module, duration) {
    // Only send if duration is at least 1 second
    if (duration < 1) {
      return;
    }
    // Avoid sending duplicate read_time for same module in same session
    if (readTimeSentThisSession.has(module)) {
      return;
    }
    readTimeSentThisSession.add(module);
    sendTrack(module, 'read_time', duration);
  }

  /**
   * Flush all pending read times (called on page unload)
   */
  function flushReadTimes() {
    moduleVisibleSince.forEach(function (startTime, module) {
      var duration = Math.round((Date.now() - startTime) / 1000);
      sendReadTime(module, duration);
    });
    moduleVisibleSince.clear();
  }

  /**
   * Initialize IntersectionObserver for impression tracking
   */
  function initImpressionTracking() {
    var modules = document.querySelectorAll('[data-supercharger-module]');

    // Check for IntersectionObserver support
    if (!('IntersectionObserver' in window)) {
      // Fallback: track all visible modules immediately
      modules.forEach(function (el) {
        var module = el.dataset.superchargerModule;
        if (module) {
          queueTrack(module, 'impression');
        }
      });
      return;
    }
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          var module = entry.target.dataset.superchargerModule;
          if (module) {
            queueTrack(module, 'impression');
            // Stop observing after first impression
            observer.unobserve(entry.target);
          }
        }
      });
    }, {
      threshold: 0.5,
      // 50% visibility threshold
      rootMargin: '0px'
    });

    // Observe all module containers
    modules.forEach(function (el) {
      observer.observe(el);
    });

    // Also observe dynamically added modules
    var mutationObserver = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        mutation.addedNodes.forEach(function (node) {
          if (node.nodeType === Node.ELEMENT_NODE) {
            // Check if the node itself is a module
            if (node.dataset && node.dataset.superchargerModule) {
              observer.observe(node);
            }
            // Check children
            if (node.querySelectorAll) {
              node.querySelectorAll('[data-supercharger-module]').forEach(function (el) {
                if (!impressedThisSession.has(el.dataset.superchargerModule)) {
                  observer.observe(el);
                }
              });
            }
          }
        });
      });
    });
    mutationObserver.observe(document.body, {
      childList: true,
      subtree: true
    });
  }

  /**
   * Initialize IntersectionObserver for read time tracking
   * Tracks how long modules are visible in the viewport
   */
  function initReadTimeTracking() {
    var modules = document.querySelectorAll('[data-supercharger-module]');

    // Check for IntersectionObserver support
    if (!('IntersectionObserver' in window)) {
      return;
    }
    var readTimeObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        var module = entry.target.dataset.superchargerModule;
        if (!module) {
          return;
        }
        if (entry.isIntersecting) {
          // Module entered viewport - start timing
          if (!moduleVisibleSince.has(module)) {
            moduleVisibleSince.set(module, Date.now());
          }
        } else {
          // Module left viewport - calculate and send read time
          var startTime = moduleVisibleSince.get(module);
          if (startTime) {
            var duration = Math.round((Date.now() - startTime) / 1000);
            sendReadTime(module, duration);
            moduleVisibleSince["delete"](module);
          }
        }
      });
    }, {
      threshold: 0.5,
      // 50% visibility threshold (same as impressions)
      rootMargin: '0px'
    });

    // Observe all module containers
    modules.forEach(function (el) {
      readTimeObserver.observe(el);
    });

    // Also observe dynamically added modules
    var mutationObserver = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        mutation.addedNodes.forEach(function (node) {
          if (node.nodeType === Node.ELEMENT_NODE) {
            if (node.dataset && node.dataset.superchargerModule) {
              readTimeObserver.observe(node);
            }
            if (node.querySelectorAll) {
              node.querySelectorAll('[data-supercharger-module]').forEach(function (el) {
                readTimeObserver.observe(el);
              });
            }
          }
        });
      });
    });
    mutationObserver.observe(document.body, {
      childList: true,
      subtree: true
    });
  }

  /**
   * Initialize click tracking via event delegation
   */
  function initClickTracking() {
    document.addEventListener('click', function (e) {
      // Find closest module container
      var moduleEl = e.target.closest('[data-supercharger-module]');
      if (!moduleEl) {
        return;
      }
      var module = moduleEl.dataset.superchargerModule;
      if (!module) {
        return;
      }

      // Check if this is a clickable element (link, button, anchor navigation, etc.)
      var clickable = e.target.closest('a, button, [role="button"], [data-supercharger-click], [data-target]');
      if (clickable) {
        queueTrack(module, 'click');
      }
    }, {
      passive: true
    });
  }

  /**
   * Initialize stats tracking
   */
  function init() {
    // Wait for DOM ready
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', function () {
        initImpressionTracking();
        initClickTracking();
        initReadTimeTracking();
      });
    } else {
      initImpressionTracking();
      initClickTracking();
      initReadTimeTracking();
    }

    // Flush any pending tracks and read times before page unload
    var flushAll = function flushAll() {
      flushPendingTracks();
      flushReadTimes();
    };
    window.addEventListener('beforeunload', flushAll);
    window.addEventListener('pagehide', flushAll);
  }

  // Start tracking
  init();
})();
//# sourceMappingURL=stats.js.map
