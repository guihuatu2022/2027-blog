<?php
/**
 * 生活相册（列表）
 * @var array      $cats
 * @var array|null $current
 * @var string     $q
 * @var array      $result   total/total_years/page/pages
 * @var array      $years    [年 => [相册...]]
 * @var array      $volumes  [年 => 固定卷号]
 */
$rot = ['2', '-1', '1.5', '-2', '1', '-1.5'];
View::start('after');
View::partial('encrypt-modal');
View::end(); ?>
<main class="flex-1 tex-paper flex flex-col shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] relative">
  <div class="flex-1 p-6 md:p-12">
    <header class="page-header"><div class="page-header-title"><h2><?= e(module_name('albums')) ?></h2><p><?= e(module_subtitle('albums')) ?></p></div><div class="page-header-seal"><span class="seal-bg-text">Album</span><div class="seal-icon" style="transform:rotate(6deg)">影</div></div></header>

    <div class="filter-bar">
      <div class="filter-group">
        <span class="filter-label">分类索引：</span>
        <a class="index-link<?= $current ? '' : ' active' ?>" href="<?= url('albums', [], $q !== '' ? 'q=' . rawurlencode($q) : '') ?>">全部</a>
        <?php foreach ($cats as $c): ?><span class="filter-separator">/</span><a class="index-link<?= $current && (int) $current['id'] === (int) $c['id'] ? ' active' : '' ?>" href="<?= url('albums.cat', ['slug' => $c['slug']], $q !== '' ? 'q=' . rawurlencode($q) : '') ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
      </div>
      <form class="front-search-form relative" method="get" action="<?= e(Url::formAction($current ? 'albums.cat' : 'albums', $current ? ['slug' => $current['slug']] : [])) ?>"><?= $current ? Url::formFields('albums.cat', ['slug' => $current['slug']]) : Url::formFields('albums') ?>
        <i class="ph ph-magnifying-glass absolute left-0 top-1/2 -translate-y-1/2 text-[#787268]"></i>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="检索回忆..." class="vintage-search pl-6" maxlength="50">
      </form>
    </div>

    <?php if ($q !== ''): ?>
      <p class="font-hand text-sm text-[#5d5d5d] mb-6">检索「<?= e($q) ?>」，共得 <?= (int) $result['total'] ?> 个相册。<a class="text-theme-red hover:underline ml-1" href="<?= ($current ? url('albums.cat', ['slug' => $current['slug']]) : url('albums')) ?>">清除检索</a></p>
    <?php endif; ?>

    <?php if (!$years): ?><div class="empty-state font-hand text-[#787268] py-16 text-center"><?= $q !== '' ? '未寻得相关相册。' : '相册尚空，静待光影。' ?></div><?php endif; ?>

    <?php $first = true; foreach ($years as $y => $list): ?>
      <?php $volNo = (int) ($volumes[$y] ?? 1); ?>
      <details <?= $first ? 'open ' : '' ?>class="mb-6 year-section"><summary><div class="section-header flex items-center gap-3 text-xl font-bold <?= $first ? 'text-theme-ink mb-6' : 'text-[#5d5d5d] mb-4' ?>"><i class="ph ph-caret-right icon-arrow <?= $first ? 'text-theme-red' : 'text-[#787268]' ?>"></i><span><?= e(CnDate::volume($volNo)) ?> · <?= CnDate::year((int) $y) ?>年</span><span class="year-ganzhi text-sm font-normal text-[#787268]">&nbsp;<?= CnDate::ganzhi((int) $y) ?>年</span><span class="section-count text-sm font-normal text-theme-red opacity-70 font-hand">&nbsp;(共 <?= count($list) ?> 册)</span></div></summary>
        <div class="album-year-wrap pl-4 border-l border-theme-line ml-2 mt-4"><div class="masonry-grid">
        <?php foreach ($list as $i => $a): ?>
          <?php $r = $rot[$i % count($rot)]; ?>
          <?php if ($a['visibility'] === 'password' && !Access::unlocked('album', $a)): ?>
            <div class="album-card envelope-card" style="--card-rot:<?= $r ?>;transform:rotate(<?= $r ?>deg)" data-unlock-url="<?= e(url('album.unlock', ['id' => $a['id']])) ?>" onclick="openAlbumUnlock(<?= e(json_encode($a['title'], JSON_UNESCAPED_UNICODE)) ?>, this.getAttribute('data-unlock-url'))">
              <div class="tape tape-red"></div><div class="wax-seal">密</div>
              <div class="album-info mt-0"><h3 class="font-serif text-[#5d5d5d] text-lg font-bold tracking-widest"><?= e($a['title']) ?></h3><p class="font-hand text-theme-red text-sm mt-1">点击启封</p><div class="album-meta mt-2"><span><?= e(Album::formatShort($a)) ?></span></div></div>
            </div>
          <?php else: ?>
            <a class="album-card<?= $a['visibility'] === 'private' ? ' negative-film entry-private' : '' ?> no-underline block" href="<?= url('album', $a) ?>" style="--card-rot:<?= $r ?>;transform:rotate(<?= $r ?>deg)">
              <div class="tape<?= $i % 3 === 0 ? ' tape-blue' : '' ?>"></div>
              <div class="overflow-hidden <?= $a['visibility'] === 'private' ? 'bg-black sy-img-stage is-loading' : 'album-cover-box sy-img-stage is-loading' ?> mb-2"><img src="<?= e(Album::cover($a)) ?>" alt="<?= e($a['title']) ?>" loading="lazy" decoding="async" class="w-full h-full object-cover album-cover-img transition-all duration-700"></div>
              <div class="album-info"><h3 class="album-title<?= $a['visibility'] === 'private' ? ' text-theme-red' : '' ?>"><?= $a['visibility'] === 'private' ? '【私藏】' : '' ?><?= e($a['title']) ?></h3><div class="album-meta"><span><?= e(Album::formatShort($a)) ?></span><span>·</span><span>共 <?= (int) ($a['visible_photo_count'] ?? $a['photo_count']) ?> 张</span></div></div>
            </a>
          <?php endif; ?>
        <?php endforeach; ?>
        </div></div>
      </details>
    <?php $first = false; endforeach; ?>
  </div>
  <?php View::partial('pagination', [
      'page'   => $result['page'],
      'pages'  => $result['pages'],
      'route'  => $current ? 'albums.cat' : 'albums',
      'params' => $current ? ['slug' => $current['slug']] : [],
      'query'  => array_filter(['q' => $q]),
  ]); ?>
</main>
