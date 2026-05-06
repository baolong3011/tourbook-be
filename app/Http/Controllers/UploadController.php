<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    /**
     * Upload a single image file.
     * Returns the public URL.
     */
    public function image(Request $request)
    {
        $request->validate([
            'file' => 'required|file|image|mimes:jpg,jpeg,png,webp,gif|max:5120', // 5MB
            'folder' => 'nullable|string|in:tours,hotels,users,reviews',
        ]);

        $folder = $request->input('folder', 'tours');
        $file = $request->file('file');
        $ext = $file->getClientOriginalExtension();
        $filename = Str::uuid()->toString() . '.' . $ext;

        // Save to storage/app/public/{folder}/{filename}
        $path = $file->storeAs($folder, $filename, 'public');

        // Generate full URL using request host
        $url = url(Storage::url($path));

        return response()->json([
            'success' => true,
            'data' => [
                'path' => $path,
                'url' => $url,
            ],
        ]);
    }
}
