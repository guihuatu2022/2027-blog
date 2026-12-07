/* ===================================================================
   岁月博客 core.js（由原 shared.js 整理）
   阶段1：仍为前端演示逻辑；阶段3起登录/加密改为服务器端校验
   "三十而立" 博客 — 全局公共脚本
   所有前端页面 & 后台页面共享此文件
   统一：登录管理 / Toast / Tab 切换 / 抽屉 / 进度条 / 灯箱 / 弹窗
   =================================================================== */
(function(global) {
  'use strict';

  var ADMIN_STORAGE_KEY = 'blog_admin_logged_in';

  /* -------------------------------------------------------------------
     1. Toast 通知
     ------------------------------------------------------------------- */
  function createToastContainer() {
    var el = document.getElementById('global-toast');
    if (el) return el;
    el = document.createElement('div');
    el.id = 'global-toast';
    el.className = 'toast';
    document.body.appendChild(el);
    return el;
  }

  function showToast(msg, duration) {
    duration = duration || 2000;
    var el = createToastContainer();
    el.textContent = msg;
    el.classList.add('show');
    clearTimeout(el._timeout);
    el._timeout = setTimeout(function() { el.classList.remove('show'); }, duration);
  }

  /* -------------------------------------------------------------------
     2. Tab 切换（支持通过 data-tab-url="query|hash" 自动记忆当前 Tab）
     ------------------------------------------------------------------- */
  function switchTab(btn, panelId) {
    var bar = btn.parentElement;
    if (!bar) return;

    bar.querySelectorAll('.tab-btn').forEach(function(b) { b.classList.remove('active'); });
    btn.classList.add('active');

    var container = findTabContainer(btn);
    if (!container) return;

    container.querySelectorAll('.tab-panel').forEach(function(p) { p.classList.remove('active'); });
    var panel = document.getElementById(panelId);
    if (panel) panel.classList.add('active');

    container.querySelectorAll('[data-tab-action]').forEach(function(act) {
      act.classList.toggle('hidden', act.getAttribute('data-tab-action') !== panelId);
    });

    var syncMode = bar.getAttribute('data-tab-url');
    if (syncMode && global.history && global.history.replaceState) {
      try {
        var u = new URL(global.location.href);
        if (syncMode === 'query') {
          u.searchParams.set('tab', panelId.replace(/^tab-/, ''));
          u.hash = '';
        } else if (syncMode === 'hash') {
          u.hash = panelId;
        }
        global.history.replaceState(null, '', u.toString());
      } catch (e) {}
    }
    syUpdateBatchCounts();
  }

  function findTabContainer(el) {
    var p = el.parentElement;
    while (p) {
      if (p.querySelector('.tab-panel')) return p;
      p = p.parentElement;
    }
    return document;
  }

  /* -------------------------------------------------------------------
     3. 批量全选
     ------------------------------------------------------------------- */
  function toggleSelectAll(cb, tableId) {
    var table = document.getElementById(tableId);
    if (!table) return;
    table.querySelectorAll('tbody input[type="checkbox"]').forEach(function(c) {
      c.checked = cb.checked;
    });
  }

  /* -------------------------------------------------------------------
     4. 管理员登录 / 登出
     ------------------------------------------------------------------- */
  function isAdmin() {
    return document.body.classList.contains('is-admin');
  }

  function setAdmin(state) {
    var menus = document.querySelectorAll('.admin-menu-item');
    if (state) {
      document.body.classList.add('is-admin');
      localStorage.setItem(ADMIN_STORAGE_KEY, '1');
      menus.forEach(function(m) { m.style.opacity = '1'; m.style.maxHeight = '300px'; m.style.transform = 'translateY(0)'; });
    } else {
      document.body.classList.remove('is-admin');
      localStorage.removeItem(ADMIN_STORAGE_KEY);
      menus.forEach(function(m) { m.style.opacity = '0'; m.style.maxHeight = '0'; m.style.transform = 'translateY(10px)'; });
    }
  }

  /* 登录状态以服务器为准（window.SY.admin 由 PHP 输出），不再存放在浏览器本地 */
  function restoreAdmin() {
    try { localStorage.removeItem(ADMIN_STORAGE_KEY); } catch (e) {}
    if (global.SY && SY.admin) setAdmin(true);
  }

  /* 带 CSRF 令牌的 POST 请求，返回 JSON */
  function apiPost(url, data) {
    var body = new URLSearchParams();
    Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': (global.SY && SY.csrf) || '', 'Accept': 'application/json' },
      body: body
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, msg: '服务器返回异常（' + r.status + '）' }; });
    }).then(function (res) {
      if (res && res.csrf && global.SY) SY.csrf = res.csrf;
      return res;
    }, function () { return { ok: false, msg: '网络连接失败，请稍后再试' }; });
  }

  /* -------------------------------------------------------------------
     5. 密码弹窗 (管理员登录) & 已登录「主」字菜单
     ------------------------------------------------------------------- */
  var hostMenuEl = null;
  function closeHostMenu() {
    if (hostMenuEl) hostMenuEl.classList.add('hidden');
  }
  function openHostMenu(anchorEl) {
    if (!hostMenuEl) {
      hostMenuEl = document.createElement('div');
      hostMenuEl.id = 'sy-host-menu';
      hostMenuEl.className = 'sy-host-menu modal-paper-bg hidden';
      var uAdmin = (global.SY && SY.urls && SY.urls.admin) || '/admin.php';
      var uNew = (global.SY && SY.urls && SY.urls.postNew) || '/admin.php?m=post-edit';
      hostMenuEl.innerHTML = ''
        + '<a class="sy-host-item" href="' + uAdmin + '"><i class="ph ph-gauge"></i> 进入后台管理</a>'
        + '<a class="sy-host-item" href="' + uNew + '"><i class="ph ph-pen-nib"></i> 写新文章</a>'
        + '<div class="sy-host-sep"></div>'
        + '<button type="button" class="sy-host-item is-danger" id="sy-host-logout"><i class="ph ph-sign-out"></i> 收起私印（退出）</button>';
      document.body.appendChild(hostMenuEl);
      hostMenuEl.querySelector('#sy-host-logout').addEventListener('click', function () {
        closeHostMenu();
        if (global.logoutAdmin) global.logoutAdmin();
      });
      document.addEventListener('click', function (e) {
        if (!hostMenuEl || hostMenuEl.classList.contains('hidden')) return;
        if (!hostMenuEl.contains(e.target) && !e.target.closest('.seal-btn')) closeHostMenu();
      });
    }
    var willOpen = hostMenuEl.classList.contains('hidden');
    if (!willOpen) { closeHostMenu(); return; }
    hostMenuEl.classList.remove('hidden');
    if (anchorEl && anchorEl.getBoundingClientRect) {
      var r = anchorEl.getBoundingClientRect();
      var mw = hostMenuEl.offsetWidth || 168;
      var left = Math.min(Math.max(8, r.right - mw), global.innerWidth - mw - 8);
      if (r.left < 260 && global.innerWidth >= 768) left = Math.min(r.left, global.innerWidth - mw - 8);
      hostMenuEl.style.top = Math.min(r.bottom + 8, global.innerHeight - 150) + 'px';
      hostMenuEl.style.left = left + 'px';
    } else {
      hostMenuEl.style.top = '60px';
      hostMenuEl.style.right = '20px';
      hostMenuEl.style.left = 'auto';
    }
  }

  function initPasswordModal() {
    var modal = document.getElementById('password-modal');
    if (!modal) return;

    var userInput = document.getElementById('login-username');
    var input = document.getElementById('password-input');
    var submitBtn = document.getElementById('password-submit');
    var cancelBtn = document.getElementById('password-cancel');
    var tsBox = document.getElementById('login-turnstile-widget');
    var tsHint = document.getElementById('login-turnstile-hint');

    var busy = false;
    var tsWidgetId = null;
    var tsSizeMode = '';
    var tsToken = '';
    var tsLoading = false;
    var tsTimer = null;
    var tsScriptEl = null;

    function tsCfg() {
      return (global.SY && SY.turnstile && SY.turnstile.active && SY.turnstile.siteKey && tsBox) ? SY.turnstile : null;
    }

    function setTsHint(msg) {
      if (tsBox) tsBox.classList.toggle('is-error', !!msg);
      if (!tsHint) return;
      tsHint.textContent = msg || '';
      tsHint.classList.toggle('hidden', !msg);
    }

    function desiredTsSize() {
      if (!tsBox) return 'flexible';
      var wrap = tsBox.parentElement || tsBox;
      var w = wrap.getBoundingClientRect ? wrap.getBoundingClientRect().width : 0;
      return (w > 0 && w < 300) ? 'compact' : 'flexible';
    }

    function resetTurnstile() {
      tsToken = '';
      if (global.turnstile && tsWidgetId !== null) {
        try { global.turnstile.reset(tsWidgetId); } catch (_) {}
      }
    }

    function renderTurnstile() {
      var cfg = tsCfg();
      if (!cfg) return;
      setTsHint('');
      var nextMode = desiredTsSize();
      tsBox.classList.toggle('is-compact', nextMode === 'compact');
      if (global.turnstile && typeof global.turnstile.render === 'function') {
        tsBox.classList.remove('is-loading');
        if (tsWidgetId !== null) {
          if (tsSizeMode === nextMode) {
            resetTurnstile();
            return;
          }
          try { global.turnstile.remove(tsWidgetId); } catch (_) {}
          tsWidgetId = null;
        }
        tsSizeMode = nextMode;
        tsWidgetId = global.turnstile.render('#login-turnstile-widget', {
          sitekey: cfg.siteKey,
          theme: 'light',
          size: nextMode,
          callback: function (t) {
            tsToken = t || '';
            tsBox.classList.remove('is-loading');
            setTsHint('');
          },
          'expired-callback': function () {
            tsToken = '';
            setTsHint('人机验证已过期，请重新验证');
          },
          'error-callback': function () {
            tsToken = '';
            tsBox.classList.remove('is-loading');
            setTsHint('人机验证异常，请点击或刷新重试');
          }
        });
        return;
      }
      tsBox.classList.add('is-loading');
      if (tsLoading) return;
      tsLoading = true;
      if (tsScriptEl && tsScriptEl.parentNode) {
        tsScriptEl.parentNode.removeChild(tsScriptEl);
        tsScriptEl = null;
      }
      var s = document.createElement('script');
      s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
      s.async = true;
      s.defer = true;
      tsScriptEl = s;
      clearTimeout(tsTimer);
      tsTimer = setTimeout(function () {
        if (!tsLoading) return;
        tsLoading = false;
        tsBox.classList.remove('is-loading');
        setTsHint('人机验证组件加载超时，请检查网络连接后重试');
      }, 10000);
      s.onload = function () {
        clearTimeout(tsTimer);
        tsLoading = false;
        if (!modal.classList.contains('hidden')) renderTurnstile();
      };
      s.onerror = function () {
        clearTimeout(tsTimer);
        tsLoading = false;
        tsBox.classList.remove('is-loading');
        setTsHint('人机验证组件加载失败，请检查网络后重试');
      };
      document.head.appendChild(s);
    }

    function submit() {
      if (busy || !input) return;
      if (userInput && !userInput.value.trim()) { showToast('请输入用户名'); userInput.focus(); return; }
      if (!input.value) { showToast('请输入印泥密码'); input.focus(); return; }
      if (!global.SY || !SY.urls) { showToast('预览版无法登录，请安装后使用'); return; }
      var payload = { username: userInput ? userInput.value.trim() : '', password: input.value };
      var cfg = tsCfg();
      if (cfg) {
        var token = tsToken || (global.turnstile && tsWidgetId !== null && global.turnstile.getResponse ? global.turnstile.getResponse(tsWidgetId) : '');
        if (!token) {
          showToast('请先完成人机验证');
          renderTurnstile();
          return;
        }
        payload.turnstile_token = token;
      }
      busy = true;
      apiPost(SY.urls.login, payload).then(function (res) {
        busy = false;
        if (!res.ok) {
          input.value = '';
          if (res.turnstile_reset) resetTurnstile();
          showToast(res.msg || '登录失败');
          return;
        }
        input.value = '';
        resetTurnstile();
        showToast(res.msg || '登录成功');
        setAdmin(true);
        modal.classList.add('hidden');
        SY.admin = true;
        /* 从后台被拦截跳转过来的，登录后直接进入后台 */
        if (SY.login) setTimeout(function () { global.location.href = SY.urls.admin; }, 400);
      });
    }


    if (submitBtn) submitBtn.addEventListener('click', submit);
    if (cancelBtn) cancelBtn.addEventListener('click', function() { modal.classList.add('hidden'); });
    if (input) input.addEventListener('keydown', function(e) { if (e.key === 'Enter') submit(); });
    if (userInput) userInput.addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); input.focus(); } });
    global.addEventListener('resize', function () {
      if (!modal.classList.contains('hidden') && tsCfg() && tsWidgetId !== null && desiredTsSize() !== tsSizeMode) {
        renderTurnstile();
      }
    });

    global.showPasswordModal = function(anchorEl) {
      if (global.SY && SY.admin) { openHostMenu(anchorEl); return; }
      modal.classList.remove('hidden');
      if (input) input.value = '';
      renderTurnstile();
      var first = userInput && !userInput.value ? userInput : input;
      if (first) setTimeout(function() { first.focus(); }, 100);
    };
    if (global.SY && SY.login && !SY.admin) global.showPasswordModal();
  }

  /* -------------------------------------------------------------------
     6. 加密内容弹窗（文章 / 相册 / 网盘统一复用）
     ------------------------------------------------------------------- */
  function initEncryptModal() {
    var modal = document.getElementById('encrypt-password-modal');
    if (!modal) return;

    var input = document.getElementById('encrypt-input');
    var submitBtn = document.getElementById('encrypt-submit');
    var cancelBtn = document.getElementById('encrypt-cancel');
    var titleEl = document.getElementById('encrypt-title');
    var headingEl = document.getElementById('encrypt-heading');
    var errEl = document.getElementById('encrypt-error');
    var currentItem = null, onSuccess = null, unlockUrl = null, busy = false;

    function setError(msg) {
      if (errEl) {
        errEl.textContent = msg || '';
        errEl.classList.toggle('hidden', !msg);
      }
      if (input) input.classList.toggle('is-error', !!msg);
    }

    function close() {
      modal.classList.add('hidden');
      setError('');
      currentItem = null;
      onSuccess = null;
      unlockUrl = null;
    }

    /* 口令交给服务器校验，通过后跳转（正文只有校验通过才会输出） */
    function submit() {
      if (busy || !input) return;
      if (!input.value.trim()) {
        setError('请输入启封口令');
        input.focus();
        return;
      }
      if (!unlockUrl) { setError('预览版无法校验口令'); return; }
      busy = true;
      setError('');
      apiPost(unlockUrl, { password: input.value }).then(function (res) {
        busy = false;
        if (!res || !res.ok) {
          var errMsg = (res && res.msg) ? String(res.msg) : '';
          if (!errMsg || /^服务器返回异常/.test(errMsg)) {
            errMsg = '口令错误，请重新输入';
          }
          setError(errMsg);
          input.value = '';
          input.focus();
          return;
        }
        setError('');
        showToast(res.msg || '启封成功');
        var item = currentItem, cb = onSuccess;
        close();
        if (item) item.classList.add('encrypted-unlocked');
        if (cb) cb(item, res);
        else if (res.url) global.location.href = res.url;
        else global.location.reload();
      });
    }

    if (submitBtn) submitBtn.addEventListener('click', submit);
    if (cancelBtn) cancelBtn.addEventListener('click', close);
    if (input) {
      input.addEventListener('keydown', function (e) { if (e.key === 'Enter') submit(); });
      input.addEventListener('input', function () { setError(''); });
    }

    global.openEncryptModal = function (item, title, callback, url, heading) {
      currentItem = item || null;
      onSuccess = callback || null;
      unlockUrl = url || (item && item.getAttribute('data-unlock-url')) || null;
      setError('');
      if (headingEl) headingEl.textContent = heading || '密文启封';
      if (titleEl) titleEl.textContent = title || '加密内容';
      modal.classList.remove('hidden');
      if (input) { input.value = ''; setTimeout(function () { input.focus(); }, 100); }
    };

    document.querySelectorAll('.entry-encrypted[data-unlock-url]').forEach(function (el) {
      if (el.dataset.encryptBound === '1') return;
      el.dataset.encryptBound = '1';
      el.addEventListener('click', function (e) {
        if (el.classList.contains('encrypted-unlocked')) return;
        e.preventDefault();
        var t = el.querySelector('.entry-title-text, .file-name');
        global.openEncryptModal(el, t ? t.textContent.trim() : '加密内容');
      });
    });
  }

  /* -------------------------------------------------------------------
     7. 相册解锁兼容入口（统一复用 #encrypt-password-modal）
     ------------------------------------------------------------------- */
  function initAlbumUnlockModal() {
    global.openAlbumUnlock = function (title, unlockUrl) {
      if (global.openEncryptModal) {
        global.openEncryptModal(null, '解锁《' + title + '》', null, unlockUrl, '密卷启封');
      }
    };
  }

  /* -------------------------------------------------------------------
     8 & 9. 阅读进度条 & 回到顶部（同时兼容 window 与内层滚动容器）
     ------------------------------------------------------------------- */
  function findScrollContainers() {
    var out = [];
    document.querySelectorAll('main.overflow-y-auto, main .overflow-y-auto, .content').forEach(function (el) {
      if (out.indexOf(el) < 0) out.push(el);
    });
    return out;
  }

  function currentScrollInfo(containers) {
    var doc = document.documentElement;
    var winTop = global.scrollY || doc.scrollTop || document.body.scrollTop || 0;
    var winMax = Math.max(0, doc.scrollHeight - doc.clientHeight);
    var bestTop = winTop, bestMax = winMax, bestRatio = winMax > 0 ? winTop / winMax : 0;
    containers.forEach(function (el) {
      var max = el.scrollHeight - el.clientHeight;
      if (max > 40) {
        var r = el.scrollTop / max;
        if (el.scrollTop > bestTop || winMax <= 40) {
          bestTop = el.scrollTop;
          bestMax = max;
          bestRatio = r;
        }
      }
    });
    return { top: bestTop, max: bestMax, ratio: bestRatio };
  }

  function initScrollChrome() {
    var bar = document.querySelector('.reading-progress');
    var btn = document.getElementById('back-to-top');
    if (!bar && !btn) return;
    var containers = findScrollContainers();
    var ticking = false;

    function refresh() {
      ticking = false;
      var info = currentScrollInfo(containers);
      if (bar) {
        bar.style.width = info.max > 180
          ? Math.min(Math.max(info.ratio * 100, 0), 100) + '%'
          : '0%';
      }
      if (btn) btn.classList.toggle('visible', info.top > 360);
    }
    function onScroll() {
      if (!ticking) {
        ticking = true;
        requestAnimationFrame(refresh);
      }
    }
    global.addEventListener('scroll', onScroll, { passive: true });
    containers.forEach(function (el) { el.addEventListener('scroll', onScroll, { passive: true }); });
    if (btn) {
      btn.addEventListener('click', function () {
        global.scrollTo({ top: 0, behavior: 'smooth' });
        containers.forEach(function (el) {
          if (el.scrollTop > 0 && el.scrollTo) el.scrollTo({ top: 0, behavior: 'smooth' });
          else el.scrollTop = 0;
        });
      });
    }
    refresh();
  }

  /* -------------------------------------------------------------------
     10. 移动端抽屉
     ------------------------------------------------------------------- */
  function initMobileDrawer() {
    var hamburger = document.querySelector('.hamburger-btn');
    var nav = document.querySelector('.sidebar nav');
    var overlay = document.querySelector('.sidebar-overlay');
    if (!hamburger || !nav || !overlay) return;

    var closeBtn = nav.querySelector('.close-drawer');

    function open() { nav.classList.add('open'); overlay.classList.add('show'); }
    function close() { nav.classList.remove('open'); overlay.classList.remove('show'); }

    hamburger.addEventListener('click', open);
    if (closeBtn) closeBtn.addEventListener('click', close);
    overlay.addEventListener('click', close);

    nav.addEventListener('click', function(e) {
      var link = e.target.closest('a');
      if (!link || !link.href || link.getAttribute('href') === '#') return;
      e.preventDefault();
      close();
      setTimeout(function() { global.location.href = link.getAttribute('href'); }, 250);
    });
  }

  /* -------------------------------------------------------------------
     11. 灯箱 (相册浏览 + 日志正文插图点击放大)
     ------------------------------------------------------------------- */
  function initLightbox() {
    var lightbox = document.getElementById('lightbox');
    if (!lightbox) return;

    var currentIndex = 0;
    var items = [];
    var stageView = lightbox.querySelector('.lightbox-stage-view');
    var area = lightbox.querySelector('.lightbox-img-area');
    var lbImg = area ? area.querySelector('img') : null;
    var counterEl = lightbox.querySelector('.lightbox-counter');
    var sourceEl = lightbox.querySelector('.lightbox-source');
    var bodyWrap = lightbox.querySelector('.lightbox-body-wrap');
    var bodyEl = lightbox.querySelector('.lightbox-body');
    var titleEl = lightbox.querySelector('.lightbox-title');
    var submetaEl = lightbox.querySelector('.lightbox-submeta');
    var descEl = lightbox.querySelector('.lightbox-desc');
    var exifEl = lightbox.querySelector('.lightbox-exif');
    var thumbsEl = lightbox.querySelector('.lightbox-thumbs');
    var prevBtn = lightbox.querySelector('.lightbox-nav-prev');
    var nextBtn = lightbox.querySelector('.lightbox-nav-next');
    var dlEl = document.getElementById('lightbox-dl');
    var zoomBtn = document.getElementById('lightbox-zoom');

    function syncScrollFade() {
      if (!bodyWrap || !bodyEl) return;
      var hasMore = bodyEl.scrollHeight > bodyEl.clientHeight + 4
        && (bodyEl.scrollTop + bodyEl.clientHeight < bodyEl.scrollHeight - 6);
      bodyWrap.classList.toggle('has-more-below', hasMore);
    }

    function setZoom(zoomed) {
      if (!area) return;
      area.classList.toggle('is-zoomed', zoomed);
      if (stageView) stageView.classList.toggle('is-zoomed', zoomed);
      if (zoomBtn) {
        zoomBtn.classList.toggle('is-active', zoomed);
        zoomBtn.innerHTML = zoomed ? '<i class="ph ph-magnifying-glass-minus"></i>' : '<i class="ph ph-magnifying-glass-plus"></i>';
      }
      if (zoomed) {
        global.requestAnimationFrame(function () {
          area.scrollLeft = Math.max(0, (area.scrollWidth - area.clientWidth) / 2);
          area.scrollTop = Math.max(0, (area.scrollHeight - area.clientHeight) / 2);
        });
      }
    }

    function toggleZoom() {
      if (!area) return;
      setZoom(!area.classList.contains('is-zoomed'));
    }

    function renderMetaGrid(item, fallbackSize) {
      if (!exifEl) return;
      var exif = item.exif || {};
      var hasExif = !!(exif.camera || exif.lens || exif.aperture || exif.shutter || exif.iso || exif.focal);
      var cells = [];

      if (hasExif) {
        exifEl.classList.remove('is-basic');
        var dev = [exif.camera, exif.lens].filter(Boolean).join(' · ');
        var optic = [exif.focal, exif.aperture].filter(Boolean).join(' · ');
        var expo = [exif.shutter, exif.iso ? 'ISO ' + exif.iso : ''].filter(Boolean).join(' · ');
        var dateVal = item.taken || exif.taken || item.albumDate || item.created || '';
        if (dev) cells.push({ label: '设备', value: dev });
        if (optic) cells.push({ label: '焦段 / 光圈', value: optic });
        if (expo) cells.push({ label: '快门 / ISO', value: expo });
        if (dateVal) cells.push({ label: '拍摄日期', value: dateVal });
      }

      if (!cells.length) {
        exifEl.classList.add('is-basic');
        var res = item.size || fallbackSize || '';
        if (res) cells.push({ label: '分辨率', value: res });
        if (item.source) cells.push({ label: item.kind === 'post' ? '所属文章' : '所属相册', value: item.source });
        var timeVal = item.created || item.albumDate || item.postDate || '';
        if (timeVal) cells.push({ label: item.kind === 'post' ? '发布日期' : '上传时间', value: timeVal });
      }

      if (!cells.length) {
        exifEl.innerHTML = '';
        exifEl.style.display = 'none';
        return;
      }

      var isGridTwo = !exifEl.classList.contains('is-basic');
      var html = cells.map(function (c, idx) {
        var wide = isGridTwo && cells.length % 2 === 1 && idx === cells.length - 1 ? ' is-wide' : '';
        return '<div class="lightbox-exif-item' + wide + '"><span class="lightbox-exif-label">' + escHtml(c.label) + '</span><span class="lightbox-exif-value">' + escHtml(c.value) + '</span></div>';
      }).join('');
      exifEl.innerHTML = html;
      exifEl.style.display = 'grid';
    }

    function renderThumbs() {
      if (!thumbsEl) return;
      if (items.length < 2) {
        thumbsEl.innerHTML = '';
        thumbsEl.style.display = 'none';
        return;
      }
      thumbsEl.innerHTML = items.map(function (it, i) {
        return '<button type="button" class="lightbox-thumb" data-lb-idx="' + i + '" aria-label="查看第 ' + (i + 1) + ' 张"><img src="' + escHtml(it.thumb || it.src) + '" alt="" loading="lazy"></button>';
      }).join('');
      thumbsEl.style.display = 'flex';
      Array.from(thumbsEl.querySelectorAll('.lightbox-thumb')).forEach(function (btn) {
        btn.addEventListener('click', function () {
          var idx = parseInt(btn.getAttribute('data-lb-idx') || '0', 10);
          if (!isNaN(idx) && idx !== currentIndex) {
            currentIndex = idx;
            update(true);
          }
        });
      });
    }

    function syncActiveThumb(smooth) {
      if (!thumbsEl || items.length < 2) return;
      var activeBtn = null;
      Array.from(thumbsEl.querySelectorAll('.lightbox-thumb')).forEach(function (btn, i) {
        var on = i === currentIndex;
        btn.classList.toggle('is-active', on);
        if (on) activeBtn = btn;
      });
      if (activeBtn) {
        var targetLeft = Math.max(0, activeBtn.offsetLeft - (thumbsEl.clientWidth - activeBtn.offsetWidth) / 2);
        if (smooth && thumbsEl.scrollTo) {
          thumbsEl.scrollTo({ left: targetLeft, behavior: 'smooth' });
        } else {
          thumbsEl.scrollLeft = targetLeft;
        }
      }
    }

    function update(smoothThumb) {
      var item = items[currentIndex];
      if (!item) return;

      setZoom(false);
      if (lbImg) lbImg.src = item.src || '';
      if (dlEl) {
        dlEl.href = item.src || '#';
        dlEl.style.display = item.src ? '' : 'none';
      }
      if (counterEl) counterEl.textContent = (currentIndex + 1) + ' / ' + items.length;
      if (sourceEl) {
        sourceEl.textContent = item.source || '';
        sourceEl.style.display = item.source ? '' : 'none';
      }
      if (titleEl) {
        titleEl.textContent = item.title || '';
        titleEl.style.display = item.title ? '' : 'none';
      }
      if (submetaEl) {
        var subParts = [];
        var dt = item.taken || (item.exif && item.exif.taken) || item.albumDate || item.postDate || '';
        if (dt) subParts.push('<span><i class="ph ph-calendar-blank"></i> ' + escHtml(dt) + '</span>');
        if (item.location) subParts.push('<span><i class="ph ph-map-pin"></i> ' + escHtml(item.location) + '</span>');
        if (subParts.length) {
          submetaEl.innerHTML = subParts.join('');
          submetaEl.style.display = 'flex';
        } else {
          submetaEl.innerHTML = '';
          submetaEl.style.display = 'none';
        }
      }
      if (descEl) {
        var desc = (item.desc || '').trim();
        descEl.textContent = desc;
        descEl.style.display = desc !== '' ? '' : 'none';
      }

      if (prevBtn) prevBtn.style.display = items.length > 1 ? '' : 'none';
      if (nextBtn) nextBtn.style.display = items.length > 1 ? '' : 'none';

      var cachedSize = lbImg && lbImg.complete && lbImg.naturalWidth > 0 ? lbImg.naturalWidth + ' × ' + lbImg.naturalHeight : '';
      renderMetaGrid(item, cachedSize);
      syncActiveThumb(!!smoothThumb);

      if (bodyEl) bodyEl.scrollTop = 0;
      global.requestAnimationFrame(syncScrollFade);
    }

    function openWithList(list, idx) {
      items = list;
      currentIndex = idx >= 0 ? idx : 0;
      renderThumbs();
      update(false);
      lightbox.classList.remove('hidden');
      document.body.style.overflow = 'hidden';
      global.requestAnimationFrame(function () {
        syncScrollFade();
        syncActiveThumb(false);
      });
    }

    if (lbImg) {
      lbImg.addEventListener('load', function () {
        var item = items[currentIndex];
        if (item && !item.size && lbImg.naturalWidth > 0) {
          renderMetaGrid(item, lbImg.naturalWidth + ' × ' + lbImg.naturalHeight);
        }
      });
      lbImg.addEventListener('dblclick', toggleZoom);
    }
    if (bodyEl) bodyEl.addEventListener('scroll', syncScrollFade, { passive: true });
    global.addEventListener('resize', syncScrollFade);

    document.addEventListener('keydown', function (e) {
      if (lightbox.classList.contains('hidden')) return;
      if (e.key === 'Escape') { global.closeLightbox(); return; }
      if (e.key === 'ArrowLeft' && items.length > 1) { e.preventDefault(); global.lightboxPrev(); }
      if (e.key === 'ArrowRight' && items.length > 1) { e.preventDefault(); global.lightboxNext(); }
    });

    lightbox.addEventListener('click', function (e) {
      if (e.target === lightbox) global.closeLightbox();
    });

    if (zoomBtn) zoomBtn.addEventListener('click', toggleZoom);
    if (area) {
      area.addEventListener('wheel', function (e) {
        if (lightbox.classList.contains('hidden')) return;
        if (e.deltaY < 0 && !area.classList.contains('is-zoomed')) {
          e.preventDefault();
          setZoom(true);
        } else if (e.deltaY > 0 && area.classList.contains('is-zoomed')) {
          if (e.ctrlKey || area.scrollHeight <= area.clientHeight + 2 || area.scrollTop <= 1) {
            e.preventDefault();
            setZoom(false);
          }
        }
      }, { passive: false });

      var touchStartX = 0, touchStartY = 0;
      area.addEventListener('touchstart', function (e) {
        if (!e.touches || e.touches.length !== 1) { touchStartX = 0; return; }
        touchStartX = e.touches[0].clientX;
        touchStartY = e.touches[0].clientY;
      }, { passive: true });
      area.addEventListener('touchend', function (e) {
        if (!touchStartX || !e.changedTouches || !e.changedTouches.length) return;
        if (area.classList.contains('is-zoomed') || items.length <= 1) { touchStartX = 0; return; }
        var dx = e.changedTouches[0].clientX - touchStartX;
        var dy = e.changedTouches[0].clientY - touchStartY;
        touchStartX = 0;
        if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.25) {
          if (dx < 0) global.lightboxNext();
          else global.lightboxPrev();
        }
      }, { passive: true });
    }

    global.openLightbox = function (photoEl) {
      var allPhotos = Array.from(document.querySelectorAll('.single-photo'));
      var list = allPhotos.map(function (el) {
        var im = el.querySelector('img');
        var thumbSrc = im ? (im.getAttribute('src') || im.src) : '';
        return {
          kind: 'album',
          src: el.getAttribute('data-full') || thumbSrc,
          thumb: thumbSrc,
          source: el.getAttribute('data-album') || '',
          title: el.getAttribute('data-title') || '',
          desc: el.getAttribute('data-desc') || '',
          location: el.getAttribute('data-location') || '',
          albumDate: el.getAttribute('data-album-date') || '',
          taken: el.getAttribute('data-taken') || '',
          created: el.getAttribute('data-created') || '',
          size: el.getAttribute('data-size') || '',
          exif: {
            camera: el.getAttribute('data-camera') || '',
            lens: el.getAttribute('data-lens') || '',
            aperture: el.getAttribute('data-aperture') || '',
            shutter: el.getAttribute('data-shutter') || '',
            iso: el.getAttribute('data-iso') || '',
            focal: el.getAttribute('data-focal') || ''
          }
        };
      });
      openWithList(list, allPhotos.indexOf(photoEl));
    };

    global.closeLightbox = function () {
      lightbox.classList.add('hidden');
      document.body.style.overflow = '';
    };

    global.lightboxPrev = function () {
      if (items.length <= 1) return;
      currentIndex = (currentIndex - 1 + items.length) % items.length;
      update(true);
    };

    global.lightboxNext = function () {
      if (items.length <= 1) return;
      currentIndex = (currentIndex + 1) % items.length;
      update(true);
    };
  }

  /* -------------------------------------------------------------------
     11a. 图片加载宣纸占位 & 日志正文插图纯图灯箱
     ------------------------------------------------------------------- */
  function bindImageStage(stage, img, instant) {
    if (!stage || !img || img.dataset.syStageBound === '1') return;
    img.dataset.syStageBound = '1';
    var markLoaded = function (isInstant) {
      stage.classList.remove('is-loading', 'is-error');
      if (isInstant) stage.classList.add('is-instant');
      stage.classList.add('is-loaded');
    };
    var markError = function () {
      stage.classList.remove('is-loading', 'is-loaded', 'is-instant');
      stage.classList.add('is-error');
    };
    if (img.complete) {
      if (img.naturalWidth > 0) {
        markLoaded(!!instant);
      } else {
        markError();
      }
      return;
    }
    stage.classList.add('sy-img-stage', 'is-loading');
    img.addEventListener('load', function () { markLoaded(false); }, { once: true });
    img.addEventListener('error', markError, { once: true });
  }

  function initImagePlaceholders() {
    document.querySelectorAll('.sy-img-stage img').forEach(function (img) {
      bindImageStage(img.closest('.sy-img-stage'), img, true);
    });
    document.querySelectorAll('main .article-body:not(#editor-preview) img').forEach(function (img) {
      if (img.closest('.sy-img-stage') || !img.parentNode) return;
      var wrap = document.createElement('span');
      wrap.className = 'sy-img-stage sy-article-img-wrap';
      img.parentNode.insertBefore(wrap, img);
      wrap.appendChild(img);
      bindImageStage(wrap, img, true);
    });
  }

  function initPostLightbox() {
    var articleImgs = Array.from(document.querySelectorAll('main .article-body:not(#editor-preview) img')).filter(function (im) {
      return !im.closest('a');
    });
    if (!articleImgs.length) return;

    var plb = document.getElementById('post-lightbox');
    if (!plb) {
      plb = document.createElement('div');
      plb.id = 'post-lightbox';
      plb.className = 'post-lightbox hidden';
      plb.setAttribute('role', 'dialog');
      plb.setAttribute('aria-modal', 'true');
      plb.setAttribute('aria-hidden', 'true');
      plb.setAttribute('aria-label', '插图预览');
      plb.innerHTML =
        '<button type="button" class="post-lightbox-close" onclick="closePostLightbox()" aria-label="关闭大图"><i class="ph ph-x"></i></button>' +
        '<button type="button" class="post-lightbox-nav post-lightbox-prev" onclick="postLightboxPrev(event)" aria-label="上一张"><i class="ph ph-caret-left"></i></button>' +
        '<div class="post-lightbox-frame"><img src="" alt="" class="post-lightbox-img"></div>' +
        '<button type="button" class="post-lightbox-nav post-lightbox-next" onclick="postLightboxNext(event)" aria-label="下一张"><i class="ph ph-caret-right"></i></button>';
      document.body.appendChild(plb);
    }

    var imgEl = plb.querySelector('.post-lightbox-img');
    var frameEl = plb.querySelector('.post-lightbox-frame');
    var items = [];
    var currentIndex = 0;

    function syncPostImg() {
      var item = items[currentIndex];
      if (!item || !imgEl) return;
      imgEl.src = item.src;
      imgEl.alt = item.alt || '';
      plb.classList.toggle('is-single', items.length <= 1);
    }

    function openPostLightbox(idx) {
      items = articleImgs.map(function (el) {
        return {
          src: el.getAttribute('data-full') || el.currentSrc || el.src,
          alt: (el.getAttribute('alt') || '').trim()
        };
      });
      currentIndex = idx >= 0 ? idx : 0;
      syncPostImg();
      plb.classList.remove('hidden');
      plb.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
    }

    global.closePostLightbox = function () {
      if (plb.classList.contains('hidden')) return;
      plb.classList.add('hidden');
      plb.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    };

    global.postLightboxPrev = function (e) {
      if (e) e.stopPropagation();
      if (items.length <= 1) return;
      currentIndex = (currentIndex - 1 + items.length) % items.length;
      syncPostImg();
    };

    global.postLightboxNext = function (e) {
      if (e) e.stopPropagation();
      if (items.length <= 1) return;
      currentIndex = (currentIndex + 1) % items.length;
      syncPostImg();
    };

    articleImgs.forEach(function (im, idx) {
      im.addEventListener('click', function () {
        openPostLightbox(idx);
      });
    });

    plb.addEventListener('click', function (e) {
      if (e.target === plb || e.target === frameEl || e.target === imgEl) {
        global.closePostLightbox();
      }
    });

    document.addEventListener('keydown', function (e) {
      if (plb.classList.contains('hidden')) return;
      if (e.key === 'Escape') { global.closePostLightbox(); return; }
      if (e.key === 'ArrowLeft' && items.length > 1) { e.preventDefault(); global.postLightboxPrev(); }
      if (e.key === 'ArrowRight' && items.length > 1) { e.preventDefault(); global.postLightboxNext(); }
    });

    var touchStartX = 0, touchStartY = 0;
    plb.addEventListener('touchstart', function (e) {
      if (!e.touches || e.touches.length !== 1) { touchStartX = 0; return; }
      touchStartX = e.touches[0].clientX;
      touchStartY = e.touches[0].clientY;
    }, { passive: true });
    plb.addEventListener('touchend', function (e) {
      if (!touchStartX || !e.changedTouches || !e.changedTouches.length || items.length <= 1) return;
      var dx = e.changedTouches[0].clientX - touchStartX;
      var dy = e.changedTouches[0].clientY - touchStartY;
      touchStartX = 0;
      if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.25) {
        if (dx < 0) global.postLightboxNext();
        else global.postLightboxPrev();
      }
    }, { passive: true });
  }

  /* -------------------------------------------------------------------
     11b. 文章详情工具：代码块一键复制 & 长文目录滚动高亮
     ------------------------------------------------------------------- */
  function copyPlainText(text, done) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { fallbackCopy(text, done); });
      return;
    }
    fallbackCopy(text, done);
  }
  function fallbackCopy(text, done) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.cssText = 'position:fixed;top:-9999px;left:-9999px';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); if (done) done(); } catch (e) {}
    document.body.removeChild(ta);
  }

  function initArticleTools() {
    var article = document.querySelector('main .article-body:not(#editor-preview)');
    if (article) {
      article.querySelectorAll('pre').forEach(function (pre) {
        if (pre.parentElement && pre.parentElement.classList.contains('code-block-wrap')) return;
        var wrap = document.createElement('div');
        wrap.className = 'code-block-wrap';
        pre.parentNode.insertBefore(wrap, pre);
        wrap.appendChild(pre);
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'code-copy-btn';
        btn.innerHTML = '<i class="ph ph-copy"></i> 复制';
        btn.addEventListener('click', function () {
          var codeEl = pre.querySelector('code');
          var text = (codeEl ? codeEl.textContent : pre.textContent) || '';
          copyPlainText(text, function () {
            btn.innerHTML = '<i class="ph ph-check"></i> 已复制';
            btn.classList.add('copied');
            showToast('代码已复制');
            setTimeout(function () {
              btn.innerHTML = '<i class="ph ph-copy"></i> 复制';
              btn.classList.remove('copied');
            }, 1800);
          });
        });
        wrap.appendChild(btn);
      });

      article.querySelectorAll('table').forEach(function (table) {
        if (table.parentElement && table.parentElement.classList.contains('table-scroll-wrap')) return;
        var wrap = document.createElement('div');
        wrap.className = 'table-scroll-wrap';
        table.parentNode.insertBefore(wrap, table);
        wrap.appendChild(table);
      });
    }

    var toc = document.getElementById('article-toc');
    if (toc) {
      var toggle = document.getElementById('article-toc-toggle');
      if (global.innerWidth < 1080) {
        toc.classList.add('is-collapsed');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
      }
      if (toggle) {
        toggle.addEventListener('click', function () {
          var collapsed = toc.classList.toggle('is-collapsed');
          toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        });
      }
      var links = Array.from(toc.querySelectorAll('a[data-toc-id]'));
      var targets = links.map(function (a) { return document.getElementById(a.getAttribute('data-toc-id')); }).filter(Boolean);
      links.forEach(function (a) {
        a.addEventListener('click', function (e) {
          var id = a.getAttribute('data-toc-id');
          var el = id ? document.getElementById(id) : null;
          if (!el) return;
          e.preventDefault();
          el.scrollIntoView({ behavior: 'smooth', block: 'start' });
          if (global.innerWidth < 1080) {
            toc.classList.add('is-collapsed');
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
          }
        });
      });
      function syncActiveToc() {
        var activeId = targets[0] ? targets[0].id : '';
        for (var i = 0; i < targets.length; i++) {
          if (targets[i].getBoundingClientRect().top <= 140) activeId = targets[i].id;
        }
        links.forEach(function (a) {
          a.classList.toggle('active', a.getAttribute('data-toc-id') === activeId);
        });
      }
      if (targets.length) {
        global.addEventListener('scroll', syncActiveToc, { passive: true });
        findScrollContainers().forEach(function (el) { el.addEventListener('scroll', syncActiveToc, { passive: true }); });
        syncActiveToc();
      }
    }
  }

  /* -------------------------------------------------------------------
     12. 番茄钟
     ------------------------------------------------------------------- */
  function initPomodoro() {
    var overlay = document.getElementById('pomodoro-overlay');
    if (!overlay) return;
    var timerEl = overlay.querySelector('.pomodoro-timer');
    var phaseEl = overlay.querySelector('.pomodoro-phase');
    var btns = overlay.querySelectorAll('.pomodoro-btn');
    var startBtn = btns[0], resetBtn = btns[1];
    var exitBtn = overlay.querySelector('.pomodoro-exit');
    var WORK = 25 * 60, SHORT = 5 * 60, LONG = 15 * 60;
    var interval = null, seconds = WORK, phase = 'work', round = 1, endAt = 0;
    var baseTitle = document.title;

    function fmt(sec) { return String(Math.floor(sec / 60)).padStart(2, '0') + ':' + String(sec % 60).padStart(2, '0'); }
    function show() {
      if (timerEl) timerEl.textContent = fmt(seconds);
      if (phaseEl) phaseEl.textContent = (phase === 'work' ? '专注' : phase === 'short' ? '小憩' : '长休') + ' · 第 ' + round + ' 轮';
      if (startBtn) startBtn.textContent = interval ? '暂停' : '开始';
      document.title = interval ? fmt(seconds) + ' ' + (phase === 'work' ? '专注中' : '休息中') : baseTitle;
    }
    function chime() {
      try {
        var ctx = new (global.AudioContext || global.webkitAudioContext)();
        [0, 0.35, 0.7].forEach(function (t) {
          var o = ctx.createOscillator(), g = ctx.createGain();
          o.frequency.value = 660; o.connect(g); g.connect(ctx.destination);
          g.gain.setValueAtTime(0.25, ctx.currentTime + t); g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + t + 0.3);
          o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.3);
        });
      } catch (e) {}
    }
    function next() {
      chime();
      if (phase === 'work') { phase = round % 4 === 0 ? 'long' : 'short'; seconds = phase === 'long' ? LONG : SHORT; showToast('专注完成，休息一下'); }
      else { phase = 'work'; round++; seconds = WORK; showToast('休息结束，开始新一轮专注'); }
      endAt = Date.now() + seconds * 1000;
    }
    /* 按结束时间计算剩余秒数，切到别的标签页也不会走慢 */
    function tick() {
      seconds = Math.max(0, Math.round((endAt - Date.now()) / 1000));
      if (seconds === 0) next();
      show();
    }
    global.startPomodoro = function () {
      if (interval) { clearInterval(interval); interval = null; show(); return; }
      endAt = Date.now() + seconds * 1000;
      interval = setInterval(tick, 500);
      show();
    };
    global.resetPomodoro = function () {
      clearInterval(interval); interval = null; phase = 'work'; round = 1; seconds = WORK; show();
    };
    show();
    if (startBtn) startBtn.addEventListener('click', global.startPomodoro);
    if (resetBtn) resetBtn.addEventListener('click', global.resetPomodoro);
    if (exitBtn) exitBtn.addEventListener('click', function () {
      if (!interval) { overlay.classList.add('hidden'); global.resetPomodoro(); return; }
      global.syConfirm({ title: '退出专注', msg: '正在计时，确定退出专注模式吗？', okText: '确定退出', danger: true }).then(function (yes) {
        if (yes) { overlay.classList.add('hidden'); global.resetPomodoro(); }
      });
    });
  }

  /* 13. 文件预览：已移到网盘详情页自己的「阅览室」脚本中 */

  /* -------------------------------------------------------------------
     14. 四象限待办
     ------------------------------------------------------------------- */
  global.switchMobileQuadrant = function(q, el) {
    document.querySelectorAll('.mq-tab').forEach(function(t) { t.classList.remove('active'); });
    el.classList.add('active');
    document.querySelectorAll('.quadrant-cell').forEach(function(c) {
      c.classList.toggle('active-mobile', c.classList.contains('q' + q));
    });
  };

  global.updateQuadrantCounts = function() {
    document.querySelectorAll('.quadrant-cell').forEach(function(cell) {
      var total = cell.querySelectorAll('.todo-item').length;
      var done = cell.querySelectorAll('.todo-item.done').length;
      var countEl = cell.querySelector('.q-count');
      var barEl = cell.querySelector('.q-bar-fill');
      if (countEl) countEl.textContent = done + '/' + total;
      if (barEl) barEl.style.width = total > 0 ? (done / total * 100) + '%' : '0%';
    });
  };

  /* 15 & 16. 农历日期已由服务器直接输出（core/Lunar.php） */

  /* -------------------------------------------------------------------
     16a. 统一宣纸确认框 syConfirm & 输入框 syPrompt + ESC / 空白关闭
     ------------------------------------------------------------------- */
  var dlgOverlay = null, dlgResolve = null;
  function ensureDialog() {
    if (dlgOverlay) return dlgOverlay;
    dlgOverlay = document.createElement('div');
    dlgOverlay.id = 'sy-dialog-overlay';
    dlgOverlay.className = 'sy-dialog-overlay';
    dlgOverlay.innerHTML = ''
      + '<div class="sy-dialog-box modal-paper-bg" role="dialog" aria-modal="true">'
      + '  <div class="sy-dialog-head"><h3 class="sy-dialog-title"></h3><button type="button" class="sy-dialog-close" aria-label="关闭"><i class="ph ph-x"></i></button></div>'
      + '  <p class="sy-dialog-msg"></p>'
      + '  <input type="text" class="form-input sy-dialog-input hidden">'
      + '  <label class="sy-dialog-check hidden"><input type="checkbox" class="sy-dialog-checkbox"><span></span></label>'
      + '  <div class="sy-dialog-actions">'
      + '    <button type="button" class="btn btn-outline sy-dialog-cancel">取消</button>'
      + '    <button type="button" class="btn btn-primary sy-dialog-ok">确定</button>'
      + '  </div>'
      + '</div>';
    document.body.appendChild(dlgOverlay);
    var cancelFn = function () { finishDialog(null, true); };
    dlgOverlay.querySelector('.sy-dialog-close').addEventListener('click', cancelFn);
    dlgOverlay.querySelector('.sy-dialog-cancel').addEventListener('click', cancelFn);
    dlgOverlay.addEventListener('click', function (e) { if (e.target === dlgOverlay) cancelFn(); });
    return dlgOverlay;
  }
  function finishDialog(val, cancelled) {
    if (!dlgOverlay) return;
    dlgOverlay.classList.remove('is-open');
    if (dlgResolve) {
      var r = dlgResolve;
      dlgResolve = null;
      r(cancelled ? null : val);
    }
  }
  function syConfirm(opts) {
    var o = typeof opts === 'string' ? { msg: opts } : (opts || {});
    var el = ensureDialog();
    el.querySelector('.sy-dialog-title').textContent = o.title || '请确认';
    el.querySelector('.sy-dialog-msg').textContent = o.msg || '';
    var input = el.querySelector('.sy-dialog-input');
    input.classList.add('hidden');
    var checkWrap = el.querySelector('.sy-dialog-check');
    var checkBox = el.querySelector('.sy-dialog-checkbox');
    if (checkWrap && checkBox) {
      checkBox.checked = false;
      if (o.checkboxLabel) {
        checkWrap.querySelector('span').textContent = o.checkboxLabel;
        checkWrap.classList.remove('hidden');
      } else {
        checkWrap.classList.add('hidden');
      }
    }
    var cancelBtn = el.querySelector('.sy-dialog-cancel');
    cancelBtn.textContent = o.cancelText || '取消';
    var okBtn = el.querySelector('.sy-dialog-ok');
    okBtn.textContent = o.okText || '确定';
    okBtn.className = 'btn ' + (o.danger ? 'btn-danger' : 'btn-primary') + ' sy-dialog-ok';
    okBtn.onclick = function () {
      finishDialog(o.checkboxLabel ? { confirmed: true, checked: !!(checkBox && checkBox.checked) } : true, false);
    };
    cancelBtn.onclick = function () { finishDialog(o.checkboxLabel ? { confirmed: false, checked: false } : false, false); };
    el.querySelector('.sy-dialog-close').onclick = function () { finishDialog(o.checkboxLabel ? { confirmed: false, checked: false } : false, false); };
    el.onclick = function (e) { if (e.target === el) finishDialog(o.checkboxLabel ? { confirmed: false, checked: false } : false, false); };
    el.classList.add('is-open');
    setTimeout(function () { (o.danger ? cancelBtn : okBtn).focus(); }, 20);
    return new Promise(function (resolve) { dlgResolve = resolve; });
  }
  function syPrompt(opts) {
    var o = typeof opts === 'string' ? { msg: opts } : (opts || {});
    var el = ensureDialog();
    el.querySelector('.sy-dialog-title').textContent = o.title || '请输入';
    el.querySelector('.sy-dialog-msg').textContent = o.msg || '';
    var input = el.querySelector('.sy-dialog-input');
    input.classList.remove('hidden');
    var checkWrap = el.querySelector('.sy-dialog-check');
    if (checkWrap) checkWrap.classList.add('hidden');
    input.value = o.value || '';
    input.placeholder = o.placeholder || '';
    var cancelBtn = el.querySelector('.sy-dialog-cancel');
    cancelBtn.textContent = o.cancelText || '取消';
    var okBtn = el.querySelector('.sy-dialog-ok');
    okBtn.textContent = o.okText || '确定';
    okBtn.className = 'btn ' + (o.danger ? 'btn-danger' : 'btn-primary') + ' sy-dialog-ok';
    var trySubmit = function () {
      var val = input.value.trim();
      if (o.matchExact && val !== o.matchExact) {
        showToast('请输入「' + o.matchExact + '」后再确认');
        input.focus();
        return;
      }
      finishDialog(val, false);
    };
    okBtn.onclick = trySubmit;
    cancelBtn.onclick = function () { finishDialog(null, true); };
    el.querySelector('.sy-dialog-close').onclick = function () { finishDialog(null, true); };
    el.onclick = function (e) { if (e.target === el) finishDialog(null, true); };
    input.onkeydown = function (e) { if (e.key === 'Enter') { e.preventDefault(); trySubmit(); } };
    el.classList.add('is-open');
    setTimeout(function () { input.focus(); input.select(); }, 30);
    return new Promise(function (resolve) { dlgResolve = resolve; });
  }

  function initModalInteractions() {
    var protectedIds = ['album-modal', 'instance-modal', 'site-modal'];
    protectedIds.forEach(function (id) {
      var m = document.getElementById(id);
      if (!m) return;
      ['input', 'change'].forEach(function (ev) {
        m.addEventListener(ev, function () { m.dataset.dirty = '1'; });
      });
      var obs = new MutationObserver(function () {
        if (!m.classList.contains('active')) delete m.dataset.dirty;
      });
      obs.observe(m, { attributes: true, attributeFilter: ['class'] });
    });

    document.addEventListener('click', function (e) {
      var ov = e.target;
      if (!ov || !ov.classList || !ov.classList.contains('modal-overlay')) return;
      if (ov.id === 'password-modal' || ov.id === 'encrypt-password-modal') {
        ov.classList.add('hidden');
        return;
      }
      if (!ov.classList.contains('active')) return;
      if (ov.id === 'insert-image-modal' || ov.id === 'insert-link-modal') return;
      if (ov.querySelector('.upload-uploading, .upload-processing')) { showToast('上传正在进行，若需关闭请点取消/关闭按钮'); return; }
      if (protectedIds.indexOf(ov.id) > -1 && ov.dataset.dirty === '1') {
        showToast('表单已编辑过内容，请点击右上角 × 或「取消」关闭');
        return;
      }
      if (ov.id === 'upload-modal' && global.closeUploadModal) { global.closeUploadModal(); return; }
      ov.classList.remove('active');
    });

    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      var openSel = document.querySelector('.sy-select.is-open');
      if (openSel) {
        closeAllSelects();
        var trig = openSel.querySelector('.sy-select-trigger');
        if (trig) trig.focus();
        return;
      }
      if (dlgOverlay && dlgOverlay.classList.contains('is-open')) {
        dlgOverlay.querySelector('.sy-dialog-cancel').click();
        return;
      }
      if (hostMenuEl && !hostMenuEl.classList.contains('hidden')) {
        closeHostMenu();
        return;
      }
      var previewModal = document.getElementById('preview-modal');
      if (previewModal && !previewModal.classList.contains('hidden') && global.closePreview) {
        global.closePreview();
        return;
      }
      var pwdModal = document.getElementById('password-modal');
      if (pwdModal && !pwdModal.classList.contains('hidden')) { pwdModal.classList.add('hidden'); return; }
      var encModal = document.getElementById('encrypt-password-modal');
      if (encModal && !encModal.classList.contains('hidden')) { encModal.classList.add('hidden'); return; }

      var actives = Array.from(document.querySelectorAll('.modal-overlay.active')).filter(function (m) {
        return m.id !== 'insert-image-modal' && m.id !== 'insert-link-modal';
      });
      if (!actives.length) return;
      var top = actives[actives.length - 1];
      if (top.id === 'upload-modal' && global.closeUploadModal) { global.closeUploadModal(); return; }
      top.classList.remove('active');
    });
  }

  /* -------------------------------------------------------------------
     17. 初始化
     ------------------------------------------------------------------- */
  function init() {
    restoreAdmin();
    initScrollChrome();
    initMobileDrawer();
    initLightbox();
    initImagePlaceholders();
    initPostLightbox();
    initArticleTools();
    initPasswordModal();
    initEncryptModal();
    initAlbumUnlockModal();
    initPomodoro();
    initModalInteractions();
    initAdminSelects();
    initBatchCounters();
    initWhisperEmailSync();

    global.logoutAdmin = function () {
      syConfirm({ title: '收起私印', msg: '确定要退出管理员登录吗？', okText: '确定退出', danger: true }).then(function (yes) {
        if (!yes) return;
        apiPost(SY.urls.logout, {}).then(function (res) {
          showToast(res.msg || '已退出');
          if (res.ok) setTimeout(function () { global.location.href = SY.urls.home; }, 400);
        });
      });
    };
  }

  function closeAllSelects(except) {
    document.querySelectorAll('.sy-select.is-open').forEach(function (box) {
      if (except && box === except) return;
      box.classList.remove('is-open', 'is-right', 'is-up');
      var t = box.querySelector('.sy-select-trigger');
      if (t) t.setAttribute('aria-expanded', 'false');
    });
  }

  function syncSelectBox(box) {
    var sel = box.querySelector('select.admin-filter-select');
    if (!sel) return;
    var labelEl = box.querySelector('.sy-select-label');
    var trigger = box.querySelector('.sy-select-trigger');
    var opts = box.querySelectorAll('.sy-select-opt');
    var curOpt = sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
    var text = curOpt ? curOpt.textContent : '';
    if (labelEl) labelEl.textContent = text;
    if (trigger) trigger.title = text.trim();
    var val = sel.value;
    opts.forEach(function (b) {
      var active = b.getAttribute('data-value') === val;
      b.classList.toggle('is-selected', active);
      b.setAttribute('aria-selected', active ? 'true' : 'false');
    });
  }

  function sySyncSelects() {
    document.querySelectorAll('.sy-select').forEach(syncSelectBox);
  }

  function initAdminSelects() {
    var selects = document.querySelectorAll('select.admin-filter-select');
    if (!selects.length) return;
    var valueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');

    selects.forEach(function (sel) {
      if (sel.dataset.syEnhanced === '1') return;
      sel.dataset.syEnhanced = '1';

      var wrap = document.createElement('div');
      var sizeCls = '';
      if (sel.classList.contains('sy-select-sm')) sizeCls = ' sy-select-sm';
      else if (sel.classList.contains('sy-select-lg') || sel.classList.contains('sy-select-wide') || sel.className.indexOf('min-w-[180px]') > -1) sizeCls = ' sy-select-lg';
      else sizeCls = ' sy-select-md';
      wrap.className = 'sy-select' + sizeCls;
      sel.parentNode.insertBefore(wrap, sel);
      wrap.appendChild(sel);

      sel.classList.add('sy-select-native');
      sel.tabIndex = -1;
      sel.setAttribute('aria-hidden', 'true');

      var trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'sy-select-trigger';
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');
      trigger.innerHTML = '<span class="sy-select-label"></span><i class="ph ph-caret-down sy-select-caret" aria-hidden="true"></i>';

      var menu = document.createElement('div');
      menu.className = 'sy-select-menu';
      menu.setAttribute('role', 'listbox');

      function setNativeValue(v) {
        if (valueDesc && valueDesc.set) valueDesc.set.call(sel, v);
        else sel.value = v;
      }

      function rebuildOptions() {
        menu.innerHTML = '';
        Array.prototype.forEach.call(sel.options, function (opt) {
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'sy-select-opt';
          btn.setAttribute('role', 'option');
          btn.setAttribute('data-value', opt.value);
          if (opt.disabled) btn.disabled = true;
          btn.innerHTML = '<span class="sy-select-opt-text"></span><i class="ph ph-check sy-select-check" aria-hidden="true"></i>';
          btn.querySelector('.sy-select-opt-text').textContent = opt.textContent;
          btn.addEventListener('click', function () {
            if (opt.disabled) return;
            var changed = sel.value !== opt.value;
            closeAllSelects();
            if (changed) {
              setNativeValue(opt.value);
              syncSelectBox(wrap);
              sel.dispatchEvent(new Event('change', { bubbles: true }));
            }
          });
          menu.appendChild(btn);
        });
        syncSelectBox(wrap);
      }

      function openMenu(focusSelected) {
        closeAllSelects(wrap);
        wrap.classList.remove('is-right', 'is-up');
        wrap.classList.add('is-open');
        trigger.setAttribute('aria-expanded', 'true');
        var rect = menu.getBoundingClientRect();
        var trigRect = trigger.getBoundingClientRect();
        if (rect.right > global.innerWidth - 12) wrap.classList.add('is-right');
        if (trigRect.bottom + menu.offsetHeight + 12 > global.innerHeight && trigRect.top > menu.offsetHeight + 12) {
          wrap.classList.add('is-up');
        }
        if (focusSelected) {
          var target = menu.querySelector('.sy-select-opt.is-selected') || menu.querySelector('.sy-select-opt:not(:disabled)');
          if (target) target.focus();
        }
      }

      trigger.addEventListener('click', function () {
        if (wrap.classList.contains('is-open')) closeAllSelects();
        else openMenu(false);
      });

      trigger.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          if (wrap.classList.contains('is-open')) closeAllSelects();
          else openMenu(true);
        }
      });

      menu.addEventListener('keydown', function (e) {
        var opts = Array.prototype.slice.call(menu.querySelectorAll('.sy-select-opt:not(:disabled)'));
        if (!opts.length) return;
        var idx = opts.indexOf(document.activeElement);
        if (e.key === 'ArrowDown') {
          e.preventDefault();
          opts[(idx + 1) % opts.length].focus();
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          opts[(idx - 1 + opts.length) % opts.length].focus();
        } else if (e.key === 'Home') {
          e.preventDefault();
          opts[0].focus();
        } else if (e.key === 'End') {
          e.preventDefault();
          opts[opts.length - 1].focus();
        } else if (e.key === 'Tab') {
          closeAllSelects();
        }
      });

      if (valueDesc && valueDesc.configurable) {
        Object.defineProperty(sel, 'value', {
          configurable: true,
          get: function () { return valueDesc.get.call(sel); },
          set: function (v) {
            valueDesc.set.call(sel, v);
            syncSelectBox(wrap);
          }
        });
      }
      sel.addEventListener('change', function () { syncSelectBox(wrap); });
      if (sel.form) {
        sel.form.addEventListener('reset', function () { setTimeout(function () { syncSelectBox(wrap); }, 0); });
      }

      wrap.appendChild(trigger);
      wrap.appendChild(menu);
      rebuildOptions();
    });

    document.addEventListener('click', function (e) {
      if (!e.target.closest('.sy-select')) closeAllSelects();
    });
  }

  function syUpdateBatchCounts() {
    document.querySelectorAll('.batch-bar').forEach(function (bar) {
      var scope = bar.closest('.tab-panel') || bar.parentElement;
      if (!scope) return;
      var boxes = Array.prototype.filter.call(
        scope.querySelectorAll('tbody input[type="checkbox"], .photo-checkbox, .cover-checkbox, .msg-checkbox'),
        function (cb) { return !cb.closest('.batch-bar') && cb.offsetParent !== null; }
      );
      var checkedCount = boxes.filter(function (cb) { return cb.checked; }).length;
      var sel = bar.querySelector('.batch-selected');
      if (!sel) {
        sel = document.createElement('span');
        sel.className = 'batch-selected';
        var cnt = bar.querySelector('.batch-count, #album-count-text');
        if (cnt && cnt.parentNode) cnt.parentNode.insertBefore(sel, cnt.nextSibling);
        else bar.appendChild(sel);
      }
      sel.textContent = checkedCount > 0 ? ('· 已选 ' + checkedCount + ' 项') : '';
      var master = bar.querySelector('input[type="checkbox"]');
      if (master) master.checked = boxes.length > 0 && checkedCount === boxes.length;
    });
  }

  function initBatchCounters() {
    document.addEventListener('change', function (e) {
      var cb = e.target;
      if (!cb || cb.type !== 'checkbox') return;
      if (cb.closest('.batch-bar') || cb.closest('.admin-table') || cb.classList.contains('photo-checkbox') || cb.classList.contains('cover-checkbox') || cb.classList.contains('msg-checkbox')) {
        setTimeout(syUpdateBatchCounts, 0);
      }
    });
    syUpdateBatchCounts();
  }

  function escHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function syReload(res, delay, onOk) {
    showToast((res && res.msg) || '操作完成');
    if (res && res.ok) {
      setTimeout(function () {
        if (typeof onOk === 'function') onOk();
        else global.location.reload();
      }, delay || 600);
    }
  }

  /* 公共函数立即挂到全局：页面脚本紧跟在 core.js 后执行，不能等到 DOMContentLoaded */
  global.showToast = showToast;
  global.apiPost = apiPost;
  global.switchTab = switchTab;
  global.toggleSelectAll = toggleSelectAll;
  global.syUpdateBatchCounts = syUpdateBatchCounts;
  global.sySyncSelects = sySyncSelects;
  global.syConfirm = syConfirm;
  global.syPrompt = syPrompt;
  global.escHtml = escHtml;
  global.syReload = syReload;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})(window);


/* 统一的手机端侧栏抽屉（原先每个页面各写一份，现合并到这里） */
function toggleMobileMenu() {
  var sidebar = document.getElementById('sidebar');
  var backdrop = document.getElementById('mobile-backdrop');
  if (!sidebar || !backdrop) return;
  if (sidebar.classList.contains('-translate-x-full')) {
    backdrop.classList.remove('hidden');
    setTimeout(function () { backdrop.classList.remove('opacity-0'); }, 10);
    sidebar.classList.remove('-translate-x-full');
  } else {
    backdrop.classList.add('opacity-0');
    sidebar.classList.add('-translate-x-full');
    setTimeout(function () { backdrop.classList.add('hidden'); }, 300);
  }
}

/* ---------- 评论 / 留言（日志、相册、网盘、留言板共用）---------- */
function formData(form, opts) {
  var d = {};
  Array.prototype.forEach.call(form.elements, function (el) {
    if (!el.name || el.disabled) return;
    if (el.type === 'checkbox') {
      if (el.checked) d[el.name] = el.value || '1';
      else if (opts && opts.includeUnchecked) d[el.name] = '0';
      return;
    }
    d[el.name] = el.value;
  });
  return d;
}
function syncWhisperEmailState(form) {
  if (!form) return;
  var priv = form.querySelector('input[name="is_private"]');
  var email = form.querySelector('input[name="email"]');
  if (!priv || !email) return;
  email.required = !!priv.checked;
}
function initWhisperEmailSync() {
  document.querySelectorAll('.cmt-form').forEach(function (form) {
    var priv = form.querySelector('input[name="is_private"]');
    if (!priv) return;
    syncWhisperEmailState(form);
    priv.addEventListener('change', function () {
      syncWhisperEmailState(form);
    });
  });
}
function postComment(form, done) {
  if (!window.SY || !SY.urls || !SY.urls.comment) { showToast('预览版无法投递，请安装后使用'); return false; }
  if (form.website && form.website.value) return false;          /* 陷阱字段：机器人才会填写 */
  if (!form.content.value.trim()) { showToast('请写下内容'); return false; }
  if (form.is_private && form.is_private.checked && form.email) {
    var em = form.email.value.trim();
    if (!em || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) {
      showToast('悄悄话请填写有效邮箱，以便博主回复后邮件通知您');
      form.email.focus();
      return false;
    }
  }
  if (form.dataset.busy) return false;
  form.dataset.busy = '1';
  apiPost(SY.urls.comment, formData(form)).then(function (res) {
    delete form.dataset.busy;
    showToast(res.msg || (res.ok ? '已投递' : '投递失败'));
    if (!res.ok) return;
    form.content.value = '';
    if (done) done(res);
    if (res.reload) setTimeout(function () { location.reload(); }, 700);
  });
  return false;
}
function submitComment(form) { return postComment(form); }
function submitReply(form) {
  if (form.tagName !== 'FORM') form = form.closest('form');
  return postComment(form, function () { form.classList.add('hidden'); });
}
function toggleReply(btn) {
  var form = btn.closest('.cmt-body').querySelector('.cmt-reply-form');
  if (form) { form.classList.toggle('hidden'); var t = form.querySelector('textarea'); if (t && !form.classList.contains('hidden')) t.focus(); }
}
