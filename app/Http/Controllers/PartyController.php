<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Support\PartyState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

class PartyController extends Controller
{
    public function join(Request $request, string $code)
    {
        $expected = (string) config('party.join_code');
        abort_unless($expected !== '' && hash_equals($expected, $code), 404);

        if (! $request->session()->has('guest_id')) {
            $request->session()->put('guest_id', (string) Str::uuid());
        }

        return redirect()->route('home');
    }

    public function home()
    {
        return Inertia::render('Home', [
            'state' => PartyState::all(),
            'maxUploadMb' => config('party.max_upload_mb'),
        ]);
    }

    public function display()
    {
        return Inertia::render('Display', ['state' => PartyState::all()]);
    }

    public function state()
    {
        return response()->json(PartyState::all());
    }

    /** Streams the archive, so nothing is written to disk and any size works. */
    public function zip()
    {
        $items = Media::where('hidden', false)->orderBy('id')->get();

        return response()->stream(function () use ($items) {
            set_time_limit(0);
            $zip = new ZipStream(
                defaultCompressionMethod: CompressionMethod::STORE,
                sendHttpHeaders: false,
                defaultEnableZeroHeader: true,
                flushOutput: true,
            );
            $disk = Storage::disk('public');
            foreach ($items as $item) {
                if (! $disk->exists($item->original_path)) {
                    continue;
                }
                $guest = Str::slug($item->guest_name ?? '');
                $zip->addFileFromPath(
                    fileName: sprintf('%04d%s.%s', $item->id, $guest ? "-$guest" : '', pathinfo($item->original_path, PATHINFO_EXTENSION)),
                    path: $disk->path($item->original_path),
                );
            }
            $zip->finish();
        }, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="party-photos.zip"',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
