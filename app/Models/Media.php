<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    protected $table = 'media';

    protected $guarded = [];

    protected $casts = ['hidden' => 'boolean'];

    public function toFeed(): array
    {
        $disk = Storage::disk('public');

        return [
            'id' => $this->id,
            'type' => $this->type,
            'url' => $disk->url($this->display_path),
            'thumb' => $this->thumb_path ? $disk->url($this->thumb_path) : null,
            'original' => $disk->url($this->original_path),
            'guest' => $this->guest_name,
        ];
    }
}
