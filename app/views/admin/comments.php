<?php
/**
 * 留言管理（留言板 + 评论）
 * @var string $tab          message / comment
 * @var string $f            筛选
 * @var string $q            搜索关键词
 * @var array  $statusCounts 状态数量
 * @var array  $result
 * @var int    $msgCount
 * @var int    $cmtCount
 * @var int    $unread
 * @var int    $review       待审核数
 * @var array  $s            设置
 */
$isMsg = $tab === 'message';
$q = (string) ($q ?? '');
$statusCounts = (array) ($statusCounts ?? []);
$statusOptions = [
    'all'      => '全部状态',
    'unread'   => '未读（' . (int) ($statusCounts['unread'] ?? 0) . '）',
    'review'   => '待审（' . (int) ($statusCounts['review'] ?? 0) . '）',
    'approved' => '已通过（' . (int) ($statusCounts['approved'] ?? 0) . '）',
    'spam'     => '垃圾（' . (int) ($statusCounts['spam'] ?? 0) . '）',
];
$hasFilter = $f !== 'all' || $q !== '';
$hostLines = array_values(array_filter(array_map('trim', explode("\n", (string) $s['host_message'])), 'strlen'));
View::start('after'); ?>
<!-- 博主寄语编辑弹窗 -->
<div class="modal-overlay" id="host-message-modal">
  <div class="modal-content max-w-[520px]">
    <div class="modal-head">
      <h3>编辑博主寄语</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeHostMessageModal()"><i class="ph ph-x"></i></button>
    </div>
    <div class="form-group mb-4"><label>寄语内容</label>
      <textarea class="form-input" id="host-message-text" rows="5" maxlength="1000" placeholder="每行一段，留空则不显示寄语"><?= e($s['host_message']) ?></textarea></div>
    <div class="form-group mb-4"><label>签名</label><input type="text" class="form-input" id="host-signature" value="<?= e($s['host_signature']) ?>" maxlength="30" placeholder="签名"></div>
    <div class="modal-foot">
      <button type="button" class="btn btn-outline" onclick="closeHostMessageModal()">取消</button>
      <button type="button" class="btn btn-primary" onclick="saveHostMessage()"><i class="ph ph-check"></i> 保存</button>
    </div>
  </div>
</div>
<!-- 评论设置（原在「系统设置」，现移到留言管理） -->
<div class="modal-overlay" id="comment-settings-modal">
  <div class="modal-content modal-wide">
    <div class="modal-head">
      <h3>评论设置</h3>
      <button type="button" class="btn btn-outline btn-sm" onclick="closeModal('comment-settings-modal')"><i class="ph ph-x"></i></button>
    </div>
    <form data-api="commentSettings" onsubmit="return saveCommentSettings(this)">
  <div class="stat-card mb-8">
    <h4 class="font-serif font-bold text-lg mb-4">审核与验证</h4>
    <div class="space-y-4">
      <div class="flex items-center justify-between gap-4">
        <div><div class="font-serif font-bold">评论先审核</div><div class="text-sm text-[#787268] font-hand">开启后，访客的评论和留言要你在「留言管理」里点「通过」才会显示</div></div>
        <select class="form-input max-w-[150px]" name="comment_moderation">
          <option value="0"<?= $s['comment_moderation'] === '0' ? ' selected' : '' ?>>直接显示</option>
          <option value="1"<?= $s['comment_moderation'] === '1' ? ' selected' : '' ?>>先审核</option>
        </select>
      </div>
      <div class="flex items-center justify-between gap-4">
        <div><div class="font-serif font-bold">算术验证题</div><div class="text-sm text-[#787268] font-hand">提交前要回答一道一位数加法，挡住大部分机器人</div></div>
        <select class="form-input max-w-[150px]" name="comment_captcha">
          <option value="0"<?= $s['comment_captcha'] === '0' ? ' selected' : '' ?>>关闭</option>
          <option value="1"<?= $s['comment_captcha'] === '1' ? ' selected' : '' ?>>开启</option>
        </select>
      </div>
    </div>
    <p class="text-sm text-[#787268] font-hand mt-4"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 无论是否开启，系统都会自动拦截：隐藏陷阱字段被填写、页面打开 3 秒内就提交、同一 IP 30 秒内重复提交或 1 小时超过 10 条。链接超过 3 个的会自动进入待审核。</p>
  </div>
  <div class="stat-card mb-8">
    <h4 class="font-serif font-bold text-lg mb-4">黑名单</h4>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <div class="form-group"><label>关键词（命中后进入待审核）</label><textarea class="form-input" name="comment_block_words" rows="6" placeholder="每行一个"><?= e($s['comment_block_words']) ?></textarea></div>
      <div class="form-group"><label>IP（直接拦截）</label><textarea class="form-input" name="comment_block_ips" rows="6" placeholder="每行一个，如 1.2.3.4&#10;以 . 结尾表示整段，如 1.2.3."><?= e($s['comment_block_ips']) ?></textarea></div>
      <div class="form-group"><label>邮箱（直接拦截）</label><textarea class="form-input" name="comment_block_emails" rows="6" placeholder="每行一个，如 spam@x.com&#10;以 @ 开头表示整个域名，如 @x.com"><?= e($s['comment_block_emails']) ?></textarea></div>
    </div>
  </div>
  <div class="stat-card mb-8">
    <div class="flex justify-between items-center mb-4 flex-wrap gap-3">
      <h4 class="font-serif font-bold text-lg">新留言邮件通知</h4>
      <select class="form-input max-w-[150px]" name="mail_enabled"><option value="0"<?= $s['mail_enabled'] !== '1' ? ' selected' : '' ?>>关闭</option><option value="1"<?= $s['mail_enabled'] === '1' ? ' selected' : '' ?>>开启</option></select>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <div class="form-group"><label>接收通知的邮箱</label><input type="email" class="form-input" name="mail_to" value="<?= e($s['mail_to']) ?>" placeholder="you@example.com"></div>
      <div class="form-group"><label>SMTP 服务器</label><input type="text" class="form-input" name="smtp_host" value="<?= e($s['smtp_host']) ?>" placeholder="如 smtp.qq.com"></div>
      <div class="form-group"><label>端口 / 加密</label><div class="flex gap-2"><input type="number" class="form-input w-24" name="smtp_port" value="<?= e($s['smtp_port']) ?>">
        <select class="form-input" name="smtp_secure"><?php foreach (['ssl' => 'SSL（465）', 'tls' => 'STARTTLS（587）', 'none' => '不加密（25）'] as $v => $n): ?><option value="<?= $v ?>"<?= $s['smtp_secure'] === $v ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div></div>
      <div class="form-group"><label>SMTP 账号</label><input type="text" class="form-input" name="smtp_user" value="<?= e($s['smtp_user']) ?>" autocomplete="off"></div>
      <div class="form-group"><label>SMTP 密码 / 授权码</label><input type="password" class="form-input" name="smtp_pass" placeholder="<?= $s['smtp_pass'] !== '' ? '已设置，留空表示不修改' : 'QQ / 163 邮箱请填「授权码」' ?>" autocomplete="new-password"></div>
      <div class="form-group"><label>发件地址（留空同账号）</label><input type="email" class="form-input" name="smtp_from" value="<?= e($s['smtp_from']) ?>"></div>
    </div>
    <p class="text-sm text-[#787268] font-hand mt-3"><i class="ph ph-info text-[#4a6b65] mr-1"></i> 访客发表留言或博主回复访客（含悄悄话）后，系统会在页面返回后异步发信。可直接点「发送测试邮件」用当前填写参数测试，测试通过后再保存即可。</p>
    <button type="button" class="btn btn-outline btn-sm mt-3" onclick="testMail(this)"><i class="ph ph-paper-plane-tilt"></i> 发送测试邮件</button>
  </div>
  <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="closeModal('comment-settings-modal')">取消</button><button class="btn btn-primary" type="submit"><i class="ph ph-floppy-disk"></i> 保存设置</button></div>
  </form>
  </div>
</div>
<?php View::end(); ?>
<main class="content paper-texture">
  <header class="admin-page-head">
    <div>
      <div class="admin-head-title-row">
        <h2>留言管理</h2>
        <?= $s['mail_enabled'] === '1' ? '<span class="tag tag-green">已开启邮件提醒</span>' : '<span class="tag tag-gray">未开启邮件通知</span>' ?>
      </div>
      <p><?= $msgCount ?> 条访客留言 · <?= $cmtCount ?> 条内容评论 · <?= $unread ?> 条未读<?= $review ? ' · ' . $review . ' 条待审核' : '' ?></p>
    </div>
    <div class="admin-head-actions">
      <button type="button" class="btn btn-outline" onclick="editHostMessage()"><i class="ph ph-quotes"></i> 博主寄语</button>
      <button type="button" class="btn btn-outline" onclick="document.getElementById('comment-settings-modal').classList.add('active')"><i class="ph ph-shield-check"></i> 评论设置</button>
    </div>
  </header>

  <div class="tab-bar">
    <a class="tab-btn<?= $isMsg ? ' active' : '' ?>" href="<?= url('admin/comments', [], 'tab=message') ?>"><i class="ph ph-envelope-simple mr-1"></i> 访客留言 <span class="tab-count"><?= $msgCount ?></span></a>
    <a class="tab-btn<?= !$isMsg ? ' active' : '' ?>" href="<?= url('admin/comments', [], 'tab=comment') ?>"><i class="ph ph-chat-circle-text mr-1"></i> 内容评论 <span class="tab-count"><?= $cmtCount ?></span></a>
  </div>

  <div class="tab-panel active" id="tab-list">
    <form class="admin-toolbar" method="get" action="<?= e(Url::formAction('admin/comments')) ?>"><?= Url::formFields('admin/comments') ?>
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <div class="admin-toolbar-filters">
        <select class="form-input admin-filter-select sy-select-md" name="f" onchange="this.form.submit()">
          <?php foreach ($statusOptions as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= $f === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="admin-toolbar-actions">
        <div class="admin-search-box">
          <i class="ph ph-magnifying-glass"></i>
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索署名或内容..." class="form-input admin-search-input" maxlength="50" onsearch="if(!this.value && this.defaultValue) this.form.submit()">
        </div>
        <?php if ($hasFilter): ?><a class="btn admin-reset-btn" href="<?= e(url('admin/comments', [], http_build_query(['tab' => $tab]))) ?>"><i class="ph ph-arrow-counter-clockwise"></i> 重置</a><?php endif; ?>
      </div>
    </form>

    <div class="batch-bar">
      <input type="checkbox" onchange="toggleAllCheckboxes(this)">
      <span>全选</span>
      <span class="batch-count">共 <?= (int) $result['total'] ?> 条</span>
      <span class="batch-selected"></span>
      <div class="batch-actions">
        <button type="button" class="btn btn-outline btn-sm" onclick="batchOp('read')"><i class="ph ph-check-circle"></i> 标记已读</button>
        <?php if (in_array($f, ['review', 'spam'], true)): ?><button type="button" class="btn btn-outline btn-sm" onclick="batchOp('approve')"><i class="ph ph-seal-check"></i> 通过</button><?php endif; ?>
        <?php if ($f !== 'spam'): ?><button type="button" class="btn btn-outline btn-sm" onclick="batchOp('spam')"><i class="ph ph-prohibit"></i> 标为垃圾</button><?php endif; ?>
        <button type="button" class="btn btn-danger btn-sm" onclick="batchOp('delete')"><i class="ph ph-trash"></i> 批量删除</button>
      </div>
    </div>

    <div class="space-y-4" id="message-list">
      <?php if (!$result['rows']): ?><div class="stat-card text-center font-hand text-[#787268] py-8"><?= $hasFilter ? '该筛选下暂无记录。<a class="text-[#8b3a3a] underline ml-1" href="' . e(url('admin/comments', [], http_build_query(['tab' => $tab]))) . '">重置筛选</a>' : '这里空空如也。' ?></div><?php endif; ?>
      <?php foreach ($result['rows'] as $c): ?>
        <?php
          $hasReply = !empty($c['replies']);
          $isSelf = !empty($c['is_admin']);
          if ($c['status'] === 'pending') { $tag = ['tag-yellow', '待审核']; }
          elseif ($c['status'] === 'spam') { $tag = ['tag-gray', '垃圾']; }
          elseif ($hasReply) { $tag = ['tag-green', '已回复']; }
          elseif ($isSelf) { $tag = ['tag-green', '已发布']; }
          elseif (!$c['is_read']) { $tag = ['tag-red', '未读']; }
          else { $tag = ['tag-yellow', '待回复']; }
        ?>
        <div class="stat-card<?= $c['is_read'] ? '' : ' card-unread' ?>" data-id="<?= (int) $c['id'] ?>">
          <div class="cmt-card-head">
            <div class="cmt-card-who">
              <input type="checkbox" class="msg-checkbox" value="<?= (int) $c['id'] ?>">
              <span class="font-serif font-bold"><?= e($c['author']) ?></span>
              <?php if ($isSelf): ?><span class="tag tag-red">博主</span><?php endif; ?>
              <?php if ($c['is_private']): ?><span class="tag tag-gray">悄悄话</span><?php endif; ?>
            </div>
            <div class="cmt-card-badges">
              <span class="tag <?= $tag[0] ?>"><?= $tag[1] ?></span>
            </div>
          </div>
          <div class="cmt-card-meta">
            <span title="<?= e(Time::date($c['created_at'], true)) ?>"><?= e(Time::ago($c['created_at'])) ?></span>
            <span class="meta-sep">·</span>
            <span>IP <?= e($c['ip']) ?></span>
            <?php if ((string) $c['email'] !== ''): ?><span class="meta-sep">·</span><span><?= e($c['email']) ?></span><?php endif; ?>
            <?php if (!$isMsg): ?><span class="meta-sep">·</span><span class="tag tag-red"><?= e(Comment::TYPE_NAMES[$c['target_type']] ?? '') ?></span><?php endif; ?>
            <?php if ($c['target']): ?><span class="meta-sep">·</span><a class="text-[#8b3a3a] hover:underline" href="<?= e($c['target']['url']) ?>#c<?= (int) $c['id'] ?>" target="_blank">→ 「<?= e($c['target']['title']) ?>」</a><?php endif; ?>
          </div>
          <p class="font-hand text-[#444] text-sm leading-relaxed mb-3"><?php if ($c['is_private']): ?><i class="ph ph-lock text-[#bfa57d] mr-1"></i> <?php endif; ?><?= nl2br(e($c['content'])) ?></p>
          <?php foreach ($c['replies'] as $r): ?>
            <div class="card-comment mb-2"><span class="text-xs text-[#8b3a3a] font-calli">我的回复 · <?= e(Time::ago($r['created_at'])) ?></span><p class="text-sm font-hand text-[#5d5d5d] mt-1 mb-0"><?= nl2br(e($r['content'])) ?></p></div>
          <?php endforeach; ?>
          <div class="flex justify-between items-center gap-2 flex-wrap">
            <div class="flex gap-2 flex-wrap">
              <button type="button" class="btn btn-primary btn-sm" onclick="toggleReplyArea(this)"><i class="ph ph-arrow-bend-up-left"></i> <?= $hasReply ? '再回复' : '回复' ?></button>
              <?php if ($c['status'] !== 'approved'): ?><button type="button" class="btn btn-outline btn-sm" onclick="oneOp(this,'approve')"><i class="ph ph-seal-check"></i> 通过</button><?php endif; ?>
              <?php if (!$c['is_read']): ?><button type="button" class="btn btn-outline btn-sm" onclick="oneOp(this,'read')"><i class="ph ph-check"></i> 已读</button><?php endif; ?>
            </div>
            <div class="flex gap-2 flex-wrap">
              <?php if (!$isSelf && $c['status'] !== 'spam'): ?><button type="button" class="btn btn-outline btn-sm" onclick="oneOp(this,'spam')"><i class="ph ph-prohibit"></i> 垃圾</button><?php endif; ?>
              <?php if (!$isSelf): ?><button type="button" class="btn btn-outline btn-sm" onclick="blockOne(this,'ip')" title="以后这个 IP 的留言直接拦截"><i class="ph ph-hand-palm"></i> 拉黑 IP</button><?php endif; ?>
              <button type="button" class="btn btn-danger btn-sm" onclick="oneOp(this,'delete')"><i class="ph ph-trash"></i> 删除</button>
            </div>
          </div>
          <div class="hidden mt-3 reply-area"><textarea class="form-input" rows="2" maxlength="<?= Comment::MAX_LEN ?>" placeholder="<?= $c['is_private'] ? '悄悄回复（只有对方和你能看到）...' : '写下回复...' ?>"></textarea><button type="button" class="btn btn-primary btn-sm mt-2" onclick="sendReply(this)">发送回复</button></div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php View::partial('pagination', ['page' => $result['page'], 'pages' => $result['pages'], 'route' => 'admin/comments', 'query' => array_filter(['tab' => $tab, 'f' => $f === 'all' ? '' : $f, 'q' => $q], 'strlen')]); ?>
  </div>
</main>
