<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class EmployeePhotoController extends Controller
{
    public function show(string $filename): Response
    {
        $relativePath = 'employee-photos/'.ltrim($filename, '/');

        /** @var Employee|null $employee */
        $employee = Employee::query()
            ->where('photo_path', $relativePath)
            ->first(['id', 'photo_path', 'photo_data']);

        $employee?->ensurePhotoExistsOnDisk();

        $disk = Storage::disk('public');
        if (! $disk->exists($relativePath)) {
            abort(404);
        }

        $bytes = $disk->get($relativePath);
        if (! is_string($bytes) || $bytes === '') {
            abort(404);
        }

        $mimeType = $disk->mimeType($relativePath) ?: 'image/jpeg';

        return response($bytes, 200, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
