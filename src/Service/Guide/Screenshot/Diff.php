<?php

namespace App\Service\Guide\Screenshot;

/**
 * L'écart entre une capture fraîche et celle du dépôt : la part des pixels qui ont changé, de 0 (même image) à 1 (autre
 * taille, ou tous les pixels ont bougé).
 *
 * Les deux images passent d'abord en vignette : le lissage et le bruit du WebP s'effacent, et un bouton déplacé ou une
 * carte nouvelle change encore des cases entières.
 */
final class Diff
{
    private const WIDTH = 240;

    /** Un canal doit bouger de plus que cette valeur (0 à 255) pour que la case compte comme changée. */
    private const TOLERANCE = 24;

    public static function ratio(string $expectedFile, string $actualFile): float
    {
        $expected = self::load($expectedFile);
        $actual = self::load($actualFile);
        if (imagesx($expected) !== imagesx($actual) || imagesy($expected) !== imagesy($actual)) {
            return 1.0;
        }

        $a = self::thumbnail($expected);
        $b = self::thumbnail($actual);
        $width = imagesx($a);
        $height = imagesy($a);
        $changed = 0;
        for ($y = 0; $y < $height; ++$y) {
            for ($x = 0; $x < $width; ++$x) {
                $p = imagecolorat($a, $x, $y);
                $q = imagecolorat($b, $x, $y);
                if (abs(($p >> 16 & 0xFF) - ($q >> 16 & 0xFF)) > self::TOLERANCE
                    || abs(($p >> 8 & 0xFF) - ($q >> 8 & 0xFF)) > self::TOLERANCE
                    || abs(($p & 0xFF) - ($q & 0xFF)) > self::TOLERANCE) {
                    ++$changed;
                }
            }
        }

        return $changed / ($width * $height);
    }

    private static function load(string $file): \GdImage
    {
        $image = match (strtolower(pathinfo($file, \PATHINFO_EXTENSION))) {
            'webp' => @imagecreatefromwebp($file),
            'png' => @imagecreatefrompng($file),
            default => false,
        };

        return $image ?: throw new \RuntimeException(\sprintf('Lecture impossible : %s.', $file));
    }

    private static function thumbnail(\GdImage $image): \GdImage
    {
        $height = max(1, (int) round(imagesy($image) * self::WIDTH / imagesx($image)));
        $thumbnail = imagecreatetruecolor(self::WIDTH, $height);
        imagecopyresampled($thumbnail, $image, 0, 0, 0, 0, self::WIDTH, $height, imagesx($image), imagesy($image));

        return $thumbnail;
    }
}
