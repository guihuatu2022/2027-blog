<?php
/**
 * 前台：我的待办（四象限书斋看板 · 软删除可恢复 · 统计复盘报表）
 * @var array  $todos     象限 1–4 => [enriched todo...]
 * @var array  $stats
 * @var array  $quadrants
 * @var string $today
 * @var string $dateLabel
 */
$admin = is_admin();
$icons = [1 => 'ph-fire', 2 => 'ph-compass', 3 => 'ph-clock', 4 => 'ph-feather'];
?>
<div id="pomodoro-overlay" class="pomodoro-overlay hidden"><button type="button" class="pomodoro-exit"><i class="ph ph-x"></i> 退出专注</button><div class="pomodoro-timer">25:00</div><div class="pomodoro-phase font-hand">专注 · 第 1 轮</div><div class="pomodoro-controls"><button type="button" class="pomodoro-btn">开始</button><button type="button" class="pomodoro-btn">重置</button></div></div>

<main class="flex-1 tex-paper p-6 md:p-12 shadow-[inset_15px_0_20px_-10px_rgba(0,0,0,0.1)] relative todo-main">
  <header class="page-header page-header-todo">
    <div class="page-header-title">
      <h2><?= e(module_name('todo')) ?></h2>
      <p><?= e(module_subtitle('todo')) ?></p>
      <div class="todo-today-meta font-hand"><?= e($dateLabel) ?></div>
    </div>
    <div class="todo-header-actions">
      <?php if ($admin): ?>
        <button type="button" id="btn-todo-report" class="btn-focus btn-todo-report"><i class="ph ph-chart-bar"></i> 统计报表</button>
      <?php endif; ?>
      <button type="button" class="btn-focus" onclick="document.getElementById('pomodoro-overlay').classList.remove('hidden')"><i class="ph ph-timer"></i> 专注模式</button>
    </div>
  </header>

  <div class="mobile-quadrant-tabs">
    <?php foreach ($quadrants as $n => $q): ?>
      <button type="button" class="mq-tab q<?= $n ?><?= $n === 1 ? ' active' : '' ?>" onclick="switchMobileQuadrant('<?= $n ?>',this)"><?= e($q['name']) ?></button>
    <?php endforeach; ?>
  </div>

  <div class="quadrant-grid<?= $admin ? ' is-editable' : '' ?>" id="todo-board">
    <?php foreach ($quadrants as $n => $q): ?>
      <?php
      $list = $todos[$n] ?? [];
      $doneCount = count(array_filter($list, function ($t) {
          return (int) $t['done'] === 1;
      }));
      $totalCount = count($list);
      ?>
      <section class="quadrant-cell q<?= $n ?><?= $n === 1 ? ' active-mobile' : '' ?>" data-q="<?= $n ?>">
        <div class="q-header">
          <div class="q-left">
            <span class="q-title"><i class="ph <?= $icons[$n] ?>"></i> <?= e($q['name']) ?></span>
            <div class="q-progress">
              <span class="q-count"><?= $doneCount ?>/<?= $totalCount ?></span>
              <div class="q-bar"><div class="q-bar-fill" style="width:<?= $totalCount ? round($doneCount / $totalCount * 100) : 0 ?>%"></div></div>
            </div>
          </div>
          <?php if ($admin): ?>
            <button type="button" class="q-add-btn" data-quadrant="<?= $n ?>"><i class="ph ph-plus"></i> 添事</button>
          <?php endif; ?>
        </div>

        <div class="todo-list" data-quadrant="<?= $n ?>">
          <?php foreach ($list as $t): ?>
            <div class="todo-item<?= $t['done'] ? ' done' : '' ?><?= $t['has_note'] ? ' has-note' : '' ?><?= $admin ? '' : ' is-readonly' ?>"
                 data-id="<?= (int) $t['id'] ?>"
                 data-quadrant="<?= (int) $t['quadrant'] ?>"
                 data-done="<?= $t['done'] ? '1' : '0' ?>"
                 data-text="<?= e($t['text']) ?>"
                 data-note="<?= e($t['note']) ?>"
                 data-long="<?= $t['is_long_term'] ? '1' : '0' ?>"
                 data-due="<?= e($t['due_date']) ?>"
                 data-done-at="<?= e($t['done_at']) ?>"
                 data-created-at="<?= e($t['created_at']) ?>"
                 draggable="<?= $admin ? 'true' : 'false' ?>">
              <span class="todo-check" aria-hidden="true"></span>
              <span class="todo-text"><?= e($t['text']) ?></span>
              <?php if ($t['has_note']): ?>
                <button type="button" class="todo-note-badge" aria-label="查看备注" title="点击查看备注">详</button>
              <?php endif; ?>
              <span class="todo-deadline todo-deadline-<?= e($t['badge_kind']) ?>" title="<?= e($t['badge_title']) ?>"><?= e($t['badge_text']) ?></span>
              <?php if ($admin): ?>
                <span class="todo-actions">
                  <button type="button" class="todo-act-btn todo-edit-btn" title="修改">改</button>
                  <button type="button" class="todo-act-btn todo-del-btn" title="删除">删</button>
                </span>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <p class="todo-empty font-hand<?= $list ? ' hidden' : '' ?>">（空）</p>
        </div>
      </section>
    <?php endforeach; ?>
  </div>

  <div class="todo-board-foot">
    <button type="button" id="btn-toggle-done" class="todo-done-toggle" aria-pressed="false">
      <i class="ph ph-eye-slash"></i>
      <span>隐藏已办</span>
    </button>
  </div>
</main>

<?php View::start('after'); ?>
<div id="todo-note-popover" class="todo-note-popover hidden" role="tooltip" aria-live="polite">
  <div class="todo-note-popover-head">
    <span class="todo-note-popover-title"></span>
    <span class="todo-note-popover-meta"></span>
  </div>
  <div class="todo-note-popover-body font-hand"></div>
</div>

<?php if ($admin): ?>
<div id="todo-edit-modal" class="modal-overlay hidden">
  <div class="modal-content modal-paper-bg todo-edit-dialog">
    <button type="button" class="todo-modal-close" id="todo-edit-close" aria-label="关闭"><i class="ph ph-x"></i></button>
    <h3 class="modal-title font-calli" id="todo-edit-heading">添入待办</h3>
    <form id="todo-edit-form" class="todo-form">
      <input type="hidden" id="todo-f-id" value="0">
      <div class="todo-field">
        <label class="todo-label" for="todo-f-text">事项标题 <span class="text-[#a93226]">*</span></label>
        <input type="text" id="todo-f-text" class="todo-input" maxlength="500" placeholder="简明记下要做的事…" required>
      </div>
      <div class="todo-field-row">
        <div class="todo-field">
          <label class="todo-label" for="todo-f-quadrant">所属象限</label>
          <select id="todo-f-quadrant" class="todo-input">
            <?php foreach ($quadrants as $n => $q): ?>
              <option value="<?= $n ?>"><?= e($q['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="todo-field">
          <label class="todo-label">办结期限</label>
          <div class="todo-term-switch" id="todo-term-switch">
            <label class="todo-term-opt"><input type="radio" name="todo_term" value="long" checked><span>长期事项</span></label>
            <label class="todo-term-opt"><input type="radio" name="todo_term" value="dated"><span>约定日期</span></label>
          </div>
        </div>
      </div>
      <div class="todo-field hidden" id="todo-due-wrap">
        <label class="todo-label" for="todo-f-due">约定办结日期</label>
        <div class="todo-due-row">
          <input type="date" id="todo-f-due" class="todo-input">
          <div class="todo-due-shortcuts">
            <button type="button" class="todo-quick-date" data-offset="0">今天</button>
            <button type="button" class="todo-quick-date" data-offset="1">明天</button>
            <button type="button" class="todo-quick-date" data-offset="3">3天后</button>
            <button type="button" class="todo-quick-date" data-offset="7">7天后</button>
          </div>
        </div>
      </div>
      <div class="todo-field">
        <label class="todo-label" for="todo-f-note">详细备注（可选，列表悬停或点「详」查看）</label>
        <textarea id="todo-f-note" class="todo-textarea font-hand" rows="4" maxlength="5000" placeholder="可补充背景、要点、步骤或留意事项…"></textarea>
      </div>
      <div class="modal-actions todo-edit-actions">
        <button type="button" class="btn btn-outline" id="todo-edit-cancel">取消</button>
        <button type="submit" class="btn btn-primary" id="todo-edit-submit">保存</button>
      </div>
    </form>
  </div>
</div>

<div id="todo-report-modal" class="modal-overlay hidden">
  <div class="modal-content modal-paper-bg todo-report-dialog">
    <div class="todo-report-header">
      <div class="todo-report-title-wrap">
        <h3 class="font-calli todo-report-title">待办复盘统计</h3>
        <span class="todo-report-sub font-hand" id="report-range-note">按历年真实数据汇总</span>
      </div>
      <div class="todo-report-head-btns">
        <button type="button" id="report-export-btn" class="btn btn-primary todo-export-btn"><i class="ph ph-file-xls"></i> 导出 Excel</button>
        <button type="button" id="todo-report-close" class="todo-modal-close" aria-label="关闭"><i class="ph ph-x"></i></button>
      </div>
    </div>

    <div class="todo-report-controls">
      <div class="todo-period-tabs" id="report-period-tabs">
        <button type="button" class="todo-ptab" data-period="week">本周</button>
        <button type="button" class="todo-ptab" data-period="month">本月</button>
        <button type="button" class="todo-ptab" data-period="quarter">本季</button>
        <button type="button" class="todo-ptab" data-period="year">本年</button>
        <button type="button" class="todo-ptab active" data-period="all">全部历年</button>
        <button type="button" class="todo-ptab" data-period="same_month_past">往年同月</button>
      </div>
      <div class="todo-report-filters">
        <select id="report-year" class="todo-filter-ctrl" aria-label="按年筛选">
          <option value="0">全部年份</option>
        </select>
        <select id="report-quadrant" class="todo-filter-ctrl" aria-label="按象限筛选">
          <option value="0">全部象限</option>
          <?php foreach ($quadrants as $n => $q): ?>
            <option value="<?= $n ?>"><?= e($q['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <select id="report-status" class="todo-filter-ctrl" aria-label="按状态筛选">
          <?php foreach (Todo::STATUS_LABELS as $k => $label): ?>
            <option value="<?= e($k) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="todo-search-wrap">
          <i class="ph ph-magnifying-glass"></i>
          <input type="search" id="report-q" class="todo-filter-ctrl todo-search-input" placeholder="搜标题或备注…" autocomplete="off">
        </div>
        <button type="button" id="report-reset-btn" class="todo-reset-btn">重置</button>
      </div>
    </div>

    <div class="todo-report-scroll">
      <div class="todo-kpi-strip" id="report-kpi-strip"></div>

      <section class="todo-report-section">
        <div class="todo-report-sec-head">
          <h4>历年汇总 <span class="todo-sec-tip">（点击年份下钻当年明细）</span></h4>
        </div>
        <div class="todo-table-wrap">
          <table class="todo-report-table todo-year-table">
            <thead>
              <tr>
                <th>年份</th>
                <th>有效总计</th>
                <th>已办结</th>
                <th>按期办结</th>
                <th>超时办结</th>
                <th>未办结</th>
                <th>超时事项</th>
                <th>久拖未决</th>
                <th>办结率</th>
                <th>已删</th>
              </tr>
            </thead>
            <tbody id="report-yearly-body"></tbody>
          </table>
        </div>
      </section>

      <section class="todo-report-section">
        <div class="todo-report-sec-head">
          <h4>事项明细 <span class="todo-sec-tip" id="report-detail-count"></span></h4>
        </div>
        <div class="todo-table-wrap">
          <table class="todo-report-table todo-detail-table">
            <thead>
              <tr>
                <th>象限</th>
                <th>事项与备注</th>
                <th>期限类型</th>
                <th>状态</th>
                <th>时间节点</th>
                <th>操作</th>
              </tr>
            </thead>
            <tbody id="report-detail-body"></tbody>
          </table>
        </div>
      </section>
    </div>
  </div>
</div>
<?php endif; ?>
<?php View::end(); ?>
