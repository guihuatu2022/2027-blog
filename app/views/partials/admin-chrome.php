<?php /** 后台：手机顶栏 + 书脊侧栏 @var string $active @var int $unread 未读留言数（由 AdminController::layoutData 提供） */ $unread = (int) ($unread ?? 0); ?>
<header class="mobile-header-fix md:hidden flex items-center justify-between p-4 tex-spine text-[#dcd3b2] shadow-md relative z-30 shrink-0">
  <button onclick="toggleMobileMenu()" class="mobile-menu-btn focus:outline-none" aria-label="菜单"><i class="ph ph-list text-2xl"></i></button>
  <h1 class="mobile-header-title font-calli text-2xl tracking-widest absolute left-1/2 -translate-x-1/2 mt-1">后台管理</h1>
  <a href="<?= url('home') ?>" class="seal-btn seal-btn-return mobile-seal-btn w-8 h-8 flex items-center justify-center text-xs font-bold no-underline" title="返回前台">返</a>
</header>
<div id="mobile-backdrop" onclick="toggleMobileMenu()" class="fixed inset-0 bg-black/60 z-40 hidden opacity-0 transition-opacity duration-300 md:hidden"></div>
<aside id="sidebar" class="fixed md:static inset-y-0 left-0 z-50 w-[240px] shrink-0 tex-spine spine-ink flex flex-col transform -translate-x-full md:translate-x-0 transition-transform duration-300 shadow-2xl md:shadow-none">
  <button class="spine-close-btn md:hidden absolute top-5 right-5" onclick="toggleMobileMenu()" aria-label="关闭"><i class="ph ph-x text-2xl"></i></button>
  <div class="spine-head px-6 py-8 flex flex-col items-center justify-center shrink-0">
    <div class="flex items-center justify-between w-full mb-3">
      <h1 class="font-calli text-3xl text-[#e8e8e8] opacity-90 drop-shadow-md tracking-widest">后台管理</h1>
      <a href="<?= url('home') ?>" class="seal-btn seal-btn-return hidden md:flex no-underline" title="返回前台">返</a>
    </div>
    <div class="w-full text-center mb-1"><p class="text-xs text-[#a8a8a8] tracking-[0.4em] font-hand opacity-90">内容管理 · 系统配置</p></div>
    <p class="spine-en mt-3 text-[10px] tracking-[0.3em] uppercase font-serif w-full text-center pt-2">Admin Panel</p>
  </div>
  <nav class="flex-1 py-6 px-5 overflow-y-auto">
    <ul class="space-y-2">
      <li><a href="<?= url('admin/dashboard') ?>" class="nav-link<?= $active === 'admin/dashboard' ? ' active' : '' ?>"><i class="ph ph-gauge"></i><span class="menu-item-text">管理仪表盘</span></a></li>
      <li><a href="<?= url('admin/posts') ?>" class="nav-link<?= $active === 'admin/posts' ? ' active' : '' ?>"><i class="ph ph-pen-nib"></i><span class="menu-item-text">文章管理</span></a></li>
      <li><a href="<?= url('admin/albums') ?>" class="nav-link<?= $active === 'admin/albums' ? ' active' : '' ?>"><i class="ph ph-image"></i><span class="menu-item-text">相册管理</span></a></li>
      <li><a href="<?= url('admin/drive') ?>" class="nav-link<?= $active === 'admin/drive' ? ' active' : '' ?>"><i class="ph ph-hard-drives"></i><span class="menu-item-text">网盘管理</span></a></li>
      <li><a href="<?= url('admin/nav') ?>" class="nav-link<?= $active === 'admin/nav' ? ' active' : '' ?>"><i class="ph ph-compass"></i><span class="menu-item-text">导航管理</span></a></li>
      <li><a href="<?= url('admin/comments') ?>" class="nav-link<?= $active === 'admin/comments' ? ' active' : '' ?>"><i class="ph ph-envelope-simple"></i><span class="menu-item-text">留言管理</span><?php if ($unread): ?><span class="nav-badge"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?></a></li>
      <li><a href="<?= url('admin/settings') ?>" class="nav-link<?= $active === 'admin/settings' ? ' active' : '' ?>"><i class="ph ph-gear"></i><span class="menu-item-text">系统设置</span></a></li>
      <li class="nav-divider"></li>
      <li><a href="javascript:void(0)" onclick="logoutAdmin()" class="nav-link admin-nav-link"><i class="ph ph-sign-out"></i><span class="menu-item-text">收起私印</span></a></li>
    </ul>
  </nav>
  <div class="spine-foot sidebar-foot p-5 text-[10px] text-center shrink-0">
    <p><?= e(setting('copyright')) ?></p>
    <p class="mt-1 font-serif opacity-70"><?= e(setting('footer_text')) ?></p>
  </div>
</aside>
