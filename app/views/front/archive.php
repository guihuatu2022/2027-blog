<?php
/**
 * 岁月长卷（日志 + 相册合编编年时间轴 · 全展开 + 滚轮直达年份 + 滚动自动加载）
 * @var array  $years        [年 => [sortKey => [type, month, day, items]]]
 * @var array  $yearStats    [年 => ['posts' => int, 'albums' => int]]
 * @var int    $totalPosts
 * @var int    $totalAlbums
 * @var string $today        站点时区的今天 Y-m-d
 */
$yearKeys = array_keys($years);
$spanYears = count($yearKeys);
$totalAll = (int) $totalPosts + (int) $totalAlbums;
$yearStatText = static function (array $st): string {
    $parts = [];
    if (($st['posts'] ?? 0) > 0) {
        $parts[] = (int) $st['posts'] . ' 篇';
    }
    if (($st['albums'] ?? 0) > 0) {
        $parts[] = (int) $st['albums'] . ' 册';
    }
    return $parts ? implode(' · ', $parts) : '0 篇';
};

// 将时间轴切成首屏直出 + 若干惰性渲染批次（每批约 8 条，同一天/同月分组不拆散）
$batchSize = 8;
$batches = [];
$curChunk = ['items' => 0, 'parts' => []];
foreach ($years as $year => $days) {
    $isNewYear = true;
    foreach ($days as $d) {
        $cnt = count($d['items']);
        $curChunk['parts'][] = ['year' => (int) $year, 'open_year' => $isNewYear, 'group' => $d];
        $curChunk['items'] += $cnt;
        $isNewYear = false;
        if ($curChunk['items'] >= $batchSize) {
            $batches[] = $curChunk;
            $curChunk = ['items' => 0, 'parts' => []];
        }
    }
}
if ($curChunk['parts']) {
    $batches[] = $curChunk;
}

$renderGroup = static function (int $year, array $d) use ($today): void {
    $isMonthOnly = ($d['type'] ?? 'dated') === 'month_only';
    $isToday = !$isMonthOnly && sprintf('%04d-%02d-%02d', $year, $d['month'], $d['day']) === $today;
    ?>
    <div class="day-group<?= $isMonthOnly ? ' day-group-month-only' : '' ?><?= $isToday ? ' today' : '' ?>">
      <div class="date-col">
        <?php if ($isMonthOnly): ?>
          <span class="month-label month-only"><?= e(CnDate::month((int) $d['month'])) ?></span>
        <?php else: ?>
          <span class="day-num"><?= e(CnDate::day((int) $d['day'])) ?></span>
          <span class="month-label"><?= e(CnDate::month((int) $d['month'])) ?></span>
        <?php endif; ?>
      </div>
      <div class="day-entries">
        <?php foreach ($d['items'] as $it): ?>
          <?php
            $isAlbum = ($it['_type'] ?? 'post') === 'album';
            $isPrivate = $it['visibility'] === 'private';
            $isEnc = $it['visibility'] === 'password';
            $itemUrl = $isAlbum ? url('album', $it) : url('post', ['id' => $it['id']]);
            $hasTime = !$isAlbum || !empty($it['_has_time']);
          ?>
          <div class="archive-item<?= $isAlbum ? ' archive-item-album' : ' archive-item-post' ?><?= $isPrivate ? ' entry-private' : '' ?>">
            <span class="kind-tag <?= $isAlbum ? 'kind-album' : 'kind-post' ?>"><?= $isAlbum ? '【影】' : '【志】' ?></span>
            <a href="<?= $itemUrl ?>" class="entry-title"><?= e($it['title']) ?></a>
            <span class="entry-meta">
              <?php if ($isPrivate): ?><span class="private-tag"><i class="ph ph-eye-slash"></i> 私密</span><?php endif; ?>
              <?php if ($isEnc): ?><span class="private-tag"><i class="ph ph-lock-key"></i> 加密</span><?php endif; ?>
              <?php if ($hasTime): ?>
                <span class="time-tag" title="<?= e(CnDate::shichenTitle((int) ($it['_hour'] ?? 0), (string) ($it['_time'] ?? ''))) ?>"><?= e(CnDate::shichen((int) ($it['_hour'] ?? 0))) ?></span>
              <?php endif; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
};

$renderYearHeader = static function (int $year) use ($yearStats, $yearStatText): void {
    $statTxt = $yearStatText($yearStats[$year] ?? []);
    ?>
    <div class="year-marker">
      <div class="year-marker-inner">
        <span class="year-cn"><?= CnDate::year($year) ?>年</span>
        <span class="year-ganzhi">· <?= CnDate::ganzhi($year) ?></span>
        <span class="year-count">（<?= e($statTxt) ?>）</span>
      </div>
    </div>
    <?php
};

$renderChunkBody = static function (array $chunk) use ($renderGroup, $renderYearHeader): array {
    // 把同批内连续属于同一年的 group 聚合输出
    $segments = [];
    foreach ($chunk['parts'] as $part) {
        $y = $part['year'];
        $lastIdx = count($segments) - 1;
        if ($lastIdx >= 0 && $segments[$lastIdx]['year'] === $y) {
            $segments[$lastIdx]['groups'][] = $part['group'];
        } else {
            $segments[] = ['year' => $y, 'open_year' => $part['open_year'], 'groups' => [$part['group']]];
        }
    }
    return $segments;
};
?>
<main class="flex-1 tex-paper p-6 md:p-12 shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] relative">
  <header class="page-header"><div class="page-header-title"><h2><?= e(module_name('archive')) ?></h2><p><?= e(module_subtitle('archive')) ?></p></div><div class="page-header-seal"><span class="seal-bg-text">Archive</span><div class="seal-icon" style="transform:rotate(-6deg)">年</div></div></header>

  <div class="filter-bar archive-bar">
    <div class="archive-summary">
      <?php if ($totalAll > 0): ?>
        <span class="archive-stat-item">共 <strong><?= (int) $totalPosts ?></strong> 篇日志</span>
        <span class="filter-separator">·</span>
        <span class="archive-stat-item"><strong><?= (int) $totalAlbums ?></strong> 册相册</span>
        <span class="filter-separator">·</span>
        <span class="archive-stat-item">历经 <strong><?= $spanYears ?></strong> 载</span>
      <?php else: ?>
        <span class="archive-stat-item"><?= e(module_name('archive')) ?>尚空</span>
      <?php endif; ?>
    </div>
    <?php if ($spanYears > 1): ?>
      <div class="archive-year-jump">
        <span class="filter-label">岁次：</span>
        <div class="archive-dropdown" id="archive-dropdown">
          <button type="button" class="archive-dropdown-btn" id="archive-dropdown-btn" aria-haspopup="listbox" aria-expanded="false" aria-controls="archive-year-menu">
            <span id="archive-dropdown-label">直达年份…</span>
            <i class="ph ph-caret-down archive-dd-arrow" aria-hidden="true"></i>
          </button>
          <div class="archive-dropdown-menu" id="archive-year-menu" role="listbox" tabindex="-1">
            <?php foreach ($yearKeys as $yk): ?>
              <?php $statTxt = $yearStatText($yearStats[$yk] ?? []); ?>
              <button type="button" class="archive-dropdown-opt" role="option" aria-selected="false" data-year="<?= (int) $yk ?>" data-target="year-<?= (int) $yk ?>" data-label="<?= (int) $yk ?>年 · <?= e(CnDate::ganzhi((int) $yk)) ?>">
                <span class="dd-opt-year"><strong><?= (int) $yk ?></strong> <span class="dd-opt-gz">· <?= CnDate::ganzhi((int) $yk) ?></span></span>
                <span class="dd-opt-stat"><?= e($statTxt) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <div class="timeline" id="archive-timeline">
    <?php if (!$batches): ?>
      <div class="empty-state font-hand text-[#787268] py-16 text-center">长卷尚空。</div>
    <?php else: ?>
      <?php
        $firstLoaded = (int) $batches[0]['items'];
        $firstSegs = $renderChunkBody($batches[0]);
        foreach ($firstSegs as $seg):
      ?>
        <section class="year-block" id="year-<?= $seg['year'] ?>">
          <?php $renderYearHeader($seg['year']); ?>
          <div class="year-entries">
            <?php foreach ($seg['groups'] as $g): ?><?php $renderGroup($seg['year'], $g); ?><?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <?php if (count($batches) > 1): ?>
    <?php for ($bi = 1; $bi < count($batches); $bi++): ?>
      <?php
        $batch = $batches[$bi];
        $segs = $renderChunkBody($batch);
        $batchYears = implode(',', array_map(static function ($s) { return (string) $s['year']; }, $segs));
      ?>
      <template class="archive-batch" data-years="<?= e($batchYears) ?>" data-items="<?= (int) $batch['items'] ?>">
        <?php foreach ($segs as $seg): ?>
          <?php if ($seg['open_year']): ?>
            <section class="year-block" id="year-<?= $seg['year'] ?>">
              <?php $renderYearHeader($seg['year']); ?>
              <div class="year-entries">
                <?php foreach ($seg['groups'] as $g): ?><?php $renderGroup($seg['year'], $g); ?><?php endforeach; ?>
              </div>
            </section>
          <?php else: ?>
            <div class="year-cont" data-append-to="year-<?= $seg['year'] ?>">
              <?php foreach ($seg['groups'] as $g): ?><?php $renderGroup($seg['year'], $g); ?><?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
      </template>
    <?php endfor; ?>
  <?php endif; ?>

  <?php if ($totalAll > 0): ?>
    <div id="archive-sentinel" class="archive-scroll-status" data-loaded="<?= isset($firstLoaded) ? $firstLoaded : 0 ?>" data-total="<?= $totalAll ?>">
      <?php if (count($batches) > 1): ?>
        <i class="ph ph-scroll"></i> <span>向下滚动继续展卷（已展 <?= $firstLoaded ?> / <?= $totalAll ?> 项）</span>
      <?php else: ?>
        <i class="ph ph-seal-check"></i> <span>已展至长卷尽头（共 <?= $totalAll ?> 项）</span>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</main>
