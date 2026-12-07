<?php
/**
 * 前台布局
 * @var string $content 页面主体（<main>…</main>）
 * @var string $after   页面主体之后的弹窗等（可选）
 */
$isAdminLayout = false;
include SY_ROOT . '/app/views/partials/head.php';
?>
<body class="<?= is_admin() ? 'is-admin ' : '' ?>bg-theme-desk font-serif text-theme-ink flex justify-center min-h-screen md:p-8">
<?php if (($page ?? '') !== 'todo'): ?><div class="reading-progress"></div><?php endif; ?>
<button id="back-to-top" class="back-to-top" aria-label="回到顶部"><i class="ph ph-arrow-up"></i></button>
<?= View::section('before') ?>
<div class="w-full max-w-[1200px] flex flex-col md:flex-row md:shadow-[0_20px_50px_rgba(0,0,0,0.2)] relative md:min-h-[85vh] overflow-hidden md:overflow-visible bg-theme-paper">
<?php View::partial('front-chrome', ['active' => $active]); ?>
<?= $content ?>
</div>
<?php View::partial('login-modal'); ?>
<?= View::section('after') ?>
<?php include SY_ROOT . '/app/views/partials/scripts.php'; ?>
</body>
</html>
