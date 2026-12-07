<?php
/**
 * 配置模板：正常情况下由安装向导自动生成 config.php，无需手动复制
 */
return [
    'db' => [
        // 'sqlite' 或 'mysql'
        'driver' => 'sqlite',
        // SQLite：数据库文件（相对网站根目录）
        'file'   => 'data/blog.db',
        // MySQL / MariaDB
        'host'   => '127.0.0.1',
        'port'   => 3306,
        'name'   => 'suiyue',
        'user'   => 'root',
        'pass'   => '',
        'prefix' => 'sy_',
    ],
    // 网址格式（伪静态、文章网址规则）在后台「系统设置 → 永久链接」中设置
    // 用于加密存储密钥等，安装时随机生成，请勿泄露、请勿修改
    'app_key'  => '',
    // 开启后页面会显示详细错误，仅调试时使用
    'debug'    => false,
];
