/* 网盘管理 页面脚本（普通上传 + S3 分片直传） */
(function (global) {
  var U = SY.api;
  var ROOT = (document.getElementById('upload-path') || {}).textContent || '/drive/';
  function reload(r) { syReload(r, 600); }
  function checked(scope) {
    var sel = scope === '#tab-files'
      ? scope + ' tbody input.drive-file-chk:checked'
      : scope + ' tbody input[type="checkbox"]:checked';
    return Array.prototype.map.call(document.querySelectorAll(sel), function (c) { return c.value; }).filter(Boolean);
  }
  function fill(form, d) {
    Object.keys(d).forEach(function (k) {
      var el = form[k];
      if (!el) return;
      if (el.type === 'checkbox') {
        el.checked = !!Number(d[k] || 0);
      } else if (d[k] !== null && d[k] !== undefined) {
        el.value = d[k];
      }
    });
  }
  function data(form) { return formData(form, { includeUnchecked: true }); }
  global.closeModal = function (id) { document.getElementById(id).classList.remove('active'); };
  global.toggleAll = function (cb, scope) {
    document.querySelectorAll(scope + ' tbody input[type="checkbox"]').forEach(function (c) {
      c.checked = cb.checked;
      c.indeterminate = false;
    });
    if (scope === '#tab-files') global.syncDriveBatchUI();
    else if (global.syUpdateBatchCounts) global.syUpdateBatchCounts();
  };

  function applyDriveBatchCount() {
    var panel = document.getElementById('tab-files');
    if (!panel) return;
    var bar = panel.querySelector('.batch-bar');
    if (!bar) return;
    var files = Array.prototype.slice.call(panel.querySelectorAll('tbody input.drive-file-chk'));
    var checkedFiles = files.filter(function (c) { return c.checked; }).length;
    var sel = bar.querySelector('.batch-selected');
    if (sel) sel.textContent = checkedFiles > 0 ? ('· 已选 ' + checkedFiles + ' 个文件') : '';
    var master = bar.querySelector('input[type="checkbox"]');
    if (master) {
      master.checked = files.length > 0 && checkedFiles === files.length;
      master.indeterminate = checkedFiles > 0 && checkedFiles < files.length;
    }
  }

  global.syncDriveBatchUI = function () {
    applyDriveBatchCount();
    setTimeout(applyDriveBatchCount, 12);
  };

  global.syncDriveGroupCheckbox = function (gid) {
    if (!gid) { global.syncDriveBatchUI(); return; }
    var colChk = document.querySelector('#tab-files input.drive-col-chk[data-group="' + gid + '"]');
    var children = Array.prototype.slice.call(document.querySelectorAll('#tab-files input.drive-file-chk[data-group="' + gid + '"]'));
    if (colChk && children.length) {
      var n = children.filter(function (c) { return c.checked; }).length;
      colChk.checked = n === children.length;
      colChk.indeterminate = n > 0 && n < children.length;
    }
    global.syncDriveBatchUI();
  };

  global.toggleDriveCollectionChecks = function (cb) {
    var gid = cb && cb.dataset ? cb.dataset.group : '';
    if (!gid) return;
    cb.indeterminate = false;
    document.querySelectorAll('#tab-files input.drive-file-chk[data-group="' + gid + '"]').forEach(function (c) {
      c.checked = cb.checked;
    });
    global.syncDriveBatchUI();
  };

  function syncDriveExpandAllBtn() {
    var btn = document.getElementById('drive-expand-all');
    if (!btn) return;
    var groups = Array.prototype.slice.call(document.querySelectorAll('#tab-files tr.drive-col-group'));
    if (!groups.length) return;
    var allOpen = groups.every(function (g) { return g.classList.contains('is-expanded'); });
    btn.innerHTML = allOpen
      ? '<i class="ph ph-arrows-in-line-vertical"></i> 全部收起'
      : '<i class="ph ph-arrows-out-line-vertical"></i> 全部展开';
  }

  function setDriveGroupExpanded(tr, open) {
    if (!tr) return;
    var gid = tr.dataset.group || '';
    tr.classList.toggle('is-expanded', open);
    var toggle = tr.querySelector('.drive-col-toggle');
    if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    var btn = tr.querySelector('.drive-col-expand-btn');
    if (btn) {
      var cnt = btn.dataset.count || '';
      btn.textContent = (open ? '收起' : '展开') + (cnt ? (' (' + cnt + ')') : '');
    }
    if (gid) {
      document.querySelectorAll('#tab-files tr.drive-col-child[data-group="' + gid + '"]').forEach(function (row) {
        row.classList.toggle('hidden', !open);
      });
    }
  }

  global.toggleDriveCollection = function (gid) {
    var tr = document.querySelector('#tab-files tr.drive-col-group[data-group="' + gid + '"]');
    if (!tr) return;
    setDriveGroupExpanded(tr, !tr.classList.contains('is-expanded'));
    syncDriveExpandAllBtn();
    global.syncDriveBatchUI();
  };

  global.toggleAllDriveCollections = function () {
    var groups = Array.prototype.slice.call(document.querySelectorAll('#tab-files tr.drive-col-group'));
    if (!groups.length) return;
    var open = !groups.every(function (g) { return g.classList.contains('is-expanded'); });
    groups.forEach(function (g) { setDriveGroupExpanded(g, open); });
    syncDriveExpandAllBtn();
    global.syncDriveBatchUI();
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { syncDriveExpandAllBtn(); applyDriveBatchCount(); });
  } else {
    syncDriveExpandAllBtn();
    applyDriveBatchCount();
  }

  /* 分类 */
  global.openCategory = function (btn) {
    var f = document.getElementById('cat-form'); f.reset(); f.id.value = '';
    if (btn) fill(f, JSON.parse(btn.closest('tr').dataset.json));
    document.getElementById('cat-modal-title').textContent = btn ? '编辑网盘分类' : '新增网盘分类';
    document.getElementById('edit-category-modal').classList.add('active');
  };
  global.saveCategory = function (f) { apiPost(U.driveCatSave, data(f)).then(reload); return false; };
  global.deleteCats = function (ids) {
    syConfirm({ title: '删除分类', msg: '确定删除分类吗？其下的文件会变为「未分类」。', okText: '删除', danger: true }).then(function (yes) {
      if (yes) apiPost(U.driveCatDelete, { ids: ids }).then(reload);
    });
  };
  global.batchDeleteDriveCategories = function () { var ids = checked('#tab-category'); if (!ids.length) { showToast('请先勾选分类'); return; } global.deleteCats(ids.join(',')); };

  /* 文件 */
  var drivePreviewSeq = 0;
  function mdNodes() {
    return {
      box: document.getElementById('drive-md-box'),
      ta: document.getElementById('file-desc-md'),
      preview: document.getElementById('file-desc-preview'),
      btn: document.getElementById('drive-md-preview-btn'),
      count: document.getElementById('drive-md-count')
    };
  }
  function syncDriveMdCount() {
    var n = mdNodes();
    if (!n.ta || !n.count) return;
    n.count.textContent = (n.ta.value ? n.ta.value.length : 0) + ' / ' + (n.ta.getAttribute('maxlength') || 5000);
  }
  global.syncDriveMdCount = syncDriveMdCount;

  function setDriveMdPreview(on) {
    var n = mdNodes();
    if (!n.box || !n.ta || !n.preview || !n.btn) return;
    n.box.classList.toggle('is-preview', on);
    n.ta.classList.toggle('hidden', on);
    n.preview.classList.toggle('hidden', !on);
    n.btn.classList.toggle('is-active', on);
    n.btn.innerHTML = on ? '<i class="ph ph-pencil-simple"></i> 编辑' : '<i class="ph ph-eye"></i> 预览';
    if (!on) n.ta.focus();
  }

  function replaceRange(ta, s, e, text, selStartOffset, selEndOffset) {
    var v = ta.value;
    ta.value = v.slice(0, s) + text + v.slice(e);
    ta.focus();
    ta.selectionStart = s + selStartOffset;
    ta.selectionEnd = s + selEndOffset;
    syncDriveMdCount();
  }

  function wrapDriveMd(ta, before, after, placeholder) {
    var s = ta.selectionStart, e = ta.selectionEnd;
    var sel = ta.value.slice(s, e) || placeholder;
    replaceRange(ta, s, e, before + sel + after, before.length, before.length + sel.length);
  }

  function prefixDriveLines(ta, ordered) {
    var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
    var ls = v.lastIndexOf('\n', Math.max(0, s - 1)) + 1;
    if (s === 0) ls = 0;
    var le = v.indexOf('\n', e);
    if (le < 0) le = v.length;
    var block = v.slice(ls, le), lines = block.split('\n');
    var out = lines.map(function (line, idx) {
      return (ordered ? ((idx + 1) + '. ') : ordered === null ? '> ' : '- ') + line;
    }).join('\n');
    replaceRange(ta, ls, le, out, 0, out.length);
  }

  function cycleDriveHeading(ta) {
    var s = ta.selectionStart, v = ta.value;
    var ls = s === 0 ? 0 : v.lastIndexOf('\n', s - 1) + 1;
    var le = v.indexOf('\n', s);
    if (le < 0) le = v.length;
    var line = v.slice(ls, le), next = line, delta = 0;
    if (/^###\s+/.test(line)) { next = line.replace(/^###\s+/, ''); delta = -(line.length - next.length); }
    else if (/^##\s+/.test(line)) { next = '#' + line; delta = 1; }
    else if (/^#\s+/.test(line)) { next = '#' + line; delta = 1; }
    else { next = '## ' + line; delta = 3; }
    var pos = Math.max(0, (s - ls) + delta);
    replaceRange(ta, ls, le, next, pos, pos);
  }

  global.driveMdFmt = function (type) {
    var n = mdNodes();
    if (!n.ta) return;
    if (n.box && n.box.classList.contains('is-preview')) setDriveMdPreview(false);
    var ta = n.ta;
    if (type === 'bold') return wrapDriveMd(ta, '**', '**', '加粗文字');
    if (type === 'italic') return wrapDriveMd(ta, '*', '*', '斜体文字');
    if (type === 'heading') return cycleDriveHeading(ta);
    if (type === 'quote') return prefixDriveLines(ta, null);
    if (type === 'list') return prefixDriveLines(ta, false);
    if (type === 'ol') return prefixDriveLines(ta, true);
    if (type === 'code') {
      var s = ta.selectionStart, needLead = s > 0 && ta.value.charAt(s - 1) !== '\n';
      return wrapDriveMd(ta, (needLead ? '\n' : '') + '```\n', '\n```\n', '代码或命令内容');
    }
    if (type === 'link') {
      var start = ta.selectionStart, end = ta.selectionEnd, sel = ta.value.slice(start, end);
      global.syPrompt({
        title: '插入链接',
        msg: sel ? ('链接文字：「' + sel + '」\n请输入目标网址：') : '请输入链接地址（如 https://...）：',
        value: 'https://',
        placeholder: 'https://example.com',
        okText: '插入'
      }).then(function (url) {
        if (!url || url === 'https://') return;
        var label = (sel || '链接文字').replace(/[\[\]]/g, '');
        var mdText = '[' + label + '](' + url + ')';
        if (sel) replaceRange(ta, start, end, mdText, mdText.length, mdText.length);
        else replaceRange(ta, start, end, mdText, 1, 1 + label.length);
      });
    }
  };

  global.toggleDriveMdPreview = function () {
    var n = mdNodes();
    if (!n.box || !n.ta || !n.preview) return;
    if (n.box.classList.contains('is-preview')) {
      setDriveMdPreview(false);
      return;
    }
    setDriveMdPreview(true);
    n.preview.scrollTop = 0;
    if (!n.ta.value.trim()) {
      n.preview.innerHTML = '<p style="color:#8f8576">（空白内容）</p>';
      return;
    }
    n.preview.innerHTML = '<p style="color:#8f8576">正在生成预览...</p>';
    var seq = ++drivePreviewSeq;
    apiPost((U && U.postPreview) || (global.SY && SY.api && SY.api.postPreview), { editor: 'md', content: n.ta.value }).then(function (res) {
      if (seq !== drivePreviewSeq || !n.box.classList.contains('is-preview')) return;
      if (!res || !res.ok) {
        setDriveMdPreview(false);
        return;
      }
      n.preview.innerHTML = res.html || '<p style="color:#8f8576">（空白内容）</p>';
    });
  };

  global.updateCollectionDatalist = function (mode) {
    var sel = document.getElementById(mode === 'edit' ? 'edit-category' : 'upload-category');
    var dl = document.getElementById(mode === 'edit' ? 'edit-collection-list' : 'upload-collection-list');
    if (!sel || !dl) return;
    var map = global.SY_DRIVE_COLLECTIONS || {};
    var list = map[String(sel.value || '0')] || [];
    dl.innerHTML = '';
    list.forEach(function (name) {
      var opt = document.createElement('option');
      opt.value = name;
      dl.appendChild(opt);
    });
  };

  global.editFile = function (btn) {
    var d = JSON.parse(btn.closest('tr').dataset.json), f = document.getElementById('file-form');
    f.reset(); fill(f, d);
    global.updateCollectionDatalist('edit');
    drivePreviewSeq++;
    setDriveMdPreview(false);
    syncDriveMdCount();
    document.getElementById('file-info').textContent = '存储：' + (d.storage || '—') + ' · 路径：' + d.path + ' · ' + d.size + ' · ' + (d.mime || '');
    document.getElementById('edit-file-modal').classList.add('active');
  };
  global.saveFile = function (f) { apiPost(U.driveFileSave, data(f)).then(reload); return false; };
  global.toggleDriveHidden = function (id, btn) {
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    apiPost(U.driveFileToggleHidden, { id: id }).then(function (r) {
      btn.disabled = false;
      if (!r || !r.ok) {
        showToast((r && r.msg) || '切换失败', 'err');
        return;
      }
      var rawHidden = (r.data && r.data.is_hidden !== undefined) ? r.data.is_hidden : r.is_hidden;
      var hidden = !!Number(rawHidden || 0);
      var tr = btn.closest('tr');
      if (tr) {
        tr.classList.toggle('is-drive-hidden', hidden);
        tr.dataset.hidden = hidden ? '1' : '0';
        try {
          var rowJson = JSON.parse(tr.dataset.json || '{}');
          rowJson.is_hidden = hidden ? 1 : 0;
          tr.dataset.json = JSON.stringify(rowJson);
        } catch (e) {}
        var badge = tr.querySelector('.drive-hidden-badge');
        if (badge) badge.classList.toggle('hidden', !hidden);
        var gid = tr.dataset.group || '';
        if (gid) {
          var groupRow = document.querySelector('#tab-files tr.drive-col-group[data-group="' + gid + '"]');
          if (groupRow) {
            var hiddenCount = document.querySelectorAll('#tab-files tr.drive-col-child[data-group="' + gid + '"][data-hidden="1"]').length;
            var titleRow = groupRow.querySelector('.drive-title-row');
            var gBadge = titleRow ? titleRow.querySelector('.drive-hidden-badge') : null;
            if (hiddenCount > 0 && titleRow) {
              if (!gBadge) {
                gBadge = document.createElement('span');
                gBadge.className = 'drive-hidden-badge';
                titleRow.appendChild(gBadge);
              }
              gBadge.innerHTML = '<i class="ph ph-eye-slash"></i> ' + hiddenCount + ' 隐藏';
              gBadge.classList.remove('hidden');
            } else if (gBadge) {
              gBadge.classList.add('hidden');
            }
          }
        }
      }
      btn.classList.toggle('is-hidden', hidden);
      btn.title = hidden ? '当前已隐藏，点击恢复前台显示' : '点击在前台隐藏此文件';
      btn.setAttribute('aria-label', hidden ? '恢复前台显示' : '在前台隐藏');
      btn.innerHTML = '<i class="ph ' + (hidden ? 'ph-eye-slash' : 'ph-eye') + '"></i>';
      showToast(r.msg || (hidden ? '已设为隐藏' : '已恢复显示'));
    }, function () {
      btn.disabled = false;
      showToast('网络请求失败', 'err');
    });
  };
  global.deleteFiles = function (ids) {
    syConfirm({
      title: '删除文件记录',
      msg: '确定删除选中的文件记录与相关评论吗？默认仅移除数据库记录。',
      checkboxLabel: '同时删除存储桶中的源文件（谨慎：将永久移除未被引用的物理文件）',
      okText: '确定删除',
      danger: true
    }).then(function (res) {
      if (res && res.confirmed) {
        apiPost(U.driveFileDelete, { ids: ids, delete_source: res.checked ? '1' : '0' }).then(reload);
      }
    });
  };
  global.batchDeleteDriveFiles = function () { var ids = checked('#tab-files'); if (!ids.length) { showToast('请先勾选文件'); return; } global.deleteFiles(ids.join(',')); };
  global.batchMove = function () {
    var ids = checked('#tab-files');
    if (!ids.length) { showToast('请先勾选文件'); return; }
    var hint = document.getElementById('move-count-hint');
    if (hint) hint.textContent = '已选中 ' + ids.length + ' 个文件，请选择目标分类：';
    document.getElementById('move-modal').classList.add('active');
  };
  global.doMove = function () { apiPost(U.driveFileMove, { ids: checked('#tab-files').join(','), category_id: document.getElementById('move-target').value }).then(reload); };

  /* ---------- 上传（选完/拖入即自动开始上传） ---------- */
  var queue = [], running = false;
  function updateRetryBtn() {
    var btn = document.getElementById('upload-start');
    if (!btn) return;
    var hasErr = !running && queue.some(function (q) { return q.state === 'error'; });
    btn.classList.toggle('hidden', !hasErr);
    btn.disabled = running;
  }
  function normDir(p) {
    var s = String(p || '/').replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
    return s ? ('/' + s + '/') : '/';
  }
  function getDriveCatPath(sel) {
    var base = normDir(ROOT);
    if (!sel || sel.selectedIndex < 0) return base;
    var opt = sel.options[sel.selectedIndex];
    var sub = (opt && opt.dataset && opt.dataset.path) ? opt.dataset.path : '';
    return normDir(base + sub.replace(/^\/+/, ''));
  }
  function renderLocalDriveCatMeta(catSel) {
    var opt = catSel && catSel.options[catSel.selectedIndex];
    var hint = document.getElementById('upload-perm-hint');
    if (hint && opt) hint.innerHTML = opt.dataset.vis === 'private'
      ? '<i class="ph ph-lock text-[#8b3a3a]"></i> 继承分类：私有（仅自己可见）'
      : '<i class="ph ph-globe-hemisphere-east text-[#4a6b65]"></i> 继承分类：公开';
    var pathEl = document.getElementById('upload-path');
    if (pathEl) pathEl.textContent = getDriveCatPath(catSel);
    global.updateCollectionDatalist('upload');
  }
  global.updateUploadDrivePath = function () {
    var s = document.getElementById('upload-category');
    renderLocalDriveCatMeta(s);
    var impCat = document.getElementById('drive-import-cat');
    if (s && impCat && impCat.value !== s.value) {
      impCat.value = s.value;
      global.syncDriveImportCollections();
    }
    if (browseState.sid && browseState.sid === browseState.boundSid) {
      var nextPath = getDriveCatPath(s);
      if (nextPath !== browseState.path) {
        browseState.path = nextPath;
        browseState.loaded = false;
      }
    }
  };
  var browseState = {
    sid: (global.SY_DRIVE_BROWSE && global.SY_DRIVE_BROWSE.boundStorageId) || 0,
    boundSid: (global.SY_DRIVE_BROWSE && global.SY_DRIVE_BROWSE.boundStorageId) || 0,
    defaultRoot: (global.SY_DRIVE_BROWSE && global.SY_DRIVE_BROWSE.root) || '/',
    path: (global.SY_DRIVE_BROWSE && global.SY_DRIVE_BROWSE.root) || '/',
    loaded: false,
    importing: false,
    autoFilledCol: '',
    dirItems: [],
    fileItems: [],
    sortKey: 'name',
    sortDir: 'asc'
  };
  function renderBreadcrumbs(boxId, path, onClick) {
    var box = document.getElementById(boxId);
    if (!box) return;
    box.innerHTML = '';
    var rootBtn = document.createElement('button');
    rootBtn.type = 'button';
    rootBtn.className = 'sp-crumb-btn';
    rootBtn.textContent = '/ 根目录';
    rootBtn.onclick = function () { onClick('/'); };
    box.appendChild(rootBtn);
    var segs = String(path || '/').split('/').filter(Boolean);
    var acc = '/';
    segs.forEach(function (seg) {
      acc += seg + '/';
      var sep = document.createElement('span');
      sep.className = 'sp-crumb-sep';
      sep.textContent = '/';
      box.appendChild(sep);
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'sp-crumb-btn';
      b.textContent = seg;
      (function (targetPath) { b.onclick = function () { onClick(targetPath); }; })(acc);
      box.appendChild(b);
    });
  }
  function updateDriveImportSelectionUI() {
    var chks = document.querySelectorAll('#drive-browse-tbody input.sp-item-chk:checked');
    var dirs = 0, files = 0, firstDirName = '';
    chks.forEach(function (c) {
      if (c.dataset.type === 'dir') {
        dirs++;
        if (!firstDirName) firstDirName = c.dataset.name || '';
      } else {
        files++;
      }
    });
    var colInp = document.getElementById('drive-import-collection');
    if (colInp) {
      if (dirs === 1 && (colInp.value.trim() === '' || colInp.value === browseState.autoFilledCol)) {
        colInp.value = firstDirName;
        browseState.autoFilledCol = firstDirName;
      } else if (dirs === 0 && colInp.value === browseState.autoFilledCol && browseState.autoFilledCol !== '') {
        colInp.value = '';
        browseState.autoFilledCol = '';
      }
    }
    var info = document.getElementById('drive-import-selinfo');
    if (info) {
      var parts = [];
      if (dirs) parts.push(dirs + ' 个文件夹（将递归转为合集）');
      if (files) parts.push(files + ' 个文件');
      info.textContent = parts.length ? ('已选：' + parts.join('、')) : '未选择项目';
    }
  }
  global.syncDriveImportCollections = function () {
    var sel = document.getElementById('drive-import-cat');
    var dl = document.getElementById('drive-import-collection-list');
    if (!sel || !dl) return;
    var map = global.SY_DRIVE_COLLECTIONS || {};
    var list = map[String(sel.value || '0')] || [];
    dl.innerHTML = '';
    list.forEach(function (name) {
      var opt = document.createElement('option');
      opt.value = name;
      dl.appendChild(opt);
    });
  };
  var KIND_LABELS = {
    image: '图片',
    video: '视频',
    audio: '音频',
    doc: '文档',
    archive: '压缩包',
    font: '字体',
    text: '文本'
  };
  function formatBrowseFileType(f) {
    var kindLabel = KIND_LABELS[f.kind] || '文件';
    var ext = f.ext ? String(f.ext).toUpperCase() : '';
    return ext ? (kindLabel + ' · ' + ext) : kindLabel;
  }
  function cmpNaturalName(a, b) {
    return String(a || '').localeCompare(String(b || ''), 'zh-CN', { numeric: true, sensitivity: 'base' });
  }
  function cmpBrowseTime(a, b) {
    var ta = String(a || '');
    var tb = String(b || '');
    if (ta === tb) return 0;
    if (!ta) return 1;
    if (!tb) return -1;
    return ta < tb ? -1 : 1;
  }
  function sortBrowseArray(list, key, dir, isDir) {
    var factor = dir === 'desc' ? -1 : 1;
    return list.slice().sort(function (a, b) {
      var cmp = 0;
      if (isDir) {
        cmp = key === 'time' ? cmpBrowseTime(a.modified, b.modified) : cmpNaturalName(a.name, b.name);
        if (cmp === 0) cmp = cmpNaturalName(a.name, b.name);
        return (key === 'name' || key === 'time') ? (cmp * factor) : cmp;
      }
      if (key === 'name') {
        cmp = cmpNaturalName(a.name, b.name);
      } else if (key === 'type') {
        cmp = cmpNaturalName(formatBrowseFileType(a), formatBrowseFileType(b));
      } else if (key === 'size') {
        cmp = Number(a.size || 0) - Number(b.size || 0);
      } else if (key === 'time') {
        cmp = cmpBrowseTime(a.modified, b.modified);
      }
      if (cmp === 0) cmp = cmpNaturalName(a.name, b.name);
      return cmp * factor;
    });
  }
  function syncDriveSortHeaders() {
    document.querySelectorAll('#drive-pane-storage th.sp-th-sort').forEach(function (th) {
      var active = th.dataset.sort === browseState.sortKey;
      th.classList.toggle('is-sort-asc', active && browseState.sortDir === 'asc');
      th.classList.toggle('is-sort-desc', active && browseState.sortDir === 'desc');
      var ico = th.querySelector('.sp-sort-ico');
      if (ico) {
        ico.className = 'ph ' + (active ? (browseState.sortDir === 'asc' ? 'ph-caret-up' : 'ph-caret-down') : 'ph-caret-up-down') + ' sp-sort-ico';
      }
    });
  }
  function renderDriveBrowseTable(preserveChecked) {
    var tbody = document.getElementById('drive-browse-tbody');
    if (!tbody) return;
    var checkedMap = {};
    if (preserveChecked) {
      tbody.querySelectorAll('input.sp-item-chk:checked').forEach(function (c) {
        checkedMap[(c.dataset.type || '') + '|' + (c.dataset.path || '')] = true;
      });
    }
    syncDriveSortHeaders();
    var dirs = sortBrowseArray(browseState.dirItems || [], browseState.sortKey, browseState.sortDir, true);
    var files = sortBrowseArray(browseState.fileItems || [], browseState.sortKey, browseState.sortDir, false);
    if (!dirs.length && !files.length) {
      tbody.innerHTML = '<tr><td colspan="6" class="sp-empty">此目录为空</td></tr>';
      updateDriveImportSelectionUI();
      return;
    }
    tbody.innerHTML = '';
    dirs.forEach(function (d) {
      var tr = document.createElement('tr');
      tr.innerHTML =
        '<td class="sp-col-chk"><input type="checkbox" class="sp-item-chk" data-type="dir"></td>' +
        '<td><button type="button" class="storage-dir-link"><i class="ph ph-folder"></i><span></span></button></td>' +
        '<td class="sp-col-type">文件夹</td>' +
        '<td class="sp-col-size">—</td>' +
        '<td class="sp-col-time"></td>' +
        '<td class="sp-col-stat"><span class="sp-badge sp-badge-wait">可转合集</span></td>';
      var chk = tr.querySelector('.sp-item-chk');
      chk.dataset.path = d.path;
      chk.dataset.name = d.name;
      if (preserveChecked && checkedMap['dir|' + d.path]) chk.checked = true;
      chk.addEventListener('change', updateDriveImportSelectionUI);
      tr.querySelector('.storage-dir-link span').textContent = d.name + '/';
      tr.querySelector('.storage-dir-link').onclick = function () { global.driveBrowseDir(d.path); };
      tr.querySelector('.sp-col-time').textContent = d.modified || '—';
      tbody.appendChild(tr);
    });
    files.forEach(function (f) {
      var tr = document.createElement('tr');
      if (f.imported) tr.className = 'is-imported';
      else if (f.denied) tr.className = 'is-denied';
      var statHtml = f.imported
        ? '<span class="sp-badge sp-badge-done">已入库</span>'
        : (f.denied ? '<span class="sp-badge sp-badge-deny">禁止导入</span>' : '<span class="sp-badge sp-badge-wait">待认领</span>');
      tr.innerHTML =
        '<td class="sp-col-chk"><input type="checkbox" class="sp-item-chk" data-type="file"></td>' +
        '<td><span class="sp-file-name"><i class="ph ' + escHtml(f.icon || 'ph-file') + '"></i><span></span></span></td>' +
        '<td class="sp-col-type"></td>' +
        '<td class="sp-col-size"></td>' +
        '<td class="sp-col-time"></td>' +
        '<td class="sp-col-stat">' + statHtml + '</td>';
      var chk = tr.querySelector('.sp-item-chk');
      chk.dataset.path = f.path;
      chk.dataset.name = f.name;
      chk.dataset.size = String(f.size || 0);
      if (f.imported || f.denied) chk.disabled = true;
      else {
        if (preserveChecked && checkedMap['file|' + f.path]) chk.checked = true;
        chk.addEventListener('change', updateDriveImportSelectionUI);
      }
      tr.querySelector('.sp-file-name span').textContent = f.name;
      tr.querySelector('.sp-col-type').textContent = formatBrowseFileType(f);
      tr.querySelector('.sp-col-size').textContent = f.size_human || '0 B';
      tr.querySelector('.sp-col-time').textContent = f.modified || '—';
      tbody.appendChild(tr);
    });
    var allChk = document.getElementById('drive-browse-all');
    if (allChk) {
      var avail = Array.prototype.slice.call(tbody.querySelectorAll('input.sp-item-chk[data-type="file"]:not(:disabled)'));
      allChk.checked = avail.length > 0 && avail.every(function (c) { return c.checked; });
    }
    updateDriveImportSelectionUI();
  }
  global.sortDriveBrowse = function (key) {
    if (!key) return;
    if (browseState.sortKey === key) {
      browseState.sortDir = browseState.sortDir === 'asc' ? 'desc' : 'asc';
    } else {
      browseState.sortKey = key;
      browseState.sortDir = (key === 'size' || key === 'time') ? 'desc' : 'asc';
    }
    if (browseState.loaded) renderDriveBrowseTable(true);
    else syncDriveSortHeaders();
  };
  global.driveBrowseDir = function (dir) {
    var sel = document.getElementById('drive-browse-storage');
    var sid = sel ? Number(sel.value || 0) : browseState.sid;
    browseState.sid = sid;
    if (!sid) {
      document.getElementById('drive-browse-tbody').innerHTML = '<tr><td colspan="6" class="sp-empty">请先在「系统设置 → 存储设置」配置存储实例</td></tr>';
      return;
    }
    var tbody = document.getElementById('drive-browse-tbody');
    tbody.innerHTML = '<tr><td colspan="6" class="sp-empty">正在读取存储目录...</td></tr>';
    var allChk = document.getElementById('drive-browse-all');
    if (allChk) allChk.checked = false;
    apiPost(U.storageBrowse, { storage_id: sid, path: normDir(dir), biz: 'drive', _t: Date.now() }).then(function (r) {
      if (!r || !r.ok) {
        var failPath = normDir(dir);
        browseState.path = failPath;
        browseState.dirItems = [];
        browseState.fileItems = [];
        renderBreadcrumbs('drive-browse-crumbs', failPath, global.driveBrowseDir);
        var upBtnFail = document.getElementById('drive-browse-up');
        if (upBtnFail) upBtnFail.disabled = failPath === '/';
        tbody.innerHTML = '<tr><td colspan="6" class="sp-empty">' + escHtml((r && r.msg) || '读取失败') + '</td></tr>';
        updateDriveImportSelectionUI();
        return;
      }
      browseState.loaded = true;
      browseState.path = r.path || '/';
      browseState.dirItems = r.dir_items || [];
      browseState.fileItems = r.file_items || [];
      renderBreadcrumbs('drive-browse-crumbs', browseState.path, global.driveBrowseDir);
      var upBtn = document.getElementById('drive-browse-up');
      if (upBtn) upBtn.disabled = browseState.path === '/';
      renderDriveBrowseTable(false);
    });
  };
  global.driveBrowseUp = function () {
    if (browseState.path === '/') { showToast('已在存储根目录'); return; }
    var parent = browseState.path.replace(/[^\/]+\/$/, '') || '/';
    global.driveBrowseDir(parent);
  };
  global.onDriveImportCatChange = function () {
    var impCat = document.getElementById('drive-import-cat');
    var topCat = document.getElementById('upload-category');
    if (impCat && topCat && topCat.value !== impCat.value) {
      topCat.value = impCat.value;
      renderLocalDriveCatMeta(topCat);
    }
    global.syncDriveImportCollections();
    if (browseState.sid && browseState.sid === browseState.boundSid) {
      var targetPath = getDriveCatPath(impCat || topCat);
      if (targetPath !== browseState.path || !browseState.loaded) {
        global.driveBrowseDir(targetPath);
      }
    }
  };
  global.onDriveStorageChange = function () {
    var sel = document.getElementById('drive-browse-storage');
    var sid = sel ? Number(sel.value || 0) : 0;
    browseState.sid = sid;
    var impCat = document.getElementById('drive-import-cat');
    var topCat = document.getElementById('upload-category');
    var startPath = (sid && sid === browseState.boundSid) ? getDriveCatPath(impCat || topCat) : '/';
    global.driveBrowseDir(startPath);
  };
  global.toggleDriveBrowseAll = function (cb) {
    document.querySelectorAll('#drive-browse-tbody input.sp-item-chk:not(:disabled)').forEach(function (c) {
      if (c.dataset.type === 'file') c.checked = cb.checked;
    });
    updateDriveImportSelectionUI();
  };
  global.switchDriveUploadTab = function (mode, btn) {
    document.querySelectorAll('#upload-modal .sub-tab-btn').forEach(function (b) {
      b.classList.toggle('active', btn ? b === btn : b.dataset.upmode === mode);
    });
    var localPane = document.getElementById('drive-pane-local');
    var stPane = document.getElementById('drive-pane-storage');
    if (localPane) localPane.classList.toggle('hidden', mode !== 'local');
    if (stPane) stPane.classList.toggle('hidden', mode !== 'storage');
    if (mode === 'storage') {
      var topCat = document.getElementById('upload-category');
      var impCat = document.getElementById('drive-import-cat');
      if (topCat && impCat && impCat.value !== topCat.value) {
        impCat.value = topCat.value;
      }
      global.syncDriveImportCollections();
      if (!browseState.loaded) {
        var initPath = (browseState.sid && browseState.sid === browseState.boundSid)
          ? getDriveCatPath(impCat || topCat)
          : (browseState.path || '/');
        global.driveBrowseDir(initPath);
      }
    }
  };
  global.submitDriveImport = function () {
    if (browseState.importing) return;
    var chks = Array.prototype.slice.call(document.querySelectorAll('#drive-browse-tbody input.sp-item-chk:checked'));
    if (!chks.length) { showToast('请先勾选要入库的文件或文件夹'); return; }
    var dirs = [], files = [];
    chks.forEach(function (c) {
      if (c.dataset.type === 'dir') dirs.push({ path: c.dataset.path, name: c.dataset.name });
      else files.push({ path: c.dataset.path, size: Number(c.dataset.size || 0) });
    });
    var catId = document.getElementById('drive-import-cat').value || '0';
    var colVal = (document.getElementById('drive-import-collection').value || '').trim();
    var btn = document.getElementById('drive-import-btn');
    browseState.importing = true;
    if (btn) btn.disabled = true;

    var tasks = [];
    if (files.length) {
      tasks.push(function () {
        return apiPost(U.driveImportFiles, {
          storage_id: browseState.sid,
          category_id: catId,
          collection: colVal,
          items: JSON.stringify(files)
        });
      });
    }
    dirs.forEach(function (d) {
      tasks.push(function () {
        return apiPost(U.driveImportDir, {
          storage_id: browseState.sid,
          category_id: catId,
          dir: d.path,
          collection: dirs.length === 1 ? colVal : ''
        });
      });
    });

    var imported = 0, skipped = 0, denied = 0, errMsg = '';
    (function run(i) {
      if (i >= tasks.length) {
        browseState.importing = false;
        if (btn) btn.disabled = false;
        if (errMsg && imported === 0 && skipped === 0) {
          showToast(errMsg);
          return;
        }
        var summary = '入库完成：新增 ' + imported + ' 个'
          + (skipped ? '，跳过已入库 ' + skipped + ' 个' : '')
          + (denied ? '，拦截高危 ' + denied + ' 个' : '');
        showToast(summary, 3500);
        if (imported > 0) {
          browseState.didImport = true;
          global.driveBrowseDir(browseState.path);
        }
        return;
      }
      tasks[i]().then(function (r) {
        if (r && r.ok) {
          imported += Number(r.imported || 0);
          skipped += Number(r.skipped || 0);
          denied += Number(r.denied || 0);
        } else {
          errMsg = (r && r.msg) || '导入失败';
        }
        run(i + 1);
      });
    })(0);
  };

  global.openUploadModal = function () {
    queue = []; running = false; render(); updateRetryBtn();
    var stSel = document.getElementById('drive-browse-storage');
    var defaultSid = browseState.boundSid || (stSel ? Number(stSel.value || 0) : 0);
    if (stSel && defaultSid) stSel.value = String(defaultSid);
    browseState.sid = defaultSid;
    var topCat = document.getElementById('upload-category');
    var impCat = document.getElementById('drive-import-cat');
    if (topCat && impCat) impCat.value = topCat.value;
    browseState.loaded = false;
    browseState.didImport = false;
    browseState.autoFilledCol = '';
    browseState.path = getDriveCatPath(topCat || impCat);
    global.updateUploadDrivePath();
    global.syncDriveImportCollections();
    var colInp = document.getElementById('drive-import-collection');
    if (colInp) colInp.value = '';
    global.switchDriveUploadTab('local');
    document.getElementById('upload-modal').classList.add('active');
  };
  global.closeUploadModal = function () {
    var finish = function () {
      closeModal('upload-modal');
      if (browseState.didImport || queue.some(function (q) { return q.state === 'done'; })) location.reload();
    };
    if (!running && !browseState.importing) { finish(); return; }
    syConfirm({ title: '中断操作', msg: '还有文件正在上传或导入，关闭会中断任务，确定关闭吗？', okText: '关闭', danger: true }).then(function (yes) {
      if (yes) finish();
    });
  };
  global.queueFiles = function (files) {
    var added = 0;
    Array.prototype.forEach.call(files, function (f) { queue.push({ file: f, state: 'wait', pct: 0 }); added++; });
    render();
    if (added) global.startFileUpload(false);
  };
  function human(n) { var u = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0; while (n >= 1024 && i < 4) { n /= 1024; i++; } return (i ? n.toFixed(n < 10 ? 1 : 0) : n) + ' ' + u[i]; }
  function render() {
    var box = document.getElementById('upload-queue'); box.innerHTML = '';
    queue.forEach(function (q) {
      var row = document.createElement('div'); row.className = 'upload-row upload-' + q.state;
      var n = document.createElement('span'); n.className = 'upload-name'; n.textContent = q.file.name + '（' + human(q.file.size) + '）';
      var s = document.createElement('span'); s.className = 'upload-state';
      s.textContent = { wait: '等待', uploading: (q.direct ? '直传 ' : '上传中 ') + q.pct + '%', done: '完成', error: q.msg || '失败' }[q.state];
      var b = document.createElement('span'); b.className = 'upload-bar'; b.style.width = (q.state === 'done' ? 100 : q.pct) + '%';
      row.appendChild(n); row.appendChild(s); row.appendChild(b); box.appendChild(row);
    });
  }
  function xhr(method, url, body, headers, onPct) {
    return new Promise(function (resolve) {
      var x = new XMLHttpRequest(); x.open(method, url);
      Object.keys(headers || {}).forEach(function (k) { x.setRequestHeader(k, headers[k]); });
      if (x.upload && onPct) x.upload.onprogress = function (e) { if (e.lengthComputable) onPct(e.loaded, e.total); };
      x.onload = function () { resolve(x); }; x.onerror = function () { resolve(null); };
      x.send(body);
    });
  }
  function normalUpload(q, meta) {
    var fd = new FormData();
    Object.keys(meta).forEach(function (k) { fd.append(k, meta[k]); });
    fd.append('file', q.file);
    return xhr('POST', U.driveUpload, fd, { 'X-CSRF-Token': SY.csrf, 'Accept': 'application/json' }, function (l, t) { q.pct = Math.round(l / t * 100); render(); })
      .then(function (x) {
        if (!x) return { ok: false, msg: '网络错误' };
        try { return JSON.parse(x.responseText); } catch (e) { return { ok: false, msg: '服务器返回异常（' + x.status + '），文件可能超过了上传上限' }; }
      });
  }
  /* S3 分片直传：每片 PUT 到签名地址，收集 ETag，最后通知网站合并
     注意：S3 / R2 的跨域（CORS）规则需要允许本站域名的 PUT，并暴露 ETag 响应头，README 有配置示例 */
  function directUpload(q, meta, init) {
    var chunk = init.chunk, n = init.urls.length, etags = new Array(n), loaded = new Array(n).fill(0);
    q.direct = true;
    function part(i) {
      if (i >= n) return Promise.resolve(true);
      var blob = q.file.slice(i * chunk, Math.min(q.file.size, (i + 1) * chunk));
      var attempt = function (tries) {
        return xhr('PUT', init.urls[i], blob, {}, function (l) { loaded[i] = l; q.pct = Math.min(99, Math.round(loaded.reduce(function (a, b) { return a + b; }, 0) / q.file.size * 100)); render(); })
          .then(function (x) {
            if (x && x.status === 200 && x.getResponseHeader('ETag')) { etags[i] = x.getResponseHeader('ETag'); return part(i + 1); }
            if (tries < 3) return attempt(tries + 1);
            throw new Error(x && x.status === 200 ? '读不到 ETag，请检查存储的 CORS 是否暴露 ETag 头' : '第 ' + (i + 1) + ' 片上传失败' + (x ? '（HTTP ' + x.status + '）' : '，可能是存储的 CORS 跨域规则没有配置'));
          });
      };
      return attempt(1);
    }
    return part(0).then(function () {
      return apiPost(U.driveMpDone, { token: init.token, etags: JSON.stringify(etags) });
    }).catch(function (e) {
      apiPost(U.driveMpAbort, { token: init.token });
      return { ok: false, msg: e.message };
    });
  }
  global.startFileUpload = function (retryFailed) {
    if (retryFailed) {
      queue.forEach(function (q) { if (q.state === 'error') { q.state = 'wait'; q.pct = 0; q.msg = ''; } });
      render();
    }
    if (running) return;
    var first = queue.find(function (q) { return q.state === 'wait'; });
    if (!first) { if (retryFailed) showToast('没有需要重试的文件'); updateRetryBtn(); return; }
    var meta = data(document.getElementById('upload-form'));
    running = true;
    updateRetryBtn();
    (function next() {
      var q = queue.find(function (it) { return it.state === 'wait'; });
      if (!q) {
        running = false;
        updateRetryBtn();
        var ok = queue.filter(function (it) { return it.state === 'done'; }).length;
        var fail = queue.filter(function (it) { return it.state === 'error'; }).length;
        showToast('上传完成：成功 ' + ok + ' 个' + (fail ? '，失败 ' + fail + ' 个（可点重试）' : ''));
        return;
      }
      q.state = 'uploading'; q.pct = 0; render();
      apiPost(U.driveMpInit, { name: q.file.name, size: q.file.size, mime: q.file.type || 'application/octet-stream', category_id: meta.category_id, collection: meta.collection || '', description: meta.description })
        .then(function (init) {
          if (!init.ok) return init;
          if (init.direct) return directUpload(q, meta, init);
          if (q.file.size > SY.maxUpload) return { ok: false, msg: '超过服务器上传上限 ' + human(SY.maxUpload) };
          return normalUpload(q, meta);
        })
        .then(function (r) { q.state = r.ok ? 'done' : 'error'; q.msg = r.msg; q.pct = r.ok ? 100 : q.pct; render(); next(); });
    })();
  };
  var drop = document.getElementById('file-drop');
  if (drop) {
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('drag-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('drag-over'); }); });
    drop.addEventListener('drop', function (e) { global.queueFiles(e.dataTransfer.files); });
  }
  global.addEventListener('beforeunload', function (e) { if (running) { e.preventDefault(); e.returnValue = ''; } });
})(window);
