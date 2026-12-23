<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TinymceController extends Controller
{
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:2048'],
        ]);

        $file     = $request->file('file');
        $baseName = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'image';
        $filename = $baseName . '-' . Str::lower(Str::random(8)) . '.' . $file->getClientOriginalExtension();
        $path     = $file->storeAs('tinymce', $filename, 'public');

        return response()->json([
            'location' => asset('storage/' . $path),
        ]);
    }
}
