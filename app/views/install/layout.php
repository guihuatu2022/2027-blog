<?php
/** 安装向导布局（不依赖数据库，单独渲染） */
$A = App::basePath() . 'assets/';
$stepNames = [1 => '环境检查', 2 => '数据库', 3 => '站点与管理员', 4 => '完成'];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>安装岁月博客</title>
<link rel="stylesheet" href="<?= $A ?>icons/phosphor.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= $A ?>css/tokens.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= $A ?>css/tailwind.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= $A ?>css/shared.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= $A ?>css/admin.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= $A ?>css/install.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= $A ?>css/tailwind-utilities.css?v=<?= SY_VERSION ?>">
<link rel="preload" as="style" href="<?= $A ?>fonts/fonts.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= $A ?>fonts/fonts.css?v=<?= SY_VERSION ?>" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="<?= $A ?>fonts/fonts.css?v=<?= SY_VERSION ?>"></noscript>
</head>
<body class="ins-page bg-theme-desk font-serif text-theme-ink min-h-screen">
<div class="ins-wrap">
  <div class="ins-book tex-paper">
    <div class="ins-head">
      <div>
        <h1>岁月博客</h1>
        <p>安装向导 · v<?= e(SY_VERSION) ?></p>
      </div>
      <div class="hero-seal">立</div>
    </div>
    <div class="ins-body">
      <?php if (isset($step)): ?>
      <div class="ins-steps">
        <?php foreach ($stepNames as $i => $n): ?>
        <div class="ins-step<?= $i === $step ? ' on' : ($i < $step ? ' done' : '') ?>"><b><?= $i < $step ? '✓' : $i ?></b><?= e($n) ?></div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if (!empty($error)): ?><div class="ins-err"><i class="ph ph-warning-circle"></i> <?= e($error) ?></div><?php endif; ?>
      <?php include SY_ROOT . '/app/views/install/' . $name . '.php'; ?>
    </div>
  </div>
  <p class="ins-foot">朝花夕拾 · 岁月静好</p>
</div>
<script>
document.querySelectorAll('[data-driver]').forEach(function (r) {
  r.addEventListener('change', function () {
    document.querySelectorAll('[data-for]').forEach(function (b) { b.style.display = b.getAttribute('data-for') === r.value ? '' : 'none'; });
  });
  if (r.checked) r.dispatchEvent(new Event('change'));
});
</script>
</body>
</html>
