<?php

namespace App\Http\Controllers;

use App\Models\Song;
use App\Support\PartyState;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SongController extends Controller
{
    /** The public iTunes catalogue needs no key, and its track ids are Apple Music song ids. */
    public function search(Request $request)
    {
        $term = Str::lower(trim($request->validate(['q' => 'required|string|min:2|max:80'])['q']));

        $results = $this->catalogue('search', ['term' => $term, 'media' => 'music', 'entity' => 'song,album', 'limit' => 40]);

        return response()->json([
            'songs' => $this->songs($results)->take(25)->values(),
            'albums' => $results
                // A single is already in the song list.
                ->filter(fn ($r) => ($r['wrapperType'] ?? '') === 'collection' && isset($r['collectionId'], $r['collectionName']) && ($r['trackCount'] ?? 0) > 1)
                ->map(fn ($r) => [
                    'id' => (string) $r['collectionId'],
                    'title' => $r['collectionName'],
                    'artist' => $r['artistName'] ?? '',
                    'year' => substr($r['releaseDate'] ?? '', 0, 4),
                    'artwork' => $this->artwork($r),
                ])->values(),
        ]);
    }

    public function album(string $album)
    {
        return response()->json($this->songs($this->catalogue('lookup', ['id' => $album, 'entity' => 'song', 'limit' => 200])));
    }

    private function catalogue(string $path, array $query): Collection
    {
        $query['country'] = config('party.store_country');

        return collect(Cache::remember("catalogue:$path:".md5(json_encode($query)), now()->addHours(6), function () use ($path, $query) {
            $response = rescue(fn () => Http::timeout(6)->get("https://itunes.apple.com/$path", $query), null, false);
            abort_unless($response?->ok(), 503, 'Search is busy. Try again in a moment.');

            return $response->json('results') ?? [];
        }));
    }

    /** Also remembers each song, so store() never has to trust details sent by a phone. */
    private function songs(Collection $results): Collection
    {
        return $results
            ->filter(fn ($r) => ($r['kind'] ?? '') === 'song' && isset($r['trackId'], $r['trackName'], $r['artistName']) && ($r['isStreamable'] ?? true))
            ->map(fn ($r) => [
                'appleId' => (string) $r['trackId'],
                'title' => Str::limit($r['trackName'], 200),
                'artist' => Str::limit($r['artistName'], 200),
                'artwork' => $this->artwork($r),
            ])
            ->each(fn ($song) => Cache::put("song:{$song['appleId']}", $song, now()->addDay()))
            ->values();
    }

    private function artwork(array $result): ?string
    {
        return isset($result['artworkUrl100']) ? str_replace('100x100', '300x300', $result['artworkUrl100']) : null;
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
