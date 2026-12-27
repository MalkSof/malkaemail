<?php

namespace App\Email;

use GdImage;
use Illuminate\Http\UploadedFile;

/**
 * Re-encodes images: this removes the location stored by phones and anything
 * hidden in the file. Animated GIFs keep their bytes, because GD would leave
 * only the first frame.
 */
class ImageProcessor
{
    private const MAX_PIXELS = 24_000_000;

    /** Double of the usual width of an email, for sharp screens. */
    private const MAX_WIDTH = 1600;

    /** @return array{content: string, extension: string, width: int, height: int}|null Null when it is not a valid image */
    public function process(UploadedFile $upload): ?array
    {
        $content = (string) $upload->get();
        $info = @getimagesizefromstring($content);

        // Checked before decoding: a small file can expand to gigabytes.
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        if (! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            return null;
        }

        $image = @imagecreatefromstring($content);

        if ($image === false) {
            return null;
        }

        if ($info[2] === IMAGETYPE_GIF) {
            return ['content' => $content, 'extension' => 'gif', 'width' => $info[0], 'height' => $info[1]];
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            // Smaller first: turning a photo needs the memory of two.
            $image = $this->rotate($this->fit($image), $upload);
        }

        $image = $this->fit($image);

        // Outlook does not show WebP.
        $extension = $info[2] === IMAGETYPE_JPEG ? 'jpg' : 'png';

        ob_start();

        if ($extension === 'jpg') {
            imagejpeg($image, null, 85);
        } else {
            imagepalettetotruecolor($image);
            imagesavealpha($image, true);
            imagepng($image, null, 9);
        }

        return ['content' => (string) ob_get_clean(), 'extension' => $extension, 'width' => imagesx($image), 'height' => imagesy($image)];
    }

    private function fit(GdImage $image): GdImage
    {
        return imagesx($image) > self::MAX_WIDTH ? (imagescale($image, self::MAX_WIDTH) ?: $image) : $image;
    }

    /** Phones store the photo sideways and a note about how to turn it. */
    private function rotate(GdImage $image, UploadedFile $upload): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($upload->getRealPath()) : false;
        $orientation = $exif === false ? 1 : ($exif['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => 270, 8 => 90][$orientation] ?? 0;

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
