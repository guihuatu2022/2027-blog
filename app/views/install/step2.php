<?php $drv = $db['driver'] ?? (SqliteDialect::available() ? 'sqlite' : 'mysql'); ?>
<h2 class="ins-title">第二步 · 配置数据库</h2>
<form method="post" action="install.php?step=2" autocomplete="off">
  <?= csrf_field() ?>
  <div class="ins-choice">
    <label><input type="radio" name="driver" value="sqlite" data-driver <?= $drv === 'sqlite' ? 'checked' : '' ?> <?= SqliteDialect::available() ? '' : 'disabled' ?>>
      <strong>SQLite</strong><span>推荐个人博客使用。无需单独安装数据库，数据就是一个文件，备份最方便。<?= SqliteDialect::available() ? '' : '（当前 PHP 未安装 pdo_sqlite）' ?></span></label>
    <label><input type="radio" name="driver" value="mysql" data-driver <?= $drv === 'mysql' ? 'checked' : '' ?> <?= MysqlDialect::available() ? '' : 'disabled' ?>>
      <strong>MySQL / MariaDB</strong><span>适合已有数据库的主机或访问量较大的站点。<?= MysqlDialect::available() ? '' : '（当前 PHP 未安装 pdo_mysql）' ?></span></label>
  </div>

  <div class="ins-grid" data-for="sqlite">
    <div class="form-group full"><label>数据库文件</label>
      <input class="form-input" name="file" value="<?= e($db['file'] ?? 'data/blog.db') ?>">
      <p class="ins-hint">相对网站根目录。默认放在 data/ 下，安装程序会自动禁止通过网址访问该目录。</p></div>
  </div>

  <div class="ins-grid" data-for="mysql">
    <div class="form-group"><label>数据库地址</label><input class="form-input" name="host" value="<?= e($db['host'] ?? '127.0.0.1') ?>"></div>
    <div class="form-group"><label>端口</label><input class="form-input" name="port" value="<?= e($db['port'] ?? '3306') ?>"></div>
    <div class="form-group"><label>数据库名</label><input class="form-input" name="name" value="<?= e($db['name'] ?? '') ?>" placeholder="如：suiyue"></div>
    <div class="form-group"><label>用户名</label><input class="form-input" name="user" value="<?= e($db['user'] ?? '') ?>"></div>
    <div class="form-group full"><label>密码</label><input class="form-input" type="password" name="pass" autocomplete="new-password">
      <p class="ins-hint">数据库不存在时会尝试自动创建；虚拟主机通常需要先在主机面板里建好数据库。</p></div>
  </div>

  <div class="ins-grid" style="margin-top:1rem">
    <div class="form-group"><label>表前缀</label><input class="form-input" name="prefix" value="<?= e($db['prefix'] ?? 'sy_') ?>">
      <p class="ins-hint">同一数据库装多个程序时用来区分。</p></div>
    <div class="form-group" style="align-self:center"><label class="ins-check"><input type="checkbox" name="overwrite" value="1"> 清空已有的同前缀数据表（谨慎）</label></div>
  </div>

  <div class="ins-actions">
    <a class="btn btn-outline" href="install.php?step=1"><i class="ph ph-arrow-left"></i> 上一步</a>
    <button class="btn btn-primary" type="submit">测试连接并继续 <i class="ph ph-arrow-right"></i></button>
  </div>
</form>
