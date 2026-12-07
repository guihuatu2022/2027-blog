<?php
/**
 * 网盘管理：分类 + 文件
 * @var array      $cats
 * @var array      $stats
 * @var array      $result
 * @var int        $catId
 * @var string     $q
 * @var string     $root
 * @var array|null $store
 * @var int        $maxUpload
 * @var int        $total
 * @var array      $storages
 * @var int        $boundStorageId
 * @var array      $collectionsByCat
 * @var string     $tab
 */
$perm = [
    'public'   => '<span class="perm-badge perm-public"><i class="ph ph-globe"></i> 公开</span>',
    'password' => '<span class="perm-badge perm-encrypted"><i class="ph ph-lock-key"></i> 加密</span>',
    'private'  => '<span class="perm-badge perm-private"><i class="ph ph-lock"></i> 私有</span>',
];
$storeName = $store['name'] ?? '未配置';
$direct = ($store['type'] ?? '') === 's3';
View::start('after'); ?>
<!-- 上传文件 / 从存储选择 -->
<div class="modal-overlay" id="upload-modal">
  <div class="modal-content modal-upload">
    <div class="modal-head">
      <div><h3>上传或导入文件</h3><p class="modal-head-sub">支持本地上传，或直接认领存储中已有文件与合集目录</p></div>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeUploadModal()"><i class="ph ph-x"></i></button>
    </div>
    <div class="sub-tab-bar mb-3">
      <button type="button" class="sub-tab-btn active" data-upmode="local" onclick="switchDriveUploadTab('local', this)"><i class="ph ph-upload-simple mr-1"></i> 本地上传</button>
      <button type="button" class="sub-tab-btn" data-upmode="storage" onclick="switchDriveUploadTab('storage', this)"><i class="ph ph-hard-drives mr-1"></i> 从存储选择</button>
    </div>

    <div id="drive-pane-local">
      <form id="upload-form" onsubmit="return false">
      <div class="stat-card mb-4 p-card">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div class="form-group"><label>选择分类</label>
            <select class="form-input" name="category_id" id="upload-category" onchange="updateUploadDrivePath()">
              <option value="0" data-path="uncategorized/">未分类</option>
              <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>" data-path="<?= e($c['path']) ?>" data-vis="<?= e($c['visibility']) ?>"<?= $catId === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select></div>
          <div class="form-group"><label>权限</label>
            <div class="form-input bg-transparent text-sm font-hand text-[#5d5d5d]" id="upload-perm-hint">跟随所选分类</div></div>
          <div class="form-group md:col-span-2"><label for="upload-collection">所属合集 / 专辑（选填，留空为独立单文件；批量上传共用此合集）</label>
            <input type="text" class="form-input" name="collection" id="upload-collection" list="upload-collection-list" maxlength="120" autocomplete="off" placeholder="例如：红楼梦有声书、2026 旅行录像（选填或从已有合集中选择）">
            <datalist id="upload-collection-list"></datalist>
          </div>
          <div class="form-group md:col-span-2"><label>文件描述（可选，支持 Markdown；批量上传时共用此描述）</label><textarea class="form-input" name="description" rows="3" maxlength="5000" placeholder="简短描述，支持 **加粗**、列表、代码块等 Markdown 语法..."></textarea></div>
        </div>
        <div class="mt-3 p-3 rounded flex items-center gap-3 info-box"><i class="ph ph-folder text-[#4a6b65] text-lg flex-shrink-0"></i><div class="text-xs font-hand"><span class="text-[#4a6b65] font-bold">存储路径：</span><span class="path-badge" id="upload-path"><?= e($root) ?></span><span class="text-[#787268] ml-1">（<?= e($storeName) ?>）</span></div></div>
      </div>
      </form>
      <div class="upload-zone border-2 border-dashed border-[#dcd3b2] rounded-lg p-10 text-center cursor-pointer transition-all duration-200 hover:border-[#8b3a3a] hover:bg-[rgba(139,58,58,0.03)]" id="file-drop" onclick="document.getElementById('file-input').click()">
        <div class="upload-icon mb-3"><i class="ph ph-cloud-arrow-up text-4xl text-[#bfa57d]"></i></div>
        <div class="upload-text text-sm font-hand text-[#5d5d5d]">点击或拖拽文件到此区域（选好即自动上传，可多选）</div>
        <div class="text-[11px] text-[#787268] font-serif mt-1">
          <?php if ($direct): ?>S3 存储：大文件分片直传到存储，不受服务器上传上限限制
          <?php else: ?>单文件最大 <?= e(Storage::human($maxUpload)) ?>（服务器 PHP 上传上限；更大的文件建议改用 S3 存储，或调大 upload_max_filesize）<?php endif; ?>
        </div>
        <input type="file" id="file-input" multiple class="hidden" onchange="queueFiles(this.files); this.value=''">
      </div>
      <div id="upload-queue" class="upload-queue mt-4"></div>
      <div class="modal-foot">
        <button type="button" class="btn btn-primary hidden" id="upload-start" onclick="startFileUpload(true)"><i class="ph ph-arrow-clockwise"></i> 重试失败项</button>
        <button type="button" class="btn btn-outline" onclick="closeUploadModal()">关闭</button>
      </div>
    </div>

    <div id="drive-pane-storage" class="hidden">
      <div class="storage-pick-bar">
        <select class="form-input storage-pick-select" id="drive-browse-storage" onchange="onDriveStorageChange()">
          <?php if (empty($storages)): ?>
            <option value="0">暂无可用存储</option>
          <?php else: ?>
            <?php foreach ($storages as $stItem): ?>
              <option value="<?= (int) $stItem['id'] ?>"<?= (int) $stItem['id'] === (int) ($boundStorageId ?? 0) ? ' selected' : '' ?>><?= e($stItem['name']) ?>（<?= e(Storage::TYPES[$stItem['type']] ?? $stItem['type']) ?>）</option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
        <div class="storage-pick-crumbs" id="drive-browse-crumbs"></div>
        <button type="button" class="btn btn-outline btn-sm" id="drive-browse-up" onclick="driveBrowseUp()"><i class="ph ph-arrow-up"></i> 返回上级</button>
      </div>

      <p class="sp-hint-line"><i class="ph ph-info"></i> 点击文件夹进入下一层；勾选文件夹可整包递归导入为合集，点击表头可排序。</p>
      <div class="storage-pick-table-wrap">
        <table class="storage-pick-table">
          <thead>
            <tr>
              <th class="sp-col-chk"><input type="checkbox" id="drive-browse-all" onchange="toggleDriveBrowseAll(this)" title="全选未入库项"></th>
              <th class="sp-th-sort is-sort-asc" data-sort="name" onclick="sortDriveBrowse('name')"><span>文件名</span><i class="ph ph-caret-up sp-sort-ico"></i></th>
              <th class="sp-col-type sp-th-sort" data-sort="type" onclick="sortDriveBrowse('type')"><span>类型</span><i class="ph ph-caret-up-down sp-sort-ico"></i></th>
              <th class="sp-col-size sp-th-sort" data-sort="size" onclick="sortDriveBrowse('size')"><span>大小</span><i class="ph ph-caret-up-down sp-sort-ico"></i></th>
              <th class="sp-col-time sp-th-sort" data-sort="time" onclick="sortDriveBrowse('time')"><span>修改时间</span><i class="ph ph-caret-up-down sp-sort-ico"></i></th>
              <th class="sp-col-stat">状态</th>
            </tr>
          </thead>
          <tbody id="drive-browse-tbody">
            <tr><td colspan="6" class="sp-empty">切换到此页签后自动读取存储目录...</td></tr>
          </tbody>
        </table>
      </div>

      <div class="storage-pick-foot">
        <div class="storage-pick-inputs">
          <select class="form-input storage-pick-cat" id="drive-import-cat" onchange="onDriveImportCatChange()">
            <option value="0" data-path="uncategorized/" data-vis="public">未分类</option>
            <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>" data-path="<?= e($c['path']) ?>" data-vis="<?= e($c['visibility']) ?>"<?= $catId === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
          <input type="text" class="form-input storage-pick-col" id="drive-import-collection" list="drive-import-collection-list" maxlength="120" autocomplete="off" placeholder="所属合集（选填；勾选文件夹时自动填入文件夹名）">
          <datalist id="drive-import-collection-list"></datalist>
        </div>
        <div class="storage-pick-actions">
          <span class="storage-pick-selinfo" id="drive-import-selinfo">未选择项目</span>
          <button type="button" class="btn btn-outline" onclick="closeUploadModal()">关闭</button>
          <button type="button" class="btn btn-primary" id="drive-import-btn" onclick="submitDriveImport()"><i class="ph ph-check"></i> 确认认领入库</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- 编辑分类 -->
<div class="modal-overlay" id="edit-category-modal">
  <div class="modal-content max-w-[520px]">
    <div class="modal-head"><h3 id="cat-modal-title">编辑分类</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('edit-category-modal')"><i class="ph ph-x"></i></button></div>
    <form id="cat-form" onsubmit="return saveCategory(this)">
      <input type="hidden" name="id">
      <div class="form-group mb-4"><label>分类名称 <span class="text-[#a93226]">*</span></label><input type="text" class="form-input" name="name" maxlength="30" required></div>
      <div class="grid grid-cols-2 gap-4 mb-4">
        <div class="form-group"><label>英文标识（选填）</label><input type="text" class="form-input" name="slug" maxlength="50" placeholder="留空自动生成，如：photo"></div>
        <div class="form-group"><label>排序</label><input type="number" class="form-input" name="sort" value="<?= count($cats) + 1 ?>"></div>
      </div>
      <div class="grid grid-cols-2 gap-4 mb-4">
        <div class="form-group"><label>权限</label><select class="form-input" name="visibility"><option value="public">🌐 公开</option><option value="private">🔒 私有（整个分类只有自己可见）</option></select></div>
        <div class="form-group"><label>存储路径（选填，相对 <?= e($root) ?>）</label><input type="text" class="form-input" name="path" placeholder="留空自动按标识建目录"></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('edit-category-modal')">取消</button><button type="submit" class="btn btn-primary"><i class="ph ph-check"></i> 保存</button></div>
    </form>
  </div>
</div>

<!-- 编辑文件 -->
<div class="modal-overlay" id="edit-file-modal">
  <div class="modal-content drive-edit-modal">
    <div class="modal-head"><h3>编辑文件信息</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('edit-file-modal')"><i class="ph ph-x"></i></button></div>
    <form id="file-form" onsubmit="return saveFile(this)" autocomplete="off">
      <input type="hidden" name="id">
      <div class="form-group mb-4"><label>显示名称</label><input type="text" class="form-input" name="name" maxlength="120"></div>
      <div class="grid grid-cols-2 gap-4 mb-4">
        <div class="form-group"><label>分类</label><select class="form-input" name="category_id" id="edit-category" onchange="updateCollectionDatalist('edit')"><option value="0">未分类</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>排序</label><input type="number" class="form-input" name="sort"></div>
      </div>
      <div class="form-group mb-4">
        <label for="edit-collection">所属合集 / 专辑（选填）</label>
        <input type="text" class="form-input" name="collection" id="edit-collection" list="edit-collection-list" maxlength="120" autocomplete="off" placeholder="留空表示独立单文件；同分类同名文件将自动归为一套叠卷">
        <datalist id="edit-collection-list"></datalist>
      </div>
      <div class="form-group mb-4">
        <div class="drive-md-label-row">
          <label for="file-desc-md">文件描述 <span class="drive-md-badge">Markdown</span></label>
          <span class="drive-md-tip">支持 Markdown 排版与纯文本</span>
        </div>
        <div class="drive-md-box" id="drive-md-box">
          <div class="drive-md-toolbar">
            <div class="drive-md-toolbar-left">
              <button type="button" class="drive-md-btn" title="加粗（**文字**）" onclick="driveMdFmt('bold')"><b>B</b></button>
              <button type="button" class="drive-md-btn" title="斜体（*文字*）" onclick="driveMdFmt('italic')"><i>I</i></button>
              <button type="button" class="drive-md-btn" title="小标题（连续点击切换二级/三级/正文）" onclick="driveMdFmt('heading')">H</button>
              <button type="button" class="drive-md-btn" title="引用" onclick="driveMdFmt('quote')">❝</button>
              <button type="button" class="drive-md-btn" title="无序列表" onclick="driveMdFmt('list')"><i class="ph ph-list-bullets"></i></button>
              <button type="button" class="drive-md-btn" title="有序列表" onclick="driveMdFmt('ol')"><i class="ph ph-list-numbers"></i></button>
              <button type="button" class="drive-md-btn" title="代码块" onclick="driveMdFmt('code')"><i class="ph ph-code"></i></button>
              <button type="button" class="drive-md-btn" title="插入链接" onclick="driveMdFmt('link')"><i class="ph ph-link"></i></button>
            </div>
            <div class="drive-md-toolbar-right">
              <button type="button" class="drive-md-preview-btn" id="drive-md-preview-btn" onclick="toggleDriveMdPreview()"><i class="ph ph-eye"></i> 预览</button>
            </div>
          </div>
          <textarea class="drive-md-textarea" id="file-desc-md" name="description" rows="8" maxlength="5000" oninput="syncDriveMdCount()" placeholder="可撰写内容提要或使用说明，支持 **加粗**、## 小标题、- 列表、```代码块``` 等 Markdown 语法；直接写纯文本也完全兼容..."></textarea>
          <div id="file-desc-preview" class="drive-md-preview article-body hidden"></div>
          <div class="drive-md-foot">
            <span>支持标题、加粗、列表、代码块、引用、表格等</span>
            <span id="drive-md-count">0 / 5000</span>
          </div>
        </div>
      </div>
      <label class="drive-edit-hidden-opt">
        <input type="checkbox" name="is_hidden" id="edit-is-hidden" value="1">
        <span>前台隐藏</span>
        <small>启用后仅管理员可预览下载，前台列表、搜索与同卷选集自动隐藏</small>
      </label>
      <p class="text-xs text-[#787268] font-hand mb-4"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 文件权限跟随所属分类，如需调整请到「网盘分类」修改分类权限。</p>
      <div class="text-xs text-[#787268] font-hand p-3 rounded info-tip" id="file-info"></div>
      <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('edit-file-modal')">取消</button><button type="submit" class="btn btn-primary"><i class="ph ph-check"></i> 保存</button></div>
    </form>
  </div>
</div>

<!-- 批量移动 -->
<div class="modal-overlay" id="move-modal">
  <div class="modal-content max-w-[520px]">
    <div class="modal-head"><h3>移动到分类</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('move-modal')"><i class="ph ph-x"></i></button></div>
    <p class="text-xs text-[#787268] font-hand mb-3" id="move-count-hint"></p>
    <div class="form-group mb-4"><select class="form-input" id="move-target"><option value="0">未分类</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('move-modal')">取消</button><button type="button" class="btn btn-primary" onclick="doMove()"><i class="ph ph-check"></i> 移动</button></div>
  </div>
</div>
<script>
window.SY_DRIVE_COLLECTIONS = <?= json_encode($collectionsByCat ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
window.SY_DRIVE_BROWSE = <?= json_encode(['root' => $root, 'boundStorageId' => (int) ($boundStorageId ?? 0)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
</script>
<?php View::end();
$catParam = (string) ($catParam ?? ($catId ?: ''));
$typeFilter = (string) ($typeFilter ?? '');
$hasFilter = $catParam !== '' || $typeFilter !== '' || $q !== '';
?>
<main class="content paper-texture">
  <header class="admin-page-head">
    <div><h2>网盘管理</h2><p>元数据存数据库 · 文件存「<?= e($storeName) ?>」 · 根目录 <?= e($root) ?></p></div>
    <div class="admin-head-actions">
      <button type="button" class="btn btn-primary<?= $tab !== 'category' ? '' : ' hidden' ?>" data-tab-action="tab-files" onclick="openUploadModal()"><i class="ph ph-plus"></i> 上传文件</button>
      <button type="button" class="btn btn-primary<?= $tab === 'category' ? '' : ' hidden' ?>" data-tab-action="tab-category" onclick="openCategory()"><i class="ph ph-plus"></i> 新增分类</button>
    </div>
  </header>
  <div class="tab-bar" data-tab-url="query">
    <button type="button" class="tab-btn<?= $tab !== 'category' ? ' active' : '' ?>" onclick="switchTab(this,'tab-files')"><i class="ph ph-files mr-1"></i> 文件列表 <span class="tab-count"><?= (int) $total ?></span></button>
    <button type="button" class="tab-btn<?= $tab === 'category' ? ' active' : '' ?>" onclick="switchTab(this,'tab-category')"><i class="ph ph-folders mr-1"></i> 网盘分类 <span class="tab-count"><?= count($cats) ?></span></button>
  </div>

  <div class="tab-panel<?= $tab !== 'category' ? ' active' : '' ?>" id="tab-files">
    <form class="admin-toolbar" method="get" action="<?= e(Url::formAction('admin/drive')) ?>"><?= Url::formFields('admin/drive') ?>
      <div class="admin-toolbar-filters">
        <select class="form-input admin-filter-select sy-select-md" name="cat" onchange="this.form.submit()">
          <option value="">全部分类</option>
          <option value="uncategorized"<?= $catParam === 'uncategorized' ? ' selected' : '' ?>>未分类</option>
          <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $catParam === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <select class="form-input admin-filter-select sy-select-sm" name="type" onchange="this.form.submit()">
          <option value="">全部类型</option>
          <option value="image"<?= $typeFilter === 'image' ? ' selected' : '' ?>>图片</option>
          <option value="av"<?= $typeFilter === 'av' ? ' selected' : '' ?>>音视频</option>
          <option value="doc"<?= $typeFilter === 'doc' ? ' selected' : '' ?>>文档</option>
          <option value="zip"<?= $typeFilter === 'zip' ? ' selected' : '' ?>>压缩包</option>
        </select>
      </div>
      <div class="admin-toolbar-actions">
        <div class="admin-search-box"><i class="ph ph-magnifying-glass"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索文件..." class="form-input admin-search-input" maxlength="50" onsearch="if(!this.value && this.defaultValue) this.form.submit()"></div>
        <?php if ($hasFilter): ?><a href="<?= url('admin/drive') ?>" class="btn admin-reset-btn"><i class="ph ph-arrow-counter-clockwise"></i> 重置</a><?php endif; ?>
      </div>
    </form>
    <div class="batch-bar"><input type="checkbox" onchange="toggleAll(this,'#tab-files')"><span>全选</span><span class="batch-count">共 <?= (int) ($result['total_units'] ?? $result['total']) ?> 项<?= ((int) ($result['total_units'] ?? $result['total']) !== (int) $result['total']) ? '（含 ' . (int) $result['total'] . ' 个文件）' : '' ?></span><span class="batch-selected"></span>
      <div class="batch-actions"><?php if (!empty($hasCollections)): ?><button type="button" class="btn btn-outline btn-sm" id="drive-expand-all" onclick="toggleAllDriveCollections()" data-expanded="<?= $q !== '' ? '1' : '0' ?>"><i class="ph <?= $q !== '' ? 'ph-arrows-in-line-vertical' : 'ph-arrows-out-line-vertical' ?>"></i> <?= $q !== '' ? '收起全部合集' : '展开全部合集' ?></button><?php endif; ?><button type="button" class="btn btn-outline btn-sm" onclick="batchMove()">批量移动</button><button type="button" class="btn btn-danger btn-sm" onclick="batchDeleteDriveFiles()"><i class="ph ph-trash"></i> 批量删除</button></div></div>
    <div class="overflow-x-auto"><table class="admin-table">
      <thead><tr><th class="w-8"></th><th class="admin-col-main">文件名</th><th>分类</th><th title="文件权限随所属分类">权限</th><th>大小与下载</th><th>存储与时间</th><th>操作</th></tr></thead>
      <tbody>
      <?php
        $units = $result['units'] ?? [];
        $colSeq = 0;
        $renderFileRow = function (array $f, string $rowClass, string $groupId = '', int $seqNo = 0) use ($perm, $companionLrcIds): void {
            $isHidden = !empty($f['is_hidden']);
            $isCompanionLrc = !empty($companionLrcIds[(int) $f['id']]);
            $fj = ['id' => (int) $f['id'], 'name' => $f['name'], 'category_id' => (int) $f['category_id'], 'collection' => (string) ($f['collection'] ?? ''), 'sort' => (int) $f['sort'], 'is_hidden' => $isHidden ? 1 : 0, 'description' => $f['description'], 'visibility' => $f['visibility'], 'path' => $f['path'], 'storage' => $f['storage_name'], 'size' => Storage::human((int) $f['size']), 'mime' => $f['mime']];
            $trCls = trim($rowClass . ($isHidden ? ' is-drive-hidden' : ''));
            $chkChange = $groupId !== '' ? 'syncDriveGroupCheckbox(\'' . e($groupId) . '\')' : 'syncDriveBatchUI()';
            ?>
        <tr<?= $trCls !== '' ? ' class="' . e($trCls) . '"' : '' ?><?= $groupId !== '' ? ' data-group="' . e($groupId) . '"' : '' ?> data-id="<?= (int) $f['id'] ?>" data-hidden="<?= $isHidden ? '1' : '0' ?>" data-json="<?= e(json_encode($fj, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES)) ?>">
          <td><input type="checkbox" class="drive-file-chk"<?= $groupId !== '' ? ' data-group="' . e($groupId) . '"' : '' ?> value="<?= (int) $f['id'] ?>" onchange="<?= $chkChange ?>"></td>
          <td>
            <div class="drive-title-row<?= $groupId !== '' ? ' drive-child-row' : '' ?>">
              <?php if ($groupId !== ''): ?><span class="drive-child-idx"><?= sprintf('%02d', $seqNo) ?></span><?php endif; ?>
              <a class="admin-title-link" href="<?= url('drive-file', ['id' => $f['id']]) ?>" target="_blank"><i class="ph <?= Upload::icon((string) $f['file_type']) ?> text-[#bfa57d]"></i> <?= e($f['name']) ?></a>
              <?php if ($groupId !== '' && (int) ($f['sort'] ?? 0) !== 0): ?><span class="drive-sort-chip" title="合集内排序值">序 <?= (int) $f['sort'] ?></span><?php endif; ?>
              <span class="drive-hidden-badge<?= $isHidden ? '' : ' hidden' ?>"><i class="ph ph-eye-slash"></i> 已隐藏</span>
              <?php if ($isCompanionLrc): ?><span class="drive-lrc-badge" title="与同分类音频同名，前台列表与合集自动隐身"><i class="ph ph-music-notes-simple"></i> 伴生歌词</span><?php endif; ?>
            </div>
            <?php if ($groupId === '' && !empty($f['collection'])): ?>
              <div class="drive-col-row"><span class="drive-col-badge" title="所属合集 / 专辑"><i class="ph ph-books"></i> <?= e($f['collection']) ?></span></div>
            <?php endif; ?>
          </td>
          <td><span class="tag tag-red"><?= e($f['category_name'] ?: '未分类') ?></span></td>
          <td class="whitespace-nowrap"><?= $perm[($f['category_visibility'] ?? 'public') === 'private' ? 'private' : 'public'] ?></td>
          <td class="whitespace-nowrap">
            <div class="drive-dual-main"><?= e(Storage::human((int) $f['size'])) ?></div>
            <div class="drive-dual-sub"><?= (int) $f['downloads'] ?> 次下载</div>
          </td>
          <td class="whitespace-nowrap">
            <div class="drive-dual-main"><?= e($f['storage_name'] ?: '（已删除）') ?></div>
            <div class="drive-dual-sub"><?= e(Time::date($f['created_at'])) ?></div>
          </td>
          <td class="admin-actions-cell">
            <button type="button" class="btn btn-outline btn-sm drive-vis-btn<?= $isHidden ? ' is-hidden' : '' ?>" onclick="toggleDriveHidden(<?= (int) $f['id'] ?>, this)" title="<?= $isHidden ? '当前已隐藏，点击恢复前台显示' : '点击在前台隐藏此文件' ?>" aria-label="<?= $isHidden ? '恢复前台显示' : '在前台隐藏' ?>"><i class="ph <?= $isHidden ? 'ph-eye-slash' : 'ph-eye' ?>"></i></button><button type="button" class="btn btn-outline btn-sm" onclick="editFile(this)"><i class="ph ph-pencil"></i> 编辑</button><button type="button" class="btn btn-danger btn-sm" onclick="deleteFiles('<?= (int) $f['id'] ?>')" title="删除"><i class="ph ph-trash"></i></button>
          </td>
        </tr>
            <?php
        };
      ?>
      <?php if (!$units): ?><tr><td colspan="7" class="text-center font-hand text-[#787268] py-8"><?= $hasFilter ? '没有符合条件的文件。<a href="' . e(url('admin/drive')) . '" class="text-[#8b3a3a] underline ml-1">重置筛选</a>' : '还没有文件，点击右上角「上传文件」添加。' ?></td></tr><?php endif; ?>
      <?php foreach ($units as $u): ?>
        <?php if (!empty($u['is_collection'])): ?>
          <?php
            $colSeq++;
            $gid = 'col-' . $colSeq;
            $items = $u['items'];
            $expanded = ($q !== '');
            $isPrivCat = ($u['category_visibility'] ?? 'public') === 'private';
          ?>
          <tr class="drive-col-group<?= $expanded ? ' is-expanded' : '' ?>" data-group="<?= e($gid) ?>">
            <td><input type="checkbox" class="drive-col-chk" data-group="<?= e($gid) ?>" onchange="toggleDriveCollectionChecks(this)" title="全选或取消整个合集（共 <?= count($items) ?> 个文件）"></td>
            <td>
              <div class="drive-title-row">
                <button type="button" class="drive-col-toggle" onclick="toggleDriveCollection('<?= e($gid) ?>')" aria-expanded="<?= $expanded ? 'true' : 'false' ?>">
                  <i class="ph ph-caret-right drive-col-caret"></i>
                  <i class="ph ph-books text-[#8b3a3a]"></i>
                  <span class="drive-col-title"><?= e($u['collection']) ?></span>
                </button>
                <span class="drive-col-count">共 <?= count($items) ?> 项</span>
                <?php if ((int) $u['hidden_count'] > 0): ?><span class="drive-hidden-badge"><i class="ph ph-eye-slash"></i> <?= (int) $u['hidden_count'] ?> 隐藏</span><?php endif; ?>
              </div>
            </td>
            <td><span class="tag tag-red"><?= e($u['category_name'] ?: '未分类') ?></span></td>
            <td class="whitespace-nowrap"><?= $perm[$isPrivCat ? 'private' : 'public'] ?></td>
            <td class="whitespace-nowrap">
              <div class="drive-dual-main"><?= e(Storage::human((int) $u['total_size'])) ?></div>
              <div class="drive-dual-sub"><?= (int) $u['total_downloads'] ?> 次下载</div>
            </td>
            <td class="whitespace-nowrap">
              <div class="drive-dual-main"><?= e($u['storage_name']) ?></div>
              <div class="drive-dual-sub"><?= e(Time::date($u['latest_at'])) ?></div>
            </td>
            <td class="admin-actions-cell">
              <button type="button" class="btn btn-outline btn-sm drive-col-expand-btn" data-count="<?= count($items) ?>" onclick="toggleDriveCollection('<?= e($gid) ?>')"><?= $expanded ? ('收起 (' . count($items) . ')') : ('展开 (' . count($items) . ')') ?></button>
            </td>
          </tr>
          <?php foreach ($items as $seqIdx => $cf): ?>
            <?php $renderFileRow($cf, 'drive-col-child' . ($expanded ? '' : ' hidden'), $gid, $seqIdx + 1); ?>
          <?php endforeach; ?>
        <?php else: ?>
          <?php $renderFileRow($u['file'], ''); ?>
        <?php endif; ?>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php View::partial('pagination', ['page' => $result['page'], 'pages' => $result['pages'], 'route' => 'admin/drive', 'query' => array_filter(['cat' => $catParam, 'type' => $typeFilter, 'q' => $q], 'strlen')]); ?>
  </div>

  <div class="tab-panel<?= $tab === 'category' ? ' active' : '' ?>" id="tab-category">
    <div class="admin-toolbar">
      <div class="admin-toolbar-filters">
        <span class="text-xs text-[#787268] font-hand"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 文件权限跟随所属分类；删除分类时其下文件会归入「未分类」。</span>
      </div>
    </div>
    <div class="batch-bar"><input type="checkbox" onchange="toggleAll(this,'#tab-category')"><span>全选</span><span class="batch-count">共 <?= count($cats) ?> 个分类</span><span class="batch-selected"></span>
      <div class="batch-actions"><button type="button" class="btn btn-danger btn-sm" onclick="batchDeleteDriveCategories()"><i class="ph ph-trash"></i> 批量删除</button></div></div>
    <div class="overflow-x-auto"><table class="admin-table">
      <thead><tr><th class="w-8"></th><th class="admin-col-main">分类名称</th><th>英文标识</th><th class="admin-col-path">存储路径</th><th class="w-16">排序</th><th class="w-20">权限</th><th class="w-24">文件数</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$cats): ?><tr><td colspan="8" class="text-center font-hand text-[#787268] py-8">还没有分类，点击右上角「新增分类」添加。</td></tr><?php endif; ?>
      <?php foreach ($cats as $c): ?>
        <tr data-json="<?= e(json_encode(['id' => (int) $c['id'], 'name' => $c['name'], 'slug' => $c['slug'], 'sort' => (int) $c['sort'], 'visibility' => $c['visibility'], 'path' => $c['path']], JSON_UNESCAPED_UNICODE)) ?>">
          <td><input type="checkbox" value="<?= (int) $c['id'] ?>"></td>
          <td class="font-serif font-bold"><?= e($c['name']) ?></td>
          <td><span class="tag tag-red"><?= e($c['slug']) ?></span></td>
          <td><span class="path-badge"><?= e(StoragePath::dir($root . '/' . $c['path'])) ?></span></td>
          <td><?= (int) $c['sort'] ?></td>
          <td class="whitespace-nowrap"><?= $perm[$c['visibility'] === 'private' ? 'private' : 'public'] ?></td>
          <td class="whitespace-nowrap"><?= (int) ($stats[(int) $c['id']]['n'] ?? 0) ?> · <?= e(Storage::human((int) ($stats[(int) $c['id']]['s'] ?? 0))) ?></td>
          <td class="admin-actions-cell"><button type="button" class="btn btn-outline btn-sm" onclick="openCategory(this)"><i class="ph ph-pencil"></i> 编辑</button><button type="button" class="btn btn-danger btn-sm" onclick="deleteCats('<?= (int) $c['id'] ?>')" title="删除"><i class="ph ph-trash"></i></button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</main>
