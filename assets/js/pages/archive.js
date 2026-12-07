/* 文章归档：自定义宣纸年份直达面板 + 滚轮自动展开后续时间轴 */
(function () {
  var timeline = document.getElementById('archive-timeline');
  var sentinel = document.getElementById('archive-sentinel');
  var dd = document.getElementById('archive-dropdown');
  var ddBtn = document.getElementById('archive-dropdown-btn');
  var ddMenu = document.getElementById('archive-year-menu');
  var ddLabel = document.getElementById('archive-dropdown-label');

  var loadedItems = sentinel ? parseInt(sentinel.getAttribute('data-loaded') || '0', 10) : 0;
  var totalItems = sentinel ? parseInt(sentinel.getAttribute('data-total') || '0', 10) : 0;

  function remainingBatches() {
    return Array.prototype.slice.call(document.querySelectorAll('template.archive-batch'));
  }

  function updateStatus() {
    if (!sentinel) return;
    var left = remainingBatches().length;
    var span = sentinel.querySelector('span');
    var icon = sentinel.querySelector('i');
    if (left > 0) {
      sentinel.classList.add('is-loading');
      if (span) span.textContent = '向下滚动继续展卷（已展 ' + loadedItems + ' / ' + totalItems + ' 项）';
      if (icon) icon.className = 'ph ph-scroll';
    } else {
      sentinel.classList.remove('is-loading');
      if (span) span.textContent = '已展至长卷尽头（共 ' + totalItems + ' 项）';
      if (icon) icon.className = 'ph ph-seal-check';
    }
  }

  function mountNextBatch() {
    var batch = document.querySelector('template.archive-batch');
    if (!batch || !timeline) return false;
    var frag = batch.content.cloneNode(true);
    var conts = Array.prototype.slice.call(frag.querySelectorAll('.year-cont[data-append-to]'));
    conts.forEach(function (cont) {
      var targetId = cont.getAttribute('data-append-to');
      var targetBlock = targetId ? document.getElementById(targetId) : null;
      var entries = targetBlock ? targetBlock.querySelector('.year-entries') : null;
      if (entries) {
        while (cont.firstChild) entries.appendChild(cont.firstChild);
        if (cont.parentNode) cont.parentNode.removeChild(cont);
      }
    });
    timeline.appendChild(frag);
    loadedItems += parseInt(batch.getAttribute('data-items') || '0', 10);
    batch.parentNode.removeChild(batch);
    updateStatus();
    return true;
  }

  function ensureYearLoaded(targetId) {
    var guard = 0;
    while (!document.getElementById(targetId) && guard < 200) {
      if (!mountNextBatch()) break;
      guard++;
    }
    return document.getElementById(targetId);
  }

  function checkViewportAndLoad() {
    if (!sentinel) return;
    var guard = 0;
    while (document.querySelector('template.archive-batch') && guard < 10) {
      var rect = sentinel.getBoundingClientRect();
      if (rect.top > window.innerHeight + 120) break;
      if (!mountNextBatch()) break;
      guard++;
    }
  }

  /* 滚动加载 */
  if (sentinel) {
    updateStatus();
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        if (entries.some(function (e) { return e.isIntersecting; })) {
          checkViewportAndLoad();
        }
      }, { rootMargin: '120px 0px' });
      io.observe(sentinel);
    }
    var scrollTimer = 0;
    window.addEventListener('scroll', function () {
      if (scrollTimer) return;
      scrollTimer = window.setTimeout(function () {
        scrollTimer = 0;
        checkViewportAndLoad();
      }, 90);
    }, { passive: true });
    sentinel.addEventListener('click', function () {
      if (mountNextBatch()) checkViewportAndLoad();
    });
    checkViewportAndLoad();
  }

  /* 自定义年份下拉面板 */
  function setMenuOpen(open) {
    if (!dd || !ddBtn) return;
    dd.classList.toggle('is-open', open);
    ddBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open && ddMenu) {
      var act = ddMenu.querySelector('.archive-dropdown-opt.is-active');
      if (act && act.scrollIntoView) act.scrollIntoView({ block: 'nearest' });
    }
  }

  if (dd && ddBtn && ddMenu) {
    ddBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      setMenuOpen(!dd.classList.contains('is-open'));
    });

    ddMenu.addEventListener('click', function (e) {
      var opt = e.target.closest('.archive-dropdown-opt');
      if (!opt) return;
      var targetId = opt.getAttribute('data-target');
      var label = opt.getAttribute('data-label');
      ddMenu.querySelectorAll('.archive-dropdown-opt').forEach(function (o) {
        var on = o === opt;
        o.classList.toggle('is-active', on);
        o.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      if (ddLabel && label) ddLabel.textContent = label;
      setMenuOpen(false);
      var targetEl = targetId ? ensureYearLoaded(targetId) : null;
      if (targetEl) {
        targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });

    document.addEventListener('click', function (e) {
      if (dd.classList.contains('is-open') && !dd.contains(e.target)) {
        setMenuOpen(false);
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && dd.classList.contains('is-open')) {
        setMenuOpen(false);
        ddBtn.focus();
      }
    });
  }

  /* 若带着 #year-XXXX 锚点打开，自动展至对应年份并定位 */
  if (window.location.hash && /^#year-\d+$/.test(window.location.hash)) {
    var hashEl = ensureYearLoaded(window.location.hash.slice(1));
    if (hashEl) {
      window.setTimeout(function () {
        hashEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }, 40);
    }
  }
})();
