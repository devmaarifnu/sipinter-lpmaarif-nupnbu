<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Session;

class CaptchaController extends Controller
{
    /**
     * Karakter yang aman dibaca (tanpa I, O, 0, 1).
     */
    private const CHARSET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LENGTH = 5;

    /**
     * Generate kode captcha baru, simpan di session, lalu render sebagai PNG.
     */
    public function show(): Response
    {
        $code = $this->generate();

        Session::put('captcha_code', $code);

        return $this->render($code);
    }

    private function generate(): string
    {
        $code = '';
        $max = strlen(self::CHARSET) - 1;

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::CHARSET[random_int(0, $max)];
        }

        return $code;
    }

    private function render(string $code): Response
    {
        $width = 150;
        $height = 50;

        $image = imagecreatetruecolor($width, $height);

        // Latar belakang.
        $bg = imagecolorallocate($image, 246, 248, 251);
        imagefilledrectangle($image, 0, 0, $width, $height, $bg);

        // Garis noise.
        for ($i = 0; $i < 5; $i++) {
            $color = imagecolorallocate($image, random_int(190, 220), random_int(190, 220), random_int(190, 220));
            imageline($image, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), $color);
        }

        // Titik noise.
        for ($i = 0; $i < 90; $i++) {
            $color = imagecolorallocate($image, random_int(170, 230), random_int(170, 230), random_int(170, 230));
            imagesetpixel($image, random_int(0, $width), random_int(0, $height), $color);
        }

        // Karakter dengan font bawaan GD.
        $length = strlen($code);
        for ($i = 0; $i < $length; $i++) {
            $color = imagecolorallocate($image, random_int(20, 80), random_int(20, 80), random_int(20, 80));
            $x = 16 + $i * intdiv($width - 32, $length);
            $y = random_int(14, 24);
            imagestring($image, 5, $x, $y, $code[$i], $color);
        }

        ob_start();
        imagepng($image);
        $content = ob_get_clean();
        imagedestroy($image);

        return response($content, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }
}
