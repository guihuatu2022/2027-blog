<?php
/**
 * 存储驱动统一接口
 * 所有路径都是「实例内路径」，以 / 开头，例如 /posts/2024/05/20/a.jpg
 * 驱动自己负责拼上实例根目录、处理目录分隔、编码
 */
interface StorageInterface
{
    /** 连通性测试：成功返回说明文字，失败抛出 RuntimeException */
    public function test(): string;

    /**
     * 列目录：返回 [['name' => 'a.jpg', 'dir' => false, 'size' => 123, 'modified' => 'Y-m-d H:i:s'], ...]
     * 目录在前，按名称排序
     */
    public function list(string $dir): array;

    public function mkdir(string $dir): void;

    /** 上传本地文件到 $path（目录不存在会自动创建） */
    public function put(string $path, string $localFile, string $mime = 'application/octet-stream'): void;

    public function exists(string $path): bool;

    public function delete(string $path): void;

    /**
     * 取访问地址
     * $expire > 0：生成有时效的签名链接（私有文件用）；为 0 时返回公开直链，驱动不支持直链则返回 null
     */
    public function url(string $path, int $expire = 0): ?string;

    /** 把文件内容直接输出给浏览器（服务器中转，用于不支持签名链接或必须隐藏真实地址的情况） */
    public function stream(string $path): void;
}
