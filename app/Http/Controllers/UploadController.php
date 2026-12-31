<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Support\PhotoResizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Files arrive in pieces under 1 MB, so default nginx and PHP limits are enough. */
class UploadController extends Controller
{
    public const CHUNK_BYTES = 900 * 1024;

    private const TYPES = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
        'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/x-m4v' => 'm4v',
    ];

    public function chunk(Request $request, string $upload, int $index)
    {
        $body = $request->getContent();
        abort_if($index >= $this->maxChunks() || strlen($body) > self::CHUNK_BYTES || $body === '', 422, 'This file is too large.');

        $dir = $this->dir($request, $upload);
        $this->ensureDir($dir);
        File::put("$dir/$index", $body);

        return response()->noContent();
    }

    public function finish(Request $request, string $upload, PhotoResizer $resizer)
    {
        $data = $request->validate([
            'chunks' => ['required', 'integer', 'min:1', 'max:'.$this->maxChunks()],
            'guest' => ['nullable', 'string', 'max:40'],
        ]);

        // A phone that lost the first answer retries. Do not store the file twice.
        if ($done = Media::firstWhere('uuid', $upload)) {
            return response()->json($done->toFeed());
        }

        $dir = $this->dir($request, $upload);
        $joined = "$dir/joined";
        $disk = Storage::disk('public');
        $written = [];
        $this->ensureDir($dir);

        try {
            $out = fopen($joined, 'wb');
            for ($i = 0; $i < $data['chunks']; $i++) {
                if (! is_file("$dir/$i")) {
                    fclose($out);
                    throw ValidationException::withMessages(['file' => 'Part of the upload got lost. Please try again.']);
                }
                $in = fopen("$dir/$i", 'rb');
                stream_copy_to_stream($in, $out);
                fclose($in);
            }
            fclose($out);

            $mime = File::mimeType($joined);
            $extension = self::TYPES[$mime] ?? null;
            if (! $extension) {
                throw ValidationException::withMessages(['file' => 'Only photos and MP4 or MOV videos work here.']);
            }

            $original = "originals/$upload.$extension";
            $isPhoto = str_starts_with($mime, 'image/');
            $display = $isPhoto ? "display/$upload.jpg" : $original;
            $thumb = $isPhoto ? "thumbs/$upload.jpg" : null;
            foreach (['originals', 'display', 'thumbs'] as $folder) {
                $disk->makeDirectory($folder);
            }

            if ($isPhoto) {
                $written = [$display, $thumb];
                try {
                    $resizer->make($joined, [$disk->path($display) => 2560, $disk->path($thumb) => 480]);
                } catch (\RuntimeException $e) {
                    throw ValidationException::withMessages(['file' => $e->getMessage()]);
                }
            }

            File::move($joined, $disk->path($original));
            chmod($disk->path($original), 0644);
            $written[] = $original;

            $media = Media::create([
                'uuid' => $upload,
                'type' => $isPhoto ? 'photo' : 'video',
                'original_path' => $original,
                'display_path' => $display,
                'thumb_path' => $thumb,
                'guest_name' => $data['guest'] ?? null,
            ]);
        } catch (\Throwable $e) {
            $disk->delete($written);
            throw $e;
        }

        File::deleteDirectory($dir);

        return response()->json($media->toFeed(), 201);
    }

    /** Chunks arrive in parallel, so another request may create the folder first. */
    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException("Could not create $dir");
        }
    }

    private function maxChunks(): int
    {
        return (int) ceil(config('party.max_upload_mb') * 1024 * 1024 / self::CHUNK_BYTES);
    }

    /** Scoped to the guest, so nobody can write into another guest's upload. */
    private function dir(Request $request, string $upload): string
    {
        return storage_path('app/private/uploads/'.$request->session()->get('guest_id')."/$upload");
    }
}
