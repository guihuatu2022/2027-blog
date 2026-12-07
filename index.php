<?php
/**
 * 岁月博客 · 前台入口
 * 网址：/?s=posts、/?p=12、/?a=summer-trip …（见 core/Url.php）
 */
define('SY_ROOT', __DIR__);
define('SY_ENTRY', 'index');
require SY_ROOT . '/core/bootstrap.php';
App::run();
