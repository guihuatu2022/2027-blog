<?php
/**
 * 岁月日志（列表）
 * @var array      $cats
 * @var array|null $current
 * @var string     $q
 * @var string     $tag
 * @var array      $result   total/total_years/page/pages
 * @var array      $groups   [年 => [月 => [文章]]]
 * @var array      $counts   [年 => 篇数]
 * @var array      $volumes  [年 => 固定卷号]
 */
$tag = (string) ($tag ?? '');
$filterQs = http_build_query(array_filter(['q' => $q, 'tag' => $tag], 'strlen'));
View::start('after');
View::partial('encrypt-modal');
View::end();
$years = array_keys($groups);
$firstYear = $years ? $years[0] : 0;
?>
<main class="flex-1 tex-paper flex flex-col shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] relative">
  <div class="flex-1 p-6 md:p-12">
    <header class="page-header"><div class="page-header-title"><h2><?= e(module_name('posts')) ?></h2><p><?= e(module_subtitle('posts')) ?></p></div><div class="page-header-seal"><span class="seal-bg-text">Journal</span><div class="seal-icon" style="transform:rotate(-6deg)">录</div></div></header>

    <div class="filter-bar">
      <div class="filter-group">
        <span class="filter-label">分类索引：</span>
        <a class="index-link<?= $current ? '' : ' active' ?>" href="<?= url('posts', [], $filterQs) ?>">全部</a>
        <?php foreach ($cats as $c): ?>
          <span class="filter-separator">/</span>
          <a class="index-link<?= $current && (int) $current['id'] === (int) $c['id'] ? ' active' : '' ?>" href="<?= url('posts.cat', ['slug' => $c['slug']], $filterQs) ?>"><?= e($c['name']) ?></a>
        <?php endforeach; ?>
        <?php if (!empty($hasUncat) || ($current && (int) $current['id'] === 0)): ?>
          <span class="filter-separator">/</span>
          <a class="index-link<?= $current && (int) $current['id'] === 0 ? ' active' : '' ?>" href="<?= url('posts.cat', ['slug' => 'uncategorized'], $filterQs) ?>">未分类</a>
        <?php endif; ?>
      </div>
      <form class="front-search-form relative" method="get" action="<?= e(Url::formAction($current ? 'posts.cat' : 'posts', $current ? ['slug' => $current['slug']] : [])) ?>"><?= $current ? Url::formFields('posts.cat', ['slug' => $current['slug']]) : Url::formFields('posts') ?>
        <?php if ($tag !== ''): ?><input type="hidden" name="tag" value="<?= e($tag) ?>"><?php endif; ?>
        <i class="ph ph-magnifying-glass absolute left-0 top-1/2 -translate-y-1/2 text-[#787268]"></i>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="检索往事..." class="vintage-search pl-6" maxlength="50">
      </form>
    </div>

    <?php if ($q !== '' || $tag !== ''): ?>
      <p class="font-hand text-sm text-[#5d5d5d] mb-6 flex items-center flex-wrap gap-2">
        <?php if ($tag !== ''): ?>
          <span>标签 <span class="post-tag-chip active"><i class="ph ph-tag"></i> <?= e($tag) ?></span></span>
          <a class="text-theme-red hover:underline" href="<?= ($current ? url('posts.cat', ['slug' => $current['slug']], $q !== '' ? 'q=' . rawurlencode($q) : '') : url('posts', [], $q !== '' ? 'q=' . rawurlencode($q) : '')) ?>">清除标签</a>
        <?php endif; ?>
        <?php if ($q !== ''): ?>
          <span>检索「<?= e($q) ?>」</span>
          <a class="text-theme-red hover:underline" href="<?= ($current ? url('posts.cat', ['slug' => $current['slug']], $tag !== '' ? 'tag=' . rawurlencode($tag) : '') : url('posts', [], $tag !== '' ? 'tag=' . rawurlencode($tag) : '')) ?>">清除检索</a>
        <?php endif; ?>
        <span>，共得 <?= (int) $result['total'] ?> 篇。</span>
      </p>
    <?php endif; ?>

    <?php if (!$groups): ?>
      <div class="empty-state font-hand text-[#787268] py-16 text-center"><?= ($q !== '' || $tag !== '') ? '未寻得相关文字。' : '书页尚空，静待落笔。' ?></div>
    <?php endif; ?>

    <?php foreach ($groups as $year => $months): ?>
      <?php $isFirst = $year === $firstYear; $count = (int) ($counts[$year] ?? 0); $volNo = (int) ($volumes[$year] ?? 1); ?>
      <details <?= $isFirst ? 'open ' : '' ?>class="mb-6">
        <summary><div class="section-header flex items-center gap-3 text-xl font-bold <?= $isFirst ? 'text-theme-ink mb-6' : 'text-[#5d5d5d] mb-4' ?>">
          <i class="ph ph-caret-right icon-arrow <?= $isFirst ? 'text-theme-red' : 'text-[#787268]' ?>"></i>
          <span><?= e(CnDate::volume($volNo)) ?> · <?= CnDate::year((int) $year) ?>年</span>
          <span class="year-ganzhi text-sm font-normal text-[#787268]">&nbsp;<?= CnDate::ganzhi((int) $year) ?>年</span>
          <span class="section-count text-sm font-normal text-theme-red opacity-70 font-hand">&nbsp;(共 <?= $count ?> 篇)</span>
        </div></summary>
        <div class="year-section-month">
          <?php foreach ($months as $month => $list): ?>
          <div class="mb-8"><h4 class="entry-month"><?= e(CnDate::monthSeason($month)) ?></h4>
            <ul class="space-y-4 list-none p-0">
              <?php foreach ($list as $p): ?>
                <?php
                  $enc = $p['visibility'] === 'password' && !is_admin();
                  $cls = 'journal-entry' . ($isFirst ? '' : ' is-archived') . ($p['visibility'] === 'password' ? ' entry-encrypted' : '') . ($p['visibility'] === 'private' ? ' entry-private' : '');
                  $cat = $p['category_name'] ?: '未分类';
                ?>
                <li class="<?= $cls ?>" data-category="<?= e($cat) ?>"<?= $enc ? ' data-unlock-url="' . e(url('post.unlock', ['id' => $p['id']])) . '"' : '' ?>>
                  <a href="<?= url('post', ['id' => $p['id']]) ?>" class="journal-entry-link">
                    <span class="journal-entry-title-wrap">
                      <span class="category-tag">【<?= e($cat) ?>】</span>
                      <span class="entry-title-text" title="<?= e($p['title']) ?>"><?= e($p['title']) ?></span>
                      <?php if ($p['is_pinned']): ?><i class="ph-fill ph-push-pin status-icon text-theme-red" title="置顶"></i><?php endif; ?>
                      <?php if ($p['visibility'] === 'password'): ?><i class="ph ph-lock-key status-icon status-lock-key" title="加密内容"></i><?php endif; ?>
                      <?php if ($p['visibility'] === 'private'): ?><i class="ph ph-eye-slash status-icon status-private" title="仅自己可见"></i><?php endif; ?>
                    </span>
                    <span class="toc-leader" aria-hidden="true"></span>
                    <span class="journal-entry-date text-sm font-serif <?= $isFirst ? 'text-theme-red' : 'text-[#787268]' ?> font-bold"><?= e(CnDate::month($month) . CnDate::day($p['_day'])) ?></span>
                  </a>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
          <?php endforeach; ?>
        </div>
      </details>
    <?php endforeach; ?>
  </div>
  <?php View::partial('pagination', [
      'page' => $result['page'], 'pages' => $result['pages'],
      'route' => $current ? 'posts.cat' : 'posts', 'params' => $current ? ['slug' => $current['slug']] : [],
      'query' => array_filter(['q' => $q, 'tag' => $tag], 'strlen'),
  ]); ?>
</main>
