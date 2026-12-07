<h2 class="ins-title">第一步 · 检查运行环境</h2>
<table class="ins-table">
  <thead><tr><th>项目</th><th>要求</th><th>当前</th><th>结果</th></tr></thead>
  <tbody>
  <?php foreach ($checks as $c): ?>
    <tr>
      <td><?= e($c[0]) ?></td><td class="font-hand"><?= e($c[1]) ?></td><td class="font-hand"><?= e($c[2]) ?></td>
      <td><?php if ($c[3]): ?><span class="ins-ok"><i class="ph ph-check-circle"></i> 通过</span>
          <?php elseif ($c[4]): ?><span class="ins-bad"><i class="ph ph-x-circle"></i> 不通过</span>
          <?php else: ?><span class="ins-warn"><i class="ph ph-warning"></i> 建议安装</span><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="ins-hint">「建议安装」的项目不影响安装，但对应功能（如远程存储、缩略图）将不可用。宝塔面板可在「PHP 设置 → 安装扩展」中一键开启。</p>
<div class="ins-actions">
  <span></span>
  <?php if (Installer::checksPassed()): ?>
    <a class="btn btn-primary" href="install.php?step=2">下一步 <i class="ph ph-arrow-right"></i></a>
  <?php else: ?>
    <a class="btn btn-outline" href="install.php?step=1"><i class="ph ph-arrows-clockwise"></i> 修复后重新检查</a>
  <?php endif; ?>
</div>
