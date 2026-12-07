<?php
/**
 * 导航管理
 * @var array  $cats
 * @var array  $counts
 * @var array  $sites
 * @var array  $icons
 * @var string $tab   cat / site
 */
$perm = ['public' => '<span class="perm-badge perm-public"><i class="ph ph-globe"></i> 公开</span>', 'private' => '<span class="perm-badge perm-private"><i class="ph ph-lock"></i> 私有</span>'];
View::start('after'); ?>
<div class="modal-overlay" id="edit-nav-cat-modal">
  <div class="modal-content max-w-[520px]">
    <div class="modal-head"><h3 id="cat-modal-title">新增导航分类</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('edit-nav-cat-modal')"><i class="ph ph-x"></i></button></div>
    <form id="cat-form" onsubmit="return saveCat(this)">
      <input type="hidden" name="id">
      <div class="form-group mb-4"><label>分类名称 <span class="text-[#a93226]">*</span></label><input type="text" class="form-input" name="name" placeholder="如：常用工具" maxlength="30" required></div>
      <div class="form-group mb-4"><label>英文标识（选填）</label><input type="text" class="form-input" name="slug" placeholder="留空自动生成，如：tools" maxlength="50"><p class="text-[10px] text-[#787268] font-hand mt-1">用于唯一标识；留空则自动生成</p></div>
      <div class="grid grid-cols-2 gap-4 mb-4">
        <div class="form-group"><label>排序</label><input type="number" class="form-input" name="sort" value="<?= count($cats) + 1 ?>"></div>
        <div class="form-group"><label>权限</label><select class="form-input" name="visibility"><option value="public">🌐 公开</option><option value="private">🔒 私有</option></select></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('edit-nav-cat-modal')">取消</button><button type="submit" class="btn btn-primary"><i class="ph ph-check"></i> 保存</button></div>
    </form>
  </div>
</div>
<div class="modal-overlay" id="site-modal">
  <div class="modal-content max-w-[560px]">
    <div class="modal-head"><h3 id="site-modal-title">添加好站</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('site-modal')"><i class="ph ph-x"></i></button></div>
    <form id="site-form" onsubmit="return saveSite(this)" autocomplete="off">
      <input type="hidden" name="id">
      <div class="stat-card mb-4 p-card">
        <h4 class="font-serif font-bold text-sm text-[#2c2c2c] mb-3 flex items-center gap-2"><i class="ph ph-info text-[#8b3a3a]"></i> 基本信息</h4>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div class="form-group"><label>好站名称 <span class="text-[#a93226]">*</span></label><input type="text" class="form-input" name="title" maxlength="50" placeholder="如：Unsplash" required></div>
          <div class="form-group"><label>网址 <span class="text-[#a93226]">*</span></label><input type="url" class="form-input" name="url" placeholder="https://..." required></div>
          <div class="form-group"><label>所属分类</label><select class="form-input" name="category_id"><option value="0">未分类</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label>排序</label><input type="number" class="form-input" name="sort" value="1"></div>
        </div>
      </div>
      <div class="stat-card mb-4 p-card">
        <h4 class="font-serif font-bold text-sm text-[#2c2c2c] mb-3 flex items-center gap-2"><i class="ph ph-note-pencil text-[#8b3a3a]"></i> 描述与图标</h4>
        <div class="form-group"><label>描述</label><input type="text" class="form-input" name="description" maxlength="100" placeholder="简短描述..."></div>
        <p class="text-[11px] text-[#787268] font-hand mt-2"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 好站权限跟随所属分类，如需调整请到「导航分类」修改分类权限。</p>
        <div class="form-group mt-3">
          <div class="flex items-center justify-between gap-2 flex-wrap">
            <label class="mb-0 flex items-center gap-2">
              <span>备用图标（无法自动抓取时显示）</span>
              <span class="icon-preview-badge" title="当前选中备用图标"><i id="site-icon-preview" class="ph ph-globe-simple"></i></span>
            </label>
            <button type="button" class="btn btn-outline btn-sm" id="icon-picker-toggle" onclick="toggleIconPicker()">
              <i class="ph ph-caret-down"></i> <span>展开选择</span>
            </button>
          </div>
          <input type="hidden" name="icon" value="ph-globe-simple">
          <div class="icon-picker mt-2 hidden" id="icon-picker"><?php foreach ($icons as $ic): ?><button type="button" class="icon-opt" data-icon="<?= e($ic) ?>" onclick="pickIcon(this)"><i class="ph <?= e($ic) ?>"></i></button><?php endforeach; ?></div>
        </div>
        <label class="check-inline text-sm font-hand text-[#5d5d5d] mt-3"><input type="checkbox" name="refetch" value="1"> 重新获取网站图标</label>
        <div class="text-[10px] text-[#787268] font-hand mt-2"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 网站图标由系统自动从网址获取，以 Base64 方式存入数据库，访客浏览时不再请求第三方网站</div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('site-modal')">取消</button><button type="submit" class="btn btn-primary"><i class="ph ph-check"></i> 保存</button></div>
    </form>
  </div>
</div>
<div class="modal-overlay" id="move-modal">
  <div class="modal-content max-w-[520px]">
    <div class="modal-head"><h3>移动到分类</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('move-modal')"><i class="ph ph-x"></i></button></div>
    <p class="text-xs text-[#787268] font-hand mb-3" id="move-count-hint"></p>
    <select class="form-input mb-4" id="move-target"><option value="0">未分类</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select>
    <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('move-modal')">取消</button><button type="button" class="btn btn-primary" onclick="doMove()"><i class="ph ph-check"></i> 移动</button></div>
  </div>
</div>
<?php View::end(); ?>
<main class="content paper-texture">
  <header class="admin-page-head">
    <div><h2>导航管理</h2><p>好站收藏与分类管理 · 拖动行可调整同分类顺序</p></div>
    <div class="admin-head-actions">
      <button type="button" class="btn btn-primary<?= $tab !== 'cat' ? '' : ' hidden' ?>" data-tab-action="tab-site" onclick="openSite()"><i class="ph ph-plus"></i> 添加好站</button>
      <button type="button" class="btn btn-primary<?= $tab === 'cat' ? '' : ' hidden' ?>" data-tab-action="tab-cat" onclick="openCat()"><i class="ph ph-plus"></i> 新增分类</button>
    </div>
  </header>
  <div class="tab-bar" data-tab-url="query">
    <button type="button" class="tab-btn<?= $tab !== 'cat' ? ' active' : '' ?>" onclick="switchTab(this,'tab-site')"><i class="ph ph-globe-simple mr-1"></i> 好站列表 <span class="tab-count"><?= count($sites) ?></span></button>
    <button type="button" class="tab-btn<?= $tab === 'cat' ? ' active' : '' ?>" onclick="switchTab(this,'tab-cat')"><i class="ph ph-folders mr-1"></i> 导航分类 <span class="tab-count"><?= count($cats) ?></span></button>
  </div>
  <div class="tab-panel<?= $tab !== 'cat' ? ' active' : '' ?>" id="tab-site">
    <div class="admin-toolbar">
      <div class="admin-toolbar-filters">
        <select class="form-input admin-filter-select sy-select-md" id="site-filter-cat" onchange="filterSites()"><option value="all">全部分类</option><option value="0">未分类</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select>
      </div>
      <div class="admin-toolbar-actions">
        <div class="admin-search-box"><i class="ph ph-magnifying-glass"></i><input type="search" id="site-filter-q" placeholder="搜索好站..." class="form-input admin-search-input" oninput="filterSites()"></div>
        <button type="button" class="btn admin-reset-btn hidden" id="site-filter-reset" onclick="resetSiteFilter()"><i class="ph ph-arrow-counter-clockwise"></i> 重置</button>
      </div>
    </div>
    <div class="batch-bar"><input type="checkbox" onchange="toggleAll(this,'#tab-site')"><span>全选</span><span class="batch-count">共 <?= count($sites) ?> 个好站</span><span class="batch-selected"></span>
      <div class="batch-actions"><button type="button" class="btn btn-outline btn-sm" onclick="batchMoveNavSites()">批量移动</button><button type="button" class="btn btn-danger btn-sm" onclick="batchDeleteNavSites()"><i class="ph ph-trash"></i> 批量删除</button></div></div>
    <div class="overflow-x-auto"><table class="admin-table">
      <thead><tr><th class="w-8"></th><th class="w-8"></th><th class="admin-col-main">好站</th><th class="admin-col-url">网址</th><th>分类</th><th class="w-16">排序</th><th class="w-20" title="好站权限跟随所属分类">权限</th><th>操作</th></tr></thead>
      <tbody id="site-tbody">
      <?php if (!$sites): ?><tr><td colspan="8" class="text-center font-hand text-[#787268] py-8">还没有好站，点击右上角「添加好站」添加。</td></tr><?php endif; ?>
      <tr id="site-filter-empty" class="hidden"><td colspan="8" class="text-center font-hand text-[#787268] py-8">没有找到符合条件的好站。<button type="button" class="text-[#8b3a3a] underline ml-2 bg-transparent border-0 cursor-pointer font-hand" onclick="resetSiteFilter()">重置筛选</button></td></tr>
      <?php foreach ($sites as $s): ?>
        <tr draggable="true" data-id="<?= (int) $s['id'] ?>" data-cat="<?= (int) $s['category_id'] ?>" data-search="<?= e(mb_strtolower($s['title'] . ' ' . $s['description'] . ' ' . $s['url'])) ?>"
            data-json="<?= e(json_encode(['id' => (int) $s['id'], 'title' => $s['title'], 'url' => $s['url'], 'category_id' => (int) $s['category_id'], 'sort' => (int) $s['sort'], 'visibility' => $s['visibility'], 'description' => $s['description'], 'icon' => $s['icon']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
          <td><input type="checkbox" value="<?= (int) $s['id'] ?>"></td>
          <td class="drag-handle" title="拖动排序"><i class="ph ph-dots-six-vertical"></i></td>
          <td><div class="flex items-center gap-2"><?php if ((string) $s['favicon'] !== ''): ?><img src="<?= e($s['favicon']) ?>" alt="" class="site-favicon-sm"><?php else: ?><i class="ph <?= e($s['icon'] ?: 'ph-globe-simple') ?> text-[#bfa57d]"></i><?php endif; ?><span class="font-serif font-bold"><?= e($s['title']) ?></span></div><?php if ((string) $s['description'] !== ''): ?><div class="text-xs text-[#787268] font-hand mt-0.5"><?= e($s['description']) ?></div><?php endif; ?></td>
          <td class="text-xs"><a class="admin-title-link nav-url-link" href="<?= e($s['url']) ?>" target="_blank" rel="noopener noreferrer" title="<?= e($s['url']) ?>"><?= e($s['url']) ?></a></td>
          <td><span class="tag tag-red"><?= e($s['category_name'] ?: '未分类') ?></span></td>
          <td><?= (int) $s['sort'] ?></td>
          <td class="whitespace-nowrap"><?= $perm[($s['category_visibility'] ?? 'public') === 'private' ? 'private' : 'public'] ?></td>
          <td class="admin-actions-cell"><button type="button" class="btn btn-outline btn-sm" onclick="openSite(this)"><i class="ph ph-pencil"></i> 编辑</button><button type="button" class="btn btn-danger btn-sm" onclick="deleteSites('<?= (int) $s['id'] ?>')" title="删除"><i class="ph ph-trash"></i></button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <div class="tab-panel<?= $tab === 'cat' ? ' active' : '' ?>" id="tab-cat">
    <div class="admin-toolbar">
      <div class="admin-toolbar-filters">
        <span class="text-xs text-[#787268] font-hand"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 好站权限跟随所属分类；删除分类时其下好站会归入「未分类」。</span>
      </div>
    </div>
    <div class="batch-bar"><input type="checkbox" onchange="toggleAll(this,'#tab-cat')"><span>全选</span><span class="batch-count">共 <?= count($cats) ?> 个分类</span><span class="batch-selected"></span>
      <div class="batch-actions"><button type="button" class="btn btn-danger btn-sm" onclick="batchDeleteNavCats()"><i class="ph ph-trash"></i> 批量删除</button></div></div>
    <div class="overflow-x-auto"><table class="admin-table">
      <thead><tr><th class="w-8"></th><th class="admin-col-main">分类名称</th><th>英文标识</th><th class="w-16">排序</th><th class="w-20">好站数</th><th class="w-20">权限</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$cats): ?><tr><td colspan="7" class="text-center font-hand text-[#787268] py-8">还没有分类，点击右上角「新增分类」添加。</td></tr><?php endif; ?>
      <?php foreach ($cats as $c): ?>
        <tr data-json="<?= e(json_encode(['id' => (int) $c['id'], 'name' => $c['name'], 'slug' => $c['slug'], 'sort' => (int) $c['sort'], 'visibility' => $c['visibility']], JSON_UNESCAPED_UNICODE)) ?>">
          <td><input type="checkbox" value="<?= (int) $c['id'] ?>"></td><td class="font-serif font-bold"><?= e($c['name']) ?></td><td><span class="tag tag-red"><?= e($c['slug']) ?></span></td><td><?= (int) $c['sort'] ?></td><td><?= (int) ($counts[(int) $c['id']] ?? 0) ?></td>
          <td class="whitespace-nowrap"><?= $perm[$c['visibility'] === 'private' ? 'private' : 'public'] ?></td>
          <td class="admin-actions-cell"><button type="button" class="btn btn-outline btn-sm" onclick="openCat(this)"><i class="ph ph-pencil"></i> 编辑</button><button type="button" class="btn btn-danger btn-sm" onclick="deleteCats('<?= (int) $c['id'] ?>')" title="删除"><i class="ph ph-trash"></i></button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</main>
