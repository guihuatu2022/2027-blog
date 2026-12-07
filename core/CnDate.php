<?php
/**
 * 中文日期：年份汉字、干支、月份与时令、日子、时辰、卷号、大写页码
 */
final class CnDate
{
    const DIGITS = ['零', '一', '二', '三', '四', '五', '六', '七', '八', '九'];
    const GAN = ['甲', '乙', '丙', '丁', '戊', '己', '庚', '辛', '壬', '癸'];
    const ZHI = ['子', '丑', '寅', '卯', '辰', '巳', '午', '未', '申', '酉', '戌', '亥'];
    const MONTHS = [1 => '一月', '二月', '三月', '四月', '五月', '六月', '七月', '八月', '九月', '十月', '十一月', '腊月'];
    const SEASONS = [1 => '孟春', '仲春', '季春', '孟夏', '仲夏', '季夏', '孟秋', '仲秋', '季秋', '孟冬', '仲冬', '季冬'];
    const CAPS = ['', '壹', '贰', '叁', '肆', '伍', '陆', '柒', '捌', '玖', '拾'];

    /** 2024 → 二零二四 */
    public static function year(int $y): string
    {
        $out = '';
        foreach (str_split((string) $y) as $d) {
            $out .= self::DIGITS[(int) $d];
        }
        return $out;
    }

    /** 2024 → 甲辰 */
    public static function ganzhi(int $y): string
    {
        $i = $y - 4;
        return self::GAN[(($i % 10) + 10) % 10] . self::ZHI[(($i % 12) + 12) % 12];
    }

    public static function month(int $m): string
    {
        return self::MONTHS[$m] ?? '';
    }

    /** 5 → 五月 · 仲夏 */
    public static function monthSeason(int $m): string
    {
        return self::month($m) . ' · ' . (self::SEASONS[$m] ?? '');
    }

    /** 1–31 → 初一 … 三十、卅一 */
    public static function day(int $d): string
    {
        if ($d <= 10) {
            return '初' . ($d === 10 ? '十' : self::DIGITS[$d]);
        }
        if ($d < 20) {
            return '十' . self::DIGITS[$d - 10];
        }
        if ($d === 20) {
            return '二十';
        }
        if ($d < 30) {
            return '廿' . self::DIGITS[$d - 20];
        }
        return $d === 30 ? '三十' : '卅' . self::DIGITS[$d - 30];
    }

    /** 小时 → 时辰（子时为 23–1 点） */
    public static function shichen(int $hour): string
    {
        return self::ZHI[(int) floor((($hour + 1) % 24) / 2)];
    }

    /** 小时 → 完整时辰说明（如：亥时（21:00–23:00）· 21:30） */
    public static function shichenTitle(int $hour, string $exactTime = ''): string
    {
        $idx = (int) floor((($hour + 1) % 24) / 2);
        $start = ($idx * 2 + 23) % 24;
        $end = ($start + 2) % 24;
        $title = self::ZHI[$idx] . '时（' . sprintf('%02d:00–%02d:00', $start, $end) . '）';
        return $exactTime !== '' ? $title . ' · ' . $exactTime : $title;
    }

    /** 1–99 → 一、十二、二十三（卷号用） */
    public static function number(int $n): string
    {
        if ($n < 10) {
            return self::DIGITS[$n];
        }
        if ($n < 20) {
            return '十' . ($n % 10 ? self::DIGITS[$n % 10] : '');
        }
        if ($n < 100) {
            return self::DIGITS[intdiv($n, 10)] . '十' . ($n % 10 ? self::DIGITS[$n % 10] : '');
        }
        return (string) $n;
    }

    /** 页码：1 → 【 壹 】，超过十用阿拉伯数字 */
    public static function page(int $n): string
    {
        return '【 ' . ($n <= 10 ? self::CAPS[$n] : (string) $n) . ' 】';
    }

    /**
     * 根据全部有效年份生成固定卷号表：最早年份为卷一（1），依次连续递增
     * @param int[] $years 年份列表（任意顺序，自动去重并忽略非正年份）
     * @return array<int, int> [年份 => 卷号]
     */
    public static function volumeMap(array $years): array
    {
        $years = array_values(array_unique(array_filter(array_map('intval', $years), function ($y) {
            return $y > 0;
        })));
        sort($years, SORT_NUMERIC);
        $map = [];
        foreach ($years as $i => $y) {
            $map[$y] = $i + 1;
        }
        return $map;
    }

    /** 卷号标签：1 → 卷一 */
    public static function volume(int $n): string
    {
        return '卷' . self::number(max(1, $n));
    }
}
