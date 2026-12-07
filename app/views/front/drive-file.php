<?php
/**
 * 文件详情（书册案台 + 同卷选集 + 内容提要 + 读者留笺 + 书斋展卷台）
 * @var array $file
 * @var array $fileMeta
 * @var array $collectionItems
 * @var array $playlist
 */
$kind = (string) $file['file_type'];
$extLower = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
$isCode = in_array($extLower, ['php', 'js', 'mjs', 'cjs', 'ts', 'tsx', 'jsx', 'py', 'go', 'rs', 'java', 'c', 'cpp', 'cc', 'h', 'hpp', 'cs', 'rb', 'sh', 'bash', 'zsh', 'sql', 'css', 'scss', 'less', 'vue', 'svelte', 'json', 'yaml', 'yml', 'toml', 'ini', 'xml', 'conf', 'diff', 'patch'], true);
$visualKey = $isCode ? 'code' : ($extLower === 'lrc' ? 'txt' : $kind);
$kindLabel = ['image' => '图片', 'video' => '视频', 'audio' => '音频', 'pdf' => 'PDF 文档', 'doc' => '文档', 'txt' => '文本', 'zip' => '压缩包', 'app' => '软件', 'code' => '代码', 'file' => '文件'][$visualKey] ?? '文件';
$ext = strtoupper($extLower) ?: 'FILE';
$visualIcon = ['image' => 'ph-image', 'video' => 'ph-film-strip', 'audio' => 'ph-music-notes', 'pdf' => 'ph-book-bookmark', 'doc' => 'ph-book-open-text',
    'txt' => 'ph-scroll', 'zip' => 'ph-package', 'app' => 'ph-app-window', 'code' => 'ph-code', 'file' => 'ph-file'][$visualKey] ?? 'ph-file';
$dl = url('drive.download', ['id' => $file['id']]);
$canPreview = !empty($fileMeta['can_preview']);
$dt = Time::local($file['created_at']);
$cnDate = Lunar::formatCnWithSolar($dt);
$collectionName = trim((string) ($file['collection'] ?? ''));
View::start('after');
?>
<!-- 书斋展卷台（宽幅多格式预览） -->
<div id="preview-modal" class="preview-modal hidden" role="dialog" aria-modal="true" aria-label="书斋展卷台" onclick="closePreview()">
  <div class="preview-container" id="preview-container" onclick="event.stopPropagation()">
    <div class="preview-main">
      <header class="preview-topbar">
        <div class="preview-title-wrap">
          <i class="ph ph-book-open-text preview-title-icon" id="preview-mode-icon"></i>
          <span class="preview-title-text" id="preview-title"></span>
          <span class="preview-ep-badge hidden" id="preview-ep-badge"></span>
        </div>
        <div class="preview-toolbar" id="preview-toolbar"></div>
      </header>
      <div class="preview-stage">
        <div id="viewer-content" class="viewer-content">加载中...</div>
        <div id="preview-countdown" class="preview-countdown hidden">
          <span id="preview-countdown-text"></span>
          <button type="button" class="preview-cd-btn is-primary" onclick="playNextNow()">立即连播</button>
          <button type="button" class="preview-cd-btn" onclick="cancelAutoNext()">取消</button>
        </div>
      </div>
    </div>
    <aside class="preview-sidebar hidden" id="preview-sidebar" aria-label="同卷选集">
      <div class="preview-sidebar-head">
        <div class="preview-sidebar-title">
          <span><i class="ph ph-playlist"></i> 同卷选集</span>
          <span class="preview-sidebar-count" id="preview-sidebar-count"></span>
        </div>
        <label class="preview-autoplay-label" id="preview-autoplay-wrap">
          <input type="checkbox" id="preview-autoplay-toggle" checked>
          <span>自动连播</span>
        </label>
      </div>
      <div class="preview-playlist" id="preview-playlist"></div>
    </aside>
  </div>
</div>
<?php View::end(); ?>
<main class="flex-1 tex-paper p-6 md:p-12 shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] flex flex-col relative">
  <header class="fd-header">
    <a href="<?= url('drive') ?>" class="fd-back"><i class="ph ph-arrow-left"></i> 返回<?= e(module_name('drive')) ?></a>
    <?php if (is_admin()): ?><a href="<?= url('admin/drive', [], 'q=' . rawurlencode($file['name'])) ?>" class="fd-admin-link admin-only"><i class="ph ph-pencil-simple"></i> 在后台管理此文件</a><?php endif; ?>
  </header>
  <?php if (is_admin() && !empty($file['is_hidden'])): ?>
  <div class="fd-hidden-banner admin-only" role="status">
    <i class="ph ph-eye-slash"></i>
    <span>当前文件处于隐藏状态，仅管理员可见</span>
  </div>
  <?php endif; ?>

  <section class="file-showcase">
    <div class="file-visual<?= $canPreview ? ' is-previewable' : '' ?>"<?= $canPreview ? ' role="button" tabindex="0" title="点击在线展卷" onclick="previewFile()" onkeydown="if(event.key===\'Enter\'||event.key===\' \'){event.preventDefault();previewFile();}"' : '' ?>>
      <i class="ph <?= $visualIcon ?> visual-icon"></i>
      <span class="visual-ext"><?= e($ext) ?></span>
      <span class="visual-kind"><?= e($kindLabel) ?></span>
      <?php if ($canPreview): ?><span class="visual-hover-tip"><i class="ph ph-book-open-text"></i> 点击展卷</span><?php endif; ?>
    </div>
    <div class="file-details">
      <span class="file-category-tag"><?= e($file['category_name'] ?: '未分类') ?></span>
      <?php if ($file['visibility'] === 'private' || ($file['category_visibility'] ?? '') === 'private'): ?><span class="file-category-tag file-tag-lock"><i class="ph ph-lock"></i> 私有</span><?php endif; ?>
      <?php if (is_admin() && !empty($file['is_hidden'])): ?><span class="file-category-tag file-tag-lock"><i class="ph ph-eye-slash"></i> 已隐藏</span><?php endif; ?>
      <h1 class="file-title" id="fd-file-title"><?= e($file['name']) ?></h1>
      <div class="meta-grid">
        <span class="meta-label">文件规格：</span><span id="fd-meta-spec"><?= e(Storage::human((int) $file['size'])) ?> · <?= e($kindLabel) ?><?php if ($canPreview): ?><span class="meta-preview-dot"> · 可在线展卷</span><?php endif; ?></span>
        <span class="meta-label">收录时间：</span><span id="fd-meta-date"><?= e($cnDate) ?></span>
        <span class="meta-label">取阅次数：</span><span id="fd-meta-downloads"><?= number_format((int) $file['downloads']) ?> 次</span>
      </div>
      <div class="action-bar">
        <?php if ($canPreview): ?><button type="button" class="btn-preview" id="fd-preview-btn" onclick="previewFile()"><i class="ph ph-book-open-text"></i> 展卷预览</button><?php endif; ?>
        <a class="btn-download" id="fd-download-btn" href="<?= e($dl) ?>"><i class="ph ph-download-simple"></i> 取阅典籍</a>
        <button type="button" class="btn-share" onclick="shareFile()"><i class="ph ph-share-network"></i> 分享</button>
      </div>
    </div>
  </section>

  <?php if (count($collectionItems) > 1): ?>
  <section class="collection-shelf" id="collection-shelf">
    <h3 class="collection-shelf-title">
      <i class="ph ph-books"></i>
      <span>同卷选集</span>
      <span class="collection-shelf-name">「<?= e($collectionName) ?>」</span>
      <span class="collection-shelf-count">共 <?= count($collectionItems) ?> 卷</span>
    </h3>
    <div class="collection-shelf-grid">
      <?php foreach ($collectionItems as $idx => $item): ?>
        <?php $isCurrent = (int) $item['id'] === (int) $file['id']; ?>
        <a class="collection-ep-card<?= $isCurrent ? ' active' : '' ?>" href="<?= e(url('drive-file', ['id' => $item['id']])) ?>" data-file-id="<?= (int) $item['id'] ?>" onclick="return selectCollectionItem(event, <?= (int) $item['id'] ?>)">
          <span class="ep-num"><?= sprintf('%02d', $idx + 1) ?></span>
          <span class="ep-info">
            <span class="ep-name" title="<?= e($item['name']) ?>"><?= e($item['name']) ?></span>
            <span class="ep-size"><?= e(Storage::human((int) $item['size'])) ?></span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="file-abstract">
    <h3 class="abstract-title"><i class="ph ph-scroll text-[#8b3a3a]"></i> 内容提要</h3>
    <?php if (trim((string) $file['description']) !== ''): ?>
      <div class="abstract-content article-body">
        <?= Markdown::toHtml((string) $file['description']) ?>
      </div>
    <?php else: ?>
      <div class="abstract-content abstract-empty">
        <p class="text-[#a89f91]">主人尚未为此卷撰写提要。</p>
      </div>
    <?php endif; ?>
  </section>

  <?php View::partial('comments', ['type' => 'drive', 'id' => (int) $file['id'], 'heading' => '读者留笺', 'placeholder' => '先生/女士 若有心得或疑问，请在此挥毫...']); ?>
</main>
<script>
window.SY_DRIVE_FILE = <?= json_encode([
    'current'    => $fileMeta,
    'playlist'   => $playlist,
    'collection' => $collectionName,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
