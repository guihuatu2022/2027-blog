<?php
/**
 * 我的待办：四象限看板、软删除与恢复、多维复盘统计、Excel 导出
 */
final class TodoController
{
    public static function index(): void
    {
        if (!is_admin() && setting('todo_public', '0') !== '1') {
            View::notFound();
            return;
        }

        $today = Todo::todayLocal();
        $now = new DateTime('now');
        list($cnYear, $cnLunar) = Lunar::heading($now);
        $solarDate = $now->format('Y年n月j日');
        $weekdays = ['日', '一', '二', '三', '四', '五', '六'];
        $weekday = '星期' . ($weekdays[(int) $now->format('w')] ?? '');

        View::render('front/todo', [
            'title'     => View::title(module_name('todo')),
            'page'      => 'todo',
            'active'    => 'todo',
            'meta'      => FrontController::meta()['todo'],
            'todos'     => Todo::board(),
            'stats'     => Todo::stats($today),
            'quadrants' => Todo::QUADRANTS,
            'today'     => $today,
            'dateLabel' => $solarDate . ' ' . $weekday . ($cnLunar !== '' ? ' · ' . $cnLunar : ''),
            'cnYear'    => $cnYear,
        ], 'front');
    }

    /** 新增或编辑待办（支持点击切换办结与完整表单编辑） */
    public static function save(): void
    {
        Api::admin();
        $id = Api::int('id');
        $ts = now();

        if ($id > 0) {
            $cur = DB::one('SELECT * FROM ' . DB::t('todos') . ' WHERE id = ? AND deleted_at IS NULL', [$id]);
            if (!$cur) {
                Api::fail('待办事项不存在或已删除', 404);
            }

            $data = ['updated_at' => $ts];

            if (array_key_exists('text', $_POST)) {
                $text = trim((string) $_POST['text']);
                if ($text === '') {
                    Api::fail('请写下要做的事');
                }
                $data['text'] = function_exists('mb_substr') ? mb_substr($text, 0, 500, 'UTF-8') : substr($text, 0, 500);
            }

            if (array_key_exists('note', $_POST)) {
                $note = trim((string) $_POST['note']);
                $data['note'] = $note !== ''
                    ? (function_exists('mb_substr') ? mb_substr($note, 0, 5000, 'UTF-8') : substr($note, 0, 5000))
                    : null;
            }

            if (array_key_exists('quadrant', $_POST)) {
                $q = max(1, min(4, Api::int('quadrant', (int) $cur['quadrant'])));
                if ($q !== (int) $cur['quadrant']) {
                    $data['quadrant'] = $q;
                    $data['sort'] = (int) DB::val(
                        'SELECT COALESCE(MAX(sort), 0) + 1 FROM ' . DB::t('todos') . ' WHERE quadrant = ? AND deleted_at IS NULL',
                        [$q]
                    );
                }
            }

            if (array_key_exists('is_long_term', $_POST) || array_key_exists('due_date', $_POST)) {
                $isLong = array_key_exists('is_long_term', $_POST)
                    ? ((string) $_POST['is_long_term'] === '1')
                    : ((int) $cur['is_long_term'] === 1);
                $rawDue = array_key_exists('due_date', $_POST) ? (string) $_POST['due_date'] : (string) ($cur['due_date'] ?? '');
                try {
                    $due = Todo::normalizeDue($rawDue, $isLong);
                } catch (InvalidArgumentException $e) {
                    Api::fail($e->getMessage());
                }
                $data['is_long_term'] = $due['is_long_term'];
                $data['due_date'] = $due['due_date'];
            }

            if (array_key_exists('done', $_POST)) {
                $newDone = ((string) $_POST['done'] === '1' || $_POST['done'] === 1 || $_POST['done'] === true) ? 1 : 0;
                $oldDone = (int) $cur['done'];
                $data['done'] = $newDone;
                if ($newDone === 1) {
                    $data['done_at'] = ($oldDone === 1 && !empty($cur['done_at'])) ? $cur['done_at'] : $ts;
                } else {
                    $data['done_at'] = null;
                }
            }

            DB::update('todos', $data, 'id = ?', [$id]);
            $updated = DB::one('SELECT * FROM ' . DB::t('todos') . ' WHERE id = ?', [$id]);
            Api::ok([
                'id'    => $id,
                'item'  => Todo::enrich($updated),
                'stats' => Todo::stats(),
            ], '已更新');
        }

        $text = trim((string) ($_POST['text'] ?? ''));
        if ($text === '') {
            Api::fail('请写下要做的事');
        }
        $note = trim((string) ($_POST['note'] ?? ''));
        $isLong = !array_key_exists('is_long_term', $_POST)
            ? (trim((string) ($_POST['due_date'] ?? '')) === '')
            : ((string) $_POST['is_long_term'] === '1');
        try {
            $due = Todo::normalizeDue($_POST['due_date'] ?? '', $isLong);
        } catch (InvalidArgumentException $e) {
            Api::fail($e->getMessage());
        }

        $quadrant = max(1, min(4, Api::int('quadrant', 1)));
        $sort = (int) DB::val(
            'SELECT COALESCE(MAX(sort), 0) + 1 FROM ' . DB::t('todos') . ' WHERE quadrant = ? AND deleted_at IS NULL',
            [$quadrant]
        );
        $insert = [
            'quadrant'     => $quadrant,
            'text'         => function_exists('mb_substr') ? mb_substr($text, 0, 500, 'UTF-8') : substr($text, 0, 500),
            'note'         => $note !== '' ? (function_exists('mb_substr') ? mb_substr($note, 0, 5000, 'UTF-8') : substr($note, 0, 5000)) : null,
            'is_long_term' => $due['is_long_term'],
            'due_date'     => $due['due_date'],
            'done'         => 0,
            'done_at'      => null,
            'deleted_at'   => null,
            'sort'         => $sort,
            'created_at'   => $ts,
            'updated_at'   => $ts,
        ];
        $newId = DB::insert('todos', $insert);
        $inserted = DB::one('SELECT * FROM ' . DB::t('todos') . ' WHERE id = ?', [$newId]);
        Api::ok([
            'id'    => $newId,
            'item'  => Todo::enrich($inserted),
            'stats' => Todo::stats(),
        ], '已添加');
    }

    /** 软删除（写入 deleted_at，不物理抹除） */
    public static function delete(): void
    {
        Api::admin();
        $ids = Api::ids();
        if (!$ids) {
            Api::fail('未选择待办事项');
        }
        $ts = now();
        DB::update(
            'todos',
            ['deleted_at' => $ts, 'updated_at' => $ts],
            'deleted_at IS NULL AND id IN (' . Api::in($ids) . ')',
            $ids
        );
        Api::ok([
            'ids'   => $ids,
            'stats' => Todo::stats(),
        ], '已删除');
    }

    /** 恢复软删除记录 */
    public static function restore(): void
    {
        Api::admin();
        $ids = Api::ids();
        if (!$ids) {
            Api::fail('未选择要恢复的记录');
        }
        $ts = now();
        DB::update(
            'todos',
            ['deleted_at' => null, 'updated_at' => $ts],
            'deleted_at IS NOT NULL AND id IN (' . Api::in($ids) . ')',
            $ids
        );
        $rows = DB::all('SELECT * FROM ' . DB::t('todos') . ' WHERE deleted_at IS NULL AND id IN (' . Api::in($ids) . ')', $ids);
        $items = [];
        foreach ($rows as $row) {
            $items[] = Todo::enrich($row);
        }
        Api::ok([
            'ids'   => $ids,
            'items' => $items,
            'stats' => Todo::stats(),
        ], '已恢复');
    }

    /** 保存各象限排序与跨象限拖拽结果 */
    public static function sort(): void
    {
        Api::admin();
        $ts = now();
        for ($q = 1; $q <= 4; $q++) {
            $ids = Api::ids('q' . $q);
            foreach ($ids as $i => $id) {
                DB::update('todos', ['quadrant' => $q, 'sort' => $i + 1, 'updated_at' => $ts], 'id = ? AND deleted_at IS NULL', [$id]);
            }
        }
        Api::ok([], '排序已保存');
    }

    /** 统计复盘报表数据 */
    public static function report(): void
    {
        Api::admin();
        Api::ok(Todo::queryReport($_POST), '');
    }

    /** 按当前筛选条件导出 Excel (.xlsx) */
    public static function export(): void
    {
        Api::admin();
        $report = Todo::queryReport($_POST);

        $detailRows = [];
        foreach ($report['items'] as $item) {
            $detailRows[] = [
                $item['id'],
                $item['quadrant_name'],
                $item['text'],
                $item['note'] !== '' ? $item['note'] : '',
                $item['is_long_term'] ? '长期' : '定时',
                $item['is_long_term'] ? '长期' : $item['due_date'],
                $item['status_label'],
                $item['badge_text'],
                $item['done_at'],
                $item['created_at'],
                $item['deleted_at'],
            ];
        }

        $yearRows = [];
        foreach ($report['yearly'] as $yr) {
            $yearRows[] = [
                $yr['year'] . '年',
                $yr['total'],
                $yr['done'],
                $yr['done_ontime'],
                $yr['done_late'],
                $yr['pending'],
                $yr['overdue'],
                $yr['stale'],
                $yr['rate'],
                $yr['deleted'],
            ];
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $stamp = (new DateTime('now'))->format('Ymd_His');

        if (class_exists('ZipArchive')) {
            $tmp = Xlsx::generate([
                [
                    'name'    => '待办明细',
                    'headers' => ['编号', '象限', '事项标题', '详细备注', '期限类型', '约定办结日', '状态', '期限/超期说明', '办结时间', '创建时间', '软删除时间'],
                    'widths'  => [8, 16, 30, 38, 10, 14, 12, 18, 18, 18, 18],
                    'rows'    => $detailRows,
                ],
                [
                    'name'    => '历年汇总',
                    'headers' => ['年份', '有效总数', '已办结', '按期办结', '超时办结', '未办结', '超时未办', '久拖未决', '办结率(%)', '软删除数'],
                    'widths'  => [12, 12, 12, 12, 12, 12, 12, 12, 12, 12],
                    'rows'    => $yearRows,
                ],
            ]);
            $fname = module_name('todo') . '统计报表_' . $stamp . '.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header("Content-Disposition: attachment; filename=\"todo-report.xlsx\"; filename*=UTF-8''" . rawurlencode($fname));
            header('Content-Length: ' . filesize($tmp));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            readfile($tmp);
            @unlink($tmp);
            exit;
        }

        // 兜底：若宿主未安装 ZipArchive 扩展，导出带 UTF-8 BOM 的 CSV（Excel/WPS 打开中文不乱码）
        $fname = module_name('todo') . '统计报表_' . $stamp . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"todo-report.csv\"; filename*=UTF-8''" . rawurlencode($fname));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo "\xEF\xBB\xBF";
        $fp = fopen('php://output', 'wb');
        fputcsv($fp, ['编号', '象限', '事项标题', '详细备注', '期限类型', '约定办结日', '状态', '期限/超期说明', '办结时间', '创建时间', '软删除时间']);
        foreach ($detailRows as $row) {
            fputcsv($fp, $row);
        }
        fclose($fp);
        exit;
    }
}
