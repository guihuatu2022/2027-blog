<?php
/**
 * 岁月博客 · 后台入口
 * 网址：/admin.php、/admin.php?m=posts、/admin.php?api=post.save …（见 core/Url.php）
 */
define('SY_ROOT', __DIR__);
define('SY_ENTRY', 'admin');
require SY_ROOT . '/core/bootstrap.php';
App::run();
