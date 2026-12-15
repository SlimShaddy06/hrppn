<?php

declare(strict_types=1);

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

final class EmployeePhotoOptimizer
{
    public const int TARGET_SIZE = 600;

    public const int JPEG_QUALITY = 82;

    /**
     * Resize, center-crop to 1:1 square, fix EXIF orientation, and compress to lightweight JPEG.
     */
    public static function storeOptimized(
        TemporaryUploadedFile $file,
        string $disk = 'public',
        string $directory = 'employee-photos',
    ): ?string {
        $raw = $file->get();
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $source = @imagecreatefromstring($raw);
        if (! $source instanceof GdImage) {
            return null;
        }

        $source = self::fixExifOrientation($source, $raw);

        $srcWidth = imagesx($source);
        $srcHeight = imagesy($source);
        $cropSize = min($srcWidth, $srcHeight);

        $srcX = (int) floor(($srcWidth - $cropSize) / 2);
        $srcY = $srcHeight > $srcWidth
            ? (int) floor(($srcHeight - $cropSize) * 0.2)
            : (int) floor(($srcHeight - $cropSize) / 2);
        $targetSize = min(self::TARGET_SIZE, $cropSize);

        $canvas = imagecreatetruecolor($targetSize, $targetSize);
        if (! $canvas instanceof GdImage) {
            imagedestroy($source);

            return null;
        }

        // Composite transparent PNG/WebP backgrounds onto clean white before JPEG encoding.
        $white = imagecolorallocate($canvas, 255, 255, 255);
        if ($white !== false) {
            imagefilledrectangle($canvas, 0, 0, $targetSize, $targetSize, $white);
        }

        imagealphablending($canvas, true);
        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            $srcX,
            $srcY,
            $targetSize,
            $targetSize,
            $cropSize,
            $cropSize,
        );

        imageinterlace($canvas, true);

        ob_start();
        $encodedOk = imagejpeg($canvas, null, self::JPEG_QUALITY);
        $jpegBytes = ob_get_clean();

        imagedestroy($source);
        imagedestroy($canvas);

        if (! $encodedOk || ! is_string($jpegBytes) || $jpegBytes === '') {
            return null;
        }

        $cleanDirectory = trim($directory, '/');
        $path = ($cleanDirectory !== '' ? $cleanDirectory.'/' : '').Str::ulid().'.jpg';

        Storage::disk($disk)->put($path, $jpegBytes, 'public');

        return $path;
    }

    public static function fixExifOrientation(GdImage $image, string $rawBytes): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $stream = @fopen('php://memory', 'r+b');
        if ($stream === false) {
            return $image;
        }

        fwrite($stream, $rawBytes);
        rewind($stream);

        $exif = @exif_read_data($stream);
        fclose($stream);

        if (! is_array($exif) || ! isset($exif['Orientation'])) {
            return $image;
        }

        $rotated = match ((int) $exif['Orientation']) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => false,
        };

        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}
