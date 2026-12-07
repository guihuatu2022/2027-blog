<?php
/**
 * 相册详情（照片墙 + 灯箱）
 * @var array      $album
 * @var bool       $unlocked
 * @var array      $photos
 * @var array|null $cat
 */
$rot = ['-2deg', '1.5deg', '-3deg', '0.5deg', '2deg', '-1deg'];
View::start('after');
View::partial('lightbox');
View::partial('encrypt-modal');
View::end(); ?>
<main class="flex-1 album-detail-main tex-paper p-6 md:p-12 shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] relative">
  <header class="mb-8 border-b border-theme-line pb-6 relative">
    <a href="<?= url('albums') ?>" class="back-link"><i class="ph ph-arrow-left"></i> 返回<?= e(module_name('albums')) ?></a>
    <h2 class="text-3xl font-bold text-theme-ink mb-2 font-serif"><?= e($album['title']) ?></h2>
    <div class="album-meta-row flex items-center flex-wrap gap-6 text-sm text-[#787268] font-hand">
      <?php if ($album['album_date']): ?><span><i class="ph ph-calendar-blank mr-1"></i><?= e(Album::formatCn($album)) ?></span><?php endif; ?>
      <span><i class="ph ph-image mr-1"></i><?= (int) ($visibleCount ?? $album['photo_count']) ?> 张照片</span>
      <?php if ((string) $album['location'] !== ''): ?><span><i class="ph ph-map-pin mr-1"></i><?= e($album['location']) ?></span><?php endif; ?>
      <?php if ($cat): ?><span><i class="ph ph-folder mr-1"></i><?= e($cat['name']) ?></span><?php endif; ?>
    </div>
    <div class="admin-only absolute top-0 right-0 flex gap-2"><a href="<?= url('admin/albums', [], 'tab=photo&album=' . (int) $album['id']) ?>" class="text-xs text-[#787268] hover:text-theme-red transition-colors font-serif flex items-center gap-1"><i class="ph ph-pencil-simple"></i> 管理相册</a></div>
  </header>

  <?php if (!$unlocked): ?>
    <div class="locked-article text-center py-16 mb-16">
      <div class="hero-seal inline-flex mb-6">密</div>
      <p class="font-hand text-[#5d5d5d] mb-6">此卷已封缄，需凭口令启阅。</p>
      <button type="button" class="btn btn-primary" onclick="openEncryptModal(null, <?= e(json_encode($album['title'], JSON_UNESCAPED_UNICODE)) ?>, null, <?= e(json_encode(url('album.unlock', ['id' => $album['id']]), JSON_UNESCAPED_SLASHES)) ?>)"><i class="ph ph-lock-key-open"></i> 输入口令</button>
    </div>
  <?php else: ?>
    <?php if ((string) $album['description'] !== ''): ?><div class="album-intro"><?php foreach (array_filter(array_map('trim', explode("\n", $album['description'])), 'strlen') as $l): ?><p><?= e($l) ?></p><?php endforeach; ?></div><?php endif; ?>
    <?php if (!$photos): ?><div class="empty-state font-hand text-[#787268] py-16 text-center">这本相册还没有照片。</div><?php endif; ?>
    <div class="photo-grid">
      <?php $isPublicAlbum = ($album['visibility'] ?? '') === 'public'; foreach ($photos as $i => $ph): ?>
        <?php
          $x = json_decode((string) $ph['exif'], true) ?: [];
          $tk = Time::local($ph['taken_at']);
          $dateText = $tk
              ? $tk->format('Y.m.d')
              : (!empty($x['taken']) ? str_replace('-', '.', substr((string) $x['taken'], 0, 10)) : Time::dot($ph['created_at']));
          $dimText = ($ph['width'] && $ph['height']) ? ((int) $ph['width'] . '×' . (int) $ph['height']) : '';
          $exifBriefParts = array_values(array_filter([
              $x['camera'] ?? '',
              $x['aperture'] ?? '',
              $x['focal'] ?? '',
          ], 'strlen'));
          if (!$exifBriefParts) {
              $exifBriefParts = array_values(array_filter([
                  $x['shutter'] ?? '',
                  !empty($x['iso']) ? 'ISO ' . $x['iso'] : '',
              ], 'strlen'));
          }
          $leftInfo = $exifBriefParts ? implode(' · ', array_slice($exifBriefParts, 0, 2)) : $dimText;
          $rightInfo = $dateText;
        ?>
        <div class="single-photo" style="transform:rotate(<?= $rot[$i % count($rot)] ?>)"
             data-full="<?= e(Album::photoUrl($ph, 'full', $isPublicAlbum)) ?>"
             data-title="<?= e($ph['title']) ?>" data-desc="<?= e($ph['description']) ?>"
             data-album="<?= e($album['title']) ?>"
             data-location="<?= e((string) $album['location']) ?>"
             data-album-date="<?= e(Album::formatShort($album)) ?>"
             data-taken="<?= e($tk ? $tk->format('Y-m-d H:i') : (string) ($x['taken'] ?? '')) ?>"
             data-created="<?= e(Time::date($ph['created_at'])) ?>"
             data-size="<?= $ph['width'] && $ph['height'] ? (int) $ph['width'] . ' × ' . (int) $ph['height'] : '' ?>"
             data-camera="<?= e($x['camera'] ?? '') ?>" data-lens="<?= e($x['lens'] ?? '') ?>" data-aperture="<?= e($x['aperture'] ?? '') ?>"
             data-shutter="<?= e($x['shutter'] ?? '') ?>" data-iso="<?= e($x['iso'] ?? '') ?>" data-focal="<?= e($x['focal'] ?? '') ?>"
             onclick="openLightbox(this)">
          <?php if ($i === 0): ?><div class="tape-corner"></div><?php endif; ?>
          <?php $hasRatio = !empty($ph['width']) && !empty($ph['height']); ?>
          <div class="photo-frame-img sy-img-stage is-loading<?= $hasRatio ? ' has-ratio' : '' ?>"<?= $hasRatio ? ' style="aspect-ratio:' . (int) $ph['width'] . '/' . (int) $ph['height'] . '"' : '' ?>>
            <img src="<?= e(Album::photoUrl($ph, 'thumb', $isPublicAlbum)) ?>" alt="<?= e($ph['title']) ?>" class="w-full object-cover" loading="lazy" decoding="async"<?= $hasRatio ? ' width="' . (int) $ph['width'] . '" height="' . (int) $ph['height'] . '"' : '' ?>>
          </div>
          <div class="photo-meta">
            <div class="photo-meta-title" title="<?= e($ph['title'] ?: '无题') ?>"><?= e($ph['title'] ?: '无题') ?></div>
            <?php if ($leftInfo !== '' || $rightInfo !== ''): ?>
              <div class="photo-meta-sub">
                <?php if ($leftInfo !== ''): ?><span class="photo-meta-info" title="<?= e($leftInfo) ?>"><?= e($leftInfo) ?></span><?php endif; ?>
                <?php if ($rightInfo !== ''): ?><span class="photo-meta-date"><?= e($rightInfo) ?></span><?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php View::partial('comments', ['type' => 'album', 'id' => (int) $album['id'], 'heading' => '观影留笺', 'placeholder' => '看过这些光影，可有想说的话...']); ?>
  <?php endif; ?>
</main>
