<?php
/**
 * <head> 公共部分
 * 资源网址带上版本号，升级后浏览器会重新下载，不会用到旧缓存
 * @var string $title
 * @var string $page
 * @var array  $meta
 * @var bool   $isAdminLayout
 */
$seo = Seo::headMeta(get_defined_vars());
$fontMode = (string) setting('font_mode', 'local');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= e($title) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e(Seo::faviconUrl()) ?>">
<?php if ($seo['noindex']): ?><meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<?php if ($seo['description'] !== ''): ?><meta name="description" content="<?= e($seo['description']) ?>">
<?php endif; ?>
<?php if ($seo['keywords'] !== ''): ?><meta name="keywords" content="<?= e($seo['keywords']) ?>">
<?php endif; ?>
<?php if ($seo['canonical'] !== ''): ?><link rel="canonical" href="<?= e($seo['canonical']) ?>">
<?php endif; ?>
<?php if (!empty($seo['og'])): ?>
<meta property="og:site_name" content="<?= e($seo['og']['site_name']) ?>">
<meta property="og:type" content="<?= e($seo['og']['type']) ?>">
<meta property="og:title" content="<?= e($seo['og']['title']) ?>">
<?php if ($seo['og']['description'] !== ''): ?><meta property="og:description" content="<?= e($seo['og']['description']) ?>">
<?php endif; ?>
<?php if ($seo['og']['url'] !== ''): ?><meta property="og:url" content="<?= e($seo['og']['url']) ?>">
<?php endif; ?>
<?php if ($seo['og']['image'] !== ''): ?><meta property="og:image" content="<?= e($seo['og']['image']) ?>">
<?php endif; ?>
<meta property="og:locale" content="<?= e($seo['og']['locale']) ?>">
<?php endif; ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="stylesheet" href="<?= SY_A ?>icons/phosphor.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= SY_A ?>css/tokens.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= SY_A ?>css/tailwind.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= SY_A ?>css/shared.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= SY_A ?>css/<?= $isAdminLayout ? 'admin' : 'front' ?>.css?v=<?= SY_VERSION ?>">
<?php if (!empty($meta['css'])): ?>
<link rel="stylesheet" href="<?= SY_A ?>css/pages/<?= e($page) ?>.css?v=<?= SY_VERSION ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?= SY_A ?>css/tailwind-utilities.css?v=<?= SY_VERSION ?>">
<?php if ($fontMode === 'local'): ?>
<link rel="preload" as="style" href="<?= SY_A ?>fonts/fonts.css?v=<?= SY_VERSION ?>">
<link rel="stylesheet" href="<?= SY_A ?>fonts/fonts.css?v=<?= SY_VERSION ?>" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="<?= SY_A ?>fonts/fonts.css?v=<?= SY_VERSION ?>"></noscript>
<?php elseif ($fontMode === 'cdn' && setting('font_cdn')): ?>
<link rel="stylesheet" href="<?= e(setting('font_cdn')) ?>" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="<?= e(setting('font_cdn')) ?>"></noscript>
<?php endif; ?>
</head>
