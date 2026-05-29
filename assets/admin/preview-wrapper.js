(function () {
  var config = window.superchargerPreview || { scrollTarget: '', instantScroll: false };

  function scrollToModule(smooth, callback) {
    var frame = document.getElementById('preview-frame');
    if (!frame) {
      if (callback) {
        callback();
      }
      return;
    }

    try {
      var frameDoc = frame.contentDocument || frame.contentWindow.document;
      var target = config.scrollTarget ? frameDoc.querySelector(config.scrollTarget) : null;

      if (!target) {
        if (config.scrollTarget) {
          console.warn('Module element not found:', config.scrollTarget);
        }
        if (callback) {
          callback();
        }
        return;
      }

      var originalTransition = target.style.transition;
      var originalTransform = target.style.transform;

      function startPulse() {
        if (!smooth) {
          return;
        }
        target.style.transition = 'all 0.3s cubic-bezier(0.4, 0, 0.2, 1)';
        setTimeout(function () {
          target.style.transform = 'scale(1.02)';
        }, 50);
        setTimeout(function () {
          target.style.transform = 'scale(1)';
        }, 350);
        setTimeout(function () {
          target.style.transform = 'scale(1.02)';
        }, 650);
        setTimeout(function () {
          target.style.transform = 'scale(1)';
        }, 950);
        setTimeout(function () {
          target.style.transition = originalTransition;
          target.style.transform = originalTransform;
        }, 1250);
      }

      var scrollContainer = frameDoc.scrollingElement || frameDoc.documentElement;
      var targetRect = target.getBoundingClientRect();
      var viewportHeight = frameDoc.defaultView.innerHeight;
      var moduleHeight = targetRect.height;

      if (smooth) {
        var observer = new IntersectionObserver(
          function (entries) {
            entries.forEach(function (entry) {
              if (entry.isIntersecting && entry.intersectionRatio > 0.25) {
                observer.disconnect();
                setTimeout(function () {
                  startPulse();
                }, 150);
              }
            });
          },
          { root: null, threshold: [0, 0.25, 0.5, 0.75, 1] }
        );

        observer.observe(target);

        if (moduleHeight <= viewportHeight) {
          target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
          var smoothPosition = targetRect.top + scrollContainer.scrollTop - 100;
          scrollContainer.scrollTo({ top: smoothPosition, behavior: 'smooth' });
        }

        setTimeout(function () {
          var rect = target.getBoundingClientRect();
          var inView = rect.top >= 0 && rect.bottom <= viewportHeight;
          if (inView) {
            observer.disconnect();
            startPulse();
          }
        }, 100);

        if (callback) {
          callback();
        }
      } else {
        if (moduleHeight <= viewportHeight) {
          target.scrollIntoView({ behavior: 'instant', block: 'center' });
        } else {
          var instantPosition = targetRect.top + scrollContainer.scrollTop - 100;
          scrollContainer.scrollTo({ top: instantPosition, behavior: 'instant' });
        }
        if (callback) {
          callback();
        }
      }
    } catch (e) {
      console.error('Cannot access iframe content:', e);
      if (callback) {
        callback();
      }
    }
  }

  function handleFrameLoad() {
    var frame = document.getElementById('preview-frame');
    if (!frame) {
      return;
    }

    if (config.instantScroll) {
      setTimeout(function () {
        scrollToModule(false, function () {
          frame.classList.add('ready');
          window.parent.postMessage({ type: 'preview-ready' }, '*');
        });
      }, 50);
    } else {
      frame.classList.add('ready');
      setTimeout(function () {
        scrollToModule(true);
        window.parent.postMessage({ type: 'preview-ready' }, '*');
      }, 100);
    }
  }

  window.addEventListener('message', function (event) {
    if (event.data && event.data.type === 'scroll-to-module') {
      var smooth = event.data.smooth !== false;
      scrollToModule(smooth);
    }
  });

  document.addEventListener('DOMContentLoaded', function () {
    var frame = document.getElementById('preview-frame');
    if (frame) {
      // Run handleFrameLoad when the iframe's real navigation finishes.
      // A freshly created iframe starts on about:blank, whose document
      // already reports readyState 'complete' — branching on readyState
      // therefore fired handleFrameLoad against the blank document and the
      // real-content auto-scroll never ran. The load event only fires for
      // the actual src navigation, so always wait for it.
      frame.addEventListener('load', handleFrameLoad);
    }
  });
})();
