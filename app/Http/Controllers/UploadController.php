<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        $folder = $request->input('folder') ?? 'tours';
        $file = $request->file('file');
        $bytes = $file->get();
        $mime = getimagesizefromstring($bytes)['mime'] ?? '';
        $ext = match ($mime) {
            'image/jpeg' => 'jpg', 'image/png' => 'png',
            'image/gif' => 'gif', 'image/webp' => 'webp',
            default => abort(422, 'Invalid image'),
        };
        $filename = Str::uuid()->toString() . '.' . $ext;

        $path = "$folder/$filename";
        DB::table('tourbook_media')->insert(['path' => $path, 'content' => $bytes]);
        $url = rtrim(config('app.url'), '/') . '/storage/' . $path;

        return response()->json([
            'success' => true,
            'data' => [
                'path' => $path,
                'url' => $url,
            ],
        ]);
    }

    public function show(string $folder, string $file)
    {
        $bytes = DB::table('tourbook_media')->where('path', "$folder/$file")->value('content');
        abort_if($bytes === null, 404);
        $mime = match (pathinfo($file, PATHINFO_EXTENSION)) {
            'jpg' => 'image/jpeg', 'png' => 'image/png',
            'gif' => 'image/gif', 'webp' => 'image/webp',
            default => abort(404),
        };
        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
