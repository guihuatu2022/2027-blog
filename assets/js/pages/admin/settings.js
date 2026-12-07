/* 系统设置 页面脚本 */
function toggleSecretField(btn) {
  var wrap = btn && btn.closest('.secret-input-wrap');
  var inp = wrap ? wrap.querySelector('input') : null;
  if (!inp) return;
  var show = inp.type === 'password';
  inp.type = show ? 'text' : 'password';
  var icon = btn.querySelector('i');
  if (icon) icon.className = show ? 'ph ph-eye-slash' : 'ph ph-eye';
}

function switchSubTab(btn, id) {
  var bar = btn && btn.parentElement;
  var scope = bar && bar.parentElement;
  if (!bar || !scope) return;
  bar.querySelectorAll('.sub-tab-btn').forEach(function (b) { b.classList.remove('active'); });
  btn.classList.add('active');
  scope.querySelectorAll('.sub-tab-panel').forEach(function (p) { p.classList.remove('active'); });
  var panel = document.getElementById(id);
  if (panel) panel.classList.add('active');
  if (scope.id === 'tab-storage' && window.history && window.history.replaceState) {
    try {
      window.history.replaceState(null, '', location.pathname + location.search + '#tab-storage:' + id);
    } catch (e) {}
  }
}

function switchToStorageSpace() {
  var btn = document.querySelector('#tab-storage .sub-tab-btn[onclick*="subtab-media"]');
  if (btn) switchSubTab(btn, 'subtab-media');
}

function jumpToBackupStorage() {
  var tabBtn = document.querySelector('.tab-btn[onclick*="tab-storage"]');
  if (tabBtn && typeof switchTab === 'function') {
    switchTab(tabBtn, 'tab-storage');
  }
  var subBtn = document.querySelector('#tab-storage .sub-tab-btn[onclick*="subtab-business"]');
  if (subBtn) {
    switchSubTab(subBtn, 'subtab-business');
  }
  var sel = document.getElementById('storage-backup-instance');
  var card = sel && sel.closest ? sel.closest('.stat-card') : null;
  if (card && card.scrollIntoView) {
    setTimeout(function () { card.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 60);
  }
}

/* ===================== 存储实例 ===================== */
var S3_PRESETS = {
  r2:    { endpoint: 'https://<账号ID>.r2.cloudflarestorage.com', region: 'auto', path_style: '1', guide: '去 Cloudflare 控制台左侧点 R2：右侧栏可以复制你的「账号 ID」替换掉地址里的 <账号ID>；再点右上方「管理 R2 API 令牌」新建一个有读写权限的令牌，就能拿到 AccessKey ID 和 SecretKey。' },
  oss:   { endpoint: 'https://oss-cn-hangzhou.aliyuncs.com', region: 'cn-hangzhou', path_style: '0', guide: '去阿里云 OSS 控制台：进入你的存储桶 →「概览」可以复制外网访问的 Endpoint 地域节点；点右上角头像「AccessKey 管理」生成 AccessKey ID 和 SecretKey。' },
  cos:   { endpoint: 'https://cos.ap-guangzhou.myqcloud.com', region: 'ap-guangzhou', path_style: '0', guide: '去腾讯云 COS 控制台：存储桶列表的「所属地域」对应 region（如 ap-guangzhou），地址填 cos.<地域>.myqcloud.com；去「访问管理 → API 密钥管理」复制 SecretId 和 SecretKey。' },
  kodo:  { endpoint: 'https://s3.cn-east-1.qiniucs.com', region: 'cn-east-1', path_style: '0', guide: '去七牛云对象存储控制台：查看存储空间对应的 S3 域名和区域代码；在右上角「个人中心 → 密钥管理」复制 AK 和 SK。' },
  minio: { endpoint: 'http://127.0.0.1:9000', region: 'us-east-1', path_style: '1', guide: '填写你的 MinIO 服务地址和端口号，在 MinIO 后台「Access Keys」生成一对密钥即可。' },
  aws:   { endpoint: 'https://s3.us-east-1.amazonaws.com', region: 'us-east-1', path_style: '0', guide: '按你的 S3 存储桶所在区域填写 Region，在 AWS IAM 控制台创建具备 S3 读写权限的 Access Key。' }
};
function instanceForm() { return document.getElementById('instance-form'); }
function switchInstanceType(t) {
  document.querySelectorAll('#instance-form .type-fields').forEach(function (el) { el.classList.toggle('hidden', el.getAttribute('data-type') !== t); });
  var root = instanceForm().root;
  if (root && !String(root.value || '').trim()) root.value = '/';
}
function applyS3Preset(k) {
  var p = S3_PRESETS[k], f = instanceForm();
  var box = document.getElementById('s3-guide-box');
  if (!p) {
    if (box) { box.textContent = ''; box.classList.add('hidden'); }
    return;
  }
  f.endpoint.value = p.endpoint; f.region.value = p.region; f.path_style.value = p.path_style;
  if (box && p.guide) { box.textContent = p.guide; box.classList.remove('hidden'); }
  if (k === 'r2') showToast('记得把 <账号ID> 换成你的 Cloudflare 账号 ID');
}
function openInstanceModal(data) {
  var f = instanceForm();
  f.reset();
  var gb = document.getElementById('s3-guide-box');
  if (gb) { gb.textContent = ''; gb.classList.add('hidden'); }
  data = data || { type: 'local', root: '/' };
  ['id', 'type', 'name', 'root', 'remark', 'url', 'username', 'endpoint', 'region', 'bucket', 'access_key', 'path_style', 'public_url'].forEach(function (k) {
    if (f[k] && data[k] !== undefined && data[k] !== null) f[k].value = data[k];
  });
  f.id.value = data.id || '';
  f.type.disabled = !!data.id;       /* 已有实例不能改类型 */
  ['token', 'password', 'secret_key'].forEach(function (k) {
    if (f[k]) f[k].placeholder = data[k + '_set'] ? '已设置，留空表示不修改' : (k === 'token' ? 'OpenList 后台「设置 → 其他 → 令牌」' : '');
  });
  document.getElementById('instance-modal-title').textContent = data.id ? '编辑存储实例' : '添加存储实例';
  switchInstanceType(f.type.value);
  document.getElementById('instance-modal').classList.add('active');
}
function closeInstanceModal() { document.getElementById('instance-modal').classList.remove('active'); }
function editInstance(id) {
  var card = document.querySelector('.instance-card[data-id="' + id + '"]');
  openInstanceModal(JSON.parse(card.getAttribute('data-json')));
}
function saveInstance(test, btn) {
  var f = instanceForm(), d = {};
  Array.prototype.forEach.call(f.elements, function (el) { if (el.name) d[el.name] = el.value; });
  d.type = f.type.value;
  if (test) d.test = '1';
  btn.disabled = true;
  var old = btn.innerHTML;
  if (test) btn.innerHTML = '<i class="ph ph-spinner animate-spin"></i> 测试中...';
  apiPost(SY.api.storageSave, d).then(function (res) {
    btn.disabled = false; btn.innerHTML = old;
    showToast(res.msg);
    if (res.ok) setTimeout(function () { location.hash = 'tab-storage:subtab-media'; location.reload(); }, 900);
  });
}
function applyInstanceStatus(card, status) {
  if (!card) return;
  var metaMap = {
    online:   { bg: '#4a6b65', icon: 'ph-check-circle', label: '在线' },
    disabled: { bg: '#787268', icon: 'ph-pause-circle', label: '已禁用' },
    offline:  { bg: '#c4493c', icon: 'ph-x-circle',     label: '离线' }
  };
  var m = metaMap[status] || metaMap.offline;
  card.setAttribute('data-status', status);
  card.classList.toggle('active', status === 'online');
  card.classList.toggle('disabled', status !== 'online');

  var badge = card.querySelector('.status-badge');
  if (badge) {
    badge.style.background = m.bg;
    badge.style.color = 'white';
    badge.innerHTML = '<i class="ph ' + m.icon + '"></i> ' + m.label;
  }

  var title = card.querySelector('h4');
  if (title) {
    title.classList.toggle('text-[#c4493c]', status === 'offline');
    var warn = title.querySelector('.instance-warn-ico');
    if (status === 'offline') {
      if (!warn) {
        warn = document.createElement('i');
        warn.className = 'ph ph-warning-circle instance-warn-ico ml-1';
        title.appendChild(warn);
      }
    } else if (warn) {
      warn.remove();
    }
  }

  var testBtn = card.querySelector('.instance-test-btn');
  if (testBtn) {
    testBtn.innerHTML = '<i class="ph ph-arrows-clockwise"></i> ' + (status === 'offline' ? '重连' : '测试连接');
  }

  var note = card.querySelector('.instance-status-note');
  if (status === 'online') {
    if (note) note.remove();
  } else {
    if (!note) {
      note = document.createElement('p');
      note.className = 'text-xs font-hand text-[#c4493c] mt-2 instance-status-note';
      card.appendChild(note);
    }
    note.textContent = status === 'disabled'
      ? '已停用：以前存的文件还能看，但新上传不能选这里'
      : '连接异常：以前的文件可能打不开，请检查账号或点「重连」';
  }
}
function testConnection(id, btn) {
  var card = document.querySelector('.instance-card[data-id="' + id + '"]');
  if (!card) return;
  var prevStatus = card.getAttribute('data-status') || 'online';
  var badge = card.querySelector('.status-badge');
  if (badge) {
    badge.innerHTML = '<i class="ph ph-spinner animate-spin"></i> 测试中...';
    badge.style.background = '#d4ac0d';
  }
  if (btn) btn.disabled = true;
  apiPost(SY.api.storageTest, { id: id }).then(function (res) {
    if (btn) btn.disabled = false;
    var ok = !!(res && res.ok);
    showToast((res && res.msg) || (ok ? '连接正常' : '连接失败'), ok ? 2500 : 4000);
    var nextStatus = ok ? (res.status || (prevStatus === 'disabled' ? 'disabled' : 'online')) : (prevStatus === 'disabled' ? 'disabled' : 'offline');
    applyInstanceStatus(card, nextStatus);
  });
}
function toggleInstance(id, status) {
  var go = function () {
    apiPost(SY.api.storageToggle, { id: id }).then(function (res) {
      showToast(res.msg);
      if (res.ok) setTimeout(function () { location.hash = 'tab-storage:subtab-media'; location.reload(); }, 700);
    });
  };
  if (status === 'disabled') { go(); return; }
  syConfirm({ title: '停用存储空间', msg: '确定要停用此空间吗？停用后新上传无法选用，但历史文件仍可读取。', okText: '确定停用', danger: true }).then(function (yes) { if (yes) go(); });
}
function deleteInstance(id) {
  syConfirm({ title: '删除存储空间', msg: '确定要删除此配置吗？只会移除记录，远程存储里的真实文件不受影响。', okText: '确定删除', danger: true }).then(function (yes) {
    if (!yes) return;
    apiPost(SY.api.storageDelete, { id: id }).then(function (res) {
      showToast(res.msg);
      if (res.ok) setTimeout(function () { location.hash = 'tab-storage:subtab-media'; location.reload(); }, 700);
    });
  });
}
function saveBindings(form) {
  var d = {};
  Array.prototype.forEach.call(form.elements, function (el) { if (el.name) d[el.name] = el.value; });
  apiPost(SY.api.storageBind, d).then(function (res) {
    showToast(res.msg);
    if (res.ok) {
      var dh = document.getElementById('binding-dirty-hint');
      if (dh) dh.classList.add('hidden');
    }
  });
  return false;
}

/* ===================== 目录浏览器 ===================== */
var browser = { biz: null, storage: 0, path: '/' };
function renderBrowser(res) {
  document.getElementById('browser-current-path').textContent = browser.path;
  var list = document.getElementById('browser-file-list');
  list.innerHTML = '';
  if (!res.ok) { list.innerHTML = '<div class="fb-item text-[#c4493c]">' + escHtml(res.msg) + '</div>'; return; }
  if (!res.dirs.length) list.innerHTML = '<div class="fb-item text-[#787268]">（没有子文件夹' + (res.files ? '，有 ' + res.files + ' 个文件' : '') + '）</div>';
  res.dirs.forEach(function (n) {
    var el = document.createElement('div');
    el.className = 'fb-item';
    el.innerHTML = '<i class="ph ph-folder"></i><span></span>';
    el.querySelector('span').textContent = n + '/';
    el.onclick = function () { navigateToFolder(browser.path + n + '/'); };
    list.appendChild(el);
  });
}
function navigateToFolder(path, opts) {
  opts = opts || {};
  var target = String(path || '/').trim() || '/';
  if (target.charAt(0) !== '/') target = '/' + target;
  if (target.slice(-1) !== '/') target += '/';
  browser.path = target;
  document.getElementById('browser-file-list').innerHTML = '<div class="fb-item text-[#787268]"><i class="ph ph-spinner animate-spin"></i> 读取中...</div>';
  apiPost(SY.api.storageBrowse, { storage_id: browser.storage, path: target }).then(function (res) {
    if ((!res || !res.ok) && opts.fallbackToRoot && target !== '/') {
      showToast('原路径 ' + target + ' 尚不存在或无法访问，已自动回退到根目录 /');
      navigateToFolder('/', { fallbackToRoot: false });
      return;
    }
    if (res && res.ok) browser.path = res.path || '/';
    renderBrowser(res || { ok: false, msg: '读取目录失败' });
  }, function () {
    if (opts.fallbackToRoot && target !== '/') {
      showToast('原路径 ' + target + ' 读取失败，已自动回退到根目录 /');
      navigateToFolder('/', { fallbackToRoot: false });
      return;
    }
    renderBrowser({ ok: false, msg: '网络请求失败' });
  });
}
function browserUp() {
  if (browser.path === '/') return;
  navigateToFolder(browser.path.replace(/[^\/]+\/$/, ''));
}
function onBindingStorageChange(biz) {
  var input = document.getElementById('storage-' + biz + '-path');
  if (input) input.value = '/';
  var dh = document.getElementById('binding-dirty-hint');
  if (dh) dh.classList.remove('hidden');
  showToast('已切换目标存储空间，目录已重置为 /，请确认或点击「选目录」');
}
function openPathBrowser(type) {
  browser.biz = type;
  var sel = document.getElementById('storage-' + (type === 'backup-remote' ? 'backup' : type) + '-instance');
  browser.storage = sel ? sel.value : 0;
  var input = document.getElementById(type === 'backup-remote' ? 'backup-remote-path' : 'storage-' + type + '-path');
  var raw = input ? String(input.value || '').trim() : '';
  var start = raw || '/';
  if (start.charAt(0) !== '/') start = '/' + start;
  if (start.slice(-1) !== '/') start += '/';
  document.getElementById('path-browser-modal').classList.add('active');
  navigateToFolder(start, { fallbackToRoot: start !== '/' });
}
function closePathBrowser() { document.getElementById('path-browser-modal').classList.remove('active'); }
function createNewFolder() {
  var input = document.getElementById('new-folder-name');
  var name = input.value.trim();
  if (!name) { showToast('请输入文件夹名称'); return; }
  apiPost(SY.api.storageMkdir, { storage_id: browser.storage, path: browser.path, name: name }).then(function (res) {
    showToast(res.msg);
    if (res.ok) { input.value = ''; navigateToFolder(browser.path); }
  });
}
function selectCurrentPath() {
  var input = document.getElementById(browser.biz === 'backup-remote' ? 'backup-remote-path' : 'storage-' + browser.biz + '-path');
  if (input) input.value = browser.path;
  if (browser.biz !== 'backup-remote') {
    var dh = document.getElementById('binding-dirty-hint');
    if (dh) dh.classList.remove('hidden');
  }
  showToast('已选择路径：' + browser.path);
  closePathBrowser();
}

function applyTurnstileState(ts) {
  if (!ts) return;
  var tsTag = document.getElementById('turnstile-status-tag');
  if (tsTag) {
    tsTag.className = 'tag ' + (ts.active ? 'tag-green' : (ts.enabled ? 'tag-yellow' : 'tag-gray'));
    tsTag.textContent = ts.active ? '已生效' : (ts.enabled ? '未配齐密钥，暂未生效' : '未启用');
  }
  var secInput = document.getElementById('turnstile-secret-key');
  var clrWrap = document.getElementById('turnstile-clear-wrap');
  var clrChk = document.getElementById('turnstile-secret-clear');
  if (secInput) {
    secInput.value = '';
    secInput.placeholder = ts.secret_set ? '已加密保存，留空表示不修改' : '例如 0x4AAAAAAA...';
  }
  if (clrChk) clrChk.checked = false;
  if (clrWrap) clrWrap.classList.toggle('hidden', !ts.secret_set);
}

/* ===================== 模块名称 & AI 写作助手配置 ===================== */
function resetNavLabels() {
  document.querySelectorAll('.nav-label-input, .nav-sub-input').forEach(function (inp) {
    inp.value = '';
  });
  var dh = document.getElementById('basic-dirty-hint');
  if (dh) dh.classList.remove('hidden');
  showToast('已清空自定义名称与英文副标题（保存后恢复默认）');
}

var AI_PROVIDER_META = {
  gemini: {
    baseUrl: 'https://generativelanguage.googleapis.com',
    model: 'gemini-2.5-flash',
    baseHint: '留空默认使用 generativelanguage.googleapis.com；国内主机可填反代或 Cloudflare AI Gateway 基础地址。',
    guide: '前往 Google AI Studio 创建免费 API Key；推荐模型：gemini-2.5-flash 或 gemini-2.5-flash-lite。'
  },
  cloudflare: {
    baseUrl: 'https://api.cloudflare.com/client/v4',
    model: '@cf/meta/llama-3.1-8b-instruct',
    baseHint: '留空使用 Cloudflare v4 接口；如使用 Workers AI 的 OpenAI 兼容网关，请填含 /ai/v1 的完整前缀。',
    guide: '在 Cloudflare Dashboard → AI → Workers AI 获取 Account ID，并在右上角生成带有 Workers AI Read/Edit 权限的 API 令牌。推荐模型：@cf/meta/llama-3.1-8b-instruct 或 @cf/qwen/qwen2.5-72b-instruct。'
  },
  openai: {
    baseUrl: 'https://api.openai.com/v1',
    model: 'gpt-4o-mini',
    baseHint: '填写包含 /v1 的接口基址（程序会自动拼接 /chat/completions），兼容 DeepSeek、硅基流动、Groq、OneAPI、Ollama 等。',
    guide: '例如 DeepSeek：https://api.deepseek.com/v1（模型 deepseek-chat）；硅基流动：https://api.siliconflow.cn/v1（模型 Qwen/Qwen2.5-7B-Instruct）。'
  }
};

function onAiProviderChange(provider) {
  var meta = AI_PROVIDER_META[provider] || AI_PROVIDER_META.gemini;
  document.querySelectorAll('.ai-provider-opt').forEach(function (lbl) {
    var inp = lbl.querySelector('input[type="radio"]');
    lbl.classList.toggle('active', inp && inp.value === provider);
  });
  var baseEl = document.getElementById('ai-base-url');
  var modelEl = document.getElementById('ai-model');
  var accGrp = document.getElementById('ai-account-group');
  var baseHint = document.getElementById('ai-base-hint');
  var defBadge = document.getElementById('ai-default-model-badge');
  var guideEl = document.getElementById('ai-provider-guide');
  if (baseEl) baseEl.placeholder = meta.baseUrl;
  if (modelEl) modelEl.placeholder = meta.model;
  if (accGrp) accGrp.classList.toggle('hidden', provider !== 'cloudflare');
  if (baseHint) baseHint.textContent = meta.baseHint;
  if (defBadge) defBadge.textContent = meta.model;
  if (guideEl) guideEl.textContent = meta.guide;
  var sel = document.getElementById('ai-model-select');
  if (sel) { sel.innerHTML = ''; sel.classList.add('hidden'); }
}

function applyAiState(ai) {
  if (!ai) return;
  var tag = document.getElementById('ai-status-tag');
  if (tag) {
    tag.className = 'tag ' + (ai.ready ? 'tag-green' : (ai.enabled ? 'tag-yellow' : 'tag-gray'));
    tag.textContent = ai.ready ? '已就绪' : (ai.enabled ? '配置不完整' : '未启用');
  }
  var keyInp = document.getElementById('ai-api-key');
  var clrWrap = document.getElementById('ai-key-clear-wrap');
  var clrChk = document.getElementById('ai-key-clear');
  if (keyInp) {
    keyInp.value = '';
    keyInp.placeholder = ai.key_set ? '已加密保存，留空表示不修改' : '粘贴对应服务商的 API Key';
  }
  if (clrChk) clrChk.checked = false;
  if (clrWrap) clrWrap.classList.toggle('hidden', !ai.key_set);
}

function collectAiFormData(includeModel) {
  var form = document.getElementById('ai-settings-form');
  if (!form) return null;
  var pRadio = form.querySelector('input[name="ai_provider"]:checked');
  var data = {
    provider: pRadio ? pRadio.value : 'gemini',
    base_url: (form.ai_base_url && form.ai_base_url.value.trim()) || '',
    account_id: (form.ai_account_id && form.ai_account_id.value.trim()) || '',
    api_key: (form.ai_api_key_enc && form.ai_api_key_enc.value.trim()) || ''
  };
  if (includeModel) {
    data.model = (form.ai_model && form.ai_model.value.trim()) || '';
  }
  return data;
}

function testAiConnection(btn) {
  var data = collectAiFormData(true);
  if (!data || !SY.api.aiTest) return;
  var oldHtml = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<i class="ph ph-spinner animate-spin"></i> 测试连接中...';
  apiPost(SY.api.aiTest, data).then(function (res) {
    btn.disabled = false;
    btn.innerHTML = oldHtml;
    showToast((res && res.msg) || '测试完成', res && res.ok ? 3500 : 4500);
  });
}

function fetchAiModels(btn) {
  var data = collectAiFormData(false);
  if (!data || !SY.api.aiModels) return;
  var sel = document.getElementById('ai-model-select');
  var modelInp = document.getElementById('ai-model');
  var oldHtml = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<i class="ph ph-spinner animate-spin"></i> 获取中...';
  apiPost(SY.api.aiModels, data).then(function (res) {
    btn.disabled = false;
    btn.innerHTML = oldHtml;
    if (!res || !res.ok) {
      showToast((res && res.msg) || '获取模型列表失败', 4500);
      return;
    }
    var list = res.models || [];
    if (sel) {
      sel.innerHTML = '';
      var placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = '-- 选择已获取的模型（共 ' + list.length + ' 个，也可上方手动填写） --';
      sel.appendChild(placeholder);
      var curVal = modelInp ? modelInp.value.trim() : '';
      list.forEach(function (m) {
        var opt = document.createElement('option');
        opt.value = m.id;
        opt.textContent = m.label || m.id;
        if (curVal && m.id === curVal) opt.selected = true;
        sel.appendChild(opt);
      });
      sel.classList.remove('hidden');
    }
    showToast(res.msg || ('已获取 ' + list.length + ' 个模型'));
  });
}

function pickAiModel(sel) {
  if (!sel || !sel.value) return;
  var modelInp = document.getElementById('ai-model');
  if (modelInp) {
    modelInp.value = sel.value;
    var dh = document.getElementById('ai-dirty-hint');
    if (dh) dh.classList.remove('hidden');
  }
}

function setRewriteAlert(msg) {
  var box = document.getElementById('rewrite-probe-alert');
  if (!box) return;
  if (!msg) {
    box.textContent = '';
    box.classList.add('hidden');
    return;
  }
  box.textContent = msg;
  box.classList.remove('hidden');
  var adv = document.getElementById('basic-advanced-details');
  if (adv) adv.open = true;
  var guide = document.getElementById('rewrite-guide-details');
  if (guide) guide.open = true;
}

function changePassword() {
  var curEl = document.getElementById('security-current-pwd');
  var newEl = document.getElementById('security-new-pwd');
  var cfmEl = document.getElementById('security-confirm-pwd');
  var btn = document.getElementById('change-password-btn');
  if (!curEl || !newEl || !cfmEl) return false;
  var cur = curEl.value;
  var next = newEl.value;
  var confirm = cfmEl.value;
  if (!cur) {
    showToast('请输入当前密码');
    curEl.focus();
    return false;
  }
  if (next.length < 8) {
    showToast('新密码至少 8 位');
    newEl.focus();
    return false;
  }
  if (next !== confirm) {
    showToast('两次输入的新密码不一致');
    cfmEl.focus();
    return false;
  }
  if (btn && btn.disabled) return false;
  if (btn) btn.disabled = true;
  apiPost(SY.api.settingsPassword, { current: cur, new: next, confirm: confirm }).then(function (res) {
    if (btn) btn.disabled = false;
    showToast((res && res.msg) || (res && res.ok ? '密码已修改' : '密码修改失败'), 3500);
    if (!res || !res.ok) {
      if (res && res.msg && res.msg.indexOf('当前密码') > -1) {
        curEl.value = '';
        curEl.focus();
      }
      return;
    }
    curEl.value = '';
    newEl.value = '';
    cfmEl.value = '';
    setTimeout(function () { location.href = res.url || SY.urls.home; }, 1000);
  });
  return false;
}

function saveSettings(form) {
  var data = {};
  if (form.getAttribute('data-groups')) data.groups = form.getAttribute('data-groups');
  Array.prototype.forEach.call(form.elements, function (el) {
    if (!el.name || el.disabled) return;
    if ((el.type === 'radio' || el.type === 'checkbox') && !el.checked) return;
    data[el.name] = el.value;
  });
  var btn = form.querySelector('button[type="submit"]');
  if (btn) btn.disabled = true;
  apiPost(SY.api[form.getAttribute('data-api') || 'settingsSave'], data).then(function (res) {
    if (btn) btn.disabled = false;
    if (res && res.turnstile) applyTurnstileState(res.turnstile);
    if (res && res.ai) applyAiState(res.ai);
    if (res && res.rewrite_error) setRewriteAlert(res.msg);
    else if (res && res.ok && data.groups && data.groups.indexOf('url') > -1) setRewriteAlert('');
    /* 伪静态 / Turnstile 连通探测未通过时的二次确认 */
    if (!res.ok && res.confirm) {
      var isTs = (data.groups || '').indexOf('turnstile') > -1;
      syConfirm({
        title: isTs ? '人机验证服务器连通警告' : '无法自动探测伪静态',
        msg: res.msg + (isTs ? '\n\n确定仍要强行启用人机验证吗？' : '\n\n如果你确认服务器已经配置好了伪静态规则，要仍然开启简洁网址吗？'),
        okText: '仍然开启',
        danger: isTs
      }).then(function (yes) {
        if (!yes) return;
        var f = form.querySelector('input[name="force"]');
        if (f) { f.value = '1'; saveSettings(form); f.value = ''; }
      });
      return;
    }
    showToast(res.msg, res && res.rewrite_error ? 4500 : 2500);
    if (res.ok && form) {
      var hintId = form.getAttribute('data-dirty-hint');
      if (hintId) {
        var dh = document.getElementById(hintId);
        if (dh) dh.classList.add('hidden');
      }
    }
    if (res.ok && res.trusted_proxies !== undefined) {
      var tpInput = document.getElementById('trusted-proxies');
      if (tpInput) tpInput.value = res.trusted_proxies;
    }
    if (res.ok && res.go) { setTimeout(function () { location.href = res.go; }, 700); return; }
    if (res.ok && data.groups && data.groups.indexOf('basic') > -1) {
      var footPs = document.querySelectorAll('.sidebar-foot p');
      if (footPs[0] && data.copyright !== undefined) footPs[0].textContent = data.copyright;
      if (footPs[1] && data.footer_text !== undefined) footPs[1].textContent = data.footer_text;
      if (res.favicon) {
        var iconLink = document.querySelector('link[rel="icon"]');
        if (iconLink) iconLink.href = res.favicon;
      }
    }
    /* 时区变更需重算页面时间显示，刷新同步 */
    if (res.ok && ((data.groups && data.groups.indexOf('timezone') > -1) || res.reload)) {
      if (data.groups && data.groups.indexOf('timezone') > -1) location.hash = 'tab-timezone';
      setTimeout(function () { location.reload(); }, 700);
    }
  });
  return false;
}

/* 所有设置表单：检测到修改后在底部保存条提示“有未保存改动” */
(function () {
  document.querySelectorAll('form[data-dirty-hint]').forEach(function (f) {
    var dh = document.getElementById(f.getAttribute('data-dirty-hint'));
    if (!dh) return;
    ['input', 'change'].forEach(function (ev) {
      f.addEventListener(ev, function () { dh.classList.remove('hidden'); });
    });
  });

  var sealInput = document.getElementById('site-seal-input');
  var sealPreview = document.getElementById('site-seal-preview');
  if (sealInput && sealPreview) {
    var updateSealPreview = function () {
      var raw = (sealInput.value || '').trim();
      var ch = raw ? Array.from(raw)[0] : '岁';
      var esc = ch.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      var svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
        + '<rect x="2" y="2" width="60" height="60" rx="10" fill="#8b3a3a"/>'
        + '<rect x="7" y="7" width="50" height="50" rx="6" fill="none" stroke="#f7f1e3" stroke-width="2" stroke-opacity="0.92"/>'
        + '<text x="32" y="33" text-anchor="middle" dominant-baseline="central" fill="#f7f1e3" font-family="\'Noto Serif SC\',\'Songti SC\',\'SimSun\',\'STKaiti\',\'KaiTi\',serif" font-size="34" font-weight="700">' + esc + '</text>'
        + '</svg>';
      sealPreview.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
    };
    sealInput.addEventListener('input', updateSealPreview);
  }

  var tsSecInput = document.getElementById('turnstile-secret-key');
  var tsClearChk = document.getElementById('turnstile-secret-clear');
  if (tsSecInput && tsClearChk) {
    tsSecInput.addEventListener('input', function () {
      if (tsSecInput.value.trim() !== '') tsClearChk.checked = false;
    });
  }

  var aiKeyInput = document.getElementById('ai-api-key');
  var aiClearChk = document.getElementById('ai-key-clear');
  if (aiKeyInput && aiClearChk) {
    aiKeyInput.addEventListener('input', function () {
      if (aiKeyInput.value.trim() !== '') aiClearChk.checked = false;
    });
  }
  var aiRadio = document.querySelector('#ai-settings-form input[name="ai_provider"]:checked');
  if (aiRadio) onAiProviderChange(aiRadio.value);

  document.querySelectorAll('input[name="url_rewrite"]').forEach(function (r) {
    r.addEventListener('change', function () {
      if (r.checked && r.value === '0') setRewriteAlert('');
    });
  });
})();

/* 打开时安全定位到地址里的 #tab-xxx（支持 #tab-storage:subtab-media 二级子页签定位，保留 hash） */
(function () {
  var h = location.hash.replace('#', '');
  if (!h) return;
  var parts = h.split(':');
  var tabId = parts[0] || '';
  var subId = parts[1] || '';
  if (!/^tab-[a-z0-9-]+$/i.test(tabId)) return;
  var btns = document.querySelectorAll('.tab-btn');
  for (var i = 0; i < btns.length; i++) {
    var oc = btns[i].getAttribute('onclick') || '';
    if (oc.indexOf("'" + tabId + "'") > -1) {
      switchTab(btns[i], tabId);
      break;
    }
  }
  if (subId && /^subtab-[a-z0-9-]+$/i.test(subId)) {
    var subBtn = document.querySelector('#' + tabId + ' .sub-tab-btn[onclick*="' + subId + '"]');
    if (subBtn) switchSubTab(subBtn, subId);
  }
})();

/* ---------- 备份还原 ---------- */
var FREQ_TXT = { daily: '每天', weekly: '每周一', monthly: '每月 1 日', manual: '' };
function updateBackupPreview() {
  var f = document.getElementById('backup-frequency'); if (!f) return;
  var t = document.getElementById('backup-time').value || '03:00';
  var k = parseInt(document.getElementById('backup-keep').value, 10) || 1;
  document.getElementById('backup-preview').textContent = f.value === 'manual'
    ? '已关闭自动备份，仅在点击「立即备份」时执行；保留最近 ' + k + ' 份。'
    : FREQ_TXT[f.value] + ' ' + t + '（网站时区）自动备份，保留最近 ' + k + ' 份，超出后自动删除最旧的备份。';
}
updateBackupPreview();
function saveBackupSettings(form) {
  var d = {};
  Array.prototype.forEach.call(form.elements, function (el) {
    if (!el.name) return;
    if (el.type === 'checkbox') { d[el.name] = el.checked ? '1' : '0'; return; }
    d[el.name] = el.value;
  });
  apiPost(SY.api.backupSettings, d).then(function (r) {
    showToast(r.msg);
    if (r.ok) {
      var dh = document.getElementById('backup-dirty-hint');
      if (dh) dh.classList.add('hidden');
      setTimeout(function () { location.hash = 'tab-backup'; location.reload(); }, 700);
    }
  });
  return false;
}
function runBackupNow(btn) {
  btn.disabled = true; var old = btn.innerHTML;
  btn.innerHTML = '<i class="ph ph-spinner animate-spin"></i> 备份中，请稍候...';
  apiPost(SY.api.backupRun, {}).then(function (r) {
    btn.disabled = false; btn.innerHTML = old; showToast(r.msg);
    if (r.ok) setTimeout(function () { location.hash = 'tab-backup'; location.reload(); }, 900);
  });
}
function askRestore(name) {
  var isUploads = /\.zip$/i.test(String(name || ''));
  return syConfirm({
    title: isUploads ? '还原附件提醒' : '还原数据提醒',
    msg: isUploads
      ? '确定用附件包「' + name + '」还原吗？\n\n本机 uploads/ 与私有隔离目录中的同名文件将被覆盖（文章、评论等数据库内容不会改动）。'
      : '确定用「' + name + '」还原吗？\n\n当前所有数据（文章、相册、评论、设置……）都会被覆盖。系统会先自动备份一次当前数据。',
    okText: '继续',
    danger: true
  }).then(function (yes) {
    if (!yes) return false;
    return syPrompt({
      title: '最终确认还原',
      msg: isUploads
        ? '请输入「还原」两个字以确认覆盖现有本机附件：'
        : '请输入「还原」两个字以确认覆盖现有数据：',
      placeholder: '还原',
      matchExact: '还原',
      okText: '确认还原',
      danger: true
    }).then(function (val) { return val === '还原'; });
  });
}
function afterRestore(r) {
  showToast((r && r.msg) || '操作完成', 3500);
  if (!r || !r.ok) return;
  if (r.url) {
    setTimeout(function () { location.href = r.url; }, 2500);
  } else if (r.reload) {
    setTimeout(function () { location.hash = 'tab-backup'; location.reload(); }, 1500);
  }
}
function restoreBackup(id, name) {
  askRestore(name).then(function (ok) {
    if (!ok) { showToast('已取消还原'); return; }
    showToast('正在还原，请勿关闭页面...');
    var oldKeyEl = document.getElementById('restore-old-key');
    apiPost(SY.api.backupRestore, {
      id: id,
      confirm: '还原',
      force: document.getElementById('restore-force').checked ? '1' : '',
      old_app_key: oldKeyEl ? oldKeyEl.value.trim() : ''
    }).then(afterRestore);
  });
}
function deleteBackup(id) {
  syConfirm({ title: '删除备份', msg: '确定删除这份备份吗？远程存储中的备份文件也会删除，无法恢复。', okText: '确定删除', danger: true }).then(function (yes) {
    if (!yes) return;
    apiPost(SY.api.backupDelete, { id: id }).then(function (r) { showToast(r.msg); if (r.ok) setTimeout(function () { location.hash = 'tab-backup'; location.reload(); }, 600); });
  });
}
function onRestoreFileChange(input) {
  var label = document.getElementById('restore-file-name');
  if (!label) return;
  var file = input && input.files && input.files[0];
  if (!file) {
    label.textContent = '未选择文件（支持 .json.gz / .zip）';
    label.classList.remove('has-file');
    return;
  }
  var mb = file.size >= 1048576 ? (file.size / 1048576).toFixed(2) + ' MB' : Math.max(1, Math.round(file.size / 1024)) + ' KB';
  label.textContent = file.name + '（' + mb + '）';
  label.title = file.name;
  label.classList.add('has-file');
}

function restoreFromFile() {
  var f = document.getElementById('restore-file');
  if (!f.files.length) { showToast('请先选择备份文件'); return; }
  var fname = f.files[0].name || '';
  if (!/\.(json\.gz|zip)$/i.test(fname)) { showToast('请选择 .json.gz 数据库备份或 -uploads.zip 附件备份'); return; }
  askRestore(fname).then(function (ok) {
    if (!ok) { showToast('已取消还原'); return; }
    var fd = new FormData(); fd.append('file', f.files[0]); fd.append('confirm', '还原');
    if (document.getElementById('restore-force').checked) fd.append('force', '1');
    var oldKeyEl = document.getElementById('restore-old-key');
    if (oldKeyEl && oldKeyEl.value.trim()) fd.append('old_app_key', oldKeyEl.value.trim());
    showToast('正在上传并还原，请勿关闭页面...');
    fetch(SY.api.backupRestore, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': SY.csrf, 'Accept': 'application/json' }, body: fd })
      .then(function (r) { return r.json().catch(function () { return { ok: false, msg: '服务器返回异常，文件可能超过上传上限' }; }); })
      .then(afterRestore);
  });
}
function exportPostsMarkdown(btn) {
  if (!SY.api || !SY.api.backupExportMd) return;
  var oldHtml = btn ? btn.innerHTML : '';
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<i class="ph ph-spinner animate-spin"></i> 正在打包导出...';
  }
  var fd = new FormData();
  fd.append('_token', SY.csrf || '');
  fetch(SY.api.backupExportMd, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'X-CSRF-Token': SY.csrf || '', 'Accept': 'application/json' },
    body: fd
  }).then(function (res) {
    if (btn) { btn.disabled = false; btn.innerHTML = oldHtml; }
    var ct = res.headers.get('content-type') || '';
    if (!res.ok || ct.indexOf('application/json') !== -1) {
      return res.json().then(function (j) { throw new Error((j && j.msg) || '导出失败'); });
    }
    var cd = res.headers.get('content-disposition') || '';
    var fname = ct.indexOf('text/markdown') !== -1 ? 'suiyue-posts.md' : 'suiyue-posts-md.zip';
    var m = cd.match(/filename\*=UTF-8''([^;]+)/i);
    if (m && m[1]) {
      try { fname = decodeURIComponent(m[1]); } catch (_) {}
    }
    return res.blob().then(function (blob) {
      var a = document.createElement('a');
      var url = URL.createObjectURL(blob);
      a.href = url;
      a.download = fname;
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(function () { URL.revokeObjectURL(url); }, 1500);
      showToast('文章导出已开始下载');
    });
  }).catch(function (err) {
    if (btn) { btn.disabled = false; btn.innerHTML = oldHtml; }
    showToast((err && err.message) || '导出失败');
  });
}

