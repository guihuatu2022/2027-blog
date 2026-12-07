<h2 class="ins-title">第三步 · 站点与管理员</h2>
<form method="post" action="install.php?step=3" autocomplete="off">
  <?= csrf_field() ?>
  <div class="ins-grid">
    <div class="form-group"><label>博客标题</label><input class="form-input" name="blog_title" value="<?= e($site['blog_title'] ?? '三十而立') ?>" required maxlength="50"></div>
    <div class="form-group"><label>网站时区</label>
      <select class="form-input" name="timezone">
        <?php foreach (['Asia/Shanghai' => '北京时间 (UTC+8)', 'Asia/Hong_Kong' => '香港 (UTC+8)', 'Asia/Taipei' => '台北 (UTC+8)', 'Asia/Tokyo' => '东京 (UTC+9)', 'Asia/Singapore' => '新加坡 (UTC+8)', 'Europe/London' => '伦敦', 'America/New_York' => '纽约', 'America/Los_Angeles' => '洛杉矶', 'UTC' => 'UTC'] as $v => $n): ?>
          <option value="<?= e($v) ?>" <?= ($site['timezone'] ?? 'Asia/Shanghai') === $v ? 'selected' : '' ?>><?= e($n) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="form-group"><label>管理员用户名</label><input class="form-input" name="username" value="<?= e($site['username'] ?? 'admin') ?>" required></div>
    <div class="form-group"><label>印泥密码（登录密码）</label><input class="form-input" type="password" name="password" required minlength="8" autocomplete="new-password">
      <p class="ins-hint">至少 8 位，点击侧栏「主」字印章即可登录。</p></div>
    <div class="form-group"><label>再输入一次</label><input class="form-input" type="password" name="password2" required minlength="8" autocomplete="new-password"></div>
  </div>
  <div class="ins-actions">
    <a class="btn btn-outline" href="install.php?step=2"><i class="ph ph-arrow-left"></i> 上一步</a>
    <button class="btn btn-primary" type="submit"><i class="ph ph-seal-check"></i> 开始安装</button>
  </div>
</form>
