<?php
/**
 * 系统设置
 * 全部设置均已接入
 * @var array  $s 全部设置
 * @var array  $storages
 * @var array  $bindings
 * @var array  $backups
 * @var string $username
 */
?>
<?php View::start('after'); ?>
<!-- 实例编辑/新增 弹窗 -->
<div class="modal-overlay" id="instance-modal">
  <div class="modal-content max-w-[680px]">
    <div class="modal-head">
      <h3 id="instance-modal-title">添加存储实例</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeInstanceModal()"><i class="ph ph-x"></i></button>
    </div>
    <form id="instance-form" onsubmit="return false" autocomplete="off">
      <input type="hidden" name="id">
      <div class="space-y-4">
        <div class="form-group"><label>存储类型</label>
          <select class="form-input" name="type" onchange="switchInstanceType(this.value)">
            <option value="local">本机存储（网站所在服务器）</option>
            <option value="openlist">OpenList / AList</option>
            <option value="s3">S3 兼容（Cloudflare R2 / 阿里云 OSS / 腾讯云 COS / MinIO …）</option>
          </select></div>
        <div class="form-group"><label>实例名称</label><input type="text" class="form-input" name="name" placeholder="如：主力存储" maxlength="30"></div>

        <div data-type="local" class="type-fields text-sm font-hand text-[#5d5d5d] info-tip p-3 rounded">
          公开文件存放在网站目录（建议根目录 <span class="path-badge">/uploads/</span>，已禁止执行脚本）；私有/加密文件与站点备份自动隔离至 <span class="path-badge">data/vault/</span> 并由后台鉴权输出。
        </div>

        <div data-type="openlist" class="type-fields space-y-4 hidden">
          <div class="form-group"><label>网盘访问网址（OpenList 地址）</label><input type="text" class="form-input" name="url" placeholder="https://pan.example.com（末尾不要带 /api）"></div>
          <div class="form-group"><label>访问令牌 Token（推荐）</label><input type="password" class="form-input" name="token" placeholder="OpenList 后台「设置 → 其他 → 令牌」里复制" autocomplete="new-password"></div>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="form-group"><label>或：登录账号</label><input type="text" class="form-input" name="username" placeholder="不填令牌时使用"></div>
            <div class="form-group"><label>登录密码</label><input type="password" class="form-input" name="password" autocomplete="new-password"></div>
          </div>
          <p class="text-xs text-[#787268] font-hand">建议在 OpenList 里专门新建一个只看博客目录的账号；链接有效期可在 OpenList 后台「签名有效期」里设置。</p>
        </div>

        <div data-type="s3" class="type-fields space-y-4 hidden">
          <div class="form-group"><label>云服务商（选了会帮你自动填好默认地址并提示去哪找密钥）</label>
            <select class="form-input" id="s3-preset" onchange="applyS3Preset(this.value)">
              <option value="">— 选择你用的云存储 —</option>
              <option value="r2">Cloudflare R2（推荐 · 免下行流量费）</option>
              <option value="oss">阿里云 OSS</option>
              <option value="cos">腾讯云 COS</option>
              <option value="kodo">七牛云 Kodo</option>
              <option value="minio">MinIO / 自建对象存储</option>
              <option value="aws">AWS S3</option>
            </select></div>
          <div id="s3-guide-box" class="s3-guide-box hidden"></div>
          <div class="form-group"><label>服务器接入地址（Endpoint）</label><input type="text" class="form-input" name="endpoint" placeholder="https://<账号ID>.r2.cloudflarestorage.com"></div>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="form-group"><label>所在区域（Region）</label><input type="text" class="form-input" name="region" placeholder="Cloudflare R2 填 auto"></div>
            <div class="form-group"><label>存储空间名字（Bucket）</label><input type="text" class="form-input" name="bucket" placeholder="例如 my-blog"></div>
            <div class="form-group"><label>身份编号（AccessKey ID）</label><input type="text" class="form-input" name="access_key"></div>
            <div class="form-group"><label>密钥（SecretKey）</label><input type="password" class="form-input" name="secret_key" autocomplete="new-password"></div>
          </div>
          <details class="mt-2">
            <summary class="cursor-pointer text-xs font-serif text-[#8b3a3a]"><i class="ph ph-sliders-horizontal mr-1"></i> 进阶选项：访问域名与连接方式（一般保持默认即可）</summary>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3">
              <div class="form-group"><label>连接格式（已选预设会自动调好）</label>
                <select class="form-input" name="path_style">
                  <option value="1">路径风格 endpoint/桶名（R2、MinIO 默认）</option>
                  <option value="0">域名风格 桶名.endpoint（阿里云、腾讯云、七牛默认）</option>
                </select></div>
              <div class="form-group"><label>公开图片直链域名（选填）</label><input type="text" class="form-input" name="public_url" placeholder="https://img.example.com"></div>
            </div>
            <p class="text-xs text-[#787268] font-hand mt-2">如果在云后台绑了自己的 CDN / 公开域名，填在这里能让公开图片加载更快；留空也能正常使用。加密与私有文件始终受保护，不会公开直链。</p>
          </details>
        </div>

        <div class="form-group"><label>根目录路径</label><input type="text" class="form-input" name="root" value="/" placeholder="默认 /（本机存储留 / 将自动使用 /uploads/）"></div>
        <div class="form-group"><label>备注说明</label><textarea class="form-input" name="remark" rows="2" placeholder="选填" maxlength="200"></textarea></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-outline" onclick="closeInstanceModal()">取消</button>
        <button type="button" class="btn btn-primary" onclick="saveInstance(true, this)"><i class="ph ph-arrows-clockwise"></i> 先测试连通性再保存</button>
        <button type="button" class="btn btn-outline" onclick="saveInstance(false, this)"><i class="ph ph-floppy-disk"></i> 直接保存</button>
      </div>
    </form>
  </div>
</div>

<!-- 目录浏览器 弹窗 -->
<div class="modal-overlay" id="path-browser-modal">
  <div class="modal-content max-w-[680px]">
    <div class="modal-head">
      <h3>浏览目录</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="closePathBrowser()"><i class="ph ph-x"></i></button>
    </div>
    <div class="mb-4">
      <div class="text-sm text-[#5d5d5d] font-hand mb-2 flex items-center gap-2 flex-wrap">
        <i class="ph ph-folder-open text-[#bfa57d]"></i> 当前路径：<span id="browser-current-path" class="path-badge">/</span>
        <button type="button" class="btn btn-outline btn-sm" onclick="browserUp()"><i class="ph ph-arrow-up"></i> 上一级</button>
      </div>
      <div class="file-browser file-browser-tall" id="browser-file-list"></div>
    </div>
    <div class="flex gap-2 mb-4">
      <input type="text" class="form-input" id="new-folder-name" placeholder="输入新文件夹名称" maxlength="60">
      <button type="button" class="btn btn-primary" onclick="createNewFolder()"><i class="ph ph-folder-plus"></i> 新建</button>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-outline" onclick="closePathBrowser()">取消</button>
      <button type="button" class="btn btn-primary" onclick="selectCurrentPath()"><i class="ph ph-check"></i> 选择此目录</button>
    </div>
  </div>
</div>
<?php View::end(); ?>
<main class="content paper-texture">
            <header class="admin-page-head">
                <div>
                    <h2>系统设置</h2>
                    <p>博客基础配置、存储管理与安全设置</p>
                </div>
            </header>

            <div class="tab-bar" data-tab-url="hash">
                <button type="button" class="tab-btn active" onclick="switchTab(this,'tab-basic')">
                    <i class="ph ph-gear mr-1"></i> 基础设置
                </button>
                <button type="button" class="tab-btn" onclick="switchTab(this,'tab-storage')">
                    <i class="ph ph-database mr-1"></i> 存储设置
                </button>
                <button type="button" class="tab-btn" onclick="switchTab(this,'tab-ai')">
                    <i class="ph ph-sparkle mr-1"></i> AI 助手
                </button>
                <button type="button" class="tab-btn" onclick="switchTab(this,'tab-security')">
                    <i class="ph ph-lock mr-1"></i> 安全设置
                </button>
                <button type="button" class="tab-btn" onclick="switchTab(this,'tab-timezone')">
                    <i class="ph ph-clock mr-1"></i> 时区设置
                </button>
                <button type="button" class="tab-btn" onclick="switchTab(this,'tab-backup')">
                    <i class="ph ph-cloud-arrow-up mr-1"></i> 备份还原
                </button>
            </div>

            <!-- Tab 1: 基础设置（统一单表单保存，不再漏存） -->
            <div class="tab-panel active" id="tab-basic">
  <form id="basic-settings-form" data-groups="basic,nav_labels,seo,url" data-dirty-hint="basic-dirty-hint" onsubmit="return saveSettings(this)">
  <input type="hidden" name="force" id="url-force" value="">
  <div class="stat-card mb-6">
    <h4 class="font-serif font-bold text-lg mb-4">博客基本信息</h4>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
      <div class="form-group"><label>博客标题</label><input type="text" class="form-input" name="blog_title" value="<?= e($s['blog_title']) ?>" maxlength="50" required></div>
      <div class="form-group"><label>副标题</label><input type="text" class="form-input" name="subtitle" value="<?= e($s['subtitle']) ?>" maxlength="50"></div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div class="form-group"><label>网站底部文字</label><input type="text" class="form-input" name="footer_text" value="<?= e($s['footer_text']) ?>" maxlength="100"></div>
      <div class="form-group"><label>版权文字</label><input type="text" class="form-input" name="copyright" value="<?= e($s['copyright']) ?>" maxlength="100"></div>
    </div>
    <div class="mt-4 pt-4 border-t border-dashed border-[#dcd3b2]">
      <div class="form-group mb-0">
        <label>网站印章图标文字</label>
        <div class="flex items-center gap-3 flex-wrap">
          <div class="shrink-0 rounded border border-[#dcd3b2] bg-[#fdfbf6] flex items-center justify-center" style="width:40px;height:40px;padding:3px;" title="朱砂阳文印章预览">
            <img id="site-seal-preview" src="<?= e(Seo::faviconUrl()) ?>" alt="印章图标预览" width="32" height="32" style="width:32px;height:32px;display:block;">
          </div>
          <input type="text" class="form-input" style="width:72px;text-align:center;flex:0 0 auto;" name="site_seal_text" id="site-seal-input" value="<?= e($s['site_seal_text'] ?? '岁') ?>" maxlength="1" placeholder="岁">
          <span class="text-xs text-[#787268] font-hand">用于浏览器标签页朱砂阳文印章图标，最多 1 个字，留空默认显示「岁」</span>
        </div>
      </div>
    </div>
  </div>

  <?php $modDefs = Settings::moduleDefaults(); $subDefs = Settings::moduleSubDefaults(); ?>
  <div class="stat-card mb-6">
    <div class="flex justify-between items-center mb-3 gap-2 flex-wrap">
      <div>
        <h4 class="font-serif font-bold text-lg m-0">左侧书脊与模块名称自定义</h4>
        <p class="text-xs text-[#787268] font-hand mt-1">模块名限 2–6 个汉字或 2–12 个英文字符，英文副标题限 40 字符以内；留空均自动回退默认文案。</p>
      </div>
      <button type="button" class="btn btn-outline btn-sm" onclick="resetNavLabels()"><i class="ph ph-arrow-counter-clockwise"></i> 恢复默认</button>
    </div>
    <div class="mod-label-table">
      <div class="mod-label-head" aria-hidden="true">
        <span>默认模块</span>
        <span>书脊 / 页面主标题</span>
        <span>列表页英文副标题</span>
      </div>
      <?php foreach ($modDefs as $mKey => $mDef): ?>
        <?php $hasSub = isset($subDefs[$mKey]); ?>
        <div class="mod-label-row">
          <div class="mod-label-name"><?= e($mDef) ?></div>
          <div class="mod-label-col">
            <input type="text" class="form-input nav-label-input" id="nav-label-<?= e($mKey) ?>" name="nav_label_<?= e($mKey) ?>" value="<?= e((string) ($s['nav_label_' . $mKey] ?? '')) ?>" placeholder="<?= e($mDef) ?>" maxlength="12" autocomplete="off" aria-label="<?= e($mDef) ?>书脊 / 页面主标题">
          </div>
          <div class="mod-label-col">
            <?php if ($hasSub): ?>
              <input type="text" class="form-input nav-sub-input" id="nav-sub-<?= e($mKey) ?>" name="nav_sub_<?= e($mKey) ?>" value="<?= e((string) ($s['nav_sub_' . $mKey] ?? '')) ?>" placeholder="<?= e($subDefs[$mKey]) ?>" maxlength="40" autocomplete="off" aria-label="<?= e($mDef) ?>列表页英文副标题">
            <?php else: ?>
              <span class="mod-label-note">· 固定展示农历日期</span>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="stat-card mb-6">
    <h4 class="font-serif font-bold text-lg mb-4">首页题记</h4>
    <div class="form-group"><label>题记内容</label>
      <textarea class="form-input" name="epigraph" rows="5" maxlength="2000" placeholder="欢迎来到我的数字庭院..."><?= e($s['epigraph']) ?></textarea></div>
    <div class="text-sm text-[#787268] font-hand mt-2 flex items-center justify-between flex-wrap gap-2">
      <span><i class="ph ph-info text-[#4a6b65] mr-1"></i> 题记将显示在博客首页最上方，每一行是一个段落</span>
      <a href="<?= url('admin/comments', [], 'tab=message') ?>" class="text-[#8b3a3a] hover:underline"><i class="ph ph-pencil-simple"></i> 想改留言板的「博主寄语」点这里 →</a>
    </div>
  </div>

  <div class="stat-card mb-6">
    <h4 class="font-serif font-bold text-lg mb-4">网盘展卷台设置</h4>
    <div class="flex items-center justify-between gap-4 flex-wrap">
      <div>
        <div class="font-serif font-bold">音频自动联网匹配歌词</div>
        <div class="text-sm text-[#787268] font-hand">本地无同名 .lrc 歌词文件时，通过后端代理向开源歌词库 lrclib.net 查询时间轴歌词</div>
      </div>
      <select class="form-input max-w-[150px]" name="drive_lyrics_api_enabled">
        <option value="1"<?= ($s['drive_lyrics_api_enabled'] ?? '1') === '1' ? ' selected' : '' ?>>已启用（默认）</option>
        <option value="0"<?= ($s['drive_lyrics_api_enabled'] ?? '1') !== '1' ? ' selected' : '' ?>>已禁用</option>
      </select>
    </div>
  </div>

  <?php $rw = (string) ($s['url_rewrite'] ?? '0') === '1'; $bp = App::basePath(); $home = rtrim((Request::isHttps() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? ''), '/') . rtrim($bp, '/'); $tryIndex = ($bp === '/' ? '/index.php' : rtrim($bp, '/') . '/index.php') . '$is_args$args'; ?>
  <details class="settings-advanced mb-6" id="basic-advanced-details">
    <summary><i class="ph ph-sliders-horizontal"></i> 高级设置：简洁网址与搜索引擎展示（平时一般不用改）</summary>
    <div class="space-y-4">
      <div>
        <h4 class="font-serif font-bold text-lg mb-1">文章网址风格</h4>
        <p class="text-sm text-[#5d5d5d] font-hand mb-3">默认网址最稳妥，任何服务器都能打开；服务器配好转发规则后，可以换成简洁的 <span class="path-badge">/post/12.html</span> 网址。切换后旧链接仍会自动跳转。</p>
        <div class="space-y-2 font-hand text-sm text-[#5d5d5d]">
          <label class="check-inline"><input type="radio" name="url_rewrite" value="0"<?= $rw ? '' : ' checked' ?>> <strong>默认稳妥网址</strong> <span class="text-[#787268]">— 如 <span class="path-badge"><?= e($home) ?>/?p=12</span></span></label><br>
          <label class="check-inline"><input type="radio" name="url_rewrite" value="1"<?= $rw ? ' checked' : '' ?>> <strong>开启简洁网址</strong> <span class="text-[#787268]">— 如 <span class="path-badge"><?= e($home) ?>/post/12.html</span>（保存时会自动检测服务器是否支持）</span></label>
        </div>
        <div id="rewrite-probe-alert" class="rewrite-alert hidden mt-3" role="alert"></div>

        <details class="mt-3">
          <summary class="cursor-pointer text-xs font-serif text-[#8b3a3a]"><i class="ph ph-list-bullets mr-1"></i> 查看两种网址对照表</summary>
          <div class="overflow-x-auto mt-3"><table class="admin-table">
            <thead><tr><th>页面</th><th>默认网址</th><th>简洁网址</th></tr></thead>
            <tbody>
            <?php foreach ([
                [module_name('posts') . '列表', '/?s=posts', '/posts'], [module_name('posts') . '分类', '/?s=posts&cat=essay', '/posts/essay'], ['日志详情', '/?p=12', '/post/12.html'],
                [module_name('archive'), '/?s=archive', '/archive'], [module_name('albums') . '列表', '/?s=albums', '/albums'], [module_name('albums') . '分类', '/?s=albums&cat=travel', '/albums/travel'],
                ['相册详情', '/?a=summer-trip', '/album/summer-trip.html'], [module_name('drive'), '/?s=drive', '/drive'], ['文件详情', '/?f=35', '/file/35.html'],
                ['文件下载', '/?f=35&dl=1', '/file/35/download'], [module_name('guestbook'), '/?s=guestbook', '/guestbook'], [module_name('nav'), '/?s=nav', '/nav'],
                [module_name('todo'), '/?s=todo', '/todo'], ['翻页', '/?s=posts&page=2', '/posts/page/2'], ['后台', '/admin.php?m=posts', '不变'],
            ] as $r): ?>
              <tr><td class="font-serif whitespace-nowrap"><?= e($r[0]) ?></td><td><span class="path-badge"><?= e($r[1]) ?></span></td><td><span class="path-badge"><?= e($r[2]) ?></span></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
        </details>

        <details class="mt-2" id="rewrite-guide-details">
          <summary class="cursor-pointer text-xs font-serif text-[#8b3a3a]"><i class="ph ph-gear mr-1"></i> 服务器伪静态设置参考</summary>
          <div class="mt-3 text-sm text-[#5d5d5d] font-hand">
            <p class="mb-2"><strong>Nginx / 宝塔面板</strong>：站点设置 → 伪静态中粘贴（配置后请重载 Nginx）：</p>
            <pre class="code-box">location <?= e($bp === '/' ? '/' : rtrim($bp, '/') . '/') ?> {
    try_files $uri $uri/ <?= e($tryIndex) ?>;
}
location ~ ^/(data|core|app|tools)/ { deny all; }</pre>
            <p class="mt-3"><strong>Apache</strong>：网站根目录自带的 <span class="path-badge">.htaccess</span> 已包含规则。</p>
            <p class="mt-2 text-[#787268]">选「开启简洁网址」并点保存时，程序会先请求 <span class="path-badge"><?= e($home) ?>/sy-rewrite-test</span> 检测；也可先在浏览器打开该地址，看到 <span class="path-badge">sy-rewrite-ok</span> 再启用，避免网站打不开。</p>
          </div>
        </details>
      </div>

      <div class="pt-4 border-t border-dashed border-[#dcd3b2]">
        <h4 class="font-serif font-bold text-lg mb-1">搜索引擎收录展示（SEO，留空即可用默认值）</h4>
        <p class="text-sm text-[#5d5d5d] font-hand mb-3">控制百度、Google 搜索结果及浏览器标签页里显示的博客标题与简介</p>
        <div class="grid grid-cols-1 gap-4">
          <div class="form-group"><label>浏览器标签 / 搜索结果标题</label><input type="text" class="form-input" name="seo_title" value="<?= e($s['seo_title']) ?>" maxlength="100" placeholder="留空则直接显示上方的博客标题"></div>
          <div class="form-group"><label>博客主题关键词</label><input type="text" class="form-input" name="seo_keywords" value="<?= e($s['seo_keywords']) ?>" maxlength="200" placeholder="例如：个人博客,随笔,生活记录（多个用逗号隔开）"></div>
          <div class="form-group"><label>给搜索引擎看的一句话介绍</label><textarea class="form-input" name="seo_description" rows="2" maxlength="300" placeholder="简短介绍这个博客记录什么内容（建议 160 字以内）"><?= e($s['seo_description']) ?></textarea></div>
        </div>
      </div>
    </div>
  </details>

  <div class="settings-save-bar">
    <div>
      <span class="settings-dirty-badge hidden" id="basic-dirty-hint"><i class="ph ph-warning-circle"></i> 有尚未保存的改动</span>
    </div>
    <button class="btn btn-primary" type="submit"><i class="ph ph-floppy-disk"></i> 保存以上全部设置</button>
  </div>
  </form>
</div>

<!-- Tab 2: 存储设置 -->
            <div class="tab-panel" id="tab-storage">
  <div class="sub-tab-bar">
    <button type="button" class="sub-tab-btn active" onclick="switchSubTab(this,'subtab-business')"><i class="ph ph-folder-open mr-1"></i> 存放目录</button>
    <button type="button" class="sub-tab-btn" onclick="switchSubTab(this,'subtab-media')"><i class="ph ph-hard-drives mr-1"></i> 存储空间</button>
  </div>

  <!-- 子Tab 1: 存放目录（业务绑定） -->
  <div class="sub-tab-panel active" id="subtab-business">
    <div class="flex justify-between items-center mb-4 gap-3 flex-wrap">
      <div class="admin-section-title m-0 border-0 p-0">各业务存放目录 — 分别指定文章、相册、网盘与备份的位置</div>
      <button type="button" class="btn btn-outline btn-sm" onclick="switchToStorageSpace()"><i class="ph ph-cloud-arrow-up"></i> 管理存储空间</button>
    </div>
    <form id="binding-form" data-dirty-hint="binding-dirty-hint" onsubmit="return saveBindings(this)">
    <?php
      $bizInfo = [
          'post'   => ['ph-pen-nib', '文章附件', '存放子目录', '按 年/月/日 归档', '文章插图与附件自动按日期归类；非公开/定时文章附件自动走私有隔离。', '/uploads/posts/2026/11/27/notes.pdf'],
          'album'  => ['ph-image', '相册照片', '存放子目录', '', '照片与缩略图存入“子目录 / 分类目录 / 相册目录”；私密/加密相册自动隔离保护。', '/uploads/albums/travel/2024-italy/photo1.jpg'],
          'drive'  => ['ph-hard-drives', '个人网盘', '存放子目录', '', '网盘文件存入“子目录 / 分类目录”；私有分类下的文件自动隔离保护。', '/uploads/drive/documents/report.pdf'],
          'backup' => ['ph-cloud-arrow-up', '站点备份', '存放子目录', '默认隔离', '数据库导出与本地附件打包；选用本机存储时统一隔离保存于 data/vault/，禁止外部直访。', 'data/vault/uploads/backup/suiyue-20261127-030000.json.gz'],
      ];
    ?>
    <?php foreach ($bizInfo as $biz => $info): ?>
      <?php $b = $bindings[$biz] ?? null; ?>
      <div class="stat-card mb-6">
        <div class="flex justify-between items-center mb-4">
          <h4 class="font-serif font-bold text-lg flex items-center gap-2"><i class="ph <?= $info[0] ?> text-[#8b3a3a]"></i> <?= $info[1] ?></h4>
          <?php if ($info[3] !== ''): ?><span class="tag tag-green"><?= $info[3] ?></span><?php endif; ?>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
          <div class="form-group"><label>目标存储空间</label>
            <select class="form-input" name="<?= $biz ?>_storage" id="storage-<?= $biz ?>-instance" onchange="onBindingStorageChange('<?= $biz ?>')">
              <?php foreach ($storages as $st): ?>
                <?php $cur = $b && (int) $b['storage_id'] === (int) $st['id']; ?>
                <option value="<?= (int) $st['id'] ?>"<?= $cur ? ' selected' : '' ?><?= $st['status'] !== 'online' && !$cur ? ' disabled class="opt-disabled"' : '' ?>><?= e($st['name']) ?>（<?= e(Storage::TYPES[$st['type']] ?? '') ?><?= $st['status'] !== 'online' ? ' · ' . ($st['status'] === 'disabled' ? '已禁用' : '离线') : '' ?>）</option>
              <?php endforeach; ?>
            </select></div>
          <div class="form-group"><label><?= $info[2] ?></label>
            <div class="flex gap-2">
              <input type="text" class="form-input" name="<?= $biz ?>_root" id="storage-<?= $biz ?>-path" value="<?= e($b['root'] ?? '/') ?>" placeholder="默认 /，可点右侧「选目录」浏览">
              <button type="button" class="btn btn-outline" onclick="openPathBrowser('<?= $biz ?>')"><i class="ph ph-folder-open"></i> 选目录</button>
            </div></div>
        </div>
        <div class="text-sm text-[#5d5d5d] font-hand info-tip p-3 rounded">
          <p class="m-0"><i class="ph ph-info text-[#4a6b65] mr-1"></i> <?= $info[4] ?> 示例：<span class="path-badge"><?= $info[5] ?></span></p>
        </div>
      </div>
    <?php endforeach; ?>
    <p class="text-sm text-[#787268] font-hand mb-4"><i class="ph ph-info text-[#4a6b65]"></i> 调整目录后仅对后续新上传文件生效，历史文件仍按原路径读取，不会丢失。</p>
    <div class="settings-save-bar">
      <div>
        <span class="settings-dirty-badge hidden" id="binding-dirty-hint"><i class="ph ph-warning-circle"></i> 有尚未保存的改动</span>
      </div>
      <button class="btn btn-primary" type="submit"><i class="ph ph-floppy-disk"></i> 保存存放目录</button>
    </div>
    </form>
  </div>

  <!-- 子Tab 2: 存储空间（本机 / OpenList / S3） -->
  <div class="sub-tab-panel" id="subtab-media">
    <div class="flex justify-between items-center mb-4 gap-3 flex-wrap">
      <div class="admin-section-title m-0 border-0 p-0">已接入的存储空间（本机 / OpenList / S3）</div>
      <button type="button" class="btn btn-primary" onclick="openInstanceModal()"><i class="ph ph-plus"></i> 接入新存储空间</button>
    </div>
    <div class="space-y-4 mb-8" id="instance-list">
      <?php if (!$storages): ?><div class="stat-card text-center font-hand text-[#787268]">还没有存储空间。</div><?php endif; ?>
      <?php foreach ($storages as $st): ?>
        <?php
          $status = $st['status'];
          $badge = ['online' => ['#4a6b65', 'ph-check-circle', '在线'], 'disabled' => ['#787268', 'ph-pause-circle', '已禁用'], 'offline' => ['#c4493c', 'ph-x-circle', '离线']][$status] ?? ['#787268', 'ph-question', $status];
          $cfg = Storage::publicConfig($st);
          $addr = $st['type'] === 'local' ? '网站所在服务器目录 ' . $st['root'] : ($st['type'] === 'openlist' ? ($cfg['url'] ?? '') : (($cfg['endpoint'] ?? '') . ' · ' . ($cfg['bucket'] ?? '')));
          $used = Storage::usedBy((int) $st['id']);
        ?>
        <div class="stat-card instance-card <?= $status === 'online' ? 'active' : 'disabled' ?>" data-id="<?= (int) $st['id'] ?>" data-status="<?= e($status) ?>"
             data-json="<?= e(json_encode(['id' => (int) $st['id'], 'type' => $st['type'], 'name' => $st['name'], 'root' => $st['root'], 'remark' => $st['remark']] + $cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
          <div class="flex justify-between items-start mb-3 gap-3 flex-wrap">
            <div>
              <div class="flex items-center gap-2 mb-1 flex-wrap">
                <h4 class="font-serif font-bold text-lg<?= $status === 'offline' ? ' text-[#c4493c]' : '' ?>"><?= e($st['name']) ?><?= $status === 'offline' ? ' <i class="ph ph-warning-circle instance-warn-ico ml-1"></i>' : '' ?></h4>
                <span class="tag tag-gray"><?= e(Storage::TYPES[$st['type']] ?? $st['type']) ?></span>
                <span class="status-badge" style="background:<?= $badge[0] ?>;color:white"><i class="ph <?= $badge[1] ?>"></i> <?= $badge[2] ?></span>
              </div>
              <p class="text-sm text-[#5d5d5d] font-hand break-all"><?= e($addr) ?></p>
            </div>
            <div class="flex gap-2 flex-wrap">
              <button type="button" class="btn btn-outline btn-sm instance-test-btn" onclick="testConnection(<?= (int) $st['id'] ?>, this)"><i class="ph ph-arrows-clockwise"></i> <?= $status === 'offline' ? '重连' : '测试连接' ?></button>
              <button type="button" class="btn btn-outline btn-sm" onclick="editInstance(<?= (int) $st['id'] ?>)"><i class="ph ph-pencil"></i> 编辑</button>
              <button type="button" class="btn btn-outline btn-sm" onclick="toggleInstance(<?= (int) $st['id'] ?>, '<?= $status ?>')"><i class="ph ph-power"></i> <?= $status === 'disabled' ? '启用' : '停用' ?></button>
              <?php if (!$used): ?><button type="button" class="btn btn-danger btn-sm" onclick="deleteInstance(<?= (int) $st['id'] ?>)"><i class="ph ph-trash"></i> 删除</button><?php endif; ?>
            </div>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
            <div><span class="text-[#787268] font-hand">默认目录：</span><span class="path-badge"><?= e($st['root']) ?></span></div>
            <div><span class="text-[#787268] font-hand">已占用：</span><span><?= e(Storage::human(Storage::usage((int) $st['id']))) ?></span></div>
            <div><span class="text-[#787268] font-hand">正在存放：</span><?php if ($used): foreach ($used as $u): ?><span class="tag tag-red"><?= e($u) ?></span> <?php endforeach; else: ?><span class="text-[#787268]">暂未使用</span><?php endif; ?></div>
          </div>
          <?php if ($status !== 'online'): ?><p class="text-xs font-hand text-[#c4493c] mt-2 instance-status-note"><?= $status === 'disabled' ? '已停用：以前存的文件还能看，但新上传不能选这里' : '连接异常：以前的文件可能打不开，请检查账号或点「重连」' ?></p><?php endif; ?>
          <?php if ((string) $st['remark'] !== ''): ?><p class="text-xs font-hand text-[#787268] mt-2">备注：<?= e($st['remark']) ?></p><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="stat-card">
      <h4 class="font-serif font-bold text-sm mb-3">存储小常识（放心不丢文件）</h4>
      <div class="text-sm text-[#5d5d5d] font-hand leading-relaxed space-y-2">
        <p><strong>文字和图片分开存：</strong>文章正文、标题、评论都留在网站自己的数据库里；照片、大文件和备份才放在你选好的存储空间里。</p>
        <p><strong>误删保护：</strong>在后台删除一篇文章或相册时，网盘/服务器里的原始照片文件会替你保留，不会连带着物理删除。</p>
        <p><strong>账号保密：</strong>填入的密钥、令牌都会加密保存在数据库里，再次点编辑时为了安全不会明文显示，留空就表示保持原密码。</p>
      </div>
    </div>
  </div>
</div>

<!-- Tab 3: AI 写作助手 -->
            <?php
              $aiEnabled = ($s['ai_enabled'] ?? '0') === '1';
              $aiProvider = (string) ($s['ai_provider'] ?? 'gemini');
              if (!isset(AiClient::PROVIDERS[$aiProvider])) { $aiProvider = 'gemini'; }
              $aiKeySet = trim((string) ($s['ai_api_key_enc'] ?? '')) !== '';
              $aiReady = AiClient::isReady();
              $aiTagClass = $aiReady ? 'tag-green' : ($aiEnabled ? 'tag-yellow' : 'tag-gray');
              $aiTagText = $aiReady ? '已就绪' : ($aiEnabled ? '配置不完整' : '未启用');
            ?>
            <div class="tab-panel" id="tab-ai">
  <form id="ai-settings-form" data-groups="ai" data-dirty-hint="ai-dirty-hint" onsubmit="return saveSettings(this)" autocomplete="off">
  <div class="stat-card mb-6">
    <div class="flex justify-between items-center mb-3 flex-wrap gap-3">
      <div class="flex items-center gap-2 flex-wrap">
        <h4 class="font-serif font-bold text-lg m-0"><i class="ph ph-sparkle text-[#8b3a3a] mr-1"></i> AI 写作助手配置</h4>
        <span id="ai-status-tag" class="tag <?= $aiTagClass ?>"><?= $aiTagText ?></span>
      </div>
      <select class="form-input max-w-[150px]" name="ai_enabled" id="ai-enabled">
        <option value="0"<?= !$aiEnabled ? ' selected' : '' ?>>已停用（默认）</option>
        <option value="1"<?= $aiEnabled ? ' selected' : '' ?>>已启用</option>
      </select>
    </div>
    <p class="text-sm text-[#787268] font-hand mb-4">启用后，后台写文章工具栏将解锁「AI 写作助手」抽屉（智能 Markdown 排版、文风润色、段落改写、摘要与标签生成）。全部请求经由网站 PHP 后端代理发出，API Key 使用 AES-256-GCM 加密入库，前端永不暴露明文密钥。</p>

    <div class="form-group mb-4">
      <label>接口类型（三选一）</label>
      <div class="ai-provider-grid">
        <?php
          $aiProvDesc = [
              'gemini'     => ['ph-sparkle', 'Google Gemini', '免费额度高，适合中文长文排版与润色'],
              'cloudflare' => ['ph-cloud', 'Cloudflare Workers AI', 'CF 全球边缘免费推理 / AI Gateway'],
              'openai'     => ['ph-plugs-connected', 'OpenAI 兼容接口', '支持 DeepSeek、硅基流动、OneAPI、Ollama 等'],
          ];
        ?>
        <?php foreach ($aiProvDesc as $pk => $pInfo): ?>
          <label class="ai-provider-opt<?= $aiProvider === $pk ? ' active' : '' ?>">
            <input type="radio" name="ai_provider" value="<?= e($pk) ?>"<?= $aiProvider === $pk ? ' checked' : '' ?> onchange="onAiProviderChange(this.value)">
            <span class="ai-provider-title"><i class="ph <?= $pInfo[0] ?>"></i> <?= e($pInfo[1]) ?></span>
            <span class="ai-provider-desc"><?= e($pInfo[2]) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
      <div class="form-group mb-0">
        <label for="ai-base-url">自定义 Base URL / 代理地址（选填）</label>
        <input type="url" class="form-input" id="ai-base-url" name="ai_base_url" value="<?= e((string) ($s['ai_base_url'] ?? '')) ?>" placeholder="<?= e(AiClient::defaultBaseUrl($aiProvider)) ?>" maxlength="300" autocomplete="off">
        <p class="text-xs text-[#787268] font-hand mt-1" id="ai-base-hint">留空使用官方默认地址；国内虚拟主机建议填写反向代理或 Cloudflare AI Gateway 地址。</p>
      </div>
      <div class="form-group mb-0">
        <label for="ai-model">模型名称（选填，留空用默认推荐）</label>
        <div class="flex gap-2">
          <input type="text" class="form-input" id="ai-model" name="ai_model" value="<?= e((string) ($s['ai_model'] ?? '')) ?>" placeholder="<?= e(AiClient::defaultModel($aiProvider)) ?>" maxlength="120" autocomplete="off">
          <button type="button" class="btn btn-outline whitespace-nowrap" id="ai-fetch-models-btn" onclick="fetchAiModels(this)"><i class="ph ph-arrows-clockwise"></i> 获取模型</button>
        </div>
        <select class="form-input mt-2 hidden" id="ai-model-select" onchange="pickAiModel(this)"></select>
        <p class="text-xs text-[#787268] font-hand mt-1" id="ai-model-hint">默认推荐：<span class="path-badge" id="ai-default-model-badge"><?= e(AiClient::defaultModel($aiProvider)) ?></span></p>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div class="form-group mb-0<?= $aiProvider === 'cloudflare' ? '' : ' hidden' ?>" id="ai-account-group">
        <label for="ai-account-id">Cloudflare Account ID <span class="text-[#a93226]">*</span></label>
        <input type="text" class="form-input" id="ai-account-id" name="ai_account_id" value="<?= e((string) ($s['ai_account_id'] ?? '')) ?>" placeholder="Cloudflare 控制台右侧复制的 32 位账户 ID" maxlength="100" autocomplete="off">
        <p class="text-xs text-[#787268] font-hand mt-1">原生接口必填；若上面填写了带 <span class="path-badge">/v1</span> 的 OpenAI 兼容端点则可留空。</p>
      </div>

      <div class="form-group mb-0">
        <label for="ai-api-key">API Key / 令牌</label>
        <div class="secret-input-wrap">
          <input type="password" class="form-input" id="ai-api-key" name="ai_api_key_enc" value="" placeholder="<?= $aiKeySet ? '已加密保存，留空表示不修改' : '粘贴对应服务商的 API Key' ?>" maxlength="500" autocomplete="new-password">
          <button type="button" class="secret-eye-btn" onclick="toggleSecretField(this)" aria-label="显示或隐藏密钥" title="显示/隐藏"><i class="ph ph-eye"></i></button>
        </div>
        <label class="check-inline text-xs font-hand text-[#787268] mt-2<?= $aiKeySet ? '' : ' hidden' ?>" id="ai-key-clear-wrap">
          <input type="checkbox" name="ai_api_key_clear" id="ai-key-clear" value="1"> 清空已保存的 API Key
        </label>
      </div>
    </div>

    <div class="info-tip p-3 rounded mt-4 text-xs text-[#5d5d5d] font-hand leading-relaxed" id="ai-provider-guide"></div>
  </div>

  <div class="settings-save-bar">
    <div>
      <span class="settings-dirty-badge hidden" id="ai-dirty-hint"><i class="ph ph-warning-circle"></i> 有尚未保存的改动</span>
    </div>
    <div class="flex gap-2 flex-wrap">
      <button type="button" class="btn btn-outline" id="ai-test-btn" onclick="testAiConnection(this)"><i class="ph ph-plugs-connected"></i> 连通性测试</button>
      <button class="btn btn-primary" type="submit"><i class="ph ph-floppy-disk"></i> 保存 AI 设置</button>
    </div>
  </div>
  </form>
</div>

<!-- Tab 3: 安全设置 -->
            <div class="tab-panel" id="tab-security">
  <div class="stat-card mb-8">
    <h4 class="font-serif font-bold text-lg mb-4">管理员账号</h4>
    <div class="text-sm text-[#5d5d5d] font-hand mb-4">这是一个单用户博客系统，请妥善保管您的登录信息。修改密码后需要重新登录。</div>
    <form id="password-form" onsubmit="return changePassword()" autocomplete="off">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="form-group"><label>用户名</label><input type="text" class="form-input input-readonly" value="<?= e($username) ?>" readonly></div>
        <div class="form-group"><label for="security-current-pwd">当前密码</label><input type="password" class="form-input" id="security-current-pwd" placeholder="输入当前密码" autocomplete="current-password"></div>
        <div class="form-group"><label for="security-new-pwd">新密码</label><input type="password" class="form-input" id="security-new-pwd" placeholder="至少 8 位" autocomplete="new-password"></div>
        <div class="form-group"><label for="security-confirm-pwd">确认新密码</label><input type="password" class="form-input" id="security-confirm-pwd" placeholder="再次输入新密码" autocomplete="new-password"></div>
      </div>
      <button type="submit" class="btn btn-danger mt-4" id="change-password-btn"><i class="ph ph-key"></i> 修改密码</button>
    </form>
  </div>

  <?php
    $tsCfg = Auth::turnstileConfig();
    $tsEnabled = $tsCfg['enabled'];
    $tsReady = $tsCfg['active'];
    $tsSecretSet = $tsCfg['secret_set'];
    $tsTagClass = $tsReady ? 'tag-green' : ($tsEnabled ? 'tag-yellow' : 'tag-gray');
    $tsTagText = $tsReady ? '已生效' : ($tsEnabled ? '未配齐密钥，暂未生效' : '未启用');
  ?>
  <form id="security-settings-form" data-groups="turnstile,session" data-dirty-hint="security-dirty-hint" onsubmit="return saveSettings(this)">
  <input type="hidden" name="force" id="turnstile-force" value="">
  <div class="stat-card mb-6">
    <div class="flex justify-between items-center mb-3 flex-wrap gap-3">
      <div class="flex items-center gap-2 flex-wrap">
        <h4 class="font-serif font-bold text-lg m-0">登录人机验证（Cloudflare Turnstile）</h4>
        <span id="turnstile-status-tag" class="tag <?= $tsTagClass ?>"><?= $tsTagText ?></span>
      </div>
      <select class="form-input max-w-[150px]" name="turnstile_enabled">
        <option value="0"<?= !$tsEnabled ? ' selected' : '' ?>>已禁用（默认）</option>
        <option value="1"<?= $tsEnabled ? ' selected' : '' ?>>已启用</option>
      </select>
    </div>
    <p class="text-sm text-[#787268] font-hand mb-4">仅在设为「已启用」且 Site Key 与 Secret Key 均填写完整时生效；Secret Key 使用 AES-256-GCM 加密入库、留空表示保持原有密钥。</p>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div class="form-group">
        <label for="turnstile-site-key">Site Key（站点密钥）</label>
        <input type="text" class="form-input" id="turnstile-site-key" name="turnstile_site_key" value="<?= e((string) ($s['turnstile_site_key'] ?? '')) ?>" placeholder="例如 0x4AAAAAAA..." maxlength="200" autocomplete="off">
      </div>
      <div class="form-group">
        <label for="turnstile-secret-key">Secret Key（通信密钥）</label>
        <div class="secret-input-wrap">
          <input type="password" class="form-input" id="turnstile-secret-key" name="turnstile_secret_key" value="" placeholder="<?= $tsSecretSet ? '已加密保存，留空表示不修改' : '例如 0x4AAAAAAA...' ?>" maxlength="200" autocomplete="new-password">
          <button type="button" class="secret-eye-btn" onclick="toggleSecretField(this)" aria-label="显示或隐藏密钥" title="显示/隐藏"><i class="ph ph-eye"></i></button>
        </div>
        <label class="check-inline text-xs font-hand text-[#787268] mt-2<?= $tsSecretSet ? '' : ' hidden' ?>" id="turnstile-clear-wrap">
          <input type="checkbox" name="turnstile_secret_clear" id="turnstile-secret-clear" value="1"> 清空已保存的 Secret Key
        </label>
      </div>
    </div>
  </div>

  <div class="stat-card mb-6">
    <h4 class="font-serif font-bold text-lg mb-4">会话安全与反向代理</h4>
    <div class="space-y-4">
      <div class="flex items-center justify-between gap-4">
        <div><div class="font-serif font-bold">记住登录状态</div><div class="text-sm text-[#787268] font-hand">关闭浏览器后仍保持登录</div></div>
        <select class="form-input max-w-[150px]" name="remember_login">
          <option value="1"<?= $s['remember_login'] === '1' ? ' selected' : '' ?>>已启用</option>
          <option value="0"<?= $s['remember_login'] === '0' ? ' selected' : '' ?>>已禁用</option>
        </select>
      </div>
      <div class="flex items-center justify-between gap-4">
        <div><div class="font-serif font-bold">待办公开</div><div class="text-sm text-[#787268] font-hand">访客能否查看「我的待办」（只能看，不能改）</div></div>
        <select class="form-input max-w-[150px]" name="todo_public">
          <option value="0"<?= $s['todo_public'] !== '1' ? ' selected' : '' ?>>仅自己</option>
          <option value="1"<?= $s['todo_public'] === '1' ? ' selected' : '' ?>>公开只读</option>
        </select>
      </div>
      <div class="flex items-center justify-between gap-4">
        <div><div class="font-serif font-bold">会话超时</div><div class="text-sm text-[#787268] font-hand">超过这段时间无操作自动退出</div></div>
        <select class="form-input max-w-[150px]" name="session_days">
          <?php foreach (['3' => '3天', '7' => '7天', '30' => '30天', '0' => '永不'] as $v => $n): ?>
            <option value="<?= $v ?>"<?= $s['session_days'] === (string) $v ? ' selected' : '' ?>><?= $n ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="pt-4 border-t border-dashed border-[#dcd3b2]">
        <div class="form-group mb-0">
          <label for="trusted-proxies">可信反向代理 IP / CIDR 网段（选填）</label>
          <input type="text" class="form-input" id="trusted-proxies" name="trusted_proxies" value="<?= e((string) ($s['trusted_proxies'] ?? '')) ?>" placeholder="例如：103.21.244.0/22 或 *" maxlength="500">
          <p class="text-xs text-[#787268] font-hand mt-2">本机回环（<span class="path-badge">127.0.0.1</span> / <span class="path-badge">::1</span>）与常见内网代理网关已默认自动信任；仅在网站直接面向外部公网 CDN 边缘节点回源时，才需在此补充 CDN 的回源 IP / 网段。</p>
        </div>
      </div>
    </div>
  </div>
  <div class="settings-save-bar">
    <div>
      <span class="settings-dirty-badge hidden" id="security-dirty-hint"><i class="ph ph-warning-circle"></i> 有尚未保存的改动</span>
    </div>
    <button class="btn btn-primary" type="submit"><i class="ph ph-floppy-disk"></i> 保存安全设置</button>
  </div>
  </form>
</div>

<!-- Tab 4: 时区设置 -->
            <div class="tab-panel" id="tab-timezone">
  <form id="timezone-settings-form" data-groups="timezone" data-dirty-hint="timezone-dirty-hint" onsubmit="return saveSettings(this)">
  <div class="stat-card mb-6">
    <h4 class="font-serif font-bold text-lg mb-4">时区与显示格式</h4>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div class="form-group"><label>网站时区</label>
        <select class="form-input" name="timezone">
          <?php foreach (Time::zones() as $v => $n): ?><option value="<?= e($v) ?>"<?= $s['timezone'] === $v ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
        </select></div>
      <div class="form-group"><label>日期格式</label>
        <select class="form-input" name="date_format">
          <?php foreach (Time::dateFormats() as $v => $n): ?><option value="<?= e($v) ?>"<?= $s['date_format'] === $v ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
        </select></div>
      <div class="form-group"><label>时间格式</label>
        <select class="form-input" name="time_format">
          <?php foreach (Time::timeFormats() as $v => $n): ?><option value="<?= e($v) ?>"<?= $s['time_format'] === $v ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
        </select></div>
      <div class="form-group"><label>每周第一天</label>
        <select class="form-input" name="week_start">
          <?php foreach (['1' => '周一', '0' => '周日', '6' => '周六'] as $v => $n): ?><option value="<?= $v ?>"<?= $s['week_start'] === (string) $v ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <p class="text-sm text-[#787268] font-hand mt-3"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 数据库里统一按世界时（UTC）保存，修改时区后，所有文章的显示时间会自动换算，不会错乱。</p>
  </div>
  <div class="settings-save-bar">
    <div>
      <span class="settings-dirty-badge hidden" id="timezone-dirty-hint"><i class="ph ph-warning-circle"></i> 有尚未保存的改动</span>
    </div>
    <button class="btn btn-primary" type="submit"><i class="ph ph-floppy-disk"></i> 保存时区设置</button>
  </div>
  </form>
</div>

<!-- Tab 5: 备份还原 -->
<?php
  $bk = $bindings['backup'] ?? null;
  $bkStore = null;
  foreach ($storages as $st) {
      if ($bk && (int) $st['id'] === (int) $bk['storage_id']) {
          $bkStore = $st;
          break;
      }
  }
  $bkReady = $bkStore && ($bkStore['status'] ?? '') === 'online';
  $bkFail = ($s['backup_last_at'] !== '' && $s['backup_last_msg'] !== 'ok');
  $bkNeedsWarn = !$bkReady || $bkFail;
  $bkPathDisplay = $s['backup_remote_path'] !== '' ? $s['backup_remote_path'] : ($bk['root'] ?? '/backup/');
  $bkStoreLabel = $bkStore
      ? ($bkStore['name'] . ($bkStore['status'] === 'online' ? '' : ($bkStore['status'] === 'disabled' ? '（已停用）' : '（离线）')))
      : '未配置';
?>
<div class="tab-panel" id="tab-backup">
  <form id="backup-form" data-dirty-hint="backup-dirty-hint" onsubmit="return saveBackupSettings(this)">
  <div class="stat-card mb-6">
    <div class="flex justify-between items-center mb-4 flex-wrap gap-3">
      <h4 class="font-serif font-bold text-lg flex items-center gap-2 m-0"><i class="ph ph-clock-clockwise text-[#8b3a3a]"></i> 自动备份</h4>
      <select class="form-input max-w-[150px]" name="backup_enabled"><option value="1"<?= $s['backup_enabled'] === '1' ? ' selected' : '' ?>>已启用</option><option value="0"<?= $s['backup_enabled'] !== '1' ? ' selected' : '' ?>>已停用</option></select>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
      <div class="form-group"><label>备份频率</label>
        <select class="form-input" name="backup_frequency" id="backup-frequency" onchange="updateBackupPreview()">
          <?php foreach (['daily' => '每天', 'weekly' => '每周（周一）', 'monthly' => '每月（1 日）', 'manual' => '仅手动'] as $v => $n): ?><option value="<?= $v ?>"<?= $s['backup_frequency'] === $v ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
        </select></div>
      <div class="form-group"><label>执行时间</label><input type="time" class="form-input" name="backup_time" id="backup-time" value="<?= e($s['backup_time']) ?>" onchange="updateBackupPreview()"></div>
      <div class="form-group"><label>保留份数</label><input type="number" class="form-input" name="backup_keep" id="backup-keep" value="<?= e($s['backup_keep']) ?>" min="1" max="365" onchange="updateBackupPreview()"></div>
    </div>
    <div class="form-group mb-4">
      <label>远程备份路径（留空则使用「备份存储」的根目录）</label>
      <div class="flex gap-2">
        <input type="text" class="form-input" name="backup_remote_path" id="backup-remote-path" value="<?= e($s['backup_remote_path']) ?>" placeholder="留空则默认 <?= e($bindings['backup']['root'] ?? '/') ?>">
        <button type="button" class="btn btn-outline" onclick="openPathBrowser('backup-remote')"><i class="ph ph-folder-open"></i> 浏览</button>
      </div>
    </div>
    <div class="form-group mb-4">
      <label>备份内容</label>
      <div class="backup-content-grid">
        <label class="backup-check-opt"><input type="checkbox" checked disabled><span>文章、相册、评论等全部数据（必选）</span></label>
        <label class="backup-check-opt"><input type="checkbox" name="backup_with_config" value="1"<?= $s['backup_with_config'] === '1' ? ' checked' : '' ?>><span>存储实例与全部加密密钥配置（推荐）</span></label>
        <label class="backup-check-opt"><input type="checkbox" name="backup_with_local" value="1"<?= $s['backup_with_local'] === '1' ? ' checked' : '' ?>><span>本机 uploads/ 附件文件</span></label>
      </div>
    </div>
    <div class="backup-dest-bar<?= $bkNeedsWarn ? ' is-warn' : '' ?>">
      <div class="backup-dest-main">
        <i class="ph <?= $bkNeedsWarn ? 'ph-warning-circle' : 'ph-hard-drives' ?>"></i>
        <span><?= $bkReady ? '备份将存入：' : '备份存储未就绪：' ?></span>
        <span class="path-badge"><?= e($bkStoreLabel . ' · ' . $bkPathDisplay) ?></span>
        <?php if ($bkReady && $bkFail): ?>
          <span class="backup-dest-note">上次自动备份失败，请检查存储连通性或空间配置</span>
        <?php elseif (!$bkReady): ?>
          <span class="backup-dest-note">请先绑定一个在线存储空间，否则自动/立即备份都会失败</span>
        <?php endif; ?>
      </div>
      <button type="button" class="btn btn-outline btn-sm" onclick="jumpToBackupStorage()">
        <i class="ph ph-sliders-horizontal"></i> <?= $bkReady ? '更换存储空间' : '前往「存储设置 → 存放目录」绑定' ?>
      </button>
    </div>
    <div class="backup-info-box">
      <div class="backup-preview-line">
        <i class="ph ph-info text-[#4a6b65]"></i>
        <span id="backup-preview"></span>
      </div>
      <?php if ($s['backup_cron_key'] !== ''): ?>
      <div class="backup-cron-row">
        <span class="backup-cron-label">计划任务 URL（宝塔 / 主机每小时访问一次）：</span>
        <span class="path-badge break-all" id="cron-url"><?= e((Request::isHttps() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . url('cron.backup', [], 'key=' . $s['backup_cron_key'])) ?></span>
        <button type="button" class="btn btn-outline btn-sm" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('cron-url').textContent).then(function(){showToast('已复制')})" title="复制触发网址"><i class="ph ph-copy"></i> 复制</button>
      </div>
      <?php endif; ?>
      <details class="backup-principle-details">
        <summary><i class="ph ph-caret-right backup-details-caret"></i> 查看备份原理、跨库格式与密钥迁移说明</summary>
        <div class="backup-principle-body">
          <p>备份为通用格式（<span class="path-badge">.json.gz</span>），MySQL 与 SQLite 之间可以互相还原；勾选「存储实例与全部加密密钥配置」后，搬家或重装时系统会在还原过程中自动完成密文重新加密迁移，无需手工重填存储、邮件、Turnstile 或 AI 密钥。</p>
          <p>勾选「本机 uploads/ 附件文件」会同步打包 <span class="path-badge">-uploads.zip</span> 附件压缩包（含密钥信息，请妥善保管备份包）。为避免拖慢访客访问，自动备份仅通过上方专用网址触发，也可随时点击「立即备份」。</p>
        </div>
      </details>
    </div>
    <div class="backup-card-foot">
      <div>
        <span class="settings-dirty-badge hidden" id="backup-dirty-hint"><i class="ph ph-warning-circle"></i> 有尚未保存的改动</span>
      </div>
      <div class="flex gap-2 flex-wrap">
        <button class="btn btn-primary" type="submit"><i class="ph ph-floppy-disk"></i> 保存备份设置</button>
        <button class="btn btn-outline" type="button" onclick="runBackupNow(this)"><i class="ph ph-cloud-arrow-up"></i> 立即备份</button>
      </div>
    </div>
  </div>
  </form>

  <div class="stat-card mb-6">
    <div class="flex justify-between items-center mb-4 flex-wrap gap-3">
      <div class="flex items-center gap-2 flex-wrap">
        <h4 class="font-serif font-bold text-lg flex items-center gap-2 m-0"><i class="ph ph-list-bullets text-[#8b3a3a]"></i> 远程备份列表</h4>
        <?php if ($s['backup_last_at'] !== ''): ?>
          <?php if ($s['backup_last_msg'] === 'ok'): ?>
            <span class="tag tag-green">上次备份：<?= e(Time::date($s['backup_last_at'], true)) ?> · 成功</span>
          <?php else: ?>
            <span class="tag tag-red" title="<?= e($s['backup_last_msg']) ?>">上次备份：<?= e(Time::date($s['backup_last_at'], true)) ?> · 失败</span>
          <?php endif; ?>
        <?php else: ?>
          <span class="tag tag-gray">尚未备份</span>
        <?php endif; ?>
        <span class="tag tag-gray">保留上限 <?= e($s['backup_keep']) ?> 份</span>
      </div>
      <button type="button" class="btn btn-outline btn-sm" onclick="location.hash='tab-backup';location.reload()"><i class="ph ph-arrows-clockwise"></i> 刷新</button>
    </div>
    <div class="overflow-x-auto backup-table-scroll">
      <table class="admin-table backup-table">
        <thead><tr><th>备份文件</th><th>时间</th><th>大小</th><th>方式</th><th>操作</th></tr></thead>
        <tbody>
        <?php if (!$backups): ?><tr><td colspan="5" class="text-center font-hand text-[#787268] py-6">还没有备份。</td></tr><?php endif; ?>
        <?php foreach ($backups as $b): ?>
          <?php $isFailRow = $b['status'] === 'fail'; $fileLabel = (string) $b['file']; ?>
          <tr<?= $isFailRow ? ' class="backup-row-fail"' : '' ?>>
            <td class="font-hand break-all">
              <?php if ($isFailRow): ?>
                <div class="backup-fail-title"><i class="ph ph-warning-circle"></i> <?= ($fileLabel !== '' && $fileLabel !== '（失败）' && $fileLabel !== '(失败)') ? e($fileLabel) : '自动备份任务未完成' ?></div>
                <?php if ((string) $b['message'] !== ''): ?><div class="text-xs text-[#c4493c] mt-1"><?= e($b['message']) ?></div><?php endif; ?>
              <?php else: ?>
                <div><?= e($fileLabel) ?></div>
                <?php if ((string) $b['message'] !== ''): ?><div class="text-xs text-[#787268] mt-1"><?= e($b['message']) ?></div><?php endif; ?>
              <?php endif; ?>
            </td>
            <td class="whitespace-nowrap"><?= e(Time::date($b['created_at'], true)) ?></td>
            <td class="whitespace-nowrap"><?= $b['status'] === 'ok' ? e(Storage::human((int) $b['size'])) : '—' ?></td>
            <td><?php if ($isFailRow): ?><span class="tag tag-red">失败</span><?php elseif ($b['type'] === 'auto'): ?><span class="tag tag-green">自动</span><?php elseif ($b['type'] === 'before-restore'): ?><span class="tag tag-gray">还原前</span><?php else: ?><span class="tag tag-yellow">手动</span><?php endif; ?></td>
            <td class="admin-actions-cell">
              <?php if ($isFailRow): ?>
                <button type="button" class="btn btn-outline btn-sm" onclick="jumpToBackupStorage()"><i class="ph ph-wrench"></i> 去配置</button>
              <?php elseif ($b['status'] === 'ok' && substr($fileLabel, -8) === '.json.gz'): ?><button type="button" class="btn btn-outline btn-sm" onclick="restoreBackup(<?= (int) $b['id'] ?>, <?= e(json_encode($b['file'])) ?>)"><i class="ph ph-clock-counter-clockwise"></i> 还原</button>
              <?php elseif ($b['status'] === 'ok' && substr($fileLabel, -4) === '.zip'): ?><button type="button" class="btn btn-outline btn-sm" onclick="restoreBackup(<?= (int) $b['id'] ?>, <?= e(json_encode($b['file'])) ?>)"><i class="ph ph-clock-counter-clockwise"></i> 还原附件</button><?php endif; ?>
              <?php if ($b['status'] === 'ok'): ?><a class="btn btn-outline btn-sm" href="<?= url('backup.download', ['id' => $b['id']]) ?>" title="下载"><i class="ph ph-download-simple"></i></a><?php endif; ?>
              <button type="button" class="btn btn-danger btn-sm" onclick="deleteBackup(<?= (int) $b['id'] ?>)" title="删除"><i class="ph ph-trash"></i></button>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="stat-card mb-6 danger-zone">
    <div class="flex justify-between items-center gap-2 flex-wrap mb-3">
      <h4 class="font-serif font-bold text-lg flex items-center gap-2 m-0"><i class="ph ph-upload-simple text-[#8b3a3a]"></i> 从本地文件还原</h4>
      <span class="tag tag-red">高危操作 · 覆盖现有数据</span>
    </div>
    <p class="text-sm text-[#5d5d5d] font-hand mb-3">支持上传数据库备份（<span class="path-badge">.json.gz</span>）或本机附件备份（<span class="path-badge">-uploads.zip</span>）。<strong class="text-[#8b3a3a]">还原数据库会覆盖当前全部数据并需重新登录；还原附件会覆盖同名本机文件</strong>（搬家建议先还原数据库，再还原附件）。</p>
    <div class="restore-picker-row">
      <input type="file" id="restore-file" accept=".gz,.zip" class="hidden" onchange="onRestoreFileChange(this)">
      <button type="button" class="btn btn-outline" onclick="document.getElementById('restore-file').click()"><i class="ph ph-folder-open"></i> 选择备份文件</button>
      <span class="restore-file-name" id="restore-file-name">未选择文件（支持 .json.gz / .zip）</span>
      <button type="button" class="btn btn-danger" onclick="restoreFromFile()"><i class="ph ph-clock-counter-clockwise"></i> 上传并还原</button>
    </div>
    <label class="check-inline text-xs font-hand text-[#787268] mt-3"><input type="checkbox" id="restore-force"> 不备份当前数据，直接还原（只在备份存储不可用时勾选）</label>
    <details class="backup-legacy-details mt-3">
      <summary><i class="ph ph-caret-right backup-details-caret"></i> 仅兼容旧版备份：若还原早期版本备份且更换过 config.php，可点此填写源站 app_key</summary>
      <div class="mt-2 max-w-[460px]">
        <input type="text" class="form-input" id="restore-old-key" placeholder="留空自动使用新版备份内置迁移凭证" autocomplete="off">
      </div>
    </details>
  </div>

  <div class="stat-card mb-6">
    <div class="backup-export-row">
      <div class="backup-export-info">
        <h4 class="font-serif font-bold text-lg flex items-center gap-2 mb-1"><i class="ph ph-export text-[#8b3a3a]"></i> 长线数据便携 · 导出全部文章为 Markdown</h4>
        <p class="text-sm text-[#5d5d5d] font-hand m-0">按 <span class="path-badge">YYYY/YYYY-MM-DD-标题.md</span> 导出全部日志与草稿，附带标准 YAML FrontMatter（标题、日期、分类、标签、天气、心情、可见性）打包为 ZIP 下载，便于长期归档或迁移到本地笔记软件。</p>
      </div>
      <button type="button" class="btn btn-outline shrink-0" onclick="exportPostsMarkdown(this)"><i class="ph ph-file-arrow-down"></i> 导出全部文章为 Markdown</button>
    </div>
  </div>
</div>
</main>
