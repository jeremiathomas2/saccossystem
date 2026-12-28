<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Shared handling for staff and member profile photographs.
 */
class ProfilePhotoService
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    /**
     * Store the new photograph and remove the previous one once it is saved.
     */
    public function replace(UploadedFile $photo, string $directory, ?string $currentPath): string
    {
        $path = $photo->store($directory, 'public');

        if ($currentPath) {
            Storage::disk('public')->delete($currentPath);
        }

        return $path;
    }

    public function remove(?string $currentPath): void
    {
        if ($currentPath) {
            Storage::disk('public')->delete($currentPath);
        }
    }
}
