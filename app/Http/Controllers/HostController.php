<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Song;
use App\Support\PartyState;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class HostController extends Controller
{
    public function show(Request $request)
    {
        $isHost = $request->session()->get('host') === true;

        return Inertia::render('Host', [
            'isHost' => $isHost,
            'state' => $isHost ? PartyState::all() : null,
        ]);
    }

    public function login(Request $request)
    {
        $pin = (string) config('party.host_pin');
        if ($pin === '' || ! hash_equals($pin, (string) $request->input('pin'))) {
            return back()->withErrors(['pin' => 'That PIN is not right.']);
        }
        $request->session()->regenerate();
        $request->session()->put('host', true);
        if (! $request->session()->has('guest_id')) {
            $request->session()->put('guest_id', (string) Str::uuid());
        }

        return redirect()->route('host');
    }

    /** Skips the playing song, or removes a waiting one. */
    public function dropSong(Song $song)
    {
        $song->update(['status' => $song->status === 'playing' ? 'skipped' : 'removed']);

        return response()->json(PartyState::all());
    }

    public function hideMedia(Media $media)
    {
        $media->update(['hidden' => true]);

        return response()->json(PartyState::all());
    }
}
