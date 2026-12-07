<?php
/**
 * 管理仪表盘
 * @var array $st        统计
 * @var array $storages
 * @var int   $usage
 * @var array $recent
 * @var array $comments
 * @var array $env
 * @var array $lastBackup
 */
$statusTxt = ['online' => '在线', 'disabled' => '已禁用', 'offline' => '离线'];
$parts = [];
$onlineCount = 0;
foreach ($storages as $s) {
    $parts[] = $s['name'] . ' ' . ($statusTxt[$s['status']] ?? $s['status']);
    if (($s['status'] ?? '') === 'online') {
        $onlineCount++;
    }
}
$storageSummary = count($storages) > 2
    ? ('共 ' . count($storages) . ' 个存储 · ' . $onlineCount . ' 在线' . (count($storages) > $onlineCount ? ' · ' . (count($storages) - $onlineCount) . ' 异常' : ''))
    : ($parts ? implode(' · ', $parts) : '未配置存储');
?>
<main class="content paper-texture">
  <header class="page-header dash-page-head">
    <div class="page-header-title"><h2>管理仪表盘</h2><p>内容概览 · 快捷入口</p></div>
    <div class="page-header-seal"><span class="seal-bg-text">Admin</span><div class="seal-icon" style="transform:rotate(-6deg)">治</div></div>
  </header>

  <div class="admin-stat-grid">
    <a class="stat-card no-underline block" href="<?= url('admin/posts') ?>">
      <div class="stat-card-head"><span class="stat-label">文章总数</span><i class="ph ph-pen-nib stat-card-icon"></i></div>
      <div class="stat-value"><?= $st['posts'] ?></div>
      <div class="stat-sub">本月 +<?= $st['posts_month'] ?> · 草稿 <?= $st['drafts'] ?> · 置顶 <?= $st['pinned'] ?> · <?= $st['views'] ?> 阅</div>
    </a>
    <a class="stat-card no-underline block" href="<?= url('admin/albums') ?>">
      <div class="stat-card-head"><span class="stat-label">相册总数</span><i class="ph ph-images stat-card-icon"></i></div>
      <div class="stat-value"><?= $st['albums'] ?></div>
      <div class="stat-sub">共 <?= $st['photos'] ?> 张 · 私密 <?= $st['album_priv'] ?> · 加密 <?= $st['album_enc'] ?></div>
    </a>
    <a class="stat-card no-underline block" href="<?= url('admin/drive') ?>">
      <div class="stat-card-head"><span class="stat-label">网盘文件</span><i class="ph ph-hard-drives stat-card-icon"></i></div>
      <div class="stat-value"><?= $st['files'] ?></div>
      <div class="stat-sub">占用 <?= e(Storage::human($st['file_size'])) ?> · <?= $st['drive_cats'] ?> 分类 · 下载 <?= $st['downloads'] ?> 次</div>
    </a>
    <a class="stat-card no-underline block<?= $st['unread'] || $st['review'] ? ' card-unread' : '' ?>" href="<?= url('admin/comments', [], 'tab=message&f=' . ($st['review'] ? 'review' : 'unread')) ?>">
      <div class="stat-card-head"><span class="stat-label"><?= $st['review'] ? '待审留言与评论' : '未读留言与评论' ?></span><i class="ph ph-envelope-simple stat-card-icon"></i></div>
      <div class="stat-value"><?= $st['review'] ?: $st['unread'] ?></div>
      <div class="stat-sub">留言 <?= $st['msgs'] ?> · 评论 <?= $st['cmts'] ?> · 未读 <?= $st['unread'] ?></div>
    </a>
    <a class="stat-card no-underline block" href="<?= url('todo') ?>">
      <div class="stat-card-head"><span class="stat-label">待办事项</span><i class="ph ph-check-square-offset stat-card-icon"></i></div>
      <div class="stat-value"><?= $st['todo_pending'] ?></div>
      <div class="stat-sub">总计 <?= $st['todo'] ?> 项 · 已办 <?= $st['todo_done'] ?> · 进行中 <?= $st['todo_pending'] ?><?= $st['todo_overdue'] > 0 ? ' · <span class="text-[#a93226] font-bold">超期 ' . $st['todo_overdue'] . '</span>' : ' · 超期 0' ?></div>
    </a>
    <a class="stat-card no-underline block" href="<?= url('admin/settings') ?>#tab-storage">
      <div class="stat-card-head"><span class="stat-label">存储用量</span><i class="ph ph-database stat-card-icon"></i></div>
      <div class="stat-value"><?= e(Storage::human($usage)) ?></div>
      <div class="stat-sub dash-ellipsis" title="<?= e($parts ? implode(' · ', $parts) : '未配置存储') ?>"><?= e($storageSummary) ?></div>
    </a>
  </div>

  <div class="admin-quick-grid">
    <a href="<?= url('admin/post-edit') ?>" class="admin-quick-card">
      <i class="ph ph-pen-nib"></i>
      <div><div class="font-serif font-bold text-sm text-[#2c2c2c]">写新文章</div><div class="text-xs text-[#787268] font-hand mt-0.5">Markdown 纯净写作</div></div>
    </a>
    <a href="<?= url('admin/albums', [], 'tab=photo') ?>" class="admin-quick-card">
      <i class="ph ph-image"></i>
      <div><div class="font-serif font-bold text-sm text-[#2c2c2c]">上传照片</div><div class="text-xs text-[#787268] font-hand mt-0.5">自动缩略图与 EXIF</div></div>
    </a>
    <a href="<?= url('admin/drive') ?>" class="admin-quick-card">
      <i class="ph ph-cloud-arrow-up"></i>
      <div><div class="font-serif font-bold text-sm text-[#2c2c2c]">上传文件</div><div class="text-xs text-[#787268] font-hand mt-0.5">存到个人网盘</div></div>
    </a>
    <a href="<?= url('todo') ?>" class="admin-quick-card">
      <i class="ph ph-check-square-offset"></i>
      <div><div class="font-serif font-bold text-sm text-[#2c2c2c]">我的待办</div><div class="text-xs text-[#787268] font-hand mt-0.5"><?= $st['todo_pending'] ?> 项进行中<?= $st['todo_overdue'] > 0 ? '（' . $st['todo_overdue'] . ' 项超期）' : ($st['todo_due_soon'] > 0 ? '（' . $st['todo_due_soon'] . ' 项临期）' : '') ?></div></div>
    </a>
  </div>

  <!-- 中段：最近文章 与 最新留言与评论 左右 1:1 对称 -->
  <div class="dash-pair-grid">
    <section class="dash-col">
      <div class="admin-section-head">
        <div class="admin-section-title">最近文章</div>
        <a href="<?= url('admin/posts') ?>" class="text-xs text-[#8b3a3a] hover:underline font-hand">查看全部 <?= $st['posts'] ?> 篇 →</a>
      </div>
      <div class="dash-card-box">
        <?php if (!$recent): ?>
          <div class="dash-empty">
            <span>还没有文章，<a class="text-[#8b3a3a] hover:underline" href="<?= url('admin/post-edit') ?>">写第一篇</a>。</span>
          </div>
        <?php else: ?>
          <div class="dash-table-wrap">
            <table class="admin-table dash-post-table">
              <thead><tr><th>标题</th><th>分类</th><th>日期</th><th>状态</th></tr></thead>
              <tbody>
              <?php foreach ($recent as $p): ?>
                <tr>
                  <td>
                    <a class="admin-title-link dash-ellipsis" href="<?= url('admin/post-edit', [], 'id=' . (int) $p['id']) ?>" title="<?= e($p['title']) ?>"><?= e($p['title']) ?></a>
                  </td>
                  <td class="whitespace-nowrap"><span class="tag tag-red"><?= e($p['category_name'] ?: '未分类') ?></span></td>
                  <td class="whitespace-nowrap"><?= e(Time::local($p['published_at']) ? Time::local($p['published_at'])->format('m-d') : '') ?></td>
                  <td class="whitespace-nowrap"><?= $p['status'] === 'draft' ? '<span class="tag tag-gray">草稿</span>' : ((string) $p['published_at'] > now() ? '<span class="tag tag-yellow">定时</span>' : '<span class="tag tag-green">已发布</span>') ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="dash-col">
      <div class="admin-section-head">
        <div class="admin-section-title">最新留言与评论</div>
        <a href="<?= url('admin/comments') ?>" class="text-xs text-[#8b3a3a] hover:underline font-hand">查看全部 <?= $st['msgs'] + $st['cmts'] ?> 条 →</a>
      </div>
      <div class="dash-card-box">
        <?php if (!$comments): ?>
          <div class="dash-empty">暂无留言或评论。</div>
        <?php else: ?>
          <div class="dash-cmt-list">
            <?php foreach ($comments as $cm): ?>
              <?php $plain = trim((string) preg_replace('/\s+/u', ' ', (string) $cm['content'])); ?>
              <a class="dash-cmt-row<?= $cm['is_read'] ? '' : ' is-unread' ?>" href="<?= url('admin/comments', [], 'tab=' . ($cm['target_type'] === 'guestbook' ? 'message' : 'comment')) ?>" title="<?= e($plain) ?>">
                <div class="dash-cmt-meta">
                  <span class="dash-cmt-author"><?= e($cm['author']) ?></span>
                  <span class="dash-cmt-time"><?= e(Comment::TYPE_NAMES[$cm['target_type']] ?? '') ?> · <?= e(Time::ago($cm['created_at'])) ?></span>
                </div>
                <p class="dash-cmt-excerpt dash-ellipsis"><?= $cm['is_private'] ? '<i class="ph ph-lock text-[#bfa57d]"></i> ' : '' ?><?= e($plain) ?></p>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <!-- 底部：存储状态 与 系统信息 左右 1:1 高度齐平 -->
  <div class="dash-pair-grid dash-pair-grid-bottom">
    <section class="dash-col">
      <div class="admin-section-head">
        <div class="admin-section-title">存储状态<?php if (count($storages) > 3): ?> <span class="text-xs font-normal font-hand text-[#787268]">（共 <?= count($storages) ?> 个，<?= $onlineCount ?> 在线）</span><?php endif; ?></div>
        <a href="<?= url('admin/settings') ?>#tab-storage" class="text-xs text-[#8b3a3a] hover:underline font-hand">管理存储 →</a>
      </div>
      <div class="dash-bottom-box">
        <?php if (!$storages): ?>
          <div class="dash-empty" style="min-height:148px">还没有配置存储实例。</div>
        <?php else: ?>
          <div class="dash-storage-scroll">
            <?php foreach ($storages as $s): ?>
              <?php $stType = Storage::TYPES[$s['type']] ?? $s['type']; ?>
              <div class="dash-storage-row">
                <span class="dash-storage-name">
                  <span class="dash-ellipsis" title="<?= e($s['name']) ?>"><?= e($s['name']) ?></span>
                  <?php if ($s['name'] !== $stType): ?><span class="tag tag-gray shrink-0"><?= e($stType) ?></span><?php endif; ?>
                </span>
                <span class="dash-storage-status <?= $s['status'] === 'online' ? 'text-[#4a6b65]' : 'text-[#c4493c]' ?>"><?= e(Storage::human($s['usage'])) ?> · <?= e($statusTxt[$s['status']] ?? $s['status']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="dash-col">
      <div class="admin-section-head">
        <div class="admin-section-title">系统信息</div>
        <a href="<?= url('admin/settings') ?>#tab-backup" class="text-xs text-[#8b3a3a] hover:underline font-hand">备份设置 →</a>
      </div>
      <div class="dash-bottom-box">
        <div class="dash-sys-box">
          <p>岁月博客 v<?= e($env['version']) ?> · PHP <?= e($env['php']) ?> · <?= $env['db'] === 'mysql' ? 'MySQL / MariaDB' : 'SQLite' ?></p>
          <p>上传上限 <?= e($env['upload']) ?> · 缩略图 <?= $env['gd'] ? '✓' : '✗（需 GD/Imagick）' ?> · EXIF <?= $env['exif'] ? '✓' : '✗' ?> · 远程存储 <?= $env['curl'] ? '✓' : '✗（需 curl）' ?></p>
          <p>上次备份：<?= $lastBackup['at'] !== '' ? e(Time::date($lastBackup['at'], true)) . ' · ' . ($lastBackup['msg'] === 'ok' ? '成功' : '<span class="text-[#c4493c]">失败</span>') : '<span class="text-[#c4493c]">从未备份</span>' ?></p>
        </div>
      </div>
    </section>
  </div>
</main>
