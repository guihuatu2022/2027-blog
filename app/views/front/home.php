<?php
/**
 * 博客首页
 * 最近日志、最近相册均来自数据库
 * @var array $posts
 */
?>
<main class="flex-1 flex flex-col tex-paper p-6 md:p-12 shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] relative">
  
  <span class="watermark watermark-tl">立</span>
  <span class="watermark watermark-br">印</span>

  <header class="page-header page-header-home relative z-10">
    <?php list($cnYear, $cnLunar) = Lunar::heading(); ?>
    <div id="lunar-date" class="page-header-title">
      <h2><?= e($cnYear) ?></h2>
      <p><?= e($cnLunar) ?></p>
    </div>
    <div class="page-header-seal"><span class="seal-bg-text">Home</span><div class="seal-icon hero-seal-lg" style="transform:rotate(12deg)">阅</div></div>
  </header>

  <article class="relative z-10 flex-1">
    <div class="mb-12">
<?php foreach (array_values(array_filter(array_map('trim', explode("\n", (string) setting('epigraph'))), 'strlen')) as $i => $line): ?>
  <p class="leading-loose indent-8 font-hand text-lg<?= $i > 0 ? ' mt-4' : '' ?>"><?= e($line) ?></p>
<?php endforeach; ?>
  <p class="text-theme-red text-sm mt-4 text-right opacity-80 font-serif">—— 题记</p>
</div>
<div class="home-section-head">
  <h3 class="section-title font-serif">最近文字</h3>
  <a href="<?= url('posts', []) ?>" class="home-more-link">全部<?= e(module_name('posts')) ?> <i class="ph ph-arrow-right"></i></a>
</div>
<div class="recent-grid">
<?php if (!$posts): ?>
  <div class="empty-state font-hand text-[#787268]">书页尚空，静待落笔。</div>
<?php endif; ?>
<?php foreach ($posts as $p): ?>
  <a href="<?= url('post', ['id' => $p['id']]) ?>" class="recent-card"<?= $p['is_pinned'] ? ' data-pinned="1"' : '' ?>>
    <div class="card-category"><?php if ($p['is_pinned']): ?><span class="tag tag-yellow mr-1">置顶</span> <?php endif; ?><?= e(Time::dot($p['published_at'])) ?> · <?= e($p['category_name'] ?: module_name('posts')) ?></div>
    <h4><?= e($p['title']) ?></h4>
    <p><?= e($p['excerpt']) ?></p>
  </a>
<?php endforeach; ?>
</div>
<?php $albums = Album::recent(2); if ($albums): ?>
<div class="home-section-head">
  <h3 class="section-title font-serif">近期光影</h3>
  <a href="<?= url('albums', []) ?>" class="home-more-link">全部<?= e(module_name('albums')) ?> <i class="ph ph-arrow-right"></i></a>
</div>
<div class="recent-grid">
<?php foreach ($albums as $al): ?>
  <a href="<?= url('album', ['slug' => $al['slug']]) ?>" class="recent-card recent-album">
    <div class="recent-album-cover"><img src="<?= e(Album::cover($al)) ?>" alt="<?= e($al['title']) ?>" loading="lazy" decoding="async"></div>
    <div class="card-category"><?= e(Album::formatShort($al)) ?> · <?= e($al['category_name'] ?: module_name('albums')) ?> · 共 <?= (int) ($al['visible_photo_count'] ?? $al['photo_count']) ?> 张</div>
    <h4><?= e($al['title']) ?></h4>
    <p><?= e(Markdown::excerpt((string) $al['description'], 40) ?: ($al['location'] ?: '')) ?></p>
  </a>
<?php endforeach; ?>
</div>
<?php endif; ?>
  </article>
  <footer class="home-uptime relative z-10">本站已稳定运行 <span class="home-uptime-days"><?= Time::runningDays() ?></span> 天</footer>
</main>
