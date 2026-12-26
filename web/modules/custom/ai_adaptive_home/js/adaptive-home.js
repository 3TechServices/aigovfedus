(function () {
  'use strict';

  function initAdaptiveHome() {
    var root = document.querySelector('.adaptive-home');
    if (!root || root.dataset.adaptiveBound === 'true') {
      return;
    }
    root.dataset.adaptiveBound = 'true';

    var apiUrl = root.dataset.apiUrl || '/adaptive-home/api';
    var resetUrl = root.dataset.resetUrl || '/';
    var form = root.querySelector('.adaptive-search-form');
    var input = root.querySelector('#adaptive-query-input');
    var resultsEl = root.querySelector('#adaptive-results');
    var loadingEl = root.querySelector('#adaptive-loading');
    var activeController = null;

    function createEl(tag, className, text) {
      var el = document.createElement(tag);
      if (className) {
        el.className = className;
      }
      if (text !== undefined && text !== null) {
        el.textContent = text;
      }
      return el;
    }

    function renderMeta(metaList) {
      var dl = createEl('dl', 'adaptive-card__meta');
      metaList.forEach(function (field) {
        var row = createEl('div', 'adaptive-card__meta-row');
        row.appendChild(createEl('dt', '', field.label + ':'));
        var dd = createEl('dd', '');
        var lines = String(field.value || '').split(/\r?\n/);
        lines.forEach(function (line, idx) {
          if (idx > 0) {
            dd.appendChild(document.createElement('br'));
          }
          dd.appendChild(document.createTextNode(line));
        });
        row.appendChild(dd);
        dl.appendChild(row);
      });
      return dl;
    }

    function renderResults(data) {
      var fragment = document.createDocumentFragment();

      if (data.is_adaptive) {
        root.classList.add('is-adaptive');
        var banner = createEl('section', 'adaptive-banner adaptive-animate-in');
        var row = createEl('div', 'adaptive-banner__row');
        var content = createEl('div', 'adaptive-banner__content');
        content.appendChild(createEl('span', 'adaptive-badge', 'AI Summary'));

        if (data.ai_summary) {
          content.appendChild(createEl('p', 'adaptive-banner__summary', data.ai_summary));
        }
        row.appendChild(content);

        var resetLink = createEl('a', 'adaptive-reset-btn', 'Reset view');
        resetLink.href = resetUrl;
        row.appendChild(resetLink);
        banner.appendChild(row);
        fragment.appendChild(banner);
      }
      else {
        root.classList.remove('is-adaptive');
      }

      if (!data.sections || data.sections.length === 0) {
        var empty = createEl('div', 'adaptive-empty adaptive-animate-in');
        var p = createEl('p', '');
        p.appendChild(document.createTextNode('No matching sections were found for \u201C' + data.query + '\u201D. Try another question or '));
        var resetA = createEl('a', 'adaptive-reset-inline', 'reset to the default homepage');
        resetA.href = resetUrl;
        p.appendChild(resetA);
        p.appendChild(document.createTextNode('.'));
        empty.appendChild(p);
        fragment.appendChild(empty);
      }
      else {
        var cardIndex = 0;
        data.sections.forEach(function (section) {
          var sec = createEl('section', 'adaptive-section adaptive-animate-in');

          var secHeader = createEl('header', 'adaptive-section__header');
          secHeader.appendChild(createEl('h2', 'adaptive-section__title', section.heading));
          if (section.subtitle) {
            secHeader.appendChild(createEl('p', 'adaptive-section__subtitle', section.subtitle));
          }
          sec.appendChild(secHeader);

          var grid = createEl('div', 'adaptive-grid');
          (section.items || []).forEach(function (item) {
            var card = createEl('article', 'adaptive-card adaptive-card--' + item.type + ' adaptive-card--enter');
            card.style.animationDelay = Math.min(cardIndex * 55, 450) + 'ms';
            cardIndex += 1;

            card.appendChild(createEl('span', 'adaptive-card__type', item.type_label));

            var titleEl = createEl('h3', 'adaptive-card__title');
            var titleLink = createEl('a', '', item.title);
            titleLink.href = item.url;
            titleEl.appendChild(titleLink);
            card.appendChild(titleEl);

            if (item.summary) {
              card.appendChild(createEl('p', 'adaptive-card__summary', item.summary));
            }

            if (item.meta && item.meta.length > 0) {
              card.appendChild(renderMeta(item.meta));
            }

            var actions = createEl('div', 'adaptive-card__actions');
            var detailsLink = createEl('a', 'adaptive-card__link', 'View details \u2192');
            detailsLink.href = item.url;
            actions.appendChild(detailsLink);

            if (item.external_url) {
              var extLink = createEl('a', 'adaptive-card__link adaptive-card__link--ext', 'Official resource \u2197');
              extLink.href = item.external_url;
              extLink.target = '_blank';
              extLink.rel = 'noopener';
              actions.appendChild(extLink);
            }
            card.appendChild(actions);
            grid.appendChild(card);
          });

          sec.appendChild(grid);
          fragment.appendChild(sec);
        });
      }

      resultsEl.innerHTML = '';
      resultsEl.appendChild(fragment);
    }

    function runQuery(query, pushState) {
      var trimmed = String(query || '').trim();
      if (input) {
        input.value = trimmed;
      }

      if (activeController) {
        activeController.abort();
      }
      activeController = new AbortController();

      if (pushState) {
        var nextUrl = trimmed ? (resetUrl + '?q=' + encodeURIComponent(trimmed)) : resetUrl;
        window.history.pushState({ q: trimmed }, '', nextUrl);
      }

      resultsEl.classList.add('is-leaving');
      if (loadingEl) {
        loadingEl.hidden = false;
        loadingEl.querySelector('.adaptive-loading__text').textContent = trimmed
          ? 'Assembling sections for \u201C' + trimmed + '\u201D\u2026'
          : 'Restoring default homepage\u2026';
      }

      var fetchUrl = apiUrl + (trimmed ? ('?q=' + encodeURIComponent(trimmed)) : '');
      var leaveDelay = new Promise(function (resolve) {
        setTimeout(resolve, 180);
      });

      Promise.all([
        fetch(fetchUrl, {
          headers: { Accept: 'application/json' },
          signal: activeController.signal,
        }).then(function (resp) {
          if (!resp.ok) {
            throw new Error('Request failed: ' + resp.status);
          }
          return resp.json();
        }),
        leaveDelay,
      ])
        .then(function (results) {
          var data = results[0];
          if (loadingEl) {
            loadingEl.hidden = true;
          }
          resultsEl.classList.remove('is-leaving');
          renderResults(data);
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') {
            return;
          }
          if (loadingEl) {
            loadingEl.hidden = true;
          }
          resultsEl.classList.remove('is-leaving');
          // Fallback to normal navigation if fetch fails.
          window.location.href = trimmed ? (resetUrl + '?q=' + encodeURIComponent(trimmed)) : resetUrl;
        });
    }

    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        runQuery(input ? input.value : '', true);
      });
    }

    root.addEventListener('click', function (e) {
      var chip = e.target.closest('.adaptive-examples__chip');
      if (chip) {
        e.preventDefault();
        runQuery(chip.textContent.trim(), true);
        return;
      }

      var resetBtn = e.target.closest('.adaptive-reset-btn, .adaptive-reset-inline');
      if (resetBtn) {
        e.preventDefault();
        runQuery('', true);
      }
    });

    window.addEventListener('popstate', function () {
      var params = new URLSearchParams(window.location.search);
      runQuery(params.get('q') || '', false);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAdaptiveHome);
  }
  else {
    initAdaptiveHome();
  }
})();
