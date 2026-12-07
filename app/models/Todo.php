<?php
/**
 * 待办事项模型：期限计算、状态归类、多维复盘统计与筛选
 */
final class Todo
{
    /** 创建超过该天数仍未办结视为「久拖未决」 */
    const STALE_DAYS = 14;

    const QUADRANTS = [
        1 => ['name' => '重要且紧急', 'class' => 'q1', 'hint' => '立刻处理'],
        2 => ['name' => '重要不紧急', 'class' => 'q2', 'hint' => '从容谋划'],
        3 => ['name' => '紧急不重要', 'class' => 'q3', 'hint' => '酌情处置'],
        4 => ['name' => '不重要不紧急', 'class' => 'q4', 'hint' => '闲暇为之'],
    ];

    const STATUS_LABELS = [
        'all_valid'   => '全部有效',
        'done'        => '已办结',
        'done_ontime' => '按期办结',
        'done_late'   => '超时办结',
        'pending'     => '未办结',
        'overdue'     => '超时事项',
        'stale'       => '久拖未决',
        'deleted'     => '软删除记录',
    ];

    public static function todayLocal(): string
    {
        return (new DateTime('now'))->format('Y-m-d');
    }

    /** 计算两日历日期 YYYY-MM-DD 相差天数（$to - $from），避免夏令时偏差 */
    public static function diffDays(string $fromYmd, string $toYmd): int
    {
        $a = DateTimeImmutable::createFromFormat('!Y-m-d', $fromYmd, new DateTimeZone('UTC'));
        $b = DateTimeImmutable::createFromFormat('!Y-m-d', $toYmd, new DateTimeZone('UTC'));
        if (!$a || !$b) {
            return 0;
        }
        return (int) (($b->getTimestamp() - $a->getTimestamp()) / 86400);
    }

    /** 校验并规范化「是否长期 + 办结日期」 */
    public static function normalizeDue(?string $rawDate, bool $isLongTerm): array
    {
        $rawDate = trim((string) $rawDate);
        if ($isLongTerm || $rawDate === '') {
            return ['is_long_term' => 1, 'due_date' => null];
        }
        $dt = DateTime::createFromFormat('!Y-m-d', $rawDate);
        $err = DateTime::getLastErrors();
        if (!$dt || !empty($err['warning_count']) || !empty($err['error_count'])) {
            throw new InvalidArgumentException('办结日期格式须为 YYYY-MM-DD');
        }
        return ['is_long_term' => 0, 'due_date' => $dt->format('Y-m-d')];
    }

    /** 为单条待办补充本地时间、期限倒计时、办结及久拖状态 */
    public static function enrich(array $row, ?string $today = null): array
    {
        $today = $today ?: self::todayLocal();
        $q = max(1, min(4, (int) ($row['quadrant'] ?? 1)));
        $done = (int) ($row['done'] ?? 0) === 1;
        $deletedRaw = trim((string) ($row['deleted_at'] ?? ''));
        $isDeleted = $deletedRaw !== '';
        $due = trim((string) ($row['due_date'] ?? ''));
        if ($due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
            $due = '';
        }
        $isLongTerm = ((int) ($row['is_long_term'] ?? 0) === 1) || $due === '';
        if ($isLongTerm) {
            $due = '';
        }

        $createdDt = Time::local($row['created_at'] ?? null);
        $createdDate = $createdDt ? $createdDt->format('Y-m-d') : $today;
        $createdDisplay = $createdDt ? $createdDt->format('Y-m-d H:i') : '';

        $rawDone = trim((string) ($row['done_at'] ?? ''));
        if ($done && $rawDone === '') {
            $rawDone = trim((string) ($row['updated_at'] ?? ($row['created_at'] ?? '')));
        }
        $doneDt = $done && $rawDone !== '' ? Time::local($rawDone) : null;
        $doneDate = $doneDt ? $doneDt->format('Y-m-d') : '';
        $doneDisplay = $doneDt ? $doneDt->format('Y-m-d H:i') : '';

        $deletedDt = $isDeleted ? Time::local($deletedRaw) : null;
        $deletedDisplay = $deletedDt ? $deletedDt->format('Y-m-d H:i') : '';
        $deletedDate = $deletedDt ? $deletedDt->format('Y-m-d') : '';

        $ageDays = max(0, self::diffDays($createdDate, $today));
        $isStale = !$isDeleted && !$done && $ageDays >= self::STALE_DAYS;
        $isOverdue = false;
        $isDueSoon = false;
        $doneOntime = false;
        $doneLate = false;
        $remainDays = null;
        $overdueDays = 0;
        $lateDays = 0;

        if ($isLongTerm) {
            $badgeKind = 'long';
            $badgeText = '长期';
            $badgeTitle = '长期事项';
            if ($done) {
                $doneOntime = true;
            }
        } elseif (!$done) {
            $remainDays = self::diffDays($today, $due);
            if ($remainDays < 0) {
                $isOverdue = true;
                $overdueDays = -$remainDays;
                $badgeKind = 'overdue';
                $badgeText = '超期 ' . $overdueDays . ' 天';
                $badgeTitle = '约定办结：' . $due . '（已超期 ' . $overdueDays . ' 天）';
            } elseif ($remainDays === 0) {
                $isDueSoon = true;
                $badgeKind = 'soon';
                $badgeText = '今天到期';
                $badgeTitle = '约定办结：' . $due . '（今日截止）';
            } elseif ($remainDays <= 3) {
                $isDueSoon = true;
                $badgeKind = 'soon';
                $badgeText = '剩 ' . $remainDays . ' 天';
                $badgeTitle = '约定办结：' . $due . '（还有 ' . $remainDays . ' 天）';
            } else {
                $badgeKind = 'date';
                $badgeText = substr($due, 0, 4) === substr($today, 0, 4) ? substr($due, 5) : $due;
                $badgeTitle = '约定办结：' . $due . '（还有 ' . $remainDays . ' 天）';
            }
        } else {
            if ($doneDate !== '' && $doneDate > $due) {
                $doneLate = true;
                $lateDays = self::diffDays($due, $doneDate);
                $badgeKind = 'done-late';
                $badgeText = '超时 ' . $lateDays . ' 天办结';
                $badgeTitle = '约定：' . $due . ' · 实办：' . $doneDisplay;
            } else {
                $doneOntime = true;
                $badgeKind = 'done-ontime';
                $badgeText = '按期办结';
                $badgeTitle = '约定：' . $due . ($doneDisplay !== '' ? ' · 实办：' . $doneDisplay : '');
            }
        }

        if ($isDeleted) {
            $statusKey = 'deleted';
            $statusLabel = '软删除';
        } elseif ($doneLate) {
            $statusKey = 'done_late';
            $statusLabel = '超时办结';
        } elseif ($done) {
            $statusKey = 'done_ontime';
            $statusLabel = '按期办结';
        } elseif ($isOverdue) {
            $statusKey = 'overdue';
            $statusLabel = '超时未办';
        } elseif ($isStale) {
            $statusKey = 'stale';
            $statusLabel = '久拖未决';
        } else {
            $statusKey = 'pending';
            $statusLabel = '进行中';
        }

        $statDate = $due !== '' ? $due : ($doneDate !== '' ? $doneDate : $createdDate);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $statDate)) {
            $statDate = $today;
        }
        $statYear = (int) substr($statDate, 0, 4);
        $statMonth = (int) substr($statDate, 5, 2);

        $note = trim((string) ($row['note'] ?? ''));

        return [
            'id'              => (int) $row['id'],
            'quadrant'        => $q,
            'quadrant_name'   => self::QUADRANTS[$q]['name'],
            'text'            => (string) ($row['text'] ?? ''),
            'note'            => $note,
            'has_note'        => $note !== '',
            'is_long_term'    => $isLongTerm ? 1 : 0,
            'due_date'        => $due,
            'done'            => $done ? 1 : 0,
            'done_at'         => $doneDisplay,
            'done_date'       => $doneDate,
            'deleted_at'      => $deletedDisplay,
            'deleted_date'    => $deletedDate,
            'is_deleted'      => $isDeleted,
            'is_overdue'      => $isOverdue,
            'is_due_soon'     => $isDueSoon,
            'is_stale'        => $isStale,
            'done_ontime'     => $doneOntime,
            'done_late'       => $doneLate,
            'remain_days'     => $remainDays,
            'overdue_days'    => $overdueDays,
            'late_days'       => $lateDays,
            'age_days'        => $ageDays,
            'badge_kind'      => $badgeKind,
            'badge_text'      => $badgeText,
            'badge_title'     => $badgeTitle,
            'status_key'      => $statusKey,
            'status_label'    => $statusLabel,
            'created_at'      => $createdDisplay,
            'created_date'    => $createdDate,
            'stat_date'       => $statDate,
            'stat_year'       => $statYear,
            'stat_month'      => $statMonth,
            'stat_quarter'    => (int) ceil($statMonth / 3),
            'sort'            => (int) ($row['sort'] ?? 0),
        ];
    }

    /** 读取全部记录并按四象限归组（仅返回未软删除项） */
    public static function board(): array
    {
        $today = self::todayLocal();
        $rows = DB::all('SELECT * FROM ' . DB::t('todos') . ' WHERE deleted_at IS NULL ORDER BY quadrant ASC, done ASC, sort ASC, id ASC');
        $groups = [1 => [], 2 => [], 3 => [], 4 => []];
        foreach ($rows as $row) {
            $item = self::enrich($row, $today);
            $groups[$item['quadrant']][] = $item;
        }
        return $groups;
    }

    /** 统计概览（供前台与后台仪表盘共用，严格排除软删除记录） */
    public static function stats(?string $today = null): array
    {
        $today = $today ?: self::todayLocal();
        $rows = DB::all('SELECT * FROM ' . DB::t('todos'));
        $s = [
            'todo'          => 0,
            'todo_done'     => 0,
            'todo_pending'  => 0,
            'todo_overdue'  => 0,
            'todo_due_soon' => 0,
            'todo_stale'    => 0,
            'todo_deleted'  => 0,
        ];
        foreach ($rows as $row) {
            $item = self::enrich($row, $today);
            if ($item['is_deleted']) {
                $s['todo_deleted']++;
                continue;
            }
            $s['todo']++;
            if ($item['done']) {
                $s['todo_done']++;
            } else {
                $s['todo_pending']++;
                if ($item['is_overdue']) {
                    $s['todo_overdue']++;
                } elseif ($item['is_due_soon']) {
                    $s['todo_due_soon']++;
                }
                if ($item['is_stale']) {
                    $s['todo_stale']++;
                }
            }
        }
        return $s;
    }

    /**
     * 多维统计报表查询与动态历年汇总
     * $filters: period(all|week|month|quarter|year|same_month_past), year(int), q(string), quadrant(int 0-4), status(string)
     */
    public static function queryReport(array $filters = [], ?string $today = null): array
    {
        $today = $today ?: self::todayLocal();
        $period = (string) ($filters['period'] ?? 'all');
        if (!in_array($period, ['all', 'week', 'month', 'quarter', 'year', 'same_month_past'], true)) {
            $period = 'all';
        }
        $year = isset($filters['year']) && is_numeric($filters['year']) ? (int) $filters['year'] : 0;
        $q = trim((string) ($filters['q'] ?? ''));
        $quadrant = isset($filters['quadrant']) && is_numeric($filters['quadrant']) ? (int) $filters['quadrant'] : 0;
        if ($quadrant < 0 || $quadrant > 4) {
            $quadrant = 0;
        }
        $status = (string) ($filters['status'] ?? 'all_valid');
        if (!isset(self::STATUS_LABELS[$status])) {
            $status = 'all_valid';
        }

        $todayDt = DateTimeImmutable::createFromFormat('!Y-m-d', $today, new DateTimeZone('UTC'));
        $curYear = (int) substr($today, 0, 4);
        $curMonth = (int) substr($today, 5, 2);
        $curQuarter = (int) ceil($curMonth / 3);

        // 本周起止日期（遵循后台 week_start 设置：1=周一, 0=周日, 6=周六）
        $weekStartSetting = (int) setting('week_start', '1');
        if (!in_array($weekStartSetting, [0, 1, 6], true)) {
            $weekStartSetting = 1;
        }
        $dow = (int) $todayDt->format('w'); // 0(日)-6(六)
        $offset = ($dow - $weekStartSetting + 7) % 7;
        $weekStart = $todayDt->modify('-' . $offset . ' days')->format('Y-m-d');
        $weekEnd = $todayDt->modify('+' . (6 - $offset) . ' days')->format('Y-m-d');

        $rows = DB::all('SELECT * FROM ' . DB::t('todos') . ' ORDER BY deleted_at DESC, quadrant ASC, done ASC, sort ASC, id DESC');
        $enriched = [];
        $yearSet = [];
        foreach ($rows as $row) {
            $item = self::enrich($row, $today);
            $enriched[] = $item;
            $yearSet[$item['stat_year']] = true;
        }

        // 先按关键词与象限过滤，用于动态汇总所有真实年份
        $baseMatched = [];
        $yearlyMap = [];
        foreach ($enriched as $item) {
            if ($quadrant > 0 && $item['quadrant'] !== $quadrant) {
                continue;
            }
            if ($q !== '') {
                $hay = $item['text'] . "\n" . $item['note'];
                $hit = function_exists('mb_stripos') ? mb_stripos($hay, $q, 0, 'UTF-8') !== false : stripos($hay, $q) !== false;
                if (!$hit) {
                    continue;
                }
            }
            $baseMatched[] = $item;

            $y = $item['stat_year'];
            if (!isset($yearlyMap[$y])) {
                $yearlyMap[$y] = [
                    'year'        => $y,
                    'total'       => 0,
                    'done'        => 0,
                    'done_ontime' => 0,
                    'done_late'   => 0,
                    'pending'     => 0,
                    'overdue'     => 0,
                    'stale'       => 0,
                    'deleted'     => 0,
                    'rate'        => 0.0,
                ];
            }
            if ($item['is_deleted']) {
                $yearlyMap[$y]['deleted']++;
                continue;
            }
            $yearlyMap[$y]['total']++;
            if ($item['done']) {
                $yearlyMap[$y]['done']++;
                if ($item['done_ontime']) {
                    $yearlyMap[$y]['done_ontime']++;
                } elseif ($item['done_late']) {
                    $yearlyMap[$y]['done_late']++;
                }
            } else {
                $yearlyMap[$y]['pending']++;
                if ($item['is_overdue']) {
                    $yearlyMap[$y]['overdue']++;
                }
                if ($item['is_stale']) {
                    $yearlyMap[$y]['stale']++;
                }
            }
        }

        krsort($yearlyMap, SORT_NUMERIC);
        foreach ($yearlyMap as &$yr) {
            $yr['rate'] = $yr['total'] > 0 ? round($yr['done'] / $yr['total'] * 100, 1) : 0.0;
        }
        unset($yr);

        // 明细列表：再叠加期间、年份、状态过滤
        $items = [];
        $summary = [
            'total'       => 0,
            'done'        => 0,
            'done_ontime' => 0,
            'done_late'   => 0,
            'pending'     => 0,
            'overdue'     => 0,
            'stale'       => 0,
            'deleted'     => 0,
            'rate'        => 0.0,
        ];

        foreach ($baseMatched as $item) {
            if ($year > 0 && $item['stat_year'] !== $year) {
                continue;
            }
            if ($period === 'week' && ($item['stat_date'] < $weekStart || $item['stat_date'] > $weekEnd)) {
                continue;
            } elseif ($period === 'month' && substr($item['stat_date'], 0, 7) !== substr($today, 0, 7)) {
                continue;
            } elseif ($period === 'quarter' && ($item['stat_year'] !== $curYear || $item['stat_quarter'] !== $curQuarter)) {
                continue;
            } elseif ($period === 'year' && $item['stat_year'] !== $curYear) {
                continue;
            } elseif ($period === 'same_month_past' && ($item['stat_month'] !== $curMonth || $item['stat_year'] >= $curYear)) {
                continue;
            }

            if (!self::matchStatus($item, $status)) {
                continue;
            }

            $items[] = $item;
            if ($item['is_deleted']) {
                $summary['deleted']++;
            } else {
                $summary['total']++;
                if ($item['done']) {
                    $summary['done']++;
                    if ($item['done_ontime']) {
                        $summary['done_ontime']++;
                    } elseif ($item['done_late']) {
                        $summary['done_late']++;
                    }
                } else {
                    $summary['pending']++;
                    if ($item['is_overdue']) {
                        $summary['overdue']++;
                    }
                    if ($item['is_stale']) {
                        $summary['stale']++;
                    }
                }
            }
        }
        $summary['rate'] = $summary['total'] > 0 ? round($summary['done'] / $summary['total'] * 100, 1) : 0.0;

        $yearsAvailable = array_keys($yearSet);
        rsort($yearsAvailable, SORT_NUMERIC);

        return [
            'today'           => $today,
            'filters'         => [
                'period'   => $period,
                'year'     => $year,
                'q'        => $q,
                'quadrant' => $quadrant,
                'status'   => $status,
            ],
            'years_available' => $yearsAvailable,
            'yearly'          => array_values($yearlyMap),
            'summary'         => $summary,
            'items'           => $items,
        ];
    }

    private static function matchStatus(array $item, string $status): bool
    {
        switch ($status) {
            case 'deleted':
                return $item['is_deleted'];
            case 'done':
                return !$item['is_deleted'] && $item['done'] === 1;
            case 'done_ontime':
                return !$item['is_deleted'] && $item['done_ontime'];
            case 'done_late':
                return !$item['is_deleted'] && $item['done_late'];
            case 'pending':
                return !$item['is_deleted'] && $item['done'] === 0;
            case 'overdue':
                return !$item['is_deleted'] && $item['is_overdue'];
            case 'stale':
                return !$item['is_deleted'] && $item['is_stale'];
            case 'all_valid':
            default:
                return !$item['is_deleted'];
        }
    }
}
