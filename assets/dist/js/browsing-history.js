"use strict";

/**
 * Browsing History Tracker
 * Simple client-side tracking using cookies
 */

(function () {
  'use strict';

  /**
   * Get cookie value
   */
  function getCookie(name) {
    var value = "; ".concat(document.cookie);
    var parts = value.split("; ".concat(name, "="));
    if (parts.length === 2) {
      return parts.pop().split(';').shift();
    }
    return null;
  }

  /**
   * Set cookie value
   */
  function setCookie(name, value, days) {
    var expires = new Date();
    expires.setTime(expires.getTime() + days * 24 * 60 * 60 * 1000);
    document.cookie = "".concat(name, "=").concat(value, ";expires=").concat(expires.toUTCString(), ";path=/");
  }

  /**
   * Get browsing history from cookie
   */
  function getHistory() {
    var cookie = getCookie('aivf_history');
    if (!cookie) return [];
    try {
      return JSON.parse(decodeURIComponent(cookie));
    } catch (e) {
      return [];
    }
  }

  /**
   * Save browsing history to cookie
   */
  function saveHistory(history) {
    // Keep last 20 items
    var limited = history.slice(0, 20);
    var encoded = encodeURIComponent(JSON.stringify(limited));
    setCookie('aivf_history', encoded, 30);
  }

  /**
   * Track current page view
   */
  function trackPageView() {
    if (!window.aivfBrowsingHistoryData) return;
    var data = window.aivfBrowsingHistoryData;
    var postId = data.postId;
    if (!postId) return;
    var history = getHistory();

    // Remove if already exists
    var filtered = history.filter(function (item) {
      return item.id !== postId;
    });

    // Add to beginning
    filtered.unshift({
      id: postId,
      time: Date.now()
    });
    saveHistory(filtered);
  }

  // Track on page load
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', trackPageView);
  } else {
    trackPageView();
  }
})();
//# sourceMappingURL=browsing-history.js.map
