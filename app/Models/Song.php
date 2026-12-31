<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Song extends Model
{
    protected $guarded = [];

    public function toFeed(): array
    {
        return [
            'id' => $this->id,
            'appleId' => $this->apple_id,
            'title' => $this->title,
            'artist' => $this->artist,
            'artwork' => $this->artwork_url,
            'guest' => $this->guest_name,
            'status' => $this->status,
        ];
    }
}
