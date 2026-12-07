<?php
/**
 * 评论区（日志 / 相册 / 网盘 共用；留言板用 guestbook-form + 自己的列表）
 * 结构：标题 → 评论框（在上）→ 评论列表（在下）
 * @var string $type     post / album / drive
 * @var int    $id       目标 id
 * @var string $heading  标题，如「书后留笺」
 * @var string $placeholder
 */
list($thread, $total) = Comment::thread($type, $id);
$guest = $_SESSION['guest'] ?? ['author' => '', 'email' => ''];
$spam = AntiSpam::issue();
?>
<section class="cmt-section" id="comments">
  <span class="cmt-corner cmt-corner-tl"></span><span class="cmt-corner cmt-corner-br"></span>
  <h3 class="cmt-title"><i class="ph ph-scroll"></i> <?= e($heading) ?> <span class="cmt-count">（<?= (int) $total ?>）</span></h3>

  <form class="cmt-form" onsubmit="return submitComment(this)">
    <input type="hidden" name="target_type" value="<?= e($type) ?>">
    <input type="hidden" name="target_id" value="<?= (int) $id ?>">
    <input type="hidden" name="ts" value="<?= e($spam['ts']) ?>">
    <textarea rows="3" name="content" class="letter-paper" placeholder="<?= e($placeholder) ?>" required maxlength="<?= Comment::MAX_LEN ?>"></textarea>
    <input type="text" name="website" class="cmt-trap" tabindex="-1" autocomplete="off" aria-hidden="true">
    <div class="cmt-form-foot">
      <div class="cmt-fields">
        <?php if (is_admin()): ?>
          <span class="cmt-as-host font-hand"><i class="ph ph-seal-check"></i> 以博主身份留笺</span>
        <?php else: ?>
          <input type="text" name="author" class="cmt-field" placeholder="署名 *" required maxlength="20" value="<?= e($guest['author']) ?>">
          <input type="email" name="email" class="cmt-field cmt-field-wide" placeholder="邮箱（选填，保密）" maxlength="150" value="<?= e($guest['email']) ?>">
          <?php if ($spam['question'] !== ''): ?>
            <input type="text" name="captcha" class="cmt-field" placeholder="<?= e($spam['question']) ?>" required inputmode="numeric" maxlength="3" autocomplete="off">
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <button type="submit" class="btn-post" title="投递信件"></button>
    </div>
  </form>

  <div class="cmt-list">
    <?php if (!$thread): ?><p class="font-hand text-sm text-[#787268]">尚无留笺，来做第一个写信的人吧。</p><?php endif; ?>
    <?php foreach ($thread as $c): ?>
      <div class="cmt-item" id="c<?= (int) $c['id'] ?>">
        <div class="cmt-avatar<?= $c['is_admin'] ? ' cmt-avatar-host' : '' ?>"><?= e($c['is_admin'] ? '博' : Comment::avatar($c['author'])) ?></div>
        <div class="cmt-body">
          <div class="cmt-head"><span class="cmt-author"><?= e($c['author']) ?></span><span class="cmt-time"><?= e(Comment::cnDate($c['created_at'])) ?></span></div>
          <p class="cmt-text"><?= nl2br(e($c['content'])) ?></p>
          <?php if (is_admin() && !$c['is_admin']): ?>
            <div class="cmt-actions"><button type="button" class="cmt-reply-btn" onclick="toggleReply(this)"><i class="ph ph-arrow-bend-up-left"></i> 回信</button></div>
            <form class="cmt-reply-form hidden" onsubmit="return submitReply(this)">
              <input type="hidden" name="target_type" value="<?= e($type) ?>">
              <input type="hidden" name="target_id" value="<?= (int) $id ?>">
              <input type="hidden" name="parent_id" value="<?= (int) $c['id'] ?>">
              <textarea rows="3" name="content" class="letter-paper" placeholder="回复<?= e($c['author']) ?>..." maxlength="<?= Comment::MAX_LEN ?>"></textarea>
              <div class="text-right mt-2"><button type="submit" class="cmt-reply-submit">寄出回信</button></div>
            </form>
          <?php endif; ?>
        </div>
      </div>
      <?php foreach ($c['replies'] as $r): ?>
      <div class="cmt-item<?= $r['is_admin'] ? ' cmt-item-host' : '' ?>" id="c<?= (int) $r['id'] ?>">
        <div class="cmt-avatar<?= $r['is_admin'] ? ' cmt-avatar-host' : '' ?>"><?= e($r['is_admin'] ? '博' : Comment::avatar($r['author'])) ?></div>
        <div class="cmt-body">
          <div class="cmt-head"><span class="cmt-author"><?= e($r['author']) ?></span><span class="cmt-time"><?= e(Comment::cnDate($r['created_at'])) ?></span></div>
          <p class="cmt-text"><?= nl2br(e($r['content'])) ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </div>
</section>
