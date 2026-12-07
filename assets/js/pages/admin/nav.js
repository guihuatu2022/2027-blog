/* 导航管理 页面脚本 */
(function (global) {
  var U = SY.api;
  function reload(r) { syReload(r, 600); }
  function checked(scope) { return Array.prototype.map.call(document.querySelectorAll(scope + ' tbody input[type="checkbox"]:checked'), function (c) { return c.value; }); }
  function fill(form, d) { Object.keys(d).forEach(function (k) { if (form[k] && form[k].type !== 'checkbox' && d[k] !== null && d[k] !== undefined) form[k].value = d[k]; }); }
  function data(form) { return formData(form); }
  global.closeModal = function (id) { document.getElementById(id).classList.remove('active'); };
  global.toggleAll = function (cb, scope) {
    document.querySelectorAll(scope + ' tbody input[type="checkbox"]').forEach(function (c) { if (c.closest('tr').style.display !== 'none') c.checked = cb.checked; });
    if (global.syUpdateBatchCounts) global.syUpdateBatchCounts();
  };

  global.openCat = function (btn) {
    var f = document.getElementById('cat-form'); f.reset(); f.id.value = ''; f.slug.value = '';
    if (btn) fill(f, JSON.parse(btn.closest('tr').dataset.json));
    document.getElementById('cat-modal-title').textContent = btn ? '编辑导航分类' : '新增导航分类';
    document.getElementById('edit-nav-cat-modal').classList.add('active');
  };
  global.saveCat = function (f) { apiPost(U.navCatSave, data(f)).then(function (r) { showToast(r.msg); if (r.ok) setTimeout(function () { location.href = U.navUrl + (U.navUrl.indexOf('?') > -1 ? '&' : '?') + 'tab=cat'; }, 600); }); return false; };
  global.deleteCats = function (ids) {
    syConfirm({ title: '删除分类', msg: '确定删除分类吗？其下好站会变为「未分类」。', okText: '删除', danger: true }).then(function (yes) {
      if (yes) apiPost(U.navCatDelete, { ids: ids }).then(reload);
    });
  };
  global.batchDeleteNavCats = function () { var ids = checked('#tab-cat'); if (!ids.length) { showToast('请先勾选分类'); return; } global.deleteCats(ids.join(',')); };

  global.toggleIconPicker = function (forceOpen) {
    var box = document.getElementById('icon-picker');
    var btn = document.getElementById('icon-picker-toggle');
    if (!box) return;
    var open = typeof forceOpen === 'boolean' ? forceOpen : box.classList.contains('hidden');
    box.classList.toggle('hidden', !open);
    if (btn) {
      var ic = btn.querySelector('i');
      var txt = btn.querySelector('span');
      if (ic) ic.className = 'ph ' + (open ? 'ph-caret-up' : 'ph-caret-down');
      if (txt) txt.textContent = open ? '收起' : '展开选择';
    }
  };
  global.pickIcon = function (btn) {
    document.querySelectorAll('#icon-picker .icon-opt').forEach(function (b) { b.classList.toggle('active', b === btn); });
    document.getElementById('site-form').icon.value = btn.dataset.icon;
    var prev = document.getElementById('site-icon-preview');
    if (prev) prev.className = 'ph ' + (btn.dataset.icon || 'ph-globe-simple');
  };
  global.openSite = function (btn) {
    var f = document.getElementById('site-form'); f.reset(); f.id.value = ''; f.icon.value = 'ph-globe-simple';
    if (btn) fill(f, JSON.parse(btn.closest('tr').dataset.json));
    var cur = document.querySelector('#icon-picker .icon-opt[data-icon="' + f.icon.value + '"]');
    if (cur) global.pickIcon(cur);
    else {
      var prev = document.getElementById('site-icon-preview');
      if (prev) prev.className = 'ph ' + (f.icon.value || 'ph-globe-simple');
    }
    global.toggleIconPicker(false);
    document.getElementById('site-modal-title').textContent = btn ? '编辑好站' : '添加好站';
    document.getElementById('site-modal').classList.add('active');
  };
  global.saveSite = function (f) {
    var b = f.querySelector('button[type="submit"]'); b.disabled = true;
    apiPost(U.navSiteSave, data(f)).then(function (r) { b.disabled = false; reload(r); });
    return false;
  };
  global.deleteSites = function (ids) {
    syConfirm({ title: '删除好站', msg: '确定删除选中的好站吗？', okText: '删除', danger: true }).then(function (yes) {
      if (yes) apiPost(U.navSiteDelete, { ids: ids }).then(reload);
    });
  };
  global.batchDeleteNavSites = function () { var ids = checked('#tab-site'); if (!ids.length) { showToast('请先勾选好站'); return; } global.deleteSites(ids.join(',')); };
  global.batchMoveNavSites = function () {
    var ids = checked('#tab-site');
    if (!ids.length) { showToast('请先勾选好站'); return; }
    var hint = document.getElementById('move-count-hint');
    if (hint) hint.textContent = '已选中 ' + ids.length + ' 个好站，请选择目标分类：';
    document.getElementById('move-modal').classList.add('active');
  };
  global.doMove = function () { apiPost(U.navSiteMove, { ids: checked('#tab-site').join(','), category_id: document.getElementById('move-target').value }).then(reload); };
  global.filterSites = function () {
    var cat = document.getElementById('site-filter-cat').value, q = document.getElementById('site-filter-q').value.trim().toLowerCase();
    var rows = document.querySelectorAll('#site-tbody tr[data-id]'), shown = 0;
    rows.forEach(function (tr) {
      var show = (cat === 'all' || tr.dataset.cat === cat) && (!q || (tr.dataset.search || '').indexOf(q) > -1);
      tr.style.display = show ? '' : 'none';
      if (show) shown++;
    });
    var emptyRow = document.getElementById('site-filter-empty');
    if (emptyRow) emptyRow.classList.toggle('hidden', rows.length === 0 || shown > 0);
    var resetBtn = document.getElementById('site-filter-reset');
    if (resetBtn) resetBtn.classList.toggle('hidden', cat === 'all' && !q);
    if (global.syUpdateBatchCounts) global.syUpdateBatchCounts();
  };
  global.resetSiteFilter = function () {
    document.getElementById('site-filter-cat').value = 'all';
    document.getElementById('site-filter-q').value = '';
    if (global.sySyncSelects) global.sySyncSelects();
    global.filterSites();
  };

  /* 拖拽排序（只在同一分类内有意义，保存时按当前顺序重排可见的行） */
  var tbody = document.getElementById('site-tbody'), drag = null;
  if (tbody) {
    tbody.addEventListener('dragstart', function (e) { drag = e.target.closest('tr'); if (drag) drag.classList.add('dragging'); });
    tbody.addEventListener('dragover', function (e) {
      e.preventDefault();
      var over = e.target.closest('tr');
      if (!drag || !over || over === drag || over.dataset.cat !== drag.dataset.cat) return;
      var r = over.getBoundingClientRect();
      tbody.insertBefore(drag, e.clientY - r.top > r.height / 2 ? over.nextSibling : over);
    });
    tbody.addEventListener('dragend', function () {
      if (!drag) return;
      var cat = drag.dataset.cat; drag.classList.remove('dragging'); drag = null;
      var ids = Array.prototype.map.call(tbody.querySelectorAll('tr[data-cat="' + cat + '"]'), function (tr) { return tr.dataset.id; });
      apiPost(U.navSiteSort, { ids: ids.join(',') }).then(function (r) { showToast(r.msg); });
    });
  }
})(window);
