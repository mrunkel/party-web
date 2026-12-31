<?php

namespace App\Support;

use RuntimeException;

class PhotoResizer
{
    /** Writes upright JPEG copies, each fitting inside its given edge length. */
    public function make(string $source, array $targets): void
    {
        ini_set('memory_limit', '1G');

        $image = @imagecreatefromstring(file_get_contents($source));
        if (! $image) {
            throw new RuntimeException('This picture could not be read.');
        }

        $orientation = (@exif_read_data($source) ?: [])['Orientation'] ?? 1;

        foreach ($targets as $path => $edge) {
            $scale = min(1, $edge / max(imagesx($image), imagesy($image)));
            $width = max(1, (int) round(imagesx($image) * $scale));
            $height = max(1, (int) round(imagesy($image) * $scale));

            $copy = imagecreatetruecolor($width, $height);
            imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
            imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

            if (in_array($orientation, [2, 4, 5, 7])) {
                imageflip($copy, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
            }
            // imagerotate turns counter-clockwise.
            $angle = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientation] ?? 0;
            if ($angle) {
                $copy = imagerotate($copy, $angle, 0);
            }

            if (! imagejpeg($copy, $path, 84)) {
                throw new RuntimeException('This picture could not be saved.');
            }
        }
    }
}
