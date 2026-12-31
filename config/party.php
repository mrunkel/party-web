<?php

return [
    'name' => env('PARTY_NAME', "New Year's Eve"),
    // Instant the countdown reaches zero, ISO 8601 with offset.
    'midnight' => env('PARTY_MIDNIGHT', '2027-01-01T00:00:00+01:00'),
    // Part of the QR code link. Without it nobody sees the photos.
    'join_code' => env('PARTY_JOIN_CODE'),
    'host_pin' => env('PARTY_HOST_PIN'),
    'tv_token' => env('PARTY_TV_TOKEN'),
    'store_country' => env('PARTY_STORE_COUNTRY', 'DE'),
    // Apple Music playlist id (pl.xxxx) played while the guest queue is empty.
    'fallback_playlist' => env('PARTY_FALLBACK_PLAYLIST'),
    'max_upload_mb' => (int) env('PARTY_MAX_UPLOAD_MB', 300),
    'max_songs_per_guest' => (int) env('PARTY_MAX_SONGS_PER_GUEST', 3),
];
