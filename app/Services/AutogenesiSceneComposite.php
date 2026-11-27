<?php

namespace App\Services;

use RuntimeException;

class AutogenesiSceneComposite
{
    public const CONTACT_Y = 760;

    public function compose(string $path, string $background, array $points, ?string $maskPath = null): string
    {
        $prepared = $this->prepare($path, $points, $maskPath);

        return $this->composePrepared($background, $prepared['foreground']);
    }

    public function prepare(string $path, array $points, ?string $maskPath = null): array
    {
        $info = @getimagesize($path);
        if (!$info || $info[0] * $info[1] > 16000000) throw new RuntimeException('Foto troppo grande per lo scontorno.');
        [$w, $h] = $info;
        if (!$points) $points = [[0, 0], [$w - 1, 0], [$w - 1, $h - 1], [0, $h - 1]];
        if (count($points) < 3 || count($points) > 100) throw new RuntimeException('Seleziona il contorno della pantalla.');
        $flat = [];
        foreach ($points as $point) {
            if (!array_is_list($point) || count($point) !== 2 || !is_numeric($point[0]) || !is_numeric($point[1])
                || $point[0] < 0 || $point[1] < 0 || $point[0] >= $w || $point[1] >= $h) {
                throw new RuntimeException('Il contorno deve rimanere dentro la foto.');
            }
            $flat[] = (int) round($point[0]); $flat[] = (int) round($point[1]);
        }
        $source = imagecreatefromstring(file_get_contents($path));
        imagepalettetotruecolor($source);
        if ($maskPath) {
            $mi = @getimagesize($maskPath);
            if (!$mi || $mi['mime'] !== 'image/png' || $mi[0] !== $w || $mi[1] !== $h || filesize($maskPath) > 8 * 1024 * 1024) throw new RuntimeException('Maschera automatica non valida.');
            $mask = imagecreatefrompng($maskPath);
            imagepalettetotruecolor($mask);
            $x = $w; $y = $h; $right = -1; $bottom = -1;
            for ($my = 0; $my < $h; $my++) for ($mx = 0; $mx < $w; $mx++) {
                if ((imagecolorat($mask, $mx, $my) & 0xff) > 127) {
                    $x = min($x, $mx); $y = min($y, $my); $right = max($right, $mx); $bottom = max($bottom, $my);
                }
            }
            $cw = $right - $x + 1; $ch = $bottom - $y + 1;
        } else {
            $x = min(array_column($points, 0)); $y = min(array_column($points, 1));
            $cw = (int) (max(array_column($points, 0)) - $x + 1);
            $ch = (int) (max(array_column($points, 1)) - $y + 1);
            $mask = imagecreatetruecolor($w, $h);
            imagefilledpolygon($mask, $flat, imagecolorallocate($mask, 255, 255, 255));
        }
        if ($cw < 16 || $ch < 16) throw new RuntimeException('Contorno troppo piccolo.');
        $cut = imagecreatetruecolor($cw, $ch);
        imagealphablending($cut, false); imagesavealpha($cut, true);
        imagefill($cut, 0, 0, imagecolorallocatealpha($cut, 0, 0, 0, 127));
        for ($py = 0; $py < $ch; $py++) {
            for ($px = 0; $px < $cw; $px++) {
                if ((imagecolorat($mask, $px + (int) $x, $py + (int) $y) & 0xff) > 127) {
                    imagesetpixel($cut, $px, $py, imagecolorat($source, $px + (int) $x, $py + (int) $y));
                }
            }
        }
        $scale = min(1, 860 / $cw, 700 / $ch);
        $dw = max(1, (int) round($cw * $scale)); $dh = max(1, (int) round($ch * $scale));
        $foreground = imagecreatetruecolor(1024, 1024);
        imagealphablending($foreground, false); imagesavealpha($foreground, true);
        imagefill($foreground, 0, 0, imagecolorallocatealpha($foreground, 255, 255, 255, 127));
        if ($scale === 1) imagecopy($foreground, $cut, (int) ((1024 - $dw) / 2), self::CONTACT_Y - $dh, 0, 0, $cw, $ch);
        else imagecopyresampled($foreground, $cut, (int) ((1024 - $dw) / 2), self::CONTACT_Y - $dh, 0, 0, $dw, $dh, $cw, $ch);
        ob_start(); imagepng($foreground); $foregroundPng = ob_get_clean();
        foreach ([$source, $mask, $cut, $foreground] as $im) imagedestroy($im);

        return ['foreground' => $foregroundPng, 'width' => $dw, 'height' => $dh];
    }

    public function composeScene(string $landscape, string $support, array $scene): string
    {
        $result = @imagecreatefromstring($landscape);
        $stone = @imagecreatefromstring($support);
        if (!$result || !$stone || imagesx($result) !== 1024 || imagesy($result) !== 1024
            || imagesx($stone) !== 1024 || imagesy($stone) !== 1024) {
            throw new RuntimeException('Paesaggio o supporto non valido.');
        }
        imagepalettetotruecolor($stone);
        $left = 1024; $top = 1024; $right = -1; $bottom = -1;
        foreach ([[0, 0], [1023, 0], [0, 1023], [1023, 1023]] as [$x, $y]) {
            if (((imagecolorat($stone, $x, $y) >> 24) & 0x7f) < 110) {
                throw new RuntimeException('Il supporto generato non ha lo sfondo trasparente.');
            }
        }
        for ($y = 0; $y < 1024; $y++) for ($x = 0; $x < 1024; $x++) {
            if (((imagecolorat($stone, $x, $y) >> 24) & 0x7f) >= 110) continue;
            $left = min($left, $x); $top = min($top, $y);
            $right = max($right, $x); $bottom = max($bottom, $y);
        }
        if ($right - $left < 100 || $bottom - $top < 30) throw new RuntimeException('Supporto di pietra non riconoscibile.');

        $width = min(930, max(500, $scene['width'] + 140));
        $height = min(235, max(150, (int) round($width * .25)));
        $x = (int) round((1024 - $width) / 2);
        $y = self::CONTACT_Y - 12;
        imagealphablending($result, true);
        for ($i = 0; $i < 3; $i++) {
            $color = imagecolorallocatealpha($result, 37, 28, 16, 104 + $i * 5);
            imagefilledellipse($result, 512, $y + $height - 2, $width + 38 - $i * 18, 54 - $i * 10, $color);
        }
        $layer = imagecreatetruecolor($width, $height);
        imagealphablending($layer, false); imagesavealpha($layer, true);
        imagefill($layer, 0, 0, imagecolorallocatealpha($layer, 0, 0, 0, 127));
        imagecopyresampled($layer, $stone, 0, 0, $left, $top, $width, $height, $right - $left + 1, $bottom - $top + 1);
        imagecopy($result, $layer, $x, $y, 0, 0, $width, $height);
        for ($i = 0; $i < 3; $i++) {
            $color = imagecolorallocatealpha($result, 30, 24, 16, 92 + $i * 9);
            imagefilledellipse($result, 512, self::CONTACT_Y + 3, min($scene['width'] + 80, $width - 20) - $i * 30, 42 - $i * 10, $color);
        }
        imagedestroy($stone); imagedestroy($layer);
        ob_start(); imagepng($result); $plate = ob_get_clean(); imagedestroy($result);

        return $this->composePrepared($plate, $scene['foreground']);
    }

    public function composePrepared(string $background, string $foreground): string
    {
        $result = @imagecreatefromstring($background);
        $product = @imagecreatefromstring($foreground);
        if (!$result || !$product || imagesx($result) !== 1024 || imagesy($result) !== 1024
            || imagesx($product) !== 1024 || imagesy($product) !== 1024) {
            throw new RuntimeException('Sfondo o contorno non valido.');
        }
        imagealphablending($result, true);
        imagecopy($result, $product, 0, 0, 0, 0, 1024, 1024);
        ob_start(); imagepng($result); $bytes = ob_get_clean();
        imagedestroy($result); imagedestroy($product);

        return $bytes;
    }
}
