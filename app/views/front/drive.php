<?php
/**
 * 个人网盘（列表）
 * @var array      $cats
 * @var bool       $hasUncat
 * @var array|null $current
 * @var string     $q
 * @var array      $result   total/total_groups/page/pages
 * @var array      $groups   分类 id => [name, private, files]
 * @var array      $volumes  分类 id => 固定卷号
 */
?>
<main class="flex-1 tex-paper flex flex-col shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] relative">
  <div class="flex-1 p-6 md:p-12">
    <header class="page-header"><div class="page-header-title"><h2><?= e(module_name('drive')) ?></h2><p><?= e(module_subtitle('drive')) ?></p></div><div class="page-header-seal"><span class="seal-bg-text">Drive</span><div class="seal-icon" style="transform:rotate(-6deg)">藏</div></div></header>
    <div class="filter-bar">
      <div class="filter-group">
        <span class="filter-label">分类索引：</span>
        <a class="index-link<?= $current ? '' : ' active' ?>" href="<?= e(url('drive', [], $q !== '' ? 'q=' . rawurlencode($q) : '')) ?>" data-drive-index="all">全部</a>
        <?php foreach ($cats as $c): ?>
          <span class="filter-separator">/</span>
          <a class="index-link<?= $current && (int) $current['id'] === (int) $c['id'] ? ' active' : '' ?>" href="<?= e(url('drive.cat', ['slug' => $c['slug']], $q !== '' ? 'q=' . rawurlencode($q) : '')) ?>" data-drive-index="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a>
        <?php endforeach; ?>
        <?php if (!empty($hasUncat) || ($current && (int) $current['id'] === 0)): ?>
          <span class="filter-separator">/</span>
          <a class="index-link<?= $current && (int) $current['id'] === 0 ? ' active' : '' ?>" href="<?= e(url('drive.cat', ['slug' => 'uncategorized'], $q !== '' ? 'q=' . rawurlencode($q) : '')) ?>" data-drive-index="0">未分类</a>
        <?php endif; ?>
      </div>
      <form class="front-search-form relative" method="get" action="<?= e(Url::formAction($current ? 'drive.cat' : 'drive', $current ? ['slug' => $current['slug']] : [])) ?>"><?= $current ? Url::formFields('drive.cat', ['slug' => $current['slug']]) : Url::formFields('drive') ?>
        <i class="ph ph-magnifying-glass absolute left-0 top-1/2 -translate-y-1/2 text-[#787268]"></i>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="检索文件或合集..." class="vintage-search pl-6" maxlength="50">
      </form>
    </div>
    <?php if ($q !== ''): ?>
      <?php $totCards = (int) ($result['total_cards'] ?? $result['total']); $totFiles = (int) ($result['total_files'] ?? $totCards); ?>
      <p class="font-hand text-sm text-[#5d5d5d] mb-6">检索「<?= e($q) ?>」，共得 <?= $totCards ?> 项<?= $totFiles > $totCards ? '（含 ' . $totFiles . ' 份文件）' : '' ?>。<a class="text-theme-red hover:underline ml-1" href="<?= ($current ? url('drive.cat', ['slug' => $current['slug']]) : url('drive')) ?>">清除检索</a></p>
    <?php endif; ?>
    <?php if (!$groups): ?><div class="empty-state font-hand text-[#787268] py-16 text-center"><?= $q !== '' ? '未寻得相关文件。' : ($current ? '此分类下暂无文件。' : '书架尚空。') ?></div><?php endif; ?>
    <?php $first = true; foreach ($groups as $catKey => $g): ?>
      <?php
        $volNo = (int) ($volumes[$catKey] ?? 1);
        $isOpen = !$current || (int) $current['id'] === (int) $catKey;
        $cards = $g['cards'] ?? [];
        $gTotalCards = (int) ($g['total_cards'] ?? count($cards));
        $gTotalFiles = (int) ($g['total_files'] ?? count($g['files'] ?? []));
      ?>
      <details<?= $isOpen ? ' open' : '' ?> id="drive-group-<?= (int) $catKey ?>" data-cat="<?= (int) $catKey ?>" class="drive-group mb-6<?= $g['private'] ? ' section-private' : '' ?>"><summary><div class="section-header flex items-center gap-3 mb-4 <?= $first ? 'mt-2' : 'mt-4' ?> text-xl font-bold font-serif text-theme-ink"><i class="ph ph-caret-right icon-arrow text-theme-red"></i><span><?= e(CnDate::volume($volNo)) ?> · <?= e($g['name']) ?></span><span class="section-count text-sm font-normal text-theme-red opacity-70 font-hand">&nbsp;(共 <?= $gTotalCards === $gTotalFiles ? $gTotalFiles . ' 份' : $gTotalCards . ' 项 · ' . $gTotalFiles . ' 份' ?>)</span><?= $g['private'] ? '<i class="ph ph-lock text-xs text-[#787268]" title="私有分类"></i>' : '' ?></div></summary>
        <?php if (!$cards): ?>
          <p class="font-hand text-sm text-[#787268] py-3 pl-2">此分类下暂无文件。</p>
        <?php else: ?>
        <div class="file-grid">
        <?php foreach ($cards as $card): ?>
          <?php if (!empty($card['is_collection'])): ?>
            <?php
              $firstItem = $card['first'];
              $colPriv = ($card['visibility'] ?? 'public') === 'private';
              $colCls = 'file-card file-card-collection' . ($colPriv ? ' file-private' : '');
              $colIcon = ($card['file_type'] ?? '') === 'audio' ? 'ph-vinyl-record' : 'ph-books';
            ?>
            <a class="<?= $colCls ?> no-underline" href="<?= url('drive-file', ['id' => $firstItem['id']]) ?>" title="<?= e($card['collection']) ?>（点击查看第 1 <?= e($card['unit']) ?>）">
              <span class="collection-badge"><?= (int) $card['count'] ?> <?= e($card['unit']) ?></span>
              <?php if ($colPriv): ?><span class="lock-icon collection-lock"><i class="ph ph-lock"></i></span><?php endif; ?>
              <div class="icon-c"><i class="ph <?= $colIcon ?>"></i></div>
              <div class="file-name"><?= e($card['collection']) ?></div>
              <div class="file-meta">共 <?= (int) $card['count'] ?> <?= e($card['unit']) ?> · <?= e(Storage::human((int) $card['total_size'])) ?></div>
            </a>
          <?php else: ?>
            <?php
              $f = $card['file'];
              $cls = 'file-card' . ($f['visibility'] === 'private' ? ' file-private' : '');
            ?>
            <a class="<?= $cls ?> no-underline" href="<?= url('drive-file', ['id' => $f['id']]) ?>">
              <div class="icon-c"><i class="ph <?= Upload::icon((string) $f['file_type']) ?>"></i></div>
              <div class="file-name"><?= e($f['name']) ?></div>
              <div class="file-meta"><?= e(Storage::human((int) $f['size'])) ?></div>
              <?php if ($f['visibility'] === 'private'): ?><span class="lock-icon"><i class="ph ph-lock"></i></span><?php endif; ?>
            </a>
          <?php endif; ?>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </details>
    <?php $first = false; endforeach; ?>
  </div>
  <?php View::partial('pagination', [
      'page'   => $result['page'],
      'pages'  => $result['pages'],
      'route'  => $current ? 'drive.cat' : 'drive',
      'params' => $current ? ['slug' => $current['slug']] : [],
      'query'  => array_filter(['q' => $q]),
  ]); ?>
</main>
<script>
(function () {
  var links = document.querySelectorAll('.index-link[data-drive-index]');
  var groups = document.querySelectorAll('details.drive-group[data-cat]');
  if (!links.length || !groups.length) return;

  function setActive(key) {
    links.forEach(function (l) {
      l.classList.toggle('active', l.getAttribute('data-drive-index') === String(key));
    });
  }

  function focusGroup(key, doScroll) {
    if (key === 'all') {
      setActive('all');
      groups.forEach(function (d) { d.open = true; });
      return true;
    }
    var target = document.getElementById('drive-group-' + key);
    if (!target) return false;
    setActive(key);
    groups.forEach(function (d) { d.open = (d === target); });
    if (doScroll) {
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    return true;
  }

  var canClientSwitch = <?= (!$current && $q === '' && (int) $result['pages'] <= 1) ? 'true' : 'false' ?>;
  links.forEach(function (link) {
    link.addEventListener('click', function (e) {
      if (!canClientSwitch) return;
      var key = this.getAttribute('data-drive-index') || 'all';
      if (key === 'all') {
        e.preventDefault();
        focusGroup('all', false);
        if (window.history && history.replaceState) {
          history.replaceState(null, '', <?= json_encode(url('drive'), JSON_UNESCAPED_SLASHES) ?>);
        }
        return;
      }
      if (focusGroup(key, true)) {
        e.preventDefault();
        if (window.history && history.replaceState) {
          history.replaceState(null, '', '#drive-group-' + key);
        }
      }
    });
  });

  var hashMatch = (location.hash || '').match(/^#drive-group-(\d+)$/);
  if (hashMatch) {
    focusGroup(hashMatch[1], true);
  } else {
    var initCat = <?= $current ? json_encode((string) $current['id']) : 'null' ?>;
    if (initCat !== null) {
      focusGroup(initCat, true);
    }
  }
})();
</script>
