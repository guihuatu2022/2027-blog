<?php
/**
 * 农历（公历 → 农历），支持 1900–2100 年
 * 首页日期由服务器直接输出，避免页面加载后再用脚本替换造成闪烁
 */
final class Lunar
{
    const INFO = [
        0x04bd8, 0x04ae0, 0x0a570, 0x054d5, 0x0d260, 0x0d950, 0x16554, 0x056a0, 0x09ad0, 0x055d2,
        0x04ae0, 0x0a5b6, 0x0a4d0, 0x0d250, 0x1d255, 0x0b540, 0x0d6a0, 0x0ada2, 0x095b0, 0x14977,
        0x04970, 0x0a4b0, 0x0b4b5, 0x06a50, 0x06d40, 0x1ab54, 0x02b60, 0x09570, 0x052f2, 0x04970,
        0x06566, 0x0d4a0, 0x0ea50, 0x06e95, 0x05ad0, 0x02b60, 0x186e3, 0x092e0, 0x1c8d7, 0x0c950,
        0x0d4a0, 0x1d8a6, 0x0b550, 0x056a0, 0x1a5b4, 0x025d0, 0x092d0, 0x0d2b2, 0x0a950, 0x0b557,
        0x06ca0, 0x0b550, 0x15355, 0x04da0, 0x0a5b0, 0x14573, 0x052b0, 0x0a9a8, 0x0e950, 0x06aa0,
        0x0aea6, 0x0ab50, 0x04b60, 0x0aae4, 0x0a570, 0x05260, 0x0f263, 0x0d950, 0x05b57, 0x056a0,
        0x096d0, 0x04dd5, 0x04ad0, 0x0a4d0, 0x0d4d4, 0x0d250, 0x0d558, 0x0b540, 0x0b6a0, 0x195a6,
        0x095b0, 0x049b0, 0x0a974, 0x0a4b0, 0x0b27a, 0x06a50, 0x06d40, 0x0af46, 0x0ab60, 0x09570,
        0x04af5, 0x04970, 0x064b0, 0x074a3, 0x0ea50, 0x06b58, 0x055c0, 0x0ab60, 0x096d5, 0x092e0,
        0x0c960, 0x0d954, 0x0d4a0, 0x0da50, 0x07552, 0x056a0, 0x0abb7, 0x025d0, 0x092d0, 0x0cab5,
        0x0a950, 0x0b4a0, 0x0baa4, 0x0ad50, 0x055d9, 0x04ba0, 0x0a5b0, 0x15176, 0x052b0, 0x0a930,
        0x07954, 0x06aa0, 0x0ad50, 0x05b52, 0x04b60, 0x0a6e6, 0x0a4e0, 0x0d260, 0x0ea65, 0x0d530,
        0x05aa0, 0x076a3, 0x096d0, 0x04afb, 0x04ad0, 0x0a4d0, 0x1d0b6, 0x0d250, 0x0d520, 0x0dd45,
        0x0b5a0, 0x056d0, 0x055b2, 0x049b0, 0x0a577, 0x0a4b0, 0x0aa50, 0x1b255, 0x06d20, 0x0ada0,
        0x14b63, 0x09370, 0x049f8, 0x04970, 0x064b0, 0x168a6, 0x0ea50, 0x06aa0, 0x1a6c4, 0x0aae0,
        0x092e0, 0x0d2e3, 0x0c960, 0x0d557, 0x0d4a0, 0x0da50, 0x05d55, 0x056a0, 0x0a6d0, 0x055d4,
        0x052d0, 0x0a9b8, 0x0a950, 0x0b4a0, 0x0b6a6, 0x0ad50, 0x055a0, 0x0aba4, 0x0a5b0, 0x052b0,
        0x0b273, 0x06930, 0x07337, 0x06aa0, 0x0ad50, 0x14b55, 0x04b60, 0x0a570, 0x054e4, 0x0d160,
        0x0e968, 0x0d520, 0x0daa0, 0x16aa6, 0x056d0, 0x04ae0, 0x0a9d4, 0x0a4d0, 0x0d150, 0x0f252,
        0x0d520,
    ];
    const GAN = ['甲', '乙', '丙', '丁', '戊', '己', '庚', '辛', '壬', '癸'];
    const ZHI = ['子', '丑', '寅', '卯', '辰', '巳', '午', '未', '申', '酉', '戌', '亥'];
    const MONTHS = ['', '正', '二', '三', '四', '五', '六', '七', '八', '九', '十', '冬', '腊'];
    const DAYS = ['', '初一', '初二', '初三', '初四', '初五', '初六', '初七', '初八', '初九', '初十',
        '十一', '十二', '十三', '十四', '十五', '十六', '十七', '十八', '十九', '二十',
        '廿一', '廿二', '廿三', '廿四', '廿五', '廿六', '廿七', '廿八', '廿九', '三十'];

    private static function leapMonth(int $y): int
    {
        return self::INFO[$y - 1900] & 0xf;
    }

    private static function leapDays(int $y): int
    {
        return self::leapMonth($y) ? ((self::INFO[$y - 1900] & 0x10000) ? 30 : 29) : 0;
    }

    private static function monthDays(int $y, int $m): int
    {
        return (self::INFO[$y - 1900] & (0x10000 >> $m)) ? 30 : 29;
    }

    private static function yearDays(int $y): int
    {
        $sum = 348;
        for ($i = 0x8000; $i > 0x8; $i >>= 1) {
            $sum += (self::INFO[$y - 1900] & $i) ? 1 : 0;
        }
        return $sum + self::leapDays($y);
    }

    /** @return array{year:int,month:int,day:int,leap:bool}|null */
    public static function fromSolar(int $y, int $m, int $d): ?array
    {
        if ($y < 1900 || $y > 2100) {
            return null;
        }
        $offset = (int) floor((gmmktime(0, 0, 0, $m, $d, $y) - gmmktime(0, 0, 0, 1, 31, 1900)) / 86400);
        if ($offset < 0) {
            return null;
        }
        $ly = 1900;
        while ($ly <= 2100 && $offset >= ($days = self::yearDays($ly))) {
            $offset -= $days;
            $ly++;
        }
        if ($ly > 2100) {
            return null;
        }
        $leap = self::leapMonth($ly);
        for ($lm = 1; $lm <= 12; $lm++) {
            $days = self::monthDays($ly, $lm);
            if ($offset < $days) {
                return ['year' => $ly, 'month' => $lm, 'day' => $offset + 1, 'leap' => false];
            }
            $offset -= $days;
            if ($lm === $leap) {
                $days = self::leapDays($ly);
                if ($offset < $days) {
                    return ['year' => $ly, 'month' => $lm, 'day' => $offset + 1, 'leap' => true];
                }
                $offset -= $days;
            }
        }
        return null;
    }

    public static function ganzhi(int $lunarYear): string
    {
        $i = $lunarYear - 4;
        return self::GAN[(($i % 10) + 10) % 10] . self::ZHI[(($i % 12) + 12) % 12];
    }

    /**
     * 首页抬头：['二零二六年', '农历 丙午年 十月十七']
     * 使用站点时区（系统设置 → 时区）的“今天”
     */
    public static function heading(?DateTime $now = null): array
    {
        $now = $now ?: new DateTime('now');
        $y = (int) $now->format('Y');
        $title = CnDate::year($y) . '年';
        $l = self::fromSolar($y, (int) $now->format('n'), (int) $now->format('j'));
        if (!$l) {
            return [$title, ''];
        }
        return [$title, '农历 ' . self::ganzhi($l['year']) . '年 ' . ($l['leap'] ? '闰' : '') . self::MONTHS[$l['month']] . '月' . self::DAYS[$l['day']]];
    }

    /**
     * 格式化为真实农历 + 阳历括号（如：丙午年十月廿八（2026年12月06日））
     * 超出 1900–2100 支持区间时安全回退公历汉字年（YYYY年mm月dd日）
     */
    public static function formatCnWithSolar(?DateTime $dt): string
    {
        if (!$dt) {
            return '';
        }
        $y = (int) $dt->format('Y');
        $m = (int) $dt->format('n');
        $d = (int) $dt->format('j');
        $solar = $dt->format('Y年m月d日');
        $l = self::fromSolar($y, $m, $d);
        if (!$l) {
            return CnDate::year($y) . '年（' . $solar . '）';
        }
        return self::ganzhi($l['year']) . '年' . ($l['leap'] ? '闰' : '') . self::MONTHS[$l['month']] . '月' . self::DAYS[$l['day']] . '（' . $solar . '）';
    }
}
