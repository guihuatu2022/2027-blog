<!-- 灯箱预览（相册详情与日志插图共用；支持手势滑动、滚轮/双击放大与原图查看） -->
<div id="lightbox" class="lightbox hidden fixed inset-0 z-[2000] flex items-center justify-center" style="background:rgba(12,10,9,0.92)">
  <div class="lightbox-stage">
    <div class="lightbox-stage-view">
      <div class="lightbox-img-area">
        <img src="" alt="">
      </div>
      <button type="button" class="lightbox-nav lightbox-nav-prev" onclick="lightboxPrev()" aria-label="上一张"><i class="ph ph-caret-left"></i></button>
      <button type="button" class="lightbox-nav lightbox-nav-next" onclick="lightboxNext()" aria-label="下一张"><i class="ph ph-caret-right"></i></button>
      <span class="lightbox-hint"><span class="hint-mobile">左右滑动切换 &nbsp;|&nbsp; 双击可放大</span></span>
    </div>
    <aside class="lightbox-info">
      <div class="lightbox-top-bar">
        <div class="lightbox-top-meta">
          <span class="lightbox-counter">1 / 1</span>
          <span class="lightbox-source"></span>
        </div>
        <div class="lightbox-head-actions">
          <button type="button" class="lightbox-tool-btn" id="lightbox-zoom" title="放大 / 还原"><i class="ph ph-magnifying-glass-plus"></i></button>
          <a class="lightbox-tool-btn" id="lightbox-dl" href="#" target="_blank" download title="下载 / 查看原图"><i class="ph ph-download-simple"></i></a>
          <button type="button" class="lightbox-close" onclick="closeLightbox()" aria-label="关闭"><i class="ph ph-x"></i></button>
        </div>
      </div>

      <div class="lightbox-body-wrap">
        <div class="lightbox-body">
          <h3 class="lightbox-title"></h3>
          <div class="lightbox-submeta"></div>
          <div class="lightbox-desc"></div>
        </div>
      </div>

      <div class="lightbox-bottom">
        <div class="lightbox-exif"></div>
        <div class="lightbox-thumbs" aria-label="同组图片"></div>
        <div class="lightbox-kb-hint">← → 切图 · 双击/滚轮缩放 · ESC 关闭</div>
      </div>
    </aside>
  </div>
</div>
