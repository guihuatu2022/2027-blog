<?php
/**
 * 启动文件：版本检查、自动加载、公共函数
 */
if (PHP_VERSION_ID < 70400) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('岁月博客需要 PHP 7.4 或更高版本，当前版本：' . PHP_VERSION);
}

define('SY_VERSION', '1.2.9');
define('SY_DATA', SY_ROOT . '/data');

spl_autoload_register(function ($class) {
    $dirs = ['/core/', '/core/db/', '/core/storage/', '/app/controllers/', '/app/models/'];
    foreach ($dirs as $dir) {
        $file = SY_ROOT . $dir . $class . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

require SY_ROOT . '/core/helpers.php';
