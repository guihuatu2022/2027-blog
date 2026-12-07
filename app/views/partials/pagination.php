<?php
/**
 * 分页（原稿样式：上一页 【 壹 】【 贰 】 下一页）
 * @var int    $page
 * @var int    $pages
 * @var string $route  路由名
 * @var array  $query  保留的查询参数
 * @var array  $params 路由参数（如分类 slug）
 */
if ($pages <= 1) {
    return;
}
$params = $params ?? [];
$link = function (int $p) use ($route, $query, $params) {
    $q = array_filter($query + ['page' => $p > 1 ? $p : null], function ($v) { return $v !== null && $v !== ''; });
    return url($route, $params, http_build_query($q));
};
$from = max(1, $page - 3);
$to = min($pages, $page + 3);
?>
<div class="pagination">
  <?php if ($page > 1): ?><a class="pagination-link" href="<?= e($link($page - 1)) ?>">上一页</a>
  <?php else: ?><span class="pagination-link disabled">上一页</span><?php endif; ?>
  <?php if ($from > 1): ?><a class="pagination-link" href="<?= e($link(1)) ?>"><?= CnDate::page(1) ?></a><?php if ($from > 2): ?><span class="pagination-link disabled">…</span><?php endif; ?><?php endif; ?>
  <?php for ($i = $from; $i <= $to; $i++): ?>
    <?php if ($i === $page): ?><span class="pagination-link active"><?= CnDate::page($i) ?></span>
    <?php else: ?><a class="pagination-link" href="<?= e($link($i)) ?>"><?= CnDate::page($i) ?></a><?php endif; ?>
  <?php endfor; ?>
  <?php if ($to < $pages): ?><?php if ($to < $pages - 1): ?><span class="pagination-link disabled">…</span><?php endif; ?><a class="pagination-link" href="<?= e($link($pages)) ?>"><?= CnDate::page($pages) ?></a><?php endif; ?>
  <?php if ($page < $pages): ?><a class="pagination-link" href="<?= e($link($page + 1)) ?>">下一页</a>
  <?php else: ?><span class="pagination-link disabled">下一页</span><?php endif; ?>
</div>
