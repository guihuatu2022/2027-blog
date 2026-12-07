<?php
/**
 * 访客留言（鸿雁传书）
 * @var array $thread  顶层留言（带 replies、floor）
 * @var int   $total
 * @var array $pager   page / pages
 */
$guest = $_SESSION['guest'] ?? ['author' => '', 'email' => ''];
$spam = AntiSpam::issue();
$hostLines = array_values(array_filter(array_map('trim', explode("\n", (string) setting('host_message'))), 'strlen'));
?>
<main class="flex-1 tex-paper flex flex-col shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] relative">
  <div class="flex-1 p-6 md:p-12">
  <header class="page-header"><div class="page-header-title"><h2><?= e(module_name('guestbook')) ?></h2><p><?= e(module_subtitle('guestbook')) ?></p></div><div class="page-header-seal"><span class="seal-bg-text">Letters</span><div class="seal-icon" style="transform:rotate(6deg)">笺</div></div></header>

  <?php if ($hostLines): ?>
  <div class="host-message"><div class="host-content"><?php foreach ($hostLines as $l): ?><p><?= e($l) ?></p><?php endforeach; ?></div><div class="host-signature">—— <?= e(setting('host_signature', '博主敬上')) ?></div></div>
  <?php endif; ?>

  <section class="cmt-section cmt-section-guestbook">
    <span class="cmt-corner cmt-corner-tl"></span><span class="cmt-corner cmt-corner-br"></span>
    <h3 class="cmt-title"><i class="ph ph-scroll"></i> 雁过留声</h3>
    <form class="cmt-form cmt-form-last" onsubmit="return submitComment(this)">
      <input type="hidden" name="target_type" value="guestbook">
      <input type="hidden" name="target_id" value="0">
      <input type="hidden" name="ts" value="<?= e($spam['ts']) ?>">
      <textarea rows="3" name="content" class="letter-paper guestbook-textarea" placeholder="雁过留声，人过留名..." required maxlength="<?= Comment::MAX_LEN ?>"></textarea>
      <input type="text" name="website" class="cmt-trap" tabindex="-1" autocomplete="off" aria-hidden="true">
      <div class="cmt-form-foot">
        <div class="cmt-fields">
          <?php if (is_admin()): ?>
            <span class="cmt-as-host font-hand"><i class="ph ph-seal-check"></i> 以博主身份留言</span>
          <?php else: ?>
            <input type="text" name="author" class="cmt-field" placeholder="署名 *" required maxlength="20" value="<?= e($guest['author']) ?>">
            <input type="email" name="email" class="cmt-field cmt-field-wide" placeholder="邮箱（选填，保密）" maxlength="150" value="<?= e($guest['email']) ?>">
            <?php if ($spam['question'] !== ''): ?><input type="text" name="captcha" class="cmt-field" placeholder="<?= e($spam['question']) ?>" required inputmode="numeric" maxlength="3" autocomplete="off"><?php endif; ?>
            <label class="checkbox-wrapper cmt-whisper"><input type="checkbox" name="is_private" value="1"><span>悄悄话，仅博主可见</span></label>
          <?php endif; ?>
        </div>
        <button type="submit" class="btn-post" title="投递信件"></button>
      </div>
    </form>
  </section>

  <section class="cmt-section cmt-section-guestlist">
    <span class="cmt-corner cmt-corner-tl"></span><span class="cmt-corner cmt-corner-br"></span>
    <h3 class="cmt-title"><i class="ph ph-envelope-open"></i> 鸿雁清册 <span class="cmt-count">（<?= (int) $total ?>）</span></h3>
    <div class="cmt-list">
      <?php if (!$thread): ?><p class="font-hand text-sm text-[#787268]">信笺尚空，等你来写第一封。</p><?php endif; ?>
      <?php foreach ($thread as $c): ?>
        <?php $see = Comment::canSee($c); $replies = $see ? $c['replies'] : []; ?>
        <div class="cmt-thread">
          <div class="cmt-item" id="c<?= (int) $c['id'] ?>">
            <div class="cmt-avatar<?= $c['is_admin'] ? ' cmt-avatar-host' : '' ?>"><?= e($c['is_admin'] ? '博' : Comment::avatar($c['author'])) ?></div>
            <div class="cmt-body">
              <div class="cmt-head"><span class="cmt-author"><?= e($c['author']) ?></span><span class="cmt-time"><?= e(Comment::cnDate($c['created_at'])) ?><span class="floor-tag">#<?= (int) $c['floor'] ?></span></span></div>
              <?php if ($c['is_private']): ?>
                <div class="secret-message">
                  <?php if ($see): ?><span class="secret-shown"><i class="ph ph-lock text-[#bfa57d]"></i> <?= nl2br(e($c['content'])) ?> <span class="secret-note">（<?= is_admin() ? '悄悄话 · 仅博主与留言者可见，其他访客无法查看' : '仅博主与您本人可见，其他访客无法查看' ?>）</span></span>
                  <?php else: ?><span class="secret-locked"><i class="ph ph-lock"></i> 这是一条悄悄话，仅博主可见</span><?php endif; ?>
                </div>
              <?php else: ?>
                <p class="cmt-text"><?= nl2br(e($c['content'])) ?></p>
              <?php endif; ?>
              <?php if (is_admin() && !$c['is_admin']): ?>
                <div class="cmt-actions"><button type="button" class="cmt-reply-btn" onclick="toggleReply(this)"><i class="ph ph-arrow-bend-up-left"></i> 回信</button></div>
                <form class="cmt-reply-form hidden" onsubmit="return submitReply(this)">
                  <input type="hidden" name="target_type" value="guestbook"><input type="hidden" name="target_id" value="0">
                  <input type="hidden" name="parent_id" value="<?= (int) $c['id'] ?>">
                  <textarea rows="3" name="content" class="letter-paper" placeholder="回复<?= e($c['author']) ?>..." maxlength="<?= Comment::MAX_LEN ?>"></textarea>
                  <div class="text-right mt-2"><button type="submit" class="cmt-reply-submit">寄出回信</button></div>
                </form>
              <?php endif; ?>
            </div>
          </div>
          <?php if ($replies): ?>
            <div class="cmt-replies">
              <?php foreach ($replies as $r): ?>
                <div class="cmt-item cmt-item-reply<?= $r['is_admin'] ? ' cmt-item-host' : '' ?>" id="c<?= (int) $r['id'] ?>">
                  <div class="cmt-avatar<?= $r['is_admin'] ? ' cmt-avatar-host' : '' ?>"><?= e($r['is_admin'] ? '博' : Comment::avatar($r['author'])) ?></div>
                  <div class="cmt-body">
                    <div class="cmt-head"><span class="cmt-author"><?= e($r['is_admin'] ? '博主回复' : $r['author']) ?></span><span class="cmt-time"><?= e(Comment::cnDate($r['created_at'])) ?></span></div>
                    <p class="cmt-text"><?= nl2br(e($r['content'])) ?></p>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  </div>
  <?php View::partial('pagination', ['page' => $pager['page'], 'pages' => $pager['pages'], 'route' => 'guestbook', 'query' => []]); ?>
</main>
