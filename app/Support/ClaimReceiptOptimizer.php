<?php

declare(strict_types=1);

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

final class ClaimReceiptOptimizer
{
    public const int MAX_DIMENSION = 1600;

    public const int JPEG_QUALITY = 82;

    /**
     * Store an uploaded claim receipt privately, resizing & compressing large images while keeping PDFs intact.
     */
    public static function storeUploadedFile(
        TemporaryUploadedFile|UploadedFile $file,
        string $disk = 'private',
        string $directory = 'claim-receipts',
    ): ?string {
        $cleanDirectory = trim($directory, '/');
        $raw = $file->get();

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $source = @imagecreatefromstring($raw);
        if (! $source instanceof GdImage) {
            $stored = $file->store($cleanDirectory, $disk);

            return is_string($stored) && $stored !== '' ? $stored : null;
        }

        $source = EmployeePhotoOptimizer::fixExifOrientation($source, $raw);

        $srcWidth = imagesx($source);
        $srcHeight = imagesy($source);
        $longestSide = max($srcWidth, $srcHeight);

        if ($longestSide > self::MAX_DIMENSION) {
            $scale = self::MAX_DIMENSION / $longestSide;
            $targetWidth = max(1, (int) round($srcWidth * $scale));
            $targetHeight = max(1, (int) round($srcHeight * $scale));
        } else {
            $targetWidth = $srcWidth;
            $targetHeight = $srcHeight;
        }

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if (! $canvas instanceof GdImage) {
            imagedestroy($source);

            return null;
        }

        // Composite transparent PNG/WebP receipts onto white before JPEG encoding.
        $white = imagecolorallocate($canvas, 255, 255, 255);
        if ($white !== false) {
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
        }

        imagealphablending($canvas, true);
        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $srcWidth,
            $srcHeight,
        );

        imageinterlace($canvas, true);

        ob_start();
        $encodedOk = imagejpeg($canvas, null, self::JPEG_QUALITY);
        $jpegBytes = ob_get_clean();

        imagedestroy($source);
        imagedestroy($canvas);

        if (! $encodedOk || ! is_string($jpegBytes) || $jpegBytes === '') {
            $stored = $file->store($cleanDirectory, $disk);

            return is_string($stored) && $stored !== '' ? $stored : null;
        }

        $path = ($cleanDirectory !== '' ? $cleanDirectory.'/' : '').Str::ulid().'.jpg';

        Storage::disk($disk)->put($path, $jpegBytes, 'private');

        return $path;
    }
}
