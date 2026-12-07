# 岁月博客（Suiyue-blog）

一款轻巧典雅、无需框架与 Composer 的**单用户自托管个人博客系统**（纯 PHP + SQLite / MySQL / MariaDB）。

全站采用古籍线装书斋风格（宣纸底色、墨色书脊、朱砂印章），中文字体（思源宋体、霞鹜文楷、马善政）、图标与样式资源全部本地化打包，**零第三方 CDN 强依赖**，开箱即用，适合重视数据自主权、长期稳定写作与海外自建部署的个人站长。

> 当前版本：**v1.2.9** · 开源协议：[MIT License](LICENSE)

---

## 目录

- [一、核心功能与技术特色](#一核心功能与技术特色)
- [二、详细部署教程](#二详细部署教程)
- [三、Cloudflare CDN 加速与防盗链配置（国外主机优化）](#三cloudflare-cdn-加速与防盗链配置国外主机优化)
- [四、GitHub 代码托管与运维注意事项](#四github-代码托管与运维注意事项)
- [五、常见问题（Q&A）与维护速查](#五常见问题qa与维护速查)

---

## 一、核心功能与技术特色

### 1.1 前后台功能全景

| 前台书卷模块 | 后台管理功能（入口 `/admin.php`，或点击侧栏「主」字印章） |
|---|---|
| **博客首页**：首页题记、传统农历干支纪年、近期日志精选、近期光影画册与建站运行天数 | **管理仪表盘**：日志 / 相册 / 网盘 / 留言实时统计、存储连通状态与 PHP 运行环境概览 |
| **岁月日志**：分类索引、站内关键词与标签筛选、置顶标识（最多 2 篇）、正文宣纸水墨加载占位与纯图灯箱、长文「章节目次」浮动目录、代码块一键复制 | **文章管理**：纯净 Markdown 实时与分栏预览、**四合一 AI 写作助手（拟纲续写 / 润色改写 / 整理排版 / 提要摘签）**、定时自动保存、`Ctrl+S` 快捷保存、定时发布、附件按年月归档 |
| **生活相册**：相册分类、信封口令加密（内联解锁）、宣纸水墨加载占位、桌面 3 列画框卡片、EXIF 参数摘要、双栏信息灯箱 | **相册管理**：分类 / 相册（含拍摄日期与地点） / 照片三层管理、多图并发队列上传、「从存储选择」排序导入、自动生成 WebP 缩略图并无损剥离 GPS 隐私 |
| **个人网盘**：按分类排序固定编排卷号、**真实农历（含闰月与阳历对照）**、合集折叠展开与连播清单、图片 / 音视频 / PDF / Office / Markdown / LRC 歌词在线预览 | **网盘管理**：分类管理、**同分类同合集自动折叠收纳**、批量操作、普通上传 + S3/R2 浏览器分片直传、「从存储选择」按类型/大小/时间排序导入 |
| **常用导航**：分类索引平滑定位展开/折叠、保留空分类展示、站内关键词即时检索、隐私站点虚线书签样式 | **导航管理**：导航分类（自定义或自动生成 slug）、站点收藏、安全抓取目标站点 Favicon 图标（SSRF 防护） |
| **文章归档**：日志与相册合编编年时间轴（「共 X 篇日志 · X 册相册 · 历经 X 载」）、干支年份直达下拉菜单、滚动惰性加载 | **留言管理**：访客与博主主留言同表展示、审核 / 通过 / 垃圾标记、博主回信、关键词/IP/邮箱拉黑、**评论与 SMTP 邮件即时测信（无需先保存）** |
| **访客留言**：楼层展示、勾选「悄悄话」强制留邮箱保护隐私、**博主回复后自动寄送古典宣纸风 HTML 对话回信** | **系统设置**：基础设置（AI 助手、SEO、自定义模块名与副标题、伪静态自检）、存储设置、安全设置（Turnstile 人机验证、可信反代网段）、时区与备份还原 |
| **我的待办**：四象限清单 + 书斋番茄钟（后台可设公开只读或仅博主可见） | **备份还原**：基于独立 `cron_key` 定时触发，支持导出 `.json.gz` 数据库与 `-uploads.zip` 附件备份包、跨站无损密钥重加密还原及**一键导出全部文章为 Markdown（ZIP）** |

### 1.2 架构与安全亮点

- **统一三档权限控制 + 隔离库**：日志、相册、网盘分类及导航分类均支持 **公开 / 加密（口令解锁）/ 私有（仅博主可见）**。本机私有、加密及备份文件自动隔离保存在不可 Web 直访的 `data/vault/` 目录中；S3/R2 非公开文件自动签发 600 秒短时预签名地址。
- **高强加密与零框架安全基线**：数据库全部走 PDO 预处理并关闭模拟预处理；S3 密钥、Turnstile Secret Key、SMTP 密码、AI API Key 均使用基于 `app_key` 的 **AES-256-GCM** 加密落库；上传文件采用真实 MIME 探测并拦截高危脚本及同源 SVG/HTML。
- **隐私图片与三级 EXIF 兜底**：上传照片自动转正方向、生成 WebP 缩略图并剥离 GPS 地理坐标；提取相机 EXIF 支持 `exif` → `imagick` → 纯 PHP JPEG 二进制解析三级自动降级。
- **CDN 与虚拟主机友好优化（v1.2.8）**：
  - 公开相册封面、照片墙与灯箱大图直接输出静态直链（`/uploads/...` 或 S3/R2 `public_url`），跳过 PHP `302` 中转并发消耗；
  - `fonts.css` 采用 `preload` + 异步加载，核心 JS 使用 `defer`，不阻塞首屏；
  - `/favicon.svg`、`/robots.txt`、`/sitemap.xml`、`/cron/backup` 及无会话匿名公开媒体自动跳过 Session 启动，避免下发 `Set-Cookie` 阻碍 CDN 缓存；
  - 安全目录巡检按版本仅执行一次，消除每次请求的重复磁盘 I/O。

### 1.3 运行环境要求

- **PHP 版本**：最低兼容 PHP 7.4，**强烈推荐 PHP 8.1 – 8.3+**（已在 PHP 8.3 完整验证）。
- **数据库**：
  - **SQLite 3.24+**（个人博客推荐，零配置单文件即可使用；若虚拟主机为 NFS 网络共享盘且并发较高，建议改用本机 MySQL）
  - **MySQL 5.7+ / MariaDB 10.3+**
- **PHP 扩展要求**：
  - **必需扩展**：`pdo`、`pdo_sqlite` 或 `pdo_mysql`、`mbstring`、`json`、`openssl`
  - **推荐扩展**：
    - `gd` 或 `imagick`：生成相册 WebP 缩略图、照片自动转正（`imagick` 还可作为 EXIF 兜底提取器）
    - `exif`：优先读取相机 EXIF（缺失时自动降级 `imagick` 与纯 PHP 解析）
    - `curl`：对接 OpenList / S3 / R2 存储、Cloudflare Turnstile 校验、AI 写作助手、伪静态自检与导航 Favicon 抓取
    - `zlib`：导出与还原 `.json.gz` 站点压缩备份
    - `zip`（`ZipArchive`）：备份打包本机 `uploads/` 与导出 Markdown ZIP
    - `fileinfo`：精确校验上传文件真实 MIME 类型

### 1.4 目录结构说明

```text
suiyue-blog/
├── index.php                  # 前台统一入口（默认参数式网址 /?s=posts、/?p=12）
├── admin.php                  # 后台管理入口（/admin.php?m=posts）
├── install.php                # 图形化安装向导（安装完成后由 config.php + data/install.lock 双重锁定）
├── config.sample.php          # 配置文件示例（安装时自动生成 config.php，含数据库与 app_key）
├── .gitignore                 # Git 忽略规则（防止误提交 config.php、数据库与上传附件）
├── .user.ini                  # PHP 上传限制（50M / 64M，适配虚拟主机与 PHP-FPM）
├── .htaccess                  # Apache 伪静态、静态缓存与敏感目录拦截规则
├── nginx.conf.example         # Nginx 参考配置示例
├── app/
│   ├── routes.php             # 前后台与 API 路由定义
│   ├── pages.php              # 页面元信息与静态资源按需加载配置
│   ├── controllers/           # 前后台与接口控制器
│   ├── models/                # 数据模型（文章、相册、网盘、分类、评论、待办等）
│   └── views/                 # 视图模板（front / admin / install / layouts / partials）
├── core/                      # 无框架核心引擎（路由、DB、权限、图像 EXIF、备份、AI、邮件、Turnstile 等）
│   ├── db/                    # SQLite / MySQL 数据库方言适配
│   └── storage/               # 存储抽象层与驱动（本机 Local / OpenList / S3 兼容）
├── assets/
│   ├── css/  js/              # 样式表、页面脚本与交互核心（core.js 等）
│   ├── fonts/                 # 本地化字体文件（共 594 个文件，请勿删减或漏传）
│   └── icons/  images/        # 本地 Phosphor 图标与默认占位图
├── data/                      # SQLite 数据库、日志 logs/、会话 sessions/、隔离库 vault/（禁止 Web 直访）
│   └── .htaccess              # Apache 禁止外部访问拦截规则
├── uploads/                   # 本机存储公开上传目录（禁止执行任何脚本）
│   └── .htaccess              # Apache 禁止脚本执行拦截规则
├── tools/                     # 运维辅助脚本（如 php tools/reset-password.php 重置密码）
└── docs/SPEC.md               # 系统开发规格说明
```

---

## 二、详细部署教程

### 2.1 通用安装步骤（所有环境适用）

1. **获取程序文件并解压至网站根目录**：
   - **方式 A（推荐，使用发布包）**：将 `suiyue-blog-v1.2.9-release.zip` 上传到服务器网站**根目录**后在线解压；解压完成后**删除服务器上的 `.zip` 安装包**。
   - **方式 B（GitHub 源码部署）**：在服务器网站根目录执行 `git clone https://github.com/你的用户名/仓库名.git .`（注意保留隐藏文件并确保站点 Web 根目录不暴露 `.git/`）。
   - **重要校验**：确保网站第一层目录直接能看到 `index.php`、`admin.php`、`install.php`、`.user.ini`、`.htaccess`、`app/`、`core/`、`assets/`、`data/`、`uploads/`，**不要多嵌套一层子文件夹**，且 `assets/fonts/` 下应完整包含 594 个文件。
2. **确认目录写入权限**：
   - 确保网站根目录（用于首次写入 `config.php`）以及 `data/`、`uploads/` 目录对 PHP 运行用户（常见为 `www` / `www-data` / 虚拟主机用户）可写，目录权限建议 `755`。
3. **运行安装向导**：
   - 浏览器访问 `https://你的域名/install.php`。
   - **第 1 步（环境检查）**：核对 PHP 版本、必需扩展及目录可写状态。
   - **第 2 步（数据库）**：个人博客推荐 **SQLite**（默认路径 `data/blog.db`）；如需 MySQL / MariaDB，填写主机地址、库名、用户名和密码（请先在主机面板建好数据库）。
   - **第 3 步（站点与管理员）**：设置博客名称、时区、管理员用户名与至少 8 位的登录密码。
4. **确认安全锁定**：
   - 安装成功后会自动生成 `config.php` 与 `data/install.lock` 双重锁定安装向导（只要任一文件存在，再次访问 `/install.php` 即提示已锁定）。
   - **切勿泄露 `config.php`**：其中的 `app_key` 用于加密存储密钥、Turnstile 密钥与 SMTP 密码，迁移或备份站点时务必连同 `config.php` 一起保留。

---

### 2.2 虚拟主机部署（cPanel / ISPmanager / 宝塔共享主机等）

1. **PHP 版本与扩展**：
   - 进入主机面板的「Select PHP Version / PHP 设置」，切换为 **PHP 8.1 – 8.3**，勾选 `pdo_sqlite`（或 `pdo_mysql`）、`mbstring`、`openssl`、`gd`（或 `imagick`）、`curl`、`fileinfo`、`zip`、`exif`。
   - 确认默认首页文档（Default Index）包含 `index.php` 且优先级高于 `index.html`。
2. **上传大小限制（`.user.ini`）**：
   - 根目录自带 `.user.ini`（配置了 `upload_max_filesize = 50M` 与 `post_max_size = 64M`），PHP-FPM / FastCGI / CGI 模式虚拟主机自动读取，首次上传或修改后需等待 **1–5 分钟**（`user_ini.cache_ttl`）生效。
   - 若主机运行旧版 `mod_php` 不读取 `.user.ini`，请在面板「PHP INI Editor / PHP 参数配置」手动调大上述两项参数。
3. **网址风格与伪静态**：
   - 系统默认采用 **参数式网址**（`/?p=12`、`/?s=albums`），**无需任何伪静态即可在所有虚拟主机开箱即用**。
   - **Apache 虚拟主机**：自带 `.htaccess` 已配齐伪静态与安全规则，安装后可直接在后台「系统设置 → 基础设置 → 高级设置」开启「简洁网址」。
   - **Nginx 底层虚拟主机 / 反向代理主机**：Nginx 不读取 `.htaccess`，若要开启简洁网址，需先按 2.3 节在面板写入 Nginx 规则并重载后再开启；若面板不允许自定义 Nginx 规则，保持默认参数式网址即可。

---

### 2.3 LNMP 独立服务器 / VPS 部署（Nginx + PHP-FPM）

> 根目录已附带精简模板 [nginx.conf.example](nginx.conf.example)，下方给出包含安全规则、64M 请求体限制、伪静态、静态资源缓存与防盗链参考的完整 `server` 块示例。宝塔面板可将第 1–3 段核心规则复制到「网站 → 设置 → 伪静态」，将 `client_max_body_size 64M;` 写入站点配置块，执行 `nginx -t && systemctl reload nginx` 生效。

```nginx
server {
    listen 80;
    listen 443 ssl http2;
    server_name blog.example.com;

    # 若使用 Cloudflare Full (Strict)，可在此部署 Let's Encrypt 或 CF Origin CA 15年证书
    ssl_certificate     /etc/nginx/ssl/blog.example.com/fullchain.pem;
    ssl_certificate_key /etc/nginx/ssl/blog.example.com/privkey.pem;

    root /www/wwwroot/suiyue-blog;
    index index.php;

    # 允许上传较大原图（需 >= .user.ini 中的 post_max_size 64M）
    client_max_body_size 64M;

    # 1. 安全规则：禁止外部访问敏感目录、配置文件、说明文档与点文件（含 .git / .user.ini / .htaccess）
    location ~ /\.(?!well-known).* { deny all; }
    location ~ ^/(data|core|app|tools|docs)/ { deny all; }
    location ~ ^/uploads/(backup|_private)/ { deny all; }
    location ~* ^/(config\.php|config\.sample\.php|nginx\.conf\.example|README\.md|CHANGELOG\.md|LICENSE|[^/]+\.zip)$ { deny all; }
    location ~* \.(sqlite\d?|db-wal|db-shm|db-journal)$ { deny all; }

    # 2. 上传目录严禁执行 PHP 及同源网页/矢量脚本
    location ~* ^/uploads/.*\.(php\d?|phtml|phar|pl|py|cgi|sh|html?|xhtml|mhtml|svgz?|hta|swf)$ { deny all; }

    # 3. 伪静态路由：存在真实文件/目录直接返回，其余交给 index.php 处理
    location / {
        try_files $uri $uri/ /index.php$is_args$args;
    }

    # 4. PHP-FPM 解析（请按本机实际 sock 或端口调整）
    location ~ \.php$ {
        try_files $uri =404;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    # 5. 本地字体与静态资源长期缓存
    location ~* \.(woff2|woff|css|js|svg|png|jpg|jpeg|webp|gif|ico)$ {
        expires 30d;
        add_header Cache-Control "public, max-age=2592000";
        access_log off;
        # 如需源站兜底图片防盗链，取消下方两行注释并改为你的域名（已套 CF 建议优先在 CF WAF 配置）
        # valid_referers none blocked server_names *.example.com example.com;
        # if ($invalid_referer) { return 403; }
    }
}
```

> **二级目录部署提示**：若部署在 `/blog/` 子目录，请将 `try_files` 改为 `location /blog/ { try_files $uri $uri/ /blog/index.php$is_args$args; }`。

---

### 2.4 Caddy v2 部署

在 `/etc/caddy/Caddyfile` 中添加如下配置并执行 `caddy validate && systemctl reload caddy`（Caddy 会自动申请与续期 HTTPS 证书）：

```caddyfile
blog.example.com {
    root * /var/www/suiyue-blog
    encode zstd gzip

    request_body {
        max_size 64MB
    }

    # 1. 禁止访问敏感目录、配置文件、数据库与点文件
    @sensitive {
        path /data/* /core/* /app/* /tools/* /docs/*
        path /uploads/backup/* /uploads/_private/*
        path /config.php /config.sample.php /nginx.conf.example /README.md /CHANGELOG.md /LICENSE
    }
    respond @sensitive 403

    @dotfiles {
        path_regexp ^(.*/)?\.(?!well-known/)
    }
    respond @dotfiles 403

    @uploads_exec {
        path_regexp ^/uploads/.*\.(php\d?|phtml|phar|pl|py|cgi|sh|html?|xhtml|mhtml|svgz?|hta|swf)$
    }
    respond @uploads_exec 403

    # 2. 静态资源长期缓存
    @static {
        path *.woff2 *.woff *.css *.js *.svg *.png *.jpg *.jpeg *.webp *.gif *.ico
    }
    header @static Cache-Control "public, max-age=2592000"

    # 3. PHP-FPM 解析（请按本机实际 sock 修改）
    php_fastcgi unix//run/php/php8.3-fpm.sock
    file_server
}
```

> 若 Caddy 作为前置反代转发给后端容器，请到后台「系统设置 → 安全设置 → 可信反向代理 IP / CIDR 网段」填入 `127.0.0.1, ::1` 或反代内网地址。

---

## 三、Cloudflare CDN 加速与防盗链配置（国外主机优化）

> **核心说明**：Cloudflare 免费版默认不含中国大陆节点，大陆访客通常调度至香港、新加坡、东京或美西节点。想让部署在欧美/海外虚拟主机上的博客在国内访问尽可能丝滑，核心策略是：**① 边缘缓存吃满全部字体与静态资源；② 将相册/网盘大文件剥离到 Cloudflare R2（零出口流量费）；③ 开启 HTTP/3 + TLS 1.3 + Brotli 缩短跨国握手耗时。**

### 3.1 强烈推荐：接入 Cloudflare R2 分离图片与大文件流量

海外共享虚拟主机普遍存在出口带宽小与 PHP 并发进程上限低的问题。本系统已原生内置 S3/R2 驱动及浏览器分片直传，建议配合 CF R2（免费额度每月 10GB 存储 + 1000 万次读取 + **0 出口流量费**）：

1. 登录 Cloudflare 控制台，左侧主菜单进入 **R2 对象存储** → 创建存储桶。
2. 进入存储桶 → **设置（Settings）→ 公开访问（Public Access）→ 自定义域（Custom Domains）**，绑定一个同根域名的子域（如 `s3.example.com` 或 `img.example.com`，会自动开启 CF 橙色云朵代理）。
3. 在同一页面下方找到 **CORS 策略（CORS Policy）**，粘贴以下规则，允许博客后台浏览器分片直传并暴露 `ETag`：
   ```json
   [
     {
       "AllowedOrigins": [
         "https://你的博客域名"
       ],
       "AllowedMethods": [
         "PUT",
         "POST",
         "GET",
         "HEAD"
       ],
       "AllowedHeaders": [
         "*"
       ],
       "ExposeHeaders": [
         "ETag"
       ],
       "MaxAgeSeconds": 3600
     }
   ]
   ```
4. 创建 R2 API 令牌（AccessKey / SecretKey），进入博客后台 **系统设置 → 存储设置** 新增 S3 兼容实例：
   - **Endpoint**：`https://<你的Account_ID>.r2.cloudflarestorage.com`
   - **Region**：`auto`
   - **路径风格（path_style）**：开启（`1`）
   - **公开访问域名（public_url）**：填 `https://s3.example.com`（与第 2 步自定义域一致；填好后公开相册会直接输出该域名直链，完全绕过虚拟主机）
5. 在「业务配置」中将 **相册 / 网盘 / 文章** 绑定到该 R2 实例。

---

### 3.2 DNS、SSL/TLS 与速度优化（对照新版中文控制台）

> **操作提示**：请先在 Cloudflare 首页**点进你的域名**，再操作左侧菜单；如面板版本略有差异，可直接点顶部搜索框（或按 `Ctrl + K`）搜索英文/中文功能名直达。

1. **DNS → 记录**：
   - 将博客解析记录（如 `www`）设为 **已代理（橙色云朵）**。
2. **SSL/TLS → 概述**：
   - 加密模式务必选择 **完全（严格）**（切勿选「灵活」，否则会导致无限重定向循环）。
   - 若虚拟主机尚未安装有效证书，进入 **SSL/TLS → 源服务器 → 创建证书**，生成一张 15 年有效期源服务器证书并安装到虚拟主机面板中。
3. **SSL/TLS → 边缘证书**：
   - **始终使用 HTTPS**：开启
   - **TLS 1.3**：开启（减少 1-RTT 握手延迟）
   - **自动 HTTPS 重写**：开启
   - **最低 TLS 版本**：建议 `TLS 1.2`
4. **速度 → 设置**（最新版中文控制台已将旧版「网络」与「速度 → 优化」合并至此）：
   - **内容优化** 区域：
     - **Early Hints**：**开启**
     - **Rocket Loader™**：**务必关闭**（本项目的 `window.SY`、Turnstile 显式渲染、相册灯箱及后台编辑器依赖确定脚本顺序，开启极易引发脚本报错）
     - **Cloudflare Fonts**：**关闭**（本博客已全量本地打包思源宋体/霞鹜文楷，无需 CF 重写 Google 字体）
     - **Speed Brain**：建议**关闭**（避免对共享虚拟主机触发过多预加载请求）
     - *(注：**Brotli** 压缩在新版免费版中已默认全站自动启用，可进一步压缩本地 593KB `fonts.css`、83KB `shared.css` 与 71KB `core.js`)*
   - **协议优化** 区域：
     - **HTTP/2** 与 **HTTP/2 到 Origin**：**开启**
     - **HTTP/3（使用 QUIC）**：**开启**（显著改善大陆晚高峰丢包下的字体/图片并发加载）
     - **0-RTT 连接恢复**：**开启**
     - 确认下方 **始终使用 HTTPS**、**TLS 1.3** 显示为绿色「已启用」。

---

### 3.3 缓存规则（Cache Rules）精准配置

前往左侧菜单 **缓存 → Cache Rules → 创建规则**（免费版提供 10 条）。在「当传入请求匹配时…」右上角选择 **自定义筛选表达式（或点「编辑表达式」）**，直接粘贴下方表达式（看到绿色 **「表达式已通过」** 即可部署），同时兼容默认参数式网址与伪静态网址：

#### 规则 1：静态资源与本地字体强缓存（`Static Assets & Fonts Cache`）
- **表达式**：
  ```text
  starts_with(http.request.uri.path, "/assets/") or (starts_with(http.request.uri.path, "/uploads/") and not starts_with(http.request.uri.path, "/uploads/backup") and not starts_with(http.request.uri.path, "/uploads/_private")) or http.request.uri.path.extension in {"woff2" "woff" "css" "js" "svg" "png" "jpg" "jpeg" "webp" "gif" "ico"}
  ```
- **缓存资格**：选 **符合缓存条件**
- **边缘 TTL**：选 **忽略缓存控制标头，使用此 TTL** → **1 个月**（项目资源已带 `?v=版本号`，版本更新自动刷新）
- **浏览器 TTL**：选 **遵守源服务器 TTL** → 点 **部署**

#### 规则 2：公共 SEO 与印章图标缓存（`SEO & Favicon Cache`）
- **表达式**：
  ```text
  http.request.uri.path in {"/favicon.svg" "/robots.txt" "/sitemap.xml"} or http.request.uri.query contains "s=favicon" or http.request.uri.query contains "s=robots" or http.request.uri.query contains "s=sitemap"
  ```
- **缓存资格**：选 **符合缓存条件**
- **边缘 TTL**：选 **使用源服务器提供的缓存控制标头（如果存在）** → 点 **部署**

#### 规则 3：后台、API、解锁、定时任务与登录会话绕过缓存（`Bypass Admin API & Session`）
- **表达式**：
  ```text
  starts_with(http.request.uri.path, "/admin") or http.request.uri.path eq "/admin.php" or http.request.uri.path eq "/install.php" or starts_with(http.request.uri.path, "/api/") or starts_with(http.request.uri.path, "/cron/") or http.request.uri.query contains "api=" or http.request.uri.query contains "do=" or http.request.uri.query contains "login=" or http.request.uri.query contains "s=cron" or http.request.uri.query contains "m=" or http.cookie contains "SYSESS=" or http.cookie contains "SYREM="
  ```
- **缓存资格**：选 **绕过缓存** → 点 **部署**

> **⚠️ 极其关键的顺序要求**：Cloudflare Cache Rules 从上到下匹配，且 **排在最后（最下面）的命中规则会覆盖前面的规则**！创建完 3 条规则后，请拖动每行左侧的排序点，确保顺序为：
> 1. `Static Assets & Fonts Cache`
> 2. `SEO & Favicon Cache`
> 3. `Bypass Admin API & Session`（**必须放在最后第 3 条！**）
>
> 同时前往 **缓存 → 配置**，确认 **缓存级别** 为 **标准（Standard）**，保留 `?v=` 作为缓存区分键。

---

### 3.4 图片防盗链与安全规则（边缘拦截，不耗虚拟主机流量）

1. **自定义防盗链规则（推荐）**：
   - 前往左侧菜单 **安全性 → 安全规则 → 创建规则**（旧版在 **安全性 → WAF → 自定义规则**），点右上角编辑表达式，填入下面规则（把 `www.example.com` 与 `s3.example.com` 换成你自己的域名）：
     ```text
     (starts_with(http.request.uri.path, "/uploads/") or http.host eq "s3.example.com") and http.request.uri.path.extension in {"jpg" "jpeg" "png" "webp" "gif" "avif"} and not http.referer eq "" and not starts_with(http.referer, "https://www.example.com/")
     ```
   - *(说明：如果同时允许用不带 `www` 的根域名 `https://example.com/` 访问博客，在末尾再追加一句 `and not starts_with(http.referer, "https://example.com/")` 即可；如果未解析根域名 `@` 可忽略。)*
   - **然后采取措施 → 选择操作**：选 **阻止**，状态设为 **活动** → 点 **保存**。
   - 本项目默认响应头为 `Referrer-Policy: strict-origin-when-cross-origin`，主站与 `s3.example.com` 跨子域加载图片时会自动携带主站 `Referer` 正常放行。
   - 若需彻底防 `referrerpolicy="no-referrer"` 盗链，去掉表达式中的 `and not http.referer eq ""` 即可（代价是访客无法直接在新标签页单独打开图片 URL）。
2. **定时备份与防误杀规避**：
   - 不建议对个人博客开启激进的 `Bot Fight Mode`，以免误伤国内手机端或微信/QQ 内置浏览器；如在安全规则中配置了拦截/质询规则，建议为定时备份路径（`starts_with(http.request.uri.path, "/cron/") or http.request.uri.query contains "s=cron"`）新建一条操作为 **跳过** 的放行规则。

---

### 3.5 博客后台必配联动项（切勿遗漏！）

1. **填写 Cloudflare 可信反向代理 IP 网段（极其重要）**：
   - 登录博客后台 → **系统设置 → 安全设置 → 会话安全与反向代理 → 可信反向代理 IP / CIDR 网段**。
   - 直接复制下方 Cloudflare 官方回源 IPv4 + IPv6 网段列表（共 356 字符，符合输入框 500 字限制）粘贴进去并保存：
     ```text
     103.21.244.0/22, 103.22.200.0/22, 103.31.4.0/22, 104.16.0.0/13, 104.24.0.0/14, 108.162.192.0/18, 131.0.72.0/22, 141.101.64.0/18, 162.158.0.0/15, 172.64.0.0/13, 173.245.48.0/20, 188.114.96.0/20, 190.93.240.0/20, 197.234.240.0/22, 198.41.128.0/17, 2400:cb00::/32, 2405:8100::/32, 2405:b500::/32, 2606:4700::/32, 2803:f800::/32, 2a06:98c0::/29, 2c0f:f248::/32
     ```
   - *(官方最新网段核对地址：`https://www.cloudflare.com/ips-v4` 与 `https://www.cloudflare.com/ips-v6`)*
   - **未配置的后果**：[Request::ip()](core/Request.php) 只对可信代理还原 `CF-Connecting-IP` 与 `CF-Visitor`。若未配置，所有访客会被识别为同一个 CF 节点 IP——一旦有人输错 5 次密码触发防爆破，会导致同节点所有访客被连坐锁定 15 分钟，且可能误判 HTTPS 状态。
2. **保持本地字体模式**：在 **系统设置 → 基础设置** 保持 `本地内置字体`，切勿改为海外公共字体 CDN。
3. **版本升级清缓存**：每次覆盖升级文件后，到 Cloudflare 左侧 **缓存 → 配置 → 清除缓存 → 清除所有内容**，确保新版样式与脚本立即生效。

---

## 四、GitHub 代码托管与运维注意事项

### 4.1 上传 GitHub 开源仓库前自检

仓库根目录已内置 [.gitignore](.gitignore)，默认会忽略以下文件与目录，**切勿手动强制提交到公开仓库**：

- `/config.php`（含数据库账密与最高加密主密钥 `app_key`）
- `/data/install.lock`、`/data/blog.db*`、`/data/sessions/`、`/data/logs/`、`/data/vault/`、`/data/cache/`、`/data/tmp/`（仅保留 `data/.gitkeep`、`data/.htaccess`、`data/index.html`）
- `/uploads/` 下的用户附件与照片（仅保留 `uploads/.gitkeep`、`uploads/.htaccess`）
- `*.zip`（如 `suiyue-blog-v1.2.9-release.zip` 等发布归档包，建议通过 GitHub **Releases** 页面作为附件上传分发，不要直接放进 Git 代码树）

> 若此前在本地调试后不慎将 `config.php` 或 `data/blog.db` 提交过历史 commit，请在开源前清洗 Git 历史（或新建干净仓库），并立即在生产站更换管理员密码与 `config.php` 中的 `app_key`。

### 4.2 安全与部署核心注意

1. **生产环境调试开关**：`config.php` 中 `'debug' => false` 务必保持关闭；排查问题临时改为 `true` 后记得改回，日常报错可查看 `data/logs/error-YYYYMM.log`。
2. **Nginx 敏感目录规则不可省**：Apache 自动读取根目录、`.htaccess` 及 `data/.htaccess`，但 **Nginx / Caddy 必须手动配置禁止访问 `/data/`、`/core/`、`/app/`、`/tools/`、`/docs/`、`config.php` 与点文件**。
3. **定时自动备份建议**：在后台「系统设置 → 备份还原」配置好 R2/S3 远程备份路径后，复制「计划任务触发网址（含 `cron_key`）」，在主机面板或外部监控每小时请求一次，即可按设定时间自动加密备份。

---

## 五、常见问题（Q&A）与维护速查

### Q1：上传手机照片时，后台提示“超过服务器上传上限（2M）”或报 `413` 错误怎么办？
1. 本程序根目录已内置 `.user.ini`（`upload_max_filesize = 50M`、`post_max_size = 64M`），覆盖上传后 PHP-FPM 需等待 **1–5 分钟** 缓存过期生效（有终端权限可直接重启 PHP-FPM）。
2. 若使用的是旧版 `mod_php`，请在主机面板的 PHP 参数设置中手动调大 `upload_max_filesize` 与 `post_max_size`。
3. 若进度条走完报 **HTTP 413**，请在 Nginx 加上 `client_max_body_size 64M;` 或在 Caddy 加上 `request_body { max_size 64MB }`；使用 Cloudflare 免费版时单次 HTTP 请求体上限为 **100MB**（已够用，更大文件请对接 R2/S3 走分片直传）。

### Q2：解压后看不到 `.user.ini` 和 `.htaccess` 怎么办？
Linux / macOS 及部分网盘文件管理器默认隐藏 `.` 开头文件（`Ctrl + H` / `Cmd + Shift + .` 或在主机面板勾选「显示隐藏文件」）。**强烈建议把发布压缩包上传到服务器根目录后直接在线解压**，同时核对 `data/.htaccess` 与 `uploads/.htaccess` 是否存在。

### Q3：网盘对接 R2 / S3 提示“第 1 片上传失败”或读取不到 `ETag`？
检查存储桶 CORS 策略：`AllowedOrigins` 必须填写精确协议+域名（如 `https://blog.example.com`，不带末尾 `/`），`AllowedMethods` 包含 `PUT, POST, GET, HEAD`，且 **`ExposeHeaders` 必须包含 `ETag`**（详见 3.1 节）。

### Q4：相册照片没有显示相机、光圈等 EXIF 参数？
系统已内置 `exif` → `imagick` → 纯 PHP JPEG 二进制解析三级兜底。若仍无参数，多为原图经过微信/QQ 非原图转发或截图导致 EXIF 已被源端抹除；此时系统会自动兜底展示图片分辨率与上传日期。

### Q5：后台配置了分类路径，为什么硬盘或 R2 里没看到空文件夹？
- **本机存储**：采用按需自动建目录，上传第一份文件时才会在 `uploads/` 下创建对应文件夹。
- **R2 / S3**：对象存储为扁平键值结构，协议层无物理空目录，上传第一份文件后目录视图会自动出现。

### Q6：开启伪静态时后台环回检测不通过怎么办？
1. Nginx 环境请先按 2.3 节配好 `try_files` 并重载；
2. 用自己浏览器直接打开 `https://你的域名/sy-rewrite-test`，只要页面直接显示纯文本 `sy-rewrite-ok` 即代表伪静态已生效；
3. 若仅因 CF WAF 拦截了服务器自身环回探测，回到后台二次确认框点击「仍然开启」即可。

### Q7：后台开启 Cloudflare Turnstile 需要注意什么？
在 Cloudflare Turnstile 添加小组件并将博客域名加入允许列表后，填入 Site Key 与 Secret Key 并开启。保存时后台会自动探测服务器能否连接 `challenges.cloudflare.com`，若不通会先安全保存密钥并提示确认，避免无出站网络时把站长锁在门外。接入 Cloudflare 代理时务必同时配置 3.5 节的「可信反向代理网段」。

### Q8：覆盖升级后样式错乱或字体变默认字体怎么办？
1. 浏览器按 `Ctrl + F5`（macOS 为 `Cmd + Shift + R`）强刷；
2. 若接入了 Cloudflare，前往左侧 **缓存 → 配置 → 清除缓存 → 清除所有内容**；
3. 检查 [assets/fonts/](assets/fonts) 是否完整保留全部 594 个文件。

---

### 常用维护速查

- **忘记管理员密码**：在站点根目录终端执行 `php tools/reset-password.php 新密码`（至少 8 位）。
- **版本平滑升级**：覆盖除 `config.php`、`data/`、`uploads/` 以外的全部文件，首次访问任意页面即自动完成数据库表结构增量迁移。
- **重新安装**：手动删除 `config.php` 与 `data/install.lock` 后重新访问 `/install.php`。

---

## 授权说明

- 博客程序：[MIT License](LICENSE)
- 内置字体：SIL Open Font License 1.1（思源宋体、霞鹜文楷、马善政）
- 图标与样式基础：Phosphor Icons（MIT）· Tailwind CSS（MIT）
