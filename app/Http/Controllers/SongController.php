<?php

namespace App\Http\Controllers;

use App\Models\Song;
use App\Support\PartyState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SongController extends Controller
{
    /** The public iTunes catalogue needs no key, and its track ids are Apple Music song ids. */
    public function search(Request $request)
    {
        $term = Str::lower(trim($request->validate(['q' => 'required|string|min:2|max:80'])['q']));
        $country = config('party.store_country');

        $songs = Cache::remember('search:'.md5("$country:$term"), now()->addHours(6), function () use ($term, $country) {
            $response = rescue(fn () => Http::timeout(6)->get('https://itunes.apple.com/search', [
                'term' => $term, 'country' => $country, 'media' => 'music', 'entity' => 'song', 'limit' => 25,
            ]), null, false);
            abort_unless($response?->ok(), 503, 'Search is busy. Try again in a moment.');

            return collect($response->json('results'))
                ->filter(fn ($r) => isset($r['trackId'], $r['trackName'], $r['artistName']) && ($r['isStreamable'] ?? true))
                ->map(fn ($r) => [
                    'appleId' => (string) $r['trackId'],
                    'title' => Str::limit($r['trackName'], 200),
                    'artist' => Str::limit($r['artistName'], 200),
                    'artwork' => isset($r['artworkUrl100']) ? str_replace('100x100', '300x300', $r['artworkUrl100']) : null,
                ])->values()->all();
        });

        foreach ($songs as $song) {
            Cache::put("song:{$song['appleId']}", $song, now()->addDay());
        }

        return response()->json($songs);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['appleId' => 'required|string|max:30', 'guest' => 'nullable|string|max:40']);
        $guest = $request->session()->get('guest_id');
        $song = Cache::get("song:{$data['appleId']}");
        abort_unless($song, 422, 'Please search for that song again.');

        Cache::lock('add-song', 5)->block(3, function () use ($data, $guest, $song) {
            abort_if(Song::whereIn('status', ['queued', 'playing'])->where('apple_id', $data['appleId'])->exists(), 422, 'That song is already coming up.');
            $max = config('party.max_songs_per_guest');
            abort_if(Song::where('status', 'queued')->where('guest_id', $guest)->count() >= $max, 422, "You already have $max songs waiting. Let someone else have a go!");

            Song::create([
                'apple_id' => $song['appleId'], 'title' => $song['title'], 'artist' => $song['artist'],
                'artwork_url' => $song['artwork'], 'guest_id' => $guest, 'guest_name' => $data['guest'] ?? null,
            ]);
        });

        return response()->json(PartyState::songs(), 201);
    }

    /** The TV reports what it is doing. */
    public function report(Request $request, Song $song)
    {
        $status = $request->validate(['status' => 'required|in:playing,played'])['status'];

        if ($status === 'playing') {
            Song::where('status', 'playing')->whereKeyNot($song->id)->update(['status' => 'played']);
            if ($song->status === 'queued') {
                $song->update(['status' => 'playing']);
            }
        } elseif (in_array($song->status, ['queued', 'playing'])) {
            $song->update(['status' => 'played']);
        }

        return response()->noContent();
    }
}
