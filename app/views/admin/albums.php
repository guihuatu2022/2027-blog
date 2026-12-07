<?php
/**
 * 相册管理：分类 / 相册 / 照片
 * @var array  $cats
 * @var array  $stats       分类 id => [n 相册数, p 照片数]
 * @var array  $albums
 * @var int    $albumId     照片页当前相册
 * @var string $photoQ      照片搜索词
 * @var array  $photos
 * @var int    $photoTotal
 * @var string $root        相册业务根目录
 * @var string $storeName
 * @var int    $maxUpload
 * @var string $tab         category / album / photo
 * @var int    $storeId     相册存储实例 id（目录浏览器用）
 * @var array  $storages
 * @var int    $boundStorageId
 */
$catPath = [];
foreach ($cats as $c) {
    $catPath[(int) $c['id']] = (string) $c['path'];
}
View::start('after'); ?>
<!-- 新建/编辑相册 -->
<div class="modal-overlay" id="album-modal">
  <div class="modal-content max-w-[680px]">
    <div class="modal-head">
      <div><h3 id="album-modal-title">新建相册</h3><p class="modal-head-sub">文字与 EXIF 存数据库 · 照片存「<?= e($storeName) ?>」</p></div>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeModal('album-modal')"><i class="ph ph-x"></i></button>
    </div>
    <form id="album-form" onsubmit="return saveAlbum(this)" autocomplete="off">
      <input type="hidden" name="id"><input type="hidden" name="cover_photo_id" value="0">
      <div class="stat-card mb-4 p-card">
        <h4 class="font-serif font-bold text-sm text-[#2c2c2c] mb-3 flex items-center gap-2"><i class="ph ph-info text-[#8b3a3a]"></i> 基本信息</h4>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div class="form-group"><label>相册名称 <span class="text-[#a93226]">*</span></label><input type="text" class="form-input" name="title" placeholder="如：春日记忆" maxlength="100" required></div>
          <div class="form-group"><label>英文标识（选填）</label><input type="text" class="form-input" name="slug" placeholder="留空自动生成，如：spring-memory" maxlength="60" oninput="updateAlbumPath()"><p class="text-[10px] text-[#787268] font-hand mt-1">用于网址，留空自动生成</p></div>
          <div class="form-group"><label>所属分类</label>
            <select class="form-input" name="category_id" onchange="updateAlbumPath()">
              <option value="0" data-path="">未分类</option>
              <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>" data-path="<?= e($c['path']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
            </select></div>
          <div class="form-group"><label>排序</label><input type="number" class="form-input" name="sort" id="album-sort-input" value="0" title="按此数字从小到大排列" placeholder="0"><p class="text-[10px] text-[#787268] font-hand mt-1">同批相册按数字从小到大排列</p></div>
          <div class="form-group"><label>拍摄日期</label><input type="date" class="form-input" name="date"><p class="text-[10px] text-[#787268] font-hand mt-1">用于按年份/时间顺序整理相册，留空默认按当前时间</p></div>
          <div class="form-group"><label>拍摄时间（选填）</label><input type="time" class="form-input" name="time"></div>
        </div>
      </div>
      <div class="stat-card mb-4 p-card">
        <h4 class="font-serif font-bold text-sm text-[#2c2c2c] mb-3 flex items-center gap-2"><i class="ph ph-folder-open text-[#8b3a3a]"></i> 存储与权限</h4>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div class="form-group"><label>相册子目录（选填）</label><div class="flex gap-2"><input type="text" class="form-input" name="subdir" id="album-subdir" placeholder="留空则自动使用标识目录" oninput="updateAlbumPath()"><button type="button" class="btn btn-outline" onclick="openPathBrowser('album-subdir')" title="浏览目录"><i class="ph ph-folder-open"></i></button></div></div>
          <div class="form-group"><label>权限</label>
            <select class="form-input" name="visibility" onchange="toggleAlbumPassword()">
              <option value="public">🌐 公开 — 所有人可见</option>
              <option value="password">🔐 加密 — 密码访问</option>
              <option value="private">🔒 私有 — 仅自己可见</option>
            </select></div>
        </div>
        <div class="form-group mt-3 hidden" id="album-password-group"><label>加密密码</label>
          <div class="flex gap-2"><input type="text" class="form-input" name="password" id="album-password" placeholder="至少 4 位" autocomplete="off"><button type="button" class="btn btn-outline btn-sm" onclick="generatePassword()" title="随机生成"><i class="ph ph-shuffle"></i></button></div>
          <p class="text-[10px] text-[#787268] font-hand mt-1" id="album-password-hint">访客需输入此密码才能查看相册内容</p></div>
        <div class="mt-3 p-3 rounded flex items-center gap-3 info-box">
          <i class="ph ph-folder text-[#4a6b65] text-lg flex-shrink-0"></i>
          <div class="text-xs font-hand"><span class="text-[#4a6b65] font-bold">存储路径：</span><span class="path-badge" id="album-fullpath"><?= e($root) ?></span><span class="text-[#787268] ml-1">（<?= e($storeName) ?>）</span></div>
        </div>
      </div>
      <div class="stat-card mb-4 p-card">
        <h4 class="font-serif font-bold text-sm text-[#2c2c2c] mb-3 flex items-center gap-2"><i class="ph ph-image text-[#8b3a3a]"></i> 封面与描述</h4>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
          <div class="md:col-span-1 flex flex-col items-center">
            <div class="w-28 h-28 rounded overflow-hidden bg-gray-100 border border-[#dcd3b2] shadow-sm mb-2"><img src="<?= SY_A ?>images/placeholder.svg" class="w-full h-full object-cover" id="album-cover-img" alt=""></div>
            <button type="button" class="btn btn-outline btn-sm w-full" onclick="openCoverPicker()"><i class="ph ph-image mr-1"></i> 选择封面</button>
            <p class="text-[10px] text-[#787268] font-hand text-center mt-1">可从本相册照片或网盘图片中选；不设置则用第一张</p>
          </div>
          <div class="md:col-span-2">
            <div class="form-group"><label>或：封面图片网址</label><input type="text" class="form-input text-xs" name="cover_url" placeholder="https://..." onchange="if(this.value)document.getElementById('album-cover-img').src=this.value"></div>
            <div class="form-group mt-3"><label>拍摄地点</label><input type="text" class="form-input" name="location" placeholder="如：意大利 · 五渔村" maxlength="100"></div>
          </div>
        </div>
        <div class="form-group"><label>相册描述</label><textarea class="form-input" name="description" rows="3" maxlength="2000" placeholder="简单描述一下这个相册，将展示在相册详情页顶部..."></textarea></div>
      </div>
      <div class="modal-foot">
        <div class="modal-foot-left">
          <button type="button" class="btn btn-danger hidden" id="album-delete-btn" onclick="deleteEditingAlbum()"><i class="ph ph-trash"></i> 删除相册</button>
        </div>
        <button type="button" class="btn btn-outline" onclick="closeModal('album-modal')">取消</button>
        <button type="submit" class="btn btn-primary"><i class="ph ph-check"></i> 保存相册</button>
      </div>
    </form>
  </div>
</div>

<!-- 上传照片 / 从存储导入 -->
<div class="modal-overlay" id="upload-modal">
  <div class="modal-content modal-upload">
    <div class="modal-head">
      <div><h3>上传或导入照片</h3><p class="modal-head-sub">支持本地传图，或从存储直选已有照片入库（自动生成缩略图并读取 EXIF）</p></div>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeUploadModal()"><i class="ph ph-x"></i></button>
    </div>
    <div class="sub-tab-bar mb-3">
      <button type="button" class="sub-tab-btn active" data-upmode="local" onclick="switchAlbumUploadTab('local', this)"><i class="ph ph-upload-simple mr-1"></i> 本地上传</button>
      <button type="button" class="sub-tab-btn" data-upmode="storage" onclick="switchAlbumUploadTab('storage', this)"><i class="ph ph-hard-drives mr-1"></i> 从存储选择</button>
    </div>
    <div class="stat-card mb-4 p-card">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div class="form-group"><label>选择分类</label>
        <select class="form-input" id="upload-cat" onchange="filterUploadAlbums()"><option value="" data-path="">全部分类</option><option value="0" data-path="">未分类</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>" data-path="<?= e($c['path']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label>目标相册</label>
        <select class="form-input" id="upload-album" onchange="updateUploadPath()">
          <?php foreach ($albums as $a): ?><option value="<?= (int) $a['id'] ?>" data-cat="<?= (int) $a['category_id'] ?>" data-path="<?= e(StoragePath::dir($root . '/' . ($catPath[(int) $a['category_id']] ?? '') . '/' . $a['subdir'])) ?>"<?= (int) $a['id'] === $albumId ? ' selected' : '' ?>><?= e($a['title']) ?></option><?php endforeach; ?>
        </select></div>
      </div>
      <div class="mt-3 p-3 rounded flex items-center gap-3 info-box" id="album-upload-path-box">
        <i class="ph ph-folder text-[#4a6b65] text-lg flex-shrink-0"></i>
        <div class="text-xs font-hand"><span class="text-[#4a6b65] font-bold">存储路径：</span><span class="path-badge" id="upload-path-display">—</span><span class="text-[#787268] ml-1">（<?= e($storeName) ?>）</span></div>
      </div>
    </div>

    <div id="album-pane-local">
      <div class="upload-zone border-2 border-dashed border-[#dcd3b2] rounded-lg p-10 text-center cursor-pointer transition-all duration-200 hover:border-[#8b3a3a] hover:bg-[rgba(139,58,58,0.03)]" id="photo-drop" onclick="document.getElementById('photo-input').click()">
        <div class="upload-icon mb-3"><i class="ph ph-cloud-arrow-up text-4xl text-[#bfa57d]"></i></div>
        <div class="upload-text text-sm font-hand text-[#5d5d5d]">点击或拖拽照片到此区域（选好即自动上传，可多选）</div>
        <div class="text-[11px] text-[#787268] font-serif mt-1">支持 JPG / PNG / WebP / GIF · 单张最大 <?= e(Storage::human($maxUpload)) ?> · 同名自动改名</div>
        <input type="file" id="photo-input" accept="image/*" multiple class="hidden" onchange="queuePhotos(this.files); this.value=''">
      </div>
      <div id="upload-queue" class="upload-queue mt-4"></div>
      <div class="modal-foot">
        <button type="button" class="btn btn-primary hidden" id="upload-start" onclick="startPhotoUpload(true)"><i class="ph ph-arrow-clockwise"></i> 重试失败项</button>
        <button type="button" class="btn btn-outline" onclick="closeUploadModal()">关闭</button>
      </div>
    </div>

    <div id="album-pane-storage" class="hidden">
      <div class="storage-pick-bar">
        <select class="form-input storage-pick-select" id="album-browse-storage" onchange="onAlbumStorageChange()">
          <?php if (empty($storages)): ?>
            <option value="0">暂无可用存储</option>
          <?php else: ?>
            <?php foreach ($storages as $stItem): ?>
              <option value="<?= (int) $stItem['id'] ?>"<?= (int) $stItem['id'] === (int) ($boundStorageId ?? $storeId) ? ' selected' : '' ?>><?= e($stItem['name']) ?>（<?= e(Storage::TYPES[$stItem['type']] ?? $stItem['type']) ?>）</option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
        <div class="storage-pick-crumbs" id="album-browse-crumbs"></div>
        <button type="button" class="btn btn-outline btn-sm" id="album-browse-up" onclick="albumBrowseUp()"><i class="ph ph-arrow-up"></i> 返回上级</button>
      </div>

      <p class="sp-hint-line"><i class="ph ph-info"></i> 点击文件夹进入下一层；勾选照片逐张导入，点击表头可排序。</p>
      <div class="storage-pick-table-wrap">
        <table class="storage-pick-table">
          <thead>
            <tr>
              <th class="sp-col-chk"><input type="checkbox" id="album-browse-all" onchange="toggleAlbumBrowseAll(this)" title="全选未入库照片"></th>
              <th class="sp-th-sort is-sort-asc" data-sort="name" onclick="sortAlbumBrowse('name')"><span>照片名</span><i class="ph ph-caret-up sp-sort-ico"></i></th>
              <th class="sp-col-type sp-th-sort" data-sort="type" onclick="sortAlbumBrowse('type')"><span>类型</span><i class="ph ph-caret-up-down sp-sort-ico"></i></th>
              <th class="sp-col-size sp-th-sort" data-sort="size" onclick="sortAlbumBrowse('size')"><span>大小</span><i class="ph ph-caret-up-down sp-sort-ico"></i></th>
              <th class="sp-col-time sp-th-sort" data-sort="time" onclick="sortAlbumBrowse('time')"><span>修改时间</span><i class="ph ph-caret-up-down sp-sort-ico"></i></th>
              <th class="sp-col-stat">状态</th>
            </tr>
          </thead>
          <tbody id="album-browse-tbody">
            <tr><td colspan="6" class="sp-empty">切换到此页签后自动读取存储目录...</td></tr>
          </tbody>
        </table>
      </div>

      <div class="storage-pick-foot">
        <div class="album-import-opts">
          <label class="check-inline text-xs font-hand text-[#5d5d5d]">
            <input type="checkbox" id="album-import-strip-gps"> 尝试清理原图 GPS（仅在原图含定位时回写，默认不修改存储原图）
          </label>
        </div>
        <div class="storage-pick-actions">
          <span class="storage-pick-selinfo" id="album-import-progress">未选择照片</span>
          <button type="button" class="btn btn-outline" onclick="closeUploadModal()">关闭</button>
          <button type="button" class="btn btn-primary" id="album-import-btn" onclick="submitAlbumImport()"><i class="ph ph-check"></i> 确认导入选中照片</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- 新建相册后的快捷提示 -->
<div class="modal-overlay" id="after-album-modal">
  <div class="modal-content max-w-[520px]">
    <div class="modal-head">
      <h3>相册已建好</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeModal('after-album-modal')"><i class="ph ph-x"></i></button>
    </div>
    <p class="font-hand text-sm text-[#5d5d5d] mb-2" id="after-album-text">要现在向新建的相册上传照片吗？</p>
    <div class="modal-foot">
      <button type="button" class="btn btn-outline" onclick="closeModal('after-album-modal')">稍后再说</button>
      <button type="button" class="btn btn-primary" onclick="confirmAfterAlbumUpload()"><i class="ph ph-cloud-arrow-up"></i> 立刻传照片</button>
    </div>
  </div>
</div>

<!-- 编辑照片 -->
<div class="modal-overlay" id="edit-photo-modal">
  <div class="modal-content">
    <div class="modal-head"><h3>编辑照片信息</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('edit-photo-modal')"><i class="ph ph-x"></i></button></div>
    <input type="hidden" id="edit-photo-id">
    <div class="flex gap-4 mb-4">
      <div class="w-32 h-32 rounded overflow-hidden bg-gray-100 border border-[#dcd3b2] flex-shrink-0"><img src="" class="w-full h-full object-cover" id="edit-photo-thumb" alt=""></div>
      <div class="flex-1 space-y-3">
        <div class="form-group"><label>照片标题</label><input type="text" class="form-input" id="edit-photo-title" maxlength="100"></div>
        <div class="form-group"><label>照片描述</label><textarea class="form-input" id="edit-photo-desc" rows="2" maxlength="500"></textarea></div>
      </div>
    </div>
    <div class="text-xs text-[#787268] font-hand mb-3" id="edit-photo-exif"></div>
    <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('edit-photo-modal')">取消</button><button type="button" class="btn btn-primary" onclick="savePhotoEdit()"><i class="ph ph-check"></i> 保存</button></div>
  </div>
</div>

<!-- 新增 / 编辑相册分类 -->
<div class="modal-overlay" id="category-modal">
  <div class="modal-content max-w-[560px]">
    <div class="modal-head"><h3 id="cat-modal-title">新增相册分类</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('category-modal')"><i class="ph ph-x"></i></button></div>
    <form id="cat-form" onsubmit="return saveCategoryModal(this)" autocomplete="off">
      <input type="hidden" id="cat-id" name="id">
      <div class="form-group mb-4"><label>分类名称 <span class="text-[#a93226]">*</span></label><input type="text" class="form-input" id="cat-name" name="name" placeholder="如：胶片摄影" maxlength="30" required></div>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
        <div class="form-group"><label>英文标识（选填）</label><input type="text" class="form-input" id="cat-slug" name="slug" placeholder="留空自动生成，如：film" maxlength="50" oninput="updateCatPathPreview()"></div>
        <div class="form-group"><label>排序</label><input type="number" class="form-input" id="cat-order" name="sort" value="<?= count($cats) + 1 ?>"></div>
      </div>
      <div class="form-group mb-3"><label>存储路径（选填，相对相册根目录 <?= e($root) ?>）</label><div class="flex gap-2"><input type="text" class="form-input" id="cat-path" name="path" placeholder="留空自动按标识建目录" oninput="updateCatPathPreview()"><button type="button" class="btn btn-outline" onclick="openPathBrowser('cat-path')"><i class="ph ph-folder-open"></i> 浏览</button></div></div>
      <div class="p-3 rounded flex items-center gap-3 info-box"><i class="ph ph-folder text-[#4a6b65] text-lg flex-shrink-0"></i><div class="text-xs font-hand"><span class="text-[#4a6b65] font-bold">存储路径：</span><span class="path-badge" id="cat-path-preview"><?= e($root) ?></span><span class="text-[#787268] ml-1">（<?= e($storeName) ?>）</span></div></div>
      <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('category-modal')">取消</button><button type="submit" class="btn btn-primary"><i class="ph ph-check"></i> 保存</button></div>
    </form>
  </div>
</div>

<!-- 批量移动照片 -->
<div class="modal-overlay" id="move-modal">
  <div class="modal-content max-w-[520px]">
    <div class="modal-head"><h3>移动到其他相册</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('move-modal')"><i class="ph ph-x"></i></button></div>
    <p class="text-xs text-[#787268] font-hand mb-3" id="move-count-hint"></p>
    <div class="form-group mb-4"><label>目标相册</label><select class="form-input" id="move-target"><?php foreach (array_merge([['id' => 0, 'name' => '未分类']], $cats) as $c): $in = array_filter($albums, function ($a) use ($c) { return (int) $a['category_id'] === (int) $c['id']; }); if (!$in) continue; ?><optgroup label="<?= e($c['name']) ?>"><?php foreach ($in as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e(Album::formatShort($a)) ?> · <?= e($a['title']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></div>
    <p class="text-xs text-[#787268] font-hand">只修改归属，存储中的文件仍留在原目录。</p>
    <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('move-modal')">取消</button><button type="button" class="btn btn-primary" onclick="doMovePhotos()"><i class="ph ph-check"></i> 移动</button></div>
  </div>
</div>

<!-- 封面选择器 -->
<div class="modal-overlay" id="cover-modal">
  <div class="modal-content max-w-[680px]">
    <div class="modal-head"><h3>选择封面</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('cover-modal')"><i class="ph ph-x"></i></button></div>
    <div class="tab-bar mb-3">
      <button type="button" class="tab-btn active" data-src="album" onclick="loadCovers('album', this)"><i class="ph ph-images mr-1"></i> 本相册照片</button>
      <button type="button" class="tab-btn" data-src="drive" onclick="loadCovers('drive', this)"><i class="ph ph-hard-drives mr-1"></i> 网盘图片</button>
    </div>
    <div class="flex gap-2 mb-3 hidden" id="cover-search-wrap"><input type="search" class="form-input" id="cover-search" placeholder="搜索网盘图片文件名..." onkeydown="if(event.key==='Enter'){event.preventDefault();loadCovers('drive')}"><button type="button" class="btn btn-outline" onclick="loadCovers('drive')"><i class="ph ph-magnifying-glass"></i></button></div>
    <div class="cover-grid" id="cover-grid"></div>
    <p class="text-xs text-[#787268] font-hand mt-3" id="cover-hint"></p>
    <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="clearCover()">不设封面（用第一张）</button><button type="button" class="btn btn-outline" onclick="closeModal('cover-modal')">取消</button></div>
  </div>
</div>

<!-- 目录浏览器（分类存储路径） -->
<div class="modal-overlay" id="path-browser-modal">
  <div class="modal-content">
    <div class="modal-head"><h3>选择存储目录</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeModal('path-browser-modal')"><i class="ph ph-x"></i></button></div>
    <div class="browser-path-bar">
      <div class="text-sm text-[#5d5d5d] font-hand flex items-center gap-2 flex-wrap">
        <i class="ph ph-folder-open text-[#bfa57d]"></i> 当前：<span class="path-badge" id="browser-current-path">/</span>
        <button type="button" class="btn btn-outline btn-sm" onclick="browserUp()"><i class="ph ph-arrow-up"></i> 上一级</button>
      </div>
      <p class="text-xs text-[#787268] font-hand m-0">只能在 <span class="path-badge" id="browser-root-hint"><?= e($root) ?></span> 之内选择 · 点文件夹进入，进入后点「选择此目录」</p>
    </div>
    <div class="file-browser file-browser-tall" id="browser-file-list"></div>
    <div class="browser-mkdir-bar">
      <input type="text" class="form-input browser-mkdir-input" id="new-folder-name" placeholder="新文件夹名称（建议英文）" maxlength="60">
      <button type="button" class="btn btn-outline browser-mkdir-btn" onclick="createNewFolder()"><i class="ph ph-folder-plus"></i> 新建</button>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-outline" onclick="closeModal('path-browser-modal')">取消</button>
      <button type="button" class="btn btn-primary" onclick="selectCurrentPath()"><i class="ph ph-check"></i> 选择此目录</button>
    </div>
  </div>
</div>
<script>window.SY_ALBUM = <?= json_encode(['root' => $root, 'storeId' => $storeId], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;</script>
<?php View::end(); ?>
<main class="content paper-texture">
  <header class="admin-page-head">
    <div><h2>相册管理</h2><p>文字与 EXIF 存数据库 · 照片存「<?= e($storeName) ?>」 · 根目录 <?= e($root) ?></p></div>
    <div class="admin-head-actions">
      <button type="button" class="btn btn-primary<?= $tab === 'album' ? '' : ' hidden' ?>" data-tab-action="tab-album" onclick="openAlbumModal()"><i class="ph ph-plus"></i> 新建相册</button>
      <button type="button" class="btn btn-primary<?= $tab === 'photo' ? '' : ' hidden' ?>" data-tab-action="tab-photo" onclick="openUploadModal()"<?= $albums ? '' : ' disabled' ?>><i class="ph ph-plus"></i> 上传照片</button>
      <button type="button" class="btn btn-primary<?= $tab === 'category' ? '' : ' hidden' ?>" data-tab-action="tab-category" onclick="openCategoryModal()"><i class="ph ph-plus"></i> 新增分类</button>
    </div>
  </header>

  <div class="tab-bar" data-tab-url="query">
    <button type="button" class="tab-btn<?= $tab === 'album' ? ' active' : '' ?>" onclick="switchTab(this,'tab-album')"><i class="ph ph-images mr-1"></i> 相册列表 <span class="tab-count"><?= count($albums) ?></span></button>
    <button type="button" class="tab-btn<?= $tab === 'photo' ? ' active' : '' ?>" onclick="switchTab(this,'tab-photo')"><i class="ph ph-image mr-1"></i> 照片管理 <span class="tab-count"><?= (int) $photoTotal ?></span></button>
    <button type="button" class="tab-btn<?= $tab === 'category' ? ' active' : '' ?>" onclick="switchTab(this,'tab-category')"><i class="ph ph-folders mr-1"></i> 相册分类 <span class="tab-count"><?= count($cats) ?></span></button>
  </div>

  <!-- Tab 1: 相册列表 -->
  <?php $albumPer = 12; $albumPages = max(1, (int) ceil(count($albums) / $albumPer)); ?>
  <div class="tab-panel<?= $tab === 'album' ? ' active' : '' ?>" id="tab-album">
    <div class="admin-toolbar">
      <div class="admin-toolbar-filters">
        <select class="form-input admin-filter-select sy-select-md" id="af-cat" onchange="renderAlbumCards(1)">
          <option value="">全部分类</option>
          <option value="0">未分类</option>
          <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <select class="form-input admin-filter-select sy-select-sm" id="af-vis" onchange="renderAlbumCards(1)">
          <option value="">全部权限</option>
          <option value="public">公开</option>
          <option value="password">加密</option>
          <option value="private">私有</option>
        </select>
      </div>
      <div class="admin-toolbar-actions">
        <div class="admin-search-box">
          <i class="ph ph-magnifying-glass"></i>
          <input type="search" id="af-q" placeholder="搜索相册..." class="form-input admin-search-input" oninput="renderAlbumCards(1)">
        </div>
        <button type="button" class="btn admin-reset-btn hidden" id="af-reset-top" onclick="resetAlbumFilters()"><i class="ph ph-arrow-counter-clockwise"></i> 重置</button>
      </div>
    </div>
    <div class="batch-bar" id="album-batch-bar">
      <input type="checkbox" class="batch-only" id="album-batch-all" onchange="toggleAlbumChecks(this)"><span class="batch-only">全选</span>
      <span class="batch-count" id="album-count-text">共 <?= count($albums) ?> 个相册</span>
      <span class="batch-selected batch-only"></span>
      <button type="button" class="btn btn-outline btn-sm ml-auto batch-enter-btn" onclick="toggleAlbumBatchMode(true)"><i class="ph ph-check-square"></i> 批量操作</button>
      <div class="album-batch-actions batch-only">
        <button type="button" class="btn btn-danger btn-sm" onclick="batchDeleteAlbums()"><i class="ph ph-trash"></i> 批量删除</button>
        <button type="button" class="btn btn-outline btn-sm" onclick="toggleAlbumBatchMode(false)">完成</button>
      </div>
    </div>
    <div class="album-card-grid" id="album-card-grid">
      <div class="empty-state col-full hidden" id="af-empty"><div class="empty-icon"><i class="ph ph-images text-5xl text-[#dcd3b2]"></i></div><div class="empty-text"><?= $albums ? '暂无匹配相册' : '还没有相册' ?></div><div class="empty-hint"><?= $albums ? '尝试调整筛选条件或新建相册' : '点击右上角「新建相册」开始' ?></div><button type="button" class="btn btn-outline btn-sm mt-3 hidden" id="af-reset-btn" onclick="resetAlbumFilters()">重置筛选</button></div>
      <?php $visLabels = ['public' => '公开', 'password' => '加密', 'private' => '私有']; ?>
      <?php foreach ($albums as $a): ?>
        <?php $di = Album::dateInfo($a); $json = ['id' => (int) $a['id'], 'title' => $a['title'], 'slug' => $a['slug'], 'category_id' => (int) $a['category_id'], 'subdir' => $a['subdir'], 'date' => $di['date_input'], 'time' => $di['time_input'], 'visibility' => $a['visibility'], 'location' => $a['location'], 'description' => $a['description'], 'cover_url' => $a['cover_url'], 'cover_photo_id' => (int) $a['cover_photo_id'], 'sort' => (int) $a['sort'], 'cover' => Album::cover($a, 'thumb', false)]; ?>
        <div class="album-card-item" data-vis="<?= e($a['visibility']) ?>" data-cat="<?= (int) $a['category_id'] ?>" data-search="<?= e(mb_strtolower($a['title'] . ' ' . $a['description'] . ' ' . $a['location'] . ' ' . ($a['category_name'] ?? ''))) ?>" data-json="<?= e(json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
          <div class="album-card-cover<?= $a['visibility'] === 'private' ? ' private-cover' : '' ?>">
            <input type="checkbox" class="cover-checkbox" value="<?= (int) $a['id'] ?>" onclick="event.stopPropagation()">
            <img src="<?= e(Album::cover($a, 'thumb', false)) ?>" alt="<?= e($a['title']) ?>" loading="lazy">
          </div>
          <div class="album-card-body">
            <div>
              <h4 class="album-card-name"><?= e($a['title']) ?></h4>
              <p class="album-card-desc"><?= e($a['description'] ?: '暂无描述') ?></p>
              <div class="album-card-meta">
                <span><?= e($a['category_name'] ?: '未分类') ?></span>
                <span class="meta-dot">·</span>
                <span><?= e($visLabels[$a['visibility']] ?? '公开') ?></span>
                <span class="meta-dot">·</span>
                <span><?= (int) $a['photo_count'] ?> 张</span>
              </div>
            </div>
            <div class="album-card-actions">
              <a class="btn btn-primary btn-sm" href="<?= url('admin/albums', [], 'tab=photo&album=' . (int) $a['id']) ?>"><i class="ph ph-images"></i> 照片管理</a>
              <button type="button" class="btn btn-outline btn-sm" onclick="editAlbum(this)"><i class="ph ph-pencil-simple"></i> 编辑</button>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="pagination" id="album-pagination"></div>
  </div>

  <!-- Tab 2: 照片管理 -->
  <?php
  $photos = $photoPage['rows'];
  $photoCat = (int) ($photoCat ?? 0);
  $photoQ = (string) ($photoQ ?? '');
  $hasPhotoFilter = $photoCat > 0 || $albumId > 0 || $photoQ !== '';
  $canSort = $albumId > 0 && $photoQ === '';
  $base = url('admin/albums', [], 'tab=photo');
  $catAlbums = $photoCat > 0
      ? array_values(array_filter($albums, function ($a) use ($photoCat) { return (int) $a['category_id'] === $photoCat; }))
      : $albums;
  ?>
  <div class="tab-panel<?= $tab === 'photo' ? ' active' : '' ?>" id="tab-photo">
    <form class="admin-toolbar" method="get" action="<?= e(Url::formAction('admin/albums')) ?>"><?= Url::formFields('admin/albums') ?>
      <input type="hidden" name="tab" value="photo">
      <div class="admin-toolbar-filters">
        <select class="form-input admin-filter-select sy-select-md" id="photo-filter-cat" name="cat" onchange="onPhotoCatChange(this)">
          <option value="0">全部分类</option>
          <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === $photoCat ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <select class="form-input admin-filter-select sy-select-lg" id="photo-filter-album" name="album" onchange="this.form.submit()">
          <option value="0">全部相册</option>
          <?php foreach ($catAlbums as $a): ?><option value="<?= (int) $a['id'] ?>"<?= (int) $a['id'] === $albumId ? ' selected' : '' ?>><?= e($a['title']) ?>（<?= (int) $a['photo_count'] ?>）</option><?php endforeach; ?>
        </select>
      </div>
      <div class="admin-toolbar-actions">
        <div class="admin-search-box">
          <i class="ph ph-magnifying-glass"></i>
          <input type="search" name="pq" value="<?= e($photoQ) ?>" placeholder="搜索照片..." class="form-input admin-search-input" maxlength="50" onsearch="if(!this.value && this.defaultValue) this.form.submit()">
        </div>
        <?php if ($hasPhotoFilter): ?><a href="<?= e($base) ?>" class="btn admin-reset-btn"><i class="ph ph-arrow-counter-clockwise"></i> 重置</a><?php endif; ?>
      </div>
    </form>
    <div class="batch-bar">
      <input type="checkbox" onchange="toggleAll(this,'#photo-grid')"><span>全选</span>
      <span class="batch-count">共 <?= (int) $photoPage['total'] ?> 张照片<?= $canSort ? ' · 拖动可调整顺序' : '' ?></span>
      <span class="batch-selected"></span>
      <div class="batch-actions">
        <button type="button" class="btn btn-outline btn-sm" onclick="batchMovePhotos()">批量移动</button>
        <button type="button" class="btn btn-danger btn-sm" onclick="batchDeletePhotos()"><i class="ph ph-trash"></i> 批量删除</button>
      </div>
    </div>
    <?php if (!$photos): ?><div class="empty-state flex"><div class="empty-icon"><i class="ph ph-image text-5xl text-[#dcd3b2]"></i></div><div class="empty-text">暂无照片</div><div class="empty-hint"><?= $hasPhotoFilter ? '当前筛选下没有照片' : '点击右上角「上传照片」开始添加' ?></div><?php if ($hasPhotoFilter): ?><a href="<?= e($base) ?>" class="btn btn-outline btn-sm mt-3">重置筛选</a><?php endif; ?></div><?php endif; ?>
    <div class="photo-grid mt-4" id="photo-grid"<?= $canSort ? ' data-sortable="1"' : '' ?>>
      <?php foreach ($photos as $ph): ?>
        <?php $isCover = (int) $ph['cover_photo_id'] === (int) $ph['id']; $isHidden = !empty($ph['is_hidden']); ?>
        <?php $pj = ['id' => (int) $ph['id'], 'title' => $ph['title'], 'description' => $ph['description'], 'is_hidden' => $isHidden ? 1 : 0, 'exif' => json_decode((string) $ph['exif'], true) ?: [], 'thumb' => url('media.photo', ['id' => $ph['id']], 'size=thumb'), 'size' => Storage::human((int) $ph['size']), 'w' => (int) $ph['width'], 'h' => (int) $ph['height']]; ?>
        <div class="photo-item admin-photo<?= $isHidden ? ' is-photo-hidden' : '' ?>"<?= $canSort ? ' draggable="true"' : '' ?> data-id="<?= (int) $ph['id'] ?>" data-hidden="<?= $isHidden ? '1' : '0' ?>" data-json="<?= e(json_encode($pj, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES)) ?>">
          <div class="photo-thumb-wrap">
            <input type="checkbox" class="photo-checkbox" value="<?= (int) $ph['id'] ?>" onclick="event.stopPropagation()">
            <span class="photo-hidden-badge<?= $isHidden ? '' : ' hidden' ?>"><i class="ph ph-eye-slash"></i> 已隐藏</span>
            <button type="button" class="photo-cover-btn<?= $isCover ? ' is-cover' : '' ?>" title="设为所在相册的封面" onclick="event.stopPropagation(); setCover(<?= (int) $ph['id'] ?>)"><i class="<?= $isCover ? 'ph-fill' : 'ph' ?> ph-star"></i></button>
            <img src="<?= e($pj['thumb']) ?>" alt="" loading="lazy" onclick="openEditPhotoModal(this.closest('.admin-photo'))" title="点击编辑标题和描述">
            <div class="photo-quick-bar">
              <button type="button" class="photo-quick-btn photo-vis-btn<?= $isHidden ? ' is-hidden' : '' ?>" title="<?= $isHidden ? '当前已隐藏，点击恢复前台显示' : '点击在前台隐藏此照片' ?>" aria-label="<?= $isHidden ? '恢复前台显示' : '在前台隐藏' ?>" onclick="event.stopPropagation(); togglePhotoHidden(<?= (int) $ph['id'] ?>, this)"><i class="ph <?= $isHidden ? 'ph-eye-slash' : 'ph-eye' ?>"></i></button>
              <button type="button" class="photo-quick-btn" title="编辑文字" onclick="event.stopPropagation(); openEditPhotoModal(this.closest('.admin-photo'))"><i class="ph ph-pencil-simple"></i></button>
              <button type="button" class="photo-quick-btn is-danger" title="删除照片" onclick="event.stopPropagation(); deleteSinglePhoto(<?= (int) $ph['id'] ?>, <?= e(json_encode($ph['title'] ?: ('#' . $ph['id']), JSON_UNESCAPED_UNICODE)) ?>)"><i class="ph ph-trash"></i></button>
            </div>
          </div>
          <div class="photo-caption" onclick="openEditPhotoModal(this.closest('.admin-photo'))"><p class="photo-caption-title"><?= e($ph['title'] ?: '未命名') ?></p><p class="photo-caption-desc"><?= $albumId ? e($ph['description'] ?: '暂无描述') : e($ph['album_title']) ?></p></div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php View::partial('pagination', ['page' => $photoPage['page'], 'pages' => $photoPage['pages'], 'route' => 'admin/albums', 'query' => array_filter(['tab' => 'photo', 'cat' => $photoCat ?: null, 'album' => $albumId ?: null, 'pq' => $photoQ !== '' ? $photoQ : null])]); ?>
  </div>

  <!-- Tab 3: 相册分类 -->
  <div class="tab-panel<?= $tab === 'category' ? ' active' : '' ?>" id="tab-category">
    <div class="admin-toolbar">
      <div class="admin-toolbar-filters">
        <span class="text-xs text-[#787268] font-hand"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 删除分类时，其下相册会归入「未分类」，存储中的照片不受影响。</span>
      </div>
    </div>
    <div class="batch-bar"><input type="checkbox" onchange="toggleAll(this,'#tab-category')"><span>全选</span><span class="batch-count">共 <?= count($cats) ?> 个分类</span><span class="batch-selected"></span><div class="batch-actions"><button type="button" class="btn btn-danger btn-sm" onclick="batchDeleteAlbumCategories()"><i class="ph ph-trash"></i> 批量删除</button></div></div>
    <div class="overflow-x-auto"><table class="admin-table">
      <thead><tr><th class="w-8"></th><th class="admin-col-main">分类名称</th><th>英文标识</th><th class="admin-col-path">存储路径</th><th class="w-16">排序</th><th class="w-20">相册数</th><th class="w-20">照片数</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$cats): ?><tr><td colspan="8" class="text-center font-hand text-[#787268] py-8">还没有分类，点击右上角「新增分类」添加。</td></tr><?php endif; ?>
      <?php foreach ($cats as $c): ?>
        <tr data-id="<?= (int) $c['id'] ?>" data-name="<?= e($c['name']) ?>" data-slug="<?= e($c['slug']) ?>" data-sort="<?= (int) $c['sort'] ?>" data-path="<?= e($c['path']) ?>">
          <td><input type="checkbox" value="<?= (int) $c['id'] ?>"></td>
          <td><span class="font-serif font-bold text-[#2c2c2c]"><?= e($c['name']) ?></span></td>
          <td><span class="tag tag-red"><?= e($c['slug']) ?></span></td>
          <td><span class="path-badge"><?= e(StoragePath::dir($root . '/' . $c['path'])) ?></span></td>
          <td><?= (int) $c['sort'] ?></td>
          <td><?= (int) ($stats[(int) $c['id']]['n'] ?? 0) ?></td>
          <td><?= (int) ($stats[(int) $c['id']]['p'] ?? 0) ?></td>
          <td class="admin-actions-cell"><button type="button" class="btn btn-outline btn-sm" onclick="openCategoryModal(<?= (int) $c['id'] ?>)"><i class="ph ph-pencil"></i> 编辑</button><button type="button" class="btn btn-danger btn-sm" onclick="deleteCats('<?= (int) $c['id'] ?>')" title="删除"><i class="ph ph-trash"></i></button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</main>
