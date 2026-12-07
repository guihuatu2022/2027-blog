# 岁月博客 · 开发规格书（v1.0）

> 单用户个人博客系统 · 纯 PHP（不用框架、不需要 Composer）· MySQL/MariaDB + SQLite
> 本文档是开发依据，也会放进 GitHub 仓库的 `docs/SPEC.md`。
> 原稿 HTML 只用来参考样式和功能，**不直接使用原稿代码**。

---

## 1. 总体目标

| 项目 | 要求 |
|---|---|
| 样式 | 外观和原稿完全一致，代码统一整理成一套设计规范和公共模板 |
| 功能 | 原稿的功能全部保留，所有操作都真正写进数据库 |
| 优化 | 采纳分页、搜索、防垃圾评论、缩略图、备份等建议（**不加 RSS**） |
| 资源 | 不依赖任何 CDN，字体、图标、CSS 全部放在本地 |
| 部署 | PHP 7.4–8.3；Apache / Nginx / 宝塔 / 虚拟主机都能用 |
| 安装 | 像 Typecho 一样的安装向导 |

## 2. 运行环境

- PHP ≥ 7.4（推荐 8.1+）
- 必需扩展：`pdo`、`pdo_mysql` 或 `pdo_sqlite`（二选一）、`json`、`mbstring`、`openssl`、`curl`（用于 OpenList / S3）
- 可选扩展：`gd` 或 `imagick`（生成缩略图）、`exif`（读取照片 EXIF）、`fileinfo`
- 数据库：MySQL ≥ 5.7 / MariaDB ≥ 10.3 / SQLite ≥ 3.24

## 3. 目录结构

```
suiyue-blog/
├── index.php                 唯一入口（前台和后台都从这里进）
├── install.php               安装向导（装好后自动锁定）
├── config.sample.php         配置模板（安装时生成 config.php）
├── .htaccess / nginx.conf.example   伪静态示例
├── core/                     自己写的核心代码（不是框架）
│   ├── App.php               启动、读取配置、错误处理
│   ├── Router.php            路由（内部路径）
│   ├── Url.php               参数式网址：/?p=1、/admin.php?m=posts ⇄ 内部路径
│   ├── DB.php                PDO 封装 + 数据库方言适配
│   ├── db/Mysql.php, Sqlite.php   各数据库的方言差异
│   ├── Auth.php              登录、会话、记住登录、登录失败限制
│   ├── Csrf.php, Security.php     CSRF 防护、XSS 过滤、限流
│   ├── View.php              模板渲染（布局 + 局部模板）
│   ├── Settings.php          读写站点设置（带缓存）
│   ├── Markdown.php          内置轻量 Markdown 解析
│   ├── Image.php             缩略图、EXIF
│   ├── Lunar.php             农历（从原稿 JS 移植，同时保留前端版本）
│   └── storage/
│       ├── StorageInterface.php
│       ├── LocalDriver.php
│       ├── OpenListDriver.php
│       ├── S3Driver.php      自己实现 AWS SigV4 签名，兼容 R2/OSS/COS/MinIO
│       └── StorageManager.php
├── app/
│   ├── controllers/          front/ 前台，admin/ 后台，api/ 异步接口
│   ├── models/               数据表操作
│   └── views/
│       ├── layouts/          front.php、admin.php
│       ├── partials/         头部、侧栏、抽屉、弹窗、分页、提示框
│       ├── front/            11 个前台页面
│       └── admin/            8 个后台页面
├── assets/
│   ├── css/  tokens.css（设计规范）、app.css（编译后的 Tailwind）、front.css、admin.css
│   ├── js/   core.js（公共功能）、front.js、admin.js、lunar.js、editor/
│   ├── fonts/  切片后的字体 + fonts.css
│   └── icons/  Phosphor 图标（本地）
├── uploads/                  本机存储的默认目录
├── data/                     SQLite 数据库、缓存、日志、备份（禁止通过网址访问）
└── docs/                     SPEC.md、部署教程
```

## 4. 设计规范（统一样式）

### 4.1 颜色（原稿 `shared.css` 和 Tailwind 配置里写了两份，统一成一份）

| 变量 | 值 | 用途 |
|---|---|---|
| `--bg-body` / desk | `#cfc6b5` | 桌面背景 |
| `--paper-color` / paper | `#f7f1e3` | 纸张 |
| `--spine-color` / spine | `#2c2a29` | 书脊、后台侧栏 |
| `--text-main` / ink | `#2c2c2c` | 正文 |
| `--text-muted` | `#5d5d5d` | 次要文字 |
| `--accent-color` / red | `#8b3a3a` | 印泥红（强调色） |
| `--accent-hover` | `#a54444` | 鼠标悬停 |
| `--accent-dark` | `#6a1b15` | 按下 |
| `--line-color` / line | `#dcd3b2` | 线条 |
| 状态色 | `#4a6b65` 在线 / `#d4ac0d` 进行中 / `#c4493c` 警告 | 状态标记 |

### 4.2 字体（全部放本地）

| 用途 | 字体 | 字重 |
|---|---|---|
| 正文 `--font-serif` | Noto Serif SC 思源宋体 | 300 / 400 / 600 / 700（前后台统一） |
| 手写 `--font-hand` | LXGW WenKai Screen 霞鹜文楷 | 400 |
| 书法 `--font-calli` | Ma Shan Zheng 马善政 | 400 |

- 按 unicode-range 切成小块，浏览器只下载页面上用到的字
- 后台设置可以选字体方案：本地切片（默认）/ 只用系统字体 / 自定义 CDN 地址

### 4.3 统一规则
- Tailwind 提前编译成本地 `app.css`，前后台共用同一份配置（解决原稿后台没配主题色的问题）
- 去掉原稿里 150 多处行内 `style="..."`，改成语义化的 class
- 公共组件只写一次：书脊导航、手机抽屉、印泥登录弹窗、加密解锁弹窗、提示框、Tab、表格、批量操作栏、分页、灯箱、目录浏览器、上传框
- 页面标题统一：前台为「页面名 - 站点名」，后台为「页面名 · 后台」

## 5. 数据库设计

表名都加可配置的前缀（默认 `sy_`）。两种数据库的差异（自增主键、时间类型、全文搜索、LIMIT 写法）在适配层处理。

| 表 | 主要字段 |
|---|---|
| `users` | id, username, password_hash, remember_token, last_login_at |
| `settings` | key, value（JSON） |
| `categories` | id, type(post/album/drive/nav), name, slug, path, sort, visibility, parent_id |
| `posts` | id, category_id, title, slug, content, content_html, editor(md/html), excerpt, cover, status(publish/draft), visibility(public/password/private), password_hash, is_pinned, weather, mood, views, published_at, created_at, updated_at |
| `attachments` | id, owner_type(post), owner_id, storage_id, path, name, size, mime |
| `albums` | id, category_id, title, slug, subdir, date, location, description, cover_photo_id, cover_url, visibility, password_hash, sort |
| `photos` | id, album_id, storage_id, path, thumb_path, title, description, exif(JSON), width, height, sort, taken_at |
| `drive_files` | id, category_id, storage_id, path, name, size, mime, description, visibility, password_hash, downloads, share_token, sort |
| `comments` | id, post_id(为空表示留言板), parent_id, author, email, url, content, ip, ua, status(pending/approved/spam), is_read, is_admin_reply, created_at |
| `nav_sites` | id, category_id, title, url, icon, description, sort |
| `todos` | id, quadrant(1–4), text, done, sort, created_at |
| `storages` | id, name, type(local/openlist/s3), config(加密后的 JSON), root, status(online/disabled/offline), remark |
| `storage_bindings` | business(post/album/drive/backup), storage_id, root |
| `backups` | id, file, size, storage_id, path, type(auto/manual), status, created_at |
| `login_attempts`, `blocklist` | 登录限流、IP 和关键词黑名单 |

**原则：** 文字信息全部存数据库；存储里只放文件本身。每个文件都记下「用的哪个实例 + 完整路径」。

## 6. 页面与功能清单

### 6.1 前台
| 页面 | 网址 | 功能 |
|---|---|---|
| 首页 | `/` | 题记、农历日期；「最近翻阅」显示 2 篇公开日志（置顶优先）+ 2 个最新公开相册（已去掉年度印记热力图） |
| 日志列表 | `/posts` | 分类筛选、按年份分组、置顶、加密标记、**分页** |
| 日志详情 | `/post/{id或slug}` | 阅读进度条、回到顶部、天气和心情、附件、评论和回复、加密解锁 |
| 归档 | `/archive` | 按年月归档 |
| 相册列表 | `/albums` | 分类筛选、年份折叠、信封卡片、加密解锁；电脑端每行 3 个 |
| 相册详情 | `/album/{slug}` | 瀑布流、**缩略图**、灯箱（前后翻）、EXIF |
| 网盘列表 | `/drive` | 分类、加密锁图标 |
| 网盘详情 | `/drive/{id}` | 预览切换、下载（统计次数）、加密、评论 |
| 留言板 | `/guestbook` | 博主寄语、留言（昵称和邮箱必填）、楼层回复 |
| 常用导航 | `/nav` | 按分类显示网址卡片 |
| 待办 | `/todo` | 四象限 + 番茄钟；**只有博主登录后能编辑**，访客能不能看由设置决定 |
| 搜索（新增） | `/search?q=` | 搜索文章标题和正文（加密和私密文章不参与搜索） |

评论区（日志、相册、网盘三处共用，信笺样式）：标题 → 评论框（在上）→ 评论列表（在下）；博主可以直接「回信」。

公共部分：书脊导航、手机抽屉、印泥登录弹窗（登录后导航里显示后台入口）、提示框。

### 6.2 后台
| 页面 | 功能 |
|---|---|
| 仪表盘 | 文章、相册、照片、文件、留言、待办的统计；各存储实例的状态和用量；快捷入口 |
| 文章管理 | 列表（筛选、分页）、置顶、批量删除和移动分类、分类增删改、查看和上传附件 |
| 文章编辑 | 标题、分类、权限、密码、发布日期、天气、心情；**Markdown 和富文本可以切换**；存草稿、发布；**自动保存** |
| 相册管理 | 分类、相册、照片三个 Tab；上传（多张、拖拽）、编辑、批量移动和删除、选封面、随机生成密码、目录浏览器、EXIF 自动提取 |
| 网盘管理 | 分类、文件两个 Tab；上传（大文件分片）、编辑、批量操作、路径预览、同名自动改名 |
| 留言管理 | 留言、评论两个 Tab；标记已读、回复、批量删除、编辑博主寄语；**审核和垃圾标记** |
| 导航管理 | 分类和网站的增删改、拖拽排序、筛选、批量操作 |
| 设置 | 基础、SEO、存储、安全、时区、**备份还原**；存储的业务配置里增加「备份存储」；另新增评论设置、字体方案、网址格式、编辑器 |

## 7. 存储系统（图二方案）

```
StorageInterface
├── test()        测试连通性
├── list($dir)    浏览目录
├── mkdir($dir)   新建目录
├── put($path, $stream) / initMultipart() 上传 / 分片上传
├── url($path, $expire)   取访问地址（公开文件用直链，私有文件用临时签名链接）
├── delete($path)  只有打开「同时删除物理文件」开关时才会调用
└── usage()       用量
驱动：LocalDriver | OpenListDriver | S3Driver
```

- **路径规则**（照原稿）：
  - 文章：`{根目录}/YYYY/MM/DD/文件名`
  - 相册：`{根目录}/{分类目录}/{相册子目录}/文件名`
  - 网盘：`{根目录}/{分类目录}/文件名`（只有一级分类）
- **实例状态**：在线 → 正常读写；禁用 → 只读，新业务不能选；离线 → 只读，可以点「重连」
- **加密和私有文件**：PHP 先检查权限，通过后生成临时链接，或者由 PHP 中转输出文件
- **大文件**：S3 由浏览器直接分片上传到存储；OpenList 直接对接它的上传接口
- **S3 的「目录」**：按 `/` 前缀分组显示成文件夹；新建目录 = 建一个空的占位对象
- 密钥加密后再存进数据库（用 `config.php` 里的随机密钥）

## 7.1 备份还原
- 设置项：备份频率（每天 / 每周 / 每月 / 仅手动）、执行时间、保留份数、远程备份路径、备份内容（数据库必选；可选站点设置、本机上传文件）
- 备份存到「存储设置 → 备份存储」指定的实例（本机 / OpenList / S3 都可以）；文件名 `suiyue-YYYYMMDD-HHmm.sql.gz`
- 超过保留份数时，自动删除最旧的一份
- 导出为与数据库类型无关的通用格式，MySQL 和 SQLite 之间可以互相还原
- 定时执行：服务器有定时任务就用定时任务；虚拟主机没有的话，在有人访问网站时顺带检查是否到点
- 还原：可以从远程备份列表选，也可以上传本地文件；还原前先自动备份当前数据，并要求输入「还原」二次确认

## 8. 安全设计

- 密码用 `password_hash` 加密；会话超时按设置走（3 / 7 / 30 天 / 永不）；「记住登录」用随机令牌
- 登录失败 5 次锁定 15 分钟
- 所有写操作都校验 CSRF；数据库全部用预处理语句；输出全部转义；富文本走白名单过滤
- 加密内容只有密码校验通过后才输出（解锁状态记在会话里）
- 评论防垃圾：隐藏的陷阱字段、提交频率限制、可选的数学验证码、关键词和 IP 黑名单、可选的先审核再显示
- 上传：扩展名白名单 + 检查文件真实类型；`uploads/` 目录禁止执行 PHP；`data/` 目录禁止通过网址访问

## 9. 安装向导

1. 欢迎页，检查环境（PHP 版本、扩展、目录能不能写）
2. 选择数据库：MySQL/MariaDB（填主机、端口、库名、用户名、密码、表前缀）或 SQLite（文件路径，默认 `data/blog.db`），先测试连接
3. 站点信息：博客标题、管理员用户名和密码、时区
4. 建表、写入示例数据（可选）、生成 `config.php` 和 `data/install.lock`，完成

## 10. 开发阶段

| 阶段 | 内容 | 交付 |
|---|---|---|
| 1 | 设计规范、字体和图标本地化、编译 Tailwind、公共组件，所有页面先做成静态模板 | 能看效果的 zip |
| 2 | 核心代码（数据库、路由、模板、安全）+ 安装向导 | 能安装 |
| 3 | 登录、设置、文章（前后台一起）、编辑器、分页、搜索 | 能写博客 |
| 4 | 评论和留言、归档、防垃圾评论 | |
| 5 | 存储系统（本机 / OpenList / S3）、相册、网盘、缩略图 | |
| 6 | 导航、待办、仪表盘、备份还原（远程备份 / 保留份数 / 定时） | |
| 7 | 全面测试、README、宝塔和虚拟主机部署教程，发布到 GitHub | v1.0 |

## 11. 待确认事项
- 项目在 GitHub 上用什么名字（暂定 `suiyue-blog`）、用什么开源协议（建议 MIT）
- 字体的授权：思源宋体、霞鹜文楷、马善政都是 OFL 协议，可以免费商用和打包分发 ✅
