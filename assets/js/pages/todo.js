/**
 * 我的待办：整条点击办结 · 0.5秒悬停气泡 · 期限编辑弹窗 · 多维统计复盘与 Excel 导出
 */
(function () {
  var IS_ADMIN = document.body.classList.contains('is-admin');
  var board = document.getElementById('todo-board');
  if (!board) return;

  var popover = document.getElementById('todo-note-popover');
  var popTitle = popover ? popover.querySelector('.todo-note-popover-title') : null;
  var popMeta = popover ? popover.querySelector('.todo-note-popover-meta') : null;
  var popBody = popover ? popover.querySelector('.todo-note-popover-body') : null;

  var hoverTimer = null;
  var hoverTarget = null;
  var pinnedId = 0;

  var draggingEl = null;
  var lastDragEndAt = 0;

  var esc = window.escHtml;

  function showToastMsg(msg) {
    if (typeof showToast === 'function') showToast(msg);
  }

  function clearHoverTimer() {
    if (hoverTimer) {
      clearTimeout(hoverTimer);
      hoverTimer = null;
    }
    hoverTarget = null;
  }

  function hidePopover(force) {
    if (!popover) return;
    if (!force && pinnedId > 0) return;
    clearHoverTimer();
    pinnedId = 0;
    document.querySelectorAll('.todo-note-badge.is-active').forEach(function (b) {
      b.classList.remove('is-active');
    });
    popover.classList.add('hidden');
  }

  function buildPopoverMeta(el) {
    var parts = [];
    var isLong = el.getAttribute('data-long') === '1';
    var due = el.getAttribute('data-due') || '';
    var done = el.getAttribute('data-done') === '1';
    var doneAt = el.getAttribute('data-done-at') || '';
    var createdAt = el.getAttribute('data-created-at') || '';
    if (isLong || !due) parts.push('期限：长期');
    else parts.push('约定办结：' + due);
    if (done && doneAt) parts.push('办结于 ' + doneAt);
    else if (createdAt) parts.push('建于 ' + createdAt);
    return parts.join(' · ');
  }

  function positionPopover(anchorEl) {
    if (!popover || !anchorEl) return;
    popover.classList.remove('hidden');
    var rect = anchorEl.getBoundingClientRect();
    var popRect = popover.getBoundingClientRect();
    var vw = window.innerWidth;
    var vh = window.innerHeight;
    var left = Math.max(12, Math.min(rect.left + 12, vw - popRect.width - 12));
    var top = rect.top - popRect.height - 8;
    if (top < 12) {
      top = Math.min(vh - popRect.height - 12, rect.bottom + 8);
    }
    popover.style.left = Math.round(left) + 'px';
    popover.style.top = Math.round(top) + 'px';
  }

  function openPopoverForItem(el, pin) {
    if (!popover || !el) return;
    var note = el.getAttribute('data-note') || '';
    if (!note) return;
    popTitle.textContent = el.getAttribute('data-text') || '';
    popMeta.textContent = buildPopoverMeta(el);
    popBody.textContent = note;
    if (pin) {
      pinnedId = parseInt(el.getAttribute('data-id') || '0', 10) || 0;
      document.querySelectorAll('.todo-note-badge.is-active').forEach(function (b) {
        b.classList.remove('is-active');
      });
      var badge = el.querySelector('.todo-note-badge');
      if (badge) badge.classList.add('is-active');
    }
    positionPopover(el);
  }

  /* ---------- 备注气泡交互：桌面端悬停满 0.5 秒弹出 + 点击「详」锁定弹出 ---------- */
  board.addEventListener('pointerenter', function (e) {
    if (e.pointerType && e.pointerType !== 'mouse') return;
    var item = e.target.closest ? e.target.closest('.todo-item.has-note') : null;
    if (!item) return;
    if (pinnedId > 0) return;
    if (hoverTarget === item) return;
    clearHoverTimer();
    hoverTarget = item;
    hoverTimer = setTimeout(function () {
      if (hoverTarget === item && document.body.contains(item) && !pinnedId) {
        openPopoverForItem(item, false);
      }
    }, 500);
  }, true);

  board.addEventListener('pointerleave', function (e) {
    var item = e.target.closest ? e.target.closest('.todo-item') : null;
    if (!item || item !== hoverTarget) return;
    var rel = e.relatedTarget;
    if (rel && (item.contains(rel) || (popover && popover.contains(rel)))) return;
    hidePopover(false);
  }, true);

  if (popover) {
    popover.addEventListener('mouseleave', function (e) {
      if (pinnedId > 0) return;
      var rel = e.relatedTarget;
      if (hoverTarget && rel && hoverTarget.contains(rel)) return;
      hidePopover(false);
    });
  }

  document.addEventListener('click', function (e) {
    if (!popover || popover.classList.contains('hidden')) return;
    if (popover.contains(e.target)) return;
    if (e.target.closest && e.target.closest('.todo-note-badge')) return;
    hidePopover(true);
  });

  window.addEventListener('scroll', function () {
    if (!pinnedId) hidePopover(false);
  }, true);

  /* ---------- 卡片渲染与象限列表辅助 ---------- */
  function createTodoElement(item) {
    var el = document.createElement('div');
    el.className = 'todo-item'
      + (item.done ? ' done' : '')
      + (item.has_note ? ' has-note' : '')
      + (IS_ADMIN ? '' : ' is-readonly');
    el.setAttribute('data-id', String(item.id));
    el.setAttribute('data-quadrant', String(item.quadrant));
    el.setAttribute('data-done', item.done ? '1' : '0');
    el.setAttribute('data-text', item.text || '');
    el.setAttribute('data-note', item.note || '');
    el.setAttribute('data-long', item.is_long_term ? '1' : '0');
    el.setAttribute('data-due', item.due_date || '');
    el.setAttribute('data-done-at', item.done_at || '');
    el.setAttribute('data-created-at', item.created_at || '');
    el.setAttribute('draggable', IS_ADMIN ? 'true' : 'false');

    var html = '<span class="todo-check" aria-hidden="true"></span>'
      + '<span class="todo-text">' + esc(item.text || '') + '</span>';
    if (item.has_note) {
      html += '<button type="button" class="todo-note-badge" aria-label="查看备注" title="点击查看备注">详</button>';
    }
    html += '<span class="todo-deadline todo-deadline-' + esc(item.badge_kind || 'long') + '" title="' + esc(item.badge_title || '') + '">' + esc(item.badge_text || '长期') + '</span>';
    if (IS_ADMIN) {
      html += '<span class="todo-actions">'
        + '<button type="button" class="todo-act-btn todo-edit-btn" title="修改">改</button>'
        + '<button type="button" class="todo-act-btn todo-del-btn" title="删除">删</button>'
        + '</span>';
    }
    el.innerHTML = html;
    return el;
  }

  function refreshEmptyHint(listEl) {
    if (!listEl) return;
    var emptyEl = listEl.querySelector('.todo-empty');
    if (!emptyEl) return;
    var hideDone = board.classList.contains('hide-done');
    var count = listEl.querySelectorAll(hideDone ? '.todo-item:not(.done)' : '.todo-item').length;
    emptyEl.classList.toggle('hidden', count > 0);
  }

  var toggleDoneBtn = document.getElementById('btn-toggle-done');
  if (toggleDoneBtn) {
    toggleDoneBtn.addEventListener('click', function () {
      var hiding = board.classList.toggle('hide-done');
      toggleDoneBtn.classList.toggle('is-active', hiding);
      toggleDoneBtn.setAttribute('aria-pressed', hiding ? 'true' : 'false');
      var icon = toggleDoneBtn.querySelector('i');
      var label = toggleDoneBtn.querySelector('span');
      if (icon) icon.className = hiding ? 'ph ph-eye' : 'ph ph-eye-slash';
      if (label) label.textContent = hiding ? '显示已办' : '隐藏已办';
      board.querySelectorAll('.todo-list').forEach(refreshEmptyHint);
    });
  }

  function placeItemInQuadrant(item, replaceEl) {
    var listEl = board.querySelector('.todo-list[data-quadrant="' + item.quadrant + '"]');
    if (!listEl) return;
    var newEl = createTodoElement(item);
    if (replaceEl && replaceEl.parentNode === listEl) {
      listEl.replaceChild(newEl, replaceEl);
    } else {
      if (replaceEl && replaceEl.parentNode) {
        var oldList = replaceEl.parentNode;
        replaceEl.parentNode.removeChild(replaceEl);
        refreshEmptyHint(oldList);
      }
      var emptyHint = listEl.querySelector('.todo-empty');
      if (item.done) {
        listEl.insertBefore(newEl, emptyHint || null);
      } else {
        var firstDone = listEl.querySelector('.todo-item.done');
        listEl.insertBefore(newEl, firstDone || emptyHint || null);
      }
    }
    refreshEmptyHint(listEl);
    if (typeof updateQuadrantCounts === 'function') updateQuadrantCounts();
  }

  function reorderDoneGrouping(listEl, movedEl, isDone) {
    var emptyHint = listEl.querySelector('.todo-empty');
    if (isDone) {
      listEl.insertBefore(movedEl, emptyHint || null);
    } else {
      var firstDone = listEl.querySelector('.todo-item.done');
      if (firstDone && firstDone !== movedEl) {
        listEl.insertBefore(movedEl, firstDone);
      } else {
        var items = listEl.querySelectorAll('.todo-item:not(.done)');
        var lastUndone = items.length ? items[items.length - 1] : null;
        if (lastUndone && lastUndone !== movedEl) {
          listEl.insertBefore(movedEl, lastUndone.nextSibling);
        }
      }
    }
  }

  /* ---------- 点击卡片事件委托（点击整条办结 / 点「详」/「改」/「删」） ---------- */
  board.addEventListener('click', function (e) {
    var noteBtn = e.target.closest ? e.target.closest('.todo-note-badge') : null;
    if (noteBtn) {
      e.stopPropagation();
      var noteItem = noteBtn.closest('.todo-item');
      var id = parseInt(noteItem.getAttribute('data-id') || '0', 10) || 0;
      if (pinnedId === id && popover && !popover.classList.contains('hidden')) {
        hidePopover(true);
      } else {
        openPopoverForItem(noteItem, true);
      }
      return;
    }

    if (!IS_ADMIN) return;

    var addBtn = e.target.closest ? e.target.closest('.q-add-btn') : null;
    if (addBtn) {
      hidePopover(true);
      openEditModal({
        id: 0,
        quadrant: parseInt(addBtn.getAttribute('data-quadrant') || '1', 10) || 1,
        text: '',
        note: '',
        is_long_term: 1,
        due_date: ''
      });
      return;
    }

    var itemEl = e.target.closest ? e.target.closest('.todo-item') : null;
    if (!itemEl) return;

    if (e.target.closest('.todo-edit-btn')) {
      e.stopPropagation();
      hidePopover(true);
      openEditModal({
        id: parseInt(itemEl.getAttribute('data-id') || '0', 10) || 0,
        quadrant: parseInt(itemEl.getAttribute('data-quadrant') || '1', 10) || 1,
        text: itemEl.getAttribute('data-text') || '',
        note: itemEl.getAttribute('data-note') || '',
        is_long_term: itemEl.getAttribute('data-long') === '1' ? 1 : 0,
        due_date: itemEl.getAttribute('data-due') || ''
      });
      return;
    }

    if (e.target.closest('.todo-del-btn')) {
      e.stopPropagation();
      hidePopover(true);
      softDeleteItem(itemEl);
      return;
    }

    if (e.target.closest('.todo-actions')) return;
    if (Date.now() - lastDragEndAt < 250) return;

    // 点击待办框任意其余区域：切换办结状态并记录/清空办结时间
    hidePopover(true);
    toggleTodoDone(itemEl);
  });

  function toggleTodoDone(itemEl) {
    var id = parseInt(itemEl.getAttribute('data-id') || '0', 10) || 0;
    if (!id) return;
    var curDone = itemEl.getAttribute('data-done') === '1';
    var nextDone = curDone ? 0 : 1;

    apiPost(SY.api.todoSave, { id: id, done: nextDone }).then(function (r) {
      if (!r || !r.ok || !r.item) {
        showToastMsg((r && r.msg) || '操作失败');
        return;
      }
      var listEl = itemEl.parentNode;
      var newEl = createTodoElement(r.item);
      listEl.replaceChild(newEl, itemEl);
      reorderDoneGrouping(listEl, newEl, r.item.done === 1);
      refreshEmptyHint(listEl);
      if (typeof updateQuadrantCounts === 'function') updateQuadrantCounts();
      if (IS_ADMIN) saveBoardOrderQuietly();
    });
  }

  function softDeleteItem(itemEl) {
    var id = parseInt(itemEl.getAttribute('data-id') || '0', 10) || 0;
    if (!id) return;
    var title = itemEl.getAttribute('data-text') || '该事项';
    if (!confirm('确定删除「' + title + '」吗？（可在统计报表的软删除记录中恢复）')) return;
    apiPost(SY.api.todoDelete, { ids: String(id) }).then(function (r) {
      if (!r || !r.ok) {
        showToastMsg((r && r.msg) || '删除失败');
        return;
      }
      var listEl = itemEl.parentNode;
      itemEl.remove();
      refreshEmptyHint(listEl);
      if (typeof updateQuadrantCounts === 'function') updateQuadrantCounts();
      showToastMsg('已移入软删除记录');
      if (reportModal && !reportModal.classList.contains('hidden')) {
        loadReport();
      }
    });
  }

  /* ---------- 四象限拖拽排序与跨象限调整 ---------- */
  function saveBoardOrderQuietly() {
    var payload = {};
    for (var q = 1; q <= 4; q++) {
      var listEl = board.querySelector('.todo-list[data-quadrant="' + q + '"]');
      var ids = [];
      if (listEl) {
        listEl.querySelectorAll('.todo-item').forEach(function (el) {
          var id = el.getAttribute('data-id');
          if (id) ids.push(id);
        });
      }
      payload['q' + q] = ids.join(',');
    }
    apiPost(SY.api.todoSort, payload);
  }

  if (IS_ADMIN) {
    board.addEventListener('dragstart', function (e) {
      var item = e.target.closest ? e.target.closest('.todo-item') : null;
      if (!item) return;
      hidePopover(true);
      draggingEl = item;
      item.classList.add('dragging');
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', item.getAttribute('data-id') || ''); } catch (_) {}
      }
    });

    board.addEventListener('dragend', function () {
      if (draggingEl) draggingEl.classList.remove('dragging');
      draggingEl = null;
      lastDragEndAt = Date.now();
    });

    board.addEventListener('dragover', function (e) {
      if (!draggingEl) return;
      var cell = e.target.closest ? e.target.closest('.quadrant-cell') : null;
      if (!cell) return;
      e.preventDefault();
      var listEl = cell.querySelector('.todo-list');
      if (!listEl) return;
      var siblings = Array.prototype.slice.call(listEl.querySelectorAll('.todo-item:not(.dragging)'));
      var after = null;
      for (var i = 0; i < siblings.length; i++) {
        var box = siblings[i].getBoundingClientRect();
        if (e.clientY < box.top + box.height / 2) {
          after = siblings[i];
          break;
        }
      }
      var emptyHint = listEl.querySelector('.todo-empty');
      listEl.insertBefore(draggingEl, after || emptyHint || null);
    });

    board.addEventListener('drop', function (e) {
      if (!draggingEl) return;
      e.preventDefault();
      var listEl = draggingEl.closest('.todo-list');
      if (listEl) {
        var q = listEl.getAttribute('data-quadrant');
        if (q) draggingEl.setAttribute('data-quadrant', q);
      }
      board.querySelectorAll('.todo-list').forEach(refreshEmptyHint);
      if (typeof updateQuadrantCounts === 'function') updateQuadrantCounts();
      saveBoardOrderQuietly();
    });
  }

  /* ---------- 新增 / 编辑弹窗 ---------- */
  var editModal = document.getElementById('todo-edit-modal');
  var editHeading = document.getElementById('todo-edit-heading');
  var editForm = document.getElementById('todo-edit-form');
  var fId = document.getElementById('todo-f-id');
  var fText = document.getElementById('todo-f-text');
  var fQuad = document.getElementById('todo-f-quadrant');
  var fDue = document.getElementById('todo-f-due');
  var fNote = document.getElementById('todo-f-note');
  var dueWrap = document.getElementById('todo-due-wrap');

  function syncTermVisibility() {
    if (!editForm) return;
    var checked = editForm.querySelector('input[name="todo_term"]:checked');
    var isDated = checked && checked.value === 'dated';
    if (dueWrap) dueWrap.classList.toggle('hidden', !isDated);
    if (isDated && !fDue.value) {
      fDue.value = offsetDateString(0);
    }
  }

  function offsetDateString(days) {
    var d = new Date();
    d.setDate(d.getDate() + days);
    var m = String(d.getMonth() + 1).padStart(2, '0');
    var day = String(d.getDate()).padStart(2, '0');
    return d.getFullYear() + '-' + m + '-' + day;
  }

  function openEditModal(data) {
    if (!editModal) return;
    var id = parseInt(data.id || 0, 10) || 0;
    editHeading.textContent = id > 0 ? '修改待办' : '添入待办';
    fId.value = String(id);
    fText.value = data.text || '';
    fQuad.value = String(data.quadrant || 1);
    fNote.value = data.note || '';

    var isLong = !data.due_date || data.is_long_term === 1;
    var targetRadio = editForm.querySelector('input[name="todo_term"][value="' + (isLong ? 'long' : 'dated') + '"]');
    if (targetRadio) targetRadio.checked = true;
    fDue.value = data.due_date || '';
    syncTermVisibility();

    editModal.classList.remove('hidden');
    setTimeout(function () { fText.focus(); }, 60);
  }

  function closeEditModal() {
    if (editModal) editModal.classList.add('hidden');
  }

  if (editModal) {
    editForm.querySelectorAll('input[name="todo_term"]').forEach(function (radio) {
      radio.addEventListener('change', syncTermVisibility);
    });

    editForm.querySelectorAll('.todo-quick-date').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var off = parseInt(btn.getAttribute('data-offset') || '0', 10) || 0;
        fDue.value = offsetDateString(off);
      });
    });

    document.getElementById('todo-edit-close').addEventListener('click', closeEditModal);
    document.getElementById('todo-edit-cancel').addEventListener('click', closeEditModal);
    editModal.addEventListener('click', function (e) {
      if (e.target === editModal) closeEditModal();
    });

    editForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var text = fText.value.trim();
      if (!text) {
        showToastMsg('请写下要做的事');
        fText.focus();
        return;
      }
      var termEl = editForm.querySelector('input[name="todo_term"]:checked');
      var isLong = !termEl || termEl.value === 'long';
      var dueVal = isLong ? '' : (fDue.value || '').trim();
      if (!isLong && !dueVal) {
        showToastMsg('请选择约定办结日期，或改选长期事项');
        fDue.focus();
        return;
      }

      var id = parseInt(fId.value || '0', 10) || 0;
      var payload = {
        id: id,
        quadrant: parseInt(fQuad.value || '1', 10) || 1,
        text: text,
        note: fNote.value.trim(),
        is_long_term: isLong ? 1 : 0,
        due_date: dueVal
      };

      var submitBtn = document.getElementById('todo-edit-submit');
      submitBtn.disabled = true;
      apiPost(SY.api.todoSave, payload).then(function (r) {
        submitBtn.disabled = false;
        if (!r || !r.ok || !r.item) {
          showToastMsg((r && r.msg) || '保存失败');
          return;
        }
        var existing = id > 0 ? board.querySelector('.todo-item[data-id="' + id + '"]') : null;
        placeItemInQuadrant(r.item, existing);
        closeEditModal();
        showToastMsg(id > 0 ? '已更新' : '已添入待办');
        if (reportModal && !reportModal.classList.contains('hidden')) {
          loadReport();
        }
      });
    });
  }

  /* ---------- 统计复盘报表弹窗与 Excel 导出 ---------- */
  var reportModal = document.getElementById('todo-report-modal');
  var reportBtn = document.getElementById('btn-todo-report');
  var rPeriodTabs = document.getElementById('report-period-tabs');
  var rYear = document.getElementById('report-year');
  var rQuad = document.getElementById('report-quadrant');
  var rStatus = document.getElementById('report-status');
  var rKeyword = document.getElementById('report-q');
  var rKpi = document.getElementById('report-kpi-strip');
  var rYearlyBody = document.getElementById('report-yearly-body');
  var rDetailBody = document.getElementById('report-detail-body');
  var rDetailCount = document.getElementById('report-detail-count');
  var rExportBtn = document.getElementById('report-export-btn');

  var currentPeriod = 'all';
  var searchTimer = null;

  function getReportFilters() {
    return {
      period: currentPeriod,
      year: parseInt((rYear && rYear.value) || '0', 10) || 0,
      quadrant: parseInt((rQuad && rQuad.value) || '0', 10) || 0,
      status: (rStatus && rStatus.value) || 'all_valid',
      q: (rKeyword && rKeyword.value.trim()) || ''
    };
  }

  function syncYearDropdown(years, selectedYear) {
    if (!rYear) return;
    var html = '<option value="0">全部年份</option>';
    (years || []).forEach(function (y) {
      html += '<option value="' + y + '"' + (Number(y) === Number(selectedYear) ? ' selected' : '') + '>' + y + '年</option>';
    });
    rYear.innerHTML = html;
  }

  function renderKpis(sum, status) {
    if (!rKpi) return;
    if (status === 'deleted') {
      rKpi.innerHTML =
        '<div class="todo-kpi-card"><div class="todo-kpi-val is-danger">' + (sum.deleted || 0) + '</div><div class="todo-kpi-lbl">软删除记录</div></div>' +
        '<div class="todo-kpi-card"><div class="todo-kpi-val">' + (sum.deleted || 0) + '</div><div class="todo-kpi-lbl">可恢复条目</div></div>' +
        '<div class="todo-kpi-card"><div class="todo-kpi-val">—</div><div class="todo-kpi-lbl">有效总计</div></div>' +
        '<div class="todo-kpi-card"><div class="todo-kpi-val">—</div><div class="todo-kpi-lbl">按期办结</div></div>' +
        '<div class="todo-kpi-card"><div class="todo-kpi-val">—</div><div class="todo-kpi-lbl">未办结</div></div>' +
        '<div class="todo-kpi-card"><div class="todo-kpi-val">—</div><div class="todo-kpi-lbl">当前逾期</div></div>';
      return;
    }
    rKpi.innerHTML =
      '<div class="todo-kpi-card"><div class="todo-kpi-val">' + (sum.total || 0) + '</div><div class="todo-kpi-lbl">当前筛选</div></div>' +
      '<div class="todo-kpi-card"><div class="todo-kpi-val is-ok">' + (sum.done || 0) + ' <small>(' + (sum.rate || 0) + '%)</small></div><div class="todo-kpi-lbl">已办结</div></div>' +
      '<div class="todo-kpi-card"><div class="todo-kpi-val is-ok">' + (sum.done_ontime || 0) + '</div><div class="todo-kpi-lbl">按期办结</div></div>' +
      '<div class="todo-kpi-card"><div class="todo-kpi-val is-warn">' + (sum.done_late || 0) + '</div><div class="todo-kpi-lbl">超时办结</div></div>' +
      '<div class="todo-kpi-card"><div class="todo-kpi-val">' + (sum.pending || 0) + '</div><div class="todo-kpi-lbl">未办结</div></div>' +
      '<div class="todo-kpi-card"><div class="todo-kpi-val is-danger">' + (sum.overdue || 0) + '</div><div class="todo-kpi-lbl">超时事项</div></div>';
  }

  function renderYearlyTable(yearly, selectedYear) {
    if (!rYearlyBody) return;
    if (!yearly || !yearly.length) {
      rYearlyBody.innerHTML = '<tr><td colspan="10" class="todo-table-empty">暂无符合条件的历史记录</td></tr>';
      return;
    }
    var html = '';
    yearly.forEach(function (yr) {
      var sel = Number(yr.year) === Number(selectedYear) ? ' is-selected' : '';
      html += '<tr class="todo-year-row' + sel + '" data-year="' + yr.year + '" title="点击查看 ' + yr.year + ' 年明细">'
        + '<td>' + yr.year + '年</td>'
        + '<td>' + yr.total + '</td>'
        + '<td>' + yr.done + '</td>'
        + '<td>' + yr.done_ontime + '</td>'
        + '<td>' + yr.done_late + '</td>'
        + '<td>' + yr.pending + '</td>'
        + '<td>' + yr.overdue + '</td>'
        + '<td>' + yr.stale + '</td>'
        + '<td>' + yr.rate + '%</td>'
        + '<td>' + yr.deleted + '</td>'
        + '</tr>';
    });
    rYearlyBody.innerHTML = html;
  }

  function renderDetailTable(items) {
    if (!rDetailBody) return;
    if (rDetailCount) rDetailCount.textContent = '（共 ' + (items ? items.length : 0) + ' 条）';
    if (!items || !items.length) {
      rDetailBody.innerHTML = '<tr><td colspan="6" class="todo-table-empty">当前条件下暂无待办记录</td></tr>';
      return;
    }
    var html = '';
    items.forEach(function (it) {
      var dueTxt = it.is_long_term ? '长期事项' : esc(it.due_date || '');
      var times = '建：' + esc(it.created_date || '');
      if (it.done && it.done_at) times += '<br>办：' + esc(it.done_at);
      if (it.is_deleted && it.deleted_at) times += '<br>删：' + esc(it.deleted_at);

      var actionHtml = it.is_deleted
        ? '<button type="button" class="todo-row-btn is-restore" data-action="restore" data-id="' + it.id + '">恢复</button>'
        : '<button type="button" class="todo-row-btn" data-action="edit" data-id="' + it.id + '">编辑</button>';

      html += '<tr>'
        + '<td><span class="todo-q-tag q' + it.quadrant + '">' + esc(it.quadrant_name) + '</span></td>'
        + '<td>'
        +   '<div class="todo-detail-title">' + esc(it.text) + '</div>'
        +   (it.note ? '<div class="todo-detail-note">' + esc(it.note) + '</div>' : '')
        + '</td>'
        + '<td class="whitespace-nowrap">' + dueTxt + '<div class="text-xs text-[#787268]">' + esc(it.badge_text) + '</div></td>'
        + '<td><span class="todo-st-tag ' + esc(it.status_key) + '">' + esc(it.status_label) + '</span></td>'
        + '<td class="todo-time-col">' + times + '</td>'
        + '<td>' + actionHtml + '</td>'
        + '</tr>';
    });
    rDetailBody.innerHTML = html;
  }

  function loadReport() {
    if (!reportModal) return;
    var f = getReportFilters();
    apiPost(SY.api.todoReport, f).then(function (r) {
      if (!r || !r.ok) {
        showToastMsg((r && r.msg) || '统计加载失败');
        return;
      }
      syncYearDropdown(r.years_available, f.year);
      renderKpis(r.summary || {}, f.status);
      renderYearlyTable(r.yearly || [], f.year);
      renderDetailTable(r.items || []);
    });
  }

  function openReportModal() {
    if (!reportModal) return;
    hidePopover(true);
    reportModal.classList.remove('hidden');
    loadReport();
  }

  function closeReportModal() {
    if (reportModal) reportModal.classList.add('hidden');
  }

  if (reportBtn && reportModal) {
    reportBtn.addEventListener('click', openReportModal);
    document.getElementById('todo-report-close').addEventListener('click', closeReportModal);
    reportModal.addEventListener('click', function (e) {
      if (e.target === reportModal) closeReportModal();
    });

    rPeriodTabs.querySelectorAll('.todo-ptab').forEach(function (btn) {
      btn.addEventListener('click', function () {
        currentPeriod = btn.getAttribute('data-period') || 'all';
        rPeriodTabs.querySelectorAll('.todo-ptab').forEach(function (b) {
          b.classList.toggle('active', b === btn);
        });
        if (currentPeriod !== 'all' && rYear) {
          rYear.value = '0';
        }
        loadReport();
      });
    });

    rYear.addEventListener('change', function () {
      if (Number(rYear.value) > 0 && currentPeriod !== 'same_month_past') {
        currentPeriod = 'all';
        rPeriodTabs.querySelectorAll('.todo-ptab').forEach(function (b) {
          b.classList.toggle('active', b.getAttribute('data-period') === 'all');
        });
      }
      loadReport();
    });

    rQuad.addEventListener('change', loadReport);
    rStatus.addEventListener('change', loadReport);
    rKeyword.addEventListener('input', function () {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(loadReport, 260);
    });

    document.getElementById('report-reset-btn').addEventListener('click', function () {
      currentPeriod = 'all';
      rPeriodTabs.querySelectorAll('.todo-ptab').forEach(function (b) {
        b.classList.toggle('active', b.getAttribute('data-period') === 'all');
      });
      rYear.value = '0';
      rQuad.value = '0';
      rStatus.value = 'all_valid';
      rKeyword.value = '';
      loadReport();
    });

    // 点击历年汇总行：下钻当年明细（再次点击取消下钻）
    rYearlyBody.addEventListener('click', function (e) {
      var tr = e.target.closest ? e.target.closest('.todo-year-row') : null;
      if (!tr) return;
      var y = tr.getAttribute('data-year') || '0';
      var next = rYear.value === y ? '0' : y;
      rYear.value = next;
      currentPeriod = 'all';
      rPeriodTabs.querySelectorAll('.todo-ptab').forEach(function (b) {
        b.classList.toggle('active', b.getAttribute('data-period') === 'all');
      });
      loadReport();
    });

    // 明细表行内「恢复」与「编辑」
    rDetailBody.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('.todo-row-btn') : null;
      if (!btn) return;
      var id = parseInt(btn.getAttribute('data-id') || '0', 10) || 0;
      if (!id) return;
      var act = btn.getAttribute('data-action');
      if (act === 'restore') {
        apiPost(SY.api.todoRestore, { ids: String(id) }).then(function (r) {
          if (!r || !r.ok) {
            showToastMsg((r && r.msg) || '恢复失败');
            return;
          }
          if (r.items && r.items.length) {
            r.items.forEach(function (it) {
              placeItemInQuadrant(it, board.querySelector('.todo-item[data-id="' + it.id + '"]'));
            });
          }
          showToastMsg('已恢复到待办看板');
          loadReport();
        });
      } else if (act === 'edit') {
        var card = board.querySelector('.todo-item[data-id="' + id + '"]');
        if (card) {
          openEditModal({
            id: id,
            quadrant: parseInt(card.getAttribute('data-quadrant') || '1', 10) || 1,
            text: card.getAttribute('data-text') || '',
            note: card.getAttribute('data-note') || '',
            is_long_term: card.getAttribute('data-long') === '1' ? 1 : 0,
            due_date: card.getAttribute('data-due') || ''
          });
        }
      }
    });

    // 导出 Excel (.xlsx)
    rExportBtn.addEventListener('click', function () {
      var f = getReportFilters();
      var fd = new FormData();
      fd.append('period', f.period);
      fd.append('year', String(f.year));
      fd.append('quadrant', String(f.quadrant));
      fd.append('status', f.status);
      fd.append('q', f.q);
      fd.append('_token', SY.csrf || '');

      rExportBtn.disabled = true;
      fetch(SY.api.todoExport, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': SY.csrf || '' },
        body: fd
      }).then(function (res) {
        rExportBtn.disabled = false;
        var ct = res.headers.get('content-type') || '';
        if (!res.ok || ct.indexOf('application/json') !== -1) {
          return res.json().then(function (j) {
            throw new Error((j && j.msg) || '导出失败');
          });
        }
        var cd = res.headers.get('content-disposition') || '';
        var fname = '我的待办统计报表.xlsx';
        var m = cd.match(/filename\*=UTF-8''([^;]+)/i);
        if (m && m[1]) {
          try { fname = decodeURIComponent(m[1]); } catch (_) {}
        } else if (ct.indexOf('text/csv') !== -1) {
          fname = '我的待办统计报表.csv';
        }
        return res.blob().then(function (blob) {
          var a = document.createElement('a');
          var objUrl = URL.createObjectURL(blob);
          a.href = objUrl;
          a.download = fname;
          document.body.appendChild(a);
          a.click();
          a.remove();
          setTimeout(function () { URL.revokeObjectURL(objUrl); }, 1500);
        });
      }).catch(function (err) {
        rExportBtn.disabled = false;
        showToastMsg(err.message || '导出失败');
      });
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (editModal && !editModal.classList.contains('hidden')) {
      closeEditModal();
      return;
    }
    if (reportModal && !reportModal.classList.contains('hidden')) {
      closeReportModal();
      return;
    }
    hidePopover(true);
  });
})();
