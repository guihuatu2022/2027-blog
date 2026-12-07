<?php
/**
 * 极简路由
 * 路径参数：{id} 只匹配数字，其余 {xxx} 匹配字母、数字、下划线、连字符
 */
final class Router
{
    /** @var array 名称 => 路径模板，用于 url() 反向生成网址 */
    private static $names = [];

    /** @var array */
    private $routes = [];

    public function get(string $path, callable $handler, ?string $name = null): void
    {
        $this->add('GET', $path, $handler, $name);
    }

    public function post(string $path, callable $handler, ?string $name = null): void
    {
        $this->add('POST', $path, $handler, $name);
    }

    public function add(string $method, string $path, callable $handler, ?string $name = null): void
    {
        // 先把规则里的 . 等字符转义，再替换占位符
        $quoted = preg_quote($path, '#');
        $quoted = str_replace(['\\{', '\\}'], ['{', '}'], $quoted);
        $regex = preg_replace_callback('#\{(\w+)\}#', function ($m) {
            switch ($m[1]) {
                case 'id':
                    return '(?P<id>\d+)';
                case 'year':
                    return '(?P<year>\d{4})';
                case 'month':
                case 'day':
                    return '(?P<' . $m[1] . '>\d{1,2})';
                default:
                    return '(?P<' . $m[1] . '>[\w\-\x{4e00}-\x{9fa5}]+)';
            }
        }, $quoted);
        $this->routes[] = [$method, '#^' . $regex . '$#u', $handler];
        if ($name !== null && !isset(self::$names[$name])) {
            self::$names[$name] = $path;
        }
    }

    /** 只登记路由名（不注册匹配） */
    public static function name(string $name, string $path): void
    {
        if (!isset(self::$names[$name])) {
            self::$names[$name] = $path;
        }
    }

    /** 全部路由名 => 内部路径 */
    public static function names(): array
    {
        return self::$names;
    }

    public function dispatch(string $method, string $path): void
    {
        $methodMismatch = false;
        foreach ($this->routes as $route) {
            list($m, $regex, $handler) = $route;
            if (!preg_match($regex, $path, $matches)) {
                continue;
            }
            if ($m !== $method && !($m === 'GET' && $method === 'HEAD')) {
                $methodMismatch = true;
                continue;
            }
            $params = [];
            foreach ($matches as $k => $v) {
                if (is_string($k)) {
                    $params[$k] = $v;
                }
            }
            $handler($params);
            return;
        }
        if ($methodMismatch) {
            http_response_code(405);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Method Not Allowed';
            return;
        }
        View::notFound();
    }
}
