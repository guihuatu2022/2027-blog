<?php /** 前台：手机顶栏 + 书脊侧栏 @var string $active */ ?>
<header class="mobile-header-fix md:hidden flex items-center justify-between p-4 tex-spine text-[#dcd3b2] shadow-md relative z-30 shrink-0">
  <button onclick="toggleMobileMenu()" class="mobile-menu-btn focus:outline-none" aria-label="菜单"><i class="ph ph-list text-2xl"></i></button>
  <h1 class="mobile-header-title font-calli text-2xl tracking-widest absolute left-1/2 -translate-x-1/2 mt-1"><?= e(setting('blog_title')) ?></h1>
  <button onclick="showPasswordModal(this)" class="seal-btn mobile-seal-btn w-8 h-8 border border-theme-red text-theme-red bg-theme-red/10 flex items-center justify-center text-xs font-bold focus:outline-none transition-colors">主</button>
</header>
<div id="mobile-backdrop" onclick="toggleMobileMenu()" class="fixed inset-0 bg-black/60 z-40 hidden opacity-0 transition-opacity duration-300 md:hidden"></div>
<aside id="sidebar" class="fixed md:static inset-y-0 left-0 z-50 w-[240px] shrink-0 tex-spine spine-ink flex flex-col transform -translate-x-full md:translate-x-0 transition-transform duration-300 shadow-2xl md:shadow-none">
  <button class="spine-close-btn md:hidden absolute top-5 right-5" onclick="toggleMobileMenu()" aria-label="关闭"><i class="ph ph-x text-2xl"></i></button>
  <div class="spine-head px-6 py-8 flex flex-col items-center justify-center shrink-0">
    <div class="flex items-center justify-between w-full mb-3">
      <h1 class="font-calli text-3xl text-[#e8e8e8] opacity-90 drop-shadow-md tracking-widest"><?= e(setting('blog_title')) ?></h1>
      <button onclick="showPasswordModal(this)" title="主人印信" class="seal-btn hidden md:flex w-8 h-8 border-2 border-theme-red text-theme-red bg-theme-red/10 items-center justify-center text-xs font-bold rounded-sm shadow-sm transition-colors cursor-pointer select-none">主</button>
    </div>
    <div class="w-full text-center mb-1"><p class="text-xs text-[#a8a8a8] tracking-[0.4em] font-hand opacity-90"><?= e(setting('subtitle')) ?></p></div>
    <p class="spine-en mt-3 text-[10px] tracking-[0.3em] uppercase font-serif w-full text-center pt-2">The Chronicle</p>
  </div>
  <nav class="flex-1 py-6 px-5 overflow-y-auto">
    <ul class="space-y-2">
      <li><a href="<?= url('home') ?>" class="nav-link<?= $active === 'home' ? ' active' : '' ?>"><i class="ph ph-house"></i><span class="menu-item-text"><?= e(module_name('home')) ?></span></a></li>
      <li><a href="<?= url('posts') ?>" class="nav-link<?= $active === 'posts' ? ' active' : '' ?>"><i class="ph ph-pen-nib"></i><span class="menu-item-text"><?= e(module_name('posts')) ?></span></a></li>
      <li><a href="<?= url('albums') ?>" class="nav-link<?= $active === 'albums' ? ' active' : '' ?>"><i class="ph ph-image"></i><span class="menu-item-text"><?= e(module_name('albums')) ?></span></a></li>
      <li><a href="<?= url('drive') ?>" class="nav-link<?= $active === 'drive' ? ' active' : '' ?>"><i class="ph ph-hard-drives"></i><span class="menu-item-text"><?= e(module_name('drive')) ?></span></a></li>
      <li><a href="<?= url('nav') ?>" class="nav-link<?= $active === 'nav' ? ' active' : '' ?>"><i class="ph ph-compass"></i><span class="menu-item-text"><?= e(module_name('nav')) ?></span></a></li>
      <li><a href="<?= url('archive') ?>" class="nav-link<?= $active === 'archive' ? ' active' : '' ?>"><i class="ph ph-archive"></i><span class="menu-item-text"><?= e(module_name('archive')) ?></span></a></li>
      <li><a href="<?= url('guestbook') ?>" class="nav-link<?= $active === 'guestbook' ? ' active' : '' ?>"><i class="ph ph-envelope-simple"></i><span class="menu-item-text"><?= e(module_name('guestbook')) ?></span></a></li>
      <li class="admin-menu-item nav-divider"></li>
      <li class="admin-menu-item"><a href="<?= url('todo') ?>" class="nav-link admin-nav-link<?= $active === 'todo' ? ' active' : '' ?>"><i class="ph ph-check-square-offset"></i><span class="menu-item-text"><?= e(module_name('todo')) ?></span></a></li>
      <li class="admin-menu-item"><a href="<?= url('admin/dashboard') ?>" class="nav-link admin-nav-link<?= $active === 'admin/dashboard' ? ' active' : '' ?>"><i class="ph ph-gear"></i><span class="menu-item-text">后台管理</span></a></li>
    </ul>
  </nav>
  <div class="spine-foot sidebar-foot p-5 text-[10px] text-center shrink-0">
    <p><?= e(setting('copyright')) ?></p>
    <p class="mt-1 font-serif opacity-70"><?= e(setting('footer_text')) ?></p>
  </div>
</aside>
