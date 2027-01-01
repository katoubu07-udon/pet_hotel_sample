<?php

namespace App\Services;

use App\Models\Pet;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PetPhoto
{
    public function exists(Pet $pet): bool
    {
        return $pet->photo_path && Storage::disk('local')->exists($pet->photo_path);
    }

    public function response(Pet $pet): StreamedResponse
    {
        abort_unless($this->exists($pet), 404);

        return Storage::disk('local')->response($pet->photo_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
