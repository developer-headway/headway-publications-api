<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use Illuminate\Support\Facades\Cache;

class WatermarkService
{
    /**
     * Renders a private book page JPEG with a dynamic diagonal user watermark as WebP.
     * Supports Imagick (preferred, sharp SVG-like quality) with GD fallback.
     * Enforces max concurrent renders just like Node.js (activeRenders >= 4 -> 429).
     */
    public function renderPage(int $bookId, int $page, object $user): string
    {
        $file = rtrim((string) config('headway.content_dir'), '/')
            .'/'.str_pad((string) $bookId, 3, '0', STR_PAD_LEFT)
            .'/'.str_pad((string) $page, 4, '0', STR_PAD_LEFT).'.jpg';

        if (! is_file($file)) {
            throw new HeadwayException(503, 'આ પાનું તૈયાર થઈ રહ્યું છે.');
        }

        $max = max(1, (int) config('headway.max_concurrent_renders', 4));
        $counterKey = 'headway:active_renders';
        $active = (int) Cache::increment($counterKey);

        if ($active > $max) {
            Cache::decrement($counterKey);
            throw new HeadwayException(429, 'પાનું તૈયાર થઈ રહ્યું છે. થોડા સમયમાં ફરી પ્રયાસ કરો.');
        }

        try {
            $mark = 'HEADWAY | #'.$user->id.' | '.$user->email.' | '.gmdate('Y-m-d\TH:i');

            if (extension_loaded('imagick')) {
                return $this->renderWithImagick($file, $mark);
            }

            if (extension_loaded('gd') && function_exists('imagewebp')) {
                return $this->renderWithGd($file, $mark);
            }

            throw new HeadwayException(500, 'Image library (Imagick or GD with WebP) is not enabled on this PHP server.');
        } finally {
            Cache::decrement($counterKey);
        }
    }

    private function renderWithImagick(string $file, string $mark): string
    {
        $im = new \Imagick($file);
        $width = $im->getImageWidth();
        $height = $im->getImageHeight();

        $draw = new \ImagickDraw();
        $draw->setFillColor(new \ImagickPixel('rgba(20, 43, 60, 0.23)'));
        $draw->setFontSize(22);

        for ($y = 140; $y < $height; $y += 280) {
            for ($x = -120; $x < $width; $x += 650) {
                $im->annotateImage($draw, $x, $y, -22, $mark);
            }
        }

        $im->setImageFormat('webp');
        $im->setImageCompressionQuality(84);
        $out = $im->getImageBlob();
        $im->clear();
        $im->destroy();

        return $out;
    }

    private function renderWithGd(string $file, string $mark): string
    {
        $src = imagecreatefromjpeg($file);
        if (! $src) {
            throw new HeadwayException(500, 'Could not read book page image.');
        }

        $width = imagesx($src);
        $height = imagesy($src);
        $color = imagecolorallocatealpha($src, 20, 43, 60, 98); // ~0.23 opacity

        $fontFile = public_path('fonts/DejaVuSans.ttf');
        $hasTtf = is_file($fontFile) && function_exists('imagettftext');

        for ($y = 140; $y < $height; $y += 280) {
            for ($x = 20; $x < $width; $x += 600) {
                if ($hasTtf) {
                    imagettftext($src, 16, 22, $x, $y, $color, $fontFile, $mark);
                } else {
                    imagestring($src, 4, $x, $y, $mark, $color);
                }
            }
        }

        ob_start();
        imagewebp($src, null, 84);
        $out = (string) ob_get_clean();
        imagedestroy($src);

        return $out;
    }
}

