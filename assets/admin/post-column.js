(function () {
  var config = window.superchargerPostColumn || { icons: {}, editPostUrl: '', i18n: {} };
  var icons = config.icons || {};
  var i18n = config.i18n || {};

  var popup = document.getElementById('supercharger-status-popup');
  if (!popup) {
    return;
  }

  var popupIndexing = document.getElementById('supercharger-popup-indexing');
  var popupGeneration = document.getElementById('supercharger-popup-generation');
  var popupExclusions = document.getElementById('supercharger-popup-exclusions');
  var popupEditBtn = document.getElementById('supercharger-popup-edit');
  var closeBtn = popup.querySelector('.supercharger-popup-close');

  var currentPostId = null;

  function getStatusIcon(status, useOverride) {
    if (useOverride) {
      return icons.override;
    }
    return icons[status] || icons.none || { symbol: '', class: '' };
  }

  function escapeHtml(value) {
    var div = document.createElement('div');
    div.textContent = value == null ? '' : String(value);
    return div.innerHTML;
  }

  function renderStatusRow(status, message) {
    var icon = getStatusIcon(status, false);
    return (
      '<div class="supercharger-popup-status-row">' +
      '<span class="supercharger-popup-status-icon ' +
      escapeHtml(icon.class) +
      '">' +
      (icon.symbol || '') +
      '</span>' +
      '<span>' +
      escapeHtml(message) +
      '</span>' +
      '</div>'
    );
  }

  function showPopup(data) {
    currentPostId = data.postId;

    popupIndexing.innerHTML = renderStatusRow(data.indexing.status, data.indexing.message);

    var genHtml = renderStatusRow(data.generation.status, data.generation.message);

    if (data.generation.tasks && data.generation.tasks.length > 0) {
      genHtml += '<ul class="supercharger-popup-task-list">';
      data.generation.tasks.forEach(function (task) {
        var taskIcon = getStatusIcon(task.status, task.use_override);
        var overrideBadge = task.use_override
          ? '<span class="supercharger-popup-override-badge">' + escapeHtml(i18n.override || '') + '</span>'
          : '';
        var skipReason =
          task.status === 'skipped' && task.message
            ? '<span class="supercharger-popup-skip-reason">' + escapeHtml(task.message) + '</span>'
            : '';
        genHtml +=
          '<li>' +
          '<span class="supercharger-popup-status-icon ' +
          escapeHtml(taskIcon.class) +
          '">' +
          (taskIcon.symbol || '') +
          '</span>' +
          '<span class="supercharger-popup-task-title">' +
          escapeHtml(task.title) +
          '</span>' +
          overrideBadge +
          skipReason +
          '</li>';
      });
      genHtml += '</ul>';
    }
    popupGeneration.innerHTML = genHtml;

    var exclHtml = '';
    if (data.excluded.indexing) {
      exclHtml += renderStatusRow('excluded', i18n.excludedFromIndexing || '');
    }
    if (data.excluded.generation) {
      exclHtml += renderStatusRow('excluded', i18n.excludedFromGeneration || '');
    }
    if (!exclHtml) {
      exclHtml = '<p>' + escapeHtml(i18n.noExclusions || '') + '</p>';
    }
    popupExclusions.innerHTML = exclHtml;

    popup.classList.add('is-open');
  }

  function hidePopup() {
    popup.classList.remove('is-open');
    currentPostId = null;
  }

  document.addEventListener('click', function (e) {
    var indicator = e.target.closest('.supercharger-status-clickable');
    if (indicator) {
      e.preventDefault();
      e.stopPropagation();
      try {
        showPopup(JSON.parse(indicator.dataset.superchargerStatus));
      } catch (err) {
        console.error('SUPERCHARGER: Failed to parse status data', err);
      }
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' || e.key === ' ') {
      var indicator = e.target.closest('.supercharger-status-clickable');
      if (indicator) {
        e.preventDefault();
        try {
          showPopup(JSON.parse(indicator.dataset.superchargerStatus));
        } catch (err) {
          console.error('SUPERCHARGER: Failed to parse status data', err);
        }
      }
    }
    if (e.key === 'Escape' && popup.classList.contains('is-open')) {
      hidePopup();
    }
  });

  closeBtn.addEventListener('click', hidePopup);

  popup.addEventListener('click', function (e) {
    if (e.target === popup) {
      hidePopup();
    }
  });

  popupEditBtn.addEventListener('click', function () {
    if (currentPostId && config.editPostUrl) {
      window.location.href = config.editPostUrl + '?post=' + encodeURIComponent(currentPostId) + '&action=edit';
    }
  });
})();
