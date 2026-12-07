<?php
/**
 * 时间处理：数据库统一存 UTC，显示时按站点时区与日期格式转换
 */
final class Time
{
    /** 日期格式选项：设置值 => [PHP 格式, 显示名] */
    public static function dateFormats(): array
    {
        return [
            'Y-m-d'    => 'YYYY-MM-DD (2024-05-20)',
            'Y年m月d日' => 'YYYY年MM月DD日 (2024年05月20日)',
            'm/d/Y'    => 'MM/DD/YYYY (05/20/2024)',
            'd/m/Y'    => 'DD/MM/YYYY (20/05/2024)',
        ];
    }

    public static function timeFormats(): array
    {
        return ['H:i' => '24小时制 (14:30)', 'h:i A' => '12小时制 (02:30 PM)'];
    }

    /** 常用时区（下拉框） */
    public static function zones(): array
    {
        return [
            'Asia/Shanghai'       => 'Asia/Shanghai (UTC+8) 北京时间',
            'Asia/Hong_Kong'      => 'Asia/Hong_Kong (UTC+8) 香港',
            'Asia/Taipei'         => 'Asia/Taipei (UTC+8) 台北',
            'Asia/Singapore'      => 'Asia/Singapore (UTC+8) 新加坡',
            'Asia/Tokyo'          => 'Asia/Tokyo (UTC+9) 东京时间',
            'UTC'                 => 'UTC 协调世界时',
            'Europe/London'       => 'Europe/London 伦敦时间',
            'Europe/Berlin'       => 'Europe/Berlin 柏林时间',
            'America/New_York'    => 'America/New_York 纽约时间',
            'America/Los_Angeles' => 'America/Los_Angeles 洛杉矶时间',
            'Australia/Sydney'    => 'Australia/Sydney 悉尼时间',
        ];
    }

    /** UTC 字符串 → 站点时区的 DateTime */
    public static function local(?string $utc): ?DateTime
    {
        if ($utc === null || $utc === '') {
            return null;
        }
        try {
            $dt = new DateTime($utc, new DateTimeZone('UTC'));
        } catch (Exception $e) {
            return null;
        }
        $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
        return $dt;
    }

    /** 站点时区的 “Y-m-d H:i” → UTC 字符串 */
    public static function toUtc(string $local): ?string
    {
        $local = trim($local);
        if ($local === '') {
            return null;
        }
        try {
            $dt = new DateTime($local, new DateTimeZone(date_default_timezone_get()));
        } catch (Exception $e) {
            return null;
        }
        $dt->setTimezone(new DateTimeZone('UTC'));
        return $dt->format('Y-m-d H:i:s');
    }

    public static function date(?string $utc, bool $withTime = false): string
    {
        $dt = self::local($utc);
        if (!$dt) {
            return '';
        }
        $fmt = (string) setting('date_format', 'Y-m-d');
        if (!isset(self::dateFormats()[$fmt])) {
            $fmt = 'Y-m-d';
        }
        if ($withTime) {
            $tf = (string) setting('time_format', 'H:i');
            $fmt .= ' ' . (isset(self::timeFormats()[$tf]) ? $tf : 'H:i');
        }
        return $dt->format($fmt);
    }

    /** 2024.05.20 样式（卡片上用） */
    public static function dot(?string $utc): string
    {
        $dt = self::local($utc);
        return $dt ? $dt->format('Y.m.d') : '';
    }

    /** 2024年5月20日 辰时 */
    public static function cn(?string $utc): string
    {
        $dt = self::local($utc);
        if (!$dt) {
            return '';
        }
        return $dt->format('Y') . '年' . (int) $dt->format('n') . '月' . (int) $dt->format('j') . '日 '
            . CnDate::shichen((int) $dt->format('G')) . '时';
    }

    /** 相对时间：刚刚 / 3 分钟前 / 2 天前，超过 30 天显示日期 */
    public static function ago(?string $utc): string
    {
        $dt = self::local($utc);
        if (!$dt) {
            return '';
        }
        $diff = time() - $dt->getTimestamp();
        if ($diff < 60) {
            return '刚刚';
        }
        if ($diff < 3600) {
            return intdiv($diff, 60) . ' 分钟前';
        }
        if ($diff < 86400) {
            return intdiv($diff, 3600) . ' 小时前';
        }
        if ($diff < 86400 * 30) {
            return intdiv($diff, 86400) . ' 天前';
        }
        return self::date($utc);
    }

    /** 推断老站点的真实安装时间（UTC Y-m-d H:i:s），仅取建站记录，不取文章/相片等历史内容时间 */
    public static function detectInstalledAt(): string
    {
        $candidates = [];
        try {
            $uMin = DB::val('SELECT MIN(created_at) FROM ' . DB::t('users') . " WHERE created_at IS NOT NULL AND created_at <> ''");
            if (is_string($uMin) && trim($uMin) !== '') {
                $dt = self::parseInstalledUtc(trim($uMin));
                if ($dt) {
                    $candidates[] = $dt->getTimestamp();
                }
            }
            $sMin = DB::val('SELECT MIN(created_at) FROM ' . DB::t('storages') . " WHERE created_at IS NOT NULL AND created_at <> ''");
            if (is_string($sMin) && trim($sMin) !== '') {
                $dt = self::parseInstalledUtc(trim($sMin));
                if ($dt) {
                    $candidates[] = $dt->getTimestamp();
                }
            }
        } catch (Throwable $e) {
            // 数据库未就绪时继续尝试 install.lock
        }

        $lockFile = defined('SY_DATA') ? SY_DATA . '/install.lock' : '';
        if ($lockFile !== '' && is_file($lockFile)) {
            $rawLock = trim((string) @file_get_contents($lockFile));
            if ($rawLock !== '') {
                $dt = self::parseInstalledUtc($rawLock);
                if ($dt) {
                    $candidates[] = $dt->getTimestamp();
                }
            } else {
                $mtime = @filemtime($lockFile);
                if (is_int($mtime) && $mtime > 0) {
                    $candidates[] = $mtime;
                }
            }
        }

        $candidates = array_values(array_filter($candidates, static function ($ts) {
            return is_int($ts) && $ts > 0;
        }));
        return $candidates ? gmdate('Y-m-d H:i:s', min($candidates)) : now();
    }

    /** 读取安装时间（UTC 格式或 YYYY-MM-DD）；若老库尚未记录则自动回填到 settings */
    public static function ensureInstalledAt(): string
    {
        $raw = trim((string) Settings::get('installed_at', ''));
        if ($raw !== '' && self::parseInstalledLocalDate($raw) !== null) {
            return $raw;
        }
        $detected = self::detectInstalledAt();
        try {
            Settings::set('installed_at', $detected);
        } catch (Throwable $e) {
            // 只读或尚未安装时仅返回推断值
        }
        return $detected;
    }

    /** 按站点时区自然日计算：安装当天为第 1 天 */
    public static function runningDays(?string $todayOverride = null): int
    {
        $startLocal = self::parseInstalledLocalDate(self::ensureInstalledAt());
        if (!$startLocal) {
            return 1;
        }
        $tz = new DateTimeZone(date_default_timezone_get());
        try {
            $nowDt = $todayOverride !== null ? new DateTimeImmutable($todayOverride, $tz) : new DateTimeImmutable('now', $tz);
        } catch (Exception $e) {
            $nowDt = new DateTimeImmutable('now', $tz);
        }
        $todayLocal = new DateTimeImmutable($nowDt->format('Y-m-d') . ' 00:00:00', $tz);
        if ($todayLocal <= $startLocal) {
            return 1;
        }
        return (int) $startLocal->diff($todayLocal)->days + 1;
    }

    private static function parseInstalledUtc(string $raw): ?DateTimeImmutable
    {
        try {
            $dt = new DateTimeImmutable($raw, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception $e) {
            return null;
        }
    }

    private static function parseInstalledLocalDate(string $raw): ?DateTimeImmutable
    {
        $tz = new DateTimeZone(date_default_timezone_get());
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            try {
                return new DateTimeImmutable($raw . ' 00:00:00', $tz);
            } catch (Exception $e) {
                return null;
            }
        }
        $dt = self::parseInstalledUtc($raw);
        if (!$dt) {
            return null;
        }
        $local = $dt->setTimezone($tz);
        return new DateTimeImmutable($local->format('Y-m-d') . ' 00:00:00', $tz);
    }
}
