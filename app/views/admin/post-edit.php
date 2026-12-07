<?php
/**
 * 文章编辑（新建 / 修改）
 * 方案 A：单栏纯净 Markdown 稿纸 + 顶部属性胶囊 + 桌面端分栏预览
 *
 * @var array|null $post
 * @var array      $cats
 * @var string     $date
 * @var string     $time
 * @var bool       $convertedFromHtml
 */
$id = $post ? (int) $post['id'] : 0;
$vis = $post['visibility'] ?? 'public';
$status = $post['status'] ?? 'draft';
$isPublished = $post && $status === 'publish';
$isScheduled = $isPublished && (string) $post['published_at'] > now();
$catId = (int) ($post['category_id'] ?? 0);
$catName = '未分类';
foreach ($cats as $c) {
    if ((int) $c['id'] === $catId) {
        $catName = (string) $c['name'];
        break;
    }
}
$visNames = ['public' => '公开', 'password' => '加密', 'private' => '私有'];
$visIcons = ['public' => 'ph-globe', 'password' => 'ph-lock-key', 'private' => 'ph-lock'];
$weatherVal = (string) ($post['weather'] ?? '');
$moodVal = (string) ($post['mood'] ?? '');
$titleVal = (string) ($post['title'] ?? '');
$tagsVal = (string) ($post['tags'] ?? '');
$excerptVal = (string) ($post['excerpt'] ?? '');
$aiReady = AiClient::isReady();
$serverTs = $post && !empty($post['updated_at']) ? (int) strtotime((string) $post['updated_at'] . ' UTC') : 0;

View::start('after'); ?>
<!-- 插入图片弹窗（本地上传 / 本文附件 / 相册 / 网盘 / 网络地址） -->
<div class="modal-overlay" id="insert-image-modal">
  <div class="modal-content max-w-[620px]">
    <div class="modal-head">
      <h3>插入图片 / 网盘附件</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeEditorModal('insert-image-modal')"><i class="ph ph-x"></i></button>
    </div>
    <div class="sub-tab-bar mb-3">
      <button type="button" class="sub-tab-btn active" data-imgtab="local" onclick="switchImgModalTab('local', this)"><i class="ph ph-upload-simple mr-1"></i> 本地 / 网址</button>
      <button type="button" class="sub-tab-btn" data-imgtab="album" onclick="switchImgModalTab('album', this)"><i class="ph ph-images mr-1"></i> 从相册选图</button>
      <button type="button" class="sub-tab-btn" data-imgtab="drive" onclick="switchImgModalTab('drive', this)"><i class="ph ph-hard-drives mr-1"></i> 从网盘引用</button>
    </div>
    <div class="form-group mb-3">
      <label>图片说明 / 图注（选填，填了会在图片下方显示小字说明）</label>
      <input type="text" class="form-input" id="modal-img-alt" placeholder="如：秋日午后的书桌（留空则直接插图）">
    </div>

    <div id="img-pane-local" class="img-modal-pane">
      <div class="stat-card mb-3 p-card">
        <h4 class="font-serif font-bold text-sm mb-2">从电脑上传（自动存入文章目录并插入）</h4>
        <div class="upload-zone border-2 border-dashed border-[#dcd3b2] rounded p-4 text-center cursor-pointer" onclick="document.getElementById('modal-img-input').click()">
          <i class="ph ph-image text-2xl text-[#bfa57d] block mb-1"></i>
          <span class="text-sm font-hand text-[#5d5d5d]">点击选择本地图片（也可直接在正文里 Ctrl+V 粘贴截图）</span>
          <input type="file" id="modal-img-input" accept="image/*" multiple class="hidden" onchange="uploadFromImageModal(this.files); this.value=''">
        </div>
      </div>
      <div class="stat-card mb-3 p-card hidden" id="modal-attach-wrap">
        <h4 class="font-serif font-bold text-sm mb-2">从本文已传图片中选择</h4>
        <div class="img-pick-grid" id="modal-attach-grid"></div>
      </div>
      <div class="stat-card p-card">
        <h4 class="font-serif font-bold text-sm mb-2">或填写网络图片网址</h4>
        <div class="flex gap-2 flex-wrap">
          <input type="url" class="form-input flex-1 min-w-[180px]" id="modal-img-url" placeholder="https://... 或站内路径">
          <button type="button" class="btn btn-primary" onclick="confirmInsertImageUrl()"><i class="ph ph-check"></i> 插入正文</button>
        </div>
      </div>
    </div>

    <div id="img-pane-album" class="img-modal-pane hidden">
      <div class="flex items-center gap-2 mb-3 flex-wrap">
        <label class="text-sm font-serif text-[#5d5d5d]">选择相册：</label>
        <select class="form-input flex-1 min-w-[180px]" id="modal-album-select" onchange="loadPostMediaAlbums(this.value)"></select>
      </div>
      <div class="img-pick-grid img-pick-grid-tall" id="modal-album-grid"><p class="text-xs editor-hint-text font-hand">读取中...</p></div>
      <p class="text-xs editor-hint-text font-hand mt-2" id="modal-album-hint">点击照片即可直接插入正文光标处；带锁图标表示来自私有或加密相册。</p>
    </div>

    <div id="img-pane-drive" class="img-modal-pane hidden">
      <div class="flex gap-2 mb-3 flex-wrap">
        <select class="form-input post-drive-type-sel" id="modal-drive-type" onchange="loadPostMediaDrive()">
          <option value="all">全部类型</option>
          <option value="image">图片</option>
          <option value="av">音视频</option>
          <option value="doc">文档 / 文本</option>
          <option value="zip">压缩包 / 其他</option>
        </select>
        <input type="search" class="form-input flex-1 min-w-[150px]" id="modal-drive-search" placeholder="搜索文件名或合集名..." onkeydown="if(event.key==='Enter'){event.preventDefault();loadPostMediaDrive();}">
        <button type="button" class="btn btn-outline" onclick="loadPostMediaDrive()"><i class="ph ph-magnifying-glass"></i></button>
      </div>
      <div class="img-pick-grid img-pick-grid-tall" id="modal-drive-grid"><p class="text-xs editor-hint-text font-hand">读取中...</p></div>
      <p class="text-xs editor-hint-text font-hand mt-2">图片直接插图；音视频、文档或压缩包将插入指向「网盘详情页」的古籍书签链接（可触发展卷台并受分类权限保护）。</p>
    </div>

    <div class="modal-foot">
      <button type="button" class="btn btn-outline" onclick="closeEditorModal('insert-image-modal')">关闭</button>
    </div>
  </div>
</div>

<!-- 插入链接弹窗 -->
<div class="modal-overlay" id="insert-link-modal">
  <div class="modal-content editor-modal-link">
    <div class="modal-head">
      <h3>插入链接</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeEditorModal('insert-link-modal')"><i class="ph ph-x"></i></button>
    </div>
    <div class="form-group mb-3"><label>显示文字</label><input type="text" class="form-input" id="modal-link-text" placeholder="如：查看原文"></div>
    <div class="form-group mb-4"><label>链接地址</label><input type="url" class="form-input" id="modal-link-url" placeholder="https://"></div>
    <div class="modal-foot">
      <button type="button" class="btn btn-outline" onclick="closeEditorModal('insert-link-modal')">取消</button>
      <button type="button" class="btn btn-primary" onclick="confirmInsertLink()"><i class="ph ph-check"></i> 插入链接</button>
    </div>
  </div>
</div>

<!-- AI 写作助手右侧抽屉（宣纸风格，不挤压编辑区） -->
<div class="ai-drawer-overlay" id="ai-drawer-overlay" aria-hidden="true">
  <aside class="ai-drawer" role="dialog" aria-modal="true" aria-labelledby="ai-drawer-title">
    <div class="ai-drawer-head">
      <div class="ai-drawer-title-wrap">
        <span class="ai-drawer-seal"><i class="ph ph-sparkle"></i></span>
        <div>
          <h3 id="ai-drawer-title">AI 写作助手</h3>
          <p class="ai-drawer-sub"><?= $aiReady ? '后端安全代理 · 先对比预览再应用，绝不覆盖原稿' : '尚未启用 AI 接口，请先前往系统设置完成配置' ?></p>
        </div>
      </div>
      <div class="ai-drawer-head-btns">
        <button type="button" class="btn btn-outline btn-sm hidden" id="ai-undo-btn" onclick="undoLastAiApply()" title="还原上次 AI 应用前的正文"><i class="ph ph-arrow-u-up-left"></i> 撤回</button>
        <button type="button" class="btn btn-outline btn-sm" onclick="closeAiDrawer()" title="关闭（ESC）"><i class="ph ph-x"></i></button>
      </div>
    </div>

    <div class="ai-drawer-body">
      <?php if (!$aiReady): ?>
        <div class="ai-unconfigured-box">
          <p><i class="ph ph-warning-circle text-[#8b3a3a]"></i> 当前尚未启用 AI 写作助手或未配齐 API 密钥。</p>
          <a href="<?= e(url('admin/settings')) ?>#tab-ai" target="_blank" class="btn btn-primary btn-sm"><i class="ph ph-gear"></i> 前往「系统设置 → AI 助手」配置</a>
        </div>
      <?php endif; ?>

      <div class="ai-mode-list" role="tablist">
        <button type="button" class="ai-mode-btn active" data-task="write" onclick="selectAiTask('write')">
          <i class="ph ph-pen-nib"></i>
          <span>拟纲续写</span>
        </button>
        <button type="button" class="ai-mode-btn" data-task="revise" onclick="selectAiTask('revise')">
          <i class="ph ph-magic-wand"></i>
          <span>润色改写</span>
        </button>
        <button type="button" class="ai-mode-btn" data-task="format" onclick="selectAiTask('format')">
          <i class="ph ph-text-align-left"></i>
          <span>整理排版</span>
        </button>
        <button type="button" class="ai-mode-btn" data-task="excerpt_tags" onclick="selectAiTask('excerpt_tags')">
          <i class="ph ph-tag"></i>
          <span>提要摘签</span>
        </button>
      </div>

      <div class="ai-task-desc" id="ai-task-desc">根据标题或光标上下文拟定写作提纲、自然续写段落或按提纲扩写，保持平实克制随笔文风。</div>

      <div class="ai-submode-bar hidden" id="ai-submode-bar"></div>

      <div class="ai-selection-card hidden" id="ai-selection-card">
        <div class="ai-selection-head">
          <span id="ai-selection-badge"><i class="ph ph-cursor-text"></i> 自动识别范围</span>
          <div class="ai-selection-actions">
            <button type="button" class="btn btn-outline btn-sm hidden" id="ai-scope-full-btn" onclick="toggleAiReviseFull()">改为全文</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="refreshAiSelection()"><i class="ph ph-arrows-clockwise"></i> 重读位置</button>
          </div>
        </div>
        <pre class="ai-selection-snippet hidden" id="ai-selection-snippet"></pre>
      </div>

      <div class="form-group mb-3" id="ai-instruction-wrap">
        <div class="ai-preset-bar hidden" id="ai-preset-bar"></div>
        <label for="ai-instruction" id="ai-instruction-label">补充指令（选填）</label>
        <input type="text" class="form-input" id="ai-instruction" maxlength="120" placeholder="例如：写一段傍晚散步的细节 / 精简掉重复感叹">
      </div>

      <div class="ai-run-row">
        <button type="button" class="btn btn-primary" id="ai-run-btn" onclick="runAiAssist()"<?= $aiReady ? '' : ' disabled' ?>>
          <i class="ph ph-sparkle"></i> <span>开始生成建议</span>
        </button>
        <span class="ai-status-msg" id="ai-status-msg"></span>
      </div>

      <!-- 生成结果对比预览区 -->
      <div class="ai-result-panel hidden" id="ai-result-panel">
        <div id="ai-text-result-wrap" class="hidden">
          <div class="ai-warning-banner hidden" id="ai-warning-banner"></div>
          <div class="ai-result-head">
            <span class="ai-diff-stat" id="ai-diff-stat"></span>
            <div class="ai-view-tabs">
              <button type="button" class="ai-view-tab active" data-view="compare" onclick="switchAiResultView('compare')">对照预览</button>
              <button type="button" class="ai-view-tab" data-view="rendered" onclick="switchAiResultView('rendered')">排版渲染</button>
            </div>
          </div>

          <div class="ai-compare-wrap" id="ai-compare-wrap">
            <div class="ai-compare-col" id="ai-source-col">
              <div class="ai-compare-label" id="ai-source-label">当前原文参考</div>
              <pre class="ai-source-pre" id="ai-source-pre"></pre>
            </div>
            <div class="ai-compare-col">
              <div class="ai-compare-label">AI 建议稿（可微调后再应用）</div>
              <textarea class="form-input ai-result-textarea" id="ai-res-text" rows="10"></textarea>
            </div>
          </div>

          <div class="ai-rendered-preview article-body hidden" id="ai-rendered-preview"></div>

          <div class="ai-apply-actions">
            <button type="button" class="btn btn-primary btn-sm hidden" id="ai-apply-target-btn" onclick="applyAiResult('replace-target')"><i class="ph ph-check"></i> <span>替换目标段落</span></button>
            <button type="button" class="btn btn-outline btn-sm hidden" id="ai-apply-below-btn" onclick="applyAiResult('insert-below')"><i class="ph ph-arrow-elbow-down-right"></i> 插在原文下方</button>
            <button type="button" class="btn btn-outline btn-sm" id="ai-apply-cursor-btn" onclick="applyAiResult('insert-cursor')"><i class="ph ph-arrow-line-down"></i> 插入光标处</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="copyAiResult()"><i class="ph ph-copy"></i> 仅复制</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="clearAiResult()">放弃</button>
          </div>
        </div>

        <div id="ai-meta-result-wrap" class="hidden">
          <div class="ai-compare-label mb-2">AI 提炼的摘要与标签预览（点击标签徽章可勾选/取消）</div>
          <div class="form-group mb-3">
            <label for="ai-res-excerpt">生成摘要</label>
            <textarea class="form-input" id="ai-res-excerpt" rows="3" maxlength="300"></textarea>
          </div>
          <div class="form-group mb-3">
            <label for="ai-res-tags">推荐标签（已优先对齐站内常用标签）</label>
            <div class="ai-tag-chips hidden" id="ai-tag-chips"></div>
            <input type="text" class="form-input" id="ai-res-tags" maxlength="500" placeholder="可点选上方标签，或手动逗号增删">
          </div>
          <div class="ai-apply-actions">
            <button type="button" class="btn btn-primary btn-sm" onclick="applyAiMetaResult()"><i class="ph ph-check"></i> 应用到文章设置</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="clearAiResult()">放弃</button>
          </div>
        </div>
      </div>
    </div>
  </aside>
</div>

<?php View::end(); ?>

<main class="content paper-texture editor-main">
  <!-- 顶部吸顶操作栏 -->
  <header class="editor-topbar">
    <div class="editor-topbar-left">
      <a href="<?= url('admin/posts') ?>" class="btn btn-outline btn-sm"><i class="ph ph-arrow-left"></i> 返回</a>
      <span id="post-status-badge" class="tag <?= $isScheduled ? 'tag-yellow' : ($isPublished ? 'tag-green' : 'tag-gray') ?>">
        <?= $isScheduled ? '定时发布' : ($isPublished ? '已发布' : '草稿') ?>
      </span>
      <a id="post-view-link" href="<?= $id ? url('post', ['id' => $id]) : '#' ?>" target="_blank" class="editor-view-link<?= $id ? '' : ' hidden' ?>">查看 <i class="ph ph-arrow-square-out"></i></a>
      <span class="autosave-pill" id="autosave-pill">
        <span class="autosave-dot" id="autosave-dot"></span>
        <span id="autosave-status"><?= $post ? '最后修改 ' . e(Time::date($post['updated_at'], true)) : '新文章 · 自动暂存' ?></span>
      </span>
    </div>
    <div class="editor-topbar-right">
      <div id="btn-draft-group" class="editor-btn-group<?= $isPublished ? ' hidden' : '' ?>">
        <button type="button" class="btn btn-outline btn-sm" onclick="saveDraft()"><i class="ph ph-floppy-disk"></i> 存草稿</button>
        <button type="button" class="btn btn-primary btn-sm" id="btn-publish" onclick="publishArticle()"><i class="ph ph-paper-plane-tilt"></i> <span id="btn-publish-label">发布文章</span></button>
      </div>
      <div id="btn-pub-group" class="editor-btn-group<?= $isPublished ? '' : ' hidden' ?>">
        <button type="button" class="btn btn-outline btn-sm" onclick="unpublishArticle()"><i class="ph ph-arrow-u-up-left"></i> 转为草稿</button>
        <button type="button" class="btn btn-primary btn-sm" id="btn-update-pub" onclick="publishArticle()"><i class="ph ph-check"></i> <span id="btn-update-label">保存更新</span></button>
      </div>
    </div>
  </header>

  <!-- 本机未保存内容恢复提醒 -->
  <div id="local-recovery-banner" class="recovery-banner hidden">
    <span id="local-recovery-text"><i class="ph ph-clock-counter-clockwise text-[#8b3a3a]"></i> 检测到本机有更近的书写内容，是否恢复？</span>
    <div class="recovery-banner-actions">
      <button type="button" class="btn btn-outline btn-sm" onclick="discardLocalDraft()">忽略</button>
      <button type="button" class="btn btn-primary btn-sm" onclick="restoreLocalDraft()">恢复内容</button>
    </div>
  </div>

  <!-- 定时发布醒目提醒条 -->
  <div id="scheduled-banner" class="scheduled-banner<?= $isScheduled ? '' : ' hidden' ?>">
    <span id="scheduled-banner-text"><i class="ph ph-clock"></i> 定时发布中</span>
    <div class="recovery-banner-actions">
      <button type="button" class="btn btn-outline btn-sm" onclick="publishNowFromScheduled()"><i class="ph ph-paper-plane-tilt"></i> 改为此刻立即发布</button>
    </div>
  </div>

  <?php if (!empty($convertedFromHtml)): ?>
  <div class="recovery-banner" id="html-compat-banner">
    <span><i class="ph ph-info text-[#4a6b65]"></i> 本文原为早期富文本格式，已为您自动转为 Markdown 供继续编辑（保存后将以纯净 Markdown 存储）。</span>
    <div class="recovery-banner-actions">
      <button type="button" class="btn btn-outline btn-sm" onclick="this.closest('#html-compat-banner').classList.add('hidden')">知道了</button>
    </div>
  </div>
  <?php endif; ?>

  <?php $siteOffsetMin = (int) ((new DateTimeImmutable('now'))->getOffset() / 60); ?>
  <form id="post-form" onsubmit="return false" data-status="<?= e($status) ?>" data-server-ts="<?= $serverTs ?>" data-site-offset-min="<?= $siteOffsetMin ?>">
    <input type="hidden" name="id" id="post-id" value="<?= $id ?>">

    <!-- 标题 -->
    <div class="editor-title-wrap">
      <input type="text" class="editor-title-input" name="title" id="post-title" value="<?= e($titleVal) ?>" placeholder="请输入文章标题..." maxlength="200">
    </div>

    <!-- 方案 A：顶部属性胶囊条 -->
    <div class="attr-bar">
      <button type="button" class="attr-pill" onclick="toggleAttrPanel('post-category')">
        <i class="ph ph-folder"></i>
        <span id="pill-cat-text">分类：<?= e($catName) ?></span>
      </button>
      <button type="button" class="attr-pill" onclick="toggleAttrPanel('permission-select')">
        <i class="ph <?= e($visIcons[$vis] ?? 'ph-globe') ?>" id="pill-vis-icon"></i>
        <span id="pill-vis-text"><?= e($visNames[$vis] ?? '公开') ?></span>
      </button>
      <button type="button" class="attr-pill" id="pill-time" onclick="toggleAttrPanel('post-date')">
        <i class="ph ph-calendar-blank"></i>
        <span id="pill-time-text"><?= e($date . ' ' . $time) ?></span>
      </button>
      <button type="button" class="attr-pill" onclick="toggleAttrPanel('post-weather')">
        <i class="ph ph-sun"></i>
        <span id="pill-mood-text"><?= ($weatherVal !== '' || $moodVal !== '') ? e(trim($weatherVal . ' · ' . $moodVal, ' ·')) : '天气 · 心情' ?></span>
      </button>
      <button type="button" class="attr-pill" onclick="toggleAttrPanel('post-tags')">
        <i class="ph ph-tag"></i>
        <span id="pill-tags-text"><?= $tagsVal !== '' ? e($tagsVal) : '摘要 · 标签' ?></span>
      </button>
      <a href="#attach-card" class="attr-pill">
        <i class="ph ph-paperclip"></i>
        <span id="pill-attach-text">附件</span>
      </a>
      <button type="button" class="attr-toggle-btn" id="attr-toggle-btn" onclick="toggleAttrPanel()">
        <i class="ph ph-sliders-horizontal"></i>
        <span id="attr-toggle-label">展开设置</span>
      </button>
    </div>

    <!-- 折叠的属性设置抽屉 -->
    <div class="attr-panel hidden" id="attr-panel">
      <div class="attr-grid">
        <div class="form-group">
          <label>分类</label>
          <select class="form-input" name="category_id" id="post-category" onchange="syncAttrPills()">
            <option value="0">未分类</option>
            <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $catId === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>谁能看</label>
          <select class="form-input" name="visibility" id="permission-select" onchange="togglePasswordField(); syncAttrPills()">
            <option value="public"<?= $vis === 'public' ? ' selected' : '' ?>>公开 — 所有人可见</option>
            <option value="password"<?= $vis === 'password' ? ' selected' : '' ?>>加密 — 凭口令阅读</option>
            <option value="private"<?= $vis === 'private' ? ' selected' : '' ?>>私有 — 仅自己可见</option>
          </select>
        </div>
        <div class="form-group<?= $vis === 'password' ? '' : ' hidden' ?>" id="password-input-group">
          <label>加密口令</label>
          <input type="password" class="form-input" name="password" id="password-input" autocomplete="new-password"
                 data-has-pw="<?= ($vis === 'password' && $post) ? '1' : '0' ?>"
                 placeholder="<?= $vis === 'password' ? '已设置，留空表示不修改' : '请输入至少 4 位口令' ?>">
        </div>
        <div class="form-group">
          <label>发布时间</label>
          <div class="attr-time-row">
            <input type="date" class="form-input" name="date" id="post-date" value="<?= e($date) ?>" onchange="syncAttrPills()">
            <input type="time" class="form-input" name="time" id="post-time" value="<?= e($time) ?>" onchange="syncAttrPills()">
            <button type="button" class="btn btn-outline btn-sm" onclick="setNowDateTime()" title="恢复为当前时间">此刻</button>
          </div>
        </div>
        <div class="form-group">
          <label>天气印章</label>
          <input type="text" class="form-input" name="weather" id="post-weather" placeholder="1–2 字，如：晴" maxlength="2" value="<?= e($weatherVal) ?>" oninput="syncAttrPills()">
          <div class="seal-quick-list">
            <?php foreach (['晴', '阴', '雨', '雪', '风'] as $w): ?>
              <button type="button" class="seal-quick-btn" onclick="pickSeal('post-weather', '<?= $w ?>')"><?= $w ?></button>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="form-group">
          <label>心情印章</label>
          <input type="text" class="form-input" name="mood" id="post-mood" placeholder="1–2 字，如：宁" maxlength="2" value="<?= e($moodVal) ?>" oninput="syncAttrPills()">
          <div class="seal-quick-list">
            <?php foreach (['宁', '喜', '思', '安', '忙'] as $m): ?>
              <button type="button" class="seal-quick-btn" onclick="pickSeal('post-mood', '<?= $m ?>')"><?= $m ?></button>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="form-group attr-field-full">
          <label for="post-tags">文章标签（选填，多个标签可用中/英文逗号隔开）</label>
          <input type="text" class="form-input" name="tags" id="post-tags" value="<?= e($tagsVal) ?>" maxlength="500" placeholder="如：随笔, 读书, 三十而立（或点击工具栏 AI 助手自动生成）" oninput="syncAttrPills()">
        </div>
        <div class="form-group attr-field-full">
          <label for="post-excerpt">内容摘要（选填，留空则在保存时自动从正文提取前 120 字）</label>
          <textarea class="form-input" name="excerpt" id="post-excerpt" rows="2" maxlength="300" placeholder="写一句简短内容提要；留空则自动截取正文首段..." oninput="syncAttrPills()"><?= e($excerptVal) ?></textarea>
        </div>
      </div>
      <div class="attr-panel-foot">
        <p class="attr-hint" id="schedule-hint"><i class="ph ph-info text-[#4a6b65]"></i> 发布时间设为将来，会在那个时间自动公开（定时发布）。天气、心情填 1–2 个字，前台会印在抬头小印章里。</p>
        <button type="button" class="btn btn-outline btn-sm" onclick="toggleAttrPanel()">收起</button>
      </div>
    </div>

    <!-- 纯净稿纸写作区 -->
    <div class="editor-card">
      <div class="editor-toolbar">
        <div class="editor-toolbar-left">
          <button type="button" class="btn" title="粗体" onclick="fmt('bold')"><b>B</b></button>
          <button type="button" class="btn" title="斜体" onclick="fmt('italic')"><i>I</i></button>
          <button type="button" class="btn" title="删除线" onclick="fmt('strike')"><s>S</s></button>
          <button type="button" class="btn" title="小标题（连续点击切换二级/三级/正文）" onclick="fmt('heading')">H</button>
          <button type="button" class="btn" title="引用" onclick="fmt('quote')">❝</button>
          <button type="button" class="btn" title="无序列表" onclick="fmt('list')"><i class="ph ph-list-bullets"></i></button>
          <button type="button" class="btn" title="待办清单" onclick="fmt('task')"><i class="ph ph-check-square"></i></button>
          <button type="button" class="btn" title="插入表格" onclick="fmt('table')"><i class="ph ph-table"></i></button>
          <button type="button" class="btn" title="代码块" onclick="fmt('code')"><i class="ph ph-code"></i></button>
          <button type="button" class="btn" title="分割线" onclick="fmt('hr')">—</button>
          <button type="button" class="btn" title="上传或插入图片" onclick="openImageModal()"><i class="ph ph-image"></i> 图片</button>
          <button type="button" class="btn" title="引用网盘文件（音视频 / 文档 / 压缩包）" onclick="openDriveMediaModal()"><i class="ph ph-hard-drives"></i> 网盘</button>
          <button type="button" class="btn" title="插入链接" onclick="openLinkModal()"><i class="ph ph-link"></i></button>
        </div>
        <div class="editor-toolbar-right">
          <button type="button" class="btn editor-ai-btn" id="ai-assist-btn" title="打开 AI 写作助手" onclick="openAiDrawer()"><i class="ph ph-sparkle"></i> AI 助手</button>
          <button type="button" class="btn split-only" id="split-btn" title="左写右看分栏实时预览" onclick="toggleSplitPreview()"><i class="ph ph-columns"></i> 分栏预览</button>
          <button type="button" class="btn" id="preview-btn" title="全屏预览排版" onclick="toggleFullPreview()"><i class="ph ph-eye"></i> 预览</button>
          <button type="button" class="btn" id="focus-btn" title="沉浸专注写作" onclick="toggleFocusMode()"><i class="ph ph-arrows-out-simple"></i></button>
        </div>
      </div>

      <div class="editor-workspace editor-body" id="editor-workspace">
        <div class="editor-drop-mask hidden" id="editor-drop-mask">
          <i class="ph ph-image"></i>
          <span>松开鼠标，图片将自动上传并插入正文</span>
        </div>
        <div class="editor-pane" id="editor-pane">
          <textarea name="content" id="editor-md" placeholder="开始书写...（支持直接 Ctrl+V 粘贴截图、拖入图片；Markdown：# 标题、**粗体**、> 引用、- 列表）" class="editor-textarea"><?= e($post['content'] ?? '') ?></textarea>
        </div>
        <div id="editor-preview" class="editor-preview article-body hidden"></div>
      </div>

      <div class="editor-footer">
        <span><i class="ph ph-sparkle text-[#8b3a3a]"></i> 支持直接 <strong>Ctrl+V</strong> 粘贴截图或拖入图片到正文 · <strong>Ctrl+S</strong> 快速保存</span>
        <span id="word-count">0 字</span>
      </div>
    </div>
  </form>

  <!-- 附件：按 年/月/日 自动归档 -->
  <div class="stat-card mt-6" id="attach-card">
    <div class="flex justify-between items-center mb-3 flex-wrap gap-2">
      <h4 class="font-serif font-bold text-sm">文章附件 <span class="tag tag-gray ml-1" id="attach-count">0</span></h4>
      <span class="text-xs editor-hint-text font-hand">自动存入日期目录 <span class="path-badge"><?= date('Y/m/d') ?>/</span></span>
    </div>
    <div class="mb-3 space-y-2" id="attach-list"><p class="text-xs editor-hint-text font-hand"><?= $id ? '读取中...' : '尚未上传附件。直接拖入下方或粘贴图片到正文即可自动上传（新文章会自动保存为草稿）。' ?></p></div>
    <div class="upload-zone border-2 border-dashed border-[#dcd3b2] rounded p-4 text-center cursor-pointer hover:border-[#8b3a3a] hover:bg-[rgba(139,58,58,0.02)]" id="attach-drop" onclick="document.getElementById('attach-input').click()">
      <div class="upload-icon"><i class="ph ph-cloud-arrow-up text-2xl text-[#bfa57d]"></i></div>
      <div class="upload-text text-sm">点击或拖拽上传附件 / 插图 · 图片上传后可一键插入正文</div>
      <input type="file" id="attach-input" multiple class="hidden" onchange="uploadAttachments(this.files); this.value=''">
    </div>
  </div>
</main>
