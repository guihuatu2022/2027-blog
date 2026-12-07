/* 留言管理 页面脚本（接入数据库） */
(function (global) {
  var U = SY.api;
  function ids() {
    return Array.prototype.map.call(document.querySelectorAll('#message-list .msg-checkbox:checked'), function (c) { return c.value; });
  }
  function reloadAfter(res) { syReload(res, 500); }
  function idOf(btn) { return btn.closest('.stat-card').getAttribute('data-id'); }

  global.toggleAllCheckboxes = function (cb) {
    document.querySelectorAll('#message-list .msg-checkbox').forEach(function (c) { c.checked = cb.checked; });
    if (global.syUpdateBatchCounts) global.syUpdateBatchCounts();
  };
  global.batchOp = function (op) {
    var list = ids();
    if (!list.length) { showToast('请先勾选'); return; }
    if (op !== 'delete') { apiPost(U.commentBatch, { op: op, ids: list.join(',') }).then(reloadAfter); return; }
    syConfirm({ title: '批量删除留言', msg: '确定删除选中的 ' + list.length + ' 条吗？其下的回复会一起删除。', okText: '确定删除', danger: true }).then(function (yes) {
      if (yes) apiPost(U.commentBatch, { op: op, ids: list.join(',') }).then(reloadAfter);
    });
  };
  global.oneOp = function (btn, op) {
    var id = idOf(btn);
    if (op !== 'delete') { apiPost(U.commentBatch, { op: op, ids: id }).then(reloadAfter); return; }
    syConfirm({ title: '删除留言', msg: '确定要删除这条吗？其下的回复会一起删除。', okText: '删除', danger: true }).then(function (yes) {
      if (yes) apiPost(U.commentBatch, { op: op, ids: id }).then(reloadAfter);
    });
  };
  global.blockOne = function (btn, what) {
    var id = idOf(btn);
    syConfirm({ title: '加入黑名单', msg: '拉黑后，这个 ' + (what === 'email' ? '邮箱' : 'IP') + ' 以后的留言会被直接拦截，这一条也会标为垃圾。确定吗？', okText: '确定拉黑', danger: true }).then(function (yes) {
      if (yes) apiPost(U.commentBlock, { id: id, what: what }).then(reloadAfter);
    });
  };
  global.toggleReplyArea = function (btn) {
    var area = btn.closest('.stat-card').querySelector('.reply-area');
    area.classList.toggle('hidden');
    if (!area.classList.contains('hidden')) area.querySelector('textarea').focus();
  };
  global.sendReply = function (btn) {
    var ta = btn.parentElement.querySelector('textarea');
    if (!ta.value.trim()) { showToast('请输入回复内容'); return; }
    btn.disabled = true;
    apiPost(U.commentReply, { id: idOf(btn), content: ta.value }).then(function (res) { btn.disabled = false; reloadAfter(res); });
  };

  /* 主人寄语 */
  global.editHostMessage = function () { document.getElementById('host-message-modal').classList.add('active'); };
  global.closeHostMessageModal = function () { document.getElementById('host-message-modal').classList.remove('active'); };
  global.saveHostMessage = function () {
    apiPost(U.commentSettings, {
      host_message: document.getElementById('host-message-text').value,
      host_signature: document.getElementById('host-signature').value
    }).then(reloadAfter);
  };
})(window);

/* 评论设置（审核、验证题、黑名单、邮件通知） */
function saveCommentSettings(form) {
  var data = {};
  Array.prototype.forEach.call(form.elements, function (el) {
    if (!el.name || el.disabled) return;
    if ((el.type === 'radio' || el.type === 'checkbox') && !el.checked) return;
    data[el.name] = el.value;
  });
  var btn = form.querySelector('button[type="submit"]'); if (btn) btn.disabled = true;
  apiPost(SY.api.commentSettings, data).then(function (r) {
    if (btn) btn.disabled = false;
    showToast(r.msg);
    if (r.ok) document.getElementById('comment-settings-modal').classList.remove('active');
  });
  return false;
}
function testMail(btn) {
  var form = btn && btn.closest ? btn.closest('form') : null;
  var payload = {};
  if (form) {
    ['mail_to', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from'].forEach(function (k) {
      if (form[k]) payload[k] = form[k].value;
    });
  }
  var oldHtml = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<i class="ph ph-spinner animate-spin"></i> 发送中...';
  apiPost(SY.api.mailTest, payload).then(function (r) {
    btn.disabled = false;
    btn.innerHTML = oldHtml;
    showToast((r && r.msg) || '测试完成', r && r.ok ? 3500 : 4500);
  });
}
if (typeof window.closeModal !== 'function') { window.closeModal = function (id) { document.getElementById(id).classList.remove('active'); }; }
