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

  const config = window.superchargerStats;
  const { apiUrl, nonce } = config;

  // Storage keys
  const STORAGE_KEY = 'supercharger_stats';
  const VISITOR_KEY = 'supercharger_visitor';

  // Get today's date string (YYYY-MM-DD)
  const TODAY = new Date().toISOString().split('T')[0];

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
      const r = (Math.random() * 16) | 0;
      const v = c === 'x' ? r : (r & 0x3) | 0x8;
      return v.toString(16);
    });
  }

  /**
   * Get or create visitor hash (persists across sessions)
   * @returns {string}
   */
  function getVisitorHash() {
    try {
      let hash = localStorage.getItem(VISITOR_KEY);
      if (!hash) {
        hash = generateUUID();
        localStorage.setItem(VISITOR_KEY, hash);
      }
      return hash;
    } catch {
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
      const data = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
      // Reset if different day
      if (data.date !== TODAY) {
        return { date: TODAY, impressions: [] };
      }
      return {
        date: TODAY,
        impressions: data.impressions || [],
      };
    } catch {
      return { date: TODAY, impressions: [] };
    }
  }

  /**
   * Save tracking data to localStorage
   * @param {{ date: string, impressions: string[] }} data
   */
  function saveTrackingData(data) {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
    } catch {
      // Silent fail if localStorage unavailable
    }
  }

  /**
   * Check if impression was already tracked today for this visitor
   * @param {string} module
   * @returns {boolean}
   */
  function hasImpressionToday(module) {
    const data = getTrackingData();
    return data.impressions.includes(module);
  }

  /**
   * Mark impression as tracked for today
   * @param {string} module
   */
  function markImpression(module) {
    const data = getTrackingData();
    if (!data.impressions.includes(module)) {
      data.impressions.push(module);
      saveTrackingData(data);
    }
  }

  // Visitor hash (generated once, persists in localStorage)
  const visitorHash = getVisitorHash();

  // Track which modules have already registered an impression this page load
  const impressedThisSession = new Set();

  // Track read time: module slug -> timestamp when became visible
  const moduleVisibleSince = new Map();

  // Track which modules already sent read_time this session (to avoid duplicates)
  const readTimeSentThisSession = new Set();

  // Debounce tracking requests
  const pendingTracks = new Map();
  let flushTimeout = null;

  /**
   * Queue a tracking event (batches multiple events)
   *
   * @param {string} module - Module slug
   * @param {string} action - Action type: impression or click
   */
  function queueTrack(module, action) {
    const key = `${module}:${action}`;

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
      pendingTracks.set(key, { module, action, count: 0 });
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
    pendingTracks.forEach(({ module, action }) => {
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
  function sendTrack(module, action, duration = null) {
    // Use sendBeacon for reliability (works even on page unload)
    if (navigator.sendBeacon) {
      const formData = new FormData();
      formData.append('module', module);
      formData.append('action', action);
      formData.append('visitor', visitorHash);
      formData.append('_wpnonce', nonce);
      if (duration !== null) {
        formData.append('duration', String(duration));
      }

      navigator.sendBeacon(`${apiUrl}/stats/track`, formData);
    } else {
      // Fallback to fetch
      const body = { module, action, visitor: visitorHash };
      if (duration !== null) {
        body.duration = duration;
      }
      fetch(`${apiUrl}/stats/track`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': nonce,
        },
        body: JSON.stringify(body),
        keepalive: true,
      }).catch(() => {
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
    moduleVisibleSince.forEach((startTime, module) => {
      const duration = Math.round((Date.now() - startTime) / 1000);
      sendReadTime(module, duration);
    });
    moduleVisibleSince.clear();
  }

  /**
   * Initialize IntersectionObserver for impression tracking
   */
  function initImpressionTracking() {
    const modules = document.querySelectorAll('[data-supercharger-module]');

    // Check for IntersectionObserver support
    if (!('IntersectionObserver' in window)) {
      // Fallback: track all visible modules immediately
      modules.forEach(el => {
        const module = el.dataset.superchargerModule;
        if (module) {
          queueTrack(module, 'impression');
        }
      });
      return;
    }

    const observer = new IntersectionObserver(
      entries => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            const module = entry.target.dataset.superchargerModule;
            if (module) {
              queueTrack(module, 'impression');
              // Stop observing after first impression
              observer.unobserve(entry.target);
            }
          }
        });
      },
      {
        threshold: 0.5, // 50% visibility threshold
        rootMargin: '0px',
      }
    );

    // Observe all module containers
    modules.forEach(el => {
      observer.observe(el);
    });

    // Also observe dynamically added modules
    const mutationObserver = new MutationObserver(mutations => {
      mutations.forEach(mutation => {
        mutation.addedNodes.forEach(node => {
          if (node.nodeType === Node.ELEMENT_NODE) {
            // Check if the node itself is a module
            if (node.dataset && node.dataset.superchargerModule) {
              observer.observe(node);
            }
            // Check children
            if (node.querySelectorAll) {
              node.querySelectorAll('[data-supercharger-module]').forEach(el => {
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
      subtree: true,
    });
  }

  /**
   * Initialize IntersectionObserver for read time tracking
   * Tracks how long modules are visible in the viewport
   */
  function initReadTimeTracking() {
    const modules = document.querySelectorAll('[data-supercharger-module]');

    // Check for IntersectionObserver support
    if (!('IntersectionObserver' in window)) {
      return;
    }

    const readTimeObserver = new IntersectionObserver(
      entries => {
        entries.forEach(entry => {
          const module = entry.target.dataset.superchargerModule;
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
            const startTime = moduleVisibleSince.get(module);
            if (startTime) {
              const duration = Math.round((Date.now() - startTime) / 1000);
              sendReadTime(module, duration);
              moduleVisibleSince.delete(module);
            }
          }
        });
      },
      {
        threshold: 0.5, // 50% visibility threshold (same as impressions)
        rootMargin: '0px',
      }
    );

    // Observe all module containers
    modules.forEach(el => {
      readTimeObserver.observe(el);
    });

    // Also observe dynamically added modules
    const mutationObserver = new MutationObserver(mutations => {
      mutations.forEach(mutation => {
        mutation.addedNodes.forEach(node => {
          if (node.nodeType === Node.ELEMENT_NODE) {
            if (node.dataset && node.dataset.superchargerModule) {
              readTimeObserver.observe(node);
            }
            if (node.querySelectorAll) {
              node.querySelectorAll('[data-supercharger-module]').forEach(el => {
                readTimeObserver.observe(el);
              });
            }
          }
        });
      });
    });

    mutationObserver.observe(document.body, {
      childList: true,
      subtree: true,
    });
  }

  /**
   * Initialize click tracking via event delegation
   */
  function initClickTracking() {
    document.addEventListener(
      'click',
      e => {
        // Find closest module container
        const moduleEl = e.target.closest('[data-supercharger-module]');
        if (!moduleEl) {
          return;
        }

        const module = moduleEl.dataset.superchargerModule;
        if (!module) {
          return;
        }

        // Check if this is a clickable element (link, button, anchor navigation, etc.)
        const clickable = e.target.closest('a, button, [role="button"], [data-supercharger-click], [data-target]');
        if (clickable) {
          queueTrack(module, 'click');
        }
      },
      { passive: true }
    );
  }

  /**
   * Initialize stats tracking
   */
  function init() {
    // Wait for DOM ready
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', () => {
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
    const flushAll = () => {
      flushPendingTracks();
      flushReadTimes();
    };
    window.addEventListener('beforeunload', flushAll);
    window.addEventListener('pagehide', flushAll);
  }

  // Start tracking
  init();
})();
