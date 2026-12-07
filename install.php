<?php
/**
 * 岁月博客 · 安装向导
 * 安装完成后会生成 data/install.lock，此后本页面自动锁定
 */
define('SY_ROOT', __DIR__);
require SY_ROOT . '/core/bootstrap.php';
Installer::run();
