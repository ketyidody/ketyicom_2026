<?php

return [
    // Disk and folder holding the <year>/<month>/<camera>/<film>/<file> tree.
    // Must not be the public disk, or files are reachable via /storage without auth.
    'disk' => env('ARCHIVE_DISK', 'local'),
    'path' => env('ARCHIVE_PATH', 'archive'),

    // Where generated thumbnails/medium previews are written (same disk).
    'cache_path' => env('ARCHIVE_CACHE_PATH', 'archive_cache'),

    // Lifetime (minutes) of the signed image URLs returned by the API.
    'api_image_url_ttl' => (int) env('ARCHIVE_API_IMAGE_URL_TTL', 60),
];
