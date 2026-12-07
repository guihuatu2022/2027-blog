<?php
/**
 * 常用导航
 * @var array $groups 分类 id => [id, slug, name, private, sites]
 */
?>
<main class="flex-1 tex-paper p-6 md:p-12 shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] relative">
  <header class="page-header"><div class="page-header-title"><h2><?= e(module_name('nav')) ?></h2><p><?= e(module_subtitle('nav')) ?></p></div><div class="page-header-seal"><span class="seal-bg-text">Link</span><div class="seal-icon" style="transform:rotate(6deg)">引</div></div></header>
  <div class="filter-bar">
    <div class="filter-group"><span class="filter-label">分类索引：</span><a class="index-link active" href="#all" data-nav-index="all">全部</a>
      <?php foreach ($groups as $g): ?><span class="filter-separator">/</span><a class="index-link" href="#nav-group-<?= (int) $g['id'] ?>" data-nav-index="<?= (int) $g['id'] ?>"><?= e($g['name']) ?></a><?php endforeach; ?></div>
    <div class="front-search-form relative"><i class="ph ph-magnifying-glass absolute left-0 top-1/2 -translate-y-1/2 text-[#787268]"></i><input type="search" id="nav-search" placeholder="搜索名帖..." class="vintage-search pl-6"></div>
  </div>
  <?php if (!$groups): ?><div class="empty-state font-hand text-[#787268] py-16 text-center">名帖尚空。</div><?php endif; ?>
  <div class="empty-state font-hand text-[#787268] py-16 text-center hidden" id="nav-filter-empty">没有找到符合条件的好站，换个词试试？<button type="button" class="text-theme-red underline ml-2 bg-transparent border-0 cursor-pointer font-hand" onclick="resetNavFilter()">重置筛选</button></div>
  <?php $first = true; foreach ($groups as $g): ?>
    <details open id="nav-group-<?= (int) $g['id'] ?>" data-cat="<?= (int) $g['id'] ?>" class="nav-group mb-6<?= $g['private'] ? ' section-private' : '' ?>"><summary><div class="section-header flex items-center gap-3 mb-3 <?= $first ? 'mt-2' : 'mt-6' ?> text-xl font-bold font-serif text-[#2c2c2c]"><i class="ph ph-caret-right icon-arrow"></i><span><?= e($g['name']) ?></span><span class="section-count text-sm font-normal text-theme-red opacity-70 font-hand">&nbsp;(共 <?= count($g['sites']) ?> 站)</span><?= $g['private'] ? '<i class="ph ph-lock text-xs text-[#787268]" title="私有分类"></i>' : '' ?></div></summary>
      <?php if (!$g['sites']): ?>
        <p class="font-hand text-sm text-[#787268] py-3 pl-2">此分类下暂无好站。</p>
      <?php else: ?>
      <div class="card-grid">
      <?php foreach ($g['sites'] as $s): ?>
        <a href="<?= e($s['url']) ?>" target="_blank" rel="noopener noreferrer" class="site-card<?= $g['private'] ? ' site-card-p' : '' ?>" data-category="<?= e($g['name']) ?>" data-search="<?= e(mb_strtolower($s['title'] . ' ' . $s['description'] . ' ' . $s['url'])) ?>">
          <div class="card-i<?= (string) $s['favicon'] !== '' ? ' has-favicon' : '' ?>"><?php if ((string) $s['favicon'] !== ''): ?><img src="<?= e($s['favicon']) ?>" alt="" class="site-favicon" loading="lazy" decoding="async"><?php else: ?><i class="ph <?= e($s['icon'] ?: 'ph-globe-simple') ?>"></i><?php endif; ?></div>
          <div class="card-c"><div class="card-t"><?= e($s['title']) ?></div><div class="card-d"><?= e($s['description'] ?: parse_url($s['url'], PHP_URL_HOST)) ?></div></div>
        </a>
      <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </details>
  <?php $first = false; endforeach; ?>
</main>
<script>
(function () {
  var box = document.getElementById('nav-search');
  var links = document.querySelectorAll('.index-link[data-nav-index]');
  var emptyEl = document.getElementById('nav-filter-empty');
  var cards = document.querySelectorAll('.site-card[data-search]');
  var groups = document.querySelectorAll('details.nav-group[data-cat]');

  function setActive(key) {
    links.forEach(function (l) {
      l.classList.toggle('active', l.getAttribute('data-nav-index') === String(key));
    });
  }

  function applySearch() {
    var q = box ? box.value.trim().toLowerCase() : '';
    if (!q) {
      cards.forEach(function (c) { c.style.display = ''; });
      groups.forEach(function (d) { d.style.display = ''; });
      if (emptyEl) emptyEl.classList.add('hidden');
      return;
    }
    var visibleCount = 0;
    cards.forEach(function (c) {
      var show = (c.getAttribute('data-search') || '').indexOf(q) > -1;
      c.style.display = show ? '' : 'none';
      if (show) visibleCount++;
    });
    groups.forEach(function (d) {
      var any = Array.prototype.some.call(d.querySelectorAll('.site-card'), function (c) { return c.style.display !== 'none'; });
      d.style.display = any ? '' : 'none';
      if (any) d.open = true;
    });
    if (emptyEl) {
      emptyEl.classList.toggle('hidden', cards.length === 0 || visibleCount > 0);
    }
  }

  function focusGroup(key, doScroll) {
    if (box && box.value.trim() !== '') {
      box.value = '';
      applySearch();
    }
    if (key === 'all') {
      setActive('all');
      groups.forEach(function (d) { d.open = true; });
      return;
    }
    var target = document.getElementById('nav-group-' + key);
    if (!target) return;
    setActive(key);
    groups.forEach(function (d) { d.open = (d === target); });
    if (doScroll) {
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  window.resetNavFilter = function () {
    if (box) box.value = '';
    applySearch();
    focusGroup('all', false);
  };

  links.forEach(function (link) {
    link.addEventListener('click', function (e) {
      e.preventDefault();
      var key = this.getAttribute('data-nav-index') || 'all';
      focusGroup(key, key !== 'all');
      if (window.history && history.replaceState) {
        history.replaceState(null, '', key === 'all' ? location.pathname + location.search : '#nav-group-' + key);
      }
    });
  });

  if (box) {
    box.addEventListener('input', applySearch);
    box.addEventListener('search', applySearch);
  }

  var hashMatch = (location.hash || '').match(/^#nav-group-(\d+)$/);
  if (hashMatch) {
    focusGroup(hashMatch[1], true);
  }
})();
</script>
