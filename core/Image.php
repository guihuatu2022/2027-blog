<?php
/**
 * 图片处理：WebP 转换、缩略图（GD 或 Imagick）、EXIF 读取、自动转正方向
 */
final class Image
{
    const MAX_GD_PIXELS = 40000000;

    /** 生成 .webp 缩略图到临时文件，返回路径；不支持时返回 null（前台直接用原图） */
    public static function thumb(string $src, int $max = 600): ?string
    {
        $info = @getimagesize($src);
        if (!$info) {
            return null;
        }
        list($w, $h) = $info;
        $type = (int) $info[2];
        $orient = self::orientation($src);
        $out = StoragePath::tempFile('sythumb');
        if (extension_loaded('imagick')) {
            try {
                $im = new Imagick($src . '[0]');
                if ($im->queryFormats('WEBP')) {
                    $im->autoOrient();
                    $im->thumbnailImage($max, $max, true);
                    $im->setImageFormat('webp');
                    $im->setImageCompressionQuality(82);
                    $im->stripImage();
                    $im->writeImage($out);
                    $im->clear();
                    return $out;
                }
                $im->clear();
            } catch (Throwable $e) {
                App::log('Imagick 缩略图失败：' . $e->getMessage());
            }
        }
        if (!extension_loaded('gd') || !function_exists('imagewebp')) {
            @unlink($out);
            return null;
        }
        if ($w <= 0 || $h <= 0 || $w * $h > self::maxGdPixels()) {
            @unlink($out);
            return null;
        }
        $img = self::gdCreateFrom($src, $type);
        if (!$img) {
            @unlink($out);
            return null;
        }
        self::gdPrepareTrueColorAlpha($img);
        $img = self::gdOrient($img, $orient, $w, $h);
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $ok = @imagewebp($dst, $out, 82);
        imagedestroy($img);
        imagedestroy($dst);
        if (!$ok || !is_file($out) || (int) @filesize($out) <= 0) {
            @unlink($out);
            return null;
        }
        return $out;
    }

    /**
     * 将普通静态图片转换为 .webp 临时文件；跳过或降级时返回 null
     * - 本身已是 WebP、动态 GIF / 动画 WebP、超像素限制或 GD 无法解码时返回 null
     * - 转码前自动按 EXIF Orientation 转正并保留 Alpha 透明通道
     * - 若转换后体积不小于原图，自动删除临时文件并返回 null
     */
    public static function toWebp(string $src, int $quality = 85): ?string
    {
        $quality = max(1, min(100, $quality));
        $info = @getimagesize($src);
        if (!$info) {
            return null;
        }
        list($w, $h) = $info;
        $type = (int) $info[2];
        if ($type === IMAGETYPE_WEBP) {
            return null;
        }
        if ($type === IMAGETYPE_GIF && self::isAnimatedGif($src)) {
            return null;
        }

        $orient = self::orientation($src);
        $srcSize = @filesize($src);
        $out = StoragePath::tempFile('sywebp');
        $done = false;

        if (extension_loaded('imagick')) {
            $im = null;
            try {
                $im = new Imagick();
                if ($im->queryFormats('WEBP')) {
                    $im->readImage($src);
                    if ($im->getNumberImages() > 1) {
                        $im->clear();
                        @unlink($out);
                        return null;
                    }
                    $im->autoOrient();
                    $im->setImageFormat('webp');
                    $im->setImageCompressionQuality($quality);
                    $im->stripImage();
                    $done = (bool) $im->writeImage($out);
                }
            } catch (Throwable $e) {
                $done = false;
                App::log('Imagick 转 WebP 失败，尝试 GD 兜底：' . $e->getMessage());
            } finally {
                if ($im instanceof Imagick) {
                    try {
                        $im->clear();
                    } catch (Throwable $e) {
                    }
                }
            }
        }

        if (!$done) {
            if (!extension_loaded('gd') || !function_exists('imagewebp')) {
                @unlink($out);
                return null;
            }
            if ($w <= 0 || $h <= 0 || $w * $h > self::maxGdPixels()) {
                @unlink($out);
                return null;
            }
            $img = self::gdCreateFrom($src, $type);
            if (!$img) {
                @unlink($out);
                return null;
            }
            self::gdPrepareTrueColorAlpha($img);
            $img = self::gdOrient($img, $orient, $w, $h);
            $done = $img && @imagewebp($img, $out, $quality);
            if ($img) {
                imagedestroy($img);
            }
        }

        $outSize = $done ? @filesize($out) : false;
        if (!$done || $outSize === false || $outSize <= 0 || ($srcSize !== false && $srcSize > 0 && $outSize >= $srcSize)) {
            @unlink($out);
            return null;
        }
        return $out;
    }

    /** 将安全文件名后缀替换为 .webp */
    public static function webpFilename(string $name): string
    {
        $safe = StoragePath::filename($name);
        $base = pathinfo($safe, PATHINFO_FILENAME);
        return ($base !== '' ? $base : 'image') . '.webp';
    }

    /** 检测是否为多帧动态 GIF（流式解析块结构，避免大文件整块读入或图像数据误判） */
    public static function isAnimatedGif(string $src): bool
    {
        $fp = @fopen($src, 'rb');
        if (!$fp) {
            return false;
        }
        try {
            $hdr = fread($fp, 6);
            if ($hdr !== 'GIF87a' && $hdr !== 'GIF89a') {
                return false;
            }
            $lsd = fread($fp, 7);
            if (strlen($lsd) < 7) {
                return false;
            }
            $packed = ord($lsd[4]);
            if (($packed & 0x80) !== 0) {
                $gctSize = 3 * (1 << (($packed & 0x07) + 1));
                fseek($fp, $gctSize, SEEK_CUR);
            }
            $skipSubBlocks = static function ($stream): void {
                while (!feof($stream)) {
                    $lenByte = fread($stream, 1);
                    if ($lenByte === false || $lenByte === '') {
                        break;
                    }
                    $len = ord($lenByte);
                    if ($len === 0) {
                        break;
                    }
                    fseek($stream, $len, SEEK_CUR);
                }
            };
            $frames = 0;
            while (!feof($fp)) {
                $b = fread($fp, 1);
                if ($b === false || $b === '') {
                    break;
                }
                $code = ord($b);
                if ($code === 0x3B) {
                    break;
                }
                if ($code === 0x21) {
                    if (fread($fp, 1) === false) {
                        break;
                    }
                    $skipSubBlocks($fp);
                    continue;
                }
                if ($code === 0x2C) {
                    $frames++;
                    if ($frames > 1) {
                        return true;
                    }
                    $desc = fread($fp, 9);
                    if (strlen($desc) < 9) {
                        break;
                    }
                    $ipacked = ord($desc[8]);
                    if (($ipacked & 0x80) !== 0) {
                        $lctSize = 3 * (1 << (($ipacked & 0x07) + 1));
                        fseek($fp, $lctSize, SEEK_CUR);
                    }
                    if (fread($fp, 1) === false) {
                        break;
                    }
                    $skipSubBlocks($fp);
                    continue;
                }
                break;
            }
            return false;
        } finally {
            fclose($fp);
        }
    }

    /** 结合 4000 万像素硬上限与当前 PHP memory_limit 估算 GD 安全像素阈值 */
    private static function maxGdPixels(): int
    {
        $limit = self::parseIniBytes((string) ini_get('memory_limit'));
        if ($limit <= 0) {
            return self::MAX_GD_PIXELS;
        }
        $reserve = 16 * 1024 * 1024;
        $avail = $limit - memory_get_usage(true) - $reserve;
        if ($avail <= 0) {
            return 0;
        }
        return min(self::MAX_GD_PIXELS, (int) floor($avail / 10));
    }

    private static function parseIniBytes(string $val): int
    {
        $val = trim($val);
        if ($val === '' || $val === '-1') {
            return -1;
        }
        $n = (int) $val;
        switch (strtolower(substr($val, -1))) {
            case 'g':
                $n *= 1024;
                // no break
            case 'm':
                $n *= 1024;
                // no break
            case 'k':
                $n *= 1024;
        }
        return $n;
    }

    private static function gdCreateFrom(string $src, int $type)
    {
        switch ($type) {
            case IMAGETYPE_JPEG:
                return @imagecreatefromjpeg($src);
            case IMAGETYPE_PNG:
                return @imagecreatefrompng($src);
            case IMAGETYPE_GIF:
                return @imagecreatefromgif($src);
            case IMAGETYPE_WEBP:
                return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false;
            case IMAGETYPE_BMP:
                return function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($src) : false;
        }
        return false;
    }

    private static function gdPrepareTrueColorAlpha($img): void
    {
        if (!imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        imagealphablending($img, false);
        imagesavealpha($img, true);
    }

    private static function gdOrient($img, int $orient, int &$w, int &$h)
    {
        if (!$img || $orient <= 1 || $orient > 8) {
            return $img;
        }
        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        $rotate = static function ($im, float $angle) use ($transparent) {
            $rot = @imagerotate($im, $angle, $transparent);
            if ($rot) {
                imagedestroy($im);
                imagealphablending($rot, false);
                imagesavealpha($rot, true);
                return $rot;
            }
            return $im;
        };
        switch ($orient) {
            case 2:
                imageflip($img, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $img = $rotate($img, 180);
                break;
            case 4:
                imageflip($img, IMG_FLIP_VERTICAL);
                break;
            case 5:
                $img = $rotate($img, -90);
                imageflip($img, IMG_FLIP_HORIZONTAL);
                break;
            case 6:
                $img = $rotate($img, -90);
                break;
            case 7:
                $img = $rotate($img, 90);
                imageflip($img, IMG_FLIP_HORIZONTAL);
                break;
            case 8:
                $img = $rotate($img, 90);
                break;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        return $img;
    }

    /** 宽、高（已考虑方向） */
    public static function size(string $src): array
    {
        $info = @getimagesize($src);
        if (!$info) {
            return [0, 0];
        }
        return in_array(self::orientation($src), [5, 6, 7, 8], true) ? [$info[1], $info[0]] : [$info[0], $info[1]];
    }

    private static function orientation(string $src): int
    {
        if (function_exists('exif_read_data')) {
            $e = @exif_read_data($src);
            if (is_array($e) && !empty($e['Orientation'])) {
                return (int) $e['Orientation'];
            }
        }
        if (extension_loaded('imagick')) {
            try {
                $im = new Imagick();
                $im->pingImage($src);
                $o = (int) $im->getImageOrientation();
                if ($o <= 1) {
                    $prop = $im->getImageProperty('exif:Orientation');
                    if (is_string($prop) && is_numeric(trim($prop))) {
                        $o = (int) trim($prop);
                    }
                }
                $im->clear();
                if ($o >= 1 && $o <= 8) {
                    return $o;
                }
            } catch (Throwable $e) {
            }
        }
        $raw = self::readJpegExifRaw($src);
        return (int) ($raw['orientation'] ?? 1);
    }

    /**
     * 读取 EXIF：相机、镜头、光圈、快门、ISO、焦距、拍摄时间
     * 优先 exif_read_data()，缺失或格式不支持时自动降级到 Imagick 与纯 PHP JPEG EXIF 解析
     * @return array
     */
    public static function exif(string $src): array
    {
        if (function_exists('exif_read_data')) {
            $out = self::readExifViaExtension($src);
            if ($out) {
                return $out;
            }
        }
        if (extension_loaded('imagick')) {
            $out = self::readExifViaImagick($src);
            if ($out) {
                return $out;
            }
        }
        $raw = self::readJpegExifRaw($src);
        return !empty($raw['fields']) ? self::formatExifFields($raw['fields']) : [];
    }

    private static function readExifViaExtension(string $src): array
    {
        $e = @exif_read_data($src, 'ANY_TAG', true);
        if (!is_array($e)) {
            return [];
        }
        $get = static function (string $sec, string $k) use ($e) {
            return $e[$sec][$k] ?? null;
        };
        $getAny = static function (array $pairs) use ($get) {
            foreach ($pairs as $pair) {
                $val = $get($pair[0], $pair[1]);
                if ($val !== null && $val !== '') {
                    return $val;
                }
            }
            return null;
        };
        return self::formatExifFields([
            'make'         => $getAny([['IFD0', 'Make'], ['EXIF', 'Make']]),
            'model'        => $getAny([['IFD0', 'Model'], ['EXIF', 'Model']]),
            'lens'         => $getAny([['EXIF', 'UndefinedTag:0xA434'], ['EXIF', 'LensModel'], ['IFD0', 'LensModel']]),
            'fnumber'      => $getAny([['EXIF', 'FNumber'], ['COMPUTED', 'ApertureFNumber']]),
            'aperture_val' => $get('EXIF', 'ApertureValue'),
            'exposure'     => $get('EXIF', 'ExposureTime'),
            'shutter_val'  => $get('EXIF', 'ShutterSpeedValue'),
            'iso'          => $getAny([['EXIF', 'ISOSpeedRatings'], ['EXIF', 'PhotographicSensitivity'], ['EXIF', 'ISOSpeed']]),
            'focal'        => $get('EXIF', 'FocalLength'),
            'taken'        => $getAny([['EXIF', 'DateTimeOriginal'], ['EXIF', 'DateTimeDigitized'], ['IFD0', 'DateTime']]),
        ]);
    }

    private static function readExifViaImagick(string $src): array
    {
        $im = null;
        try {
            $im = new Imagick();
            try {
                $im->pingImage($src);
                $props = $im->getImageProperties('exif:*');
            } catch (Throwable $e) {
                $props = [];
            }
            if (!$props) {
                $im->clear();
                $im->readImage($src . '[0]');
                $props = $im->getImageProperties('exif:*');
            }
            if (!is_array($props) || !$props) {
                return [];
            }
            $pick = static function (array $keys) use ($props) {
                foreach ($keys as $k) {
                    if (isset($props[$k]) && trim((string) $props[$k]) !== '') {
                        return $props[$k];
                    }
                }
                return null;
            };
            return self::formatExifFields([
                'make'         => $pick(['exif:Make']),
                'model'        => $pick(['exif:Model']),
                'lens'         => $pick(['exif:LensModel', 'exif:UndefinedTag:0xA434', 'exif:Lens']),
                'fnumber'      => $pick(['exif:FNumber']),
                'aperture_val' => $pick(['exif:ApertureValue']),
                'exposure'     => $pick(['exif:ExposureTime']),
                'shutter_val'  => $pick(['exif:ShutterSpeedValue']),
                'iso'          => $pick(['exif:ISOSpeedRatings', 'exif:PhotographicSensitivity', 'exif:ISOSpeed', 'exif:ISO']),
                'focal'        => $pick(['exif:FocalLength', 'exif:FocalLengthIn35mmFilm']),
                'taken'        => $pick(['exif:DateTimeOriginal', 'exif:DateTimeDigitized', 'exif:DateTime']),
            ]);
        } catch (Throwable $e) {
            return [];
        } finally {
            if ($im instanceof Imagick) {
                try {
                    $im->clear();
                } catch (Throwable $e) {
                }
            }
        }
    }

    private static function formatExifFields(array $raw): array
    {
        $frac = static function ($v): ?float {
            if (is_array($v)) {
                $v = reset($v);
            }
            if ($v === null || $v === '') {
                return null;
            }
            if (is_numeric($v)) {
                return (float) $v;
            }
            if (!is_string($v)) {
                return null;
            }
            $s = trim($v);
            if (preg_match('/^([+-]?\d+(?:\.\d+)?)\s*\/\s*([+-]?\d+(?:\.\d+)?)$/', $s, $m)) {
                $b = (float) $m[2];
                return $b != 0.0 ? (float) $m[1] / $b : null;
            }
            if (preg_match('/^f\/\s*(\d+(?:\.\d+)?)$/i', $s, $m)) {
                return (float) $m[1];
            }
            return null;
        };

        $out = [];
        $make = trim((string) ($raw['make'] ?? ''));
        $model = trim((string) ($raw['model'] ?? ''));
        if ($model !== '') {
            $out['camera'] = ($make === '' || stripos($model, $make) === 0) ? $model : ($make . ' ' . $model);
        } elseif ($make !== '') {
            $out['camera'] = $make;
        }

        $lens = trim((string) ($raw['lens'] ?? ''));
        if ($lens !== '') {
            $out['lens'] = $lens;
        }

        $f = $frac($raw['fnumber'] ?? null);
        if (($f === null || $f <= 0) && ($av = $frac($raw['aperture_val'] ?? null)) !== null) {
            $f = pow(2, $av / 2);
        }
        if ($f !== null && $f > 0 && $f < 128) {
            $out['aperture'] = 'f/' . rtrim(rtrim(number_format($f, 1, '.', ''), '0'), '.');
        }

        $t = $frac($raw['exposure'] ?? null);
        if (($t === null || $t <= 0) && ($sv = $frac($raw['shutter_val'] ?? null)) !== null) {
            $t = pow(2, -$sv);
        }
        if ($t !== null && $t > 0) {
            $out['shutter'] = $t >= 1
                ? rtrim(rtrim(number_format($t, 1, '.', ''), '0'), '.') . 's'
                : '1/' . max(1, (int) round(1 / $t)) . 's';
        }

        $iso = $raw['iso'] ?? null;
        if (is_array($iso)) {
            $iso = reset($iso);
        }
        if ($iso !== null && $iso !== '') {
            $isoStr = trim((string) $iso);
            if (preg_match('/\b(\d{2,6})\b/', $isoStr, $m) && (int) $m[1] > 0) {
                $out['iso'] = (string) (int) $m[1];
            } elseif (ctype_digit($isoStr) && (int) $isoStr > 0) {
                $out['iso'] = (string) (int) $isoStr;
            }
        }

        $fl = $frac($raw['focal'] ?? null);
        if ($fl !== null && $fl > 0 && $fl < 10000) {
            $out['focal'] = (int) round($fl) . 'mm';
        }

        $dt = trim((string) ($raw['taken'] ?? ''));
        if ($dt !== '' && preg_match('/^(\d{4})[:\-](\d{2})[:\-](\d{2})[ T](\d{2}):(\d{2})/', $dt, $m)) {
            if ($m[1] !== '0000') {
                $out['taken'] = "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}";
            }
        }

        return array_map(static function ($v) {
            return mb_substr(preg_replace('/[\x00-\x1f]/', '', (string) $v), 0, 80);
        }, $out);
    }

    private static function hasJpegGps(string $src): bool
    {
        if (function_exists('exif_read_data')) {
            $origExif = @exif_read_data($src, 'ANY_TAG', true);
            return is_array($origExif) && !empty($origExif['GPS']);
        }
        if (extension_loaded('imagick')) {
            $im = null;
            try {
                $im = new Imagick();
                $im->pingImage($src);
                $gps = $im->getImageProperties('exif:GPS*');
                if (is_array($gps) && !empty($gps)) {
                    return true;
                }
            } catch (Throwable $e) {
            } finally {
                if ($im instanceof Imagick) {
                    try {
                        $im->clear();
                    } catch (Throwable $e) {
                    }
                }
            }
        }
        $raw = self::readJpegExifRaw($src);
        return !empty($raw['has_gps']);
    }

    /** 纯 PHP 解析 JPEG APP1 TIFF/EXIF 元数据（无 exif/imagick 扩展时兜底） */
    private static function readJpegExifRaw(string $src): array
    {
        $fp = @fopen($src, 'rb');
        if (!$fp) {
            return [];
        }
        $sig = fread($fp, 2);
        if ($sig !== "\xFF\xD8") {
            fclose($fp);
            return [];
        }
        $tiff = null;
        $scanned = 0;
        while (!feof($fp) && $scanned < 64) {
            $b = fread($fp, 1);
            if ($b === false || $b === '') {
                break;
            }
            if (ord($b) !== 0xFF) {
                break;
            }
            do {
                $m = fread($fp, 1);
                if ($m === false || $m === '') {
                    break 2;
                }
                $marker = ord($m);
            } while ($marker === 0xFF);

            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }
            if ($marker === 0x00 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                continue;
            }
            $lenRaw = fread($fp, 2);
            if (strlen($lenRaw) < 2) {
                break;
            }
            $segLen = unpack('nlen', $lenRaw)['len'];
            if ($segLen < 2 || $segLen > 1048576) {
                break;
            }
            $rem = $segLen - 2;
            if ($marker === 0xE1 && $rem >= 14) {
                $payload = $rem > 0 ? fread($fp, $rem) : '';
                if (strlen($payload) === $rem && substr($payload, 0, 6) === "Exif\x00\x00") {
                    $tiff = substr($payload, 6);
                    break;
                }
            } elseif ($rem > 0) {
                fseek($fp, $rem, SEEK_CUR);
            }
            $scanned++;
        }
        fclose($fp);
        if ($tiff === null || strlen($tiff) < 8) {
            return [];
        }

        $bo = substr($tiff, 0, 2);
        if ($bo !== 'II' && $bo !== 'MM') {
            return [];
        }
        $le = $bo === 'II';
        $u16 = $le ? 'v' : 'n';
        $u32 = $le ? 'V' : 'N';
        if (unpack($u16, substr($tiff, 2, 2))[1] !== 42) {
            return [];
        }

        $tlen = strlen($tiff);
        $typeSizes = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 7 => 1, 9 => 4, 10 => 8];
        $readIfd = static function (int $off) use ($tiff, $tlen, $u16, $u32, $typeSizes): array {
            if ($off < 8 || $off + 2 > $tlen) {
                return [];
            }
            $n = unpack($u16, substr($tiff, $off, 2))[1];
            if ($n > 500 || $off + 2 + $n * 12 > $tlen) {
                return [];
            }
            $tags = [];
            for ($i = 0; $i < $n; $i++) {
                $ep = $off + 2 + $i * 12;
                $tag = unpack($u16, substr($tiff, $ep, 2))[1];
                $type = unpack($u16, substr($tiff, $ep + 2, 2))[1];
                $count = unpack($u32, substr($tiff, $ep + 4, 4))[1];
                $unit = $typeSizes[$type] ?? 0;
                if ($unit === 0 || $count === 0 || $count > 65536) {
                    continue;
                }
                $bytes = $unit * $count;
                if ($bytes <= 4) {
                    $raw = substr($tiff, $ep + 8, $bytes);
                } else {
                    $valOff = unpack($u32, substr($tiff, $ep + 8, 4))[1];
                    if ($valOff < 8 || $valOff + $bytes > $tlen) {
                        continue;
                    }
                    $raw = substr($tiff, $valOff, $bytes);
                }
                if ($type === 2) {
                    $tags[$tag] = trim(rtrim($raw, "\x00"));
                } elseif ($type === 3) {
                    $tags[$tag] = unpack($u16, substr($raw, 0, 2))[1];
                } elseif ($type === 4) {
                    $tags[$tag] = unpack($u32, substr($raw, 0, 4))[1];
                } elseif ($type === 5 && strlen($raw) >= 8) {
                    $num = unpack($u32, substr($raw, 0, 4))[1];
                    $den = unpack($u32, substr($raw, 4, 4))[1];
                    $tags[$tag] = $num . '/' . $den;
                } elseif ($type === 9) {
                    $v = unpack($u32, substr($raw, 0, 4))[1];
                    $tags[$tag] = $v >= 0x80000000 ? $v - 0x100000000 : $v;
                } elseif ($type === 10 && strlen($raw) >= 8) {
                    $num = unpack($u32, substr($raw, 0, 4))[1];
                    $den = unpack($u32, substr($raw, 4, 4))[1];
                    if ($num >= 0x80000000) {
                        $num -= 0x100000000;
                    }
                    if ($den >= 0x80000000) {
                        $den -= 0x100000000;
                    }
                    $tags[$tag] = $num . '/' . $den;
                }
            }
            return $tags;
        };

        $ifd0Off = unpack($u32, substr($tiff, 4, 4))[1];
        $ifd0 = $readIfd($ifd0Off);
        $exif = isset($ifd0[0x8769]) ? $readIfd((int) $ifd0[0x8769]) : [];
        $hasGps = isset($ifd0[0x8825]) && (int) $ifd0[0x8825] >= 8;

        return [
            'orientation' => (int) ($ifd0[0x0112] ?? 1),
            'has_gps'     => $hasGps,
            'fields'      => [
                'make'         => $ifd0[0x010F] ?? null,
                'model'        => $ifd0[0x0110] ?? null,
                'lens'         => $exif[0xA434] ?? null,
                'fnumber'      => $exif[0x829D] ?? null,
                'aperture_val' => $exif[0x9202] ?? null,
                'exposure'     => $exif[0x829A] ?? null,
                'shutter_val'  => $exif[0x9201] ?? null,
                'iso'          => $exif[0x8827] ?? null,
                'focal'        => $exif[0x920A] ?? null,
                'taken'        => $exif[0x9003] ?? ($exif[0x9004] ?? ($ifd0[0x0132] ?? null)),
            ],
        ];
    }

    /**
     * 剥离原图中的 GPS 定位等敏感隐私元数据（在读取安全 EXIF 和分辨率之后调用）
     * - JPEG：优先采用无损二进制擦除 GPS IFD + XMP / IPTC（完整保留像素、ICC 色彩与拍摄参数）
     * - 解析异常时安全兜底走 GD 转正高画质重编码（quality = 94）
     * - 非 JPEG 格式（PNG/WebP/GIF 等）或异常时返回 null，放行原文件不阻断上传
     */
    public static function stripGps(string $src): ?string
    {
        $info = @getimagesize($src);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) {
            return null;
        }
        $hadGps = self::hasJpegGps($src);

        $out = self::stripJpegBinary($src, $hadGps);
        if ($out !== null) {
            return $out;
        }
        return $hadGps ? self::reencodeJpegClean($src) : null;
    }

    private static function stripJpegBinary(string $src, bool $hadGps): ?string
    {
        $data = @file_get_contents($src);
        if ($data === false || strlen($data) < 4 || substr($data, 0, 2) !== "\xFF\xD8") {
            return null;
        }
        $len = strlen($data);
        $pos = 2;
        $out = "\xFF\xD8";
        $changed = false;

        while ($pos < $len) {
            if (ord($data[$pos]) !== 0xFF) {
                return null;
            }
            while ($pos < $len && ord($data[$pos]) === 0xFF) {
                $pos++;
            }
            if ($pos >= $len) {
                break;
            }
            $marker = ord($data[$pos++]);
            if ($marker === 0xDA) {
                $out .= "\xFF\xDA" . substr($data, $pos);
                break;
            }
            if ($marker === 0xD9) {
                $out .= "\xFF\xD9";
                break;
            }
            if ($marker === 0x00 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                $out .= "\xFF" . chr($marker);
                continue;
            }
            if ($pos + 2 > $len) {
                return null;
            }
            $segLen = unpack('nlen', substr($data, $pos, 2))['len'];
            if ($segLen < 2 || $pos + $segLen > $len) {
                return null;
            }
            $payload = substr($data, $pos + 2, $segLen - 2);
            $pos += $segLen;

            if ($marker === 0xE1) {
                if (substr($payload, 0, 6) === "Exif\x00\x00") {
                    list($cleanTiff, $dirty) = self::stripTiffGps(substr($payload, 6));
                    if ($cleanTiff === null) {
                        return null;
                    }
                    if ($dirty) {
                        $changed = true;
                        $newPayload = "Exif\x00\x00" . $cleanTiff;
                        $out .= "\xFF\xE1" . pack('n', strlen($newPayload) + 2) . $newPayload;
                        continue;
                    }
                } else {
                    // 清除 XMP 等附带 APP1 元数据块（常含冗余 GPS）
                    $changed = true;
                    continue;
                }
            } elseif ($marker === 0xED) {
                // 清除 IPTC / Photoshop 地理位置等 APP13 信息
                $changed = true;
                continue;
            }
            $out .= "\xFF" . chr($marker) . pack('n', $segLen) . $payload;
        }

        if (!$changed) {
            return null;
        }
        $tmp = StoragePath::tempFile('syclean');
        if ($tmp === false || @file_put_contents($tmp, $out) === false) {
            if ($tmp) {
                @unlink($tmp);
            }
            return null;
        }
        if (function_exists('exif_read_data')) {
            $check = @exif_read_data($tmp, 'ANY_TAG', true);
            if ($hadGps && is_array($check) && !empty($check['GPS'])) {
                @unlink($tmp);
                return null;
            }
        }
        return $tmp;
    }

    /** 在 TIFF 二进制流中原地清除 IFD0/IFD1 中的 GPSInfo(0x8825) 指针及坐标缓冲区 */
    private static function stripTiffGps(string $tiff): array
    {
        $tlen = strlen($tiff);
        if ($tlen < 8) {
            return [null, false];
        }
        $bo = substr($tiff, 0, 2);
        if ($bo !== 'II' && $bo !== 'MM') {
            return [null, false];
        }
        $le = $bo === 'II';
        $u16 = $le ? 'v' : 'n';
        $u32 = $le ? 'V' : 'N';
        if (unpack($u16, substr($tiff, 2, 2))[1] !== 42) {
            return [null, false];
        }

        $typeSizes = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 6 => 1, 7 => 1, 8 => 2, 9 => 4, 10 => 8, 11 => 4, 12 => 8];
        $dirty = false;
        $ifdOff = unpack($u32, substr($tiff, 4, 4))[1];
        $visited = [];

        while ($ifdOff >= 8 && $ifdOff + 2 <= $tlen && empty($visited[$ifdOff])) {
            $visited[$ifdOff] = true;
            $n = unpack($u16, substr($tiff, $ifdOff, 2))[1];
            if ($ifdOff + 2 + $n * 12 + 4 > $tlen) {
                return [null, false];
            }

            for ($i = $n - 1; $i >= 0; $i--) {
                $entryPos = $ifdOff + 2 + $i * 12;
                $tag = unpack($u16, substr($tiff, $entryPos, 2))[1];
                if ($tag !== 0x8825) {
                    continue;
                }
                $gpsOff = unpack($u32, substr($tiff, $entryPos + 8, 4))[1];
                if ($gpsOff >= 8 && $gpsOff + 2 <= $tlen) {
                    $gpsN = unpack($u16, substr($tiff, $gpsOff, 2))[1];
                    for ($j = 0; $j < $gpsN; $j++) {
                        $ge = $gpsOff + 2 + $j * 12;
                        if ($ge + 12 > $tlen) {
                            break;
                        }
                        $gType = unpack($u16, substr($tiff, $ge + 2, 2))[1];
                        $gCount = unpack($u32, substr($tiff, $ge + 4, 4))[1];
                        $bytes = ($typeSizes[$gType] ?? 0) * $gCount;
                        if ($bytes > 4 && $bytes < $tlen) {
                            $valOff = unpack($u32, substr($tiff, $ge + 8, 4))[1];
                            if ($valOff >= 8 && $valOff + $bytes <= $tlen) {
                                $tiff = substr_replace($tiff, str_repeat("\x00", $bytes), $valOff, $bytes);
                            }
                        }
                    }
                    $blockLen = min($tlen - $gpsOff, 2 + $gpsN * 12 + 4);
                    $tiff = substr_replace($tiff, str_repeat("\x00", $blockLen), $gpsOff, $blockLen);
                }

                // 原地移除 0x8825 条目并前移后续目录项与 nextIfdOffset，保持全部外部偏移不变
                $tailLen = (($n - 1 - $i) * 12) + 4;
                $tail = substr($tiff, $entryPos + 12, $tailLen);
                $tiff = substr_replace($tiff, $tail . str_repeat("\x00", 12), $entryPos, $tailLen + 12);
                $n--;
                $tiff = substr_replace($tiff, pack($u16, $n), $ifdOff, 2);
                $dirty = true;
            }

            $nextPos = $ifdOff + 2 + $n * 12;
            $ifdOff = unpack($u32, substr($tiff, $nextPos, 4))[1];
        }

        return [$tiff, $dirty];
    }

    /** 兜底方案：若二进制剥离未命中且检测到 GPS，转正方向并以 94 高画质重编码剥离全部 EXIF */
    private static function reencodeJpegClean(string $src): ?string
    {
        if (extension_loaded('imagick')) {
            try {
                $out = StoragePath::tempFile('syclean');
                $im = new Imagick($src . '[0]');
                $im->autoOrient();
                $im->setImageFormat('jpeg');
                $im->setImageCompressionQuality(94);
                $im->stripImage();
                $im->writeImage($out);
                $im->clear();
                return $out;
            } catch (Throwable $e) {
            }
        }
        if (!extension_loaded('gd')) {
            return null;
        }
        $info = @getimagesize($src);
        if (!$info || $info[0] <= 0 || $info[1] <= 0 || $info[0] * $info[1] > self::maxGdPixels()) {
            return null;
        }
        $img = @imagecreatefromjpeg($src);
        if (!$img) {
            return null;
        }
        $w = (int) $info[0];
        $h = (int) $info[1];
        $img = self::gdOrient($img, self::orientation($src), $w, $h);
        $out = StoragePath::tempFile('syclean');
        $ok = $out !== false && @imagejpeg($img, $out, 94);
        imagedestroy($img);
        if (!$ok) {
            if ($out) {
                @unlink($out);
            }
            return null;
        }
        return $out;
    }
}
