<?php
/**
 * 文章管理（分类 + 文章列表）
 * @var array  $cats
 * @var array  $counts  分类 id => 文章数
 * @var int    $total
 * @var array  $result
 * @var string $statusFilter
 * @var string $visFilter
 * @var int    $catId
 * @var string $catParam
 * @var string $q
 * @var string $tab
 */
$visLabel = [
    'public'   => ['perm-public', 'ph-globe', '公开'],
    'password' => ['perm-encrypted', 'ph-lock-key', '加密'],
    'private'  => ['perm-private', 'ph-lock', '私有'],
];
$catParam = (string) ($catParam ?? ($catId ?: ''));
$statusFilter = (string) ($statusFilter ?? '');
$visFilter = (string) ($visFilter ?? '');
$hasFilter = $catParam !== '' || $statusFilter !== '' || $visFilter !== '' || $q !== '';
View::start('after'); ?>
<!-- 新增 / 编辑文章分类弹窗 -->
<div class="modal-overlay" id="category-modal">
  <div class="modal-content max-w-[520px]">
    <div class="modal-head">
      <h3 id="cat-modal-title">新增文章分类</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeModal('category-modal')"><i class="ph ph-x"></i></button>
    </div>
    <form id="cat-form" onsubmit="return saveCategoryModal(this)" autocomplete="off">
      <input type="hidden" id="cat-id" name="id">
      <div class="form-group mb-4"><label>分类名称 <span class="text-[#a93226]">*</span></label><input type="text" class="form-input" id="cat-name" name="name" placeholder="如：读书笔记" maxlength="30" required></div>
      <div class="form-group mb-4"><label>英文标识（选填）</label><input type="text" class="form-input" id="cat-slug" name="slug" placeholder="留空自动生成，如：reading" maxlength="50"><p class="text-[10px] text-[#787268] font-hand mt-1">用于网址与路径；纯中文分类留空即自动生成唯一标识</p></div>
      <div class="form-group mb-4">
        <label>排序</label>
        <div class="flex items-center gap-3">
          <input type="number" class="form-input w-32" id="cat-order" name="sort" placeholder="数字" value="<?= count($cats) + 1 ?>">
          <span class="text-xs text-[#787268] font-hand">数字越小越靠前</span>
        </div>
      </div>
      <div class="flex justify-end gap-2 modal-foot">
        <button type="button" class="btn btn-outline" onclick="closeModal('category-modal')">取消</button>
        <button type="submit" class="btn btn-primary"><i class="ph ph-check"></i> 保存</button>
      </div>
    </form>
  </div>
</div>
<!-- 批量移动分类弹窗 -->
<div class="modal-overlay" id="move-modal">
  <div class="modal-content max-w-[520px]">
    <div class="modal-head">
      <h3>批量移动分类</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeModal('move-modal')"><i class="ph ph-x"></i></button>
    </div>
    <p class="text-xs text-[#787268] font-hand mb-3" id="move-count-hint"></p>
    <div class="form-group mb-4"><label>移动到</label>
      <select class="form-input" id="move-target">
        <option value="0">未分类</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="modal-foot">
      <button type="button" class="btn btn-outline" onclick="closeModal('move-modal')">取消</button>
      <button type="button" class="btn btn-primary" onclick="doBatchMove()"><i class="ph ph-check"></i> 移动</button>
    </div>
  </div>
</div>
<!-- 文章附件弹窗（接入真实附件接口：列表 / 上传 / 删除） -->
<div class="modal-overlay" id="files-modal">
  <div class="modal-content">
    <div class="modal-head">
      <div><h3>文章附件</h3><p class="modal-head-sub" id="files-post-title"></p></div>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeFilesModal()"><i class="ph ph-x"></i></button>
    </div>
    <div class="mb-3 text-sm"><span class="text-[#5d5d5d] font-hand">存储路径：</span><span class="path-badge">/posts/年/月/日/</span></div>
    <div class="mb-4 space-y-2" id="files-list"></div>
    <div class="mt-4 pt-4 border-t border-[#dcd3b2]">
      <h4 class="font-serif font-bold text-sm mb-2">上传新附件</h4>
      <div class="upload-zone upload-zone-hover border-2 border-dashed border-[#dcd3b2] rounded p-4 text-center cursor-pointer" id="files-drop" onclick="document.getElementById('files-input').click()">
        <div class="upload-icon"><i class="ph ph-cloud-arrow-up text-2xl text-[#bfa57d]"></i></div>
        <div class="upload-text text-sm">点击或拖拽上传（可多选）· 自动存入日期目录</div>
        <input type="file" id="files-input" multiple class="hidden" onchange="uploadPostFiles(this.files); this.value=''">
      </div>
      <p class="text-[11px] text-[#787268] font-hand mt-2">插入正文请到编辑页的附件区操作。</p>
    </div>
    <div class="modal-foot">
      <a class="btn btn-outline" id="files-edit-link" href="#"><i class="ph ph-pencil-simple"></i> 去编辑页</a>
      <button type="button" class="btn btn-outline" onclick="closeFilesModal()">关闭</button>
    </div>
  </div>
</div>

<?php View::end(); ?>
<main class="content paper-texture">
  <header class="admin-page-head">
    <div>
      <h2>文章管理</h2>
      <p>文字存数据库 · 附件存外部存储</p>
    </div>
    <div class="admin-head-actions">
      <a href="<?= url('admin/post-edit') ?>" class="btn btn-primary<?= $tab === 'cat' ? ' hidden' : '' ?>" data-tab-action="tab-list"><i class="ph ph-plus"></i> 写新文章</a>
      <button type="button" class="btn btn-primary<?= $tab !== 'cat' ? ' hidden' : '' ?>" data-tab-action="tab-cat" onclick="openCategoryModal()"><i class="ph ph-plus"></i> 新增分类</button>
    </div>
  </header>

  <div class="tab-bar" data-tab-url="query">
    <button type="button" class="tab-btn<?= $tab !== 'cat' ? ' active' : '' ?>" onclick="switchTab(this,'tab-list')"><i class="ph ph-article mr-1"></i> 文章列表 <span class="tab-count"><?= (int) $total ?></span></button>
    <button type="button" class="tab-btn<?= $tab === 'cat' ? ' active' : '' ?>" onclick="switchTab(this,'tab-cat')"><i class="ph ph-folders mr-1"></i> 文章分类 <span class="tab-count"><?= count($cats) ?></span></button>
  </div>

  <!-- Tab 1: 文章列表 -->
  <div class="tab-panel<?= $tab !== 'cat' ? ' active' : '' ?>" id="tab-list">
    <form class="admin-toolbar" method="get" action="<?= e(Url::formAction('admin/posts')) ?>"><?= Url::formFields('admin/posts') ?>
      <div class="admin-toolbar-filters">
        <select class="form-input admin-filter-select sy-select-md" name="cat" onchange="this.form.submit()">
          <option value="">全部分类</option>
          <option value="uncategorized"<?= $catParam === 'uncategorized' ? ' selected' : '' ?>>未分类</option>
          <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $catParam === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <select class="form-input admin-filter-select sy-select-sm" name="status" onchange="this.form.submit()">
          <option value="">全部状态</option>
          <option value="published"<?= $statusFilter === 'published' ? ' selected' : '' ?>>已发布</option>
          <option value="draft"<?= $statusFilter === 'draft' ? ' selected' : '' ?>>草稿</option>
          <option value="scheduled"<?= $statusFilter === 'scheduled' ? ' selected' : '' ?>>定时</option>
        </select>
        <select class="form-input admin-filter-select sy-select-sm" name="vis" onchange="this.form.submit()">
          <option value="">全部权限</option>
          <option value="public"<?= $visFilter === 'public' ? ' selected' : '' ?>>公开</option>
          <option value="password"<?= $visFilter === 'password' ? ' selected' : '' ?>>加密</option>
          <option value="private"<?= $visFilter === 'private' ? ' selected' : '' ?>>私有</option>
        </select>
      </div>
      <div class="admin-toolbar-actions">
        <div class="admin-search-box">
          <i class="ph ph-magnifying-glass"></i>
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索文章..." class="form-input admin-search-input" maxlength="50" onsearch="if(!this.value && this.defaultValue) this.form.submit()">
        </div>
        <?php if ($hasFilter): ?><a href="<?= url('admin/posts') ?>" class="btn admin-reset-btn"><i class="ph ph-arrow-counter-clockwise"></i> 重置</a><?php endif; ?>
      </div>
    </form>

    <div class="batch-bar">
      <input type="checkbox" onchange="toggleAllCheckboxes(this,'#tab-list')">
      <span>全选</span>
      <span class="batch-count">共 <?= (int) $result['total'] ?> 篇</span>
      <span class="batch-selected"></span>
      <div class="batch-actions">
        <button type="button" class="btn btn-outline btn-sm" onclick="batchMoveCategory()">批量移动分类</button>
        <button type="button" class="btn btn-danger btn-sm" onclick="batchDeleteArticles()"><i class="ph ph-trash"></i> 批量删除</button>
      </div>
    </div>

    <div class="overflow-x-auto"><table class="admin-table">
      <thead><tr><th class="w-8"></th><th class="admin-col-pin">置顶</th><th class="admin-col-main">标题</th><th>分类</th><th>日期</th><th>权限</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$result['rows']): ?>
        <tr><td colspan="8" class="text-center font-hand text-[#787268] py-8"><?= $hasFilter ? '没有符合条件的文章。<a href="' . e(url('admin/posts')) . '" class="text-[#8b3a3a] underline ml-1">重置筛选</a>' : '还没有文章，<a class="text-[#8b3a3a] underline" href="' . e(url('admin/post-edit')) . '">写第一篇</a>。' ?></td></tr>
      <?php endif; ?>
      <?php foreach ($result['rows'] as $p): ?>
        <?php $v = $visLabel[$p['visibility']] ?? $visLabel['public']; $future = $p['status'] === 'publish' && (string) $p['published_at'] > now(); ?>
        <tr>
          <td><input type="checkbox" value="<?= (int) $p['id'] ?>"></td>
          <td class="text-center"><button type="button" class="pin-btn<?= $p['is_pinned'] ? ' active' : '' ?>" title="<?= $p['is_pinned'] ? '已置顶（点击取消）' : '点击置顶' ?>" onclick="togglePin(this, <?= (int) $p['id'] ?>)"><i class="<?= $p['is_pinned'] ? 'ph-fill' : 'ph' ?> ph-push-pin"></i></button></td>
          <td><a class="admin-title-link" href="<?= url('post', ['id' => $p['id']]) ?>" target="_blank"><?= e($p['title']) ?></a></td>
          <td><span class="tag tag-red"><?= e($p['category_name'] ?: '未分类') ?></span></td>
          <td class="whitespace-nowrap"><?= e(Time::date($p['published_at'])) ?></td>
          <td class="whitespace-nowrap"><span class="perm-badge <?= $v[0] ?>"><i class="ph <?= $v[1] ?>"></i> <?= $v[2] ?></span></td>
          <td class="whitespace-nowrap"><?php if ($p['status'] === 'draft'): ?><span class="tag tag-gray">草稿</span><?php elseif ($future): ?><span class="tag tag-yellow">定时</span><?php else: ?><span class="tag tag-green">已发布</span><?php endif; ?></td>
          <td class="admin-actions-cell">
            <a href="<?= url('admin/post-edit', [], 'id=' . (int) $p['id']) ?>" class="btn btn-outline btn-sm"><i class="ph ph-pencil"></i> 编辑</a>
            <button type="button" class="btn btn-outline btn-sm" onclick="viewArticleFiles(<?= (int) $p['id'] ?>, this)" data-title="<?= e($p['title']) ?>" data-edit="<?= e(url('admin/post-edit', [], 'id=' . (int) $p['id'])) ?>"><i class="ph ph-files"></i> 附件</button>
            <button type="button" class="btn btn-danger btn-sm" onclick="deleteArticle(<?= (int) $p['id'] ?>)" title="删除"><i class="ph ph-trash"></i></button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php View::partial('pagination', ['page' => $result['page'], 'pages' => $result['pages'], 'route' => 'admin/posts', 'query' => array_filter(['cat' => $catParam, 'status' => $statusFilter, 'vis' => $visFilter, 'q' => $q], 'strlen')]); ?>
  </div>

  <!-- Tab 2: 文章分类 -->
  <div class="tab-panel<?= $tab === 'cat' ? ' active' : '' ?>" id="tab-cat">
    <div class="admin-toolbar">
      <div class="admin-toolbar-filters">
        <span class="text-xs text-[#787268] font-hand"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 删除分类时，其下文章会自动归入「未分类」，不会丢失内容。</span>
      </div>
    </div>
    <div class="batch-bar">
      <input type="checkbox" onchange="toggleAllCheckboxes(this,'#tab-cat')">
      <span>全选</span>
      <span class="batch-count">共 <?= count($cats) ?> 个分类</span>
      <span class="batch-selected"></span>
      <div class="batch-actions"><button type="button" class="btn btn-danger btn-sm" onclick="batchDeleteCategories()"><i class="ph ph-trash"></i> 批量删除</button></div>
    </div>
    <div class="overflow-x-auto"><table class="admin-table">
      <thead><tr><th class="w-8"></th><th class="admin-col-main">分类名称</th><th>英文标识</th><th class="w-16">排序</th><th class="w-20">文章数</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$cats): ?><tr><td colspan="6" class="text-center font-hand text-[#787268] py-8">还没有分类，点击右上角「新增分类」添加。</td></tr><?php endif; ?>
      <?php foreach ($cats as $c): ?>
        <tr data-id="<?= (int) $c['id'] ?>" data-name="<?= e($c['name']) ?>" data-slug="<?= e($c['slug']) ?>" data-sort="<?= (int) $c['sort'] ?>">
          <td><input type="checkbox" value="<?= (int) $c['id'] ?>"></td>
          <td class="font-serif font-bold"><?= e($c['name']) ?></td>
          <td><span class="tag tag-red"><?= e($c['slug']) ?></span></td>
          <td><?= (int) $c['sort'] ?></td>
          <td><?= (int) ($counts[(int) $c['id']] ?? 0) ?></td>
          <td class="admin-actions-cell">
            <button type="button" class="btn btn-outline btn-sm" onclick="openCategoryModal(<?= (int) $c['id'] ?>)"><i class="ph ph-pencil"></i> 编辑</button>
            <button type="button" class="btn btn-danger btn-sm" onclick="deleteCategory(<?= (int) $c['id'] ?>)" title="删除"><i class="ph ph-trash"></i></button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</main>
