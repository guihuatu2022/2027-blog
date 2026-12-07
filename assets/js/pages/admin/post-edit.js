/* 文章编辑 页面脚本：无感建草稿、粘贴/拖拽上传、桌面分栏实时预览、防丢暂存、状态安全保存 */
(function (global) {
  var U = (global.SY && SY.api) || {};
  var form = document.getElementById('post-form');
  if (!form) return;

  var md = document.getElementById('editor-md');
  var preview = document.getElementById('editor-preview');
  var pane = document.getElementById('editor-pane');
  var workspace = document.getElementById('editor-workspace');
  var dropMask = document.getElementById('editor-drop-mask');
  var idInput = document.getElementById('post-id');
  var titleInput = document.getElementById('post-title');
  var statusEl = document.getElementById('autosave-status');
  var pillEl = document.getElementById('autosave-pill');
  var attachList = document.getElementById('attach-list');
  var attachCountEl = document.getElementById('attach-count');
  var pillAttachEl = document.getElementById('pill-attach-text');
  var wordCountEl = document.getElementById('word-count');

  var currentStatus = form.dataset.status || 'draft';
  var serverTs = parseInt(form.dataset.serverTs || '0', 10) || 0;
  var rawOffset = parseInt(form.dataset.siteOffsetMin, 10);
  var siteOffsetMin = isNaN(rawOffset) ? (-new Date().getTimezoneOffset()) : rawOffset;
  var dirty = false;
  var saving = false;
  var previewMode = 'none'; /* none | split | full */
  var previewTimer = null;
  var previewSeq = 0;
  var autosaveTimer = null;
  var localSaveTimer = null;
  var ensureDraftPromise = null;
  var cachedFiles = [];
  var upCounter = 0;
  var lastPos = null;
  var timeManuallyEdited = false;
  var albumMediaLoaded = false;
  var driveMediaLoaded = false;

  function content() { return md.value; }

  /* ---------- 状态指示与字数统计 ---------- */
  function setPillState(state, text) {
    if (pillEl) {
      pillEl.classList.remove('is-dirty', 'is-saving', 'is-error');
      if (state) pillEl.classList.add('is-' + state);
    }
    if (statusEl && text !== undefined) statusEl.textContent = text;
  }

  function updateWordCount() {
    if (!wordCountEl) return;
    var text = md.value
      .replace(/```[\s\S]*?```/g, ' ')
      .replace(/!\[[^\]]*\]\([^)]*\)/g, '')
      .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
      .replace(/[#>*`~\-_]/g, '');
    var count = text.replace(/\s+/g, '').length;
    wordCountEl.textContent = count + ' 字';
  }

  /* ---------- 属性胶囊同步 & 定时发布提示（按站点配置时区对齐，而非浏览器本地时区） ---------- */
  function isFutureTime() {
    var d = document.getElementById('post-date');
    var t = document.getElementById('post-time');
    if (!d || !d.value) return false;
    var dp = d.value.split('-');
    var tp = ((t && t.value) || '00:00').split(':');
    if (dp.length !== 3 || tp.length < 2) return false;
    var y = parseInt(dp[0], 10), m = parseInt(dp[1], 10), day = parseInt(dp[2], 10);
    var hh = parseInt(tp[0], 10), mm = parseInt(tp[1], 10);
    if (isNaN(y) || isNaN(m) || isNaN(day) || isNaN(hh) || isNaN(mm)) return false;
    var utcMs = Date.UTC(y, m - 1, day, hh, mm, 0) - siteOffsetMin * 60000;
    return utcMs > Date.now() + 30000;
  }

  function formatScheduleLabel(dStr, tStr) {
    if (!dStr) return '';
    var parts = dStr.split('-');
    if (parts.length !== 3) return dStr + ' ' + (tStr || '');
    return parseInt(parts[1], 10) + '月' + parseInt(parts[2], 10) + '日 ' + (tStr || '00:00');
  }

  global.syncAttrPills = function () {
    var catSel = document.getElementById('post-category');
    var visSel = document.getElementById('permission-select');
    var dateEl = document.getElementById('post-date');
    var timeEl = document.getElementById('post-time');
    var wEl = document.getElementById('post-weather');
    var mEl = document.getElementById('post-mood');

    if (catSel) {
      var catText = catSel.options[catSel.selectedIndex] ? catSel.options[catSel.selectedIndex].text : '未分类';
      document.getElementById('pill-cat-text').textContent = '分类：' + catText;
    }
    if (visSel) {
      var v = visSel.value;
      var vMap = { public: ['ph-globe', '公开'], password: ['ph-lock-key', '加密'], private: ['ph-lock', '私有'] };
      var info = vMap[v] || vMap.public;
      document.getElementById('pill-vis-icon').className = 'ph ' + info[0];
      document.getElementById('pill-vis-text').textContent = info[1];
    }
    var future = isFutureTime();
    var pillTime = document.getElementById('pill-time');
    var dVal = (dateEl && dateEl.value) || '';
    var tVal = (timeEl && timeEl.value) || '00:00';
    var shortDt = formatScheduleLabel(dVal, tVal);
    if (dateEl && timeEl && pillTime) {
      var dtStr = dVal + ' ' + tVal;
      document.getElementById('pill-time-text').textContent = future ? ('定时 ' + dtStr) : dtStr;
      pillTime.classList.toggle('is-scheduled', future);
    }
    var pubLabel = document.getElementById('btn-publish-label');
    if (pubLabel) pubLabel.textContent = future ? ('定时发布（' + shortDt + '）') : '发布文章';
    var updLabel = document.getElementById('btn-update-label');
    if (updLabel) updLabel.textContent = future ? ('更新定时（' + shortDt + '）') : '保存更新';

    var schedHint = document.getElementById('schedule-hint');
    if (schedHint) {
      schedHint.classList.toggle('is-scheduled', future);
      schedHint.innerHTML = future
        ? '<i class="ph ph-clock"></i> 当前为未来时间：发布后将在 <strong>' + escHtml(shortDt) + '</strong> 自动公开。'
        : '<i class="ph ph-info text-[#4a6b65]"></i> 发布时间设为将来，会在那个时间自动公开（定时发布）。天气、心情填 1–2 个字，前台会印在抬头小印章里。';
    }

    var schedBanner = document.getElementById('scheduled-banner');
    var schedBannerText = document.getElementById('scheduled-banner-text');
    if (schedBanner && schedBannerText) {
      schedBanner.classList.toggle('hidden', !future);
      if (future) {
        schedBannerText.innerHTML = currentStatus === 'publish'
          ? '<i class="ph ph-clock"></i> 此文章正在等待定时公开，将于 <strong>' + escHtml(shortDt) + '</strong> 自动面向访客展示。'
          : '<i class="ph ph-clock"></i> 已选定未来时间 <strong>' + escHtml(shortDt) + '</strong>：点击右上角「设为定时发布」后将在该时间自动公开。';
      }
    }

    if (wEl && mEl) {
      var w = wEl.value.trim(), m = mEl.value.trim();
      document.getElementById('pill-mood-text').textContent = (w || m) ? [w, m].filter(Boolean).join(' · ') : '天气 · 心情';
      document.querySelectorAll('.seal-quick-btn').forEach(function (b) {
        var isWeather = b.closest('.form-group').querySelector('#post-weather');
        var cur = isWeather ? w : m;
        b.classList.toggle('active', cur === b.textContent.trim());
      });
    }
    var tagsEl = document.getElementById('post-tags');
    var excEl = document.getElementById('post-excerpt');
    var pillTagsEl = document.getElementById('pill-tags-text');
    if (pillTagsEl) {
      var tv = tagsEl ? tagsEl.value.trim() : '';
      var ev = excEl ? excEl.value.trim() : '';
      pillTagsEl.textContent = tv !== '' ? tv : (ev !== '' ? '已填摘要' : '摘要 · 标签');
    }
  };

  global.toggleAttrPanel = function (focusId) {
    var panel = document.getElementById('attr-panel');
    var btn = document.getElementById('attr-toggle-btn');
    var label = document.getElementById('attr-toggle-label');
    if (!panel) return;
    var willOpen = focusId ? true : panel.classList.contains('hidden');
    if (focusId && !panel.classList.contains('hidden')) {
      var target = document.getElementById(focusId);
      if (target) { target.focus(); return; }
    }
    panel.classList.toggle('hidden', !willOpen);
    if (btn) btn.classList.toggle('active', willOpen);
    if (label) label.textContent = willOpen ? '收起设置' : '展开设置';
    if (willOpen && focusId) {
      var el = document.getElementById(focusId);
      if (el) setTimeout(function () { el.focus(); }, 20);
    }
  };

  global.togglePasswordField = function () {
    var v = document.getElementById('permission-select').value;
    var grp = document.getElementById('password-input-group');
    grp.classList.toggle('hidden', v !== 'password');
    if (v === 'password') {
      var panel = document.getElementById('attr-panel');
      if (panel && panel.classList.contains('hidden')) global.toggleAttrPanel('password-input');
    }
  };

  global.setNowDateTime = function () {
    var siteNow = new Date(Date.now() + siteOffsetMin * 60000);
    var p = function (n) { return String(n).padStart(2, '0'); };
    document.getElementById('post-date').value = siteNow.getUTCFullYear() + '-' + p(siteNow.getUTCMonth() + 1) + '-' + p(siteNow.getUTCDate());
    document.getElementById('post-time').value = p(siteNow.getUTCHours()) + ':' + p(siteNow.getUTCMinutes());
    timeManuallyEdited = true;
    global.syncAttrPills();
    markDirty();
  };

  global.publishNowFromScheduled = function () {
    global.setNowDateTime();
    return global.publishArticle();
  };

  global.pickSeal = function (inputId, val) {
    var el = document.getElementById(inputId);
    if (!el) return;
    el.value = el.value.trim() === val ? '' : val;
    global.syncAttrPills();
    markDirty();
  };

  function syncStatusUI(status, scheduled, savedAt) {
    currentStatus = status || currentStatus;
    form.dataset.status = currentStatus;
    var isPub = currentStatus === 'publish';
    var badge = document.getElementById('post-status-badge');
    if (badge) {
      badge.className = 'tag ' + (isPub ? (scheduled ? 'tag-yellow' : 'tag-green') : 'tag-gray');
      badge.textContent = isPub ? (scheduled ? '定时发布' : '已发布') : '草稿';
    }
    var dg = document.getElementById('btn-draft-group');
    var pg = document.getElementById('btn-pub-group');
    if (dg) dg.classList.toggle('hidden', isPub);
    if (pg) pg.classList.toggle('hidden', !isPub);
    if (savedAt) setPillState('', '已保存 ' + savedAt);
  }

  /* ---------- 宣纸确认框（复用全局 syConfirm）& 弹窗管理 ---------- */
  function askConfirm(title, msg, okText, danger) {
    return global.syConfirm({ title: title, msg: msg, okText: okText, danger: danger });
  }
  global.closeEditorModal = function (id) {
    var el = document.getElementById(id);
    if (el) el.classList.remove('active');
  };
  document.querySelectorAll('#insert-image-modal, #insert-link-modal').forEach(function (ov) {
    ov.addEventListener('click', function (e) {
      if (e.target === ov) ov.classList.remove('active');
    });
  });

  /* ---------- 本地 localStorage 防丢草稿箱 ---------- */
  function draftStorageKey(postId) {
    return 'sy_post_draft_' + (postId && String(postId) !== '0' ? postId : 'new');
  }
  function readLocalDraft(key) {
    try {
      var raw = global.localStorage.getItem(key);
      return raw ? JSON.parse(raw) : null;
    } catch (e) { return null; }
  }
  function writeLocalDraft() {
    try {
      var snap = {
        title: titleInput.value,
        content: content(),
        category_id: document.getElementById('post-category').value,
        visibility: document.getElementById('permission-select').value,
        date: document.getElementById('post-date').value,
        time: document.getElementById('post-time').value,
        weather: document.getElementById('post-weather').value,
        mood: document.getElementById('post-mood').value,
        tags: (document.getElementById('post-tags') && document.getElementById('post-tags').value) || '',
        excerpt: (document.getElementById('post-excerpt') && document.getElementById('post-excerpt').value) || '',
        baseServerTs: serverTs,
        savedAt: Math.floor(Date.now() / 1000)
      };
      global.localStorage.setItem(draftStorageKey(idInput.value), JSON.stringify(snap));
    } catch (e) {}
  }
  function clearLocalDraft(key) {
    try { global.localStorage.removeItem(key || draftStorageKey(idInput.value)); } catch (e) {}
  }
  function scheduleLocalSave() {
    clearTimeout(localSaveTimer);
    localSaveTimer = setTimeout(writeLocalDraft, 700);
  }

  function checkLocalRecovery() {
    var snap = readLocalDraft(draftStorageKey(idInput.value));
    if (!snap) return;
    var hasDiff = snap.title !== titleInput.value || snap.content !== content();
    var hasText = (snap.title || '').trim() !== '' || (snap.content || '').trim() !== '';
    var sameBase = !serverTs || snap.baseServerTs === serverTs;
    if (hasDiff && hasText && sameBase) {
      var d = new Date(snap.savedAt * 1000);
      var hhmm = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
      document.getElementById('local-recovery-text').innerHTML =
        '<i class="ph ph-clock-counter-clockwise text-[#8b3a3a]"></i> 检测到本机保留有未同步的书写内容（' + hhmm + '），是否恢复？';
      document.getElementById('local-recovery-banner').classList.remove('hidden');
    }
  }
  global.restoreLocalDraft = function () {
    var snap = readLocalDraft(draftStorageKey(idInput.value));
    document.getElementById('local-recovery-banner').classList.add('hidden');
    if (!snap) return;
    titleInput.value = snap.title || '';
    md.value = snap.content || '';
    if (snap.category_id !== undefined) document.getElementById('post-category').value = snap.category_id;
    if (snap.visibility) { document.getElementById('permission-select').value = snap.visibility; global.togglePasswordField(); }
    if (snap.date && snap.date !== document.getElementById('post-date').value) { document.getElementById('post-date').value = snap.date; timeManuallyEdited = true; }
    if (snap.time && snap.time !== document.getElementById('post-time').value) { document.getElementById('post-time').value = snap.time; timeManuallyEdited = true; }
    if (snap.weather !== undefined) document.getElementById('post-weather').value = snap.weather;
    if (snap.mood !== undefined) document.getElementById('post-mood').value = snap.mood;
    if (snap.tags !== undefined && document.getElementById('post-tags')) document.getElementById('post-tags').value = snap.tags;
    if (snap.excerpt !== undefined && document.getElementById('post-excerpt')) document.getElementById('post-excerpt').value = snap.excerpt;
    dirty = true;
    global.syncAttrPills();
    updateWordCount();
    if (previewMode !== 'none') refreshPreview();
    setPillState('dirty', '已恢复本机暂存 · 待保存');
    showToast('已恢复上次书写内容');
  };
  global.discardLocalDraft = function () {
    clearLocalDraft();
    document.getElementById('local-recovery-banner').classList.add('hidden');
  };

  /* ---------- 保存 / 发布 / 自动保存 ---------- */
  function collect(action, extra) {
    var data = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name || el.name === 'content') return;
      data[el.name] = el.value;
    });
    data.content = content();
    data.action = action;
    if (extra) Object.keys(extra).forEach(function (k) { data[k] = extra[k]; });
    return data;
  }

  function passwordNeedsInput() {
    var vis = document.getElementById('permission-select').value;
    if (vis !== 'password') return false;
    var pw = document.getElementById('password-input');
    return pw && pw.dataset.hasPw !== '1' && !pw.value;
  }

  function save(action, extra) {
    if (saving) return Promise.resolve({ ok: false, busy: true });
    if (action === 'publish' && !titleInput.value.trim()) {
      showToast('请先填写文章标题再发布');
      titleInput.focus();
      return Promise.resolve({ ok: false });
    }
    if (action === 'autosave' && passwordNeedsInput()) {
      setPillState('dirty', '请设置加密口令后保存');
      return Promise.resolve({ ok: false });
    }
    saving = true;
    setPillState('saving', action === 'autosave' ? '自动保存中...' : '保存中...');
    var wasNew = !idInput.value || idInput.value === '0';
    var payload = collect(action, extra);
    if (action === 'publish' && currentStatus !== 'publish' && !timeManuallyEdited && !isFutureTime()) {
      payload.publish_now = '1';
    }

    return apiPost(U.postSave, payload).then(function (res) {
      saving = false;
      if (action !== 'autosave' || !res.ok) {
        if (res.msg) showToast(res.msg);
      }
      if (!res.ok) {
        setPillState('error', '保存未成功');
        return res;
      }
      dirty = false;
      clearTimeout(localSaveTimer);
      clearTimeout(autosaveTimer);
      if (res.updated_ts) serverTs = res.updated_ts;
      if (res.id && String(idInput.value) !== String(res.id)) {
        idInput.value = res.id;
        if (wasNew) clearLocalDraft('sy_post_draft_new');
        setTimeout(function () { loadAttachments(false); }, 0);
        if (global.history && res.edit_url) history.replaceState(null, '', res.edit_url);
      }
      if (res.published_date && res.published_time) {
        var dEl = document.getElementById('post-date'), tEl = document.getElementById('post-time');
        if (dEl) dEl.value = res.published_date;
        if (tEl) tEl.value = res.published_time;
        timeManuallyEdited = false;
      }
      clearLocalDraft();
      var viewLink = document.getElementById('post-view-link');
      if (viewLink && res.url) {
        viewLink.href = res.url;
        viewLink.classList.remove('hidden');
      }
      var pw = document.getElementById('password-input');
      if (pw && document.getElementById('permission-select').value === 'password') {
        if (pw.value) { pw.value = ''; pw.placeholder = '已设置，留空表示不修改'; }
        pw.dataset.hasPw = '1';
      }
      syncStatusUI(res.status, res.scheduled, res.saved_at);
      global.syncAttrPills();
      document.getElementById('local-recovery-banner').classList.add('hidden');
      return res;
    });
  }

  function ensurePostId() {
    var id = idInput.value;
    if (id && id !== '0') return Promise.resolve(id);
    if (ensureDraftPromise) return ensureDraftPromise;
    ensureDraftPromise = save('autosave', { allow_untitled: '1' }).then(function (r) {
      ensureDraftPromise = null;
      return (r && r.ok && r.id) ? String(r.id) : null;
    });
    return ensureDraftPromise;
  }

  global.saveDraft = function () {
    return save(currentStatus === 'publish' ? 'publish' : 'draft');
  };
  global.publishArticle = function () {
    return save('publish');
  };
  global.unpublishArticle = function () {
    askConfirm('转为草稿', '确定将这篇文章撤回为草稿吗？撤回后访客在前台将不再看到它。', '转为草稿', true).then(function (yes) {
      if (yes) save('unpublish');
    });
  };

  function scheduleAutosave() {
    clearTimeout(autosaveTimer);
    autosaveTimer = setTimeout(function () {
      if (!dirty || saving) return;
      if (!titleInput.value.trim() && !content().trim()) return;
      save('autosave', { allow_untitled: '1' });
    }, 5000);
  }

  function markDirty() {
    dirty = true;
    setPillState('dirty', '未保存改动');
    updateWordCount();
    scheduleLocalSave();
    scheduleAutosave();
    if (previewMode === 'split') schedulePreview();
  }

  form.addEventListener('input', markDirty);
  form.addEventListener('change', markDirty);
  ['post-date', 'post-time'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) {
      el.addEventListener('input', function () { timeManuallyEdited = true; });
      el.addEventListener('change', function () { timeManuallyEdited = true; });
    }
  });
  setInterval(function () {
    if (dirty && !saving && (titleInput.value.trim() || content().trim())) {
      save('autosave', { allow_untitled: '1' });
    }
  }, 30000);
  global.addEventListener('beforeunload', function (e) {
    if (dirty) { writeLocalDraft(); e.preventDefault(); e.returnValue = ''; }
  });

  /* ---------- 格式按钮 ---------- */
  function wrapMd(before, after, placeholder) {
    var s = md.selectionStart, e = md.selectionEnd, v = md.value;
    var sel = v.slice(s, e) || placeholder;
    md.value = v.slice(0, s) + before + sel + after + v.slice(e);
    md.focus();
    md.selectionStart = s + before.length;
    md.selectionEnd = s + before.length + sel.length;
    markDirty();
  }
  function linePrefix(prefix) {
    var s = md.selectionStart, v = md.value;
    var ls = v.lastIndexOf('\n', s - 1) + 1;
    md.value = v.slice(0, ls) + prefix + v.slice(ls);
    md.focus();
    md.selectionStart = md.selectionEnd = s + prefix.length;
    markDirty();
  }
  function cycleMdHeading() {
    var s = md.selectionStart, v = md.value;
    var ls = v.lastIndexOf('\n', s - 1) + 1;
    var le = v.indexOf('\n', s); if (le < 0) le = v.length;
    var line = v.slice(ls, le);
    var nextLine = line, delta = 0;
    if (/^###\s+/.test(line)) { nextLine = line.replace(/^###\s+/, ''); delta = -(line.length - nextLine.length); }
    else if (/^##\s+/.test(line)) { nextLine = '#' + line; delta = 1; }
    else if (/^#\s+/.test(line)) { nextLine = '#' + line; delta = 1; }
    else { nextLine = '## ' + line; delta = 3; }
    md.value = v.slice(0, ls) + nextLine + v.slice(le);
    md.focus();
    md.selectionStart = md.selectionEnd = Math.max(ls, s + delta);
    markDirty();
  }

  global.fmt = function (type) {
    if (previewMode === 'full') global.toggleFullPreview();
    switch (type) {
      case 'bold': return wrapMd('**', '**', '粗体文字');
      case 'italic': return wrapMd('*', '*', '斜体文字');
      case 'strike': return wrapMd('~~', '~~', '删除线文字');
      case 'heading': return cycleMdHeading();
      case 'quote': return linePrefix('> ');
      case 'list': return linePrefix('- ');
      case 'task': return linePrefix('- [ ] ');
      case 'table': return wrapMd('\n| 栏目一 | 栏目二 |\n| --- | --- |\n| ', ' | 内容二 |\n', '内容一');
      case 'code': return wrapMd('\n```\n', '\n```\n', '代码内容');
      case 'hr': return wrapMd('\n---\n', '', '');
    }
  };

  /* ---------- 宣纸插入链接 / 插入图片弹窗 ---------- */
  global.openLinkModal = function () {
    saveCursor();
    var text = md.value.slice(md.selectionStart, md.selectionEnd);
    document.getElementById('modal-link-text').value = text || '';
    document.getElementById('modal-link-url').value = 'https://';
    document.getElementById('insert-link-modal').classList.add('active');
    setTimeout(function () { document.getElementById(text ? 'modal-link-url' : 'modal-link-text').focus(); }, 40);
  };
  global.confirmInsertLink = function () {
    var text = document.getElementById('modal-link-text').value.trim() || '链接文字';
    var href = document.getElementById('modal-link-url').value.trim();
    if (!href || href === 'https://') { showToast('请输入链接地址'); return; }
    global.closeEditorModal('insert-link-modal');
    if (previewMode === 'full') global.toggleFullPreview();
    insertMdText('[' + text.replace(/[\[\]]/g, '') + '](' + href + ')');
  };

  function insertImageToEditor(src, fallbackAlt) {
    var caption = (document.getElementById('modal-img-alt') && document.getElementById('modal-img-alt').value.trim()) || '';
    var alt = (caption || fallbackAlt || '图片').replace(/[\[\]]/g, '');
    if (previewMode === 'full') global.toggleFullPreview();
    var capMd = caption ? (' "' + caption.replace(/"/g, '') + '"') : '';
    insertMdText('\n\n![' + alt + '](' + src + capMd + ')\n\n');
  }

  function renderMediaGrid(gridEl, items, emptyText) {
    gridEl.innerHTML = '';
    if (!items || !items.length) {
      gridEl.innerHTML = '<p class="text-xs editor-hint-text font-hand col-full">' + escHtml(emptyText) + '</p>';
      return;
    }
    items.forEach(function (it) {
      var isImg = it.is_image !== false;
      var hiddenTag = it.is_hidden ? '[已隐藏] ' : '';
      var hiddenBadge = it.is_hidden ? '<em class="img-pick-hidden" title="该文件在前台已设为隐藏，仅管理员可见">[已隐藏]</em>' : '';
      var btn = document.createElement('button');
      btn.type = 'button';
      if (isImg) {
        btn.className = 'img-pick-cell' + (it.is_hidden ? ' is-hidden-item' : '');
        btn.innerHTML = '<img loading="lazy" alt=""><span></span>'
          + hiddenBadge
          + (it.public === false ? '<em class="img-pick-lock" title="私有/加密内容"><i class="ph ph-lock"></i></em>' : '');
        btn.querySelector('img').src = it.thumb || it.url;
        btn.querySelector('span').textContent = hiddenTag + it.name + (it.sub ? ' · ' + it.sub : '');
        btn.onclick = function () {
          global.closeEditorModal('insert-image-modal');
          insertImageToEditor(it.url, it.name);
          showToast('图片已插入正文');
        };
      } else {
        btn.className = 'drive-pick-cell' + (it.is_hidden ? ' is-hidden-item' : '');
        btn.title = hiddenTag + it.name + (it.sub ? ' · ' + it.sub : '') + (it.size_human ? ' (' + it.size_human + ')' : '');
        btn.innerHTML =
          '<i class="ph ' + escHtml(it.icon || 'ph-file') + ' drive-pick-ico"></i>' +
          '<span class="drive-pick-name"></span>' +
          '<span class="drive-pick-meta"></span>' +
          hiddenBadge +
          (it.public === false ? '<em class="img-pick-lock" title="私有/加密内容"><i class="ph ph-lock"></i></em>' : '');
        btn.querySelector('.drive-pick-name').textContent = hiddenTag + it.name;
        btn.querySelector('.drive-pick-meta').textContent = (it.size_human || '') + (it.sub ? ' · ' + it.sub : '');
        btn.onclick = function () {
          global.closeEditorModal('insert-image-modal');
          if (previewMode === 'full') global.toggleFullPreview();
          var label = String(it.name || '网盘附件').replace(/[\[\]]/g, '');
          var suffix = it.size_human ? ('（' + it.size_human + '）') : '';
          var href = it.detail_url || it.url;
          insertMdText('[📜 ' + label + suffix + '](' + href + ')');
          showToast('网盘书签链接已插入正文');
        };
      }
      gridEl.appendChild(btn);
    });
  }

  global.switchImgModalTab = function (tab, btn) {
    document.querySelectorAll('#insert-image-modal .sub-tab-btn').forEach(function (b) {
      b.classList.toggle('active', btn ? b === btn : b.dataset.imgtab === tab);
    });
    ['local', 'album', 'drive'].forEach(function (t) {
      var paneEl = document.getElementById('img-pane-' + t);
      if (paneEl) paneEl.classList.toggle('hidden', t !== tab);
    });
    if (tab === 'album' && !albumMediaLoaded) global.loadPostMediaAlbums();
    if (tab === 'drive' && !driveMediaLoaded) global.loadPostMediaDrive();
  };

  global.loadPostMediaAlbums = function (albumId) {
    var grid = document.getElementById('modal-album-grid');
    var sel = document.getElementById('modal-album-select');
    if (!grid) return;
    grid.innerHTML = '<p class="text-xs editor-hint-text font-hand">读取中...</p>';
    apiPost(U.postMedia, { source: 'album', album_id: albumId || 0 }).then(function (r) {
      if (!r.ok) { grid.innerHTML = '<p class="text-xs editor-hint-text font-hand">' + escHtml(r.msg || '读取失败') + '</p>'; return; }
      albumMediaLoaded = true;
      if (sel && r.albums) {
        sel.innerHTML = '';
        if (!r.albums.length) {
          var emptyOpt = document.createElement('option');
          emptyOpt.value = '0';
          emptyOpt.textContent = '还没有创建相册';
          sel.appendChild(emptyOpt);
        } else {
          r.albums.forEach(function (a) {
            var opt = document.createElement('option');
            opt.value = a.id;
            opt.textContent = a.title + '（' + a.count + ' 张）' + (a.public ? '' : ' [私密/加密]');
            if (String(a.id) === String(r.album_id)) opt.selected = true;
            sel.appendChild(opt);
          });
        }
      }
      renderMediaGrid(grid, r.items, '这个相册还没有照片');
    });
  };

  global.loadPostMediaDrive = function () {
    var grid = document.getElementById('modal-drive-grid');
    var q = (document.getElementById('modal-drive-search') && document.getElementById('modal-drive-search').value.trim()) || '';
    var ft = (document.getElementById('modal-drive-type') && document.getElementById('modal-drive-type').value) || 'all';
    if (!grid) return;
    grid.innerHTML = '<p class="text-xs editor-hint-text font-hand">读取中...</p>';
    apiPost(U.postMedia, { source: 'drive', q: q, file_type: ft }).then(function (r) {
      if (!r.ok) { grid.innerHTML = '<p class="text-xs editor-hint-text font-hand">' + escHtml(r.msg || '读取失败') + '</p>'; return; }
      driveMediaLoaded = true;
      renderMediaGrid(grid, r.items, q ? '网盘里没有匹配的文件' : '网盘里还没有上传过文件');
    });
  };

  global.openDriveMediaModal = function () {
    global.openImageModal();
    global.switchImgModalTab('drive');
  };

  global.openImageModal = function () {
    saveCursor();
    document.getElementById('modal-img-url').value = '';
    document.getElementById('modal-img-alt').value = '';
    albumMediaLoaded = false;
    driveMediaLoaded = false;
    global.switchImgModalTab('local');
    var wrap = document.getElementById('modal-attach-wrap');
    var grid = document.getElementById('modal-attach-grid');
    var imgs = cachedFiles.filter(function (f) { return f.image; });
    if (imgs.length) {
      grid.innerHTML = '';
      imgs.forEach(function (f) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'img-pick-cell';
        btn.innerHTML = '<img loading="lazy" alt=""><span></span>';
        btn.querySelector('img').src = f.url;
        btn.querySelector('span').textContent = f.name;
        btn.onclick = function () {
          global.closeEditorModal('insert-image-modal');
          insertImageToEditor(f.url, f.name);
          showToast('图片已插入正文');
        };
        grid.appendChild(btn);
      });
      wrap.classList.remove('hidden');
    } else {
      wrap.classList.add('hidden');
    }
    document.getElementById('insert-image-modal').classList.add('active');
  };
  global.confirmInsertImageUrl = function () {
    var src = document.getElementById('modal-img-url').value.trim();
    if (!src) { showToast('请输入图片地址'); return; }
    global.closeEditorModal('insert-image-modal');
    insertImageToEditor(src, '图片');
  };
  global.uploadFromImageModal = function (files) {
    global.closeEditorModal('insert-image-modal');
    uploadAndInsertAtCursor(files);
  };

  /* ---------- 预览（桌面分栏实时预览 + 全屏预览 + 专注模式） ---------- */
  function refreshPreview() {
    var seq = ++previewSeq;
    apiPost(U.postPreview, { editor: 'md', content: content() }).then(function (res) {
      if (seq !== previewSeq || !res.ok) return;
      preview.innerHTML = res.html || '<p style="color:#787268">（空白）</p>';
    });
  }
  function schedulePreview() {
    clearTimeout(previewTimer);
    previewTimer = setTimeout(refreshPreview, 320);
  }
  function applyPreviewMode(nextMode) {
    previewMode = nextMode;
    var splitBtn = document.getElementById('split-btn');
    var fullBtn = document.getElementById('preview-btn');
    workspace.classList.toggle('is-split', nextMode === 'split');
    pane.classList.toggle('hidden', nextMode === 'full');
    preview.classList.toggle('hidden', nextMode === 'none');
    if (splitBtn) splitBtn.classList.toggle('is-active', nextMode === 'split');
    if (fullBtn) {
      fullBtn.classList.toggle('is-active', nextMode === 'full');
      fullBtn.innerHTML = nextMode === 'full'
        ? '<i class="ph ph-pencil-simple"></i> 继续编辑'
        : '<i class="ph ph-eye"></i> 预览';
    }
    if (nextMode !== 'none') refreshPreview();
  }
  global.toggleSplitPreview = function () {
    applyPreviewMode(previewMode === 'split' ? 'none' : 'split');
  };
  global.toggleFullPreview = function () {
    applyPreviewMode(previewMode === 'full' ? 'none' : 'full');
  };
  global.toggleFocusMode = function () {
    var on = document.body.classList.toggle('editor-focus-mode');
    var btn = document.getElementById('focus-btn');
    if (btn) {
      btn.classList.toggle('is-active', on);
      btn.innerHTML = on ? '<i class="ph ph-arrows-in-simple"></i>' : '<i class="ph ph-arrows-out-simple"></i>';
      btn.title = on ? '退出专注模式（ESC）' : '沉浸专注写作';
    }
  };

  /* ---------- 光标记录与正文插入 ---------- */
  function saveCursor() {
    lastPos = md.selectionStart;
  }
  md.addEventListener('blur', saveCursor);
  md.addEventListener('keyup', saveCursor);
  md.addEventListener('mouseup', saveCursor);

  function insertMdText(text) {
    var p = lastPos === null ? md.value.length : lastPos;
    var v = md.value;
    md.value = v.slice(0, p) + text + v.slice(p);
    lastPos = p + text.length;
    md.focus();
    md.selectionStart = md.selectionEnd = lastPos;
    markDirty();
  }

  function insertAttachment(f) {
    if (previewMode === 'full') global.toggleFullPreview();
    var label = f.name.replace(/[\[\]]/g, '');
    var p = lastPos === null ? md.value.length : lastPos, v = md.value;
    var pre = (p === 0 || v[p - 1] === '\n') ? '' : '\n\n';
    var text = f.image ? (pre + '![' + label + '](' + f.url + ')\n\n') : '[📎 下载：' + label + '（' + f.size + '）](' + f.url + ')';
    insertMdText(text);
    showToast(f.image ? '图片已插入正文' : '下载链接已插入正文');
  }

  /* ---------- 粘贴截图 & 拖拽图片进正文直接上传并替换占位 ---------- */
  function uploadSingleFile(postId, file) {
    var fd = new FormData();
    fd.append('post_id', postId);
    fd.append('file', file);
    return fetch(U.attachUpload, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': SY.csrf, 'Accept': 'application/json' },
      body: fd
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, msg: '服务器返回异常，文件可能超过上传上限' }; });
    }, function () {
      return { ok: false, msg: '网络错误，上传失败' };
    });
  }

  function uploadAndInsertAtCursor(files) {
    var list = Array.prototype.slice.call(files || []);
    if (!list.length) return;
    if (previewMode === 'full') global.toggleFullPreview();

    var placeholders = list.map(function (f) {
      var tokenId = ++upCounter;
      var fname = f.name || ('image-' + tokenId + '.png');
      var ph = '![正在上传 ' + fname.replace(/[\[\]()]/g, '') + '...](uploading-' + tokenId + ')';
      var p = lastPos === null ? md.value.length : lastPos, v = md.value;
      var pre = (p === 0 || v[p - 1] === '\n') ? '' : '\n';
      insertMdText(pre + ph + '\n');
      return { file: f, token: ph };
    });

    ensurePostId().then(function (postId) {
      if (!postId) {
        placeholders.forEach(function (p) { removePlaceholder(p); });
        showToast('未能自动创建草稿，请先填写标题或检查登录状态');
        return;
      }
      (function next(i) {
        if (i >= placeholders.length) { loadAttachments(false); return; }
        var p = placeholders[i];
        uploadSingleFile(postId, p.file).then(function (r) {
          if (r && r.ok) {
            replacePlaceholderWithFile(p, r);
          } else {
            removePlaceholder(p);
            showToast((r && r.msg) || '上传失败');
          }
          next(i + 1);
        });
      })(0);
    });
  }

  function replacePlaceholderWithFile(p, f) {
    var label = (f.name || '图片').replace(/[\[\]]/g, '');
    var target = f.image ? '![' + label + '](' + f.url + ')' : '[📎 下载：' + label + '（' + f.size + '）](' + f.url + ')';
    var idx = md.value.indexOf(p.token);
    if (idx > -1) {
      var curStart = md.selectionStart;
      md.value = md.value.slice(0, idx) + target + md.value.slice(idx + p.token.length);
      var diff = target.length - p.token.length;
      if (curStart > idx) md.selectionStart = md.selectionEnd = Math.max(0, curStart + diff);
    } else {
      md.value += '\n\n' + target + '\n\n';
    }
    markDirty();
  }

  function removePlaceholder(p) {
    md.value = md.value.replace('\n' + p.token + '\n', '').replace(p.token, '');
    markDirty();
  }

  function clipboardImages(e) {
    var cd = e.clipboardData;
    if (!cd) return [];
    var imgs = [];
    if (cd.items) {
      Array.prototype.forEach.call(cd.items, function (it) {
        if (it.kind === 'file' && /^image\//.test(it.type)) {
          var f = it.getAsFile();
          if (f) {
            if (!f.name || f.name === 'image.png') {
              var ext = (it.type.split('/')[1] || 'png').replace(/[^a-z0-9]/gi, '');
              try { f = new File([f], 'screenshot-' + Date.now() + '.' + ext, { type: it.type }); } catch (err) {}
            }
            imgs.push(f);
          }
        }
      });
    }
    if (!imgs.length && cd.files && cd.files.length) {
      Array.prototype.forEach.call(cd.files, function (f) {
        if (/^image\//.test(f.type)) imgs.push(f);
      });
    }
    return imgs;
  }

  md.addEventListener('paste', function (e) {
    var imgs = clipboardImages(e);
    if (!imgs.length) return;
    e.preventDefault();
    saveCursor();
    uploadAndInsertAtCursor(imgs);
  });

  /* 正文区拖拽文件直接上传并插入 */
  var dragDepth = 0;
  function hasFiles(e) {
    return e.dataTransfer && e.dataTransfer.types && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') > -1;
  }
  workspace.addEventListener('dragenter', function (e) {
    if (!hasFiles(e)) return;
    e.preventDefault();
    dragDepth++;
    dropMask.classList.remove('hidden');
  });
  workspace.addEventListener('dragover', function (e) {
    if (!hasFiles(e)) return;
    e.preventDefault();
  });
  workspace.addEventListener('dragleave', function (e) {
    if (!hasFiles(e)) return;
    dragDepth = Math.max(0, dragDepth - 1);
    if (dragDepth === 0) dropMask.classList.add('hidden');
  });
  workspace.addEventListener('drop', function (e) {
    if (!hasFiles(e)) return;
    e.preventDefault();
    dragDepth = 0;
    dropMask.classList.add('hidden');
    saveCursor();
    if (e.dataTransfer.files && e.dataTransfer.files.length) {
      uploadAndInsertAtCursor(e.dataTransfer.files);
    }
  });

  /* ---------- 底部附件区 ---------- */
  function loadAttachments(insertNew, autoIds) {
    var id = idInput.value;
    if (!id || id === '0' || !attachList) return;
    attachList.innerHTML = '<p class="text-xs editor-hint-text font-hand">读取中...</p>';
    apiPost(U.attachList, { post_id: id }).then(function (res) {
      if (!res.ok) { attachList.textContent = res.msg; return; }
      cachedFiles = res.files || [];
      if (attachCountEl) attachCountEl.textContent = String(cachedFiles.length);
      if (pillAttachEl) pillAttachEl.textContent = cachedFiles.length ? ('附件 ' + cachedFiles.length) : '附件';
      attachList.innerHTML = '';
      if (!cachedFiles.length) {
        attachList.innerHTML = '<p class="text-xs editor-hint-text font-hand">还没有附件。支持直接粘贴截图到正文或拖拽文件到下方。</p>';
        return;
      }
      cachedFiles.forEach(function (f) {
        var row = document.createElement('div');
        row.className = 'file-item';
        var leftHtml = f.image
          ? '<img class="attach-thumb" alt=""><span class="att-name"></span>'
          : '<i class="ph ph-file text-[#bfa57d] text-xl"></i><span class="att-name"></span>';
        row.innerHTML = '<div class="att-row-left">' + leftHtml + '</div>'
          + '<div class="flex items-center gap-2 flex-shrink-0"><span class="att-size editor-hint-text text-sm font-hand"></span>'
          + (f.image ? '<button type="button" class="btn btn-outline btn-sm att-insert" title="插入正文"><i class="ph ph-arrow-line-down"></i> 插入</button>' : '<button type="button" class="btn btn-outline btn-sm att-insert" title="插入下载链接"><i class="ph ph-link"></i> 插入</button>')
          + '<a class="btn btn-outline btn-sm" target="_blank" title="下载"><i class="ph ph-download-simple"></i></a>'
          + '<button type="button" class="btn btn-danger btn-sm att-del" title="移除"><i class="ph ph-x"></i></button></div>';
        if (f.image) row.querySelector('.attach-thumb').src = f.url;
        row.querySelector('.att-name').textContent = f.name;
        row.querySelector('.att-size').textContent = f.size;
        row.querySelector('a').href = f.url;
        row.querySelector('.att-insert').onclick = function () { insertAttachment(f); };
        row.querySelector('.att-del').onclick = function () {
          askConfirm('移除附件', '从文章中移除「' + f.name + '」吗？（存储中的原文件会保留）', '移除', true).then(function (yes) {
            if (!yes) return;
            apiPost(U.attachDelete, { id: f.id }).then(function (r) { showToast(r.msg); loadAttachments(false); });
          });
        };
        attachList.appendChild(row);
      });
      if (insertNew && autoIds && autoIds.length) {
        cachedFiles.forEach(function (f) {
          if (autoIds.indexOf(f.id) > -1) insertAttachment(f);
        });
      }
    });
  }

  global.uploadAttachments = function (files) {
    var list = Array.prototype.slice.call(files || []);
    if (!list.length) return;
    var autoIds = [];
    ensurePostId().then(function (postId) {
      if (!postId) { showToast('未能自动创建草稿，请先填写标题或重试'); return; }
      (function next(i) {
        if (i >= list.length) { loadAttachments(true, autoIds); return; }
        showToast('上传中：' + list[i].name);
        uploadSingleFile(postId, list[i]).then(function (r) {
          showToast(r.msg);
          if (r.ok && r.id) autoIds.push(r.id);
          next(i + 1);
        });
      })(0);
    });
  };

  var adrop = document.getElementById('attach-drop');
  if (adrop) {
    ['dragenter', 'dragover'].forEach(function (ev) { adrop.addEventListener(ev, function (e) { e.preventDefault(); adrop.classList.add('drag-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { adrop.addEventListener(ev, function (e) { e.preventDefault(); adrop.classList.remove('drag-over'); }); });
    adrop.addEventListener('drop', function (e) { global.uploadAttachments(e.dataTransfer.files); });
  }

  /* ---------- AI 写作助手（配置驱动四合一：拟纲续写 / 润色改写 / 整理排版 / 提要摘签） ---------- */
  var AI_TASKS = {
    write: {
      desc: '结合标题或光标前后语境拟定写作提纲、自然续写段落或按提纲扩写，保持平实克制随笔口吻。',
      showScope: true,
      showInstr: true,
      instrLabel: '灵感方向 / 续写提示（选填）',
      placeholder: '例如：写傍晚归家途中遇雨的小细节 / 接着写读完这一章的感受',
      submodes: [
        { id: 'outline', label: '拟定提纲' },
        { id: 'continue', label: '光标处续写' },
        { id: 'expand', label: '按提纲扩写' }
      ],
      presets: ['生活随感口吻', '读书观影札记', '游记见闻白描', '先列 3–5 节提纲']
    },
    revise: {
      desc: '自动识别划词选区、光标所在自然段或全文，进行润色、精简与校对（支持插在原文下方对照）。',
      showScope: true,
      showInstr: true,
      instrLabel: '改写要求（选填，点上方预设快速填入）',
      placeholder: '例如：删掉冗余感叹，保留原本事实与口吻',
      submodes: [],
      presets: ['润色文气', '精简压缩', '错字标点校对', '转为平实随笔']
    },
    format: {
      desc: '梳理二级/三级标题（## / ###）、段落空行、列表引用与中文标点；代码、图片与链接由系统占位符严格保护。',
      showScope: false,
      showInstr: true,
      instrLabel: '补充排版要求（选填）',
      placeholder: '例如：保留口语短句分段，适当归纳二级小标题',
      submodes: [],
      presets: ['补全小标题与段落空行', '仅规范中文标点与中英文间距']
    },
    excerpt_tags: {
      desc: '提炼 60–120 字凝练摘要及 3–5 个标签（优先对齐站内已有常用标签），点选后写入文章设置。',
      showScope: false,
      showInstr: false,
      submodes: [],
      presets: []
    }
  };
  var aiState = {
    task: 'write',
    submode: 'outline',
    forceFull: false,
    busy: false,
    cursorPos: 0,
    scopeMode: 'full',
    rangeStart: 0,
    rangeEnd: 0,
    rangeText: '',
    ctxBefore: '',
    ctxAfter: '',
    sourceText: '',
    appliedScopeMode: 'full',
    lastAppliedBackup: null
  };

  function currentCursorPos() {
    if (document.activeElement === md && typeof md.selectionStart === 'number') return md.selectionStart;
    return lastPos !== null ? lastPos : (md.selectionStart || 0);
  }

  /** 按空行向外查找光标所在的完整自然段 */
  function findParagraphBounds(text, pos) {
    if (!text) return { start: 0, end: 0, text: '' };
    var p = Math.max(0, Math.min(pos, text.length));
    if (p > 0 && p === text.length) p--;
    while (p > 0 && (text[p] === '\n' || text[p] === '\r')) p--;
    var left = 0;
    var sepRe = /\n[ \t]*\n/g;
    var m;
    while ((m = sepRe.exec(text)) !== null) {
      if (m.index + m[0].length <= p) {
        left = m.index + m[0].length;
      } else {
        break;
      }
    }
    var right = text.length;
    sepRe.lastIndex = p;
    var next = sepRe.exec(text);
    if (next) right = next.index;
    while (left < right && /\s/.test(text[left])) left++;
    while (right > left && /\s/.test(text[right - 1])) right--;
    return { start: left, end: right, text: text.slice(left, right) };
  }

  /** 统一计算当前任务的作用范围与上下文 */
  function resolveAiScope() {
    var val = md.value;
    var selS = md.selectionStart || 0;
    var selE = md.selectionEnd || 0;
    var hasSel = selE > selS && val.slice(selS, selE).trim() !== '';
    var pos = hasSel ? selS : currentCursorPos();
    aiState.cursorPos = pos;

    if (aiState.task === 'write') {
      if (aiState.submode === 'continue') {
        aiState.scopeMode = 'cursor';
        aiState.rangeStart = pos;
        aiState.rangeEnd = pos;
        aiState.rangeText = '';
        aiState.ctxBefore = val.slice(Math.max(0, pos - 1500), pos);
        aiState.ctxAfter = val.slice(pos, pos + 600);
        return;
      }
      if (aiState.submode === 'expand' && hasSel) {
        aiState.scopeMode = 'selection';
        aiState.rangeStart = selS;
        aiState.rangeEnd = selE;
        aiState.rangeText = val.slice(selS, selE);
        aiState.ctxBefore = '';
        aiState.ctxAfter = '';
        return;
      }
      aiState.scopeMode = 'full';
      aiState.rangeStart = 0;
      aiState.rangeEnd = val.length;
      aiState.rangeText = val;
      aiState.ctxBefore = '';
      aiState.ctxAfter = '';
      return;
    }

    if (aiState.task === 'revise') {
      if (aiState.forceFull) {
        aiState.scopeMode = 'full';
        aiState.rangeStart = 0;
        aiState.rangeEnd = val.length;
        aiState.rangeText = val;
        aiState.ctxBefore = '';
        aiState.ctxAfter = '';
        return;
      }
      if (hasSel) {
        aiState.scopeMode = 'selection';
        aiState.rangeStart = selS;
        aiState.rangeEnd = selE;
        aiState.rangeText = val.slice(selS, selE);
        aiState.ctxBefore = val.slice(Math.max(0, selS - 1200), selS);
        aiState.ctxAfter = val.slice(selE, selE + 1200);
        return;
      }
      var para = findParagraphBounds(val, pos);
      var totalChars = val.replace(/\s+/g, '').length;
      if (para.text.trim() !== '' && (para.text.length < val.trim().length || totalChars > 1500)) {
        aiState.scopeMode = 'paragraph';
        aiState.rangeStart = para.start;
        aiState.rangeEnd = para.end;
        aiState.rangeText = para.text;
        aiState.ctxBefore = val.slice(Math.max(0, para.start - 1200), para.start);
        aiState.ctxAfter = val.slice(para.end, para.end + 1200);
        return;
      }
      aiState.scopeMode = 'full';
      aiState.rangeStart = 0;
      aiState.rangeEnd = val.length;
      aiState.rangeText = val;
      aiState.ctxBefore = '';
      aiState.ctxAfter = '';
      return;
    }

    aiState.scopeMode = 'full';
    aiState.rangeStart = 0;
    aiState.rangeEnd = val.length;
    aiState.rangeText = val;
    aiState.ctxBefore = '';
    aiState.ctxAfter = '';
  }

  function renderAiScopeCard() {
    resolveAiScope();
    var card = document.getElementById('ai-selection-card');
    var badge = document.getElementById('ai-selection-badge');
    var snip = document.getElementById('ai-selection-snippet');
    var fullBtn = document.getElementById('ai-scope-full-btn');
    if (!card) return;

    var cfg = AI_TASKS[aiState.task];
    var hideCard = !cfg || !cfg.showScope || (aiState.task === 'write' && aiState.submode === 'outline');
    card.classList.toggle('hidden', hideCard);
    if (hideCard) return;

    if (fullBtn) {
      var showFullToggle = aiState.task === 'revise' && md.value.trim() !== '';
      fullBtn.classList.toggle('hidden', !showFullToggle);
      fullBtn.textContent = aiState.forceFull ? '切回当前段' : '切换为全文';
    }

    var text = '';
    var html = '';
    if (aiState.scopeMode === 'cursor') {
      var tail = aiState.ctxBefore.trim();
      if (tail) {
        html = '<i class="ph ph-cursor-text text-[#4a6b65]"></i> 将在当前光标处接续写作（参考前文约 ' + tail.replace(/\s+/g, '').length + ' 字）';
        text = tail.length > 180 ? ('…' + tail.slice(-180)) : tail;
      } else {
        html = '<i class="ph ph-pen-nib text-[#4a6b65]"></i> 当前光标处尚未有前文，可先填写标题与灵感提示';
      }
    } else if (aiState.scopeMode === 'selection') {
      text = aiState.rangeText;
      html = '<i class="ph ph-check-circle text-[#4a6b65]"></i> 已锁定划词选区（约 ' + text.replace(/\s+/g, '').length + ' 字）';
    } else if (aiState.scopeMode === 'paragraph') {
      text = aiState.rangeText;
      html = '<i class="ph ph-paragraph text-[#4a6b65]"></i> 自动识别光标所在段落（约 ' + text.replace(/\s+/g, '').length + ' 字）';
    } else {
      text = aiState.rangeText;
      var cLen = text.replace(/\s+/g, '').length;
      html = cLen > 0
        ? ('<i class="ph ph-article text-[#4a6b65]"></i> 当前作用于全文（约 ' + cLen + ' 字）')
        : '<i class="ph ph-warning-circle text-[#a93226]"></i> 正文为空，请先输入内容';
    }

    if (badge) badge.innerHTML = html;
    if (snip) {
      if (text.trim()) {
        snip.textContent = text.length > 260 ? (text.slice(0, 260) + '…') : text;
        snip.classList.remove('hidden');
      } else {
        snip.textContent = '';
        snip.classList.add('hidden');
      }
    }
  }

  function renderAiTaskControls() {
    var cfg = AI_TASKS[aiState.task];
    var subBar = document.getElementById('ai-submode-bar');
    if (subBar) {
      if (cfg.submodes && cfg.submodes.length) {
        subBar.innerHTML = cfg.submodes.map(function (s) {
          var cls = s.id === aiState.submode ? 'ai-pill-btn active' : 'ai-pill-btn';
          return '<button type="button" class="' + cls + '" data-submode="' + s.id + '">' + escHtml(s.label) + '</button>';
        }).join('');
        subBar.classList.remove('hidden');
        subBar.querySelectorAll('.ai-pill-btn').forEach(function (b) {
          b.onclick = function () {
            aiState.submode = b.getAttribute('data-submode');
            renderAiTaskControls();
            renderAiScopeCard();
          };
        });
      } else {
        subBar.innerHTML = '';
        subBar.classList.add('hidden');
      }
    }

    var instrWrap = document.getElementById('ai-instruction-wrap');
    var instrLabel = document.getElementById('ai-instruction-label');
    var instrInput = document.getElementById('ai-instruction');
    var presetBar = document.getElementById('ai-preset-bar');
    if (instrWrap) instrWrap.classList.toggle('hidden', !cfg.showInstr);
    if (instrLabel && cfg.instrLabel) instrLabel.textContent = cfg.instrLabel;
    if (instrInput && cfg.placeholder) instrInput.placeholder = cfg.placeholder;
    if (presetBar) {
      if (cfg.presets && cfg.presets.length && cfg.showInstr) {
        presetBar.innerHTML = cfg.presets.map(function (p) {
          return '<button type="button" class="ai-pill-btn">' + escHtml(p) + '</button>';
        }).join('');
        presetBar.classList.remove('hidden');
        presetBar.querySelectorAll('.ai-pill-btn').forEach(function (b) {
          b.onclick = function () {
            if (instrInput) {
              instrInput.value = b.textContent;
              instrInput.focus();
            }
          };
        });
      } else {
        presetBar.innerHTML = '';
        presetBar.classList.add('hidden');
      }
    }
  }

  global.toggleAiReviseFull = function () {
    aiState.forceFull = !aiState.forceFull;
    renderAiScopeCard();
  };

  global.refreshAiSelection = function () {
    renderAiScopeCard();
    showToast('已刷新当前编辑器位置');
  };

  global.selectAiTask = function (task) {
    if (!AI_TASKS[task]) return;
    aiState.task = task;
    if (task !== 'revise') aiState.forceFull = false;
    if (task === 'write') {
      aiState.submode = content().trim() === '' ? 'outline' : 'continue';
    }
    document.querySelectorAll('.ai-mode-btn').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-task') === task);
    });
    var descEl = document.getElementById('ai-task-desc');
    if (descEl) descEl.textContent = AI_TASKS[task].desc;
    renderAiTaskControls();
    renderAiScopeCard();
  };

  global.openAiDrawer = function () {
    saveCursor();
    var hasSel = (md.selectionEnd || 0) > (md.selectionStart || 0) && md.value.slice(md.selectionStart, md.selectionEnd).trim() !== '';
    if (hasSel) {
      aiState.forceFull = false;
      global.selectAiTask('revise');
    } else if (!AI_TASKS[aiState.task]) {
      global.selectAiTask(content().trim() === '' ? 'write' : 'revise');
    } else {
      if (aiState.task === 'write') {
        aiState.submode = content().trim() === '' ? 'outline' : 'continue';
      }
      renderAiTaskControls();
      renderAiScopeCard();
    }
    var undoBtn = document.getElementById('ai-undo-btn');
    if (undoBtn) undoBtn.classList.toggle('hidden', !aiState.lastAppliedBackup);
    var ov = document.getElementById('ai-drawer-overlay');
    if (ov) {
      ov.classList.add('active');
      ov.setAttribute('aria-hidden', 'false');
    }
  };

  global.closeAiDrawer = function () {
    var ov = document.getElementById('ai-drawer-overlay');
    if (ov) {
      ov.classList.remove('active');
      ov.setAttribute('aria-hidden', 'true');
    }
  };

  global.clearAiResult = function () {
    var panel = document.getElementById('ai-result-panel');
    var tw = document.getElementById('ai-text-result-wrap');
    var mw = document.getElementById('ai-meta-result-wrap');
    var st = document.getElementById('ai-status-msg');
    var warn = document.getElementById('ai-warning-banner');
    if (panel) panel.classList.add('hidden');
    if (tw) tw.classList.add('hidden');
    if (mw) mw.classList.add('hidden');
    if (warn) { warn.textContent = ''; warn.classList.add('hidden'); }
    if (st) { st.textContent = ''; st.classList.remove('is-error'); }
  };

  global.switchAiResultView = function (view) {
    document.querySelectorAll('.ai-view-tab').forEach(function (t) {
      t.classList.toggle('active', t.getAttribute('data-view') === view);
    });
    var cmp = document.getElementById('ai-compare-wrap');
    var rnd = document.getElementById('ai-rendered-preview');
    var txtEl = document.getElementById('ai-res-text');
    if (cmp) cmp.classList.toggle('hidden', view !== 'compare');
    if (rnd) rnd.classList.toggle('hidden', view !== 'rendered');
    if (view === 'rendered' && rnd && txtEl && U.postPreview) {
      rnd.innerHTML = '<p class="text-xs editor-hint-text font-hand">渲染预览中...</p>';
      apiPost(U.postPreview, { editor: 'md', content: txtEl.value }).then(function (r) {
        rnd.innerHTML = (r && r.ok && r.html) ? r.html : '<p class="text-xs editor-hint-text">无法预览渲染结果</p>';
      });
    }
  };

  function renderAiTagChips(rawTags, siteTags) {
    var box = document.getElementById('ai-tag-chips');
    var input = document.getElementById('ai-res-tags');
    if (!box || !input) return;
    var existingMap = {};
    (siteTags || []).forEach(function (t) { existingMap[String(t).toLowerCase()] = true; });
    var tags = String(rawTags || '').split(/[,，\n]/).map(function (s) { return s.trim(); }).filter(Boolean);
    if (!tags.length) {
      box.innerHTML = '';
      box.classList.add('hidden');
      input.value = '';
      return;
    }
    var state = tags.map(function (t) { return { name: t, on: true, known: !!existingMap[t.toLowerCase()] }; });
    function syncInput() {
      input.value = state.filter(function (x) { return x.on; }).map(function (x) { return x.name; }).join(', ');
    }
    box.innerHTML = '';
    state.forEach(function (item) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ai-tag-chip is-selected';
      btn.innerHTML = '<i class="ph ph-check"></i><span>' + escHtml(item.name) + '</span><em>' + (item.known ? '已有' : '新词') + '</em>';
      btn.onclick = function () {
        item.on = !item.on;
        btn.classList.toggle('is-selected', item.on);
        var ic = btn.querySelector('i');
        if (ic) ic.className = item.on ? 'ph ph-check' : 'ph ph-plus';
        syncInput();
      };
      box.appendChild(btn);
    });
    box.classList.remove('hidden');
    syncInput();
  }

  global.runAiAssist = function () {
    if (aiState.busy) return;
    renderAiScopeCard();
    var task = aiState.task;
    var instrEl = document.getElementById('ai-instruction');
    var instr = instrEl ? instrEl.value.trim() : '';

    if (task === 'format' && !content().trim()) {
      showToast('请先输入正文内容再整理排版');
      return;
    }
    if (task === 'revise' && !aiState.rangeText.trim()) {
      showToast('请先撰写一些正文或选中要改写的段落');
      return;
    }
    if (task === 'excerpt_tags' && !content().trim() && !titleInput.value.trim()) {
      showToast('请先填写标题或正文');
      return;
    }
    if (task === 'write') {
      if (aiState.submode === 'outline' && !titleInput.value.trim() && !instr && !content().trim()) {
        showToast('请先填写标题或补充灵感方向');
        return;
      }
      if (aiState.submode === 'continue' && !aiState.ctxBefore.trim() && !content().trim() && !titleInput.value.trim() && !instr) {
        showToast('请先写几句上文或填写标题再续写');
        return;
      }
      if (aiState.submode === 'expand' && !aiState.rangeText.trim() && !content().trim() && !titleInput.value.trim() && !instr) {
        showToast('请先输入提纲或选中要扩写的要点');
        return;
      }
    }

    var isPartialRange = (task === 'revise' && (aiState.scopeMode === 'selection' || aiState.scopeMode === 'paragraph'))
      || (task === 'write' && aiState.submode === 'expand' && aiState.scopeMode === 'selection');

    var payload = {
      task: task,
      submode: task === 'write' ? aiState.submode : aiState.scopeMode,
      title: titleInput.value,
      content: (task === 'write' && aiState.submode === 'continue') ? '' : (isPartialRange ? '' : content()),
      selection: isPartialRange ? aiState.rangeText : '',
      before: (task === 'write' && aiState.submode === 'continue') ? aiState.ctxBefore : (isPartialRange ? aiState.ctxBefore : ''),
      after: (task === 'write' && aiState.submode === 'continue') ? aiState.ctxAfter : (isPartialRange ? aiState.ctxAfter : ''),
      instruction: instr
    };

    var runBtn = document.getElementById('ai-run-btn');
    var stEl = document.getElementById('ai-status-msg');
    aiState.busy = true;
    aiState.appliedScopeMode = aiState.scopeMode;
    aiState.sourceText = (task === 'write' && aiState.submode === 'continue') ? aiState.ctxBefore : aiState.rangeText;

    if (runBtn) {
      runBtn.disabled = true;
      runBtn.innerHTML = '<i class="ph ph-spinner animate-spin"></i> <span>AI 思考生成中...</span>';
    }
    if (stEl) { stEl.textContent = '请求处理中（长文可能需要数秒）...'; stEl.classList.remove('is-error'); }

    apiPost(U.aiAssist, payload).then(function (res) {
      aiState.busy = false;
      if (runBtn) {
        runBtn.disabled = false;
        runBtn.innerHTML = '<i class="ph ph-sparkle"></i> <span>开始生成建议</span>';
      }
      if (!res || !res.ok) {
        if (stEl) { stEl.textContent = (res && res.msg) || '生成失败'; stEl.classList.add('is-error'); }
        showToast((res && res.msg) || 'AI 请求失败', 4000);
        return;
      }
      if (stEl) { stEl.textContent = '已生成对比预览，确认后再点击下方应用'; stEl.classList.remove('is-error'); }
      var panel = document.getElementById('ai-result-panel');
      var tw = document.getElementById('ai-text-result-wrap');
      var mw = document.getElementById('ai-meta-result-wrap');
      if (panel) panel.classList.remove('hidden');

      if (task === 'excerpt_tags') {
        if (tw) tw.classList.add('hidden');
        if (mw) mw.classList.remove('hidden');
        var re = document.getElementById('ai-res-excerpt');
        if (re) re.value = res.excerpt || '';
        renderAiTagChips(res.tags || '', res.site_tags || []);
        return;
      }

      if (mw) mw.classList.add('hidden');
      if (tw) tw.classList.remove('hidden');

      var warnEl = document.getElementById('ai-warning-banner');
      if (warnEl) {
        if (res.warning) {
          warnEl.textContent = res.warning;
          warnEl.classList.remove('hidden');
        } else {
          warnEl.textContent = '';
          warnEl.classList.add('hidden');
        }
      }

      var srcCol = document.getElementById('ai-source-col');
      var srcLbl = document.getElementById('ai-source-label');
      var srcPre = document.getElementById('ai-source-pre');
      var resTa = document.getElementById('ai-res-text');
      var diffStat = document.getElementById('ai-diff-stat');
      var outText = res.text || '';

      if (srcCol) srcCol.classList.toggle('hidden', !aiState.sourceText.trim());
      if (srcLbl) {
        srcLbl.textContent = (task === 'write' && aiState.submode === 'continue') ? '光标前文参考' : '当前原文参考';
      }
      if (srcPre) srcPre.textContent = aiState.sourceText;
      if (resTa) resTa.value = outText;
      if (diffStat) {
        var oLen = aiState.sourceText.replace(/\s+/g, '').length;
        var nLen = outText.replace(/\s+/g, '').length;
        var msg = (task === 'write' && aiState.submode === 'continue')
          ? ('续写建议 ' + nLen + ' 字')
          : ('原文 ' + oLen + ' 字 → 建议稿 ' + nLen + ' 字');
        if (res.protected_total > 0 && !res.missing_count) {
          msg += ' · 已保护 ' + res.protected_total + ' 处链接/代码';
        }
        diffStat.textContent = msg;
      }

      var targetBtn = document.getElementById('ai-apply-target-btn');
      var belowBtn = document.getElementById('ai-apply-below-btn');
      var cursorBtn = document.getElementById('ai-apply-cursor-btn');
      var isCursorContinue = task === 'write' && aiState.submode === 'continue';
      var isPartialApply = !isCursorContinue && (aiState.appliedScopeMode === 'selection' || aiState.appliedScopeMode === 'paragraph');
      var isFullApply = !isCursorContinue && !isPartialApply;

      if (targetBtn) {
        targetBtn.classList.toggle('hidden', isCursorContinue || (!isPartialApply && !aiState.sourceText.trim()));
        targetBtn.querySelector('span').textContent = isFullApply ? '替换全文' : '替换目标段落';
      }
      if (belowBtn) belowBtn.classList.toggle('hidden', !isPartialApply);
      if (cursorBtn) {
        cursorBtn.classList.toggle('btn-primary', isCursorContinue || (task === 'write' && !aiState.sourceText.trim()));
        cursorBtn.classList.toggle('btn-outline', !(isCursorContinue || (task === 'write' && !aiState.sourceText.trim())));
      }
      global.switchAiResultView('compare');
    });
  };

  /** 统一把字符串精确写入编辑器指定范围，同时记录可撤回快照 */
  function spliceEditorRange(start, end, replacement, selectMode) {
    aiState.lastAppliedBackup = {
      value: md.value,
      start: md.selectionStart || 0,
      end: md.selectionEnd || 0
    };
    var undoBtn = document.getElementById('ai-undo-btn');
    if (undoBtn) undoBtn.classList.remove('hidden');

    if (previewMode === 'full') global.toggleFullPreview();
    md.value = md.value.slice(0, start) + replacement + md.value.slice(end);
    var nextEnd = start + replacement.length;
    lastPos = nextEnd;
    md.focus();
    if (selectMode === 'range') {
      md.selectionStart = start;
      md.selectionEnd = nextEnd;
    } else if (selectMode === 'start') {
      md.selectionStart = md.selectionEnd = 0;
    } else {
      md.selectionStart = md.selectionEnd = nextEnd;
    }
    markDirty();
  }

  function resolveAppliedBounds() {
    if (md.value.slice(aiState.rangeStart, aiState.rangeEnd) === aiState.rangeText && aiState.rangeEnd >= aiState.rangeStart) {
      return { start: aiState.rangeStart, end: aiState.rangeEnd };
    }
    var idx = aiState.rangeText ? md.value.indexOf(aiState.rangeText) : -1;
    if (idx > -1) return { start: idx, end: idx + aiState.rangeText.length };
    return null;
  }

  global.applyAiResult = function (mode) {
    var txtEl = document.getElementById('ai-res-text');
    if (!txtEl) return;
    var text = txtEl.value;
    if (!text.trim()) { showToast('建议内容为空'); return; }

    if (mode === 'insert-cursor') {
      aiState.lastAppliedBackup = {
        value: md.value,
        start: md.selectionStart || 0,
        end: md.selectionEnd || 0
      };
      var undoBtn = document.getElementById('ai-undo-btn');
      if (undoBtn) undoBtn.classList.remove('hidden');
      lastPos = aiState.cursorPos;
      global.closeAiDrawer();
      insertMdText(text);
      showToast('已插入正文光标处（随时可点 AI 助手右上角「撤回」）');
      return;
    }

    if (mode === 'replace-target') {
      if (aiState.appliedScopeMode === 'full') {
        spliceEditorRange(0, md.value.length, text, 'start');
        global.closeAiDrawer();
        showToast('已将 AI 建议稿应用到全文（可在抽屉右上角「撤回」）');
        return;
      }
      var b1 = resolveAppliedBounds();
      if (!b1) {
        showToast('原文对应位置已变动，请改用「插入光标处」或重新读取位置', 3500);
        return;
      }
      spliceEditorRange(b1.start, b1.end, text, 'range');
      global.closeAiDrawer();
      showToast('已替换目标段落（可在抽屉右上角「撤回」）');
      return;
    }

    if (mode === 'insert-below') {
      var b2 = resolveAppliedBounds();
      if (!b2) {
        showToast('原文对应位置已变动，请改用「插入光标处」或重新读取位置', 3500);
        return;
      }
      spliceEditorRange(b2.end, b2.end, '\n\n' + text, 'range');
      global.closeAiDrawer();
      showToast('已插在原文下方对照（保留原段未删）');
    }
  };

  global.undoLastAiApply = function () {
    if (!aiState.lastAppliedBackup) return;
    var snap = aiState.lastAppliedBackup;
    md.value = snap.value;
    md.focus();
    md.selectionStart = snap.start;
    md.selectionEnd = snap.end;
    lastPos = snap.end;
    aiState.lastAppliedBackup = null;
    var undoBtn = document.getElementById('ai-undo-btn');
    if (undoBtn) undoBtn.classList.add('hidden');
    markDirty();
    renderAiScopeCard();
    showToast('已撤回上次 AI 修改，恢复至应用前原稿');
  };

  global.applyAiMetaResult = function () {
    var re = document.getElementById('ai-res-excerpt');
    var rt = document.getElementById('ai-res-tags');
    var excEl = document.getElementById('post-excerpt');
    var tagsEl = document.getElementById('post-tags');
    if (excEl && re) excEl.value = re.value.trim();
    if (tagsEl && rt) tagsEl.value = rt.value.trim();
    global.syncAttrPills();
    markDirty();
    var panel = document.getElementById('attr-panel');
    if (panel && panel.classList.contains('hidden')) global.toggleAttrPanel('post-tags');
    global.closeAiDrawer();
    showToast('已将摘要与标签填入文章设置');
  };

  global.copyAiResult = function () {
    var txtEl = document.getElementById('ai-res-text');
    if (!txtEl || !txtEl.value) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(txtEl.value).then(function () { showToast('已复制到剪贴板'); });
    } else {
      txtEl.select();
      try { document.execCommand('copy'); showToast('已复制到剪贴板'); } catch (e) {}
    }
  };

  var aiOv = document.getElementById('ai-drawer-overlay');
  if (aiOv) {
    aiOv.addEventListener('click', function (e) {
      if (e.target === aiOv) global.closeAiDrawer();
    });
  }

  /* ---------- 快捷键与初始化 ---------- */
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      global.saveDraft();
    }
    if (e.key === 'Escape') {
      if (global.syConfirm && document.getElementById('sy-dialog-overlay') && document.getElementById('sy-dialog-overlay').classList.contains('is-open')) return;
      var aiOverlay = document.getElementById('ai-drawer-overlay');
      if (aiOverlay && aiOverlay.classList.contains('active')) { global.closeAiDrawer(); return; }
      if (document.getElementById('insert-image-modal').classList.contains('active')) { global.closeEditorModal('insert-image-modal'); return; }
      if (document.getElementById('insert-link-modal').classList.contains('active')) { global.closeEditorModal('insert-link-modal'); return; }
      if (document.body.classList.contains('editor-focus-mode')) global.toggleFocusMode();
    }
  });

  ['modal-link-text', 'modal-link-url'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) el.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); global.confirmInsertLink(); } });
  });
  ['modal-img-url', 'modal-img-alt'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) el.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); global.confirmInsertImageUrl(); } });
  });

  global.syncAttrPills();
  updateWordCount();
  checkLocalRecovery();
  loadAttachments(false);
})(window);
