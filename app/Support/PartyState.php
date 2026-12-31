<?php

namespace App\Support;

use App\Models\Media;
use App\Models\Song;
use Illuminate\Support\Carbon;

class PartyState
{
    public static function songs(): array
    {
        return Song::whereIn('status', ['playing', 'queued'])
            ->orderByRaw("case when status = 'playing' then 0 else 1 end")
            ->orderBy('id')->get()->map->toFeed()->all();
    }

    public static function media(): array
    {
        return Media::where('hidden', false)->orderByDesc('id')->get()->map->toFeed()->all();
    }

    public static function all(): array
    {
        return [
            'now' => now()->getTimestampMs(),
            'midnight' => Carbon::parse(config('party.midnight'))->getTimestampMs(),
            'name' => config('party.name'),
            'joinUrl' => route('join', config('party.join_code')),
            'fallbackPlaylist' => config('party.fallback_playlist'),
            'media' => self::media(),
            'songs' => self::songs(),
        ];
    }
}
