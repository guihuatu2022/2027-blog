<?php
/**
 * 后台布局
 * @var string $content
 * @var array  $chrome  后台布局数据（AdminController::layoutData）
 */
$isAdminLayout = true;
include SY_ROOT . '/app/views/partials/head.php';
?>
<body class="is-admin">
<button id="back-to-top" class="back-to-top" aria-label="回到顶部"><i class="ph ph-arrow-up"></i></button>
<?= View::section('before') ?>
<div class="book-container book-shadow">
<?php View::partial('admin-chrome', ['active' => $active, 'unread' => (int) ($chrome['unread'] ?? 0)]); ?>
<div class="sidebar-overlay"></div>
<?= $content ?>
</div>
<?= View::section('after') ?>
<?php include SY_ROOT . '/app/views/partials/scripts.php'; ?>
</body>
</html>
